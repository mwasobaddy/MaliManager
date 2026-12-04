<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Shareable inspection report with PDF attachment and public link.
 */
class InspectionReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $propertyName,
        public string $reportTitle,
        public string $shareUrl,
        public string $pdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Inspection report — {$this->propertyName} · {$this->reportTitle}");
    }

    public function content(): Content
    {
        return new Content(
            view: 'email.inspection-report',
            text: 'email.inspection-report-text',
            with: [
                'propertyName' => $this->propertyName,
                'reportTitle' => $this->reportTitle,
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
            Attachment::fromData(fn () => $this->pdf, 'inspection-report.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
