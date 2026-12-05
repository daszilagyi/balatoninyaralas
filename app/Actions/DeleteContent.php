<?php

namespace App\Actions;

use App\Contracts\Publishable;
use App\Models\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Végleges törlés – csak adminisztrátor, csak az adminból (MCP-n nincs törlés).
 * A statikus fájlok, a slugok (átirányítások) és a verziók is törlődnek.
 */
class DeleteContent
{
    public function __construct(private BuildStaticPages $static) {}

    public function handle(Model&Publishable $content): void
    {
        $content->load('slugs');
        foreach ($content->slugs as $slug) {
            $this->static->deleteFile($slug->locale, $slug->path);
        }

        DB::transaction(function () use ($content) {
            $content->slugs()->delete();
            $content->revisions()->delete();
            $content->delete();
        });

        if ($content instanceof Page) {
            $this->static->homes();
        }
    }
}
