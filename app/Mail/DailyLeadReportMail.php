<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DailyLeadReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $reportDate,
        public int $leadCount,
        public string $csvContents,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Daily leads and follow-ups - '.$this->reportDate);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.daily-lead-report');
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->csvContents, 'daily-leads-'.$this->reportDate.'.csv')
                ->withMime('text/csv'),
        ];
    }
}
