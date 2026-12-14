<?php

namespace App\Security;

use App\Apps\InstalledApps;
use App\Contacts\CatalogProfiles;
use App\Identity\Access\OriginalOwnerBootstrap;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use stdClass;

/** Protected tenant capability; no account-global flag, role-name inference or Control authority. */
final class TenantSuperAdmins
{
    public const SETTINGS = ['core.apps.manage', 'core.domains.manage', 'core.organisation.manage', 'core.licenses.activate'];

    public static function role(string $organisationId): ?stdClass
    {
        return DB::table('organisation_roles as r')->join('identity_access_receipts as proof', fn ($j) => $j->on('proof.organisation_id', '=', 'r.organisation_id')->on('proof.resource_public_id', '=', 'r.public_id'))
            ->where('r.organisation_id', $organisationId)->where('r.status', 'active')->where('r.type', 'system')->where('r.is_protected', true)->where('r.system_type', 'tenant_super_admin')
            ->where('proof.operation', OriginalOwnerBootstrap::CONSUMED)->first(['r.*']);
    }

    public static function membershipSource(string $organisationId, int $membershipId): ?stdClass
    {
        $role = self::role($organisationId);
        if ($role === null) {
            return null;
        }
        $member = DB::table('memberships as m')->join('contact_account_links as link', fn ($j) => $j->on('link.organisation_id', '=', 'm.organisation_id')->on('link.user_id', '=', 'm.user_id')->on('link.contact_id', '=', 'm.contact_id'))
            ->join('contact_profiles as profile', fn ($j) => $j->on('profile.organisation_id', '=', 'm.organisation_id')->on('profile.contact_id', '=', 'm.contact_id'))
            ->where('profile.kind', 'person')->whereNull('profile.archived_at')
            ->where('m.organisation_id', $organisationId)->where('m.id', $membershipId)->where('m.status', 'active')->where('link.status', 'active')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('membership_roles as assignment')->whereColumn('assignment.membership_id', 'm.id')->where('assignment.organisation_id', $organisationId)->where('assignment.role_id', $role->id))->first(['m.user_id']);
        $user = $member === null ? null : User::query()->whereKey($member->user_id)->first();

