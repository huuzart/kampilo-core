<?php

namespace App\Contacts;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ContactInput
{
    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public static function validate(string $operation, array $input): array
    {
        abort_unless(in_array($operation, ['create', 'update', 'groups', 'invitations', 'app-access', 'account-status', 'super-admin'], true), 404);
        $rules = ['idempotencyKey' => ['required', 'uuid']];
        if ($operation !== 'create') {
            $rules['version'] = ['required', 'integer', 'min:1'];
        }
        if (in_array($operation, ['create', 'update'], true)) {
            foreach (['firstName' => 100, 'lastName' => 100, 'addressStreet' => 255, 'addressNumber' => 40, 'addressPostalCode' => 32, 'addressCity' => 100, 'addressCountry' => 100] as $key => $max) {
                $rules[$key] = ['required', 'string', 'max:'.$max];
            }
            $rules += ['email' => ['required', 'email:rfc', 'max:254'], 'phone' => ['required', 'string', 'max:40', 'regex:/^\\+?[0-9][0-9 ()\\-.]{5,39}$/'], 'locale' => ['required', 'in:nl,fr,en']];
        } elseif ($operation === 'account-status') {
            $rules += ['membershipVersion' => ['required', 'integer', 'min:1'], 'status' => ['required', 'in:active,suspended']];
        } elseif ($operation === 'super-admin') {
            $rules += ['enabled' => ['required', 'boolean:strict']];
        } else {
            $rules['loginEmail'] = [$operation === 'invitations' ? 'required' : 'sometimes', 'email:rfc', 'max:254'];
            if ($operation === 'app-access') {
                $rules += ['appId' => ['required', 'string', 'max:80'], 'presetKey' => ['present', 'nullable', 'in:user,admin']];
            } else {
                $rules += ['groupIds' => ['present', 'array', 'max:100'], 'groupIds.*' => ['required', 'uuid', 'distinct']];
            }
        }
        $keys = array_filter(array_keys($rules), fn ($key) => ! str_contains($key, '.'));
        if (array_diff(array_keys($input), $keys) !== []) {
            throw ValidationException::withMessages(['contact' => 'De invoer bevat niet-toegestane velden.']);
        }

        return Validator::make($input, $rules)->validate();
    }
}
