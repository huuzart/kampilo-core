<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use LogicException;

final class BoundedMailSender implements NotificationMailSender
{
    public function available(User $recipient): bool
    {
        // A live provider proof requires a configured SMTP transport and one explicit owned recipient.
        return config('notifications.live_email_enabled') === true
            && config('mail.default') === 'smtp'
            && is_string(config('notifications.allowed_recipient'))
            && hash_equals((string) config('notifications.allowed_recipient'), $recipient->email)
            && is_numeric(config('mail.mailers.smtp.timeout'))
            && (float) config('mail.mailers.smtp.timeout') > 0
            && (float) config('mail.mailers.smtp.timeout') <= 5;
    }

    public function send(User $recipient, string $title, string $message): void
    {
        if (! $this->available($recipient)) {
            throw new LogicException('SMTP_TEST_CONFIGURATION_REQUIRED');
        }
        Mail::raw($message."\n\nOpen Kampilo om de melding veilig te bekijken.", function (Message $mail) use ($recipient, $title): void {
            $mail->to($recipient->email)->subject($title);
        });
    }
}
