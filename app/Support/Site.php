<?php

namespace App\Support;

/**
 * A config/site.php beállításainak egyetlen olvasási pontja.
 */
class Site
{
    /** @return list<string> */
    public static function locales(): array
    {
        return array_keys(config('site.locales'));
    }

    public static function defaultLocale(): string
    {
        return config('site.default_locale');
    }

    public static function isLocale(?string $locale): bool
    {
        return $locale !== null && array_key_exists($locale, config('site.locales'));
    }

    public static function localeName(string $locale): string
    {
        return config("site.locales.{$locale}.name", $locale);
    }

    public static function hreflang(string $locale): string
    {
        return config("site.locales.{$locale}.hreflang", $locale);
    }

    /**
     * Az URL nyelvi előtagja: az alapnyelvnél üres.
     */
    public static function prefix(string $locale): string
    {
        return $locale === self::defaultLocale() ? '' : $locale;
    }

    /**
     * Relatív út (előtaggal, vezető perjellel): '/', '/en', '/rolunk', '/en/about-us'.
     */
    public static function path(string $locale, string $path = ''): string
    {
        $segments = array_filter([self::prefix($locale), trim($path, '/')], fn ($s) => $s !== '');

        return '/'.implode('/', $segments);
    }

    /**
     * Abszolút URL az APP_URL alapján (statikus generáláskor is helyes).
     */
    public static function url(string $locale, string $path = ''): string
    {
        $root = rtrim((string) config('app.url'), '/');
        $relative = self::path($locale, $path);

        return $relative === '/' ? $root.'/' : $root.$relative;
    }

    /**
     * Egy szekció URL-előtagja adott nyelven (config/site.php → sections), pl. 'ajanlat' / 'offer'.
     */
    public static function section(string $section, string $locale): string
    {
        return config("site.sections.{$section}.{$locale}")
            ?? config("site.sections.{$section}.".self::defaultLocale());
    }

    /**
     * Foglalt slugok: nyelvkódok + szekció-előtagok + a config listája.
     *
     * @return list<string>
     */
    public static function reservedSlugs(): array
    {
        $sectionPrefixes = collect(config('site.sections'))->flatten()->all();

        return array_values(array_unique(array_map('strtolower', [
            ...self::locales(),
            ...$sectionPrefixes,
            ...config('site.reserved_slugs'),
        ])));
    }

    public static function isReservedSlug(string $slug): bool
    {
        $first = strtolower(explode('/', trim($slug, '/'))[0]);

        return in_array($first, self::reservedSlugs(), true);
    }

    public static function indexable(): bool
    {
        return (bool) config('site.indexable');
    }

    public static function staticPath(string $sub = ''): string
    {
        $base = rtrim((string) config('site.static_path'), '/\\');

        return $sub === '' ? $base : $base.'/'.ltrim($sub, '/');
    }
}
