<?php

namespace App\Identity\Access;

use App\Identity\WelcomeSmtp;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class EmployeeInvitationMail extends Notification
{
    public function __construct(private string $url, private string $organisation, private string $recipient) {}

    /** @return list<string> */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return app(WelcomeSmtp::class)->prepare((new MailMessage)->subject('Welkom bij Kampilo')->greeting('Welkom!')->line('Je bent uitgenodigd voor '.$this->organisation.'.')->line('Activeer je toegang. Heb je al een Kampilo-account? Meld je dan aan met je bestaande wachtwoord.')->action('Toegang activeren', $this->url)->line('Deze persoonlijke link vervalt na 24 uur. Deel de link niet.'), $this->recipient);
    }
}
