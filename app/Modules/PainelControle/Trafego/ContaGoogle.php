<?php

namespace App\Modules\PainelControle\Trafego;

use App\Core\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Conta de serviço do Google que lê a planilha do Google Ads do cliente (GE2, ADR 0022).
 * Fica no cadastro do cliente, com a chave cifrada, e só a plataforma edita.
 */
final readonly class ContaGoogle
{
    private const CHAVE = 'painelcontrole_google_ads';

    public function __construct(public string $email, public string $chave, public string $planilha) {}

    /** Lê o arquivo JSON que o Google entrega ao criar a chave. Só o e-mail e a chave privada são usados. */
    public static function doArquivo(string $json, string $planilha): ?self
    {
        $dados = json_decode($json, true);
        $email = is_array($dados) ? ($dados['client_email'] ?? null) : null;
        $chave = is_array($dados) ? ($dados['private_key'] ?? null) : null;
        if (! is_string($email) || ! str_ends_with($email, '.gserviceaccount.com') || ! is_string($chave) || openssl_pkey_get_private($chave) === false) {
            return null;
        }

        return new self($email, $chave, $planilha);
    }

    /** Aceita o endereço da planilha ou só o código dela. */
    public static function codigoDaPlanilha(string $texto): ?string
    {
        $texto = trim($texto);
        if (preg_match('#\Ahttps://docs\.google\.com/spreadsheets/d/([A-Za-z0-9_-]{20,100})(?:[/?\#]|\z)#', $texto, $m) === 1) {
            return $m[1];
        }

        return preg_match('/\A[A-Za-z0-9_-]{20,100}\z/', $texto) === 1 ? $texto : null;
    }

    public static function de(Tenant $tenant): ?self
    {
        $raw = is_array($tenant->settings) ? ($tenant->settings[self::CHAVE] ?? null) : null;
        if (! is_array($raw) || ! is_string($raw['email'] ?? null) || ! is_string($raw['chave'] ?? null) || ! is_string($raw['planilha'] ?? null)) {
            return null;
        }
        try {
            return new self($raw['email'], Crypt::decryptString($raw['chave']), $raw['planilha']);
        } catch (Throwable) {
            return null;
        }
    }

    public function salvar(Tenant $tenant): void
    {
        $settings = is_array($tenant->settings) ? $tenant->settings : [];
        $settings[self::CHAVE] = ['email' => $this->email, 'chave' => Crypt::encryptString($this->chave), 'planilha' => $this->planilha];
        $tenant->forceFill(['settings' => $settings])->save();
    }

    public static function remover(Tenant $tenant): void
    {
        $settings = is_array($tenant->settings) ? $tenant->settings : [];
        unset($settings[self::CHAVE]);
        $tenant->forceFill(['settings' => $settings])->save();
    }
}
