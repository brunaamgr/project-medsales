<?php

namespace App\Modules\PainelControle\Crm;

use RuntimeException;

/** Falha ao ler o Kommo, com mensagem que pode aparecer na tela (sem token nem dado de lead). */
final class FalhaKommo extends RuntimeException {}
