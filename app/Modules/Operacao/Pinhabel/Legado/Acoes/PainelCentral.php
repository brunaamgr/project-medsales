<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Models\AplicacaoInjetavel;
use App\Modules\Operacao\Pinhabel\Models\Consulta;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\EstoqueMovimento;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\InjetavelLote;
use App\Modules\Operacao\Pinhabel\Models\InjetavelMovimento;
use App\Modules\Operacao\Pinhabel\Models\VendaProduto;
use App\Modules\Operacao\Pinhabel\Models\VendaProtocolo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Painel Central da Pinhabel (PB09), como o lib/financeiro.mjs e o lib/vendas.mjs da ponte dela:
 * cirurgias e consultas com o pago e o em aberto (as views vw_controle_pagamentos* do Supabase
 * viram cálculo aqui: valor menos as entradas ativas daquele código), as vendas e aplicações,
 * e o editar/cancelar delas. Cancelar não apaga nada; venda de produto e aplicação devolvem ao
 * estoque só na primeira vez.
 */
final readonly class PainelCentral
{
    use Dados, Registros;

    public function __construct(private AuditLogger $audit, private Entradas $entradas) {}

    /** @return array<string, mixed> */
    public function listarControlePagamentos(): array
    {
        $fechamentos = FechamentoCirurgia::query()->where('status', '!=', 'Cancelada')->orderBy('id')->get()
            ->filter(fn (FechamentoCirurgia $f): bool => trim($f->codigo) !== '' && trim($f->paciente) !== '');
        $pagos = $this->pagoPorReferencia($fechamentos->pluck('codigo'));

        $itens = $fechamentos->map(fn (FechamentoCirurgia $f): array => [
            'id_cirurgia' => $f->codigo,
            'paciente' => $f->paciente,
            'consultora' => (string) $f->consultora,
            'valor_cirurgia' => (float) $f->valor,
            'valor_reserva' => (float) $f->valor_reserva,
            'total_pago' => $pagos[$f->codigo] ?? 0.0,
            'total_aberto' => round((float) $f->valor - ($pagos[$f->codigo] ?? 0), 2),
            'data_fechamento' => (string) $f->data_fechamento?->toDateString(),
            'data_cirurgia' => (string) $f->data_cirurgia,
            'status' => $f->status,
        ] + self::nfDaLinha($f))->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /** @return array<string, mixed> */
    public function listarControlePagamentosConsultas(): array
    {
        $consultas = Consulta::query()->where('status', '!=', 'Cancelada')->orderBy('id')->get()
            ->filter(fn (Consulta $c): bool => trim($c->paciente) !== '');
        $pagos = $this->pagoPorReferencia($consultas->pluck('codigo'));

        $itens = $consultas->map(fn (Consulta $c): array => [
            'id_consulta' => $c->codigo,
            'paciente' => $c->paciente,
            'data_agendamento' => (string) $c->data_agendamento?->toDateString(),
            'data' => (string) $c->data_consulta?->toDateString(),
            'consultora' => (string) $c->consultora,
            'medico' => $c->medico,
            'tipo_atendimento' => (string) $c->tipo_atendimento,
            'status_pagamento' => (string) $c->reserva,
            'reserva' => (string) $c->reserva,
            'tipo_consulta' => (string) $c->tipo_consulta,
            'local' => (string) $c->local,
            'status' => $c->status,
            'valor_consulta' => (float) $c->valor_consulta,
            'valor_pago' => $pagos[$c->codigo] ?? 0.0,
            'valor_aberto' => max(0, round((float) $c->valor_consulta - ($pagos[$c->codigo] ?? 0), 2)),
        ] + self::nfDaLinha($c))
            ->sortByDesc('data')->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * Detalhe financeiro de uma cirurgia, consulta ou venda: as entradas ativas daquele código.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function financeiroDaReferencia(array $dados): array
    {
        $ref = $this->texto($dados, 'id_referencia', 20);
        if ($ref === null) {
            return ['ok' => true, 'itens' => []];
        }

        $itens = Entrada::query()->where('id_referencia', $ref)->orderBy('data')->orderBy('id')->get()
            ->filter(fn (Entrada $e): bool => self::norm($e->status) !== 'cancelada')
            ->map(fn (Entrada $e): array => $this->entradas->linha($e))->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /** @return array<string, mixed> */
    public function listarVendasProduto(): array
    {
        $itens = VendaProduto::query()->orderByDesc('data')->orderByDesc('id')->get()
            ->map(fn (VendaProduto $v): array => [
                'linha' => $v->public_id,
                'id_produto' => $v->codigo,
                'data' => (string) $v->data?->toDateString(),
                'paciente' => (string) $v->paciente,
                'consultora' => (string) $v->consultora,
                'produto' => (string) $v->produto,
                'numeracao' => (string) $v->numeracao,
                'valor' => (float) $v->valor,
                'forma_pagamento' => (string) $v->forma_pagamento,
                'comissao' => (float) $v->comissao,
                'orcamento' => $v->orcamento === 'Em aberto' ? 'Em aberto' : 'Fechado',
                'status' => $v->status,
            ] + self::nfDaLinha($v))
            ->filter(fn (array $i): bool => $i['paciente'] !== '' || $i['produto'] !== '' || $i['id_produto'] !== '')->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /** @return array<string, mixed> */
    public function listarVendasProtocolo(): array
    {
        $itens = VendaProtocolo::query()->orderByDesc('data')->orderByDesc('id')->get()
            ->map(fn (VendaProtocolo $v): array => [
                'linha' => $v->public_id,
                'id_protocolo' => $v->codigo,
                'data' => (string) $v->data?->toDateString(),
                'paciente' => (string) $v->paciente,
                'consultora' => (string) $v->consultora,
                'protocolo' => (string) $v->servico,
                'valor' => (float) $v->valor,
                'forma_pagamento' => (string) $v->forma_pagamento,
                'comissao' => (float) $v->comissao,
                'status' => $v->status,
            ] + self::nfDaLinha($v))
            ->filter(fn (array $i): bool => $i['paciente'] !== '' || $i['protocolo'] !== '')->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /** @return array<string, mixed> */
    public function listarAplicacoesMounjaro(): array
    {
        $itens = AplicacaoInjetavel::query()->orderByDesc('data')->orderByDesc('id')->get()
            ->map(fn (AplicacaoInjetavel $a): array => [
                'linha' => $a->public_id,
                'data' => $a->data->toDateString(),
                'paciente' => $a->paciente,
                'quantidade' => $a->quantidade,
                'lote' => (string) $a->lote,
                'status' => $a->status,
            ])
            ->filter(fn (array $i): bool => trim($i['paciente']) !== '')->values()->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * Muda só o que veio. Trocar produto ou numeração não mexe no estoque, como em produção.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarVendaProduto(array $dados): array
    {
        $this->exigir($dados, ['linha']);
        $venda = $this->achar(VendaProduto::class, $dados, 'Venda não encontrada: ');

        $patch = $this->patchVenda($dados, ['produto' => 'produto']);
        if (array_key_exists('numeracao', $dados)) {
            $patch['numeracao'] = $this->texto($dados, 'numeracao', 60) ?? '';
        }

        return $this->gravarEdicao($venda, $patch, $dados, 'operacao_pinhabel.venda_produto.atualizada');
    }

    /**
     * Cancela e devolve 1 unidade ao estoque (uma vez só). Orçamento em aberto não baixou estoque e não devolve.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cancelarVendaProduto(array $dados): array
    {
        $this->exigir($dados, ['linha']);
        $venda = $this->achar(VendaProduto::class, $dados, 'Venda não encontrada: ');
        $jaCancelada = self::norm($venda->status) === 'cancelada';
        $venda->update(['status' => 'Cancelada']);

        $estornar = ! $jaCancelada && $venda->orcamento !== 'Em aberto' && trim((string) $venda->produto) !== '';
        if ($estornar) {
            EstoqueMovimento::query()->create([
                'chave' => $this->novaChave(EstoqueMovimento::class),
                'produto' => trim((string) $venda->produto),
                'numeracao' => trim((string) $venda->numeracao),
                'tipo' => 'Entrada',
                'quantidade' => 1,
                'data' => self::hoje(),
                'origem' => 'Estorno venda '.$venda->codigo,
                'observacao' => 'Venda cancelada — devolvido ao estoque',
                'operador' => $this->operador(),
            ]);
        }
        $this->audit->record('operacao_pinhabel.venda_produto.cancelada', $venda, after: ['status' => 'Cancelada', 'estornado' => $estornar]);

        return ['ok' => true, 'linha' => $venda->public_id, 'estornado' => $estornar];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarVendaProtocolo(array $dados): array
    {
        $this->exigir($dados, ['linha']);
        $venda = $this->achar(VendaProtocolo::class, $dados, 'Venda não encontrada: ');

        return $this->gravarEdicao($venda, $this->patchVenda($dados, ['protocolo' => 'servico']), $dados, 'operacao_pinhabel.venda_protocolo.atualizada');
    }

    /**
     * Protocolo não tem estoque: só muda o status.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cancelarVendaProtocolo(array $dados): array
    {
        $this->exigir($dados, ['linha']);
        $venda = $this->achar(VendaProtocolo::class, $dados, 'Venda não encontrada: ');
        $antes = $venda->status;
        $venda->update(['status' => 'Cancelada']);
        $this->audit->record('operacao_pinhabel.venda_protocolo.cancelada', $venda, before: ['status' => $antes], after: ['status' => 'Cancelada']);

        return ['ok' => true, 'linha' => $venda->public_id];
    }

    /**
     * Muda data, paciente, quantidade ("5" vira "5 mg"), lote e status. Não mexe nos lotes, como em produção.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarAplicacaoMounjaro(array $dados): array
    {
        $this->exigir($dados, ['linha']);
        $aplicacao = $this->achar(AplicacaoInjetavel::class, $dados, 'Aplicação não encontrada: ');

        $patch = [];
        if ($this->texto($dados, 'data', 20) !== null) {
            $patch['data'] = $this->data($dados['data']);
        }
        if ($this->texto($dados, 'paciente') !== null) {
            $patch['paciente'] = self::nomeLegado((string) $this->texto($dados, 'paciente'));
        }
        $qtd = trim((string) preg_replace('/\s*(UI|mg)\s*$/i', '', (string) $this->texto($dados, 'quantidade', 40)));
        if ($qtd !== '') {
            $patch['quantidade'] = $qtd.' mg';
        }
        if (array_key_exists('lote', $dados)) {
            $patch['lote'] = $this->texto($dados, 'lote');
        }
        if (array_key_exists('status', $dados)) {
            $patch['status'] = $this->texto($dados, 'status', 30) ?? 'Ativa';
        }

        return $this->gravarEdicao($aplicacao, $patch, $dados, 'operacao_pinhabel.injetaveis.aplicacao_atualizada');
    }

    /**
     * Cancela e devolve as doses aos lotes de onde saíram (uma vez só), com um movimento de ajuste em cada lote.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cancelarAplicacaoMounjaro(array $dados): array
    {
        $this->exigir($dados, ['linha']);
        $aplicacao = $this->achar(AplicacaoInjetavel::class, $dados, 'Aplicação não encontrada: ');
        $jaCancelada = self::norm($aplicacao->status) === 'cancelada';
        $aplicacao->update(['status' => 'Cancelada']);

        $devolvido = 0.0;
        if (! $jaCancelada && self::norm($aplicacao->origem_estoque) === 'injetaveis') {
            foreach ($aplicacao->lote_baixas ?? [] as $baixa) {
                $devolvido += $this->devolverAoLote((string) $baixa['lote_id'], round((float) $baixa['qtd'], 3));
            }
        }
        $this->audit->record('operacao_pinhabel.injetaveis.aplicacao_cancelada', $aplicacao, after: ['status' => 'Cancelada', 'devolvido_mg' => $devolvido]);

        return ['ok' => true, 'linha' => $aplicacao->public_id, 'estornado' => ! $jaCancelada];
    }

    private function devolverAoLote(string $loteId, float $qtd): float
    {
        $lote = $loteId === '' || $qtd <= 0 ? null : InjetavelLote::query()->where('public_id', $loteId)->lockForUpdate()->first();
        if ($lote === null) {
            return 0.0;
        }
        $novo = round((float) $lote->quantidade_disponivel + $qtd, 3);
        $lote->quantidade_disponivel = (string) $novo;
        $lote->situacao = $novo <= 0 ? 'Esgotado' : ($lote->data_validade->toDateString() < self::hoje() ? 'Vencido' : 'Disponível');
        $lote->save();

        InjetavelMovimento::query()->create([
            'chave' => $this->novaChave(InjetavelMovimento::class),
            'tipo' => 'Ajuste',
            'produto_id' => $lote->produto_id,
            'lote_id' => $lote->id,
            'quantidade' => $qtd,
            'data' => self::hoje(),
            'responsavel' => $this->operador(),
            'observacoes' => 'Estorno de aplicação cancelada',
        ]);

        return $qtd;
    }

    /**
     * Campos comuns das vendas (data, paciente, consultora, valor, forma, comissão, status) e o
     * nome do produto/protocolo (campo da tela => coluna).
     *
     * @param  array<string, mixed>  $dados
     * @param  array<string, string>  $nome
     * @return array<string, mixed>
     */
    private function patchVenda(array $dados, array $nome): array
    {
        $patch = [];
        if ($this->texto($dados, 'data', 20) !== null) {
            $patch['data'] = $this->data($dados['data']);
        }
        if ($this->texto($dados, 'paciente') !== null) {
            $patch['paciente'] = $this->texto($dados, 'paciente');
        }
        if (array_key_exists('consultora', $dados)) {
            $patch['consultora'] = $this->texto($dados, 'consultora');
        }
        foreach ($nome as $campo => $coluna) {
            if ($this->texto($dados, $campo) !== null) {
                $patch[$coluna] = $this->texto($dados, $campo);
            }
        }
        foreach (['valor', 'comissao'] as $campo) {
            if (isset($dados[$campo]) && $dados[$campo] !== '') {
                $patch[$campo] = $this->numeroBR($dados[$campo]);
            }
        }
        if ($this->texto($dados, 'forma_pagamento') !== null) {
            $patch['forma_pagamento'] = $this->texto($dados, 'forma_pagamento');
        }
        if (array_key_exists('status', $dados)) {
            $patch['status'] = $this->texto($dados, 'status', 30) ?? 'Ativa';
        }
        if (array_intersect(['nota_fiscal', 'status_nf', 'valor_nf', 'data_envio_nf'], array_keys($dados)) !== []) {
            $patch += $this->nf($dados);
        }

        return $patch;
    }

    /**
     * @param  array<string, mixed>  $patch
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function gravarEdicao(Model $registro, array $patch, array $dados, string $evento): array
    {
        $antes = array_map(fn (mixed $v): mixed => $v instanceof Carbon ? $v->toDateString() : $v, array_intersect_key($registro->only(array_keys($patch)), $patch));
        if ($patch !== []) {
            $registro->update($patch);
        }
        $this->audit->record($evento, $registro, before: $antes, after: $patch);

        // A tela chama os campos pelo nome dela: protocolo (servico) e o bloco "nota_fiscal".
        $atualizou = array_map(fn (string $c): string => $c === 'servico' ? 'protocolo' : $c, array_keys($patch));
        if (array_key_exists('nf_solicitada', $patch)) {
            $atualizou = [...array_diff($atualizou, ['nf_solicitada', 'status_nf', 'valor_nf', 'data_envio_nf']), 'nota_fiscal', 'status_nf', 'data_envio_nf', 'valor_nf'];
        }

        return ['ok' => true, 'linha' => $dados['linha'], 'atualizou' => $atualizou];
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $modelo
     * @param  array<string, mixed>  $dados
     * @return T
     */
    private function achar(string $modelo, array $dados, string $erro): Model
    {
        $linha = (string) $this->texto($dados, 'linha', 40);

        return $modelo::query()->where('public_id', $linha)->first() ?? throw new AcaoRecusada($erro.$linha);
    }

    /**
     * Entradas ativas somadas por código vinculado.
     *
     * @param  Collection<int, string>  $codigos
     * @return array<string, float>
     */
    private function pagoPorReferencia(Collection $codigos): array
    {
        if ($codigos->isEmpty()) {
            return [];
        }

        return Entrada::query()->whereIn('id_referencia', $codigos->unique()->values()->all())->get()
            ->filter(fn (Entrada $e): bool => self::norm($e->status) !== 'cancelada')
            ->groupBy('id_referencia')
            ->map(fn (Collection $g): float => round($g->sum(fn (Entrada $e): float => (float) $e->valor), 2))
            ->all();
    }

    /**
     * Bloco NF como a tela lê.
     *
     * @return array{nota_fiscal: string, status_nf: string, data_envio_nf: string, valor_nf: float}
     */
    private static function nfDaLinha(Model $m): array
    {
        $envio = $m->getAttribute('data_envio_nf');

        return [
            'nota_fiscal' => (string) $m->getAttribute('nf_solicitada'),
            'status_nf' => (string) $m->getAttribute('status_nf'),
            'data_envio_nf' => $envio instanceof Carbon ? $envio->toDateString() : (string) $envio,
            'valor_nf' => (float) $m->getAttribute('valor_nf'),
        ];
    }
}
