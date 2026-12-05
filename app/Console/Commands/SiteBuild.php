<?php

namespace App\Console\Commands;

use App\Actions\BuildStaticPages;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('site:build')]
#[Description('A látogatói oldalak teljes statikus HTML-újragenerálása (public/static)')]
class SiteBuild extends Command
{
    public function handle(BuildStaticPages $build): int
    {
        $count = $build->all();

        $this->components->info("Statikus oldalak elkészültek: {$count} fájl.");

        return self::SUCCESS;
    }
}
