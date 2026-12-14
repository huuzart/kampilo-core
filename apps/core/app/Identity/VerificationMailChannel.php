<?php

namespace App\Identity;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Refuse silent/log delivery before rendering account confirmation tokens. */
final class VerificationMailChannel extends MailChannel
{
    public function send($notifiable, Notification $notification)
    {
        if (! $notification instanceof VerifyEmail) {
            return parent::send($notifiable, $notification);
        }
        try {
            if (! $notifiable instanceof User || $notifiable->hasVerifiedEmail()
                || filter_var($notifiable->email, FILTER_VALIDATE_EMAIL) === false
                || $notifiable->routeNotificationFor('mail', $notification) !== $notifiable->email) {
                throw new VerificationMailFailure;
            }
            $local = app()->environment('local', 'testing') && config('mail.default') === 'array' && config('mail.driver') === null;
            if (! $local && ! app(VerificationSmtp::class)->configured()) {
                throw new VerificationMailFailure;
            }
            $message = $notification->toMail($notifiable);
            if (! $message instanceof MailMessage) {
                throw new VerificationMailFailure;
            }
            $message = $local ? $message->mailer('array')->from((string) config('mail.from.address'), (string) config('mail.from.name'))
                : app(VerificationSmtp::class)->prepare($message, $notifiable->email);

            $sent = $this->mailer->mailer($message->mailer)->send($this->buildView($message), array_merge($message->data(), $this->additionalMessageData($notification)), $this->messageBuilder($notifiable, $notification, $message));
            if ($sent === null) {
                throw new VerificationMailFailure;
            }

            return $sent;
        } catch (\Throwable) {
            throw new VerificationMailFailure;
        }
    }
}
