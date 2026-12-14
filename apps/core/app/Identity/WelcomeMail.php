<?php

namespace App\Identity;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class WelcomeMail extends Notification
{
    public function __construct(private string $url, private string $organisationName, private string $recipient) {}

    /** @return list<string> */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject('Welkom bij Kampilo')->greeting('Welkom!')
            ->line('Je bent uitgenodigd als verantwoordelijke van '.$this->organisationName.'.')
            ->line('Activeer je account en stel tweestapsverificatie in. Heb je al een Kampilo-account? Meld je aan met je bestaande wachtwoord.')
            ->line('De organisatie en haar licentie worden door Kampilo Control beheerd. Je hoeft geen licentiebestand te uploaden.')
            ->action('Mijn omgeving activeren', $this->url)->line('Deze persoonlijke activatielink vervalt na 24 uur. Deel de link niet.');

        return app(WelcomeSmtp::class)->prepare($message, $this->recipient);
    }
}
