<?php

namespace App\Concerns;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

trait ProfileValidationRules
{
    /**
     * Get the validation rules used to validate user profiles.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function profileRules(?int $userId = null): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($userId),
            ...$this->contactRules(),
        ];
    }

    /** @return array<string, array<int, ValidationRule|array<mixed>|string>> */
    protected function contactRules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:120'],
            'address_street' => ['required', 'string', 'max:160'],
            'address_number' => ['required', 'string', 'max:30'],
            'address_postal_code' => ['required', 'string', 'max:30'],
            'address_city' => ['required', 'string', 'max:120'],
            'address_country' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^\\+?[0-9][0-9() .\\/-]{6,36}[0-9]$/D'],
        ];
    }

    /**
     * Get the validation rules used to validate user names.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:120'];
    }

    /**
     * Get the validation rules used to validate user emails.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function emailRules(?int $userId = null): array
    {
        return [
            'required',
            'string',
            'email',
            'max:255',
            $userId === null
                ? Rule::unique(User::class)
                : Rule::unique(User::class)->ignore($userId),
        ];
    }
}
