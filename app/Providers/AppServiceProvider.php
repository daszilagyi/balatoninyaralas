<?php

namespace App\Providers;

use App\Models\CatalogItem;
use App\Models\Image;
use App\Models\Landing;
use App\Models\LandingSubmission;
use App\Models\Page;
use App\Models\User;
use Carbon\CarbonInterval;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;
use Spatie\MediaLibrary\Conversions\Events\ConversionHasBeenCompletedEvent;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Rövid, stabil típusnevek a polimorf táblákban (url_slugs, revisions).
        Relation::enforceMorphMap([
            'page' => Page::class,
            'landing' => Landing::class,
            'landing_submission' => LandingSubmission::class,
            'image' => Image::class,
            'catalog_item' => CatalogItem::class,
            'user' => User::class,
        ]);

        // Elrendezések a resources/views/layouts mappából: <x-layouts::site>
        Blade::anonymousComponentPath(resource_path('views/layouts'), 'layouts');

        // Új képfájl: valódi méret (width/height a CLS ellen); az utolsó méretváltozat
        // elkészülte után az élő oldalak frissítése (a fájl URL-je változott).
        Event::listen(MediaHasBeenAddedEvent::class, function (MediaHasBeenAddedEvent $event) {
            if ($event->media->model instanceof Image) {
                $event->media->model->syncDimensions();
            }
        });
        Event::listen(ConversionHasBeenCompletedEvent::class, function (ConversionHasBeenCompletedEvent $event) {
            if ($event->media->model instanceof Image && $event->conversion->getName() === 'w'.last(Image::WIDTHS)) {
                $event->media->model->rebuildPages();
            }
        });

        // Claude (MCP) bejelentkezése: magyar engedélyező oldal; a token 30 napig él,
        // frissítéssel 1 évig – utána újra be kell lépni.
        Passport::authorizationView('mcp.authorize');
        Passport::tokensExpireIn(CarbonInterval::days(30));
        Passport::refreshTokensExpireIn(CarbonInterval::year());

        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute(120)->by('mcp|'.($request->user()?->getAuthIdentifier() ?? hash('sha256', (string) $request->ip()))));

        // Lead-beküldés: IP-alapú korlát, a kulcs csak hash a gyorsítótárban (IP-t nem tárolunk).
        RateLimiter::for('submissions', function (Request $request) {
            $key = hash('sha256', 'submission|'.$request->ip());
            $limits = config('site.submission_limits');

            return [
                Limit::perMinute($limits['per_minute'])->by($key.'|m'),
                Limit::perHour($limits['per_hour'])->by($key.'|h'),
            ];
        });
    }
}
