<?php

namespace App\Mail;

use App\Models\LandingSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * Köszönő levél a látogatónak, a kitöltés nyelvén. A szöveg a landing űrlapblokkjából
 * jön (email_body, különben success_body), saját HTML-es landingnél a landing email-szövegeiből; marketing-hozzájárulásnál leiratkozó linkkel.
 */
class LeadThankYou extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public LandingSubmission $submission) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), $this->brand()['name'] ?? config('app.name')),
            subject: $this->formText()['success_title'] ?? __('Köszönjük, megkaptuk!'),
        );
    }

    public function headers(): Headers
    {
        if (! $this->submission->hasMarketingConsent()) {
            return new Headers;
        }

        // Egy kattintásos leiratkozás a levelezőprogramból (RFC 8058).
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->submission->unsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        $text = $this->formText();
        // Külön, időzített levélben érkező tervnél itt még nem áruljuk el.
        $planFollows = $this->submission->plan_send_at !== null || $this->submission->plan_sent_at !== null;

        return new Content(
            view: 'mail.lead-thank-you',
            text: 'mail.lead-thank-you-text',
            with: [
                'name' => $this->submission->name,
                'title' => $text['success_title'] ?? __('Köszönjük, megkaptuk!'),
                'body' => $text['email_body'] ?? $text['success_body'] ?? __('Hamarosan jelentkezünk a megadott e-mail-címen.'),
                // Saját HTML-es landingnél a válaszkulcsok nem olvashatók: ott az eredmény és a terv megy.
                'answers' => $this->submission->landing?->isHtml() ? [] : $this->submission->readableAnswers(),
                'resultSummary' => $planFollows ? null : $this->submission->details['result_summary'] ?? null,
                'plan' => $planFollows ? [] : (array) ($this->submission->details['plan'] ?? []),
                'brand' => $this->brand(),
                'unsubscribeUrl' => $this->submission->hasMarketingConsent() ? $this->submission->unsubscribeUrl() : null,
            ],
        );
    }

    /**
     * Az űrlapblokk szövegei a kitöltés nyelvén (az élő változatból).
     *
     * @return array<string, string>
     */
    private function formText(): array
    {
        $landing = $this->submission->landing;
        if ($landing?->isHtml()) {
            $email = (array) ($landing->email[$this->submission->locale] ?? []);

            return array_filter(['success_title' => $email['subject'] ?? null, 'email_body' => $email['body'] ?? null], 'is_string');
        }

        $form = collect($this->submission->landing?->blocks ?? [])->firstWhere('type', 'form');

        return array_filter((array) ($form['text'][$this->submission->locale] ?? []), 'is_string');
    }

    /**
     * @return array<string, string|null>
     */
    private function brand(): array
    {
        return (array) config('site.brands.'.($this->submission->landing?->brand ?? config('site.default_brand')), []);
    }
}
