<?php

namespace App\Http\Controllers;

use App\Models\LandingSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Leiratkozás a marketing-levelekről (aláírt, lejárat nélküli link minden levélben).
 *
 * GET: megerősítő oldal egy gombbal – a levelezők linkellenőrzői megnyitják a linkeket,
 * ezért a puszta megnyitás még nem iratkoztat le. POST: a leiratkozás (a gombról vagy a
 * levelezőprogram egy kattintásos List-Unsubscribe-Post kéréséből).
 */
class UnsubscribeController extends Controller
{
    public function show(LandingSubmission $submission): Response
    {
        return $this->page($submission, done: ! $submission->hasMarketingConsent(), action: request()->fullUrl());
    }

    public function store(Request $request, LandingSubmission $submission): Response
    {
        $submission->withdrawMarketing();

        return $this->page($submission, done: true);
    }

    private function page(LandingSubmission $submission, bool $done, ?string $action = null): Response
    {
        app()->setLocale($submission->locale);

        return response()->view('landing.unsubscribe', [
            'done' => $done,
            'action' => $action,
            'brand' => config('site.brands.'.($submission->landing?->brand ?? config('site.default_brand')), []),
        ]);
    }
}
