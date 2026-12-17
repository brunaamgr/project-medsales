<?php

namespace App\Modules\PainelComercial\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Modules\Entitlements;
use App\Core\Permissions\AccessResolver;
use App\Core\Users\Models\User;
use App\Modules\Bonificacoes\Models\Estado;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\PainelComercial\Comissao\Regras;
use App\Modules\PainelComercial\Comissao\Simulador;
use App\Modules\PainelComercial\Comissao\Vendas;
use App\Modules\PainelComercial\Models\MetasDoMes;
use App\Modules\PainelComercial\Models\Pdi;
use App\Modules\PainelComercial\Models\Vendedora;
use App\Shared\Legado\PaginaCopiada;
use App\Shared\Support\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

/**
 * Painel individual da vendedora, prévia da gestão e plano de desenvolvimento (GE4, ADR 0021). A vendedora nunca diz
 * quem é: o painel dela sai do usuário logado.
 */
final readonly class IndividualController
{
    use Respostas;

    public function __construct(private PaginaCopiada $pagina, private AccessResolver $access, private Entitlements $contratado, private AuditLogger $audit, private Vendas $vendas) {}

    public function meu(): Response
    {
        return $this->servir('vendedora', route('painelcomercial.meu.dados', absolute: false), ['pdiUrl' => route('painelcomercial.meu.pdi', absolute: false)]);
    }

    public function dadosDoMeu(Request $request): JsonResponse
    {
        $vendedora = $this->minha();

        return $vendedora === null
            ? $this->erro('Seu usuário ainda não está ligado a uma vendedora. Peça à gestão para ligar em Painel Comercial, Configurações.', 404)
            : $this->individual($vendedora, $this->mes($request), previa: false);
    }

    /** A vendedora marca a tarefa e escreve o resultado. O texto do plano é da gestão. */
    public function marcarTarefa(Request $request): JsonResponse
    {
        $validador = Validator::make($request->all(), ['tarefa' => ['required', 'string', 'max:8'], 'feito' => ['required', 'boolean'], 'resultado' => ['present', 'nullable', 'string', 'max:2000']]);
        $vendedora = $this->minha();
        if ($validador->fails() || $vendedora === null) {
            return $this->erro('Não foi possível salvar. O resultado aceita até 2.000 letras.', 422);
        }

        return Transaction::run(function () use ($request, $vendedora): JsonResponse {
            $pdi = Pdi::query()->where('vendedora_id', $vendedora->id)->lockForUpdate()->first();
            if ($pdi === null) {
                return $this->erro('A gestão mudou este plano. Atualize a página.', 409);
            }
            $pontos = $pdi->pontos;
            foreach ($pontos as $p => $ponto) {
                foreach ($ponto['tarefas'] as $t => $tarefa) {
                    if ($tarefa['id'] === $request->string('tarefa')->value()) {
                        $pontos[$p]['tarefas'][$t]['feito'] = $request->boolean('feito');
                        $pontos[$p]['tarefas'][$t]['resultado'] = trim($request->string('resultado')->value());
                        $pdi->fill(['pontos' => $pontos])->save();

                        return $this->responder(['pontos' => $pontos]);
                    }
                }
            }

            return $this->erro('A gestão mudou esta tarefa. Atualize a página.', 409);
        });
    }

    public function previa(): Response
    {
        return $this->servir('previa', route('painelcomercial.pagina', absolute: false).'/dados/previa');
    }

    public function dadosDaPrevia(Request $request): JsonResponse
    {
        $mes = $this->mes($request);
        $vendas = $this->vendas->doMes($mes);
        $metas = MetasDoMes::valores($mes);
        $vendedoras = Vendedora::nomes();
        $simulador = Simulador::doMes($this->estado(), $mes, $vendas);

        return $this->responder([
            'mes' => $mes,
            'anos' => $this->vendas->anos($this->hoje()->year),
            'simulador' => $simulador !== null,
            'fontes' => $simulador?->fontes() ?? [],
            'metas' => $metas,
            'vendedoras' => array_values(Vendedora::query()->orderBy('ordem')->orderBy('id')->get()->map(fn (Vendedora $v): array => ['id' => $v->id, 'nome' => $v->nome])->all()),
            'paga_aplicacoes' => $simulador === null && Regras::pagaAplicacoes($mes),
            'totais' => $simulador?->calcular($vendedoras) ?? Regras::calcular($vendas, $metas, $vendedoras, $mes),
        ]);
    }

    public function previaDe(int $vendedora): Response
    {
        $v = Vendedora::query()->find($vendedora) ?? abort(404);

        return $this->servir('vendedora', route('painelcomercial.pagina', absolute: false).'/dados/previa/'.$v->id, ['previaUrl' => route('painelcomercial.previa', absolute: false)]);
    }

    public function dadosDaPreviaDe(Request $request, int $vendedora): JsonResponse
    {
        return $this->individual(Vendedora::query()->find($vendedora) ?? abort(404), $this->mes($request), previa: true);
    }

    public function lerPdi(int $vendedora): JsonResponse
    {
        $v = Vendedora::query()->find($vendedora) ?? abort(404);
        $pdi = Pdi::query()->where('vendedora_id', $v->id)->first();

        return $this->responder(['pontos' => $pdi === null ? [] : $pdi->pontos, 'revisao' => $pdi === null ? 0 : $pdi->revisao]);
    }

    public function salvarPdi(Request $request, int $vendedora): JsonResponse
    {
        $validador = Validator::make($request->all(), [
            'revisao' => ['required', 'integer', 'min:0'],
            'pontos' => ['present', 'array', 'max:30'],
            'pontos.*' => ['array'],
            'pontos.*.titulo' => ['required', 'string', 'max:200'],
            'pontos.*.tarefas' => ['present', 'array', 'max:30'],
            'pontos.*.tarefas.*' => ['array'],
            'pontos.*.tarefas.*.descricao' => ['required', 'string', 'max:300'],
        ]);
        if ($validador->fails()) {
            return $this->erro('Preencha cada ponto (até 200 letras) e cada tarefa (até 300), ou remova os que ficaram vazios.', 422);
        }

        try {
            return Transaction::run(function () use ($request, $vendedora): JsonResponse {
                $v = Vendedora::query()->lockForUpdate()->find($vendedora) ?? abort(404);
                $pdi = Pdi::query()->where('vendedora_id', $v->id)->lockForUpdate()->first();
                if (($pdi === null ? 0 : $pdi->revisao) !== $request->integer('revisao')) {
                    throw new AcaoRecusada('O plano foi alterado em outra aba ou por outra pessoa. Abra a página de novo.', 409);
                }
                $pontos = Pdi::juntar($request->array('pontos'), $pdi === null ? [] : $pdi->pontos);
                $pdi ??= new Pdi(['vendedora_id' => $v->id, 'revisao' => 0]);
                $pdi->fill(['pontos' => $pontos, 'revisao' => $pdi->revisao + 1])->save();
                // Só o tamanho: o conteúdo é avaliação de uma pessoa.
                $this->audit->record('painelcomercial.pdi.salvo', $pdi, null, ['vendedora' => $v->nome, 'pontos' => count($pontos), 'tarefas' => array_sum(array_map(fn (array $p): int => count($p['tarefas']), $pontos))]);

                return $this->responder(['pontos' => $pontos, 'revisao' => $pdi->revisao]);
            });
        } catch (AcaoRecusada $e) {
            return $this->erro($e->getMessage(), $e->status);
        }
    }

    /** O nível do time, e não os números dele: a vendedora só recebe os próprios valores. */
    private function individual(Vendedora $vendedora, string $mes, bool $previa): JsonResponse
    {
        $vendas = $this->vendas->doMes($mes);
        $metas = MetasDoMes::valores($mes);
        $nomes = Vendedora::nomes();
        // A prévia usa o simulador em todo mês que ele tiver; o painel oficial, só de outubro de 2026 em diante.
        $simulador = $previa || $mes >= Simulador::INICIO ? Simulador::doMes($this->estado(), $mes, $vendas) : null;
        $totais = $simulador?->calcular($nomes) ?? Regras::calcular($vendas, $metas, $nomes, $mes);
        $quadro = array_values(array_filter($totais['vendedoras'], fn (array $q): bool => $q['nome'] === $vendedora->nome))[0];

        /*
         * "Bonificação prevista" como em produção: o próximo nível do time muda só a cirurgia, pelo percentual das
         * Configurações, mesmo no mês em que a comissão atual já é a do simulador.
         */
        $proximo = match ($totais['nivel']) {
            null => 'minima',
            'minima' => 'ideal',
            default => 'superada',
        };
        $prevista = $quadro['consultas']['com'] + $quadro['cirurgias']['fat'] * Regras::percentualDeCirurgia($proximo, $metas) / 100
            + $quadro['produtos']['com'] + $quadro['protocolos']['com'] + $quadro['aplicacoes']['com'] + $quadro['extras'];

        return $this->responder([
            'mes' => $mes,
            'anos' => $this->vendas->anos($this->hoje()->year),
            'nome' => $vendedora->nome,
            'simulador' => $simulador !== null,
            'nivel' => $totais['nivel'],
            'proximo' => $proximo,
            'prevista' => $prevista,
            'percentuais' => $metas['percentuais'],
            'extras_atingidas' => count(array_filter($metas['extras'], fn (array $e): bool => $e['atingida'])),
            'paga_aplicacoes' => Regras::pagaAplicacoes($mes),
            'quadro' => $quadro,
            'pdi' => Pdi::query()->where('vendedora_id', $vendedora->id)->first()->pontos ?? [],
        ]);
    }

    /**
     * O registro ligado ao usuário logado. A rota já exigiu a permissão, e este filtro é mais estreito que qualquer
     * alcance do perfil (o Comum tem alcance por unidade, que a vendedora não tem).
     */
    private function minha(): ?Vendedora
    {
        return Vendedora::query()->where('user_id', (int) Auth::id())->first();
    }

    /** @return array<string, mixed>|null o programa do módulo Bonificações, se o cliente tem o módulo */
    private function estado(): ?array
    {
        $estado = $this->contratado->feature('bonificacoes.painel') ? Estado::query()->first()?->estado : null;

        return $estado === null ? null : json_decode(json_encode($estado, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param array<string, string> $mais */
    private function servir(string $tela, string $dadosUrl, array $mais = []): Response
    {
        $user = Auth::user();

        return $this->pagina->servir(__DIR__."/../../Paginas/{$tela}.html", $mais + [
            'dadosUrl' => $dadosUrl,
            'gestaoUrl' => $user instanceof User && $this->access->allows($user, 'painelcomercial.painel.manage') ? route('painelcomercial.pagina', absolute: false) : null,
        ], self::CORES, embutir: true);
    }
}
