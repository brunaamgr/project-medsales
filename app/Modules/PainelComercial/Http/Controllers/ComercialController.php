<?php

namespace App\Modules\PainelComercial\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Permissions\AccessResolver;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\PainelComercial\Comissao\Previsao;
use App\Modules\PainelComercial\Comissao\Regras;
use App\Modules\PainelComercial\Comissao\Vendas;
use App\Modules\PainelComercial\Models\MetasDoMes;
use App\Modules\PainelComercial\Models\Vendedora;
use App\Shared\Legado\PaginaCopiada;
use App\Shared\Support\Transaction;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

/**
 * Painel Comercial (GE3, ADR 0021). Diferente das outras cópias, a conta é do servidor: a tela só desenha e simula.
 *
 * @phpstan-import-type Metas from MetasDoMes
 */
final readonly class ComercialController
{
    private const CORES = ['--gold' => 'cor', '--gold-light' => 'clara', '--gold-dark' => 'escura'];

    private const MES = '/^20\d{2}-(0[1-9]|1[0-2])$/';

    public function __construct(private PaginaCopiada $pagina, private AccessResolver $access, private AuditLogger $audit, private Vendas $vendas) {}

    public function gestao(): Response
    {
        return $this->servir('gestao');
    }

    public function previsibilidade(): Response
    {
        return $this->servir('previsibilidade');
    }

    public function configuracoes(): Response
    {
        return $this->servir('configuracoes');
    }

    public function dadosDaGestao(Request $request): JsonResponse
    {
        $mes = $this->mes($request);
        $metas = $this->metas($mes);
        $vendedoras = Vendedora::nomes();

        return $this->responder([
            'mes' => $mes,
            'anos' => $this->vendas->anos($this->hoje()->year),
            'metas' => $metas,
            'vendedoras' => $vendedoras,
            'paga_aplicacoes' => Regras::pagaAplicacoes($mes),
            'totais' => Regras::calcular($this->vendas->doMes($mes), $metas, $vendedoras, $mes),
        ]);
    }

    /** Usa a configuração mais recente como referência para todos os meses, como em produção. */
    public function dadosDaPrevisao(): JsonResponse
    {
        $vendedoras = Vendedora::nomes();

        return $this->responder(['vendedoras' => $vendedoras] + Previsao::calcular($this->vendas->aPartirDe($this->hoje()->toDateString()), $this->metas(null), $vendedoras));
    }

    public function lerConfiguracao(Request $request): JsonResponse
    {
        $mes = $this->mes($request);
        $propria = MetasDoMes::query()->where('mes', $mes)->first();

        return $this->responder([
            'mes' => $mes,
            'metas' => $this->metas($mes),
            // Mês sem configuração própria: a tela diz de qual mês vieram os números.
            'herdada_de' => $propria === null ? MetasDoMes::doMes($mes)?->mes : null,
            'revisao' => $propria === null ? 0 : $propria->revisao,
            'paga_aplicacoes' => Regras::pagaAplicacoes($mes),
            'vendedoras' => Vendedora::nomes(),
            'consultoras' => $this->vendas->consultoras(),
        ]);
    }

    public function salvarConfiguracao(Request $request): JsonResponse
    {
        $valor = ['required', 'numeric', 'min:0', 'max:999999999'];
        $pct = ['required', 'numeric', 'min:0', 'max:100'];
        $validador = Validator::make($request->all(), [
            'mes' => ['required', 'string', 'regex:'.self::MES],
            'revisao' => ['required', 'integer', 'min:0'],
            'vendedoras' => ['present', 'array', 'max:30'],
            'vendedoras.*' => ['required', 'string', 'max:120'],
            'metas.minima.faturamento' => $valor, 'metas.minima.tm' => $valor,
            'metas.ideal.faturamento' => $valor, 'metas.ideal.tm' => $valor,
            'metas.superada.faturamento' => $valor, 'metas.superada.tm' => $valor,
            'metas.percentuais.cirurgia_minima' => $pct, 'metas.percentuais.cirurgia_ideal' => $pct, 'metas.percentuais.cirurgia_superada' => $pct,
            'metas.percentuais.consulta' => $pct, 'metas.percentuais.produto' => $pct, 'metas.percentuais.protocolo' => $pct,
            'metas.percentuais.aplicacao' => $valor, 'metas.percentuais.meta_extra' => $valor,
            'metas.extras' => ['present', 'array', 'max:50'],
            'metas.extras.*.descricao' => ['nullable', 'string', 'max:200'],
            'metas.extras.*.atingida' => ['required', 'boolean'],
        ]);
        if ($validador->fails()) {
            return $this->erro('Confira os valores: percentuais de 0 a 100, sem campo vazio, e cada vendedora com nome.', 422);
        }
        $mes = $request->string('mes')->value();
        $nomes = [];
        foreach ($request->array('vendedoras') as $nome) {
            $nome = trim((string) $nome);
            if (isset($nomes[Vendas::normalizar($nome)])) {
                return $this->erro("A vendedora {$nome} está repetida.", 422);
            }
            $nomes[Vendas::normalizar($nome)] = $nome;
        }
        $metas = self::completar($request->array('metas'));

        try {
            return Transaction::run(function () use ($request, $mes, $metas, $nomes): JsonResponse {
                $linha = MetasDoMes::query()->where('mes', $mes)->lockForUpdate()->first();
                if (($linha === null ? 0 : $linha->revisao) !== $request->integer('revisao')) {
                    throw new AcaoRecusada('A configuração deste mês foi alterada em outra aba ou por outra pessoa. Abra a página de novo.', 409);
                }
                $antes = $linha?->metas;
                $linha ??= new MetasDoMes(['mes' => $mes, 'revisao' => 0]);
                $linha->fill(['metas' => $metas, 'revisao' => $linha->revisao + 1])->save();
                $this->audit->record('painelcomercial.metas.salvas', $linha, $antes === null ? null : ['metas' => $antes], ['mes' => $mes, 'metas' => $metas]);
                $this->guardarVendedoras($nomes, $linha);

                return $this->responder(['revisao' => $linha->revisao]);
            });
        } catch (AcaoRecusada $e) {
            return $this->erro($e->getMessage(), $e->status);
        }
    }

    /** @param array<string, string> $nomes nome normalizado => nome */
    private function guardarVendedoras(array $nomes, MetasDoMes $linha): void
    {
        $antes = Vendedora::nomes();
        if ($antes === array_values($nomes)) {
            return;
        }
        // Quem continua na lista continua sendo o mesmo registro, mesmo com a grafia corrigida.
        $atuais = Vendedora::query()->get()->keyBy(fn (Vendedora $v): string => Vendas::normalizar($v->nome));
        foreach ($atuais as $chave => $vendedora) {
            if (! isset($nomes[$chave])) {
                $vendedora->delete();
            }
        }
        $ordem = 0;
        foreach ($nomes as $chave => $nome) {
            ($atuais->get($chave) ?? new Vendedora)->fill(['nome' => $nome, 'ordem' => $ordem++])->save();
        }
        $this->audit->record('painelcomercial.vendedoras.salvas', $linha, ['vendedoras' => $antes], ['vendedoras' => array_values($nomes)]);
    }

    private function servir(string $tela): Response
    {
        $user = Auth::user();
        $link = fn (string $permissao, string $rota): ?string => $user instanceof User && $this->access->allows($user, $permissao) ? route($rota, absolute: false) : null;

        // As telas também abrem dentro da aba Bonificações do Painel de Controle.
        return $this->pagina->servir(__DIR__."/../../Paginas/{$tela}.html", [
            'dadosUrl' => route('painelcomercial.pagina', absolute: false).'/dados/'.$tela,
            'gestaoUrl' => route('painelcomercial.pagina', absolute: false),
            'previsaoUrl' => route('painelcomercial.previsibilidade', absolute: false),
            'configUrl' => route('painelcomercial.configuracoes', absolute: false),
            'precificacaoUrl' => $link('precificacao.painel.manage', 'precificacao.pagina'),
            'bonificacoesUrl' => $link('bonificacoes.painel.manage', 'bonificacoes.pagina'),
        ], self::CORES, embutir: true);
    }

    private function mes(Request $request): string
    {
        $mes = $request->query('mes');

        return is_string($mes) && preg_match(self::MES, $mes) === 1 ? $mes : $this->hoje()->format('Y-m');
    }

    private function hoje(): CarbonInterface
    {
        return now(config()->string('app.display_timezone'));
    }

    /** @return Metas */
    private function metas(?string $mes): array
    {
        return self::completar(MetasDoMes::doMes($mes)->metas ?? []);
    }

    /**
     * @param  array<array-key, mixed>  $metas
     * @return Metas só os campos conhecidos, como número, com o padrão no que faltar
     */
    private static function completar(array $metas): array
    {
        $limpas = MetasDoMes::PADRAO;
        foreach ($limpas as $grupo => $campos) {
            foreach (array_keys($campos) as $campo) {
                $valor = is_array($metas[$grupo] ?? null) ? ($metas[$grupo][$campo] ?? null) : null;
                if (is_numeric($valor)) {
                    $limpas[$grupo][$campo] = (float) $valor;
                }
            }
        }
        $extras = [];
        foreach (is_array($metas['extras'] ?? null) ? $metas['extras'] : [] as $extra) {
            $extras[] = ['descricao' => trim((string) ($extra['descricao'] ?? '')), 'atingida' => (bool) ($extra['atingida'] ?? false)];
        }

        /** @var Metas */
        return $limpas + ['extras' => $extras];
    }

    /** @param array<string, mixed> $dados */
    private function responder(array $dados): JsonResponse
    {
        return response()->json(['ok' => true] + $dados)->header('Cache-Control', 'no-store, private');
    }

    private function erro(string $mensagem, int $status): JsonResponse
    {
        return response()->json(['ok' => false, 'erro' => $mensagem], $status);
    }
}
