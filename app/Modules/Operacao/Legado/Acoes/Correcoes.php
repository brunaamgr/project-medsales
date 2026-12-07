<?php

namespace App\Modules\Operacao\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Legado\Codigos;
use App\Modules\Operacao\Models\Legado\Consulta;
use App\Modules\Operacao\Models\Legado\Entrada;
use App\Modules\Operacao\Models\Legado\Orcamento;
use App\Modules\Operacao\Models\Legado\VendaProduto;
use Illuminate\Database\Eloquent\Model;

/**
 * Correções do Painel Central que movem dinheiro entre serviços (MC08b): mover consulta, pacote ou
 * produto, separar excesso em serviço novo e cancelar pacote com reembolso. O despachante roda cada
 * uma numa transação: se um passo falha, nada fica gravado (no legado eram passos soltos com
 * "desfazer" manual).
 */
final readonly class Correcoes
{
    use Dados;

    public function __construct(private AuditLogger $audit, private Orcamentos $orcamentos, private Entradas $entradas, private Saidas $saidas) {}

    /**
     * Consulta vira pacote: o pacote nasce com código novo, os pagamentos vão junto e a consulta sai.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function moverConsultaParaFechamento(array $dados): array
    {
        $codigo = $this->texto($dados, 'codigo', 20) ?? throw new AcaoRecusada('codigo obrigatório');
        $categoria = $this->texto($dados, 'categoriaDestino') ?? '';
        $def = Orcamentos::CATEGORIAS[$categoria] ?? throw new AcaoRecusada('categoria destino inválida: '.$categoria);
        $consulta = Consulta::query()->where('codigo', $codigo)->lockForUpdate()->first() ?? throw new AcaoRecusada('consulta não encontrada: '.$codigo);

        $novo = Codigos::proximo($def['prefixo'], [$def['modelo'] => 'codigo', Orcamento::class => 'codigo_servico']);
        $this->criarPacote($categoria, $novo, [
            'tipo' => $this->texto($dados, 'tipoNovo') ?? $consulta->tipo_atendimento ?? $consulta->tipo_consulta,
            'paciente' => $consulta->paciente ?? '',
            'paciente_codigo' => $consulta->paciente_codigo,
            'tempo' => $dados['tempoMeses'] ?? null,
            'data' => $this->data($dados, 'dataFechamento') ?? $consulta->data_consulta ?? $this->hoje(),
            'valor' => array_key_exists('valor', $dados) && $dados['valor'] !== null ? ($this->valor($dados, 'valor') ?? 0) : (float) ($consulta->valor_consulta ?? 0),
        ]);
        Entrada::query()->where('codigo_servico', $codigo)->update(['codigo_servico' => $novo]);
        $consulta->delete();
        $this->audit->record('operacao.servico.movido', after: ['de' => $codigo, 'para' => $novo, 'categoria' => $categoria]);

        return ['ok' => true, 'codigoNovo' => $novo, 'categoria' => $categoria];
    }

    /**
     * Pacote muda de categoria (código novo): pagamentos e sessões ligadas vão para o código novo.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function moverFechamento(array $dados): array
    {
        $catO = $this->texto($dados, 'categoriaOrigem') ?? '';
        $catD = $this->texto($dados, 'categoriaDestino') ?? '';
        $defO = Orcamentos::CATEGORIAS[$catO] ?? throw new AcaoRecusada('categoria origem inválida');
        $defD = Orcamentos::CATEGORIAS[$catD] ?? throw new AcaoRecusada('categoria destino inválida');
        if ($catO === $catD) {
            throw new AcaoRecusada('mesma categoria, use atualizarFechamento');
        }
        $id = $this->texto($dados, 'idAntigo', 26) ?? throw new AcaoRecusada('idAntigo obrigatório');
        $origem = Orcamentos::pacotes($defO['modelo'])->where('public_id', $id)->lockForUpdate()->first() ?? throw new AcaoRecusada('registro origem não encontrado');
        $antigo = (string) $origem->getAttribute('codigo');

        $novo = Codigos::proximo($defD['prefixo'], [$defD['modelo'] => 'codigo', Orcamento::class => 'codigo_servico']);
        $tempo = $dados['tempoMeses'] ?? $origem->getAttribute('tempo_meses');
        $this->criarPacote($catD, $novo, [
            'tipo' => $this->texto($dados, 'tipo'),
            'paciente' => $this->texto($dados, 'paciente') ?? '',
            'paciente_codigo' => $this->texto($dados, 'pacienteCodigo', 20) ?? $origem->getAttribute('paciente_codigo'),
            'tempo' => $tempo,
            'data' => $this->data($dados, 'dataFechamento'),
            'valor' => $this->valor($dados, 'valor') ?? 0,
            'status' => $this->texto($dados, 'status', 40) ?? 'Fechado',
            'observacao' => array_key_exists('observacao', $dados) ? $this->texto($dados, 'observacao', 5000) : $origem->getAttribute('observacao'),
        ], comConsultora: false);
        $rcs = Entrada::query()->where('codigo_servico', $antigo)->update(['codigo_servico' => $novo]);
        $filhas = Consulta::query()->where('codigo_servico_pai', $antigo)->update(['codigo_servico_pai' => $novo]);
        $origem->delete();
        $this->audit->record('operacao.fechamento.movido', after: ['de' => $antigo, 'para' => $novo, 'pagamentos' => $rcs, 'sessoes' => $filhas]);

        return ['ok' => true, 'codigoNovo' => $novo, 'rcsMovidos' => $rcs, 'filhasMovidas' => $filhas];
    }

    /**
     * Venda de produto vira consulta ou pacote (código novo); os pagamentos vão junto e a venda sai.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function moverProdutoPara(array $dados): array
    {
        $codigo = $this->texto($dados, 'codigo', 20) ?? throw new AcaoRecusada('codigo obrigatório');
        $categoria = $this->texto($dados, 'categoriaDestino') ?? '';
        $venda = VendaProduto::query()->where('codigo', $codigo)->lockForUpdate()->first() ?? throw new AcaoRecusada('produto não encontrado: '.$codigo);
        $tipo = $this->texto($dados, 'tipoNovo') ?? $venda->produto ?? 'Serviço';
        $data = $this->data($dados, 'dataFechamento') ?? $venda->data_venda ?? $this->hoje();
        $valor = array_key_exists('valor', $dados) && $dados['valor'] !== null ? ($this->valor($dados, 'valor') ?? 0) : (float) $venda->valor;

        $novo = $this->criarServico($categoria, $tipo, (string) $venda->paciente, $venda->paciente_codigo, $data, $valor);
        Entrada::query()->where('codigo_servico', $codigo)->update(['codigo_servico' => $novo]);
        $venda->delete();
        $this->audit->record('operacao.servico.movido', after: ['de' => $codigo, 'para' => $novo, 'categoria' => $categoria]);

        return ['ok' => true, 'codigoNovo' => $novo, 'categoria' => $categoria];
    }

    /**
     * Pagamento a mais vira um serviço novo: o maior recebimento que cobre o valor é dividido em dois.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function separarExcessoEmNovoServico(array $dados): array
    {
        $codigo = $this->texto($dados, 'codigoOriginal', 20) ?? throw new AcaoRecusada('codigoOriginal obrigatório');
        $categoria = $this->texto($dados, 'categoriaNova') ?? throw new AcaoRecusada('categoriaNova obrigatória');
        $tipo = $this->texto($dados, 'tipoNovo') ?? throw new AcaoRecusada('tipoNovo obrigatório');
        $data = $this->data($dados, 'dataNova') ?? $this->hoje();
        $valor = $this->valor($dados, 'valorNovo') ?? 0;
        if ($valor <= 0) {
            throw new AcaoRecusada('valorNovo > 0 obrigatório');
        }

        $rcs = Entrada::query()->where('codigo_servico', $codigo)->orderByDesc('valor')->lockForUpdate()->get();
        if ($rcs->isEmpty()) {
            throw new AcaoRecusada('nenhum RC vinculado a '.$codigo);
        }
        $dividir = $rcs->first(fn (Entrada $r): bool => (float) $r->valor >= $valor - 0.01)
            ?? throw new AcaoRecusada('nenhum RC de valor >= '.number_format($valor, 2, '.', '').' pra dividir. Divida manualmente pela ficha da paciente.');
        $paciente = (string) $dividir->paciente;
        $pacCodigo = $dividir->paciente_codigo ?? $this->codigoDaPaciente(null, $paciente);

        $servico = $categoria === 'Produto'
            ? (string) $this->entradas->vendaProduto(['nome' => $paciente, 'idPaciente' => $pacCodigo, 'produto' => $tipo, 'valor' => $valor, 'data' => $data, 'status' => 'Vendido'])['id']
            : $this->criarServico($categoria, $tipo, $paciente, $pacCodigo, $data, $valor);

        $novoRc = Entrada::query()->create([
            'codigo' => Codigos::proximo('RC', Entrada::class),
            'paciente' => $paciente,
            'paciente_codigo' => $pacCodigo,
            'codigo_servico' => $servico,
            'data' => $dividir->data,
            'valor' => $valor,
            'forma_pagamento' => $dividir->forma_pagamento,
            'parcelas' => $dividir->parcelas,
            'tipo_entrada' => $dividir->tipo_entrada,
            'status_pagamento' => $dividir->status_pagamento,
            'operador' => $this->operador(),
        ]);
        $dividir->update(['valor' => round((float) $dividir->valor - $valor, 2)]);
        $this->audit->record('operacao.excesso.separado', after: ['original' => $codigo, 'novoServico' => $servico, 'rcDividido' => $dividir->codigo, 'novoRc' => $novoRc->codigo, 'valor' => $valor]);

        return ['ok' => true, 'novoServico' => $servico, 'novoRc' => $novoRc->codigo, 'rcDividido' => $dividir->codigo];
    }

    /**
     * Paciente desistiu: o pacote fica "Reembolsado" (sai do faturamento) e o reembolso entra como saída.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cancelarFechamentoComReembolso(array $dados): array
    {
        $def = Orcamentos::CATEGORIAS[$this->texto($dados, 'categoria') ?? ''] ?? throw new AcaoRecusada('categoria inválida');
        $id = $this->texto($dados, 'id', 26) ?? throw new AcaoRecusada('id obrigatório');
        $valor = $this->valor($dados, 'valorReembolso') ?? 0;
        if ($valor <= 0) {
            throw new AcaoRecusada('valorReembolso > 0 obrigatório');
        }
        $paciente = $this->texto($dados, 'paciente') ?? throw new AcaoRecusada('paciente obrigatório');
        $codigo = $this->texto($dados, 'codigo', 20);

        $pacote = Orcamentos::pacotes($def['modelo'])->where('public_id', $id)->lockForUpdate()->first() ?? throw new AcaoRecusada('nenhuma linha atualizada (id não encontrado)');
        $pacote->update(['status' => 'Reembolsado']);
        $this->saidas->despesa([
            'data' => $this->hoje(),
            'descricao' => 'Reembolso, '.$paciente.($codigo !== null ? ' ('.$codigo.')' : ''),
            'categoria' => 'Reembolso a paciente',
            'valor' => $valor,
            'parcelas' => 1,
            'observacao' => 'Reembolso gerado automaticamente ao cancelar '.($codigo ?? 'fechamento'),
        ]);
        $this->audit->record('operacao.fechamento.reembolsado', $pacote, after: ['codigo' => $codigo, 'valor' => $valor]);

        return ['ok' => true];
    }

    /** Consulta "Realizado" ou pacote fechado pelo fluxo de orçamento; devolve o código novo. */
    private function criarServico(string $categoria, string $tipo, string $paciente, ?string $pacCodigo, string $data, float $valor): string
    {
        if ($categoria === 'Consulta') {
            $consulta = Consulta::query()->create([
                'codigo' => Codigos::proximo('CONS', Consulta::class),
                'paciente' => $paciente, 'paciente_codigo' => $pacCodigo, 'data_agendamento' => $data, 'data_consulta' => $data,
                'tipo_consulta' => 'Consulta', 'tipo_atendimento' => $tipo, 'valor_consulta' => $valor, 'status' => 'Realizado',
            ]);

            return $consulta->codigo;
        }
        if (! isset(Orcamentos::CATEGORIAS[$categoria])) {
            throw new AcaoRecusada('categoria destino inválida: '.$categoria);
        }
        $novo = (string) $this->orcamentos->orcamento(['categoria' => $categoria, 'tipo' => $tipo, 'nome' => $paciente, 'idPaciente' => $pacCodigo, 'data' => $data, 'valor' => $valor, 'status' => 'Negociação em aberto'])['id'];
        $this->orcamentos->atualizarStatusOrcamento(['idServico' => $novo, 'status' => 'Fechado', 'dataFechamento' => $data]);

        return $novo;
    }

    /**
     * Pacote na tabela da categoria, com as colunas que mudam entre as tabelas do legado.
     *
     * @param  array{tipo: string|null, paciente: string, paciente_codigo: mixed, tempo: mixed, data: string|null, valor: float, status?: string, observacao?: mixed}  $c
     */
    private function criarPacote(string $categoria, string $codigo, array $c, bool $comConsultora = true): Model
    {
        $def = Orcamentos::CATEGORIAS[$categoria];
        $registro = [
            'codigo' => $codigo,
            'paciente' => $c['paciente'],
            'paciente_codigo' => $c['paciente_codigo'],
            'valor' => $c['valor'],
            'status' => $c['status'] ?? 'Fechado',
            'observacao' => $c['observacao'] ?? null,
            $def['tipo'] => $c['tipo'],
            $def['data'] => $c['data'],
        ];
        if ($def['tempo']) {
            $registro['tempo_meses'] = is_numeric($c['tempo']) ? (float) $c['tempo'] : null;
        }
        if ($def['filtra']) {
            $registro['categoria'] = $categoria;
        }
        if ($def['consultora'] && $comConsultora) {
            $registro['consultora'] = null;
        }

        return Orcamentos::pacotes($def['modelo'])->create($registro);
    }
}
