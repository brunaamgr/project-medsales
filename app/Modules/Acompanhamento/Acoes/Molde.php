<?php

namespace App\Modules\Acompanhamento\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Acompanhamento\Models\MoldeFaixa;
use App\Modules\Acompanhamento\Models\MoldeTipo;
use App\Modules\Operacao\Legado\AcaoRecusada;
use Carbon\CarbonImmutable;

/**
 * Configurações > Molde da agenda (AC03a, ADR 0013): tipos (nome + cor) e faixas (dia da semana +
 * horário → tipo), que o lib/dados/molde-agenda.ts do legado gravava em nutri_molde_*. As validações
 * da tela (validarNomeTipo, validarCor, validarFaixaHoras) valem aqui, com as mesmas mensagens.
 */
final readonly class Molde
{
    use LeDados;

    public const MSG_SUMIU = 'Este item não existe mais. Recarregue a página.';

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array{id: string}
     */
    public function moldeCriarTipo(array $dados): array
    {
        $ordem = $this->inteiro($dados, 'ordem');
        $tipo = MoldeTipo::query()->create([
            'nome' => $this->nomeTipo($dados),
            'cor' => $this->cor($dados),
            'ordem' => max(0, min($ordem, 10000)),
            'atualizado_em' => CarbonImmutable::now(),
        ]);
        $this->audit->record('acompanhamento.molde.tipo_criado', $tipo);

        return ['id' => $tipo->id];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function moldeEditarTipo(array $dados): array
    {
        $nome = $this->nomeTipo($dados);
        $cor = $this->cor($dados);
        $tipo = $this->tipo($this->texto($dados, 'id'), self::MSG_SUMIU);
        $tipo->update(['nome' => $nome, 'cor' => $cor, 'atualizado_em' => CarbonImmutable::now()]);
        $this->audit->record('acompanhamento.molde.tipo_editado', $tipo);

        return ['ok' => true];
    }

    /**
     * Apaga o tipo e as faixas que o usavam (o cascade do legado).
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function moldeApagarTipo(array $dados): array
    {
        $tipo = $this->tipo($this->texto($dados, 'id'), self::MSG_SUMIU);
        MoldeFaixa::query()->where('tipo_id', $tipo->id)->delete();
        $this->audit->record('acompanhamento.molde.tipo_apagado', $tipo, ['nome' => $tipo->nome]);
        $tipo->delete();

        return ['ok' => true];
    }

    /**
     * A mesma faixa (horário + tipo) em vários dias de uma vez.
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function moldeCriarFaixas(array $dados): array
    {
        [$inicio, $fim] = $this->horas($dados);
        $dias = $this->dias($dados, 'diasSemana');
        $tipo = $this->tipo($this->texto($dados, 'tipoId'), 'Escolha o tipo.');
        foreach ($dias as $dia) {
            $this->criarFaixa($dia, $inicio, $fim, $tipo->id);
        }
        $this->audit->record('acompanhamento.molde.faixas_criadas', $tipo, null, ['dias' => $dias, 'inicio' => $inicio, 'fim' => $fim]);

        return ['ok' => true];
    }

    /**
     * Uma faixa só (dia, horário e tipo).
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function moldeEditarFaixa(array $dados): array
    {
        [$inicio, $fim] = $this->horas($dados);
        $dia = $this->inteiro($dados, 'diaSemana');
        if ($dia < 0 || $dia > 6) {
            throw new AcaoRecusada('Escolha o dia.');
        }
        $tipo = $this->tipo($this->texto($dados, 'tipoId'), 'Escolha o tipo.');
        $faixa = $this->faixa($this->texto($dados, 'id'));
        $faixa->update(['dia_semana' => $dia, 'hora_inicio' => $inicio, 'hora_fim' => $fim, 'tipo_id' => $tipo->id, 'atualizado_em' => CarbonImmutable::now()]);
        $this->audit->record('acompanhamento.molde.faixa_editada', $faixa);

        return ['ok' => true];
    }

    /**
     * Horário e tipo de uma faixa, sem mudar o dia (o "mudar em todos os dias com esse horário").
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function moldeEditarHorario(array $dados): array
    {
        [$inicio, $fim] = $this->horas($dados);
        $tipo = $this->tipo($this->texto($dados, 'tipoId'), 'Escolha o tipo.');
        $faixa = $this->faixa($this->texto($dados, 'id'));
        $faixa->update(['hora_inicio' => $inicio, 'hora_fim' => $fim, 'tipo_id' => $tipo->id, 'atualizado_em' => CarbonImmutable::now()]);
        $this->audit->record('acompanhamento.molde.faixa_editada', $faixa);

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function moldeApagarFaixa(array $dados): array
    {
        $faixa = $this->faixa($this->texto($dados, 'id'));
        $this->audit->record('acompanhamento.molde.faixa_apagada', $faixa);
        $faixa->delete();

        return ['ok' => true];
    }

    /**
     * Salva um horário "nos dias certos": o grupo são as faixas desse horário hoje (uma por dia).
     * Atualiza os dias que ficam, cria os dias novos e apaga os que saíram, numa transação só.
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function moldeSalvarFaixaEmDias(array $dados): array
    {
        [$inicio, $fim] = $this->horas($dados);
        $tipo = $this->tipo($this->texto($dados, 'tipoId'), 'Escolha o tipo.');
        $dias = $this->dias($dados, 'dias');
        $ids = array_values(array_unique($this->ids($dados, 'grupo')));
        $grupo = MoldeFaixa::query()->whereKey($ids)->lockForUpdate()->get();
        if ($grupo->count() !== count($ids)) {
            throw new AcaoRecusada(self::MSG_SUMIU, 404);
        }

        $agora = CarbonImmutable::now();
        $porDia = [];
        foreach ($grupo as $faixa) {
            if (in_array($faixa->dia_semana, $dias, true) && ! isset($porDia[$faixa->dia_semana])) {
                $faixa->update(['hora_inicio' => $inicio, 'hora_fim' => $fim, 'tipo_id' => $tipo->id, 'atualizado_em' => $agora]);
                $porDia[$faixa->dia_semana] = true;
            } else {
                $faixa->delete();
            }
        }
        foreach ($dias as $dia) {
            if (! isset($porDia[$dia])) {
                $this->criarFaixa($dia, $inicio, $fim, $tipo->id);
            }
        }
        $this->audit->record('acompanhamento.molde.faixa_editada', $tipo, null, ['dias' => $dias, 'inicio' => $inicio, 'fim' => $fim]);

        return ['ok' => true];
    }

    private function criarFaixa(int $dia, string $inicio, string $fim, string $tipoId): void
    {
        MoldeFaixa::query()->create(['dia_semana' => $dia, 'hora_inicio' => $inicio, 'hora_fim' => $fim, 'tipo_id' => $tipoId, 'atualizado_em' => CarbonImmutable::now()]);
    }

    /** @param array<string, mixed> $dados */
    private function nomeTipo(array $dados): string
    {
        $nome = $this->nomeLimpo($this->texto($dados, 'nome'));
        if (mb_strlen($nome) < 2) {
            throw new AcaoRecusada('Dê um nome ao tipo.');
        }
        if (mb_strlen($nome) > 60) {
            throw new AcaoRecusada('Nome muito longo (até 60 letras).');
        }

        return $nome;
    }

    /** @param array<string, mixed> $dados */
    private function cor(array $dados): string
    {
        $cor = mb_strtolower(trim($this->texto($dados, 'cor')));

        return preg_match('/^#[0-9a-f]{6}$/', $cor) === 1 ? $cor : throw new AcaoRecusada('Escolha uma cor.');
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{0: string, 1: string}
     */
    private function horas(array $dados): array
    {
        $inicio = trim($this->texto($dados, 'horaInicio'));
        $fim = trim($this->texto($dados, 'horaFim'));
        $certo = fn (string $h): bool => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $h) === 1;
        if (! $certo($inicio) || ! $certo($fim)) {
            throw new AcaoRecusada('Informe o horário de início e de fim.');
        }
        if ($inicio >= $fim) {
            throw new AcaoRecusada('O fim tem de ser depois do início.');
        }

        return [$inicio, $fim];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return list<int>
     */
    private function dias(array $dados, string $campo): array
    {
        $dias = [];
        foreach ($this->lista($dados, $campo, 7) as $d) {
            if (! is_int($d)) {
                throw new AcaoRecusada('Pedido inválido');
            }
            if ($d >= 0 && $d <= 6) {
                $dias[$d] = $d;
            }
        }
        if ($dias === []) {
            throw new AcaoRecusada('Escolha pelo menos um dia.');
        }
        ksort($dias);

        return array_values($dias);
    }

    private function tipo(string $id, string $mensagem): MoldeTipo
    {
        return MoldeTipo::query()->whereKey($id)->first() ?? throw new AcaoRecusada($mensagem, $mensagem === self::MSG_SUMIU ? 404 : 422);
    }

    private function faixa(string $id): MoldeFaixa
    {
        return MoldeFaixa::query()->whereKey($id)->first() ?? throw new AcaoRecusada(self::MSG_SUMIU, 404);
    }
}
