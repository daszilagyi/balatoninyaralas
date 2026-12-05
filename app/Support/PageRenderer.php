<?php

namespace App\Support;

use App\Models\Page;
use Illuminate\Support\Facades\App;

/**
 * Egy oldal HTML-je adott nyelven. Ugyanezt használja a dinamikus válasz és a
 * statikus generálás, így a kettő kimenete azonos. Nincs benne session, CSRF-token
 * vagy személyre szabott tartalom.
 */
class PageRenderer
{
    public function render(Page $page, string $locale): string
    {
        $previous = App::getLocale();
        App::setLocale($locale);

        try {
            return view('pages.show', [
                'page' => $page,
                'locale' => $locale,
                'title' => (string) $page->title[$locale],
                'body' => (string) $page->body[$locale],
                'metaDescription' => $page->metaDescriptionFor($locale),
                'canonical' => $page->liveUrl($locale),
                'alternates' => $this->alternates($page),
                'switcher' => $this->switcher($page, $locale),
            ])->render();
        } finally {
            App::setLocale($previous);
        }
    }

    /**
     * hreflang: csak a ténylegesen publikált fordítások + x-default (magyar).
     *
     * @return array<string, string> hreflang => URL
     */
    public function alternates(Page $page): array
    {
        $alternates = [];
        foreach ($page->liveLocales() as $locale) {
            $alternates[Site::hreflang($locale)] = $page->liveUrl($locale);
        }

        $default = $page->liveUrl(Site::defaultLocale());
        if ($default !== null) {
            $alternates['x-default'] = $default;
        }

        return $alternates;
    }

    /**
     * Nyelvváltó: minden aktív nyelv; ha van publikált fordítás, oda visz,
     * különben az adott nyelv főoldalára.
     *
     * @return list<array{locale: string, name: string, url: string, current: bool, translated: bool}>
     */
    public function switcher(?Page $page, string $currentLocale): array
    {
        return array_map(function (string $locale) use ($page, $currentLocale) {
            $url = $page?->liveUrl($locale);

            return [
                'locale' => $locale,
                'name' => Site::localeName($locale),
                'url' => $url ?? Site::url($locale),
                'current' => $locale === $currentLocale,
                'translated' => $url !== null,
            ];
        }, Site::locales());
    }
}
