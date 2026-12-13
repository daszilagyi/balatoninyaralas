<?php

namespace App\Jobs;

use App\Actions\SyncNewsletterSubscriber;
use App\Models\LandingSubmission;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Egy lead átadása a hírlevélküldőnek a sorban. A sikertelent a `newsletter:sync`
 * ütemezett parancs állítja újra sorba, ezért itt nincs külön újrapróbálás.
 */
class SubscribeToNewsletter implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public LandingSubmission $submission) {}

    public function uniqueId(): string
    {
        return (string) $this->submission->getKey();
    }

    public function handle(SyncNewsletterSubscriber $sync): void
    {
        $sync->handle($this->submission);
    }
}
