<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Confirms a problem report. It never repeats what was typed, because the address isn't verified. */
class ProblemReportReceived extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public string $reference) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'We received your report '.$this->reference);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.problem-report');
    }
}
