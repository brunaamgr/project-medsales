<?php

namespace App\Modules\Operacao\Pinhabel\Importacao;

use RuntimeException;

/** Desfaz a transação da simulação (PB12 e PB13), levando o relatório do que teria sido gravado. */
final class SimulacaoDesfeita extends RuntimeException
{
    /** @param array<string, mixed> $resultado relatório da importação (PB12) ou da Equipe (PB13) */
    public function __construct(public readonly array $resultado)
    {
        parent::__construct('Simulação desfeita.');
    }
}
