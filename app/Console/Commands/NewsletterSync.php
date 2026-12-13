<?php

namespace App\Console\Commands;

use App\Jobs\SubscribeToNewsletter;
use App\Models\LandingSubmission;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * A még át nem adott, hozzájárulást adó leadek sorba állítása: a bekapcsolás előtt
 * érkezettek és az átmeneti hiba miatt kimaradtak. Ütemezve fut.
 */
#[Signature('newsletter:sync')]
#[Description('A hírlevélre feliratkozott, még át nem adott leadek átadása a MailerLite-nak')]
class NewsletterSync extends Command
{
    /** Egy futásban ennyi lead (leadenként 2 kérés; a MailerLite percenként 120-at enged). */
    private const BATCH = 50;

    public function handle(): int
    {
        $leads = LandingSubmission::query()
            ->awaitingNewsletter()
            ->orderBy('newsletter_status_at')
            ->orderBy('id')
            ->limit(self::BATCH)
            ->get();

        $leads->each(fn (LandingSubmission $lead) => SubscribeToNewsletter::dispatch($lead));

        $this->components->info("Átadásra sorba állítva: {$leads->count()} lead.");

        return self::SUCCESS;
    }
}
