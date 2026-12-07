<?php

namespace App\Modules\Operacao\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Legado\Codigos;
use App\Modules\Operacao\Models\Legado\Consulta;
use App\Modules\Operacao\Models\Legado\Entrada;
use App\Modules\Operacao\Models\Legado\Fechamento;
use App\Modules\Operacao\Models\Legado\FechamentoCirurgia;
use App\Modules\Operacao\Models\Legado\VendaProduto;
use App\Modules\Operacao\Models\Legado\VendaServico;
use Illuminate\Support\Str;

/**
 * Ações de Entradas e Histórico de Entradas (MC04): recebimentos, saldo dos serviços da paciente,
 * venda de produto e edição dos pacotes. Mesmas regras do operacao.js de produção.
 */
final readonly class Entradas
{
    use Dados;

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarRecebimentos(array $dados): array
    {
        $recebimentos = Entrada::query()->orderByRaw('data is null')->orderByDesc('data')->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (Entrada $r): array => [
                'linha' => $r->public_id,
                'idPagamento' => $r->codigo,
                'idPaciente' => $r->paciente_codigo ?? '',
                'idTipoEntrada' => $r->tipo_entrada_id ?? '',
                'idServico' => $r->codigo_servico ?? '',
                'data' => $r->data ?? '',
                'nome' => $r->paciente ?? '',
                'formaPagamento' => $r->forma_pagamento ?? '',
                'parcelas' => $r->parcelas ?: 1,
                'valor' => (float) $r->valor,
                'chave' => $r->chave ?? '',
                // No legado, a NF do recebimento fica na coluna tipo_entrada.
                'notaFiscal' => $r->tipo_entrada ?? '',
                'statusPagamento' => $r->status_pagamento,
            ])->all();

        return ['recebimentos' => $recebimentos, 'total' => count($recebimentos)];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarRecebimento(array $dados): array
    {
        $entrada = $this->entrada($dados);
        $mudancas = [];
        if (array_key_exists('valor', $dados)) {
            $mudancas['valor'] = $this->valor($dados, 'valor') ?? 0;
        }
        if (array_key_exists('data', $dados)) {
            $mudancas['data'] = $this->data($dados, 'data');
        }
        if (array_key_exists('nome', $dados)) {
            $mudancas['paciente'] = $this->texto($dados, 'nome');
            // Nome trocado sem P####: tenta achar a paciente pelo nome; sem cadastro único, mantém o código.
            if (! array_key_exists('idPaciente', $dados) && $mudancas['paciente'] !== null) {
                try {
                    $mudancas['paciente_codigo'] = $this->codigoDaPaciente(null, $mudancas['paciente']);
                } catch (AcaoRecusada) {
                    // Como no legado: falhou, fica o código antigo.
                }
            }
        }
        if (array_key_exists('idPaciente', $dados)) {
            $mudancas['paciente_codigo'] = $this->texto($dados, 'idPaciente', 20);
        }
        if (array_key_exists('formaPagamento', $dados)) {
            $mudancas['forma_pagamento'] = $this->texto($dados, 'formaPagamento', 80);
        }
        if (array_key_exists('parcelas', $dados)) {
            $mudancas['parcelas'] = max(1, min(99, $this->inteiro($dados, 'parcelas') ?: 1));
        }
        if (array_key_exists('notaFiscal', $dados)) {
            $mudancas['tipo_entrada'] = $this->texto($dados, 'notaFiscal', 60);
        }
        if (array_key_exists('idServico', $dados)) {
            $mudancas['codigo_servico'] = $this->texto($dados, 'idServico', 20);
        }
        if ($mudancas === []) {
            throw new AcaoRecusada('nenhum campo pra atualizar');
        }

        $entrada->update($mudancas);
        $this->audit->record('operacao.entrada.atualizada', $entrada, after: ['codigo' => $entrada->codigo, 'campos' => array_keys($mudancas)]);

        return ['ok' => true, 'linha' => $entrada->public_id];
    }

    /**
     * Pagamento aguardando: entrou (confirmado) ou não entrou.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function confirmarRecebimento(array $dados): array
    {
        $entrada = $this->entrada($dados);
        $status = ($dados['confirmado'] ?? null) === false ? 'nao_entrou' : 'confirmado';
        $entrada->update(['status_pagamento' => $status]);
        $this->audit->record('operacao.entrada.confirmada', $entrada, after: ['codigo' => $entrada->codigo, 'status' => $status]);

        return ['ok' => true, 'linha' => $entrada->public_id, 'status' => $status];
    }

    /**
     * Serviços da paciente que ainda têm saldo a receber: pacotes fechados, consultas com valor e produtos.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarServicosPaciente(array $dados): array
    {
        $id = $this->texto($dados, 'idPaciente', 20);
        $busca = self::tokens($this->texto($dados, 'nome') ?? '');
        if ($id === null && $this->texto($dados, 'nome') === null) {
            throw new AcaoRecusada('idPaciente ou nome obrigatório');
        }

        $temNome = $busca !== [];
        // Cada palavra da busca precisa aparecer no nome (sem acento, sem caixa).
        $bate = fn (?string $nome): bool => array_filter($busca, fn (string $t): bool => ! str_contains(self::normalizar((string) $nome), $t)) === [];

        $pacotes = [];
        foreach (Orcamentos::CATEGORIAS as $categoria => $def) {
            if ($categoria === 'Procedimento') {
                continue; // Acompanhamento e Procedimento estão na mesma tabela; a primeira passada pega os dois.
            }
            foreach ($this->daPaciente(Orcamentos::pacotes($def['modelo']), $id, $temNome)->get() as $p) {
                $pacotes[] = [$p, $def, $def['filtra'] ? ($p->getAttribute('categoria') ?? '') : $categoria];
            }
        }
        $consultas = $this->daPaciente(Consulta::query()->where('valor_consulta', '>', 0), $id, $temNome)->get();
        $produtos = $this->daPaciente(VendaProduto::query(), $id, $temNome)->get();

        $codigos = [...array_map(fn (array $p): string => (string) $p[0]->getAttribute('codigo'), $pacotes), ...$consultas->pluck('codigo'), ...$produtos->pluck('codigo')];
        $pago = $codigos === [] ? collect() : Entrada::query()->whereIn('codigo_servico', $codigos)->get(['codigo_servico', 'valor'])
            ->groupBy('codigo_servico')->map(fn ($rs): float => (float) $rs->sum(fn (Entrada $e): float => (float) $e->valor));

        $servicos = [];
        $adiciona = function (string $codigo, string $categoria, string $tipo, ?string $nome, ?string $data, float $valor) use (&$servicos, $pago, $bate): void {
            $pagoAqui = (float) ($pago[$codigo] ?? 0);
            if ($valor <= 0 || $valor - $pagoAqui <= 0.01 || ! $bate($nome)) {
                return;
            }
            $servicos[] = [
                'idServico' => $codigo, 'categoria' => $categoria, 'tipo' => $tipo, 'nome' => $nome ?? '',
                'dataFechamento' => $data ?? '', 'valor' => $valor, 'valorPago' => $pagoAqui, 'totalEmAberto' => round($valor - $pagoAqui, 2),
            ];
        };

        foreach ($pacotes as [$p, $def, $categoria]) {
            // Só pacote Fechado (ou sem status) é cobrável.
            $status = Str::lower(trim((string) $p->getAttribute('status')));
            if ($status !== '' && $status !== 'fechado') {
                continue;
            }
            $adiciona((string) $p->getAttribute('codigo'), $categoria, (string) $p->getAttribute($def['tipo']), $p->getAttribute('paciente'), $p->getAttribute($def['data']), (float) $p->getAttribute('valor'));
        }
        foreach ($consultas as $c) {
            if (preg_match('/cancel|faltou|remarc/i', (string) $c->status) === 1) {
                continue;
            }
            $tipo = $c->tipo_atendimento === 'Plano' ? 'Convênio' : ($c->tipo_atendimento ?: ($c->tipo_consulta ?: 'Consulta'));
            $adiciona($c->codigo, 'Consulta', $tipo, $c->paciente, $c->data_consulta, (float) $c->valor_consulta);
        }
        foreach ($produtos as $v) {
            if (preg_match('/cancel/i', (string) $v->status) === 1) {
                continue;
            }
            $adiciona($v->codigo, 'Produto', $v->produto ?: 'Produto', $v->paciente, $v->data_venda, (float) $v->valor);
        }

        usort($servicos, fn (array $a, array $b): int => strcmp($a['dataFechamento'], $b['dataFechamento']));

        return ['servicos' => $servicos, 'total' => count($servicos)];
    }

    /**
     * Índice de todos os serviços (código → categoria, tipo, valor), para o Histórico rotular cada recebimento.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarServicosIndex(array $dados): array
    {
        $prefixos = ['AC' => 'Acompanhamento', 'PR' => 'Protocolo', 'PC' => 'Procedimento', 'CR' => 'Cirurgia', 'VP' => 'Produto', 'CONS' => 'Consulta'];
        $porPrefixo = function (string $codigo) use ($prefixos): string {
            foreach ($prefixos as $prefixo => $categoria) {
                if (str_starts_with(strtoupper($codigo), $prefixo)) {
                    return $categoria;
                }
            }

            return '';
        };

        $indice = [];
        foreach (Fechamento::query()->get() as $f) {
            $indice[] = ['codigo' => $f->codigo, 'categoria' => $f->getAttribute('categoria') ?: $porPrefixo($f->codigo), 'tipo' => $f->getAttribute('tipo') ?? '', 'valor' => (float) $f->getAttribute('valor')];
        }
        foreach (VendaServico::query()->get() as $v) {
            $indice[] = ['codigo' => $v->codigo, 'categoria' => 'Protocolo', 'tipo' => $v->getAttribute('servico') ?? '', 'valor' => (float) $v->getAttribute('valor')];
        }
        foreach (FechamentoCirurgia::query()->get() as $c) {
            $indice[] = ['codigo' => $c->codigo, 'categoria' => 'Cirurgia', 'tipo' => $c->getAttribute('tipo') ?? '', 'valor' => (float) $c->getAttribute('valor')];
        }
        foreach (VendaProduto::query()->get() as $p) {
            $indice[] = ['codigo' => $p->codigo, 'categoria' => 'Produto', 'tipo' => $p->produto ?? '', 'valor' => (float) $p->valor];
        }
        foreach (Consulta::query()->get() as $c) {
            $indice[] = ['codigo' => $c->codigo, 'categoria' => 'Consulta', 'tipo' => $c->tipo_atendimento ?: ($c->tipo_consulta ?? ''), 'valor' => (float) ($c->valor_consulta ?? 0)];
        }

        return ['indice' => $indice, 'total' => count($indice)];
    }

    /**
     * Editar um pacote pelo Histórico: valor, status, data, tipo, observação e tempo (quando a categoria tem).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarFechamento(array $dados): array
    {
        $def = Orcamentos::CATEGORIAS[$this->texto($dados, 'categoria') ?? ''] ?? throw new AcaoRecusada('categoria inválida');
        $id = $this->texto($dados, 'id', 26) ?? throw new AcaoRecusada('id obrigatório');

        $mudancas = [];
        if (isset($dados['valor']) && $dados['valor'] !== '') {
            $mudancas['valor'] = $this->valor($dados, 'valor') ?? 0;
        }
        if (($status = $this->texto($dados, 'status', 40)) !== null) {
            $mudancas['status'] = $status;
        }
        if (($data = $this->data($dados, 'dataFechamento')) !== null) {
            $mudancas[$def['data']] = $data;
        }
        if (array_key_exists('tipo', $dados) && $dados['tipo'] !== null) {
            $mudancas[$def['tipo']] = $this->texto($dados, 'tipo');
        }
        if (array_key_exists('observacao', $dados)) {
            $mudancas['observacao'] = $this->texto($dados, 'observacao', 5000);
        }
        if ($def['tempo'] && array_key_exists('tempoMeses', $dados)) {
            $tempo = $dados['tempoMeses'];
            $mudancas['tempo_meses'] = $tempo === null || $tempo === '' || ! is_numeric($tempo) ? null : (float) $tempo;
        }
        if ($mudancas === []) {
            throw new AcaoRecusada('nada pra atualizar');
        }

        $pacote = Orcamentos::pacotes($def['modelo'])->where('public_id', $id)->first() ?? throw new AcaoRecusada('nenhuma linha atualizada (id não encontrado)');
        $pacote->update($mudancas);
        $this->audit->record('operacao.fechamento.atualizado', $pacote, after: ['codigo' => $pacote->getAttribute('codigo'), 'campos' => array_keys($mudancas)]);

        return ['ok' => true, 'linha' => ['id' => $id, 'codigo' => $pacote->getAttribute('codigo')]];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function vendaProduto(array $dados): array
    {
        $nome = $this->texto($dados, 'nome') ?? throw new AcaoRecusada('nome do paciente obrigatório');
        $produto = $this->texto($dados, 'produto') ?? throw new AcaoRecusada('produto obrigatório');

        $venda = VendaProduto::query()->create([
            'codigo' => Codigos::proximo('VP', VendaProduto::class),
            'paciente' => $nome,
            'paciente_codigo' => $this->codigoDaPaciente($dados['idPaciente'] ?? null, $nome),
            'produto' => $produto,
            'data_venda' => $this->data($dados, 'data') ?? $this->hoje(),
            'valor' => $this->valor($dados, 'valor') ?? 0,
            'status' => $this->texto($dados, 'status', 40) ?? 'Vendido',
            'forma_pagamento' => $this->texto($dados, 'formaPagamento', 80),
            'parcelas' => max(1, min(99, $this->inteiro($dados, 'parcelas') ?: 1)),
            'operador' => $this->operador(),
        ]);
        $this->audit->record('operacao.venda_produto.criada', $venda, after: ['codigo' => $venda->codigo]);

        return ['ok' => true, 'id' => $venda->codigo, 'linha' => $venda->public_id];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarVendaProdutos(array $dados): array
    {
        $produtos = VendaProduto::query()->orderByRaw('data_venda is null')->orderByDesc('data_venda')->orderByDesc('id')->get()
            ->map(fn (VendaProduto $v): array => [
                'linha' => $v->public_id,
                'idProduto' => $v->codigo,
                'idPaciente' => $v->paciente_codigo ?? '',
                'nome' => $v->paciente ?? '',
                'produto' => $v->produto ?? '',
                'data' => $v->data_venda ?? '',
                'valor' => (float) $v->valor,
                'status' => $v->status ?? '',
                'formaPagamento' => $v->forma_pagamento ?? '',
                'parcelas' => $v->parcelas ?: 1,
            ])->all();

        return ['produtos' => $produtos, 'total' => count($produtos)];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarVendaProduto(array $dados): array
    {
        $linha = $this->texto($dados, 'linha', 26) ?? throw new AcaoRecusada('linha (id) obrigatório');
        $mudancas = [];
        if (isset($dados['produto'])) {
            $mudancas['produto'] = $this->texto($dados, 'produto');
        }
        if (! empty($dados['data'])) {
            $mudancas['data_venda'] = $this->data($dados, 'data');
        }
        if (isset($dados['valor'])) {
            $mudancas['valor'] = $this->valor($dados, 'valor') ?? 0;
        }
        if (! empty($dados['status'])) {
            $mudancas['status'] = $this->texto($dados, 'status', 40);
        }
        if (isset($dados['formaPagamento'])) {
            $mudancas['forma_pagamento'] = $this->texto($dados, 'formaPagamento', 80);
        }
        if (isset($dados['parcelas'])) {
            $mudancas['parcelas'] = max(1, min(99, $this->inteiro($dados, 'parcelas') ?: 1));
        }
        if ($mudancas === []) {
            throw new AcaoRecusada('nada pra atualizar');
        }

        $venda = VendaProduto::query()->where('public_id', $linha)->first() ?? throw new AcaoRecusada('nenhuma linha atualizada (id não encontrado)');
        $venda->update($mudancas);
        $this->audit->record('operacao.venda_produto.atualizada', $venda, after: ['codigo' => $venda->codigo, 'campos' => array_keys($mudancas)]);

        return ['ok' => true];
    }

    /** @param array<string, mixed> $dados */
    private function entrada(array $dados): Entrada
    {
        $linha = $this->texto($dados, 'linha', 26) ?? throw new AcaoRecusada('campo "linha" obrigatório');

        return Entrada::query()->where('public_id', $linha)->first() ?? throw new AcaoRecusada('nenhuma linha atualizada (id não encontrado)');
    }
}
