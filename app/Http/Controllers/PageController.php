<?php

namespace App\Http\Controllers;

use App\Contracts\Publishable;
use App\Enums\ContentStatus;
use App\Models\Page;
use App\Models\UrlSlug;
use App\Support\ContentRenderer;
use App\Support\Site;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Látogatói oldalak (általános oldalak és landingek) dinamikus kiszolgálása – akkor fut,
 * ha nincs statikus fájl (pl. helyi fejlesztés, 301 régi slugról, 404).
 */
class PageController extends Controller
{
    public function __construct(private ContentRenderer $renderer) {}

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $locale = $request->attributes->get('locale', Site::defaultLocale());

        $segments = $request->segments();
        if (Site::prefix($locale) !== '' && ($segments[0] ?? null) === Site::prefix($locale)) {
            array_shift($segments);
        }
        $path = implode('/', $segments);

        return $path === ''
            ? $this->home($locale)
            : $this->show($locale, $path);
    }

    private function home(string $locale): Response
    {
        $page = Page::query()
            ->with('slugs')
            ->where('is_home', true)
            ->where('status', ContentStatus::Published)
            ->first();

        abort_unless($page?->isLiveIn($locale), 404);

        return $this->respond($page, $locale);
    }

    private function show(string $locale, string $path): Response|RedirectResponse
    {
        $slug = UrlSlug::query()
            ->where('locale', $locale)
            ->where('path', $path)
            ->first();

        $content = $slug?->sluggable;
        abort_unless($content instanceof Publishable, 404);
        $content->load('slugs');

        // Régi slug, vagy azóta főoldallá vált oldal: 301 az aktuális címre.
        if (! $slug->is_current || ($content instanceof Page && $content->is_home)) {
            $target = $content->liveUrl($locale);
            abort_if($target === null, 404);

            return redirect()->to($target, 301);
        }

        abort_unless($content->isLiveIn($locale), 404);

        return $this->respond($content, $locale);
    }

    private function respond(Model&Publishable $content, string $locale): Response
    {
        return response($this->renderer->render($content, $locale));
    }
}
