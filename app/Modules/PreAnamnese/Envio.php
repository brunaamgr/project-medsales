<?php

namespace App\Modules\PreAnamnese;

use App\Core\Tenancy\Models\Tenant;
use Illuminate\Support\Str;

/**
 * Código de um envio do formulário público (ADR 0014). No legado era o ENVIO_ID que o navegador inventava
 * no primeiro anexo; aqui vem na página, assinado com a chave do app e preso ao cliente, e vale 24 h.
 * Os anexos sobem com ele e só o envio com o mesmo código fica com eles.
 */
final class Envio
{
    public const VALIDADE = 86400;

    public static function novo(Tenant $tenant): string
    {
        $id = Str::lower((string) Str::ulid());
        $quando = time();

        return "{$id}.{$quando}.".self::assinar($tenant, $id, $quando);
    }

    /** O ULID do envio, se o código é deste cliente, está íntegro e não venceu. */
    public static function abrir(Tenant $tenant, mixed $codigo): ?string
    {
        if (! is_string($codigo) || preg_match('/^([0-9a-z]{26})\.(\d{1,12})\.([0-9a-f]{64})$/', $codigo, $m) !== 1) {
            return null;
        }
        $quando = (int) $m[2];
        if (! hash_equals(self::assinar($tenant, $m[1], $quando), $m[3]) || time() - $quando > self::VALIDADE || $quando > time() + 60) {
            return null;
        }

        return $m[1];
    }

    private static function assinar(Tenant $tenant, string $id, int $quando): string
    {
        return hash_hmac('sha256', "preanamnese|{$tenant->id}|{$id}|{$quando}", config()->string('app.key'));
    }
}
