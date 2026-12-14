<?php

namespace App\Identity\Access;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Closed input shared by UI, API and direct application-operation callers.
 */
final class AccessMutationInput
{
    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public static function validate(string $operation, ?string $resource, array $input): array
    {
        abort_unless(in_array($operation, ['employees.create', 'employees.update', 'employees.status', 'employees.groups', 'employees.invite', 'groups.create', 'groups.update', 'groups.delete', 'groups.permissions', 'groups.members'], true), 404);
        $create = str_ends_with($operation, '.create');
        abort_unless($create ? $resource === null : is_string($resource) && Str::isUuid($resource), 422);
        $rules = ['idempotencyKey' => ['required', 'uuid']];
        if (! $create) {
            $rules['version'] = ['required', 'integer', 'min:1'];
        }
        if (in_array($operation, ['employees.create', 'employees.update'], true)) {
            $rules += ['firstName' => ['required', 'string', 'max:100'], 'lastName' => ['required', 'string', 'max:100'], 'email' => ['required', 'email:rfc', 'max:254'], 'locale' => ['required', 'in:nl,fr,en']];
        }
        if (in_array($operation, ['employees.create', 'employees.groups'], true)) {
            $rules += ['groupIds' => ['present', 'array', 'max:100'], 'groupIds.*' => ['required', 'uuid', 'distinct']];
        }
        if ($operation === 'employees.status') {
            $rules['status'] = ['required', 'in:active,suspended,archived'];
        }
        if (in_array($operation, ['groups.create', 'groups.update'], true)) {
            $rules += ['name' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:2000']];
            $rules['descriptionRichText'] = ['sometimes', 'nullable', 'array'];
        }
        if ($operation === 'groups.permissions') {
            $rules += ['permissions' => ['present', 'array', 'max:1000'], 'permissions.*' => ['required', 'string', 'max:100', 'distinct']];
        }
        if ($operation === 'groups.members') {
            $rules += ['employeeIds' => ['present', 'array', 'max:1000'], 'employeeIds.*' => ['required', 'uuid', 'distinct']];
        }
        $allowed = array_filter(array_keys($rules), fn ($key) => ! str_contains($key, '.'));
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw ValidationException::withMessages(['access' => 'De invoer bevat niet-toegestane velden.']);
        }

        $validated = Validator::make($input, $rules)->validate();
        if (isset($validated['descriptionRichText'])) {
            $validated['descriptionRichText'] = GroupRichText::validate($validated['descriptionRichText'])->toEnvelope();
        }

        return $validated;
    }
}
