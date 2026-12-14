<?php

namespace App\Contacts;

use App\Identity\VerificationSmtp;
use Illuminate\Mail\SentMessage;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Notification;

/** Refuse fallback/log transports before rendering a signed invitation link. */
final class ContactInvitationMailChannel extends MailChannel
{
    public function send($notifiable, Notification $notification): SentMessage
    {
        try {
            if (! $notification instanceof ContactInvitationMail || strlen($notification->recipient()) > 254
                || filter_var($notification->recipient(), FILTER_VALIDATE_EMAIL) === false
                || $notifiable->routeNotificationFor('mail', $notification) !== $notification->recipient()) {
                throw new ContactInvitationMailFailure;
            }
            $local = app()->environment('local', 'testing') && config('mail.default') === 'array' && config('mail.driver') === null;
            if (! $local && ! app(VerificationSmtp::class)->configured()) {
                throw new ContactInvitationMailFailure;
            }
            $message = $notification->toMail($notifiable);
            $message = $local ? $message->mailer('array')->from((string) config('mail.from.address'), (string) config('mail.from.name'))
                : app(VerificationSmtp::class)->prepareContactInvitation($message, $notification->recipient());
            $sent = $this->mailer->mailer($message->mailer)->send($this->buildView($message), array_merge($message->data(), $this->additionalMessageData($notification)), $this->messageBuilder($notifiable, $notification, $message));
            if ($sent === null) {
                throw new ContactInvitationMailFailure;
            }

            return $sent;
        } catch (\Throwable) {
            throw new ContactInvitationMailFailure;
        }
    }
}
