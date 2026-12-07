<?php

namespace App\Http\Controllers;

use App\Actions\StoreSubmission;
use App\Models\Landing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * POST /kuldes/{landing} – a statikus landingről érkező kitöltés.
 *
 * A statikus oldalon nincs CSRF-token, ezért helyette: Origin-ellenőrzés, csapdamező,
 * IP-alapú korlát (csak gyorsítótárban). A landing.js JSON-választ kér; JavaScript
 * nélkül (natív űrlapküldés) egyszerű köszönő- vagy hibaoldal jön.
 */
class SubmissionController extends Controller
{
    public function __invoke(Request $request, Landing $landing, StoreSubmission $store): JsonResponse|Response
    {
        abort_unless($this->originAllowed($request), 403);

        $input = $request->except(['_token']);
        $locale = is_string($input['locale'] ?? null) ? $input['locale'] : 'hu';

        try {
            $store->handle($landing, $input);
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return response()->view('landing.submitted', [
                'locale' => $locale,
                'messages' => collect($exception->errors())->flatten()->unique()->values()->all(),
                'back' => $request->headers->get('referer'),
            ], 422);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'result' => $store->result]);
        }

        return response()->view('landing.submitted', [
            'locale' => $locale,
            'messages' => [],
            'result' => $store->result,
            'back' => $request->headers->get('referer'),
        ]);
    }

    /**
     * Csak a saját domainről (APP_URL) küldött űrlap fogadható el.
     */
    private function originAllowed(Request $request): bool
    {
        $origin = $request->headers->get('origin');
        if (! is_string($origin) || $origin === 'null') {
            return false;
        }

        $expected = parse_url((string) config('app.url'));
        $actual = parse_url($origin);

        return ($actual['host'] ?? null) === ($expected['host'] ?? null)
            && ($actual['scheme'] ?? null) === ($expected['scheme'] ?? null);
    }
}
