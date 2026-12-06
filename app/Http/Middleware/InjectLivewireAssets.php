<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

/**
 * A config/livewire.php kikapcsolja a Livewire automatikus JS/CSS-injektálását
 * (a látogatói oldalon nincs JavaScript). A Filament panel viszont nem tölti be
 * maga a Livewire szkriptjét – enélkül a belépés csak újratölti az oldalt –,
 * ezért csak a panel útvonalain kényszerítjük az injektálást.
 */
class InjectLivewireAssets
{
    public function handle(Request $request, Closure $next): Response
    {
        Livewire::forceAssetInjection();

        return $next($request);
    }
}
