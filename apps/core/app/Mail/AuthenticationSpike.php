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

    public function environmentLabel(): string
    {
        // APP_ENV is also production on hosted DEV. Never use a request Host header.
        return match (rtrim((string) config('app.url'), '/')) {
            'https://dev.kampilo.be' => 'Core DEV',
            'https://kampilo.be' => 'Core productie',
            default => app()->environment('testing') ? 'Core test' : 'Core · omgeving onbekend',
        };
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Kampilo · '.$this->environmentLabel().' · Ongewoon veel aanmeldpogingen');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.authentication-spike', with: ['environmentLabel' => $this->environmentLabel()]);
    }
}
