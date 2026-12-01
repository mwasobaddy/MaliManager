<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Scheduled board pack: a PDF snapshot of collection, arrears, and
 * property P&L for owners and managers. The PDF bytes ride along as an
 * attachment so the pack survives forwarding outside the app.
 */
class BoardPackMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $organizationName,
        public string $periodLabel,
        public string $pdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Board pack — {$this->organizationName} · {$this->periodLabel}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'email.board-pack',
            text: 'email.board-pack-text',
            with: [
                'organizationName' => $this->organizationName,
                'periodLabel' => $this->periodLabel,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdf, "board-pack-{$this->periodLabel}.pdf")
                ->withMime('application/pdf'),
        ];
    }
}
