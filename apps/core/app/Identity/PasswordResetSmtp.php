<?php

namespace App\Identity;

use App\Mail\StrictSmtpProfile;
use Illuminate\Mail\MailManager;
use Illuminate\Notifications\Messages\MailMessage;

/** Dedicated verified-account reset transport; unrelated mail remains disabled. */
final class PasswordResetSmtp
{
    public const MAILER = 'kampilo_password_reset';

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
            if (app()->environment('local', 'testing') && config('mail.default') === 'array' && config('mail.driver') === null) {
                return $message->mailer('array');
            }
            throw new \RuntimeException('RESET_SMTP_CONFIGURATION_INVALID');
        }
        $profile = $this->profile(config('mail.mailers.'.self::MAILER));
        // Never reuse the previous recipient binding.
        app(MailManager::class)->purge(self::MAILER);
        app(MailManager::class)->extend(self::MAILER, fn (array $configuration): PasswordResetTransport => $this->transport($configuration, $recipient));

        return $message->mailer(self::MAILER)->from($profile['from_address'], $profile['from_name']);
    }

    /** @param array<string,mixed> $configuration */
    public function transport(#[\SensitiveParameter] array $configuration, string $recipient): PasswordResetTransport
    {
        $profile = $this->profile($configuration);

        return new PasswordResetTransport($this->smtp->transport($profile), $recipient, $profile['from_address']);
    }

    /** @return array{host:string,port:int,scheme:string,username:string,password:string,from_address:string,from_name:string,local_domain:string,timeout:int,ca_file:string} */
    private function profile(#[\SensitiveParameter] mixed $configuration): array
    {
        try {
            return $this->smtp->validate($configuration, self::MAILER);
        } catch (\Throwable) {
            throw new \RuntimeException('RESET_SMTP_CONFIGURATION_INVALID');
        }
    }
}
