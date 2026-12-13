<?php

namespace App\Console\Commands;

use App\Jobs\SendPlan;
use App\Models\LandingSubmission;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Az esedékes programtervek sorba állítása; percenként fut. */
#[Signature('plan:send')]
#[Description('Az esedékes, időzített programtervek (PDF) kiküldése')]
class PlanSend extends Command
{
    private const BATCH = 20;

    public function handle(): int
    {
        $due = LandingSubmission::query()->where('plan_send_at', '<=', now());
        $queued = 0;

        foreach ((clone $due)->orderBy('plan_send_at')->limit(self::BATCH)->get() as $lead) {
            // Az időpont törlése foglalja le a leadet: két egyszerre futó parancs se küldje kétszer.
            if ((clone $due)->whereKey($lead->getKey())->update(['plan_send_at' => null]) === 1) {
                SendPlan::dispatch($lead);
                $queued++;
            }
        }

        $this->components->info("Kiküldésre sorba állítva: {$queued} programterv.");

        return self::SUCCESS;
    }
}
