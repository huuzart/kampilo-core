<?php

namespace App\Identity;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/** Reject other recipients before SMTP; never rewrite a personal activation link to another mailbox. */
final class PasswordResetTransport implements TransportInterface
{
    public function __construct(private readonly TransportInterface $smtp, private readonly string $recipient, private readonly string $sender)
    {
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false || filter_var($sender, FILTER_VALIDATE_EMAIL) === false) {
            throw new \RuntimeException('RESET_SMTP_TEST_RECIPIENT_REFUSED');
        }
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $envelope ??= Envelope::create($message);
        if (! $message instanceof Email || count($envelope->getRecipients()) !== 1
            || $envelope->getRecipients()[0]->getAddress() !== $this->recipient
            || $envelope->getSender()->getAddress() !== $this->sender
            || count($message->getTo()) !== 1 || $message->getTo()[0]->getAddress() !== $this->recipient
            || count($message->getFrom()) !== 1 || $message->getFrom()[0]->getAddress() !== $this->sender
            || $message->getCc() !== [] || $message->getBcc() !== [] || $message->getReplyTo() !== []
            || $message->getSubject() !== 'Stel je Kampilo-wachtwoord opnieuw in' || $message->getAttachments() !== []) {
            throw new \RuntimeException('RESET_SMTP_TEST_RECIPIENT_REFUSED');
        }

        try {
            return $this->smtp->send($message, $envelope);
        } catch (\Throwable) {
            // Provider exceptions may carry connection or message details; this operation exposes no raw error.
            throw new \RuntimeException('RESET_SMTP_TEST_OUTCOME_UNKNOWN');
        }
    }

    public function __toString(): string
    {
        return 'kampilo_password_reset://owned-recipient';
    }
}
