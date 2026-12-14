<?php

namespace App\Identity;

final class VerificationMailFailure extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('CORE_VERIFICATION_MAIL_UNAVAILABLE');
    }
}
