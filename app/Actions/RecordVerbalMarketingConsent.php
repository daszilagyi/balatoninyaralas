<?php

namespace App\Actions;

use App\Enums\VerbalConsentChannel;
use App\Jobs\SubscribeToNewsletter;
use App\Models\LandingSubmission;
use App\Models\User;
use App\Support\MailerLite;
use Illuminate\Support\Carbon;

/**
 * Az adminban kijelölt leadek hírlevéllistára küldése, szóban adott hozzájárulás alapján.
 *
 * - A hozzájárulás igazolhatóan rögzül: mikor, milyen úton adta, ki vette fel, megjegyzés.
 *   A korábbi (visszavont) hozzájárulás a `consents.previous_marketing` alatt megmarad.
 * - Aki az űrlapon már hozzájárult, annál az eredeti hozzájárulás marad érvényben.
 * - Kimarad a tesztkitöltés, a már átadott lead, a törölt landing leadje, és az, aki a
 *   megadott időpont **után** iratkozott le.
 */
class RecordVerbalMarketingConsent
{
    /**
     * @param  iterable<LandingSubmission>  $submissions
     * @return array{queued: int, already: int, unsubscribed: int, skipped: int}
     */
    public function handle(iterable $submissions, Carbon $consentAt, VerbalConsentChannel $channel, ?string $note, User $user): array
    {
        $result = ['queued' => 0, 'already' => 0, 'unsubscribed' => 0, 'skipped' => 0];

        foreach ($submissions as $submission) {
            $result[$this->record($submission, $consentAt, $channel, $note, $user)]++;
        }

        return $result;
    }

    private function record(LandingSubmission $submission, Carbon $consentAt, VerbalConsentChannel $channel, ?string $note, User $user): string
    {
        if ($submission->is_test || $submission->landing === null) {
            return 'skipped';
        }

        if ($submission->isOnNewsletter()) {
            return 'already';
        }

        if (! $submission->hasMarketingConsent()) {
            $withdrawnAt = LandingSubmission::query()
                ->where('email_hash', LandingSubmission::emailHash($submission->email))
                ->max('marketing_withdrawn_at');

            if ($withdrawnAt !== null && Carbon::parse($withdrawnAt)->greaterThanOrEqualTo($consentAt)) {
                return 'unsubscribed';
            }

            $this->saveConsent($submission, $consentAt, $channel, $note, $user);
        }

        // Korábbi eredmény (hiba, elutasítás, leiratkozás előtti átadás) törlése: újra megpróbáljuk.
        $submission->forceFill(['newsletter_status' => null, 'newsletter_status_at' => null, 'newsletter_note' => null])->save();

        if (MailerLite::forBrand($submission->landing->brand) !== null) {
            SubscribeToNewsletter::dispatch($submission);
        }

        return 'queued';
    }

    private function saveConsent(LandingSubmission $submission, Carbon $consentAt, VerbalConsentChannel $channel, ?string $note, User $user): void
    {
        $consents = $submission->consents;

        if (filled($consents['marketing'] ?? null)) {
            $consents['previous_marketing'][] = [
                ...$consents['marketing'],
                'withdrawn_at' => $submission->marketing_withdrawn_at?->toIso8601String(),
            ];
        }

        $consents['marketing'] = [
            'at' => $consentAt->toIso8601String(),
            'version' => 'verbal',
            'channel' => $channel->value,
            'note' => $note,
            'recorded_at' => now()->toIso8601String(),
            'recorded_by' => $user->getKey(),
            'recorded_by_name' => $user->name,
        ];

        $submission->forceFill(['consents' => $consents, 'marketing_withdrawn_at' => null]);
    }
}