        return $user !== null && $user->hasConfirmedIdentity() ? $role : null;
    }

    /**
     * Read-only source map; no persistent grants or process-wide cache.
     *
     * @return array<string,stdClass>
     */
    public static function permissionSources(string $organisationId, int $membershipId): array
    {
        $role = self::membershipSource($organisationId, $membershipId);
        if ($role === null || ! DB::table('organisations')->where('id', $organisationId)->where('status', 'active')->exists()
            || ! DB::table('control_organisation_profiles')->where('organisation_id', $organisationId)->exists()
            || ! app(AccessPolicy::class)->organisationAllowed($organisationId)) {
            return [];
        }
        $states = ['core' => true];
        $result = [];
        $apps = app(InstalledApps::class);
        foreach (app(CentralPermissionRegistry::class)->definitions() as $definition) {
            if ($definition->status !== 'active') {
                continue;
            }
            if (! array_key_exists($definition->app_key, $states)) {
                $states[$definition->app_key] = $apps->has($definition->app_key)
                    && DB::table('organisation_apps')->where('organisation_id', $organisationId)->where('app_id', $definition->app_key)->where('enabled', true)->exists()
                    && app(AccessPolicy::class)->allows($organisationId, $definition->app_key)
                    && $apps->dependenciesAvailable($organisationId, $definition->app_key);
            }
            if ($states[$definition->app_key]) {
                $result[$definition->permission_key] = $role;
            }
        }

        return $result;
    }

    /** Canonical public authorization still applies all actual credential/client and resource checks. */
    public static function permissionSource(string $organisationId, int $membershipId, string $permission): ?stdClass
    {
        return self::permissionSources($organisationId, $membershipId)[$permission] ?? null;
    }

    public function isSuperAdmin(string $organisationId, int $contactId): bool
    {
        $membershipId = DB::table('memberships')->where('organisation_id', $organisationId)->where('contact_id', $contactId)->where('status', 'active')->value('id');

        return $membershipId !== null && self::membershipSource($organisationId, (int) $membershipId) !== null;
    }

    public function canManage(ExecutionContext $context): bool
    {
        $member = DB::table('memberships')->where('organisation_id', $context->organisationId)->where('user_id', $context->actorId)->where('status', 'active')->first();

        return $member !== null && self::membershipSource($context->organisationId, (int) $member->id) !== null && app(Authorization::class)->allows($context, 'core', 'core.permissions.manage');
    }

    public function mutate(ExecutionContext $context, int $contactId, bool $enabled, ?Request $request): void
    {
        DB::transaction(function () use ($context, $contactId, $enabled, $request): void {
            abort_unless(DB::table('organisations')->where('id', $context->organisationId)->where('status', 'active')->lockForUpdate()->first() !== null, 404);
            app(Authorization::class)->require($context, 'core', 'core.permissions.manage');
            abort_unless($this->canManage($context), 403, 'tenant_super_admin_required');
            app(PrivilegedMfa::class)->requireCurrent($context, $request);
            app(CatalogProfiles::class)->requireUsablePerson($context->organisationId, $contactId);
            $role = self::role($context->organisationId);
            abort_unless($role !== null, 409, 'tenant_super_admin_unavailable');
            $member = DB::table('memberships as m')->join('contact_account_links as link', fn ($j) => $j->on('link.organisation_id', '=', 'm.organisation_id')->on('link.user_id', '=', 'm.user_id')->on('link.contact_id', '=', 'm.contact_id'))
                ->where('m.organisation_id', $context->organisationId)->where('m.contact_id', $contactId)->where('m.status', 'active')->where('link.status', 'active')->lockForUpdate()->first(['m.*']);
            $target = $member === null ? null : User::query()->whereKey($member->user_id)->lockForUpdate()->first();
            abort_unless($target !== null && $target->hasConfirmedIdentity(), 409, 'super_admin_active_account_required');
            if ($enabled) {
                abort_unless($target->hasEnabledTwoFactorAuthentication(), 409, 'super_admin_mfa_required');
            }
            $assignment = DB::table('membership_roles')->where('organisation_id', $context->organisationId)->where('membership_id', $member->id)->where('role_id', $role->id);
            $current = $assignment->exists();
            if ($current === $enabled) {
                return;
            }
            if ($enabled) {
                DB::table('membership_roles')->insert(['organisation_id' => $context->organisationId, 'membership_id' => $member->id, 'role_id' => $role->id]);
            } else {
                $assignment->delete();
            }
            $this->protectLastUsable($context->organisationId);
            DB::table('memberships')->where('organisation_id', $context->organisationId)->where('id', $member->id)->increment('version', 1, ['updated_at' => now()]);
            DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->where('id', $role->id)->increment('version', 1, ['updated_at' => now()]);
            app(MutationRecorder::class)->record($context, $enabled ? 'core.tenant.super_admin.grant' : 'core.tenant.super_admin.revoke', $role->public_id, (int) $role->version + 1, ['members']);
        }, 3);
    }

    /** @return array{allowed:bool,reason:string}|null */
    public function removalAvailability(ExecutionContext $context, int $membershipId): ?array
    {
        if (! $this->canManage($context) || self::membershipSource($context->organisationId, $membershipId) === null) {
            return null;
        }
        $allowed = $this->hasUsableSuperAdmin($context->organisationId, $membershipId);

        return ['allowed' => $allowed, 'reason' => $allowed ? 'available' : 'last_super_admin_protected'];
    }

    /** Read-only predicate; mutation callers keep the organisation lock until commit. */
    public function hasUsableSuperAdmin(string $organisationId, ?int $excludedMembershipId = null): bool
    {
        $role = self::role($organisationId);
        if ($role === null) {
            return false;
        }
        $members = DB::table('memberships')->where('organisation_id', $organisationId)->where('status', 'active')->when($excludedMembershipId !== null, fn ($query) => $query->where('id', '!=', $excludedMembershipId))->whereIn('id', DB::table('membership_roles')->where('organisation_id', $organisationId)->where('role_id', $role->id)->select('membership_id'))->limit(1001)->get();
        abort_if($members->count() > 1000, 409);
        foreach ($members as $member) {
            $user = User::query()->whereKey($member->user_id)->first();
            if ($user === null || ! $user->hasConfirmedIdentity() || ! $user->hasEnabledTwoFactorAuthentication() || self::membershipSource($organisationId, (int) $member->id) === null) {
                continue;
            }
            $context = new ExecutionContext($user->id, $organisationId, (string) Str::uuid7());
            $usable = true;
            foreach (['core.contacts.view', 'core.users.view', 'core.groups.edit', 'core.permissions.manage'] as $permission) {
                if (! app(Authorization::class)->allows($context, 'core', $permission)) {
                    $usable = false;
                    break;
                }
            }
            if ($usable) {
                return true;
            }
        }

        return false;
    }

    /** Caller holds the organisation row lock for the whole mutation transaction. */
    public function protectLastUsable(string $organisationId): void
    {
        if (self::role($organisationId) === null) {
            return;
        }
        abort_unless($this->hasUsableSuperAdmin($organisationId), 409, 'last_super_admin_protected');
    }
}
