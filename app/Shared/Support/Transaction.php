<?php

namespace App\Shared\Support;

use Closure;
use Illuminate\Support\Facades\DB;

/** Transação para os módulos, que não podem usar o facade DB (pula o escopo de tenant). */
final class Transaction
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(Closure $callback): mixed
    {
        return DB::transaction($callback);
    }

    /**
     * Roda depois que a transação atual for gravada (ou já, se não houver transação).
     * Para efeitos fora do banco, como chamar um serviço externo.
     *
     * @param  Closure(): void  $callback
     */
    public static function afterCommit(Closure $callback): void
    {
        DB::afterCommit($callback);
    }
}
