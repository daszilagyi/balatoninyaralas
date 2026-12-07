<?php

namespace App\Support;

use App\Contracts\Publishable;
use App\Models\Landing;
use App\Models\Page;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Bármely publikálható tartalom HTML-je: a tartalomtípushoz tartozó rendererre bíz.
 */
class ContentRenderer
{
    public function __construct(
        private PageRenderer $pages,
        private LandingRenderer $landings,
    ) {}

    public function render(Model&Publishable $content, string $locale): string
    {
        return match (true) {
            $content instanceof Page => $this->pages->render($content, $locale),
            $content instanceof Landing => $this->landings->render($content, $locale),
            default => throw new InvalidArgumentException('Ismeretlen tartalomtípus: '.$content::class),
        };
    }
}
