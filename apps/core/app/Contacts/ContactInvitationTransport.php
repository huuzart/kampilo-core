<?php

namespace App\Contacts;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/** Exactly one explicit invitation recipient and one immutable message purpose. */
final class ContactInvitationTransport implements TransportInterface
{
    public function __construct(private readonly TransportInterface $smtp, private readonly string $recipient, private readonly string $sender)
    {
        if (strlen($recipient) > 254 || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
            || filter_var($sender, FILTER_VALIDATE_EMAIL) === false) {
            throw new ContactInvitationMailFailure;
        }
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): SentMessage
    {
        try {
            if (! $message instanceof Email) {
                throw new ContactInvitationMailFailure;
            }
            $envelope ??= Envelope::create($message);
            if (count($envelope->getRecipients()) !== 1
                || $envelope->getRecipients()[0]->getAddress() !== $this->recipient
                || $envelope->getSender()->getAddress() !== $this->sender
                || count($message->getTo()) !== 1 || $message->getTo()[0]->getAddress() !== $this->recipient
                || count($message->getFrom()) !== 1 || $message->getFrom()[0]->getAddress() !== $this->sender
                || $message->getCc() !== [] || $message->getBcc() !== [] || $message->getReplyTo() !== []
                || $message->getSubject() !== ContactInvitationMail::SUBJECT || $message->getAttachments() !== []) {
                throw new ContactInvitationMailFailure;
            }
            $sent = $this->smtp->send($message, $envelope);
            if ($sent === null) {
                throw new ContactInvitationMailFailure;
            }

            return $sent;
        } catch (\Throwable) {
            throw new ContactInvitationMailFailure;
        }
    }

    public function __toString(): string
    {
        return 'kampilo_contact_invitation://single-recipient';
    }
}
