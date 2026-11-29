<?php

namespace App\Mail;

use App\Models\SiteVisitBooking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SiteVisitBookingMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public SiteVisitBooking $booking) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Site visit request: '.$this->booking->service_title);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.site-visit-booking');
    }
}
