<?php

namespace App\Actions;

use App\Contracts\Publishable;
use App\Enums\ContentStatus;
use App\Models\Page;
use App\Support\PageRenderer;
use App\Support\Site;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Statikus HTML a látogatói oldalakhoz: public/static/<nyelv-előtag>/<út>/index.html.
 * A public/.htaccess először ezt szolgálja ki; ha nincs fájl, a Laravel válaszol
 * (404, 301 régi slugról).
 */
class BuildStaticPages
{
    public function __construct(private PageRenderer $renderer) {}

    /**
     * Egy tartalom saját oldalainak újragenerálása (publikálás/archiválás után),
     * a régi slugok és a nem élő nyelvek fájljainak törlésével.
     */
    public function content(Model&Publishable $content): void
    {
        if ($content instanceof Page) {
            $this->page($content);
        }
    }

    public function page(Page $page): void
    {
        $page->load('slugs');

        foreach ($page->slugs as $slug) {
            $live = $slug->is_current && ! $page->is_home && $page->isLiveIn($slug->locale);

            if ($live) {
                $this->write($slug->locale, $slug->path, $this->renderer->render($page, $slug->locale));
            } else {
                $this->deleteFile($slug->locale, $slug->path);
            }
        }

        $this->homes();
    }

    /**
     * A nyelvi főoldalak (/, /en) fájljai az aktuális főoldal alapján.
     */
    /** @return int A megírt főoldal-fájlok száma. */
    public function homes(): int
    {
        $home = Page::query()
            ->with('slugs')
            ->where('is_home', true)
            ->where('status', ContentStatus::Published)
            ->first();

        $written = 0;
        foreach (Site::locales() as $locale) {
            if ($home?->isLiveIn($locale)) {
                $this->write($locale, '', $this->renderer->render($home, $locale));
                $written++;
            } else {
                $this->deleteFile($locale, '');
            }
        }

        return $written;
    }

    /**
     * Teljes újragenerálás (telepítéskor, site:build). A static/ mappa újraépül.
     *
     * @return int A megírt fájlok száma.
     */
    public function all(): int
    {
        File::deleteDirectory(Site::staticPath());
        File::ensureDirectoryExists(Site::staticPath());

        $count = 0;

        Page::query()
            ->with('slugs')
            ->where('status', ContentStatus::Published)
            ->where('is_home', false)
            ->lazyById()
            ->each(function (Page $page) use (&$count) {
                foreach ($page->slugs->where('is_current', true) as $slug) {
                    if ($page->isLiveIn($slug->locale)) {
                        $this->write($slug->locale, $slug->path, $this->renderer->render($page, $slug->locale));
                        $count++;
                    }
                }
            });

        return $count + $this->homes();
    }

    public function filePath(string $locale, string $path): string
    {
        $relative = trim(Site::prefix($locale).'/'.trim($path, '/'), '/');

        if (str_contains($relative, '..') || str_contains($relative, '\\')) {
            throw new RuntimeException("Érvénytelen út: {$relative}");
        }

        return Site::staticPath(($relative === '' ? '' : $relative.'/').'index.html');
    }

    private function write(string $locale, string $path, string $html): void
    {
        $file = $this->filePath($locale, $path);
        File::ensureDirectoryExists(dirname($file));

        // Atomikus csere: a látogató sosem kap félig írt fájlt.
        $temp = $file.'.'.bin2hex(random_bytes(4)).'.tmp';
        File::put($temp, $html);
        File::move($temp, $file);
    }

    public function deleteFile(string $locale, string $path): void
    {
        $file = $this->filePath($locale, $path);
        if (! File::exists($file)) {
            return;
        }

        File::delete($file);

        // Üres mappák eltakarítása a static/ gyökérig (a nyelvi mappák alatt lehetnek aloldalak).
        $dir = dirname($file);
        $root = Site::staticPath();
        while ($path !== '' && $dir !== $root && is_dir($dir) && count(scandir($dir)) === 2) {
            @rmdir($dir);
            $dir = dirname($dir);
        }
    }
}
