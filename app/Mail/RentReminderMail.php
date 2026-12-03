<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RentReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $propertyName,
        public string $body,
        public ?string $mailSubject = null,
        public ?string $mailFooter = null,
        public ?string $mailLocale = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->mailSubject
                ?? 'Rent reminder'.($this->propertyName !== '' ? " for {$this->propertyName}" : ''),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'email.rent-reminder',
            text: 'email.rent-reminder-text',
            with: [
                'subject' => $this->mailSubject ?? 'Rent reminder',
                'footer' => $this->mailFooter ?? 'If you already paid, please ignore this message or contact your landlord.',
            ],
        );
    }
}
