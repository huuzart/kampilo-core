<?php

namespace App\Contacts;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Kampilo\Contracts\ExecutionContext;

final class CatalogInput
{
    public const PARENT_CHILD_RELATIONS = ['father', 'mother', 'son', 'daughter'];

    public const SIBLING_RELATIONS = ['brother', 'sister', 'sibling'];

    public const PERSONAL_RELATIONS = ['personal', 'spouse', ...self::PARENT_CHILD_RELATIONS, ...self::SIBLING_RELATIONS];

    private const RELATIONS = ['employee', 'contact', 'billing', 'branch', 'partner', ...self::PERSONAL_RELATIONS];

    public static function ordinaryCreation(ExecutionContext $context, ?Request $request, mixed $kind): bool
    {
        if ($request === null || $context->credentialId !== null || ! $request->routeIs('catalog.web.create', 'catalog.web.create-name-only')) {
            return false;
        }
        $actor = $request->user();

        return $request->hasSession() && $actor instanceof User && $actor->id === $context->actorId && $actor->hasConfirmedIdentity()
            && $context->organisationId === $request->route('organisation')
            && in_array($kind, ['person', 'company'], true);
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public static function validate(string $operation, array $input, ?string $kind = null, bool $nameOnly = false): array
    {
        $rules = ['idempotencyKey' => ['required', 'uuid']];
        if (! in_array($operation, ['create', 'related-create', 'address-create', 'relation-create'], true)) {
            $rules['version'] = ['required', 'integer', 'min:1'];
        }
        if (in_array($operation, ['create', 'update', 'related-create'], true)) {
            if ($operation !== 'update') {
                $rules['kind'] = ['required', 'in:person,company,branch'];
                $kind = is_string($input['kind'] ?? null) ? $input['kind'] : null;
            }
            if ($kind === 'person') {
                $rules += ['firstName' => ['required', 'string', 'max:100'], 'lastName' => ['required', 'string', 'max:100']];
            } else {
                $rules['name'] = ['required', 'string', 'max:255'];
            }
            if ($kind === 'company') {
                // Identifiers may carry leading zeroes, a country prefix and local separators.
                $number = ['nullable', 'string', 'max:40', 'regex:~^(?=.*[0-9])[A-Za-z0-9][A-Za-z0-9 ./-]*$~D'];
                $rules += ['companyNumber' => $number, 'vatNumber' => $number];
            }
            $rules += ['email' => ['nullable', 'email:rfc', 'max:254'], 'phone' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9][0-9 ()\-.]{5,39}$/'], 'locale' => ['required', 'in:nl,fr,en']];
            $address = ['addressStreet' => 255, 'addressNumber' => 40, 'addressPostalCode' => 32, 'addressCity' => 100, 'addressCountry' => 100];
            $started = array_filter(array_intersect_key($input, $address), static fn ($value) => filled($value)) !== [];
            foreach ($address as $field => $length) {
                $rules[$field] = [$started ? 'required' : 'nullable', 'string', 'max:'.$length];
            }
            if ($operation === 'create' && $kind === 'branch') {
                $rules['parentContactId'] = ['required', 'uuid'];
            }
            if ($operation === 'related-create') {
                $rules += ['relationType' => ['required', Rule::in(self::RELATIONS)], 'function' => ['nullable', 'string', 'max:160']];
            }
            if ($operation === 'related-create' && ($input['nameOnly'] ?? null) === true) {
                abort_unless($kind === 'person', 422);
                $rules = array_intersect_key($rules, array_flip(['kind', 'firstName', 'lastName', 'locale', 'function', 'idempotencyKey']));
                $rules['nameOnly'] = ['required', 'boolean'];
                $rules['relationType'] = ['required', Rule::in(self::PERSONAL_RELATIONS)];
            }
            if ($nameOnly) {
                abort_unless($kind === 'person' && in_array($operation, ['create', 'update'], true), 422);
                $rules = array_intersect_key($rules, array_flip(['kind', 'firstName', 'lastName', 'locale', 'version', 'idempotencyKey']));
            }
        } elseif (in_array($operation, ['address-create', 'address-update'], true)) {
            $rules += ['label' => ['required', 'string', 'max:100'], 'purpose' => ['required', 'in:general,invoice,delivery,visit']];
            foreach (['street' => 255, 'number' => 40, 'postalCode' => 32, 'city' => 100, 'country' => 100] as $field => $length) {
                $rules[$field] = ['required', 'string', 'max:'.$length];
            }
        } elseif ($operation === 'branch-parent') {
            $rules += ['targetContactId' => ['required', 'uuid'], 'parentRelationId' => ['required', 'uuid']];
        } elseif ($operation === 'relation-create') {
            $rules += ['targetContactId' => ['required', 'uuid'], 'type' => ['required', Rule::in(self::RELATIONS)], 'function' => ['nullable', 'string', 'max:160']];
        } elseif ($operation === 'relation-update') {
            $rules += ['function' => ['present', 'nullable', 'string', 'max:160']];
        } else {
            abort_unless(in_array($operation, ['address-delete', 'address-primary', 'relation-end', 'archive', 'restore'], true), 404);
        }
        if (array_diff(array_keys($input), array_keys($rules)) !== []) {
            throw ValidationException::withMessages(['contact' => 'De invoer bevat niet-toegestane velden.']);
        }

        return Validator::make($input, $rules)->validate();
    }
}
