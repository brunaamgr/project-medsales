<?php

namespace App\Modules\PainelComercial\Http\Controllers;

use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** O que as telas do Painel Comercial têm em comum: o mês do endereço e o formato das respostas. */
trait Respostas
{
    private const MES = '/^20\d{2}-(0[1-9]|1[0-2])$/';

    /** Variável CSS das páginas => papel da cor do cliente. */
    private const CORES = ['--gold' => 'cor', '--gold-light' => 'clara', '--gold-dark' => 'escura'];

    private function mes(Request $request): string
    {
        $mes = $request->query('mes');

        return is_string($mes) && preg_match(self::MES, $mes) === 1 ? $mes : $this->hoje()->format('Y-m');
    }

    private function hoje(): CarbonInterface
    {
        return now(config()->string('app.display_timezone'));
    }

    /** @param array<string, mixed> $dados */
    private function responder(array $dados): JsonResponse
    {
        return response()->json(['ok' => true] + $dados)->header('Cache-Control', 'no-store, private');
    }

    private function erro(string $mensagem, int $status): JsonResponse
    {
        return response()->json(['ok' => false, 'erro' => $mensagem], $status);
    }
}
