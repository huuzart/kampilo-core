<?php

namespace App\Licensing;

use App\Apps\InstalledApps;
use App\Identity\Access\OriginalOwnerBootstrap;
use App\Models\User;
use App\Organisations\OrganisationProvisioning;
use App\Organisations\ProvisioningContext;
use App\Security\CentralPermissionRegistry;
use App\Security\GroupPermissions;
use App\Security\PrivilegedMfa;
use App\Security\TenantSuperAdmins;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\Licensing\DocumentFailure;
use Kampilo\Contracts\Licensing\SignedDocuments;
use Kampilo\Contracts\MutationRecorder;

final class VerifiedLicenses
{
    /** @return array<string,string> */
    public function trustedKeys(): array
    {
        $id = config('control_licenses.key_id');
        $path = config('control_licenses.public_key_path');

        return is_string($id) && $id !== '' && is_string($path) && $path !== '' ? [$id => $path] : [];
    }

    private function authorize(ProvisioningContext $context): void
    {
        $actor = User::find($context->actorId);
        abort_unless($actor !== null && app(OrganisationProvisioning::class)->canCreate($actor), 403);
        abort_unless($actor->hasEnabledTwoFactorAuthentication()
            && hash_equals(app(PrivilegedMfa::class)->configuration($actor), $context->mfaConfiguration)
            && $context->mfaVerifiedAt <= now()->getTimestamp() && $context->mfaVerifiedAt > now()->subMinutes(15)->timestamp, 403);
    }

    /** @return array<string,mixed> */
    public function listing(ProvisioningContext $context, bool $includeAppScope = false): array
    {
        $this->authorize($context);
        $installation = DB::table('system_installations')->where('id', 1)->first();
        $items = [];
        foreach (DB::table('verified_control_licenses')->orderBy('organisation_id')->limit(101)->get() as $row) {
            if (count($items) === 100) {
                break;
            }
            try {
                $doc = $this->verify((string) $row->signed_document, (string) $installation->instance_id);
                $state = $doc['status'] === 'revoked' ? 'revoked' : (now()->getTimestamp() < $doc['expires_at'] ? 'active' : 'grace');
                $apps = $doc['apps'];
                $scopeBound = $doc['document_type'] === 'entitlement' && $doc['organisation_id'] === (string) $row->organisation_id
                    && $doc['license_id'] === (string) $row->license_id && $doc['revision'] === (int) $row->revision;
                $appScope = $scopeBound ? ($doc['app_scope'] ?? 'literal') : 'unknown';
                $expires = $doc['expires_at'];
                $grace = $doc['grace_until'];
                if ($includeAppScope && ! $scopeBound) {
                    $state = 'invalid';
                    $apps = [];
                    $expires = null;
                    $grace = null;
                }
            } catch (DocumentFailure $error) {
                $state = $error->reason === 'document_expired' ? 'expired' : 'invalid';
                $apps = [];
                $appScope = 'unknown';
                $expires = null;
                $grace = null;
            }
            $item = ['organisation_id' => $row->organisation_id, 'organisation_name' => DB::table('organisations')->where('id', $row->organisation_id)->value('name'),
                'revision' => (int) $row->revision, 'status' => $state, 'apps' => $apps, 'expires_at' => $expires, 'grace_until' => $grace, 'imported_at' => $row->imported_at];
            if ($includeAppScope) {
                $item['app_scope'] = $appScope;
            }
            $items[] = $item;
        }

        return ['instance_id' => $installation->instance_id, 'environment' => app()->environment(), 'trust_configured' => $this->trustedKeys() !== [] && is_file((string) config('control_licenses.public_key_path')) && is_readable((string) config('control_licenses.public_key_path')), 'licenses' => $items];
    }

    /** @return array<string,mixed> */
    private function verify(string $token, string $instance): array
    {
        return SignedDocuments::verify($token, $this->trustedKeys(), $instance, app()->environment(), now()->getTimestamp());
    }

