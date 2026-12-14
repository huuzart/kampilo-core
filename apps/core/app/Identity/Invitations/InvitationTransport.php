<?php

namespace App\Identity\Invitations;

use App\Identity\VerificationMailFailure;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/** One validated invitation, one recipient and no blind fallback transport. */
final class InvitationTransport implements TransportInterface
{
    public function __construct(
        private readonly TransportInterface $smtp,
        private readonly string $recipient,
        private readonly string $sender,
        private readonly string $subject,
    ) {
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false || filter_var($sender, FILTER_VALIDATE_EMAIL) === false) {
            throw new VerificationMailFailure;
        }
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): SentMessage
    {
        try {
            if (! $message instanceof Email) {
                throw new VerificationMailFailure;
            }
            $envelope ??= Envelope::create($message);
            if (count($envelope->getRecipients()) !== 1 || $envelope->getRecipients()[0]->getAddress() !== $this->recipient
                || $envelope->getSender()->getAddress() !== $this->sender
                || count($message->getTo()) !== 1 || $message->getTo()[0]->getAddress() !== $this->recipient
                || count($message->getFrom()) !== 1 || $message->getFrom()[0]->getAddress() !== $this->sender
                || $message->getCc() !== [] || $message->getBcc() !== [] || $message->getReplyTo() !== []
                || $message->getSubject() !== $this->subject || $message->getAttachments() !== []) {
                throw new VerificationMailFailure;
            }
            $sent = $this->smtp->send($message, $envelope);
            if ($sent === null) {
                throw new VerificationMailFailure;
            }

            return $sent;
        } catch (\Throwable) {
            throw new VerificationMailFailure;
        }
    }

    public function __toString(): string
    {
        return 'kampilo_invitation://single-recipient';
    }
}
