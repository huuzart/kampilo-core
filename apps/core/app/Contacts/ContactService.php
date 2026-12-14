<?php

namespace App\Contacts;

use App\Apps\InstalledApps;
use App\Identity\Access\AccessManagement;
use App\Models\User;
use App\Security\AccessPolicy;
use App\Security\CentralPermissionRegistry;
use App\Security\PermissionDecisions;
use App\Security\PrivilegedMfa;
use App\Security\TenantSuperAdmins;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use Kampilo\Contracts\ProjectAppRegistry;
use Kampilo\Contracts\RolePresetRegistry;
use stdClass;

final class ContactService
{
    public function __construct(private Authorization $authorization, private MutationRecorder $recorder) {}

    /**
     * @return array<string,mixed>
     */
    public function listing(ExecutionContext $context, string $search = '', ?string $cursor = null): array
    {
        $this->authorization->require($context, 'core', 'core.users.view');
        abort_unless(mb_strlen($search) <= 100 && ($cursor === null || Str::isUuid($cursor)), 422);
        $query = DB::table('contacts')->where('organisation_id', $context->organisationId)->whereIn('id', DB::table('contact_profiles')->where('organisation_id', $context->organisationId)->where('kind', 'person')->whereNull('archived_at')->select('contact_id'))->orderBy('public_id');
        if ($cursor !== null) {
            $query->where('public_id', '>', $cursor);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $value = '%'.addcslashes($search, '%_\\').'%';
                $q->where('first_name', 'like', $value)->orWhere('last_name', 'like', $value)->orWhere('email', 'like', $value);
            });
        }
        $rows = $query->limit(26)->get();

        return ['contacts' => ['data' => $rows->take(25)->map(fn ($row) => ContactData::project($row))->all(), 'nextCursor' => $rows->count() > 25 ? $rows[24]->public_id : null], 'filters' => ['search' => $search], 'can' => ['create' => $this->authorization->allows($context, 'core', 'core.users.create')]];
    }

    /**
     * @return array<string,mixed>
     */
    public function detail(ExecutionContext $context, string $id, bool $includeSuperAdminRemoval = false): array
    {
        $this->authorization->require($context, 'core', 'core.users.view');
        $contact = $this->find($context, $id);
        app(CatalogProfiles::class)->requireUsablePerson($context->organisationId, (int) $contact->id);
        $link = DB::table('contact_account_links')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->first();
        $member = $link === null ? null : DB::table('memberships')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->where('user_id', $link->user_id)->first();
        $roles = $this->roles($context, $contact, $member);
        $account = null;
        $security = null;
        $effective = [];
        $configured = [];
        $canPermissions = $this->authorization->allows($context, 'core', 'core.permissions.view');
        if ($link !== null && $link->status === 'active' && $member !== null) {
            $user = User::query()->whereKey($link->user_id)->firstOrFail();
            $account = ['email' => $user->email, 'isOwnAccount' => $user->id === $context->actorId, 'profileUrl' => $user->id === $context->actorId ? '/settings/profile' : null];
            $security = ['mfaEnabled' => $user->hasEnabledTwoFactorAuthentication(), 'identityConfirmed' => $user->hasConfirmedIdentity(), 'isSuperAdmin' => app(TenantSuperAdmins::class)->isSuperAdmin($context->organisationId, (int) $contact->id)];
            if ($canPermissions) {
                $effective = array_map(fn ($decision) => [...$decision, 'key' => $decision['permission'], 'appLabel' => $this->appLabel($decision['appKey']), 'sources' => array_map(fn ($source) => [...$source, 'isProtected' => (bool) ($roles->firstWhere('public_id', $source['id'])->is_protected ?? false)], $decision['sources'])], app(PermissionDecisions::class)->listing(new ExecutionContext($user->id, $context->organisationId, $context->requestId)));
            }
        }
        if ($canPermissions) {
            foreach (app(CentralPermissionRegistry::class)->definitions() as $definition) {
                $sources = DB::table('role_permissions')->where('organisation_id', $context->organisationId)->whereIn('role_id', $roles->pluck('id'))->where('permission', $definition->permission_key)->get();
                if ($sources->isEmpty()) {
                    continue;
                }
                $configured[] = ['key' => $definition->permission_key, 'label' => $definition->label, 'appKey' => $definition->app_key, 'appLabel' => $this->appLabel($definition->app_key), 'category' => $definition->category, 'description' => $definition->description, 'sensitive' => (bool) $definition->sensitive, 'status' => $definition->status, 'allowed' => false, 'reason' => 'configured_only', 'sources' => $sources->map(fn ($source) => ['id' => $roles->firstWhere('id', $source->role_id)->public_id, 'name' => $roles->firstWhere('id', $source->role_id)->name, 'effect' => $source->effect, 'isProtected' => (bool) $roles->firstWhere('id', $source->role_id)->is_protected])->all()];
            }
        }
        $complete = ContactData::complete($contact);
        $canGroups = $complete && $this->authorization->allows($context, 'core', 'core.groups.edit') && $this->authorization->allows($context, 'core', 'core.groups.view');
        $pending = DB::table('contact_invitations')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->where('status', 'pending')->where('expires_at', '>', now())->exists();

        return ['contact' => ContactData::project($contact), 'account' => $account, 'security' => $security,
            'access' => ['membershipId' => $member?->public_id, 'membershipVersion' => $member === null ? null : (int) $member->version, 'status' => $member->status ?? ($pending ? 'invited' : ($roles->isNotEmpty() ? 'prepared' : null)), 'groups' => $roles->map(fn ($role) => ['id' => $role->public_id, 'name' => $role->name, 'isProtected' => (bool) $role->is_protected])->all()],
            'groupOptions' => $canGroups ? app(AccessManagement::class)->groupOptionsForContact($context) : [], 'configuredPermissions' => $configured, 'effectivePermissions' => $effective, 'appAccess' => $this->appAccess($context, $roles, $complete),
            'ownProfileUrl' => $link !== null && $link->status === 'active' && $member !== null && $member->status === 'active' && (int) $link->user_id === $context->actorId ? '/organisations/'.$context->organisationId.'/contact-profile' : null,
            'can' => ['editOwn' => $link !== null && $link->status === 'active' && $member !== null && $member->status === 'active' && (int) $link->user_id === $context->actorId, 'manageSuperAdmin' => app(TenantSuperAdmins::class)->canManage($context), 'suspend' => $member !== null && $member->status === 'active' && $this->authorization->allows($context, 'core', 'core.users.suspend'), 'reactivate' => $member !== null && $member->status === 'suspended' && $this->authorization->allows($context, 'core', 'core.users.suspend'), 'edit' => $this->authorization->allows($context, 'core', 'core.users.edit'), 'invite' => $complete && $link === null && ! $pending && $this->authorization->allows($context, 'core', 'core.users.create'), 'manageGroups' => $canGroups, 'viewPermissions' => $canPermissions],
            ...($includeSuperAdminRemoval ? ['superAdminRemoval' => $member !== null && ($security['isSuperAdmin'] ?? false) ? app(TenantSuperAdmins::class)->removalAvailability($context, (int) $member->id) : null] : [])];
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array{id:string,version:int,exitUrl?:string}
     */
    public function mutate(ExecutionContext $context, string $operation, ?string $id, array $input, ?Request $request = null): array
    {
        $permission = match ($operation) {
            'create', 'invitations' => 'core.users.create', 'update' => 'core.users.edit', 'groups', 'app-access', 'super-admin' => 'core.groups.edit', 'account-status' => 'core.users.suspend', default => abort(404)
        };

        return DB::transaction(function () use ($context, $operation, $id, $input, $request, $permission): array {
            abort_unless(DB::table('organisations')->where('id', $context->organisationId)->where('status', 'active')->lockForUpdate()->first() !== null, 404);
            $this->authorization->require($context, 'core', $permission);
            app(PrivilegedMfa::class)->requireCurrent($context, $request);
            if ($operation === 'super-admin') {
                abort_unless(app(TenantSuperAdmins::class)->canManage($context), 403, 'tenant_super_admin_required');
            }
            if ($operation === 'app-access') {
                $this->authorization->require($context, 'core', 'core.permissions.manage');
            }
            $input = ContactInput::validate($operation, $input);
            abort_unless($operation === 'create' ? $id === null : is_string($id) && Str::isUuid($id), 422);
            $key = hash('sha256', $input['idempotencyKey']);
            $hash = hash('sha256', json_encode([$operation, $id, $input], JSON_THROW_ON_ERROR));
            $receipt = DB::table('identity_access_receipts')->where('organisation_id', $context->organisationId)->where('actor_id', $context->actorId)->where('operation', 'contacts.'.$operation)->where('key_hash', $key)->first();
            if ($receipt !== null) {
                abort_unless(hash_equals($receipt->payload_hash, $hash), 409);

                return ['id' => $receipt->resource_public_id, 'version' => (int) $receipt->result_version];
            }
            $contact = $id === null ? null : $this->find($context, $id);
            if ($contact !== null) {
                app(CatalogProfiles::class)->requireUsablePerson($context->organisationId, (int) $contact->id);
                abort_unless((int) $contact->version === (int) $input['version'], 412);
            }
            $exitUrl = null;
            $publicId = $id ?? (string) Str::uuid7();
            $version = $contact === null ? 1 : (int) $contact->version + 1;
            if ($operation === 'create') {
                $contactId = DB::table('contacts')->insertGetId(['organisation_id' => $context->organisationId, 'public_id' => $publicId, ...ContactData::values($input), 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
                app(CatalogProfiles::class)->initializePerson($context->organisationId, $contactId);
            } elseif ($operation === 'update') {
                DB::table('contacts')->where('organisation_id', $context->organisationId)->where('id', $contact->id)->update(ContactData::values($input));
                app(CatalogProfiles::class)->writePrimaryFromLegacy($context->organisationId, (int) $contact->id);
                DB::table('memberships')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->increment('version', 1, ['updated_at' => now(), 'first_name' => $input['firstName'], 'last_name' => $input['lastName'], 'email' => mb_strtolower(trim($input['email'])), 'locale' => $input['locale']]);
            } elseif ($operation === 'account-status') {
                $member = $this->member($context, $contact);
                abort_unless($member !== null && (int) $member->version === (int) $input['membershipVersion'], $member === null ? 404 : 412);
                app(AccessManagement::class)->mutate($context, 'employees.status', $member->public_id, ['status' => $input['status'], 'version' => (int) $member->version, 'idempotencyKey' => (string) Str::uuid7()]);
                if ((int) $member->user_id === $context->actorId && $input['status'] === 'suspended') {
                    $exitUrl = '/organisations';
                }
            } elseif ($operation === 'super-admin') {
                abort_unless(! $input['enabled'] || ContactData::complete($contact), 409, 'contact_profile_completion_required');
                app(TenantSuperAdmins::class)->mutate($context, (int) $contact->id, $input['enabled'], $request);
                $member = $this->member($context, $contact);
                if (! $input['enabled'] && $member !== null && (int) $member->user_id === $context->actorId && ! $this->authorization->allows($context, 'core', 'core.users.view')) {
                    $exitUrl = '/organisations';
                }
            } else {
                abort_unless(ContactData::complete($contact), 409, 'contact_profile_completion_required');
                $member = $this->member($context, $contact);
                $roles = $this->roles($context, $contact, $member);
                $ids = $operation === 'app-access' ? $this->presetGroups($context, $roles, $input['appId'], $input['presetKey']) : $input['groupIds'];
                $this->configure($context, $contact, $member, $this->roleIds($roles), $ids);
                if ($operation === 'invitations') {
                    abort_unless($member === null, 409, 'contact_account_already_linked');
                    app(ContactInvitations::class)->issue($context, $contact, $input['loginEmail']);
                }
            }
            if ($contact !== null) {
                DB::table('contacts')->where('organisation_id', $context->organisationId)->where('id', $contact->id)->update(['version' => $version, 'updated_at' => now()]);
            }
            if ($contact !== null && $operation !== 'invitations') {
                $pendingIds = DB::table('contact_invitations')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->where('status', 'pending')->pluck('id')->all();
                DB::table('contact_invitations')->where('organisation_id', $context->organisationId)->whereIn('id', $pendingIds)->update(['status' => 'superseded', 'updated_at' => now()]);
                DB::table('contact_invitation_deliveries')->where('organisation_id', $context->organisationId)->whereIn('invitation_id', $pendingIds)->update(['status' => 'suppressed', 'encrypted_url' => null, 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now()]);
            }
            $this->recorder->record($context, 'core.contacts.'.str_replace('-', '_', $operation), $publicId, $version, in_array($operation, ['create', 'update'], true) ? ['contact_profile'] : ['access_configuration']);
            DB::table('identity_access_receipts')->insert(['organisation_id' => $context->organisationId, 'actor_id' => $context->actorId, 'operation' => 'contacts.'.$operation, 'key_hash' => $key, 'payload_hash' => $hash, 'resource_public_id' => $publicId, 'result_version' => $version, 'created_at' => now()]);

            return ['id' => $publicId, 'version' => $version, ...($exitUrl === null ? [] : ['exitUrl' => $exitUrl])];
        }, 3);
    }

    /**
     * @param  list<string>  $previous
     * @param  list<string>  $ids
     */
    private function configure(ExecutionContext $context, stdClass $contact, ?stdClass $member, array $previous, array $ids): void
    {
        if ($member !== null) {
            app(AccessManagement::class)->mutate($context, 'employees.groups', $member->public_id, ['groupIds' => $ids, 'version' => (int) $member->version, 'idempotencyKey' => (string) Str::uuid7()]);

            return;
        }
        if ($added = array_values(array_diff($ids, $previous))) {
            app(AccessManagement::class)->validateContactGroups($context, $added);
        }
        if ($removed = array_values(array_diff($previous, $ids))) {
            app(AccessManagement::class)->validateContactGroupRemoval($context, $removed);
        }
        foreach (array_diff($previous, $ids) as $id) {
            $role = DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->where('public_id', $id)->first();
            DB::table('contact_group_assignments')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->where('role_id', $role->id)->delete();
        }
        foreach (array_diff($ids, $previous) as $id) {
            $role = DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->where('public_id', $id)->first();
            DB::table('contact_group_assignments')->insert(['organisation_id' => $context->organisationId, 'contact_id' => $contact->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function member(ExecutionContext $context, stdClass $contact): ?stdClass
    {
        return DB::table('memberships')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->first();
    }

    /**
     * @return Collection<int,stdClass>
     */
    public function roles(ExecutionContext $context, stdClass $contact, ?stdClass $member = null): Collection
    {
        $ids = $member === null ? DB::table('contact_group_assignments')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->select('role_id') : DB::table('membership_roles')->where('organisation_id', $context->organisationId)->where('membership_id', $member->id)->select('role_id');

        return DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->whereIn('id', $ids)->orderBy('public_id')->get();
    }

    /**
     * @param  Collection<int,stdClass>  $roles
     * @return list<string>
     */
    public function roleIds(Collection $roles): array
    {
        return array_values($roles->map(static function (stdClass $role): string {
            $id = $role->public_id;
            abort_unless(is_string($id) && Str::isUuid($id), 409);

            return $id;
        })->all());
    }

    /** @param Collection<int,stdClass> $roles
     * @return list<string>
     */
    private function presetGroups(ExecutionContext $context, Collection $roles, string $appId, ?string $key): array
    {
        $this->authorization->require($context, 'core', 'core.permissions.manage');
        abort_if($key !== null && app(ProjectAppRegistry::class)->get($appId) !== null, 422, 'central_app_access_has_own_settings');
        $selected = $this->roleIds($roles->filter(fn ($role) => $role->app_id !== $appId || $role->system_type !== 'app_contact_preset'));
        if ($key === null) {
            return $selected;
        }
        $apps = app(InstalledApps::class);
        abort_unless($apps->has($appId) && DB::table('organisation_apps')->where('organisation_id', $context->organisationId)->where('app_id', $appId)->where('enabled', true)->exists() && app(AccessPolicy::class)->allows($context->organisationId, $appId), 403);
        $apps->requireDependencies($context->organisationId, $appId);
        $preset = collect(app(RolePresetRegistry::class)->presets($appId))->first(fn ($preset) => $preset->key === $key);
        abort_unless($preset !== null, 422);
        $hash = hash('sha256', json_encode($preset->toArray(), JSON_THROW_ON_ERROR));
        $role = DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->where('app_role_preset_id', $preset->id)->where('app_role_version', $preset->version)->first();
        if ($role === null) {
            $result = app(AccessManagement::class)->mutate($context, 'groups.create', null, ['name' => $appId.' '.$key, 'description' => $preset->description, 'idempotencyKey' => (string) Str::uuid7()]);
            app(AccessManagement::class)->mutate($context, 'groups.permissions', $result['id'], ['permissions' => $preset->permissions, 'version' => 1, 'idempotencyKey' => (string) Str::uuid7()]);
            DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->where('public_id', $result['id'])->update(['type' => 'system', 'is_protected' => true, 'system_type' => 'app_contact_preset', 'app_id' => $appId, 'app_role_key' => $key, 'app_role_preset_id' => $preset->id, 'app_role_version' => $preset->version, 'app_role_hash' => $hash]);
            $role = DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->where('public_id', $result['id'])->first();
        }
        $permissions = DB::table('role_permissions')->where('organisation_id', $context->organisationId)->where('role_id', $role->id)->orderBy('permission')->get();
        abort_unless($role->status === 'active' && $role->is_protected && $role->type === 'system' && $role->system_type === 'app_contact_preset' && $role->app_id === $appId && $role->app_role_key === $key && $role->app_role_hash === $hash && $permissions->pluck('permission')->all() === $preset->permissions && $permissions->every(fn ($permission) => $permission->effect === 'ALLOW'), 409, 'contact_app_preset_changed');

        $roleId = $role->public_id;
        abort_unless(is_string($roleId) && Str::isUuid($roleId), 409);

        return [...$selected, $roleId];
    }

    /**
     * @param  Collection<int,stdClass>  $roles
     * @return list<array<string,mixed>>
     */
    private function appAccess(ExecutionContext $context, Collection $roles, bool $complete): array
    {
        $result = [];
        foreach (app(InstalledApps::class)->all() as $app) {
            if (app(ProjectAppRegistry::class)->get($app->id) !== null) {
                continue;
            }
            $presets = app(RolePresetRegistry::class)->presets($app->id);
            if ($presets === []) {
                continue;
            }
            $available = DB::table('organisation_apps')->where('organisation_id', $context->organisationId)->where('app_id', $app->id)->where('enabled', true)->exists() && app(AccessPolicy::class)->allows($context->organisationId, $app->id) && app(InstalledApps::class)->dependenciesAvailable($context->organisationId, $app->id);
            $assigned = $roles->filter(fn ($role) => $role->app_id === $app->id && $role->system_type === 'app_contact_preset');
            $key = $assigned->contains(fn ($role) => $role->app_role_key === 'admin') ? 'admin' : ($assigned->isNotEmpty() ? 'user' : null);
            $result[] = ['appId' => $app->id, 'appLabel' => $app->displayName(), 'available' => $available, 'presetKey' => $key, 'canManage' => $complete && $this->authorization->allows($context, 'core', 'core.groups.edit') && $this->authorization->allows($context, 'core', 'core.permissions.manage') && ($available || $assigned->isNotEmpty()), 'presets' => array_map(fn ($preset) => ['key' => $preset->key, 'label' => $preset->label, 'description' => $preset->description], $presets)];
        }

        return $result;
    }

    private function appLabel(string $id): string
    {
        if ($id === 'core') {
            return 'Kampilo Core';
        }
        foreach (app(InstalledApps::class)->all() as $app) {
            if ($app->id === $id) {
                return $app->displayName();
            }
        }

        return $id;
    }

    public function find(ExecutionContext $context, string $id): stdClass
    {
        abort_unless(Str::isUuid($id), 422);
        $row = DB::table('contacts')->where('organisation_id', $context->organisationId)->where('public_id', $id)->first();
        abort_unless($row !== null, 404);

        return $row;
    }
}
