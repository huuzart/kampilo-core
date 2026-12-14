<?php

namespace App\Identity;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/** Reject other recipients before SMTP; never rewrite a personal activation link to another mailbox. */
final class VerificationTransport implements TransportInterface
{
    public function __construct(private readonly TransportInterface $smtp, private readonly string $recipient, private readonly string $sender)
    {
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false || filter_var($sender, FILTER_VALIDATE_EMAIL) === false) {
            throw new VerificationMailFailure;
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
            || $message->getSubject() !== 'Bevestig je Kampilo-accountadres' || $message->getAttachments() !== []) {
            throw new VerificationMailFailure;
        }

        try {
            return $this->smtp->send($message, $envelope);
        } catch (\Throwable) {
            // Provider exceptions may carry connection or message details; this operation exposes no raw error.
            throw new VerificationMailFailure;
        }
    }

    public function __toString(): string
    {
        return 'kampilo_account_verification://single-recipient';
    }
}
