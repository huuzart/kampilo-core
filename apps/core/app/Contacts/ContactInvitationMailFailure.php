<?php

namespace App\Contacts;

final class ContactInvitationMailFailure extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('CORE_CONTACT_INVITATION_MAIL_UNAVAILABLE');
    }
}
