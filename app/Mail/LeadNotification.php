<?php

namespace App\Mail;

use App\Filament\Resources\Leads\LeadResource;
use App\Models\LandingSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Értesítő az új leadről a lead-címzetteknek. Név, e-mail, telefon és üzenet nincs
 * benne (a levél továbbítható, kiszivároghat): csak összefoglaló és link az adminra.
 */
class LeadNotification extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public LandingSubmission $submission) {}

    public function envelope(): Envelope
    {
        $flag = $this->submission->callback_requested ? ' – visszahívást kér' : '';

        return new Envelope(
            subject: 'Új lead: '.$this->landingTitle().$flag,
        );
    }

    public function content(): Content
    {
        $details = $this->submission->details ?? [];

        return new Content(
            view: 'mail.lead-notification',
            text: 'mail.lead-notification-text',
            with: [
                'landingTitle' => $this->landingTitle(),
                'receivedAt' => $this->submission->created_at->timezone(config('app.timezone'))->format('Y. m. d. H:i'),
                'language' => (string) config("site.locales.{$this->submission->locale}.hu_name", $this->submission->locale),
                'callback' => $this->submission->callback_requested,
                'marketing' => $this->submission->hasMarketingConsent(),
                'summary' => array_filter([
                    'Létszám' => $details['party_size'] ?? null,
                    'Tervezett érkezés' => $details['arrival_date'] ?? null,
                    'Eredmény' => $details['result_summary'] ?? null,
                    'Pontszám' => $this->submission->score,
                ]),
                'answers' => $this->submission->readableAnswers(),
                'source' => $this->submission->utm['utm_source'] ?? null,
                'campaign' => $this->submission->utm['utm_campaign'] ?? null,
                'url' => LeadResource::getUrl('view', ['record' => $this->submission], panel: 'admin'),
            ],
        );
    }

    private function landingTitle(): string
    {
        return $this->submission->landing?->adminTitle() ?? 'landing';
    }
}
