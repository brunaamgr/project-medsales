<?php

namespace App\Modules\PainelComercial\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Permissions\AccessResolver;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\PainelComercial\Comissao\Previsao;
use App\Modules\PainelComercial\Comissao\Regras;
use App\Modules\PainelComercial\Comissao\Vendas;
use App\Modules\PainelComercial\Equipe;
use App\Modules\PainelComercial\Models\MetasDoMes;
use App\Modules\PainelComercial\Models\Vendedora;
use App\Shared\Legado\PaginaCopiada;
use App\Shared\Support\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

/**
 * Painel Comercial (GE3, ADR 0021). Diferente das outras cópias, a conta é do servidor: a tela só desenha e simula.
 */
final readonly class ComercialController
{
    use Respostas;

    public function __construct(private PaginaCopiada $pagina, private AccessResolver $access, private AuditLogger $audit, private Vendas $vendas, private Equipe $equipe) {}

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
        $metas = MetasDoMes::valores($mes);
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

        return $this->responder(['vendedoras' => $vendedoras] + Previsao::calcular($this->vendas->aPartirDe($this->hoje()->toDateString()), MetasDoMes::valores(null), $vendedoras));
    }

    public function lerConfiguracao(Request $request): JsonResponse
    {
        $mes = $this->mes($request);
        $propria = MetasDoMes::query()->where('mes', $mes)->first();

        return $this->responder([
            'mes' => $mes,
            'metas' => MetasDoMes::valores($mes),
            // Mês sem configuração própria: a tela diz de qual mês vieram os números.
            'herdada_de' => $propria === null ? MetasDoMes::doMes($mes)?->mes : null,
            'revisao' => $propria === null ? 0 : $propria->revisao,
            'paga_aplicacoes' => Regras::pagaAplicacoes($mes),
            'vendedoras' => $this->equipe->vendedoras(),
            'usuarios' => $this->equipe->usuarios(),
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
            'vendedoras.*' => ['required', 'array'],
            'vendedoras.*.id' => ['nullable', 'integer'],
            'vendedoras.*.nome' => ['required', 'string', 'max:120'],
            'vendedoras.*.usuario' => ['nullable', 'string', 'max:40'],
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
        $metas = MetasDoMes::completar($request->array('metas'));

        try {
            return Transaction::run(function () use ($request, $mes, $metas): JsonResponse {
                $linha = MetasDoMes::query()->where('mes', $mes)->lockForUpdate()->first();
                if (($linha === null ? 0 : $linha->revisao) !== $request->integer('revisao')) {
                    throw new AcaoRecusada('A configuração deste mês foi alterada em outra aba ou por outra pessoa. Abra a página de novo.', 409);
                }
                $antes = $linha?->metas;
                $linha ??= new MetasDoMes(['mes' => $mes, 'revisao' => 0]);
                $linha->fill(['metas' => $metas, 'revisao' => $linha->revisao + 1])->save();
                $this->audit->record('painelcomercial.metas.salvas', $linha, $antes === null ? null : ['metas' => $antes], ['mes' => $mes, 'metas' => $metas]);
                $this->equipe->guardar(array_values($request->array('vendedoras')), $linha);

                return $this->responder(['revisao' => $linha->revisao]);
            });
        } catch (AcaoRecusada $e) {
            return $this->erro($e->getMessage(), $e->status);
        }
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
            'previaUrl' => route('painelcomercial.previa', absolute: false),
            'pdiUrl' => route('painelcomercial.pagina', absolute: false).'/dados/pdi',
            'configUrl' => route('painelcomercial.configuracoes', absolute: false),
            'precificacaoUrl' => $link('precificacao.painel.manage', 'precificacao.pagina'),
            'bonificacoesUrl' => $link('bonificacoes.painel.manage', 'bonificacoes.pagina'),
        ], self::CORES, embutir: true);
    }
}
