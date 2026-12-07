<?php

namespace App\Modules\Acompanhamento;

use App\Core\Tenancy\TenantContext;
use App\Modules\Operacao\Legado\AcaoRecusada;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Papel timbrado da receita (AC03c, ADR 0013): o arquivo fica no disco privado, na pasta do cliente
 * do contexto. No banco e nas telas vai só o nome (`modelo-{ulid}.{ext}`), nunca um caminho livre.
 */
final readonly class ModeloReceita
{
    public const TAMANHO_MAX = 10 * 1024 * 1024;

    public const MSG_TAMANHO = 'O modelo pode ter até 10 MB.';

    public const MSG_TIPO = 'Envie o modelo em PDF, PNG ou JPG (tamanho A4).';

    /** Tipo do conteúdo (lido dos bytes) => extensão gravada. */
    private const TIPOS = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg'];

    public const CONTEUDO = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg'];

    public function __construct(private TenantContext $context) {}

    public static function nomeValido(mixed $nome): bool
    {
        return is_string($nome) && preg_match('/^modelo-[0-9a-z]{26}\.(pdf|png|jpg)$/', $nome) === 1;
    }

    /** Grava o arquivo enviado e devolve o nome dele. Tipo pelos bytes (o nome e o MIME do navegador não valem). */
    public function guardar(UploadedFile $arquivo): string
    {
        if (! $arquivo->isValid() || $arquivo->getSize() > self::TAMANHO_MAX) {
            throw new AcaoRecusada($arquivo->getSize() > self::TAMANHO_MAX ? self::MSG_TAMANHO : self::MSG_TIPO);
        }
        $conteudo = (new finfo(FILEINFO_MIME_TYPE))->file($arquivo->getRealPath());
        $extensao = self::TIPOS[(string) $conteudo] ?? throw new AcaoRecusada(self::MSG_TIPO);
        $nome = 'modelo-'.strtolower((string) Str::ulid()).'.'.$extensao;
        $arquivo->storeAs($this->pasta(), $nome, 'local');

        return $nome;
    }

    public function existe(string $nome): bool
    {
        return self::nomeValido($nome) && Storage::disk('local')->exists($this->caminho($nome));
    }

    /** Apaga se existir (o legado apagava "best effort"). */
    public function apagar(string $nome): void
    {
        if (self::nomeValido($nome)) {
            Storage::disk('local')->delete($this->caminho($nome));
        }
    }

    public function caminho(string $nome): string
    {
        return $this->pasta().'/'.$nome;
    }

    private function pasta(): string
    {
        $tenant = $this->context->current() ?? throw new RuntimeException('Receituário sem cliente no contexto.');

        return 'tenants/'.$tenant->public_id.'/acompanhamento/receituario';
    }
}
