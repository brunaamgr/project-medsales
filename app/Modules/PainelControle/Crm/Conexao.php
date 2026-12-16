<?php

namespace App\Modules\PainelControle\Crm;

use App\Core\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Conexão do cliente com o Kommo (ADR 0022): conta, token e os códigos que as contas usam.
 * Fica no cadastro do cliente, o token cifrado, e só a plataforma edita.
 */
final readonly class Conexao
{
    private const CHAVE = 'painelcontrole_kommo';

    /** Códigos da conta do Kommo, opcionais: campo "Site?", campo "Data do agendamento" e etapa "Consulta agendada". */
    public const CODIGOS = ['campo_site', 'campo_agendamento', 'etapa_agendada'];

    /** @param array<string, int|null> $codigos */
    public function __construct(public string $conta, public string $token, public array $codigos) {}

    public static function de(Tenant $tenant): ?self
    {
        $raw = self::gravado($tenant);
        if (! is_string($raw['conta'] ?? null) || ! is_string($raw['token'] ?? null)) {
            return null;
        }
        try {
            return new self($raw['conta'], Crypt::decryptString($raw['token']), self::codigos($raw));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * O que pode aparecer na plataforma: o token nunca volta para a tela.
     *
     * @return array{conta: string|null, codigos: array<string, int|null>}
     */
    public static function visivel(Tenant $tenant): array
    {
        $raw = self::gravado($tenant);

        return ['conta' => is_string($raw['conta'] ?? null) ? $raw['conta'] : null, 'codigos' => self::codigos($raw)];
    }

    public function salvar(Tenant $tenant): void
    {
        $settings = is_array($tenant->settings) ? $tenant->settings : [];
        $settings[self::CHAVE] = ['conta' => $this->conta, 'token' => Crypt::encryptString($this->token)] + $this->codigos;
        $tenant->forceFill(['settings' => $settings])->save();
    }

    public static function remover(Tenant $tenant): void
    {
        $settings = is_array($tenant->settings) ? $tenant->settings : [];
        unset($settings[self::CHAVE]);
        $tenant->forceFill(['settings' => $settings])->save();
    }

    /** @return array<array-key, mixed> */
    private static function gravado(Tenant $tenant): array
    {
        $raw = is_array($tenant->settings) ? ($tenant->settings[self::CHAVE] ?? null) : null;

        return is_array($raw) ? $raw : [];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return array<string, int|null>
     */
    private static function codigos(array $raw): array
    {
        $codigos = [];
        foreach (self::CODIGOS as $nome) {
            $codigos[$nome] = is_int($raw[$nome] ?? null) ? $raw[$nome] : null;
        }

        return $codigos;
    }
}
