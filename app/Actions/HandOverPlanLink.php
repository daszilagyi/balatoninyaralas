<?php

namespace App\Actions;

use App\Enums\NewsletterStatus;
use App\Models\LandingSubmission;
use App\Support\MailerLite;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;

/**
 * A vendég programtervének (PDF) linkje a MailerLite-ba: a feliratkozó „Programterv link”
 * mezőjének frissülése indítja ott az automatizmust, amely a levelet kiküldi.
 *
 * Hamis, ha a vendégnek nem a MailerLite küldi a levelet (nincs marketing-hozzájárulás,
 * nincs bekapcsolva, a cím nem aktív, vagy az átadás nem sikerült): ilyenkor a hívó a saját
 * levelünket küldi, hogy a kért terv mindenképp megérkezzen.
 */
class HandOverPlanLink
{
    public function __construct(private SyncNewsletterSubscriber $sync) {}

    public function handle(LandingSubmission $submission): bool
    {
        $client = MailerLite::forBrand($submission->landing?->brand);

        if ($client === null || ! $submission->landing->setting('plan_newsletter') || ! $submission->hasMarketingConsent()) {
            return false;
        }

        // A kitöltéskori átadás még várhat a sorban, vagy elakadhatott.
        $this->sync->handle($submission);

        if ($submission->newsletter_status !== NewsletterStatus::Synced || ! $submission->hasMarketingConsent()) {
            return false;
        }

        try {
            $subscriber = $client->find($submission->email);

            // Megerősítésre váró vagy leiratkozott címnek a MailerLite nem küld automatikus levelet.
            if (($subscriber['status'] ?? null) !== 'active') {
                return false;
            }

            // A küldés sorszáma miatt a mező értéke az átírt tervnél is változik, így újra indul a levél.
            $link = $submission->planUrl().'?v='.($submission->plan_sends + 1);
            $saved = $client->updateFields((string) $subscriber['id'], [MailerLite::PLAN_FIELD => $link]);
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('MailerLite: a programterv linkjének átadása nem sikerült.', [
                'submission_id' => $submission->getKey(),
                'status' => $exception instanceof RequestException ? $exception->response->status() : null,
            ]);

            return false;
        }

        // Ha a mező hiányzik a fiókból, a MailerLite hiba nélkül elhagyhatja az értéket.
        if (($saved[MailerLite::PLAN_FIELD] ?? null) !== $link) {
            Log::warning('MailerLite: hiányzik a „Programterv link” mező (php artisan mailerlite:setup).', ['submission_id' => $submission->getKey()]);

            return false;
        }

        return true;
    }
}
