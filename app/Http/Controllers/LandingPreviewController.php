<?php

namespace App\Http\Controllers;

use App\Models\Landing;
use App\Support\LandingRenderer;
use Illuminate\Http\Response;

/**
 * Aláírt, lejáró előnézeti link a landing munkapéldányához (/elonezet/{landing}/{nyelv}).
 * Nem indexelhető, nem gyorsítótárazható. Ha a munkapéldány az adott nyelven hiányos,
 * az oldal helyett a hiányzó mezők listáját mutatja.
 */
class LandingPreviewController extends Controller
{
    public function __construct(private LandingRenderer $renderer) {}

    public function __invoke(Landing $landing, string $locale): Response
    {
        $missing = Landing::missingMessages($landing->workingCopy(), $locale);

        $html = $missing === []
            ? $this->renderer->preview($landing, $locale)
            : view('landing.preview-incomplete', [
                'locale' => $locale,
                'title' => $landing->adminTitle(),
                'missing' => array_values($missing),
            ])->render();

        return response($html)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }
}
