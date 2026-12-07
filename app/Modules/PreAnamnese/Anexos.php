<?php

namespace App\Modules\PreAnamnese;

use App\Core\Tenancy\TenantContext;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\PreAnamnese\Models\Arquivo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Anexos do formulário público (ADR 0014). No legado o navegador gravava direto no bucket
 * preconsulta-arquivos; aqui passa pelo servidor, que confere tamanho, tipo (pelos bytes) e envio,
 * e grava no disco privado: tenants/{public_id}/preanamnese/{envio}/{id}.{ext}.
 */
final readonly class Anexos
{
    /** 50 MB por arquivo, como o bucket do legado. */
    public const TAMANHO_MAX = 50 * 1024 * 1024;

    /** Teto por envio (o legado não tinha): segura abuso sem atrapalhar quem manda os exames. */
    public const MAX_POR_ENVIO = 40;

    /** Mensagens do form-render.js: 413 e 415 viram as frases de lá. */
    public const MSG_GRANDE = 'Arquivo grande demais. Envie pelo WhatsApp.';

    public const MSG_TIPO = 'Tipo de arquivo não aceito.';

    public const MSG_FALHA = 'Não foi possível enviar. Tente de novo.';

    /** Tipo do conteúdo (lido dos bytes) => extensão gravada. SVG e HTML nunca entram. */
    public const TIPOS = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
        'image/heic' => 'heic', 'image/heif' => 'heif',
        'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm', 'video/3gpp' => '3gp',
        'application/pdf' => 'pdf',
    ];

    public function __construct(private TenantContext $context) {}

    public function guardar(Perguntas $perguntas, string $envio, mixed $categoria, UploadedFile $arquivo): Arquivo
    {
        if (! $arquivo->isValid()) {
            throw new AcaoRecusada(self::MSG_FALHA);
        }
        if ((int) $arquivo->getSize() > self::TAMANHO_MAX) {
            throw new AcaoRecusada(self::MSG_GRANDE, 413);
        }
        $aceita = is_string($categoria) ? $perguntas->aceitaDaCategoria($categoria) : null;
        if ($aceita === null) {
            throw new AcaoRecusada(self::MSG_FALHA);
        }
        $tipo = (string) $arquivo->getMimeType();
        if (! isset(self::TIPOS[$tipo]) || ! self::aceita($aceita, $tipo)) {
            throw new AcaoRecusada(self::MSG_TIPO, 415);
        }
        if (Arquivo::query()->where('envio', $envio)->count() >= self::MAX_POR_ENVIO) {
            throw new AcaoRecusada('Limite de arquivos deste envio atingido. Envie os outros pelo WhatsApp.', 422);
        }

        $id = Str::lower((string) Str::ulid());
        $caminho = $this->pasta()."/{$envio}/{$id}.".self::TIPOS[$tipo];
        if (Storage::disk('local')->putFileAs(dirname($caminho), $arquivo, basename($caminho)) === false) {
            throw new AcaoRecusada(self::MSG_FALHA, 500);
        }

        return Arquivo::query()->create([
            'id' => $id,
            'envio' => $envio,
            'categoria' => (string) $categoria,
            'nome' => self::nomeOriginal($arquivo->getClientOriginalName()),
            'tipo' => $tipo,
            'tamanho' => (int) $arquivo->getSize(),
            'caminho' => $caminho,
        ]);
    }

    /** Apaga anexos que subiram e não entraram em nenhuma resposta (removidos, abandonados ou de página recarregada). */
    public function limparSoltos(int $horas = 24): int
    {
        $apagados = 0;
        Arquivo::query()->whereNull('resposta_id')->where('criado_em', '<', now()->subHours($horas))->orderBy('id')
            ->chunkById(200, function ($arquivos) use (&$apagados): void {
                foreach ($arquivos as $arquivo) {
                    Storage::disk('local')->delete($arquivo->caminho);
                    $arquivo->delete();
                    $apagados++;
                }
            });

        return $apagados;
    }

    /** "image/*,application/pdf" aceita image/png? */
    public static function aceita(string $aceita, string $tipo): bool
    {
        foreach (explode(',', $aceita) as $padrao) {
            $padrao = trim($padrao);
            if ($padrao === $tipo || (str_ends_with($padrao, '/*') && str_starts_with($tipo, substr($padrao, 0, -1)))) {
                return true;
            }
        }

        return false;
    }

    private static function nomeOriginal(string $nome): string
    {
        $nome = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $nome));

        return mb_substr($nome === '' ? 'arquivo' : $nome, 0, 255);
    }

    private function pasta(): string
    {
        $tenant = $this->context->current() ?? throw new RuntimeException('Anexo sem cliente no contexto.');

        return "tenants/{$tenant->public_id}/preanamnese";
    }
}
