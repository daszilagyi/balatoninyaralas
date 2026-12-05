<?php

namespace App\Jobs;

use App\Actions\BuildStaticPages;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Teljes statikus újragenerálás a sorban (beállítás/menü módosítása után).
 * Egyszerre csak egy lehet a sorban.
 */
class RebuildStaticSite implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function handle(BuildStaticPages $build): void
    {
        $build->all();
    }
}
