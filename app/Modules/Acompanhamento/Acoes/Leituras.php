<?php

namespace App\Modules\Acompanhamento\Acoes;

use App\Modules\Acompanhamento\Models\Acompanhamento;
use App\Modules\Acompanhamento\Models\AtendFormulario;
use App\Modules\Acompanhamento\Models\AtendimentoTipoAcomp;
use App\Modules\Acompanhamento\Models\Exame;
use App\Modules\Acompanhamento\Models\Mensagem;
use App\Modules\Acompanhamento\Models\MoldeFaixa;
use App\Modules\Acompanhamento\Models\MoldeTipo;
use App\Modules\Acompanhamento\Models\Paciente;
use App\Modules\Acompanhamento\Models\PlanoItem;
use App\Modules\Acompanhamento\Models\PlanoRegistro;
use App\Modules\Acompanhamento\Models\ProximoPasso;
use App\Modules\Acompanhamento\Models\RespostaAba;
use App\Modules\Acompanhamento\Models\TipoAcompanhamento;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Models\Legado\Consulta;
use App\Modules\Operacao\Models\Legado\Paciente as PacienteOperacao;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Throwable;

/**
 * Leituras do AC01 (ADR 0013): as mesmas que o lib/dados/* do legado fazia no Supabase, com os
 * mesmos filtros e as mesmas colunas. Datas saem 'YYYY-MM-DD' e horas em ISO (UTC), como o Postgres
 * devolvia; as funções puras das telas (montarInicio, montarAgenda...) seguem iguais às de produção.
 */
