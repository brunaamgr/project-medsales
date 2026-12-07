<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use Illuminate\Support\Facades\Auth;

/** Leitura dos dados que as telas copiadas da Pinhabel mandam (JSON livre) e o que as ações usam. */
trait Dados
{
    /** @param array<string, mixed> $dados */
    private function texto(array $dados, string $campo, int $max = 255): ?string
    {
        $valor = $dados[$campo] ?? null;
        if (! is_scalar($valor)) {
            return null;
        }
        $texto = trim((string) $valor);
        if (mb_strlen($texto) > $max) {
            throw new AcaoRecusada("{$campo}: no máximo {$max} caracteres");
        }

        return $texto === '' ? null : $texto;
    }

    /** @param array<string, mixed> $dados */
    private function inteiro(array $dados, string $campo, int $padrao = 0): int
    {
        $valor = $dados[$campo] ?? null;

        return is_numeric($valor) && (int) $valor !== 0 ? max(-1000000, min(1000000, (int) $valor)) : $padrao;
    }

    /** Valor em reais como o legado: Number(v) || 0 (casas: 2 em reais, 3 em mg). */
    private function numero(mixed $valor, int $casas = 2): float
    {
        $n = is_numeric($valor) ? (float) $valor : 0.0;

        return abs($n) > 9999999999 ? throw new AcaoRecusada('valor inválido') : round($n, $casas);
    }

    /** numeroBR do legado: número, "R$ 1.234,56" ou "700"; o que não for número vira 0. */
    private function numeroBR(mixed $valor, int $casas = 2): float
    {
        if (is_int($valor) || is_float($valor)) {
            return $this->numero($valor, $casas);
        }
        $texto = (string) preg_replace('/r\$|\s/i', '', is_scalar($valor) ? (string) $valor : '');
        if (str_contains($texto, ',')) {
            $texto = str_replace(['.', ','], ['', '.'], $texto);
        }

        return $this->numero(is_numeric($texto) ? (float) $texto : 0, $casas);
    }

    /** Data do legado (AAAA-MM-DD ou DD/MM/AAAA) em AAAA-MM-DD; vazio = null. */
    private function data(mixed $valor): ?string
    {
        $texto = trim(is_scalar($valor) ? (string) $valor : '');
        if ($texto === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $texto, $m) === 1) {
            [$a, $mes, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $texto, $m) === 1) {
            [$d, $mes, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            throw new AcaoRecusada('data inválida: '.mb_substr($texto, 0, 20));
        }

        return checkdate($mes, $d, $a) ? sprintf('%04d-%02d-%02d', $a, $mes, $d) : throw new AcaoRecusada('data inválida: '.$texto);
    }

    /** Hoje no fuso da clínica (hojeISO do legado). */
    private static function hoje(): string
    {
        return now('America/Sao_Paulo')->toDateString();
    }

    /** Comparação do legado: sem espaços nas pontas e em minúsculas (acento conta). */
    private static function norm(mixed $valor): string
    {
        return mb_strtolower(trim(is_scalar($valor) ? (string) $valor : ''));
    }

    /** Quem está logada (o "operador" do legado). */
    private function operador(): ?string
    {
        $user = Auth::user();

        return $user instanceof User ? $user->name : null;
    }
}
