<?php

namespace App\Http\Controllers;

use App\Landing\HtmlLanding;
use App\Models\Landing;
use Illuminate\Http\Response;

/**
 * A saját HTML-es landing tartalma, lezárt keretben futtatva (lásd HtmlLanding).
 *
 * - /keret/{landing}/{nyelv}/{változat}: az élő változat (csak ha azon a nyelven él);
 * - /keret-elonezet/{landing}/{nyelv}: a munkapéldány, aláírt, lejáró linkkel.
 *
 * Mindkettő CSP-fejléccel jön (sandbox direktívával is), így közvetlenül megnyitva
 * sem fut a platform eredetén.
 */
class LandingFrameController extends Controller
{
    public function live(Landing $landing, string $locale, string $version): Response
    {
        $html = $landing->html[$locale] ?? null;
        abort_unless($landing->isLiveIn($locale) && is_string($html) && $html !== '', 404);

        $current = HtmlLanding::version($html) === $version;

        return $this->respond(HtmlLanding::frameDocument($html, $locale, false))
            // A régi változat címe sem tör el, de azt nem gyorsítótárazzuk.
            ->header('Cache-Control', $current ? 'public, max-age=300' : 'no-cache');
    }

    public function preview(Landing $landing, string $locale): Response
    {
        $html = $landing->workingCopy()['html'][$locale] ?? null;
        abort_unless(is_string($html) && $html !== '', 404);

        return $this->respond(HtmlLanding::frameDocument($html, $locale, true))
            ->header('Cache-Control', 'no-store, private');
    }

    private function respond(string $document): Response
    {
        return response($document)
            ->header('Content-Type', 'text/html; charset=utf-8')
            ->header('Content-Security-Policy', HtmlLanding::contentSecurityPolicy())
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Referrer-Policy', 'strict-origin')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
