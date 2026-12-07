<?php

namespace App\Landing;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Szűk formázott szöveg a landing-blokkokban: <strong>, <em>, <br>, <a href="https://…">.
 *
 * Mentéskor a nem engedélyezett jelölés hibát ad (nem csendben tűnik el, hogy Claude
 * kijavíthassa); megjelenítéskor ráadásul tisztítás is fut (mélységi védelem).
 */
final class RichText
{
    private const ALLOWED = ['strong', 'em', 'br', 'a'];

    private static ?HtmlSanitizer $sanitizer = null;

    /**
     * Az első szabálytalan jelölés leírása, vagy null, ha minden rendben.
     */
    public static function violation(string $html): ?string
    {
        preg_match_all('~<\s*(/?)\s*([a-zA-Z][a-zA-Z0-9-]*)([^>]*)>~', $html, $matches, PREG_SET_ORDER);

        foreach ($matches as [$tag, $closing, $name, $attributes]) {
            $name = strtolower($name);

            if (! in_array($name, self::ALLOWED, true)) {
                return "nem engedélyezett jelölés: <{$name}>. Csak félkövér (<strong>), dőlt (<em>), sortörés (<br>) és https-link (<a href=\"https://…\">) használható.";
            }

            $attributes = trim($attributes);
            if ($closing !== '' || $name !== 'a') {
                if ($attributes !== '' && $attributes !== '/') {
                    return "a(z) <{$name}> jelölésnek nem lehetnek tulajdonságai (pl. stílus, osztály).";
                }

                continue;
            }

            if (! preg_match('~^href\s*=\s*"https://[^"\s<>]+"$~i', $attributes)) {
                return 'a linkben csak href="https://…" szerepelhet, más tulajdonság nem.';
            }
        }

        // Csonka vagy rejtett jelölés (pl. "<script" záró jel nélkül, "<!--").
        if (preg_match('~<\s*[a-zA-Z!/]~', preg_replace('~<\s*/?\s*[a-zA-Z][a-zA-Z0-9-]*[^>]*>~', '', $html))) {
            return 'hiányos vagy nem engedélyezett HTML-jelölés van benne.';
        }

        return null;
    }

    public static function render(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        return trim((string) @self::sanitizer()->sanitize(nl2br($html, false)));
    }

    private static function sanitizer(): HtmlSanitizer
    {
        return self::$sanitizer ??= new HtmlSanitizer((new HtmlSanitizerConfig)
            ->allowElement('strong')
            ->allowElement('em')
            ->allowElement('br')
            ->allowElement('a', ['href'])
            ->allowLinkSchemes(['https'])
            ->forceAttribute('a', 'rel', 'noopener')
            ->withMaxInputLength(50_000));
    }
}
