<?php

use App\Http\Controllers\ImageUploadController;
use App\Http\Controllers\LandingFrameController;
use App\Http\Controllers\LandingPreviewController;
use App\Http\Controllers\MailerLiteWebhookController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PlanPdfController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\UnsubscribeController;
use App\Http\Middleware\SetLocale;
use App\Support\Site;
use Filament\Facades\Filament;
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

    // Landing-előnézet: aláírt, lejáró link (Landing::previewUrl), a munkapéldányt mutatja.
    Route::get('/elonezet/{landing}/{locale}', LandingPreviewController::class)
        ->middleware('signed')
        ->whereIn('locale', Site::locales())
        ->name('landing.preview');

    // Saját HTML-es landing tartalma lezárt keretben (CSP + sandbox): élő és előnézeti változat.
    Route::get('/keret/{landing}/{locale}/{version}', [LandingFrameController::class, 'live'])
        ->whereNumber('landing')
        ->whereIn('locale', Site::locales())
        ->where('version', '[a-f0-9]{16}')
        ->name('landing.frame');
    Route::get('/keret-elonezet/{landing}/{locale}', [LandingFrameController::class, 'preview'])
        ->middleware('signed')
        ->whereNumber('landing')
        ->whereIn('locale', Site::locales())
        ->name('landing.frame.preview');

    // Lead-beküldés a statikus landingről (CSRF helyett Origin-ellenőrzés + csapda + korlát).
    Route::post('/kuldes/{landing}', SubmissionController::class)
        ->middleware('throttle:submissions')
        ->whereNumber('landing')
        ->name('landing.submit');

    // Leiratkozás a marketing-levelekről: aláírt link; GET = megerősítés, POST = leiratkozás.
    Route::get('/leiratkozas/{submission}', [UnsubscribeController::class, 'show'])
        ->middleware('signed')
        ->whereNumber('submission')
        ->name('lead.unsubscribe');
    Route::post('/leiratkozas/{submission}', [UnsubscribeController::class, 'store'])
        ->middleware(['signed', 'throttle:submissions'])
        ->whereNumber('submission');

    // A vendég programterve PDF-ben: titkos link a MailerLite levelében.
    Route::get('/programterv/{token}', PlanPdfController::class)
        ->middleware('throttle:30,1')
        ->where('token', '[A-Za-z0-9]{40}')
        ->name('lead.plan');

    // A hírlevélküldő jelzése leiratkozásról (aláírt kérés, a vezérlő ellenőrzi).
    Route::post('/mailerlite/webhook/{brand}', MailerLiteWebhookController::class)
        ->name('mailerlite.webhook');

    // Képfeltöltő oldal Claude-tól kért, aláírt, lejáró linkkel (kep_feltolto_link).
    Route::get('/kepfeltoltes/{user}', [ImageUploadController::class, 'show'])
        ->middleware('signed')
        ->whereNumber('user')
        ->name('images.upload');
    Route::post('/kepfeltoltes/{user}', [ImageUploadController::class, 'store'])
        ->middleware(['signed', 'throttle:30,60'])
        ->whereNumber('user');

    Route::fallback(PageController::class);
});

/*
| A Passport (Claude-kapcsolódás) a „login” útvonalra küldi a be nem jelentkezett
| felhasználót: ez az admin belépőoldala; belépés után visszajut az engedélyezéshez.
*/
Route::get('/login', fn () => redirect(Filament::getPanel('admin')->getLoginUrl()))->name('login');
