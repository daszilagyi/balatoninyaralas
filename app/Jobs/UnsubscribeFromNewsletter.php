<?php

namespace App\Jobs;

use App\Models\LandingSubmission;
use App\Support\MailerLite;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Leiratkoztatás a hírlevélküldőben. A cím titkosítva van a sorban (a lead közben
 * törlődhet). Hibánál kb. másfél napig újrapróbálja, mert a leiratkozásnak át kell mennie.
 */
class UnsubscribeFromNewsletter implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 12;

    public function __construct(public string $brand, public string $email) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600, 3 * 3600, 6 * 3600];
    }

    public function handle(): void
    {
        $client = MailerLite::forBrand($this->brand);

        // Ha közben újra hozzájárult, a friss feliratkozás az érvényes.
        if ($client === null || LandingSubmission::hasActiveMarketingConsent($this->email)) {
            return;
        }

        $subscriber = $client->find($this->email);

        if ($subscriber !== null && in_array($subscriber['status'], ['active', 'unconfirmed'], true)) {
            $client->unsubscribe((string) $subscriber['id']);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('MailerLite: egy leiratkozás nem ment át, kézzel kell elvégezni (failed_jobs).', ['brand' => $this->brand]);
    }
}
