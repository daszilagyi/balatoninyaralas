<?php

use App\Http\Controllers\PageController;
use App\Http\Middleware\SetLocale;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
| Látogatói oldalak. Az utakat a url_slugs tábla oldja fel; a fallback útvonal
| minden más (admin, Filament, Livewire) után fut, így nem ütközik velük.
| Élesben ezeket többnyire a public/static/ fájljai szolgálják ki, ezért a
| dinamikus válasz sem használ sessiont, sütit vagy CSRF-tokent.
*/

Route::withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
])->middleware(SetLocale::class)->group(function () {
    Route::get('/', PageController::class)->name('home');

    Route::fallback(PageController::class);
});
