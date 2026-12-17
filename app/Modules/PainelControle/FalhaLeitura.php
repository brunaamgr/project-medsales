<?php

namespace App\Modules\PainelControle;

use RuntimeException;

/** Falha ao ler o Kommo ou o Google, com mensagem que pode aparecer na tela (sem token, chave nem dado de lead). */
final class FalhaLeitura extends RuntimeException {}
