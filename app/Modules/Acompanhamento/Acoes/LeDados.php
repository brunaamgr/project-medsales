<?php

namespace App\Modules\Acompanhamento\Acoes;

use App\Modules\Operacao\Legado\AcaoRecusada;

/**
 * Leitura dos `dados` que as telas mandam no sb.chamar: cada campo no tipo certo, ou o pedido é
 * recusado ("Pedido inválido"). As regras de negócio ficam em cada ação.
 */
trait LeDados
{
    /** @param array<string, mixed> $dados */
    private function texto(array $dados, string $campo): string
    {
        $valor = $dados[$campo] ?? null;

        return is_string($valor) ? $valor : ($valor === null ? '' : throw new AcaoRecusada('Pedido inválido'));
    }

    /** @param array<string, mixed> $dados */
    private function inteiro(array $dados, string $campo): int
    {
        $valor = $dados[$campo] ?? null;

        return is_int($valor) ? $valor : throw new AcaoRecusada('Pedido inválido');
    }

    /** @param array<string, mixed> $dados */
    private function booleano(array $dados, string $campo): bool
    {
        $valor = $dados[$campo] ?? null;

        return is_bool($valor) ? $valor : throw new AcaoRecusada('Pedido inválido');
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return list<mixed>
     */
    private function lista(array $dados, string $campo, int $maximo = 500): array
    {
        $valor = $dados[$campo] ?? null;
        if (! is_array($valor) || ! array_is_list($valor) || count($valor) > $maximo) {
            throw new AcaoRecusada('Pedido inválido');
        }

        return $valor;
    }

    /**
     * Lista de textos (ids).
     *
     * @param  array<string, mixed>  $dados
     * @return list<string>
     */
    private function ids(array $dados, string $campo): array
    {
        return array_map(fn (mixed $v): string => is_string($v) ? $v : throw new AcaoRecusada('Pedido inválido'), $this->lista($dados, $campo));
    }

    /** Nome sem espaços nas pontas e com espaços repetidos juntados (o `trim().replace(/\s+/g, " ")` do legado). */
    private function nomeLimpo(string $nome): string
    {
        return (string) preg_replace('/\s+/u', ' ', trim($nome));
    }
}
