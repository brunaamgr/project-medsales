<?php

namespace App\Shared\Support;

use InvalidArgumentException;

/** Cores em hexadecimal: contraste WCAG e mistura, para montar a paleta de cada cliente. */
final class Color
{
    public static function normalize(string $hex): string
    {
        $hex = strtolower(ltrim(trim($hex), '#'));

        if (preg_match('/^[0-9a-f]{3}$/', $hex) === 1) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (preg_match('/^[0-9a-f]{6}$/', $hex) !== 1) {
            throw new InvalidArgumentException('Cor inválida.');
        }

        return '#'.$hex;
    }

    public static function isValid(string $hex): bool
    {
        return preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i', trim($hex)) === 1;
    }

    /** @return array{int, int, int} */
    public static function rgb(string $hex): array
    {
        $hex = substr(self::normalize($hex), 1);

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    public static function luminance(string $hex): float
    {
        $channels = array_map(function (int $c): float {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    public static function contrast(string $a, string $b): float
    {
        [$high, $low] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];

        return ($high + 0.05) / ($low + 0.05);
    }

    /** Mistura com outra cor; $amount = quanto da outra (0..1). */
    public static function mix(string $hex, string $with, float $amount): string
    {
        $a = self::rgb($hex);
        $b = self::rgb($with);

        return sprintf('#%02x%02x%02x', ...array_map(fn (int $i): int => (int) round($a[$i] + ($b[$i] - $a[$i]) * $amount), [0, 1, 2]));
    }

    /** Escurece até o texto branco ficar legível (WCAG AA, 4,5:1). */
    public static function readableOnWhiteText(string $hex): string
    {
        $color = self::normalize($hex);

        for ($step = 0; $step < 20 && self::contrast($color, '#ffffff') < 4.5; $step++) {
            $color = self::mix($color, '#000000', 0.08);
        }

        return $color;
    }
}
