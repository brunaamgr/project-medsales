<?php

namespace App\Modules\Acompanhamento\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Modules\Acompanhamento\ModeloReceita;
use App\Modules\Acompanhamento\Models\Receituario;
use App\Modules\Operacao\Legado\AcaoRecusada;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Papel timbrado da receita (AC03c, ADR 0013): o que o legado fazia no Storage do Supabase.
 * Enviar e apagar pedem a permissão das Configurações; abrir, a de ver o Acompanhamento (a
 * receita da consulta usa o modelo). Tudo na pasta do cliente do contexto.
 */
final readonly class ReceituarioModeloController
{
    public function __construct(private ModeloReceita $modelo, private AuditLogger $audit) {}

    public function enviar(Request $request): JsonResponse
    {
        $arquivo = $request->file('arquivo');
        if (! $arquivo instanceof UploadedFile) {
            return response()->json(['erro' => ModeloReceita::MSG_TIPO], 422);
        }
        try {
            $nome = $this->modelo->guardar($arquivo);
        } catch (AcaoRecusada $e) {
            return response()->json(['erro' => $e->getMessage()], $e->status);
        }
        $this->audit->record('acompanhamento.receituario.modelo_enviado', null, null, ['arquivo' => $nome]);

        return response()->json(['caminho' => $nome]);
    }

    public function abrir(string $arquivo): StreamedResponse
    {
        abort_unless($this->modelo->existe($arquivo), 404);
        $extensao = pathinfo($arquivo, PATHINFO_EXTENSION);

        return Storage::disk('local')->response($this->modelo->caminho($arquivo), $arquivo, [
            'Content-Type' => ModeloReceita::CONTEUDO[$extensao] ?? 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Apaga um modelo que não está em uso (o "best effort" do legado: sumido também é ok). */
    public function apagar(string $arquivo): JsonResponse
    {
        abort_unless(ModeloReceita::nomeValido($arquivo), 404);
        if (Receituario::query()->where('modelo_caminho', $arquivo)->exists()) {
            return response()->json(['erro' => 'Este modelo está em uso. Troque ou volte ao padrão antes.'], 422);
        }
        $this->modelo->apagar($arquivo);

        return response()->json(null);
    }
}
