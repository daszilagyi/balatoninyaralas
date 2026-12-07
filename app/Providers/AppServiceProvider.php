<?php

namespace App\Providers;

use App\Models\Landing;
use App\Models\LandingSubmission;
use App\Models\Page;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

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
            'user' => User::class,
        ]);

        // Elrendezések a resources/views/layouts mappából: <x-layouts::site>
        Blade::anonymousComponentPath(resource_path('views/layouts'), 'layouts');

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
