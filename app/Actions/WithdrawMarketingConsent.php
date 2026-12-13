<?php

namespace App\Actions;

use App\Jobs\UnsubscribeFromNewsletter;
use App\Models\LandingSubmission;
use App\Support\MailerLite;

/**
 * Leiratkozás a saját oldalunkról: a hozzájárulás visszavonása a cím minden leadjén,
 * és leiratkoztatás a hírlevélküldőben is.
 */
class WithdrawMarketingConsent
{
    public function handle(LandingSubmission $submission): void
    {
        $submission->withdrawMarketing();

        foreach (MailerLite::brands() as $brand) {
            UnsubscribeFromNewsletter::dispatch($brand, $submission->email);
        }
    }
}
