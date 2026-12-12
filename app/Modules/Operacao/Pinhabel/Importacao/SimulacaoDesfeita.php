<?php

namespace App\Modules\Operacao\Pinhabel\Importacao;

use RuntimeException;

/** Desfaz a transação da simulação do PB12, levando o relatório do que teria sido gravado. */
final class SimulacaoDesfeita extends RuntimeException
{
    /** @param array{gravados: array<string, int>, avisos: list<string>} $resultado */
    public function __construct(public readonly array $resultado)
    {
        parent::__construct('Simulação desfeita.');
    }
}
