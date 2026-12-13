<?php

namespace App\Actions;

use App\Enums\NewsletterStatus;
use App\Models\LandingSubmission;
use App\Support\MailerLite;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Egy lead átadása a márka MailerLite-listájának.
 *
 * - Csak érvényes marketing-hozzájárulással, teszt nélkül; a hozzájárulást a küldés
 *   pillanatában ellenőrzi (közben leiratkozhatott).
 * - Csak a név, az e-mail-cím, a nyelv, a landing neve és a hozzájárulás időpontja megy
 *   át; telefonszám, üzenet, kvízválasz nem.
 * - Aki a MailerLite-ban leiratkozott, csak akkor kerül vissza, ha **utána** adott új
 *   hozzájárulást; különben a leiratkozást itt is átvezetjük.
 * - Hibánál nem dob kivételt: az állapot a leadre kerül, az ütemező újrapróbálja.
 */
class SyncNewsletterSubscriber
{
    public function handle(LandingSubmission $submission): void
    {
        $client = MailerLite::forBrand($submission->landing?->brand);

        if ($client === null
            || $submission->is_test
            || ! $submission->hasMarketingConsent()
            || $submission->newsletter_status === NewsletterStatus::Synced) {
            return;
        }

        try {
            $this->sync($client, $submission);
        } catch (ConnectionException) {
            $this->mark($submission, NewsletterStatus::Failed, 'A MailerLite nem érhető el.');
        } catch (RequestException $exception) {
            $this->failed($submission, $exception->response);
        }
    }

    private function sync(MailerLite $client, LandingSubmission $submission): void
    {
        $consentAt = Carbon::parse($submission->consents['marketing']['at'])->utc();
        $existing = $client->find($submission->email);
        $status = $existing['status'] ?? null;

        if (in_array($status, ['bounced', 'junk'], true)) {
            $this->mark($submission, NewsletterStatus::Rejected, $status === 'junk'
                ? 'A címzett korábban spamnek jelölte a leveleinket.'
                : 'Erre a címre korábban nem lehetett levelet kézbesíteni.');

            return;
        }

        // Az időpontot UTC-nek vesszük (a dokumentáció nem mondja ki): ha helyi idő lenne, az
        // is a leiratkozás javára téved. Hiányzó időpontnál szintén a leiratkozás az erősebb.
        $unsubscribedAt = filled($existing['unsubscribed_at'] ?? null) ? Carbon::parse($existing['unsubscribed_at'], 'UTC') : null;
        if ($status === 'unsubscribed' && ($unsubscribedAt === null || $unsubscribedAt->greaterThanOrEqualTo($consentAt))) {
            $submission->withdrawMarketing();

            return;
        }

        $client->subscribe(
            $submission->email,
            array_filter([
                'name' => $submission->name,
                'nyelv' => $submission->locale,
                'landing' => $submission->landing->adminTitle(),
            ], fn (?string $value) => filled($value)),
            $consentAt->format('Y-m-d H:i:s'),
            resubscribe: $status === 'unsubscribed',
        );

        $this->mark($submission, NewsletterStatus::Synced);
    }

    private function failed(LandingSubmission $submission, Response $response): void
    {
        $httpStatus = $response->status();

        // Más 422 (pl. rossz csoport) beállítási hiba: javítás után újra átadható.
        if ($httpStatus === 422 && $response->json('errors.email') !== null) {
            $this->mark($submission, NewsletterStatus::Rejected, 'A MailerLite nem fogadta el a címet.');

            return;
        }

        Log::warning('MailerLite: a feliratkozó átadása nem sikerült.', ['submission_id' => $submission->getKey(), 'status' => $httpStatus]);

        $this->mark($submission, NewsletterStatus::Failed, match (true) {
            in_array($httpStatus, [401, 403], true) => 'A MailerLite-kapcsolat kulcsa érvénytelen, a fejlesztőnek kell megújítania.',
            $httpStatus === 429 => 'A MailerLite túl sok kérést kapott.',
            default => "A MailerLite hibát jelzett ({$httpStatus}).",
        });
    }

    private function mark(LandingSubmission $submission, NewsletterStatus $status, ?string $note = null): void
    {
        $submission->forceFill([
            'newsletter_status' => $status,
            'newsletter_status_at' => now(),
            'newsletter_note' => $note,
        ])->save();
    }
}
