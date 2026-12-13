<?php

namespace App\Jobs;

use App\Actions\HandOverPlanLink;
use App\Mail\PlanReady;
use App\Models\LandingSubmission;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * A programterv eljuttatása egy vendégnek (a `plan:send` állítja sorba): a MailerLite kapja
 * meg a PDF linkjét, vagy a saját levelünk megy a csatolt PDF-fel.
 */
class SendPlan implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 600, 3600];

    public bool $deleteWhenMissingModels = true;

    public function __construct(public LandingSubmission $submission) {}

    public function handle(HandOverPlanLink $handOver): void
    {
        $viaMailerLite = $handOver->handle($this->submission);

        if (! $viaMailerLite) {
            Mail::to($this->submission->email)
                ->locale($this->submission->locale)
                ->send(new PlanReady($this->submission));
        }

        $this->submission->forceFill([
            'plan_sent_at' => now(),
            'plan_sends' => $this->submission->plan_sends + 1,
            'plan_error' => null,
            'plan_channel' => $viaMailerLite ? 'mailerlite' : 'email',
        ])->save();
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('A programterv kiküldése nem sikerült.', ['submission_id' => $this->submission->getKey(), 'exception' => $exception === null ? null : $exception::class]);

        $this->submission->forceFill(['plan_error' => 'A levél kiküldése többszöri próbálkozásra sem sikerült. Időzítsd újra, és ha ismét hibás, szólj a fejlesztőnek.'])->save();
    }
}
