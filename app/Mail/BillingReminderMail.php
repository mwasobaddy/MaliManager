<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BillingReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $organizationName,
        public string $planName,
        public string $body,
        public ?string $mailSubject = null,
        public ?string $mailFooter = null,
        public ?string $mailLocale = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->mailSubject ?? "Billing reminder for {$this->organizationName}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'email.billing-reminder',
            text: 'email.billing-reminder-text',
            with: [
                'subject' => $this->mailSubject ?? "Billing reminder for {$this->organizationName}",
                'footer' => $this->mailFooter ?? 'Sign in to MaliManager to pay from the Billing page. To change how you receive these reminders, update your notification preference in settings.',
            ],
        );
    }
}
