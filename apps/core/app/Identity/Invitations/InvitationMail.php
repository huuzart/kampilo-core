<?php

namespace App\Identity\Invitations;

use App\Identity\VerificationSmtp;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class InvitationMail extends Notification
{
    public const SUBJECT = 'Je Kampilo-uitnodiging';

    public function __construct(private readonly string $url, private readonly string $recipient) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject(self::SUBJECT)
            ->line('Er is een uitnodiging voorbereid voor je geverifieerde Kampilo-account.')
            ->line('Meld je aan met dit e-mailadres. Controleer de organisatie en rol vóór je de uitnodiging aanvaardt.')
            ->action('Uitnodiging bekijken', $this->url)
            ->line('Publieke registratie is gesloten. Activering van een nieuw account volgt afzonderlijk.');

        if (app()->environment('local', 'testing') && config('mail.default') === 'array' && config('mail.driver') === null) {
            return $message->mailer('array')->from((string) config('mail.from.address'), (string) config('mail.from.name'));
        }

        return app(VerificationSmtp::class)->prepareInvitation($message, $this->recipient);
    }
}
