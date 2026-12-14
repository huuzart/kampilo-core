<?php

namespace App\Identity;

use App\Contacts\ContactInvitationTransport;
use App\Identity\Invitations\InvitationMail;
use App\Identity\Invitations\InvitationTransport;
use App\Mail\StrictSmtpProfile;
use Illuminate\Mail\MailManager;
use Illuminate\Notifications\Messages\MailMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

/** Account verification uses strict SMTP; ordinary mail remains disabled. */
final class VerificationSmtp
{
    public const MAILER = 'kampilo_account_verification';

    public function __construct(private StrictSmtpProfile $smtp) {}

    public function configured(): bool
    {
        try {
            $this->profile(config('mail.mailers.'.self::MAILER));

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function prepare(MailMessage $message, string $recipient): MailMessage
    {
        if (! $this->configured()) {
            throw new VerificationMailFailure;
        }
        $profile = $this->profile(config('mail.mailers.'.self::MAILER));
        // Never reuse the previous recipient binding.
        app(MailManager::class)->purge(self::MAILER);
        app(MailManager::class)->extend(self::MAILER, fn (array $configuration): VerificationTransport => $this->transport($configuration, $recipient));

        return $message->mailer(self::MAILER)->from($profile['from_address'], $profile['from_name']);
    }

    /** @param array<string,mixed> $configuration */
    public function transport(#[\SensitiveParameter] array $configuration, string $recipient): VerificationTransport
    {
        $profile = $this->profile($configuration);

        return new VerificationTransport($this->client($profile), $recipient, $profile['from_address']);
    }

    /** Reuse the verified profile and clear cached recipient/purpose bindings every time. */
    public function prepareContactInvitation(MailMessage $message, string $recipient): MailMessage
    {
        if (! $this->configured()) {
            throw new VerificationMailFailure;
        }
        app(MailManager::class)->purge(self::MAILER);
        app(MailManager::class)->extend(self::MAILER, fn (array $configuration): ContactInvitationTransport => $this->contactInvitationTransport($configuration, $recipient));

        $profile = $this->profile(config('mail.mailers.'.self::MAILER));

        return $message->mailer(self::MAILER)->from($profile['from_address'], $profile['from_name']);
    }

    /** @param array<string,mixed> $configuration */
    public function contactInvitationTransport(#[\SensitiveParameter] array $configuration, string $recipient): ContactInvitationTransport
    {
        $profile = $this->profile($configuration);

        return new ContactInvitationTransport($this->client($profile), $recipient, $profile['from_address']);
    }

    public function prepareInvitation(MailMessage $message, string $recipient): MailMessage
    {
        if (! $this->configured()) {
            throw new VerificationMailFailure;
        }
        app(MailManager::class)->purge(self::MAILER);
        app(MailManager::class)->extend(self::MAILER, fn (array $configuration): InvitationTransport => $this->invitationTransport($configuration, $recipient));
        $profile = $this->profile(config('mail.mailers.'.self::MAILER));

        return $message->mailer(self::MAILER)->from($profile['from_address'], $profile['from_name']);
    }

    /** @param array<string,mixed> $configuration */
    public function invitationTransport(#[\SensitiveParameter] array $configuration, string $recipient): InvitationTransport
    {
        $profile = $this->profile($configuration);

        return new InvitationTransport($this->client($profile), $recipient, $profile['from_address'], InvitationMail::SUBJECT);
    }

    /** @param array{host:string,port:int,scheme:string,username:string,password:string,from_address:string,from_name:string,local_domain:string,timeout:int,ca_file:string} $profile */
    private function client(#[\SensitiveParameter] array $profile): EsmtpTransport
    {
        return $this->smtp->transport($profile);
    }

    /** @return array{host:string,port:int,scheme:string,username:string,password:string,from_address:string,from_name:string,local_domain:string,timeout:int,ca_file:string} */
    private function profile(#[\SensitiveParameter] mixed $configuration): array
    {
        try {
            return $this->smtp->validate($configuration, self::MAILER);
        } catch (\Throwable) {
            throw new VerificationMailFailure;
        }
    }
}
