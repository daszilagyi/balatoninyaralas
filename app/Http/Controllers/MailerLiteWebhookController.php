<?php

namespace App\Http\Controllers;

use App\Models\LandingSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A MailerLite jelzi, ha valaki a hírlevélből leiratkozott vagy spamnek jelölte:
 * a hozzájárulás itt is visszavonódik. A kérés hitelességét a Signature fejléc adja
 * (HMAC-SHA256 a nyers kéréstörzsből a webhook titkával).
 */
class MailerLiteWebhookController extends Controller
{
    public const EVENTS = ['subscriber.unsubscribed', 'subscriber.spam_reported'];

    public function __invoke(Request $request, string $brand): Response
    {
        $secret = config("site.brands.{$brand}.mailerlite.webhook_secret");
        abort_if(blank($secret), 404);

        $signature = hash_hmac('sha256', $request->getContent(), $secret);
        abort_unless(hash_equals($signature, (string) $request->header('Signature')), 403);

        $payload = $request->json()->all();
        foreach (is_array($payload['events'] ?? null) ? $payload['events'] : [$payload] as $event) {
            $email = $event['email'] ?? $event['subscriber']['email'] ?? null;

            if (in_array($event['event'] ?? $event['type'] ?? null, self::EVENTS, true) && is_string($email)) {
                LandingSubmission::withdrawMarketingFor(LandingSubmission::emailHash($email));
            }
        }

        // Minden hiteles kérésre 2xx: különben a MailerLite újraküldi.
        return response()->noContent();
    }
}
