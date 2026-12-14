<?php

namespace App\Organisations;

use App\Contacts\CatalogProfiles;
use App\Models\User;
use App\Security\CorePermissions;
use App\Security\PrivilegedMfa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;

final class OrganisationProvisioning
{
    public const PERMISSIONS = ['core.apps.read', 'core.apps.manage', 'core.notifications.read', 'core.notifications.update', 'core.invitations.manage', 'core.domains.manage'];

    public function controlManaged(): bool
    {
        return config('control_onboarding.management') === 'control';
    }

    public function canCreate(User $actor): bool
    {
        return ! $this->controlManaged() && $actor->email_verified_at !== null && Schema::hasTable('system_installations')
            && DB::table('system_installations')->where('id', 1)->where('state', 'installed')->where('administrator_id', $actor->id)->exists();
    }

    /** @return array{organisation: array{id:string,name:string}, replayed:bool} */
    public function create(ProvisioningContext $context, string $name, string $idempotencyKey, ?string $reservedId = null): array
    {
        $name = trim($name);
        Validator::make(['name' => $name, 'key' => $idempotencyKey, 'request' => $context->requestId], [
            'name' => ['required', 'string', 'max:120'], 'key' => ['required', 'uuid'], 'request' => ['required', 'uuid'],
        ])->validate();
        if ($reservedId !== null) {
            Validator::make(['id' => $reservedId], ['id' => ['required', 'uuid']])->validate();
        }
        abort_unless(! $this->controlManaged() && Schema::hasTable('system_installations'), 403, 'hosted_organisations_managed_by_control');

        return DB::transaction(function () use ($context, $name, $idempotencyKey, $reservedId): array {
            // This lock serializes this explicit system operation. It gives no tenant data bypass.
            $installation = DB::table('system_installations')->where('id', 1)->lockForUpdate()->first();
            $actor = User::query()->find($context->actorId);
            abort_unless(! $this->controlManaged() && $installation !== null && $installation->state === 'installed' && (int) $installation->administrator_id === $context->actorId
                && $actor !== null && $actor->email_verified_at !== null, 403);
            abort_unless($actor->hasEnabledTwoFactorAuthentication() && hash_equals(app(PrivilegedMfa::class)->configuration($actor), $context->mfaConfiguration)
                && $context->mfaVerifiedAt <= now()->timestamp && $context->mfaVerifiedAt > now()->subMinutes(15)->timestamp, 403);
            $hash = hash('sha256', json_encode($reservedId === null ? ['name' => $name] : ['name' => $name, 'reserved_id' => $reservedId], JSON_THROW_ON_ERROR));
            $previous = DB::table('organisation_provisioning')->where('installation_id', 1)->where('actor_id', $context->actorId)->where('idempotency_key', $idempotencyKey)->first();
            if ($previous !== null) {
                abort_unless(hash_equals((string) $previous->payload_hash, $hash), 409, 'Idempotentiesleutel heeft een andere inhoud.');
                $organisation = DB::table('organisations')->join('memberships', 'memberships.organisation_id', '=', 'organisations.id')
                    ->where('organisations.id', $previous->organisation_id)->where('organisations.status', 'active')
                    ->where('memberships.user_id', $context->actorId)->where('memberships.status', 'active')->select('organisations.id', 'organisations.name')->first();
                abort_unless($organisation !== null, 404);

                return ['organisation' => ['id' => (string) $organisation->id, 'name' => (string) $organisation->name], 'replayed' => true];
            }
            $id = $reservedId ?? (string) Str::uuid7();
            abort_if(DB::table('organisations')->where('id', $id)->exists(), 409, 'organisation_identifier_conflict');
            DB::table('organisations')->insert(['id' => $id, 'name' => $name, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            $recorded = ['first_name' => $actor->first_name, 'last_name' => $actor->name, 'email' => $actor->email, 'locale' => 'nl'];
            // The current verified owner and MFA prove this own link; private account address/phone stay private.
            $contactId = DB::table('contacts')->insertGetId(['organisation_id' => $id, 'public_id' => (string) Str::uuid7(), ...$recorded, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            app(CatalogProfiles::class)->initializePerson($id, $contactId);
            DB::table('contact_account_links')->insert(['organisation_id' => $id, 'contact_id' => $contactId, 'user_id' => $actor->id, 'status' => 'active', 'source' => 'accepted_local_provisioning', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $membership = DB::table('memberships')->insertGetId(['organisation_id' => $id, 'user_id' => $actor->id, 'contact_id' => $contactId, 'public_id' => (string) Str::uuid7(), ...$recorded, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            $role = DB::table('organisation_roles')->insertGetId(['organisation_id' => $id, 'name' => 'Organisatiebeheerder', 'public_id' => (string) Str::uuid7(), 'type' => 'system', 'is_protected' => true, 'system_type' => 'administrator', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('membership_roles')->insert(['organisation_id' => $id, 'membership_id' => $membership, 'role_id' => $role]);
            // Explicit policy for this newly created owner role; existing roles and replays receive no backfill.
            foreach ([...self::PERMISSIONS, ...CorePermissions::ACCESS, ...CorePermissions::CONTACTS] as $permission) {
                DB::table('role_permissions')->insert(['organisation_id' => $id, 'role_id' => $role, 'permission' => $permission]);
                DB::table('delegation_limits')->insert(['organisation_id' => $id, 'user_id' => $actor->id, 'permission' => $permission]);
            }
            // A useful invitation target starts with Core inbox rights only. New app permissions are never implicit.
            $reader = DB::table('organisation_roles')->insertGetId(['organisation_id' => $id, 'name' => 'Lezer', 'public_id' => (string) Str::uuid7(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            foreach (['core.apps.read', 'core.notifications.read', 'core.notifications.update'] as $permission) {
                DB::table('role_permissions')->insert(['organisation_id' => $id, 'role_id' => $reader, 'permission' => $permission]);
            }
            DB::table('organisation_provisioning')->insert(['installation_id' => 1, 'actor_id' => $actor->id, 'idempotency_key' => $idempotencyKey, 'payload_hash' => $hash, 'organisation_id' => $id, 'created_at' => now()]);
            app(MutationRecorder::class)->record(new ExecutionContext($actor->id, $id, $context->requestId), 'core.organisations.create', $id, 1, ['name', 'status']);

            return ['organisation' => ['id' => $id, 'name' => $name], 'replayed' => false];
        });
    }
}
