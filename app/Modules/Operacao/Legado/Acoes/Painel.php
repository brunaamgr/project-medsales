<?php

namespace App\Modules\Operacao\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Models\Legado\Consulta;
use App\Modules\Operacao\Models\Legado\Entrada;
use App\Modules\Operacao\Models\Legado\Fechamento;
use App\Modules\Operacao\Models\Legado\FechamentoCirurgia;
use App\Modules\Operacao\Models\Legado\Orcamento;
use App\Modules\Operacao\Models\Legado\VendaProduto;
use App\Modules\Operacao\Models\Legado\VendaServico;
use Illuminate\Database\Eloquent\Model;

/**
 * Painel Central (MC08a): ficha completa da paciente, alertas de reconciliação e de excesso,
 * ajustes de valor e exclusões. Mesmas regras do operacao.js de produção.
 */
final readonly class Painel
{
    use Dados;

    /** Destino do legado de cada tabela de pacote (a tela usa esses nomes). */
    private const TABELAS = [Fechamento::class => 'operacao_fechamentos', VendaServico::class => 'vendas_servicos', FechamentoCirurgia::class => 'fechamento_cirurgia'];

    public function __construct(private AuditLogger $audit) {}

    /**
     * Tudo da paciente: pacotes (todos os status), orçamentos, consultas, produtos e recebimentos.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function fichaPaciente(array $dados): array
    {
        $id = $this->texto($dados, 'idPaciente', 20);
        $nome = $this->texto($dados, 'nome');
        if ($id === null && $nome === null) {
            throw new AcaoRecusada('idPaciente ou nome obrigatório');
        }
        $busca = self::tokens($nome ?? '');
        $temNome = $busca !== [];
        $bate = fn (?string $n): bool => array_filter($busca, fn (string $t): bool => ! str_contains(self::normalizar((string) $n), $t)) === [];

        $fechamentos = [];
        foreach ($this->daPaciente(Fechamento::query(), $id, $temNome)->get() as $f) {
            if ($bate($f->getAttribute('paciente'))) {
                $fechamentos[] = $this->pacote($f, $f->getAttribute('categoria') ?: '—', 'tipo', 'data_fechamento');
            }
        }
        foreach ($this->daPaciente(VendaServico::query(), $id, $temNome)->get() as $f) {
            if ($bate($f->getAttribute('paciente'))) {
                $fechamentos[] = $this->pacote($f, 'Protocolo', 'servico', 'data');
            }
        }
        foreach ($this->daPaciente(FechamentoCirurgia::query(), $id, $temNome)->get() as $f) {
            if ($bate($f->getAttribute('paciente'))) {
                $fechamentos[] = $this->pacote($f, 'Cirurgia', 'tipo', 'data_fechamento');
            }
        }

        $orcamentos = $this->daPaciente(Orcamento::query(), $id, $temNome)->get()->filter(fn (Orcamento $o): bool => $bate($o->paciente))
            ->map(fn (Orcamento $o): array => [
                'linha' => $o->public_id, 'codigo' => $o->codigo_servico, 'categoria' => $o->categoria ?? '', 'tipo' => $o->tipo ?? '',
                'paciente' => $o->paciente ?? '', 'pacienteCodigo' => $o->paciente_codigo ?? '', 'data' => $o->data ?? '',
                'valor' => (float) $o->valor, 'status' => $o->status ?? '', 'observacao' => $o->observacao ?? '',
            ])->values()->all();

        $consultas = $this->daPaciente(Consulta::query(), $id, $temNome)->get()->filter(fn (Consulta $c): bool => $bate($c->paciente))
            ->map(fn (Consulta $c): array => [
                'linha' => $c->public_id, 'codigo' => $c->codigo, 'paciente' => $c->paciente ?? '', 'pacienteCodigo' => $c->paciente_codigo ?? '',
                'tipoConsulta' => $c->tipo_consulta ?? '', 'tipoAtendimento' => $c->tipo_atendimento ?? '', 'data' => $c->data_consulta ?? '',
                'dataAgendamento' => $c->data_agendamento ?? '', 'valor' => (float) ($c->valor_consulta ?? 0), 'status' => $c->status ?? '',
            ])->values()->all();

        $produtos = $this->daPaciente(VendaProduto::query(), $id, $temNome)->get()->filter(fn (VendaProduto $v): bool => $bate($v->paciente))
            ->map(fn (VendaProduto $v): array => [
                'linha' => $v->public_id, 'codigo' => $v->codigo, 'paciente' => $v->paciente ?? '', 'pacienteCodigo' => $v->paciente_codigo ?? '',
                'produto' => $v->produto ?? '', 'data' => $v->data_venda ?? '', 'valor' => (float) $v->valor, 'status' => $v->status ?? '',
            ])->values()->all();

        $recebimentos = $this->daPaciente(Entrada::query(), $id, $temNome)->get()->filter(fn (Entrada $r): bool => $bate($r->paciente))
            ->map(fn (Entrada $r): array => [
                'linha' => $r->public_id, 'codigo' => $r->codigo, 'paciente' => $r->paciente ?? '', 'pacienteCodigo' => $r->paciente_codigo ?? '',
                'codigoServico' => $r->codigo_servico ?? '', 'data' => $r->data ?? '', 'valor' => (float) $r->valor,
                'formaPagamento' => $r->forma_pagamento ?? '', 'parcelas' => $r->parcelas ?: 1, 'tipoEntrada' => $r->tipo_entrada ?? '',
            ])->values()->all();

        return compact('fechamentos', 'orcamentos', 'consultas', 'produtos', 'recebimentos');
    }

    /**
     * Orçamentos "Fechado" sem o pacote correspondente (janela "Reconciliar fechamentos").
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarOrcamentosFechadosSemFechamento(array $dados): array
    {
        $orcamentos = Orcamento::query()->where('status', 'Fechado')->get();
        if ($orcamentos->isEmpty()) {
            return ['orfaos' => [], 'total' => 0];
        }
        $existe = [
            'Acompanhamento' => Fechamento::query()->where(fn ($q) => $q->whereNull('categoria')->orWhere('categoria', '!=', 'Procedimento'))->pluck('codigo')->flip(),
            'Procedimento' => Fechamento::query()->where('categoria', 'Procedimento')->pluck('codigo')->flip(),
            'Protocolo' => VendaServico::query()->pluck('codigo')->flip(),
            'Cirurgia' => FechamentoCirurgia::query()->pluck('codigo')->flip(),
        ];

        $orfaos = $orcamentos->filter(fn (Orcamento $o): bool => isset($existe[trim((string) $o->categoria)]) && ! $existe[trim((string) $o->categoria)]->has($o->codigo_servico))
            ->map(fn (Orcamento $o): array => [
                'linha' => $o->public_id, 'codigo' => $o->codigo_servico, 'paciente' => $o->paciente ?? '', 'pacienteCodigo' => $o->paciente_codigo ?? '',
                'categoria' => trim((string) $o->categoria), 'tipo' => $o->tipo ?? '', 'tempoMeses' => $o->tempo_meses === null ? null : (float) $o->tempo_meses,
                'data' => $o->data ?? '', 'valor' => (float) $o->valor,
            ])->values()->all();

        return ['orfaos' => $orfaos, 'total' => count($orfaos)];
    }

    /**
     * Serviços que receberam mais do que valem (janela "Excesso de pagamento"), do maior excesso para o menor.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarServicosComExcesso(array $dados): array
    {
        $pago = Entrada::query()->whereNotNull('codigo_servico')->get(['codigo_servico', 'valor'])
            ->groupBy('codigo_servico')->map(fn ($rs): float => (float) $rs->sum(fn (Entrada $e): float => (float) $e->valor));

        $excessos = [];
        $checa = function (string $tipo, ?string $codigo, ?string $paciente, float $valor) use (&$excessos, $pago): void {
            $p = (float) ($pago[$codigo] ?? 0);
            if ($codigo !== null && $p > $valor + 0.01) {
                $excessos[] = ['tipo' => $tipo, 'codigo' => $codigo, 'paciente' => $paciente ?? '', 'valor' => $valor, 'pago' => $p, 'excesso' => round($p - $valor, 2)];
            }
        };
        foreach (Consulta::query()->where('valor_consulta', '>', 0)->get() as $c) {
            $checa('Consulta', $c->codigo, $c->paciente, (float) $c->valor_consulta);
        }
        foreach (Fechamento::query()->get() as $f) {
            $checa($f->getAttribute('categoria') === 'Procedimento' ? 'Procedimento' : 'Acompanhamento', $f->codigo, $f->getAttribute('paciente'), (float) $f->getAttribute('valor'));
        }
        foreach (VendaServico::query()->get() as $f) {
            $checa('Protocolo', $f->codigo, $f->getAttribute('paciente'), (float) $f->getAttribute('valor'));
        }
        foreach (FechamentoCirurgia::query()->get() as $f) {
            $checa('Cirurgia', $f->codigo, $f->getAttribute('paciente'), (float) $f->getAttribute('valor'));
        }
        usort($excessos, fn (array $a, array $b): int => $b['excesso'] <=> $a['excesso']);

        return ['excessos' => $excessos, 'total' => count($excessos), 'somaExcesso' => round(array_sum(array_column($excessos, 'excesso')), 2)];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerAgendamento(array $dados): array
    {
        $linha = $this->texto($dados, 'linha', 26) ?? throw new AcaoRecusada('linha (uuid) obrigatório');
        $consulta = Consulta::query()->where('public_id', $linha)->first() ?? throw new AcaoRecusada('nenhuma linha removida (id não encontrado)');
        $rcs = $this->apagarPagamentos($consulta->codigo, $dados);
        $consulta->delete();
        $this->audit->record('operacao.consulta.removida', $consulta, after: ['codigo' => $consulta->codigo, 'pagamentosRemovidos' => $rcs]);

        return ['ok' => true, 'codigo' => $consulta->codigo, 'rcsRemovidos' => $rcs];
    }

    /**
     * Apagar pacote: as sessões ligadas a ele continuam, só perdem o vínculo.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerFechamento(array $dados): array
    {
        $def = Orcamentos::CATEGORIAS[$this->texto($dados, 'categoria') ?? ''] ?? throw new AcaoRecusada('categoria inválida');
        $id = $this->texto($dados, 'id', 26) ?? throw new AcaoRecusada('id obrigatório');
        $pacote = Orcamentos::pacotes($def['modelo'])->where('public_id', $id)->first() ?? throw new AcaoRecusada('nenhuma linha removida (id não encontrado)');
        $codigo = (string) $pacote->getAttribute('codigo');

        $rcs = $this->apagarPagamentos($codigo, $dados);
        Consulta::query()->where('codigo_servico_pai', $codigo)->update(['codigo_servico_pai' => null]);
        $pacote->delete();
        $this->audit->record('operacao.fechamento.removido', $pacote, after: ['codigo' => $codigo, 'pagamentosRemovidos' => $rcs]);

        return ['ok' => true, 'rcsRemovidos' => $rcs];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerVendaProduto(array $dados): array
    {
        $linha = $this->texto($dados, 'linha', 26) ?? throw new AcaoRecusada('linha (id) obrigatório');
        $venda = VendaProduto::query()->where('public_id', $linha)->first() ?? throw new AcaoRecusada('nenhuma linha removida (id não encontrado)');
        $rcs = $this->apagarPagamentos($venda->codigo, $dados);
        $venda->delete();
        $this->audit->record('operacao.venda_produto.removida', $venda, after: ['codigo' => $venda->codigo, 'pagamentosRemovidos' => $rcs]);

        return ['ok' => true, 'rcsRemovidos' => $rcs];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function ajustarValorServico(array $dados): array
    {
        $codigo = $this->texto($dados, 'codigo', 20) ?? throw new AcaoRecusada('codigo obrigatório');
        $valor = $this->valor($dados, 'valor') ?? 0;
        if ($valor <= 0) {
            throw new AcaoRecusada('valor obrigatório');
        }
        [$modelo, $coluna] = match ($this->texto($dados, 'tipo')) {
            'Consulta' => [Consulta::class, 'valor_consulta'],
            'Protocolo' => [VendaServico::class, 'valor'],
            'Cirurgia' => [FechamentoCirurgia::class, 'valor'],
            'Acompanhamento', 'Procedimento' => [Fechamento::class, 'valor'],
            default => throw new AcaoRecusada('tipo inválido: '.($this->texto($dados, 'tipo') ?? '')),
        };

        $alvo = Orcamentos::pacotes($modelo)->where('codigo', $codigo)->first() ?? throw new AcaoRecusada('nenhuma linha atualizada (codigo não encontrado)');
        $alvo->update([$coluna => $valor]);
        $this->audit->record('operacao.servico.valor_ajustado', $alvo, after: ['codigo' => $codigo, 'valor' => $valor]);

        return ['ok' => true];
    }

    /**
     * Orçamento "Fechado" sem pacote volta para "Negociação em aberto" (só sem pacote e sem pagamento).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function reabrirOrcamento(array $dados): array
    {
        $codigo = $this->texto($dados, 'idServico', 20) ?? throw new AcaoRecusada('idServico obrigatório');
        $orcamento = Orcamento::query()->where('codigo_servico', $codigo)->first() ?? throw new AcaoRecusada('orçamento não encontrado: '.$codigo);
        $def = Orcamentos::CATEGORIAS[trim((string) $orcamento->categoria)] ?? null;
        if ($def !== null && Orcamentos::pacotes($def['modelo'])->where('codigo', $codigo)->exists()) {
            throw new AcaoRecusada('não dá pra reabrir: já existe fechamento '.$codigo);
        }
        if (Entrada::query()->where('codigo_servico', $codigo)->exists()) {
            throw new AcaoRecusada('não dá pra reabrir: '.$codigo.' tem recebimento vinculado');
        }
        $orcamento->update(['status' => 'Negociação em aberto']);
        $this->audit->record('operacao.orcamento.reaberto', $orcamento, after: ['codigo' => $codigo]);

        return ['ok' => true];
    }

    /**
     * Pagamentos do serviço só saem junto se a tela pedir (forcarRemocaoRCs); senão, recusa com o total.
     *
     * @param  array<string, mixed>  $dados
     */
    private function apagarPagamentos(?string $codigo, array $dados): int
    {
        if ($codigo === null || $codigo === '') {
            return 0;
        }
        $rcs = Entrada::query()->where('codigo_servico', $codigo)->get(['id', 'valor']);
        if ($rcs->isEmpty()) {
            return 0;
        }
        if (($dados['forcarRemocaoRCs'] ?? false) !== true) {
            $total = number_format((float) $rcs->sum(fn (Entrada $e): float => (float) $e->valor), 2, ',', '');
            throw new AcaoRecusada('Esse serviço tem '.$rcs->count().' pagamento(s) vinculado(s) somando R$ '.$total.'. Apague os recebimentos primeiro em Histórico de Entradas, ou marque "remover pagamentos junto" pra apagar tudo de uma vez.');
        }

        return Entrada::query()->whereKey($rcs->modelKeys())->delete();
    }

    /** @return array<string, mixed> */
    private function pacote(Model $f, string $categoria, string $colTipo, string $colData): array
    {
        return [
            'linha' => $f->getAttribute('public_id'), 'codigo' => $f->getAttribute('codigo'), 'tabela' => self::TABELAS[$f::class] ?? '',
            'categoria' => $categoria, 'tipo' => $f->getAttribute($colTipo) ?? '', 'paciente' => $f->getAttribute('paciente') ?? '',
            'pacienteCodigo' => $f->getAttribute('paciente_codigo') ?? '', 'data' => $f->getAttribute($colData) ?? '',
            'valor' => (float) $f->getAttribute('valor'), 'status' => $f->getAttribute('status') ?? '',
        ];
    }
}
