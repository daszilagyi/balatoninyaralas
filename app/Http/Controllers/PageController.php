<?php

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Models\Page;
use App\Models\UrlSlug;
use App\Support\PageRenderer;
use App\Support\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Látogatói oldalak dinamikus kiszolgálása – akkor fut, ha nincs statikus fájl
 * (pl. helyi fejlesztés, 301 régi slugról, 404).
 */
class PageController extends Controller
{
    public function __construct(private PageRenderer $renderer) {}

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

        $page = $slug?->sluggable;
        abort_unless($page instanceof Page, 404);
        $page->load('slugs');

        // Régi slug, vagy azóta főoldallá vált oldal: 301 az aktuális címre.
        if (! $slug->is_current || $page->is_home) {
            $target = $page->liveUrl($locale);
            abort_if($target === null, 404);

            return redirect()->to($target, 301);
        }

        abort_unless($page->isLiveIn($locale), 404);

        return $this->respond($page, $locale);
    }

    private function respond(Page $page, string $locale): Response
    {
        return response($this->renderer->render($page, $locale));
    }
}
