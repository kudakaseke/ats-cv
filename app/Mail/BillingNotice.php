<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class BillingNotice extends Mailable
{
    public function __construct(
        public readonly string $customerName,
        public readonly string $subjectLine,
        public readonly string $headline,
        public readonly string $messageText,
        public readonly ?string $receiptNumber = null,
        private readonly ?string $receiptPdf = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.billing.notice', text: 'emails.billing.notice-text', with: [
            'actionUrl' => route('subscription'),
            'supportEmail' => config('billing.support_email'),
        ]);
    }

    public function attachments(): array
    {
        return $this->receiptPdf === null ? [] : [
            Attachment::fromData(fn () => $this->receiptPdf, 'Receipt.pdf')->withMime('application/pdf'),
        ];
    }
}
