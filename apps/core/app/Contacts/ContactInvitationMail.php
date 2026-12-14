<?php

namespace App\Contacts;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Fixed invitation template, created only from the revalidated explicit invitation DTO. */
final class ContactInvitationMail extends Notification
{
    public const SUBJECT = 'Je contactuitnodiging voor Kampilo';

    public function __construct(#[\SensitiveParameter] private string $url, private string $organisationName, private string $recipient) {}

    /** @return list<class-string> */
    public function via(mixed $notifiable): array
    {
        return [ContactInvitationMailChannel::class];
    }

    public function recipient(): string
    {
        return $this->recipient;
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage)->subject(self::SUBJECT)->greeting('Je bent uitgenodigd!')
            ->line('Je contact is uitgenodigd voor '.$this->organisationName.'.')
            ->line('Open de persoonlijke link om de uitnodiging te beoordelen. Heb je al een Kampilo-account? Meld je aan met je bestaande account.')
            ->action('Uitnodiging bekijken', $this->url)
            ->line('Deze persoonlijke link vervalt na 24 uur. Deel de link niet.');
    }
}
