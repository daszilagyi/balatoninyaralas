<?php

namespace App\Http\Middleware;

use App\Support\Site;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * A nyelv az URL első szakaszából jön (/en/...); előtag nélkül az alapnyelv.
 * Nincs IP- vagy böngészőnyelv-alapú átirányítás.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $first = $request->segment(1);

        $locale = ($first !== Site::defaultLocale() && Site::isLocale($first))
            ? $first
            : Site::defaultLocale();

        App::setLocale($locale);
        $request->attributes->set('locale', $locale);

        return $next($request);
    }
}
