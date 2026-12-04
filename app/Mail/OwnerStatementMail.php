<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Monthly owner statement as a PDF attachment, plus the share link so it
 * can be opened on a phone without the attachment.
 */
class OwnerStatementMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $propertyName,
        public string $periodLabel,
        public string $shareUrl,
        public string $pdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Owner statement — {$this->propertyName} · {$this->periodLabel}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'email.owner-statement',
            text: 'email.owner-statement-text',
            with: [
                'propertyName' => $this->propertyName,
                'periodLabel' => $this->periodLabel,
                'shareUrl' => $this->shareUrl,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdf, "owner-statement-{$this->periodLabel}.pdf")
                ->withMime('application/pdf'),
        ];
    }
}
