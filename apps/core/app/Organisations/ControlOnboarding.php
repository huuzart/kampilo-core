<?php

namespace App\Organisations;

use App\Contacts\CatalogProfiles;
use App\Contacts\ContactData;
use App\Identity\Access\OriginalOwnerBootstrap;
use App\Identity\ActivationBroker;
use App\Licensing\VerifiedLicenses;
use App\Models\User;
use App\Security\CorePermissions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class ControlOnboarding
{
    /** @return array<string,mixed> */
    public function provision(string $signedDocument): array
    {
        $document = app(VerifiedLicenses::class)->verifyForInstalledInstance($signedDocument);
        abort_unless($document['document_type'] === 'provision_organisation_admin', 422, 'protocol_document_type');
        $hash = hash('sha256', $signedDocument);

        return DB::transaction(function () use ($document, $hash, $signedDocument): array {
            $installation = DB::table('system_installations')->where('id', 1)->where('state', 'installed')->lockForUpdate()->first();
            abort_unless($installation !== null && $installation->instance_id === $document['instance_id'], 403);
            abort_unless(app(VerifiedLicenses::class)->verifyForInstalledInstance($signedDocument) === $document, 403, 'protocol_context_changed');
            $previous = DB::table('control_protocol_receipts')->where('id', $document['command_id'])->first();
            if ($previous !== null) {
                abort_unless($previous->operation === 'provision_organisation_admin' && hash_equals((string) $previous->document_hash, $hash), 409, 'protocol_replay_conflict');

                return $this->result($document['organisation_id'], true);
            }
            abort_if(DB::table('organisations')->where('id', $document['organisation_id'])->exists(), 409, 'organisation_identifier_conflict');
            $attributes = $document['administrator'];
            $attributes['email'] = mb_strtolower(trim($attributes['email']));
            // The verified protocol permits wider names/city than the frozen Contact storage; refuse before writes, never truncate.
            Validator::make($attributes, ['first_name' => ['string', 'max:100'], 'name' => ['string', 'max:100'], 'address_city' => ['string', 'max:100'], 'email' => ['string', 'max:254']])->validate();
            $contactValues = ContactData::values(['firstName' => $attributes['first_name'], 'lastName' => $attributes['name'], 'email' => $attributes['email'], 'phone' => $attributes['phone'],
                'addressStreet' => $attributes['address_street'], 'addressNumber' => $attributes['address_number'], 'addressPostalCode' => $attributes['address_postal_code'], 'addressCity' => $attributes['address_city'], 'addressCountry' => $attributes['address_country'], 'locale' => 'nl']);
            $actor = User::query()->whereRaw('LOWER(email) = ?', [$attributes['email']])->lockForUpdate()->first();
            $pending = $actor === null ? null : DB::table('control_onboardings')->where('user_id', $actor->id)->where('email', $actor->email)
                ->where('status', 'pending')->where('expires_at', '>', now())->orderBy('created_at')->lockForUpdate()->first();
            // One email-keyed framework challenge can prove one account for several signed Control invitations.
            // Reuse a still-valid challenge; never rotate a password, profile, MFA or an earlier first-use link.
            abort_unless($actor === null || $actor->hasConfirmedIdentity() || $pending !== null, 409, 'existing_account_activation_required');
            $mode = $actor === null ? 'new' : 'existing';
            if ($actor === null) {
                // Generated unknown password cannot be used as a default login. The framework broker sets the chosen password.
                $actor = User::query()->create([...$attributes, 'password' => Str::password(64)]);
            }
            DB::table('organisations')->insert(['id' => $document['organisation_id'], 'name' => $document['organisation_name'], 'status' => 'pending_license', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('control_organisation_profiles')->insert(['organisation_id' => $document['organisation_id'], ...$document['organisation_profile'], 'created_at' => now(), 'updated_at' => now()]);
            // The server-generated onboarding UUID binds this plain Contact to the later actual proof; no preproof Account link.
            $id = (string) Str::uuid7();
            $contactId = DB::table('contacts')->insertGetId(['organisation_id' => $document['organisation_id'], 'public_id' => $id, ...$contactValues, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            app(CatalogProfiles::class)->initializePerson($document['organisation_id'], $contactId);
            $membership = DB::table('memberships')->insertGetId(['organisation_id' => $document['organisation_id'], 'user_id' => $actor->id, 'public_id' => (string) Str::uuid7(), 'first_name' => $contactValues['first_name'], 'last_name' => $contactValues['last_name'], 'email' => $contactValues['email'], 'locale' => $contactValues['locale'], 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            $role = DB::table('organisation_roles')->insertGetId(['organisation_id' => $document['organisation_id'], 'name' => 'Organisatiebeheerder', 'public_id' => (string) Str::uuid7(), 'type' => 'system', 'is_protected' => true, 'system_type' => 'administrator', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('membership_roles')->insert(['organisation_id' => $document['organisation_id'], 'membership_id' => $membership, 'role_id' => $role]);
            $permissions = app(OrganisationProvisioning::class)->controlManaged() ? OrganisationProvisioning::PERMISSIONS : [...OrganisationProvisioning::PERMISSIONS, 'core.licenses.activate'];
            foreach ([...$permissions, ...CorePermissions::ACCESS] as $permission) {
                DB::table('role_permissions')->insert(['organisation_id' => $document['organisation_id'], 'role_id' => $role, 'permission' => $permission]);
                DB::table('delegation_limits')->insert(['organisation_id' => $document['organisation_id'], 'user_id' => $actor->id, 'permission' => $permission]);
            }
            $reader = DB::table('organisation_roles')->insertGetId(['organisation_id' => $document['organisation_id'], 'name' => 'Lezer', 'public_id' => (string) Str::uuid7(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            foreach (['core.apps.read', 'core.notifications.read', 'core.notifications.update'] as $permission) {
                DB::table('role_permissions')->insert(['organisation_id' => $document['organisation_id'], 'role_id' => $reader, 'permission' => $permission]);
            }
            $token = null;
            $expires = now()->addDay();
            if ($pending !== null) {
                $encrypted = DB::table('identity_welcome_deliveries')->where('activation_id', $pending->id)->value('encrypted_url');
                $query = [];
                if (is_string($encrypted)) {
                    parse_str((string) parse_url(Crypt::decryptString($encrypted), PHP_URL_QUERY), $query);
                }
                $candidate = $query['token'] ?? null;
                $valid = is_string($candidate) && app(ActivationBroker::class)->broker()->tokenExists($actor, $candidate);
                abort_unless($valid || $actor->hasConfirmedIdentity(), 409, 'identity_activation_unavailable');
                if ($valid) {
                    $token = $candidate;
                    $expires = Carbon::parse($pending->expires_at);
                }
                // Skipped revoked invitations may retain an already consumed token. A confirmed account can receive
                // a fresh existing-account invitation; an old new-account row cannot authorise password replacement.
                $mode = $actor->hasConfirmedIdentity() ? 'existing' : 'new';
            }
            $token ??= app(ActivationBroker::class)->broker()->createToken($actor);
            $url = route('welcome.show', ['activation' => $id, 'token' => $token]);
            DB::table('control_onboardings')->insert(['id' => $id, 'organisation_id' => $document['organisation_id'], 'user_id' => $actor->id, 'account_mode' => $mode, 'email' => $actor->email, 'status' => 'pending', 'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('identity_welcome_deliveries')->insert(['activation_id' => $id, 'organisation_id' => $document['organisation_id'], 'encrypted_url' => Crypt::encryptString($url), 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('control_protocol_receipts')->insert(['id' => $document['command_id'], 'instance_id' => $document['instance_id'], 'organisation_id' => $document['organisation_id'], 'operation' => 'provision_organisation_admin', 'document_hash' => $hash, 'key_id' => config('control_licenses.key_id'), 'outcome' => 'succeeded', 'created_at' => now()]);            // Only this genuinely new, verified provisioning branch records owner intent; replay returns above.
            $ownerProof = ['commandId' => $document['command_id'], 'documentHash' => $hash, 'instanceId' => $document['instance_id'], 'organisationId' => $document['organisation_id'], 'responsibleId' => $actor->id, 'onboardingId' => $id];
            DB::table('identity_access_receipts')->insert(['organisation_id' => $document['organisation_id'], 'actor_id' => $actor->id, 'operation' => OriginalOwnerBootstrap::INTENT,
                'key_hash' => OriginalOwnerBootstrap::key($document['command_id']), 'payload_hash' => OriginalOwnerBootstrap::proofHash($ownerProof), 'resource_public_id' => $document['command_id'], 'result_version' => 1, 'created_at' => now()]);

            return $this->result($document['organisation_id'], false);
        });
    }

    /** @return array<string,mixed> */
    private function result(string $organisationId, bool $replayed): array
    {
        $activation = DB::table('control_onboardings')->where('organisation_id', $organisationId)->first();
        $url = null;
        if (app()->environment(['local', 'testing']) && $activation !== null && $activation->status === 'pending' && now()->lt((string) $activation->expires_at)) {
            $encrypted = DB::table('identity_welcome_deliveries')->where('activation_id', $activation->id)->value('encrypted_url');
            if (is_string($encrypted)) {
                $url = Crypt::decryptString($encrypted);
            }
        }

        return ['organisation_id' => $organisationId, 'status' => DB::table('organisations')->where('id', $organisationId)->value('status') === 'license_blocked' ? 'revoked' : DB::table('organisations')->where('id', $organisationId)->value('status'), 'replayed' => $replayed, 'activation_id' => $activation?->id, 'activation_url' => $url, 'welcome_state' => $activation === null ? 'not_required' : match (DB::table('identity_welcome_deliveries')->where('activation_id', $activation->id)->value('status')) {
            'fakeaccepted' => 'fake_accepted', 'provideraccepted' => 'provider_accepted', 'uncertain' => 'uncertain', 'failed' => 'failed', 'queued' => 'queued', default => 'not_required'
        }];
    }
}
