<?php

namespace App\Mail;

use App\Filament\Resources\DevelopmentRequests\DevelopmentRequestResource;
use App\Models\DevelopmentRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Értesítő a fejlesztőnek az új fejlesztési kérésről, link az adminra.
 */
class DevelopmentRequestCreated extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public DevelopmentRequest $request) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Fejlesztési kérés: '.$this->request->title);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.development-request',
            text: 'mail.development-request-text',
            with: [
                'title' => $this->request->title,
                'description' => $this->request->description,
                'requestedBy' => $this->request->user?->name,
                'landingTitle' => $this->request->landing?->adminTitle(),
                'url' => DevelopmentRequestResource::getUrl('edit', ['record' => $this->request], panel: 'admin'),
            ],
        );
    }
}
