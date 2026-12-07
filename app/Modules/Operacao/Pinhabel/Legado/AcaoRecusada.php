<?php

namespace App\Modules\Operacao\Pinhabel\Legado;

use RuntimeException;

/** Erro de uma ação do painel copiado: vira {erro: mensagem} com o status dado, como o legado mostrava no toast. */
final class AcaoRecusada extends RuntimeException
{
    public function __construct(string $mensagem, public readonly int $status = 422)
    {
        parent::__construct($mensagem);
    }
}
