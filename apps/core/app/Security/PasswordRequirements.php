<?php

namespace App\Security;

use Illuminate\Validation\Rules\Password;

/** Display metadata only; validation continues to use the actual framework rule. */
final class PasswordRequirements
{
    /** @return list<string> */
    public static function labels(): array
    {
        $rules = Password::defaults()->appliedRules();
        $labels = [(string) __('password-requirements.minimum', ['min' => $rules['min']])];
        if ($rules['max'] !== null) {
            $labels[] = (string) __('password-requirements.maximum', ['max' => $rules['max']]);
        }
        if ($rules['mixedCase']) {
            $labels[] = (string) __('password-requirements.mixed');
        } elseif ($rules['letters']) {
            $labels[] = (string) __('password-requirements.letters');
        }
        foreach (['numbers', 'symbols', 'uncompromised'] as $key) {
            if ($rules[$key]) {
                $labels[] = (string) __('password-requirements.'.$key);
            }
        }

        return $labels;
    }
}
