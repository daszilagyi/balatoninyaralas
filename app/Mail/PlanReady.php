<?php

namespace App\Mail;

use App\Landing\PlanDocument;
use App\Models\LandingSubmission;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * „Összeállítottuk a programodat”: a kért terv PDF-mellékletben. Ezt a vendég kérte, ezért
 * marketing-hozzájárulás nélkül is megy. A küldést a SendPlan job végzi (a sorban), a
 * szöveg a landing `email.{nyelv}.plan_subject` / `plan_body` mezőiből jön.
 */
class PlanReady extends Mailable
{
    public function __construct(public LandingSubmission $submission) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), $this->brand()['name'] ?? config('app.name')),
            subject: $this->title(),
        );
    }

    public function headers(): Headers
    {
        if (! $this->submission->hasMarketingConsent()) {
            return new Headers;
        }

        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->submission->unsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.lead-thank-you',
            text: 'mail.lead-thank-you-text',
            with: [
                'name' => $this->submission->name,
                'title' => $this->title(),
                'body' => $this->texts()['plan_body'] ?? __('Elkészült a személyre szabott balatoni programterved, a levélhez csatolt PDF-ben találod. Nyomtasd ki, vagy mentsd el a telefonodra!'),
                'resultSummary' => $this->submission->details['result_summary'] ?? null,
                'plan' => [],
                'answers' => [],
                'brand' => $this->brand(),
                'unsubscribeUrl' => $this->submission->hasMarketingConsent() ? $this->submission->unsubscribeUrl() : null,
            ],
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => PlanDocument::pdf($this->submission), PlanDocument::filename($this->submission))
                ->withMime('application/pdf'),
        ];
    }

    private function title(): string
    {
        return $this->texts()['plan_subject'] ?? __('Összeállítottuk a programodat');
    }

    /** @return array<string, string> */
    private function texts(): array
    {
        return array_filter((array) ($this->submission->landing?->email[$this->submission->locale] ?? []), fn (mixed $text) => is_string($text) && $text !== '');
    }

    /** @return array<string, mixed> */
    private function brand(): array
    {
        return (array) config('site.brands.'.($this->submission->landing?->brand ?? config('site.default_brand')), []);
    }
}
