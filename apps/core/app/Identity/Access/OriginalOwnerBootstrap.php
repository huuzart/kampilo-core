<?php

namespace App\Identity\Access;

use App\Licensing\VerifiedLicenses;
use App\Models\User;
use App\Organisations\OrganisationProvisioning;
use App\Security\CentralPermissionRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;

/** Approved original tenant owner only; consumed provenance prevents promotion after later demotion. */
final class OriginalOwnerBootstrap
{
    public const INTENT = 'tenant_owner.bootstrap_intent';

    public const CONSUMED = 'tenant_owner.bootstrap_consumed';

    public static function key(string $commandId): string
    {
        return hash('sha256', 'tenant-owner-bootstrap-v1|'.$commandId);
    }

    /** @param array<string,mixed> $proof */
    public static function proofHash(array $proof): string
    {
        return hash('sha256', json_encode($proof, JSON_THROW_ON_ERROR));
    }

    /** Called only after actual Control acceptance or from the authenticated user's own web tenant entry. */
    public function initialize(User $actor, string $organisationId): void
    {
        if (! Str::isUuid($organisationId)) {
            return;
        }
        DB::transaction(function () use ($actor, $organisationId): void {
            $organisation = DB::table('organisations')->where('id', $organisationId)->where('status', 'active')->lockForUpdate()->first();
            if ($organisation === null || ! DB::table('control_organisation_profiles')->where('organisation_id', $organisationId)->exists() || ! app(VerifiedLicenses::class)->organisationAllowed($organisationId)
                || DB::table('identity_access_receipts')->where('organisation_id', $organisationId)->where('operation', self::CONSUMED)->exists()) {
                return;
            }
            $installation = DB::table('system_installations')->where('id', 1)->where('state', 'installed')->first();
            $proof = DB::table('control_protocol_receipts')->where('organisation_id', $organisationId)->where('operation', 'provision_organisation_admin')->where('outcome', 'succeeded')->orderBy('created_at')->orderBy('id')->first();
            $onboarding = DB::table('control_onboardings')->where('organisation_id', $organisationId)->orderBy('created_at')->orderBy('id')->first();
            $fresh = User::query()->whereKey($actor->id)->lockForUpdate()->first();
            if ($installation === null || $proof === null || $proof->instance_id !== $installation->instance_id || ! Str::isUuid($proof->id)
                || ! is_string($proof->key_id) || $proof->key_id === '' || preg_match('/\A[a-f0-9]{64}\z/', $proof->document_hash) !== 1
                || $onboarding === null || $onboarding->status !== 'accepted' || $onboarding->accepted_at === null
                || (int) $onboarding->user_id !== $actor->id || $fresh === null || ! $fresh->hasConfirmedIdentity()
                || ! hash_equals(mb_strtolower($onboarding->email), mb_strtolower($fresh->email))) {
                return;
            }
            $membership = DB::table('memberships')->where('organisation_id', $organisationId)->where('user_id', $fresh->id)->where('status', 'active')->lockForUpdate()->first();
            $link = $membership === null || $membership->contact_id === null ? null : DB::table('contact_account_links')->where('organisation_id', $organisationId)->where('contact_id', $membership->contact_id)->where('user_id', $fresh->id)->where('status', 'active')->first();
            if ($link === null || ! DB::table('contacts')->where('organisation_id', $organisationId)->where('id', $link->contact_id)->exists()) {
                return;
            }
            if (! DB::table('contact_profiles')->where('organisation_id', $organisationId)->where('contact_id', $link->contact_id)->where('kind', 'person')->whereNull('archived_at')->exists()) {
                return;
            }
            $bound = ['commandId' => $proof->id, 'documentHash' => $proof->document_hash, 'instanceId' => $proof->instance_id, 'organisationId' => $organisationId, 'responsibleId' => $fresh->id, 'onboardingId' => $onboarding->id];
            $key = self::key($proof->id);
            $hash = self::proofHash($bound);
            $intent = DB::table('identity_access_receipts')->where('organisation_id', $organisationId)->where('actor_id', $fresh->id)->where('operation', self::INTENT)->where('key_hash', $key)->first();
            if ($intent === null || $intent->resource_public_id !== $proof->id || (int) $intent->result_version !== 1 || ! hash_equals($intent->payload_hash, $hash)) {
                return;
            }
            // A revoked historical baseline is a recovery decision, never an automatic restoration.
            $ceiling = DB::table('delegation_limits')->where('organisation_id', $organisationId)->where('user_id', $fresh->id)->pluck('permission')->all();
            foreach (OrganisationProvisioning::PERMISSIONS as $permission) {
                $effects = DB::table('role_permissions as p')->join('organisation_roles as r', fn ($j) => $j->on('r.id', '=', 'p.role_id')->on('r.organisation_id', '=', 'p.organisation_id'))
                    ->where('p.organisation_id', $organisationId)->where('p.permission', $permission)->where('r.status', 'active')->whereIn('r.id', DB::table('membership_roles')->where('organisation_id', $organisationId)->where('membership_id', $membership->id)->select('role_id'))->pluck('p.effect')->all();
                $withinCeiling = in_array($permission, $ceiling, true);
                if (! $withinCeiling || ! in_array('ALLOW', $effects, true) || array_diff($effects, ['ALLOW']) !== []) {
                    return;
                }
            }
            abort_if(DB::table('organisation_roles')->where('organisation_id', $organisationId)->where('system_type', 'tenant_super_admin')->exists(), 409, 'tenant_owner_role_conflict');
            GroupCapacity::requireRoom($organisationId);
            $publicId = (string) Str::uuid7();
            $roleId = DB::table('organisation_roles')->insertGetId(['organisation_id' => $organisationId, 'public_id' => $publicId, 'name' => 'Tenant SuperAdmin', 'description' => 'Tenantgebonden oorspronkelijke verantwoordelijkheid; extra SuperAdmins worden expliciet vanuit Contacts beheerd.', 'type' => 'system', 'is_protected' => true, 'system_type' => 'tenant_super_admin', 'status' => 'active', 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            foreach (app(CentralPermissionRegistry::class)->definitions() as $definition) {
                if ($definition->app_key === 'core' && $definition->status === 'active') {
                    DB::table('role_permissions')->insert(['organisation_id' => $organisationId, 'role_id' => $roleId, 'permission' => $definition->permission_key, 'effect' => 'ALLOW']);
                }
            }
            DB::table('membership_roles')->insert(['organisation_id' => $organisationId, 'membership_id' => $membership->id, 'role_id' => $roleId]);
            DB::table('memberships')->where('organisation_id', $organisationId)->where('id', $membership->id)->increment('version', 1, ['updated_at' => now()]);
            DB::table('identity_access_receipts')->insert(['organisation_id' => $organisationId, 'actor_id' => $fresh->id, 'operation' => self::CONSUMED, 'key_hash' => $key, 'payload_hash' => $hash, 'resource_public_id' => $publicId, 'result_version' => 1, 'created_at' => now()]);
            app(MutationRecorder::class)->record(new ExecutionContext($fresh->id, $organisationId, (string) Str::uuid7()), 'core.tenant.owner.bootstrap', $publicId, 1, ['tenant_super_admin']);
        }, 3);
    }
}
