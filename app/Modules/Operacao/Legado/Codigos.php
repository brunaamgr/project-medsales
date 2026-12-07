<?php

namespace App\Modules\Operacao\Legado;

use App\Modules\Operacao\Models\Counter;
use Illuminate\Database\Eloquent\Model;

/**
 * Códigos sequenciais do legado (P0001, CONS0001, SA/SP/SC, RC...), por cliente e por prefixo.
 * O contador nasce do maior código já gravado (dados importados continuam a sequência) e é travado
 * até o fim da transação: dois agendamentos ao mesmo tempo nunca pegam o mesmo número.
 */
final class Codigos
{
    /**
     * Próximo código do prefixo. As fontes são as tabelas onde o código pode estar (no legado,
     * o orçamento e o pacote dividem a mesma sequência).
     *
     * @param  class-string<Model>|array<class-string<Model>, string>  $fontes  modelo, ou modelo => coluna
     */
    public static function proximo(string $prefixo, string|array $fontes): string
    {
        $nome = "op:{$prefixo}";
        $fontes = is_string($fontes) ? [$fontes => 'codigo'] : $fontes;

        if (! Counter::query()->where('name', $nome)->exists()) {
            $maior = 0;
            foreach ($fontes as $modelo => $coluna) {
                foreach ($modelo::query()->where($coluna, 'like', $prefixo.'%')->pluck($coluna) as $codigo) {
                    if (is_string($codigo) && preg_match('/^'.preg_quote($prefixo, '/').'(\d+)$/', $codigo, $m) === 1) {
                        $maior = max($maior, (int) $m[1]);
                    }
                }
            }
            Counter::query()->firstOrCreate(['name' => $nome], ['value' => $maior]);
        }

        return $prefixo.str_pad((string) Counter::next($nome), 4, '0', STR_PAD_LEFT);
    }
}
