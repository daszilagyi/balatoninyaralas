<?php

namespace App\Landing;

/**
 * Landing-arculat: előre hangolt paletták + opcionális kiemelőszín.
 * Szabad CSS nincs; a CSS-változókat mindig ez az osztály állítja elő ellenőrzött értékekből.
 */
final class Theme
{
    public const DEFAULT_PRESET = 'alap';

    /** A gombszöveg (fehér) és a kiemelőszín közti minimális kontraszt (WCAG AA). */
    public const MIN_CONTRAST = 4.5;

    /**
     * Világos módban a kiemelőszín és a halvány háttér; a sötét mód semleges, ugyanazzal a kiemelőszínnel.
     *
     * @var array<string, array{label: string, accent: string, surface: string}>
     */
    private const PRESETS = [
        'alap' => ['label' => 'Alap (balatoni kék)', 'accent' => '#0369a1', 'surface' => '#f0f9ff'],
        'tavasz' => ['label' => 'Tavasz (zöld)', 'accent' => '#15803d', 'surface' => '#f0fdf4'],
        'nyar' => ['label' => 'Nyár (narancs)', 'accent' => '#c2410c', 'surface' => '#fff7ed'],
        'osz' => ['label' => 'Ősz (borostyán)', 'accent' => '#a16207', 'surface' => '#fefce8'],
    ];

    /** @return array<string, string> kulcs => magyar név */
    public static function presets(): array
    {
        return array_map(fn (array $preset) => $preset['label'], self::PRESETS);
    }

    /**
     * @param  array<string, mixed>  $theme
     * @return array<string, string> hibakulcs (a theme alatt) => üzenet
     */
    public static function errors(array $theme): array
    {
        $errors = [];

        foreach (array_diff(array_keys($theme), ['preset', 'accent']) as $key) {
            $errors[(string) $key] = "Ismeretlen arculati beállítás: „{$key}”. Csak a paletta (preset) és a kiemelőszín (accent) adható meg.";
        }

        $preset = $theme['preset'] ?? null;
        if (! is_string($preset) || ! isset(self::PRESETS[$preset])) {
            $errors['preset'] = 'Ismeretlen paletta. Választható: '.implode(', ', array_keys(self::PRESETS)).'.';
        }

        $accent = $theme['accent'] ?? null;
        if ($accent !== null) {
            if (! is_string($accent) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
                $errors['accent'] = 'A kiemelőszín #RRGGBB alakú színkód legyen (pl. #0369a1).';
            } elseif (($ratio = self::contrast($accent, '#ffffff')) < self::MIN_CONTRAST) {
                $errors['accent'] = sprintf(
                    'Ez a szín túl világos: a fehér gombfelirat nem olvasható rajta (kontraszt %.1f:1, legalább %.1f:1 kell). Válassz sötétebb árnyalatot.',
                    $ratio,
                    self::MIN_CONTRAST,
                );
            }
        }

        return $errors;
    }

    /**
     * CSS-változók a <head>-be (csak ellenőrzött színkódok kerülhetnek bele).
     *
     * @param  array<string, mixed>  $theme
     */
    public static function css(array $theme): string
    {
        $preset = self::PRESETS[$theme['preset'] ?? ''] ?? self::PRESETS[self::DEFAULT_PRESET];
        $accent = is_string($theme['accent'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $theme['accent'])
            ? strtolower($theme['accent'])
            : $preset['accent'];

        return ':root{--accent:'.$accent.';--on-accent:#ffffff;--surface:'.$preset['surface'].';--bg:#ffffff;--fg:#0f172a;--muted:#475569;--line:#e2e8f0}'
            .'@media (prefers-color-scheme:dark){:root{--surface:#111c2e;--bg:#0b1220;--fg:#e2e8f0;--muted:#a3b1c6;--line:#24324a}}';
    }

    /** WCAG-kontrasztarány két #RRGGBB szín között. */
    public static function contrast(string $first, string $second): float
    {
        $lighter = max(self::luminance($first), self::luminance($second));
        $darker = min(self::luminance($first), self::luminance($second));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $channels = array_map(function (string $pair) {
            $value = hexdec($pair) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