    /** Locally approved operation: no network input can silently create tenants.
     * @return array{organisation_id:string,revision:int,replayed:bool,provisioned:bool}
     */
    public function import(ProvisioningContext $context, string $bundle, bool $allowProvisioning): array
    {
        $this->authorize($context);
        abort_if(strlen($bundle) > 65536, 422, 'license_bundle_invalid');
        try {
            $data = json_decode($bundle, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            abort(422, 'license_bundle_invalid');
        }
        abort_unless(is_array($data) && array_diff(array_keys($data), ['entitlement', 'provisioning']) === []
            && is_string($data['entitlement'] ?? null) && array_key_exists('provisioning', $data)
            && ($data['provisioning'] === null || is_string($data['provisioning'])), 422, 'license_bundle_invalid');

        return DB::transaction(function () use ($context, $data, $allowProvisioning): array {
            // Serializes revisions/provisioning within this instance; no cross-database transaction.
            $installation = DB::table('system_installations')->where('id', 1)->lockForUpdate()->first();
            $this->authorize($context);
            abort_unless($installation !== null && is_string($installation->instance_id), 403);
            $doc = $this->verify($data['entitlement'], $installation->instance_id);
            abort_unless($doc['document_type'] === 'entitlement', 422, 'license_document_type');
            $command = null;
            if ($data['provisioning'] !== null) {
                $command = $this->verify($data['provisioning'], $installation->instance_id);
                abort_unless($command['document_type'] === 'provision_organisation' && $command['organisation_id'] === $doc['organisation_id'], 422, 'license_provisioning_binding');
            }
            $hash = hash('sha256', $data['entitlement']);
            $previous = DB::table('verified_control_licenses')->where('organisation_id', $doc['organisation_id'])->first();
            if ($previous !== null) {
                abort_unless($previous->license_id === $doc['license_id'] && $doc['revision'] >= (int) $previous->revision, 409, 'license_revision_conflict');
                if ($doc['revision'] === (int) $previous->revision) {
                    abort_unless(hash_equals((string) $previous->document_hash, $hash), 409, 'license_revision_conflict');

                    return ['organisation_id' => $doc['organisation_id'], 'revision' => $doc['revision'], 'replayed' => true, 'provisioned' => false];
                }
            }
            $provisioned = false;
            if (! DB::table('organisations')->where('id', $doc['organisation_id'])->exists()) {
                abort_unless($allowProvisioning && $command !== null && $doc['status'] === 'active', 422, 'license_organisation_missing');
                app(OrganisationProvisioning::class)->create($context, $command['organisation_name'], $command['command_id'], $command['organisation_id']);
                $provisioned = true;
            }
            DB::table('verified_control_licenses')->updateOrInsert(['organisation_id' => $doc['organisation_id']],
                ['license_id' => $doc['license_id'], 'revision' => $doc['revision'], 'signed_document' => $data['entitlement'], 'document_hash' => $hash, 'imported_at' => now()]);
            app(MutationRecorder::class)->record(new ExecutionContext($context->actorId, $doc['organisation_id'], $context->requestId),
                'core.licenses.import', $doc['license_id'], $doc['revision'], ['license_revision', 'license_status']);

            return ['organisation_id' => $doc['organisation_id'], 'revision' => $doc['revision'], 'replayed' => false, 'provisioned' => $provisioned];
        });
    }

    /** @return array<string,mixed> */
    public function verifyForInstalledInstance(string $token): array
    {
        $instance = DB::table('system_installations')->where('id', 1)->where('state', 'installed')->value('instance_id');
        abort_unless(is_string($instance), 403, 'instance_not_installed');

        return $this->verify($token, $instance);
    }

    /** @return array{organisation_id:string,revision:int,replayed:bool,status:string} */
    public function receiveFromControl(string $token): array
    {
        $document = $this->verifyForInstalledInstance($token);
        abort_unless($document['document_type'] === 'entitlement', 422, 'protocol_document_type');

        return DB::transaction(function () use ($document, $token): array {
            DB::table('system_installations')->where('id', 1)->lockForUpdate()->first();
            $result = $this->saveCurrentEntitlement($document, $token);
            $managed = DB::table('control_organisation_profiles')->where('organisation_id', $document['organisation_id'])->first();
            if ($managed !== null) {
                DB::table('control_organisation_profiles')->where('organisation_id', $document['organisation_id'])->update(['licensed_at' => $managed->licensed_at ?? ($document['status'] === 'active' ? now() : null), 'updated_at' => now()]);
                DB::table('organisations')->where('id', $document['organisation_id'])->whereIn('status', ['pending_license', 'active', 'license_blocked'])->update(['status' => $document['status'] === 'active' ? 'active' : 'license_blocked', 'updated_at' => now()]);
            }
            if (! $result['replayed']) {
                // The sender is a signed instance-bound machine principal, not an invented User actor.
                DB::table('control_protocol_receipts')->insert(['id' => (string) Str::uuid7(), 'instance_id' => $document['instance_id'], 'organisation_id' => $document['organisation_id'], 'operation' => 'entitlement', 'document_hash' => hash('sha256', $token), 'key_id' => config('control_licenses.key_id'), 'outcome' => 'succeeded', 'created_at' => now()]);
            }

            return [...$result, 'status' => $document['status'] === 'revoked' ? 'revoked' : DB::table('organisations')->where('id', $document['organisation_id'])->value('status')];
        });
    }

    public function tenantAuthority(User $actor, string $organisationId): void
    {
        abort_if(app(OrganisationProvisioning::class)->controlManaged(), 403, 'hosted_license_managed_by_control');
        $fresh = User::query()->find($actor->id);
        abort_unless($fresh !== null && $fresh->hasConfirmedIdentity(), 403);
        abort_unless($this->tenantRecoveryAllowed($fresh, $organisationId), 404);
    }

    /** Licence-only recovery; never supplies generic permissions or creates administrator grants. */
    private function tenantRecoveryAllowed(User $actor, string $organisationId): bool
    {
        if (app(OrganisationProvisioning::class)->controlManaged()) {
            return false;
        }
        $fresh = User::query()->find($actor->id);
        $definition = app(CentralPermissionRegistry::class)->definition('core.licenses.activate');
        $installation = DB::table('system_installations')->where('id', 1)->where('state', 'installed')->first();
        if ($fresh === null || ! $fresh->hasConfirmedIdentity() || $definition === null || $definition->status !== 'active' || $definition->app_key !== 'core'
            || $installation === null || ! is_string($installation->instance_id) || ! Str::isUuid($installation->instance_id)
            || ! DB::table('organisations')->where('id', $organisationId)->whereIn('status', ['pending_license', 'active', 'license_blocked'])->exists()
            || ! DB::table('control_organisation_profiles')->where('organisation_id', $organisationId)->exists()) {
            return false;
        }
        $member = DB::table('memberships')->where('organisation_id', $organisationId)->where('user_id', $fresh->id)->where('status', 'active')->first();
        if ($member === null || $member->contact_id === null
            || ! DB::table('contacts')->where('organisation_id', $organisationId)->where('id', $member->contact_id)->exists()
            || ! DB::table('contact_account_links')->where('organisation_id', $organisationId)->where('contact_id', $member->contact_id)->where('user_id', $fresh->id)->where('status', 'active')->whereNotNull('accepted_at')->exists()) {
            return false;
        }
        $effects = array_column(app(GroupPermissions::class)->sources($organisationId, (int) $member->id, 'core.licenses.activate'), 'effect');
        if (array_diff($effects, ['ALLOW']) !== []) {
            return false;
        }
        // A previously proven protected assignment survives licence expiry only for this recovery operation.
        if (TenantSuperAdmins::membershipSource($organisationId, (int) $member->id) !== null) {
            return true;
        }
        // Consumed owner initialization makes later demotion authoritative; the historical baseline cannot restore access.
        if (DB::table('identity_access_receipts')->where('organisation_id', $organisationId)->where('operation', OriginalOwnerBootstrap::CONSUMED)->exists()) {
            return false;
        }
        if (! in_array('ALLOW', $effects, true)
            || ! DB::table('delegation_limits')->where('organisation_id', $organisationId)->where('user_id', $fresh->id)->where('permission', 'core.licenses.activate')->exists()) {
            return false;
        }
        $onboarding = DB::table('control_onboardings')->where('organisation_id', $organisationId)->first();
        $proof = DB::table('control_protocol_receipts')->where('organisation_id', $organisationId)->where('operation', 'provision_organisation_admin')->where('outcome', 'succeeded')->orderBy('created_at')->orderBy('id')->first();

        return $onboarding !== null && $onboarding->status === 'accepted' && $onboarding->accepted_at !== null && (int) $onboarding->user_id === $fresh->id
            && hash_equals(mb_strtolower($onboarding->email), mb_strtolower($fresh->email))
            && $proof !== null && $proof->instance_id === $installation->instance_id && Str::isUuid($proof->id)
            && is_string($proof->key_id) && $proof->key_id !== '' && preg_match('/\A[a-f0-9]{64}\z/', $proof->document_hash) === 1;
    }

    /** Status/profile recovery read only: exact current own membership, never license activation authority. */
    public function tenantReadAuthority(User $actor, string $organisationId): void
    {
        $fresh = User::query()->whereKey($actor->id)->first();
        abort_unless($fresh !== null && $fresh->hasConfirmedIdentity(), 403);
        $membershipId = DB::table('memberships')->where('organisation_id', $organisationId)->where('user_id', $fresh->id)->where('status', 'active')->value('id');
        $allowed = $membershipId !== null && app(GroupPermissions::class)->explain($organisationId, (int) $membershipId, 'core.apps.read')['allowed'];
        abort_unless($allowed && DB::table('control_organisation_profiles')->where('organisation_id', $organisationId)->exists()
            && DB::table('organisations')->where('id', $organisationId)->whereIn('status', ['active', 'pending_license', 'license_blocked'])->exists(), 404);
    }

    /** @return array<string,mixed> */
    public function tenantListing(User $actor, string $organisationId): array
    {
        $this->tenantReadAuthority($actor, $organisationId);
        $org = DB::table('organisations')->where('id', $organisationId)->first();
        $profile = DB::table('control_organisation_profiles')->where('organisation_id', $organisationId)->first();
        abort_unless($org !== null && $profile !== null, 404);
        $row = DB::table('verified_control_licenses')->where('organisation_id', $organisationId)->first();
        $license = null;
        if ($row !== null) {
            try {
                $doc = $this->verifyForInstalledInstance((string) $row->signed_document);
                abort_unless($doc['document_type'] === 'entitlement' && $doc['organisation_id'] === $organisationId && $doc['license_id'] === $row->license_id && $doc['revision'] === (int) $row->revision, 403);
                $license = ['status' => $doc['status'] === 'revoked' ? 'revoked' : (now()->getTimestamp() < $doc['expires_at'] ? 'active' : 'grace'), 'revision' => $doc['revision'], 'apps' => $doc['apps'], 'expires_at' => $doc['expires_at'], 'grace_until' => $doc['grace_until']];
            } catch (DocumentFailure $error) {
                $license = ['status' => $error->reason === 'document_expired' ? 'expired' : 'invalid', 'revision' => (int) $row->revision, 'apps' => [], 'expires_at' => null, 'grace_until' => null];
            }
        }

        $canUpload = $this->tenantRecoveryAllowed($actor, $organisationId);

        return ['organisation' => ['id' => $organisationId, 'name' => $org->name, 'status' => $org->status],
            'profile' => array_intersect_key((array) $profile, array_flip(['company_number', 'address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country', 'email', 'phone'])), 'license' => $license, 'canUpload' => $canUpload, 'managedByControl' => app(OrganisationProvisioning::class)->controlManaged()];
    }

    /** @return array{organisation_id:string,revision:int,replayed:bool} */
    public function importForTenant(ProvisioningContext $context, string $organisationId, string $bundle): array
    {
        abort_unless(! app(OrganisationProvisioning::class)->controlManaged(), 403, 'hosted_license_managed_by_control');
        $actor = User::query()->find($context->actorId);
        abort_unless($actor !== null, 403);
        $this->tenantAuthority($actor, $organisationId);
        abort_unless($actor->hasEnabledTwoFactorAuthentication() && hash_equals(app(PrivilegedMfa::class)->configuration($actor), $context->mfaConfiguration)
            && $context->mfaVerifiedAt <= now()->getTimestamp() && $context->mfaVerifiedAt > now()->subMinutes(15)->timestamp, 403);
        abort_if(strlen($bundle) > 65536, 422, 'license_bundle_invalid');
        try {
            $data = json_decode($bundle, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            abort(422, 'license_bundle_invalid');
        }
        abort_unless(is_array($data) && array_diff(array_keys($data), ['entitlement', 'provisioning']) === [] && is_string($data['entitlement'] ?? null)
            && array_key_exists('provisioning', $data) && $data['provisioning'] === null, 422, 'tenant_license_bundle_invalid');
        $doc = $this->verifyForInstalledInstance($data['entitlement']);
        abort_unless($doc['document_type'] === 'entitlement' && $doc['organisation_id'] === $organisationId, 403, 'license_subject_mismatch');
        abort_unless($doc['status'] === 'active', 403, 'license_not_active');

        return DB::transaction(function () use ($context, $organisationId, $actor, $doc, $data): array {
            DB::table('system_installations')->where('id', 1)->lockForUpdate()->first();
            DB::table('organisations')->where('id', $organisationId)->lockForUpdate()->first();
            $this->tenantAuthority($actor, $organisationId);
            $fresh = User::query()->findOrFail($actor->id);
            abort_unless($fresh->hasEnabledTwoFactorAuthentication() && hash_equals(app(PrivilegedMfa::class)->configuration($fresh), $context->mfaConfiguration)
                && $context->mfaVerifiedAt <= now()->getTimestamp() && $context->mfaVerifiedAt > now()->subMinutes(15)->timestamp, 403);
            $result = $this->saveCurrentEntitlement($doc, $data['entitlement']);
            $profile = DB::table('control_organisation_profiles')->where('organisation_id', $organisationId)->first();
            $firstActivation = $profile !== null && $profile->licensed_at === null;
            DB::table('control_organisation_profiles')->where('organisation_id', $organisationId)->update(['licensed_at' => $profile->licensed_at ?? now(), 'updated_at' => now()]);
            DB::table('organisations')->where('id', $organisationId)->update(['status' => 'active', 'updated_at' => now()]);
            if (! $result['replayed'] || $firstActivation) {
                app(MutationRecorder::class)->record(new ExecutionContext($actor->id, $organisationId, $context->requestId), 'core.licenses.activate', $doc['license_id'], $doc['revision'], ['license_revision', 'license_status']);
            }

            return $result;
        });
    }

    /** @param array<string,mixed> $doc
     * @return array{organisation_id:string,revision:int,replayed:bool}
     */
    private function saveCurrentEntitlement(array $doc, string $token): array
    {
        // Revalidate key, subject, and time after acquiring the instance transaction lock.
        abort_unless($this->verifyForInstalledInstance($token) === $doc, 403, 'license_context_changed');
        abort_unless(DB::table('organisations')->where('id', $doc['organisation_id'])->lockForUpdate()->first() !== null, 404);
        abort_if(DB::table('verified_control_licenses')->where('license_id', $doc['license_id'])->where('organisation_id', '!=', $doc['organisation_id'])->exists(), 409, 'license_subject_conflict');
        $hash = hash('sha256', $token);
        $previous = DB::table('verified_control_licenses')->where('organisation_id', $doc['organisation_id'])->first();
        if ($previous !== null) {
            abort_unless($previous->license_id === $doc['license_id'] && $doc['revision'] >= (int) $previous->revision, 409, 'license_revision_conflict');
            if ($doc['revision'] === (int) $previous->revision) {
                abort_unless(hash_equals((string) $previous->document_hash, $hash), 409, 'license_revision_conflict');

                return ['organisation_id' => $doc['organisation_id'], 'revision' => $doc['revision'], 'replayed' => true];
            }
        }
        DB::table('verified_control_licenses')->updateOrInsert(['organisation_id' => $doc['organisation_id']], ['license_id' => $doc['license_id'], 'revision' => $doc['revision'], 'signed_document' => $token, 'document_hash' => $hash, 'imported_at' => now()]);

        return ['organisation_id' => $doc['organisation_id'], 'revision' => $doc['revision'], 'replayed' => false];
    }

    public function organisationAllowed(string $organisationId): bool
    {
        $row = DB::table('verified_control_licenses')->where('organisation_id', $organisationId)->first();
        if ($row === null) {
            return false;
        }
        try {
            $doc = $this->verifyForInstalledInstance((string) $row->signed_document);
        } catch (DocumentFailure) {
            return false;
        }

        return $doc['document_type'] === 'entitlement' && $doc['organisation_id'] === $organisationId && $doc['license_id'] === $row->license_id
            && $doc['revision'] === (int) $row->revision && $doc['status'] === 'active';
    }

    public function appAllowed(string $organisationId, string $appId): bool
    {
        $row = DB::table('verified_control_licenses')->where('organisation_id', $organisationId)->first();
        if ($row === null) {
            return false;
        }
        $instance = DB::table('system_installations')->where('id', 1)->where('state', 'installed')->value('instance_id');
        if (! is_string($instance)) {
            return false;
        }
        try {
            $doc = $this->verify((string) $row->signed_document, $instance);
        } catch (DocumentFailure) {
            return false;
        }

        return $doc['document_type'] === 'entitlement' && $doc['organisation_id'] === $organisationId
            && $doc['license_id'] === $row->license_id && $doc['revision'] === (int) $row->revision
            && $doc['status'] === 'active'
            && (($doc['app_scope'] ?? null) === 'all_approved' ? app(InstalledApps::class)->has($appId) : in_array($appId, $doc['apps'], true));
    }
}
