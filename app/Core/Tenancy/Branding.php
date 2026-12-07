<?php

namespace App\Core\Tenancy;

use App\Core\Tenancy\Models\Tenant;
use App\Shared\Support\Color;

/** Identidade visual de um cliente, lida de tenants.settings['branding']. */
final readonly class Branding
{
    public const DEFAULT_COLOR = '#17766d';

    public function __construct(
        public string $chosenColor,
        public string $shortName,
        public ?string $logoPath,
        public int $version,
    ) {}

    public static function of(Tenant $tenant): self
    {
        $raw = $tenant->settings['branding'] ?? [];
        /** @var array<string, mixed> $settings */
        $settings = is_array($raw) ? $raw : [];
        $color = is_string($settings['color'] ?? null) && Color::isValid($settings['color']) ? Color::normalize($settings['color']) : self::DEFAULT_COLOR;

        return new self(
            $color,
            is_string($settings['short_name'] ?? null) && $settings['short_name'] !== '' ? $settings['short_name'] : $tenant->name,
            is_string($settings['logo'] ?? null) ? $settings['logo'] : null,
            (int) ($settings['version'] ?? 0),
        );
    }

    /** A cor usada em botões e menu: a escolhida, escurecida se o texto branco ficar ilegível. */
    public function primary(): string
    {
        return Color::readableOnWhiteText($this->chosenColor);
    }

    public function adjusted(): bool
    {
        return $this->primary() !== $this->chosenColor;
    }

    /** @return array<string, string> variáveis do tema (as mesmas do Tailwind: --color-brand-*) */
    public function palette(): array
    {
        $primary = $this->primary();

        return [
            '--color-brand-50' => Color::mix($primary, '#ffffff', 0.92),
            '--color-brand-100' => Color::mix($primary, '#ffffff', 0.82),
            '--color-brand-600' => $primary,
            '--color-brand-700' => Color::mix($primary, '#000000', 0.18),
            '--color-brand-900' => Color::mix($primary, '#000000', 0.55),
        ];
    }
}
