<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CallbackRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $customerName,
        public string $phoneNumber,
        public ?string $customerEmail,
        public string $requestMessage,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'New callback request from '.$this->customerName);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.callback-request');
    }
}
