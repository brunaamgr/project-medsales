<?php

namespace App\Modules\PreAnamnese\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\TenantContext;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\PreAnamnese\Anexos;
use App\Modules\PreAnamnese\Conferencia;
use App\Modules\PreAnamnese\Envio;
use App\Modules\PreAnamnese\Models\Arquivo;
use App\Modules\PreAnamnese\Models\Resposta;
use App\Modules\PreAnamnese\Models\Versao;
use App\Modules\PreAnamnese\PaginaPreAnamnese;
use App\Modules\PreAnamnese\Perguntas;
use App\Shared\Support\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;

/**
 * Formulário público da pré-anamnese (ADR 0014), sem login. O cliente vem do endereço; o envio vem
 * assinado na página. Legado: o form-render.js gravava direto no Supabase com a chave anônima.
 */
final readonly class PreAnamnesePublicoController
{
    public function __construct(private TenantContext $context) {}

    public function pagina(PaginaPreAnamnese $pagina): Response
    {
        return $pagina->formulario();
    }

    public function arquivo(Request $request, Anexos $anexos): JsonResponse
    {
        $envio = $this->envio($request);
        if ($envio === null) {
            return response()->json(['erro' => Conferencia::MSG_ENVIO], 422);
        }
        $arquivo = $request->file('arquivo');
        if (! $arquivo instanceof UploadedFile) {
            // Acima do post_max_size do PHP o arquivo nem chega: é "grande demais".
            return response()->json(['erro' => Anexos::MSG_GRANDE], (int) $request->server('CONTENT_LENGTH') > Anexos::TAMANHO_MAX ? 413 : 422);
        }
        try {
            $novo = $anexos->guardar(new Perguntas(Versao::atual()->dados ?? []), $envio, $request->input('categoria'), $arquivo);
        } catch (AcaoRecusada $e) {
            return response()->json(['erro' => $e->getMessage()], $e->status);
        }

        return response()->json(['path' => $novo->id]);
    }

    public function enviar(Request $request, Conferencia $conferencia, AuditLogger $audit): JsonResponse
    {
        $envio = $this->envio($request);
        $versao = Versao::atual();
        if ($envio === null || $versao === null) {
            return response()->json(['erro' => Conferencia::MSG_ENVIO], 422);
        }
        try {
            $ok = $conferencia->conferir(new Perguntas($versao->dados), $request->only(['nome', 'cpf', 'respostas']), $envio);
        } catch (AcaoRecusada $e) {
            return response()->json(['erro' => $e->getMessage()], $e->status);
        }

        Transaction::run(function () use ($ok, $versao, $envio, $audit): void {
            $resposta = Resposta::query()->create(['nome' => $ok['nome'], 'cpf' => $ok['cpf'], 'respostas' => $ok['respostas'], 'versao' => $versao->numero]);
            if ($ok['arquivos'] !== []) {
                Arquivo::query()->where('envio', $envio)->whereNull('resposta_id')
                    ->whereIn('id', array_map(fn (Arquivo $a): string => $a->id, $ok['arquivos']))
                    ->update(['resposta_id' => $resposta->id]);
            }
            // Sem nome, CPF nem respostas: só que chegou uma pré-anamnese.
            $audit->record('preanamnese.resposta.recebida', $resposta, null, ['versao' => $versao->numero, 'anexos' => count($ok['arquivos'])]);
        });

        return response()->json(['ok' => true]);
    }

    private function envio(Request $request): ?string
    {
        $tenant = $this->context->current();

        return $tenant === null ? null : Envio::abrir($tenant, $request->input('envio'));
    }
}
