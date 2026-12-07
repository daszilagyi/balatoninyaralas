<?php

namespace App\Providers;

use App\Models\Landing;
use App\Models\Page;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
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
            'user' => User::class,
        ]);

        // Elrendezések a resources/views/layouts mappából: <x-layouts::site>
        Blade::anonymousComponentPath(resource_path('views/layouts'), 'layouts');
    }
}
