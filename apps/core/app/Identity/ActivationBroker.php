<?php

namespace App\Identity;

use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Password;

final class ActivationBroker
{
    public function broker(): PasswordBroker
    {
        $broker = Password::broker('onboarding');
        if (! $broker instanceof PasswordBroker) {
            throw new \LogicException('ONBOARDING_PASSWORD_BROKER_INVALID');
        }

        return $broker;
    }
}
