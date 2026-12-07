<?php

namespace App\Support;

use App\Landing\BlockRegistry;
use App\Landing\HtmlLanding;
use App\Landing\LandingSchema;
use App\Landing\Theme;
use App\Models\Image;
use App\Models\Landing;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Egy landing HTML-je adott nyelven, az élő változatból. Ugyanezt használja a dinamikus
 * válasz és a statikus generálás. Csak a platform saját Blade-blokkjai renderelnek;
 * a landing JSON-ja adat, sosem kerül szűretlenül a kimenetbe.
 */
class LandingRenderer
{
    public function __construct(private PageRenderer $pages) {}

    /** Az élő változat (statikus fájl és dinamikus válasz). */
    public function render(Landing $landing, string $locale): string
    {
        return $this->view($landing, $locale, [
            'canonical' => $landing->liveUrl($locale),
            'alternates' => $this->pages->alternates($landing),
            'switcher' => $landing->setting('language_switcher') ? $this->pages->switcher($landing, $locale) : [],
            'noindex' => ! Site::indexable() || $landing->setting('noindex'),
            'preview' => false,
            'submit' => ['action' => self::submitUrl($landing), 'test_token' => null],
            'frame' => $landing->isHtml() ? self::frameUrl($landing, $locale) : null,
        ]);
    }

    /**
     * A munkapéldány előnézete: nem élő, noindex, nincs canonical/hreflang.
     * Csak az adott nyelven teljes munkapéldány jeleníthető meg (lásd LandingPreviewController).
     */
    public function preview(Landing $landing, string $locale): string
    {
        $draft = new Landing;
        $draft->applyLiveData($landing->workingCopy());

        return $this->view($draft, $locale, [
            'canonical' => null,
            'alternates' => [],
            'switcher' => [],
            'noindex' => true,
            'preview' => true,
            // A kitöltés tesztmódban fut: nem küld levelet, a lead is_test jelölést kap.
            'submit' => ['action' => self::submitUrl($landing), 'test_token' => $landing->testToken()],
            'frame' => $draft->isHtml() ? URL::temporarySignedRoute('landing.frame.preview', now()->addDays(Landing::PREVIEW_DAYS), ['landing' => $landing->getKey(), 'locale' => $locale]) : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function view(Landing $landing, string $locale, array $context): string
    {
        $previous = App::getLocale();
        App::setLocale($locale);

        try {
            if ($context['frame'] !== null) {
                return view('landing.html-shell', [
                    'locale' => $locale,
                    'title' => (string) $landing->title[$locale],
                    'metaDescription' => $landing->meta_description[$locale] ?? null,
                    'brand' => config('site.brands.'.$landing->brand, []),
                    'bridge' => [
                        'action' => $context['submit']['action'],
                        'test_token' => $context['submit']['test_token'],
                        'locale' => $locale,
                        'events' => HtmlLanding::TRACK_EVENTS,
                    ],
                    ...$context,
                ])->render();
            }

            $blocks = $this->blocks($landing->blocks ?? [], $locale);

            return view('landing.show', [
                'landing' => $landing,
                'locale' => $locale,
                'title' => (string) $landing->title[$locale],
                'metaDescription' => $this->metaDescription($landing, $blocks, $locale),
                'themeCss' => Theme::css($landing->theme ?? []),
                'brand' => config('site.brands.'.$landing->brand, []),
                'blocks' => $blocks,
                'interactive' => collect($blocks)->contains('interactive', true),
                // A blokkok képei egy lekérdezéssel (azonosító => Image).
                'images' => Image::lookup(LandingSchema::imageIds($landing->blocks ?? [])),
                ...$context,
            ])->render();
        } finally {
            App::setLocale($previous);
        }
    }

    /**
     * A megjelenítendő blokkok: nézet, horgony, az adott nyelv szövegei és a beállítások.
     * Az adott blokktípus első előfordulása kapja a típusnevet horgonyként (#offer, #faq…).
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array{type: string, view: string, anchor: string, interactive: bool, text: array<string, mixed>, data: array<string, mixed>}>
     */
    private function blocks(array $blocks, string $locale): array
    {
        $seen = [];
        $result = [];

        foreach ($blocks as $block) {
            $class = BlockRegistry::find($block['type'] ?? null);
            if ($class === null) {
                continue;
            }

            $type = $class::type();
            $seen[$type] = ($seen[$type] ?? 0) + 1;

            $result[] = [
                'type' => $type,
                'view' => $class::view(),
                'interactive' => $class::interactive(),
                'anchor' => $seen[$type] === 1 ? $type : "{$type}-{$seen[$type]}",
                'text' => $block['text'][$locale] ?? [],
                'data' => $block['data'] ?? [],
            ];
        }

        return $result;
    }

    /**
     * Meta leírás; ha üres, a nyitókép alcíméből.
     *
     * @param  list<array<string, mixed>>  $blocks
     */
    private function metaDescription(Landing $landing, array $blocks, string $locale): ?string
    {
        $meta = trim((string) ($landing->meta_description[$locale] ?? ''));
        if ($meta !== '') {
            return $meta;
        }

        $hero = collect($blocks)->firstWhere('type', 'hero');
        $subtitle = trim(preg_replace('/\s+/u', ' ', (string) ($hero['text']['subtitle'] ?? '')));

        return $subtitle === '' ? null : Str::limit($subtitle, 155);
    }

    /** A saját HTML keretének webcíme (élő változat); a változat-azonosító frissíti a gyorsítótárat. */
    public static function frameUrl(Landing $landing, string $locale): string
    {
        return route('landing.frame', [
            'landing' => $landing->getKey(),
            'locale' => $locale,
            'version' => HtmlLanding::version((string) ($landing->html[$locale] ?? '')),
        ]);
    }

    /** A lead-űrlap beküldési címe (abszolút, mert statikus oldalról megy). */
    public static function submitUrl(Landing $landing): string
    {
        return rtrim((string) config('app.url'), '/').'/kuldes/'.$landing->getKey();
    }
}
