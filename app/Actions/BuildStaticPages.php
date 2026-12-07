<?php

namespace App\Actions;

use App\Contracts\Publishable;
use App\Enums\ContentStatus;
use App\Models\Landing;
use App\Models\Page;
use App\Support\ContentRenderer;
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
    /** @var list<class-string<Model&Publishable>> Statikusan kiszolgált tartalomtípusok. */
    private const CONTENT_TYPES = [Page::class, Landing::class];

    public function __construct(private ContentRenderer $renderer) {}

    /**
     * Egy tartalom saját oldalainak újragenerálása (publikálás/archiválás után),
     * a régi slugok és a nem élő nyelvek fájljainak törlésével.
     */
    public function content(Model&Publishable $content): void
    {
        $content->load('slugs');

        foreach ($content->slugs as $slug) {
            if ($slug->is_current && ! $this->isHome($content) && $content->isLiveIn($slug->locale)) {
                $this->write($slug->locale, $slug->path, $this->renderer->render($content, $slug->locale));
            } else {
                $this->deleteFile($slug->locale, $slug->path);
            }
        }

        if ($content instanceof Page) {
            $this->homes();
        }
    }

    /**
     * A nyelvi főoldalak (/, /en) fájljai az aktuális főoldal alapján.
     *
     * @return int A megírt főoldal-fájlok száma.
     */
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

        foreach (self::CONTENT_TYPES as $type) {
            $type::query()
                ->with('slugs')
                ->where('status', ContentStatus::Published)
                ->lazyById()
                ->each(function (Model&Publishable $content) use (&$count) {
                    if ($this->isHome($content)) {
                        return;
                    }

                    foreach ($content->slugs->where('is_current', true) as $slug) {
                        if ($content->isLiveIn($slug->locale)) {
                            $this->write($slug->locale, $slug->path, $this->renderer->render($content, $slug->locale));
                            $count++;
                        }
                    }
                });
        }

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

    /** A főoldal a nyelv gyökerén él (homes()), nem a saját slugján. */
    private function isHome(Model&Publishable $content): bool
    {
        return $content instanceof Page && $content->is_home;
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
