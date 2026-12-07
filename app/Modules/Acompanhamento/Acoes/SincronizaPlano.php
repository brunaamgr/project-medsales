<?php

namespace App\Modules\Acompanhamento\Acoes;

use App\Modules\Acompanhamento\Models\PlanoItem;
use Normalizer;

/**
 * Abas e rotinas do formulário da paciente no plano do atendimento (o sincronizarAbas do
 * lib/dados/plano.ts do legado). Usado pelo Novo atendimento (AC02b) e pela troca de formulário
 * da ficha (AC04a): todas as abas do formulário ficam no plano, com a frequência configurada, e as
 * rotinas fixas do formulário ficam ativas.
 */
trait SincronizaPlano
{
    private const CATEGORIAS = ['dieta', 'suplemento', 'medicacao', 'treino', 'hidratacao', 'sono', 'habito'];

    private const FREQUENCIAS = ['diaria', 'semanal', 'mensal', 'unica', 'quando'];

    private const DURACAO_PADRAO = 'Até o fim do programa';

    /**
     * Todas as abas do formulário escolhido ficam no plano; a frequência configurada na aba vale.
     *
     * @param  array{paciente_id: string, acompanhamento_id: string}  $base
     * @param  list<array{id: string, bloco: bool, frequencia: string|null}>  $abas
     */
    private function sincronizarAbas(array $base, array $abas): void
    {
        $existentes = PlanoItem::query()->where('acompanhamento_id', $base['acompanhamento_id'])->get();
        $proxima = ((int) $existentes->max('ordem')) + ($existentes->isEmpty() ? 0 : 1);
        foreach ($abas as $aba) {
            $atual = $existentes->first(fn (PlanoItem $l): bool => $l->tipo === 'aba' && $l->aba_id === $aba['id']);
            // Anexo (bloco pronto) sem frequência configurada: "quando acontecer".
            $frequencia = $aba['frequencia'] ?? ($atual->frequencia ?? ($aba['bloco'] ? 'quando' : 'semanal'));
            if ($atual !== null) {
                if ($atual->frequencia !== $frequencia) {
                    $atual->update(['frequencia' => $frequencia, 'vezes_semana' => null]);
                }

                continue;
            }
            PlanoItem::query()->create([
                ...$base, 'tipo' => 'aba', 'aba_id' => $aba['id'], 'categoria' => null, 'titulo' => null, 'detalhe' => null,
                'vezes_semana' => null, 'horario' => null, 'frequencia' => $frequencia, 'ativo' => true, 'ordem' => $proxima++,
                'duracao' => self::DURACAO_PADRAO,
            ]);
        }
    }

    /**
     * Rotinas fixas do formulário: cada uma ativa no plano, igual à configuração (a mesma rotina é
     * reconhecida pelo título, como o chaveDeItem do legado).
     *
     * @param  array{paciente_id: string, acompanhamento_id: string}  $base
     * @param  list<array{categoria: string, titulo: string, detalhe: string|null, vezes_semana: int, horario: string|null}>  $rotinas
     */
    private function sincronizarRotinasDoFormulario(array $base, array $rotinas): void
    {
        $ativas = PlanoItem::query()->where('acompanhamento_id', $base['acompanhamento_id'])->where('tipo', 'rotina')->where('ativo', true)->get();
        foreach ($rotinas as $k => $rot) {
            $semanal = $rot['vezes_semana'] < 7;
            $campos = ['detalhe' => $rot['detalhe'], 'frequencia' => $semanal ? 'semanal' : 'diaria', 'vezes_semana' => $semanal ? $rot['vezes_semana'] : null, 'horario' => $rot['horario']];
            $igual = $ativas->first(fn (PlanoItem $l): bool => $l->titulo !== null && $this->chaveDeItem($l->titulo) === $this->chaveDeItem($rot['titulo']));
            if ($igual !== null) {
                $igual->update($campos);

                continue;
            }
            // As do formulário vêm primeiro no app (ordem negativa).
            PlanoItem::query()->create([
                ...$base, 'tipo' => 'rotina', 'aba_id' => null, 'categoria' => $rot['categoria'], 'titulo' => $rot['titulo'],
                ...$campos, 'ativo' => true, 'ordem' => -1000 + $k, 'duracao' => self::DURACAO_PADRAO,
            ]);
        }
    }

    /**
     * @param  array<mixed>  $form
     * @return list<array{id: string, bloco: bool, frequencia: string|null}>
     */
    private function abasDo(array $form): array
    {
        $abas = [];
        foreach (is_array($form['abas'] ?? null) ? $form['abas'] : [] as $a) {
            if (! is_array($a) || ! is_string($a['id'] ?? null) || $a['id'] === '') {
                continue;
            }
            $frequencia = $a['frequencia'] ?? null;
            $abas[] = ['id' => $a['id'], 'bloco' => isset($a['bloco']) && $a['bloco'] !== '', 'frequencia' => is_string($frequencia) && in_array($frequencia, self::FREQUENCIAS, true) ? $frequencia : null];
        }

        return $abas;
    }

    /**
     * @param  array<mixed>  $form
     * @return list<array{categoria: string, titulo: string, detalhe: string|null, vezes_semana: int, horario: string|null}>
     */
    private function rotinasDo(array $form): array
    {
        $rotinas = [];
        foreach (is_array($form['rotinas'] ?? null) ? $form['rotinas'] : [] as $r) {
            if (! is_array($r) || ! is_string($r['titulo'] ?? null) || trim($r['titulo']) === '') {
                continue;
            }
            $vezes = is_int($r['vezes_semana'] ?? null) && $r['vezes_semana'] >= 1 && $r['vezes_semana'] <= 7 ? $r['vezes_semana'] : 7;
            $rotinas[] = [
                'categoria' => is_string($r['categoria'] ?? null) && in_array($r['categoria'], self::CATEGORIAS, true) ? $r['categoria'] : 'habito',
                'titulo' => trim($r['titulo']),
                'detalhe' => is_string($r['detalhe'] ?? null) && trim($r['detalhe']) !== '' ? trim($r['detalhe']) : null,
                'vezes_semana' => $vezes,
                'horario' => is_string($r['horario'] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $r['horario']) === 1 ? $r['horario'] : null,
            ];
        }

        return $rotinas;
    }

    /** A mesma conduta: título em minúsculas, sem acento e sem espaços sobrando (chaveDeItem do legado). */
    private function chaveDeItem(string $titulo): string
    {
        $t = (string) Normalizer::normalize($titulo, Normalizer::FORM_D);

        return (string) preg_replace('/\s+/u', ' ', trim(mb_strtolower((string) preg_replace('/[\x{0300}-\x{036f}]/u', '', $t))));
    }
}
