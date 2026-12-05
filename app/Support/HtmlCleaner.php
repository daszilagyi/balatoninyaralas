<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Engedélylistás HTML-tisztítás a RichEditor- és MCP-tartalomhoz:
 * címsorok (h2–h4), bekezdés, lista, link, félkövér/dőlt, idézet.
 */
class HtmlCleaner
{
    private ?HtmlSanitizer $sanitizer = null;

    public function clean(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        // A h1 az oldal címe: a törzsben h2-vé alakul. (h5/h6 → h4.)
        $html = preg_replace(['~<(/?)h1(\s[^>]*)?>~i', '~<(/?)h[56](\s[^>]*)?>~i'], ['<$1h2>', '<$1h4>'], $html);

        // A PHP 8.4 HTML5-elemzője a hibás HTML-re figyelmeztetést ad; a tisztítás ettől még helyes.
        $clean = trim((string) @$this->sanitizer()->sanitize($html));

        // Üres bekezdések (a szerkesztő és a javított HTML hagyja hátra).
        $clean = trim(preg_replace('~<p>(\s|&nbsp;|<br\s*/?>)*</p>~iu', '', $clean));

        // Üres szerkesztő ("<p></p>") = nincs tartalom.
        if (trim(html_entity_decode(strip_tags($clean))) === '') {
            return null;
        }

        return $clean;
    }

    private function sanitizer(): HtmlSanitizer
    {
        if ($this->sanitizer) {
            return $this->sanitizer;
        }

        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->allowElement('a', ['href'])
            ->forceAttribute('a', 'rel', 'noopener')
            ->withMaxInputLength(200_000);

        foreach (['h2', 'h3', 'h4', 'p', 'br', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'blockquote'] as $element) {
            $config = $config->allowElement($element);
        }

        return $this->sanitizer = new HtmlSanitizer($config);
    }
}