final readonly class Leituras
{
    /**
     * Início: atendimentos ativos, plano, marcações e respostas recentes, exames e passos em aberto.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function inicioCarregar(array $dados): array
    {
        $desde = $this->instante($dados['desdeHora'] ?? null);

        $ativos = Acompanhamento::query()->where('status', 'ativo')->orderBy('inicio')->get();
        $atendimento = fn (Acompanhamento $a): array => [
            'id' => $a->id, 'paciente_id' => $a->paciente_id, 'inicio' => $this->data($a->inicio),
            'fim' => $this->data($a->fim), 'status' => $a->status,
        ];

        return [
            'pacientes' => Paciente::query()->orderBy('nome')->get()->map(fn (Paciente $p): array => [
                'id' => $p->id, 'nome' => $p->nome, 'whatsapp' => $p->whatsapp, 'arquivada' => (bool) $p->arquivada,
            ])->all(),
            'acompanhamentos' => $ativos->where('modalidade', '!=', 'consulta')->map($atendimento)->values()->all(),
            'consultas' => $ativos->where('modalidade', 'consulta')->map($atendimento)->values()->all(),
            'itens' => PlanoItem::query()->where('ativo', true)->orderBy('ordem')->get()->map(fn (PlanoItem $i): array => $this->item($i))->all(),
            'registros' => PlanoRegistro::query()->where('feito', true)->where('registrado_em', '>=', $desde)->get()
                ->map(fn (PlanoRegistro $r): array => $this->registro($r))->all(),
            'respostas' => RespostaAba::query()->where('enviada_em', '>=', $desde)->get()->map(fn (RespostaAba $r): array => [
                'atend_formulario_id' => $r->atend_formulario_id, 'aba_id' => $r->aba_id, 'periodo' => $this->data($r->periodo),
                'paciente_id' => $r->paciente_id, 'enviada_em' => $this->hora($r->enviada_em),
            ])->all(),
            'fotos' => AtendFormulario::query()->get(['id', 'acompanhamento_id'])
                ->map(fn (AtendFormulario $f): array => ['id' => $f->id, 'acompanhamento_id' => $f->acompanhamento_id])->all(),
            'exames' => Exame::query()->where('status', '!=', 'analisado')->orderByDesc('criado_em')->get()->map(fn (Exame $e): array => [
                'id' => $e->id, 'paciente_id' => $e->paciente_id, 'titulo' => $e->titulo, 'tipo' => $e->tipo,
                'status' => $e->status, 'criado_em' => $this->hora($e->criado_em),
            ])->all(),
            'passos' => ProximoPasso::query()->whereNull('concluido_em')->orderBy('prazo')->get()->map(fn (ProximoPasso $p): array => [
                'id' => $p->id, 'paciente_id' => $p->paciente_id, 'consulta_id' => $p->consulta_id, 'descricao' => $p->descricao,
                'prazo' => $this->data($p->prazo), 'tipo' => $p->tipo, 'concluido_em' => $this->hora($p->concluido_em),
            ])->all(),
            'tiposAcomp' => $this->tiposDosAtendimentos(),
            'catalogoTiposAcomp' => TipoAcompanhamento::query()->orderBy('ordem')->orderBy('nome')->get()
                ->map(fn (TipoAcompanhamento $t): array => ['id' => $t->id, 'nome' => $t->nome, 'arquivado' => (bool) $t->arquivado])->all(),
        ];
    }

    /**
     * Marcações feitas das rotinas com prazo em dias, mais antigas que a janela da tela.
     *
     * @param  array<string, mixed>  $dados
     * @return list<array<string, mixed>>
     */
    public function planoMarcasAntigas(array $dados): array
    {
        $ids = array_values(array_filter((array) ($dados['ids'] ?? []), 'is_string'));
        if ($ids === []) {
            return [];
        }

        $consulta = PlanoRegistro::query()->where('feito', true)->whereIn('item_id', array_slice($ids, 0, 1000));
        $antes = $dados['antes'] ?? null;
        if (is_array($antes)) {
            $coluna = $antes['coluna'] ?? null;
            if ($coluna === 'registrado_em') {
                $consulta->where('registrado_em', '<', $this->instante($antes['valor'] ?? null));
            } elseif ($coluna === 'periodo') {
                $consulta->where('periodo', '<', $this->dia($antes['valor'] ?? null));
            } else {
                throw new AcaoRecusada('Pedido inválido');
            }
        }

        return $consulta->get()->map(fn (PlanoRegistro $r): array => $this->registro($r))->values()->all();
    }

    /**
     * Agenda: agendamentos da Operação no período, pacientes do Acompanhamento (não arquivadas)
     * e o e-mail do cadastro da Operação pelos códigos P####.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function agendaCarregar(array $dados): array
    {
        $de = $this->dia($dados['de'] ?? null);
        $ate = $this->dia($dados['ate'] ?? null);

        $linhas = Consulta::query()->whereBetween('data_consulta', [$de, $ate])->orderBy('data_consulta')->orderBy('horario')->get()
            ->map(fn (Consulta $c): array => [
                'id' => $c->public_id,
                'data_consulta' => $this->data($c->data_consulta),
                'horario' => $c->horario,
                'horario_fim' => $c->horario_fim,
                'paciente' => $c->paciente,
                'paciente_codigo' => $c->paciente_codigo,
                'status' => $c->status,
                'tipo_atendimento' => $c->tipo_atendimento,
                'tipo_consulta' => $c->tipo_consulta,
            ]);

        $codigos = $linhas->pluck('paciente_codigo')->filter()->unique()->values()->all();

        return [
            'linhas' => $linhas->all(),
            'pacientes' => Paciente::query()->where('arquivada', false)->get()
                ->map(fn (Paciente $p): array => ['id' => $p->id, 'nome' => $p->nome, 'email' => $p->email])->all(),
            'cadastros' => $codigos === [] ? [] : PacienteOperacao::query()->whereIn('codigo', $codigos)->get()
                ->map(fn (PacienteOperacao $p): array => ['codigo' => $p->codigo, 'email' => $p->email])->all(),
        ];
    }

    /**
     * Molde da agenda: tipos e faixas.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function moldeCarregar(array $dados): array
    {
        return [
            'tipos' => MoldeTipo::query()->orderBy('ordem')->get()
                ->map(fn (MoldeTipo $t): array => ['id' => $t->id, 'nome' => $t->nome, 'cor' => $t->cor, 'ordem' => $t->ordem])->all(),
            'faixas' => MoldeFaixa::query()->orderBy('dia_semana')->orderBy('hora_inicio')->get()->map(fn (MoldeFaixa $f): array => [
                'id' => $f->id, 'dia_semana' => $f->dia_semana, 'hora_inicio' => $f->hora_inicio, 'hora_fim' => $f->hora_fim, 'tipo_id' => $f->tipo_id,
            ])->all(),
        ];
    }

    /**
     * Lista de pacientes (ativas ou arquivadas), com os atendimentos e os tipos marcados.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function pacientesLista(array $dados): array
    {
        $pacientes = Paciente::query()->where('arquivada', ($dados['arquivadas'] ?? false) === true)->orderBy('nome')->get();
        $ids = $pacientes->pluck('id')->all();

        return [
            'linhas' => $pacientes->map(fn (Paciente $p): array => [
                'id' => $p->id, 'nome' => $p->nome, 'email' => $p->email, 'whatsapp' => $p->whatsapp,
            ])->all(),
            'atendimentos' => $ids === [] ? [] : Acompanhamento::query()->whereIn('paciente_id', $ids)->get()->map(fn (Acompanhamento $a): array => [
                'id' => $a->id, 'paciente_id' => $a->paciente_id, 'inicio' => $this->data($a->inicio), 'fim' => $this->data($a->fim),
                'status' => $a->status, 'modalidade' => $a->modalidade,
            ])->all(),
            'tipos' => $this->tiposDosAtendimentos(),
        ];
    }

    /**
     * Mensagens que a clínica mudou (o padrão fica nas telas).
     *
     * @param  array<string, mixed>  $dados
     * @return list<array<string, mixed>>
     */
    public function mensagensCarregar(array $dados): array
    {
        return Mensagem::query()->orderBy('chave')->get()->map(fn (Mensagem $m): array => $this->mensagem($m))->values()->all();
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>|null
     */
    public function mensagensLer(array $dados): ?array
    {
        $chave = $dados['chave'] ?? null;
        if (! is_string($chave) || preg_match('/^[a-z_]{1,40}$/', $chave) !== 1) {
            throw new AcaoRecusada('Pedido inválido');
        }
        $m = Mensagem::query()->where('chave', $chave)->first();

        return $m === null ? null : $this->mensagem($m);
    }

    /**
     * Tipos de acompanhamento (filtro da lista de pacientes; o cadastro deles é das Configurações, AC03).
     *
     * @param  array<string, mixed>  $dados
     * @return list<array<string, mixed>>
     */
    public function tiposAcompanhamentoCarregar(array $dados): array
    {
        return TipoAcompanhamento::query()->orderBy('id')->get()->map(fn (TipoAcompanhamento $t): array => [
            'id' => $t->id, 'nome' => $t->nome, 'arquivado' => (bool) $t->arquivado, 'ordem' => $t->ordem,
        ])->values()->all();
    }

    /** @return list<array{acompanhamento_id: string, tipo_id: string}> */
    private function tiposDosAtendimentos(): array
    {
        return AtendimentoTipoAcomp::query()->get(['acompanhamento_id', 'tipo_id'])
            ->map(fn (AtendimentoTipoAcomp $t): array => ['acompanhamento_id' => (string) $t->acompanhamento_id, 'tipo_id' => (string) $t->tipo_id])
            ->values()->all();
    }

    /** @return array<string, mixed> */
    private function item(PlanoItem $i): array
    {
        return [
            'id' => $i->id, 'paciente_id' => $i->paciente_id, 'acompanhamento_id' => $i->acompanhamento_id, 'tipo' => $i->tipo,
            'aba_id' => $i->aba_id, 'categoria' => $i->categoria, 'titulo' => $i->titulo, 'frequencia' => $i->frequencia,
            'vezes_semana' => $i->vezes_semana, 'ativo' => (bool) $i->ativo, 'duracao' => $i->duracao,
        ];
    }

    /** @return array<string, mixed> */
    private function registro(PlanoRegistro $r): array
    {
        return [
            'paciente_id' => $r->paciente_id, 'item_id' => $r->item_id, 'periodo' => $this->data($r->periodo),
            'feito' => (bool) $r->feito, 'registrado_em' => $this->hora($r->registrado_em),
        ];
    }

    /** @return array<string, mixed> */
    private function mensagem(Mensagem $m): array
    {
        return ['chave' => $m->chave, 'ativo' => (bool) $m->ativo, 'titulo' => $m->titulo, 'corpo' => $m->corpo, 'horario' => $m->horario];
    }

    private function data(mixed $valor): ?string
    {
        return $valor instanceof DateTimeInterface ? $valor->format('Y-m-d') : (is_string($valor) ? substr($valor, 0, 10) : null);
    }

    private function hora(mixed $valor): ?string
    {
        return $valor instanceof DateTimeInterface ? CarbonImmutable::instance($valor)->utc()->format('Y-m-d\TH:i:sP') : null;
    }

    /** Instante vindo da tela (ISO); vira UTC para comparar com as colunas. */
    private function instante(mixed $valor): CarbonImmutable
    {
        try {
            return is_string($valor) && $valor !== '' ? CarbonImmutable::parse($valor)->utc() : throw new AcaoRecusada('Pedido inválido');
        } catch (AcaoRecusada $e) {
            throw $e;
        } catch (Throwable) {
            throw new AcaoRecusada('Pedido inválido');
        }
    }

    private function dia(mixed $valor): string
    {
        return is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) === 1 ? $valor : throw new AcaoRecusada('Pedido inválido');
    }
}
