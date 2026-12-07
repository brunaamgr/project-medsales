<?php

namespace App\Modules\Acompanhamento\Acoes;

use App\Modules\Acompanhamento\Models\Acompanhamento;
use App\Modules\Acompanhamento\Models\AtendFormulario;
use App\Modules\Acompanhamento\Models\Consulta;
use App\Modules\Acompanhamento\Models\Exame;
use App\Modules\Acompanhamento\Models\Paciente;
use App\Modules\Acompanhamento\Models\PlanoItem;
use App\Modules\Acompanhamento\Models\PlanoRegistro;
use App\Modules\Acompanhamento\Models\ProximoPasso;
use App\Modules\Acompanhamento\Models\RespostaAba;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * As leituras do carregarFicha do legado (lib/dados/paciente.ts), juntas: a paciente, os
 * atendimentos, o plano ativo, as marcações e as respostas dos últimos 120 dias, os passos em
 * aberto, os exames e as datas das consultas. A montagem (adesão, calendário, "o que mudou")
 * continua na tela, igual à de produção. Usado pela ficha (AC04a) e pelo Novo atendimento (AC02b).
 */
trait DadosDaFicha
{
    /** JANELA_REGISTROS_DIAS do legado. */
    private const JANELA_REGISTROS_DIAS = 120;

    /** @return array<string, mixed> */
    private function dadosFicha(Paciente $p): array
    {
        $id = $p->id;
        $desde = CarbonImmutable::now(config()->string('app.display_timezone', 'America/Sao_Paulo'))
            ->subDays(self::JANELA_REGISTROS_DIAS)->format('Y-m-d');
        $atendimentoDaFoto = AtendFormulario::query()->where('paciente_id', $id)->pluck('acompanhamento_id', 'id');

        return [
            'paciente' => [
                'id' => $p->id, 'nome' => $p->nome, 'email' => $p->email, 'whatsapp' => $p->whatsapp, 'nascimento' => $p->nascimento,
                'arquivada' => (bool) $p->arquivada, 'app_liberado' => (bool) $p->app_liberado, 'conta_ativa' => $p->user_id !== null,
            ],
            'acompanhamentos' => Acompanhamento::query()->where('paciente_id', $id)->orderBy('id')->get()->map(fn (Acompanhamento $a): array => [
                'id' => $a->id, 'paciente_id' => $a->paciente_id, 'inicio' => $a->inicio->format('Y-m-d'), 'fim' => $a->fim->format('Y-m-d'),
                'status' => $a->status, 'modalidade' => $a->modalidade,
            ])->values()->all(),
            'itens' => PlanoItem::query()->where('paciente_id', $id)->where('ativo', true)->orderBy('id')->get()->map(fn (PlanoItem $i): array => [
                'id' => $i->id, 'paciente_id' => $i->paciente_id, 'acompanhamento_id' => $i->acompanhamento_id, 'tipo' => $i->tipo,
                'aba_id' => $i->aba_id, 'categoria' => $i->categoria, 'titulo' => $i->titulo, 'frequencia' => $i->frequencia,
                'vezes_semana' => $i->vezes_semana, 'ativo' => (bool) $i->ativo, 'plano_id' => $i->plano_id, 'duracao' => $i->duracao,
            ])->values()->all(),
            'registros' => PlanoRegistro::query()->where('paciente_id', $id)->where('feito', true)->whereDate('periodo', '>=', $desde)
                ->orderBy('item_id')->orderBy('periodo')->get()->map(fn (PlanoRegistro $r): array => [
                    'paciente_id' => $r->paciente_id, 'item_id' => $r->item_id, 'periodo' => $this->diaIso($r->periodo),
                    'feito' => (bool) $r->feito, 'registrado_em' => $this->instanteIso($r->registrado_em),
                ])->values()->all(),
            // Cada resposta já com o atendimento (pela foto do formulário), como o legado montava.
            'respostas' => RespostaAba::query()->where('paciente_id', $id)->whereDate('periodo', '>=', $desde)
                ->orderBy('atend_formulario_id')->orderBy('aba_id')->orderBy('periodo')->get()
                ->filter(fn (RespostaAba $r): bool => isset($atendimentoDaFoto[$r->atend_formulario_id]))
                ->map(fn (RespostaAba $r): array => [
                    'paciente_id' => $r->paciente_id, 'acompanhamento_id' => $atendimentoDaFoto[$r->atend_formulario_id],
                    'aba_id' => $r->aba_id, 'periodo' => $this->diaIso($r->periodo), 'enviada_em' => $this->instanteIso($r->enviada_em),
                ])->values()->all(),
            'passos' => ProximoPasso::query()->where('paciente_id', $id)->whereNull('concluido_em')->orderBy('id')->get()->map(fn (ProximoPasso $s): array => [
                'id' => $s->id, 'paciente_id' => $s->paciente_id, 'descricao' => $s->descricao, 'prazo' => $this->diaIso($s->prazo),
                'tipo' => $s->tipo, 'concluido_em' => $this->instanteIso($s->concluido_em),
            ])->values()->all(),
            'exames' => Exame::query()->where('paciente_id', $id)->orderBy('id')->get()->map(fn (Exame $e): array => [
                'id' => $e->id, 'status' => $e->status, 'criado_em' => $this->instanteIso($e->criado_em),
            ])->values()->all(),
            'consultas' => Consulta::query()->where('paciente_id', $id)->orderBy('id')->get()->map(fn (Consulta $c): array => [
                'id' => $c->id, 'data' => $c->data->format('Y-m-d'),
            ])->values()->all(),
        ];
    }

    private function diaIso(mixed $valor): ?string
    {
        return $valor instanceof DateTimeInterface ? $valor->format('Y-m-d') : (is_string($valor) && $valor !== '' ? substr($valor, 0, 10) : null);
    }

    /** Instante em ISO (UTC), como o Postgres devolvia o timestamptz. */
    private function instanteIso(mixed $valor): ?string
    {
        return $valor instanceof DateTimeInterface ? CarbonImmutable::instance($valor)->utc()->format('Y-m-d\TH:i:sP') : null;
    }
}
