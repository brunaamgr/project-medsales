<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Models\VendaProduto;
use App\Modules\Operacao\Pinhabel\Models\VendaProtocolo;

/**
 * Vendas da Pinhabel (PB05), como o lib/vendas.mjs da ponte dela: produto (código PR, com baixa
 * no estoque) e protocolo (código PT, com as parcelas do cartão). Cada forma de pagamento vira
 * uma entrada no caixa. Cada ação roda numa transação só (Despachante).
 */
final readonly class Vendas
{
    use Dados, Registros;

    public function __construct(private AuditLogger $audit, private Estoque $estoque) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function vendaProduto(array $dados): array
    {
        $this->exigir($dados, ['paciente', 'produto', 'valor']);

        // "Em aberto" = orçamento: a paciente ainda não comprou, então não lança pagamento nem baixa estoque.
        $emAberto = $this->texto($dados, 'orcamento', 20) === 'Em aberto';
        $pagamentos = $emAberto ? [] : $this->pagamentos($dados, $this->numeroBR($dados['valor']), '');
        if (! $emAberto && $pagamentos === []) {
            throw new AcaoRecusada('forma_pagamento é obrigatória');
        }

        $nomeTela = $this->texto($dados, 'paciente') ?? '';
        $codigoPaciente = $this->pacienteDoNome($nomeTela)?->codigo;
        $data = $this->data($dados['data'] ?? null);
        $produto = $this->texto($dados, 'produto');
        $numeracao = $this->texto($dados, 'numeracao', 60);

        $venda = VendaProduto::query()->create([
            'codigo' => $this->proximoCodigo(VendaProduto::class, 'PR'),
            'data' => $data,
            'paciente' => self::nomeLegado($nomeTela),
            'consultora' => $this->texto($dados, 'consultora'),
            'produto' => $produto,
            'numeracao' => $numeracao ?? '',
            'valor' => $this->numeroBR($dados['valor']),
            'forma_pagamento' => implode(' + ', array_column($pagamentos, 'forma')),
            'comissao' => $this->numeroBR($dados['comissao'] ?? null),
            'orcamento' => $emAberto ? 'Em aberto' : 'Fechado',
        ] + $this->nf($dados));

        // Produto não parcela no caixa: cada forma entra com 1 parcela, como no legado.
        foreach ($pagamentos as $p) {
            $this->lancarEntrada([
                'id_paciente' => $codigoPaciente,
                'id_referencia' => $venda->codigo,
                'data' => $data ?? self::hoje(),
                'paciente' => $nomeTela,
                'origem' => null,
                'forma' => $p['forma'],
                'parcelas' => 1,
                'valor' => $p['valor'],
                'tipo' => 'Produto',
                'tipo_lancamento' => 'Produto',
            ]);
        }

        // Baixa no estoque; estoque negativo não bloqueia a venda (a tela de estoque mostra).
        if (! $emAberto) {
            $this->estoque->registrarSaida([
                'produto' => (string) $produto,
                'numeracao' => $numeracao ?? '',
                'quantidade' => max(1, $this->inteiro($dados, 'quantidade', 1)),
                'data' => $data ?? self::hoje(),
                'origem' => 'Venda '.$venda->codigo,
                'observacao' => 'Venda automática',
            ]);
        }

        $this->audit->record('operacao_pinhabel.venda_produto.criada', $venda, after: [
            'codigo' => $venda->codigo, 'produto' => $venda->produto, 'valor' => $venda->valor, 'orcamento' => $venda->orcamento,
        ]);

        return ['ok' => true, 'id_produto' => $venda->codigo, 'orcamento' => $venda->orcamento, 'entradas_gravadas' => count($pagamentos)];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function vendaServico(array $dados): array
    {
        $this->exigir($dados, ['paciente', 'servico', 'valor']);

        $pagamentos = $this->pagamentos($dados, $this->numeroBR($dados['valor']), '');
        if ($pagamentos === []) {
            throw new AcaoRecusada('forma de pagamento é obrigatória');
        }

        // Comissão do protocolo: R$ 50 por mês (1 a 6), recalculada aqui e não a da tela.
        $meses = max(1, min(6, (int) round($this->numeroBR($dados['meses'] ?? null)) ?: 1));

        $nomeTela = $this->texto($dados, 'paciente') ?? '';
        $codigoPaciente = $this->pacienteDoNome($nomeTela)?->codigo;
        $data = $this->data($dados['data'] ?? null);

        $venda = VendaProtocolo::query()->create([
            'codigo' => $this->proximoCodigo(VendaProtocolo::class, 'PT'),
            'data' => $data,
            'paciente' => self::nomeLegado($nomeTela),
            'consultora' => $this->texto($dados, 'consultora'),
            'servico' => $this->texto($dados, 'servico'),
            'valor' => $this->numeroBR($dados['valor']),
            'forma_pagamento' => implode(' + ', array_column($pagamentos, 'forma')),
            'comissao' => 50 * $meses,
        ] + $this->nf($dados));

        $parcelas = 0;
        foreach ($pagamentos as $p) {
            $entrada = $this->lancarEntrada([
                'id_paciente' => $codigoPaciente,
                'id_referencia' => $venda->codigo,
                'data' => $data ?? self::hoje(),
                'paciente' => $nomeTela,
                'origem' => null,
                'forma' => $p['forma'],
                'parcelas' => $p['parcelas'],
                'valor' => $p['valor'],
                'tipo' => 'Protocolo',
                'tipo_lancamento' => 'Protocolo',
            ]);
            $parcelas += $this->gerarParcelasCartao($entrada);
        }

        $this->audit->record('operacao_pinhabel.venda_protocolo.criada', $venda, after: [
            'codigo' => $venda->codigo, 'servico' => $venda->servico, 'valor' => $venda->valor, 'meses' => $meses,
        ]);

        return ['ok' => true, 'id_protocolo' => $venda->codigo, 'entradas_gravadas' => count($pagamentos), 'parcelas_geradas' => $parcelas];
    }
}
