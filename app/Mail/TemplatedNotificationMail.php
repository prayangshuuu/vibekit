<?php

namespace App\Mail;

use App\Services\BrandingService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TemplatedNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $titleText,
        public readonly string $bodyText,
        public readonly ?string $actionUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->titleText,
        );
    }

    public function content(): Content
    {
        $branding = app(BrandingService::class)->publicBranding();

        return new Content(
            view: 'emails.notification',
            with: [
                'brandName' => $branding['name'],
                'primaryColor' => $branding['theme']['primary_color'],
                'accentColor' => $branding['theme']['accent_color'],
                'subjectLine' => $this->titleText,
                'title' => $this->titleText,
                'body' => $this->bodyText,
                'actionUrl' => $this->actionUrl,
            ],
        );
    }
}
