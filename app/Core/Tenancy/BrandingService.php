<?php

namespace App\Core\Tenancy;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\Models\Tenant;
use App\Shared\Support\Color;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class BrandingService
{
    public const MAX_BYTES = 1024 * 1024;

    public const MAX_SIDE = 512;

    private const MIMES = ['image/png', 'image/jpeg', 'image/webp'];

    public function __construct(private AuditLogger $audit, private TenantContext $context) {}

    public function update(Tenant $tenant, string $color, ?string $shortName, ?UploadedFile $logo, bool $removeLogo): void
    {
        if (! Color::isValid($color)) {
            throw ValidationException::withMessages(['color' => 'Informe uma cor no formato #RRGGBB.']);
        }

        $settings = $tenant->settings ?? [];
        /** @var array<string, mixed> $branding */
        $branding = is_array($settings['branding'] ?? null) ? $settings['branding'] : [];
        $before = $branding;
        $old = $branding['logo'] ?? null;

        $branding['color'] = Color::normalize($color);
        $branding['short_name'] = trim((string) $shortName);

        if ($logo !== null) {
            $branding['logo'] = $this->storeLogo($tenant, $logo);
        } elseif ($removeLogo) {
            unset($branding['logo']);
        }

        $branding['version'] = (int) ($branding['version'] ?? 0) + 1;
        $settings['branding'] = $branding;
        $tenant->update(['settings' => $settings]);

        if (is_string($old) && $old !== ($branding['logo'] ?? null)) {
            Storage::disk('local')->delete($old);
        }

        $changes = [
            'cor' => $branding['color'],
            'logo' => $logo !== null ? 'novo' : ($removeLogo ? 'removido' : 'mantido'),
        ];

        // Na auditoria do cliente e, se veio do painel, também na da plataforma.
        if ($this->context->isPlatform()) {
            $this->audit->record('platform.tenant.branding', $tenant, ['cor' => $before['color'] ?? null], $changes);
        }

        $this->context->run($tenant, fn () => $this->audit->record('tenant.branding.updated', $tenant, ['cor' => $before['color'] ?? null], $changes));
    }

    /**
     * O arquivo enviado nunca é guardado como veio: é decodificado e regravado como PNG.
     * Isso descarta metadados e qualquer conteúdo escondido. SVG não é aceito (pode carregar script).
     */
    private function storeLogo(Tenant $tenant, UploadedFile $file): string
    {
        $error = fn (string $message) => ValidationException::withMessages(['logo' => $message]);

        if (! $file->isValid() || $file->getSize() > self::MAX_BYTES) {
            throw $error('Envie uma imagem de até 1 MB.');
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $info = @getimagesize($file->getRealPath());

        if (! in_array($mime, self::MIMES, true) || $info === false || $info[0] < 16 || $info[1] < 16 || $info[0] > 4000 || $info[1] > 4000) {
            throw $error('Use PNG, JPG ou WebP, entre 16 e 4000 pixels.');
        }

        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if ($source === false) {
            throw $error('Não foi possível ler a imagem.');
        }

        $scale = min(1, self::MAX_SIDE / max($info[0], $info[1]));
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);

        ob_start();
        imagepng($canvas, null, 9);
        $png = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($canvas);

        $path = "tenants/{$tenant->public_id}/branding/".Str::uuid().'.png';
        Storage::disk('local')->put($path, $png);

        return $path;
    }
}
