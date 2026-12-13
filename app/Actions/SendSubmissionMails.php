<?php

namespace App\Actions;

use App\Mail\LeadNotification;
use App\Mail\LeadThankYou;
use App\Models\LandingSubmission;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * A kitöltés utáni levelek sorba állítása: köszönő levél a látogatónak (az ő nyelvén),
 * értesítő a lead-címzetteknek (csak összefoglaló + link az adminra, kapcsolati adat nélkül).
 * A küldést a cronból futó queue:work végzi.
 */
class SendSubmissionMails
{
    public function handle(LandingSubmission $submission): void
    {
        // Ha a terv azonnal megy, az a levél köszöni meg a kitöltést; ne jöjjön kettő egymás után.
        if ($submission->plan_send_at === null || $submission->plan_send_at->isFuture()) {
            Mail::to($submission->email)
                ->locale($submission->locale)
                ->queue(new LeadThankYou($submission));
        }

        $this->notifySales($submission);
    }

    public function notifySales(LandingSubmission $submission): void
    {
        $recipients = $submission->landing?->leadRecipients() ?? [];
        if ($recipients === []) {
            Log::warning('Új lead, de nincs értesítendő címzett.', ['landing_id' => $submission->landing_id]);

            return;
        }

        Mail::to($recipients)
            ->locale('hu')
            ->queue(new LeadNotification($submission));
    }
}
