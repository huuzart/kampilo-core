<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Only aggregates, no request data, account identifiers or links. */
final class AuthenticationSpike extends Mailable
{
    public function __construct(
        public readonly int $attempts,
        public readonly int $failed,
        public readonly int $blocked,
        public readonly int $sources,
        public readonly int $targets,
        public readonly string $fromUtc,
        public readonly string $untilUtc,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Kampilo · Ongewoon veel aanmeldpogingen');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.authentication-spike');
    }
}
