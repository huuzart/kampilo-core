<?php

namespace App\Identity\Access;

use App\Apps\InstalledApps;
use App\Contacts\CatalogProfiles;
use App\Models\User;
use App\Security\GroupPermissions;
use App\Security\PermissionDecisions;
use App\Security\TenantSuperAdmins;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AccessManagement
{
    public function __construct(private Authorization $authorization, private MutationRecorder $recorder) {}

    /** @var array<int,User> */
    private array $loadedUsers = [];

    /** @var array<int,list<array{id:string,name:string}>> */
    private array $loadedGroups = [];

    /** @var array<string,bool>|null */
    private ?array $delegationKeys = null;

    /** @var array<string,string>|null */
    private ?array $permissionStates = null;

    /** @return array<string,mixed> */
    public function employees(ExecutionContext $context, ?string $cursor = null, string $search = '', ?string $status = null, bool $includeAccount = false): array
    {
        $this->resetSnapshot();
        $this->authorization->require($context, 'core', 'core.users.view');
        $query = DB::table('memberships')->where('organisation_id', $context->organisationId)->orderBy('public_id');
        if ($cursor !== null) {
            $query->where('public_id', '>', $cursor);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $value = '%'.addcslashes($search, '%_\\').'%';
                $q->where('first_name', 'like', $value)->orWhere('last_name', 'like', $value)->orWhere('email', 'like', $value);
            });
        }if ($status !== null) {
            if ($status === 'invited') {
                $query->whereIn('status', ['invited', 'pending']);
            } else {
                $query->where('status', $status);
            }
        }
        $rows = $query->limit(26)->get();
        $this->preload($context, array_values($rows->all()));

        return ['employees' => ['data' => $rows->take(25)->map(fn ($row) => $this->employee($context, $row, $includeAccount))->all(), 'nextCursor' => $rows->count() > 25 ? $rows[24]->public_id : null], 'filters' => ['search' => $search, 'status' => $status], 'groupOptions' => $this->groupOptions($context), 'can' => ['create' => $this->authorization->allows($context, 'core', 'core.users.create')]];
    }

    /** @return array<string,mixed> */
    public function employeeDetail(ExecutionContext $context, string $id, bool $includeAccount = false): array
    {
        $this->resetSnapshot();
        $this->authorization->require($context, 'core', 'core.users.view');
        $row = $this->find($context, 'memberships', $id);
        $user = User::query()->whereKey($row->user_id)->firstOrFail();
        $subject = new ExecutionContext($user->id, $context->organisationId, $context->requestId);
        $permissions = [];
        if ($this->authorization->allows($context, 'core', 'core.permissions.view')) {
            foreach (app(PermissionDecisions::class)->listing($subject) as $decision) {
                $permissions[] = [...$decision, 'key' => $decision['permission'], 'appLabel' => $this->appLabel($decision['appKey'])];
            }
        }

        $result = ['employee' => $this->employee($context, $row), 'groupOptions' => $this->groupOptions($context), 'effectivePermissions' => $permissions, 'security' => ['mfaEnabled' => $user->hasEnabledTwoFactorAuthentication(), 'identityConfirmed' => $user->hasConfirmedIdentity(), 'invitationEmail' => $user->email, 'lastInvitationAt' => $this->lastInvitation($context, $row)], 'can' => ['edit' => $this->authorization->allows($context, 'core', 'core.users.edit'), 'invite' => in_array($row->status, ['pending', 'invited'], true) && $this->authorization->allows($context, 'core', 'core.users.create'), 'suspend' => $row->status === 'active' && $this->authorization->allows($context, 'core', 'core.users.suspend'), 'reactivate' => $row->status === 'suspended' && $this->authorization->allows($context, 'core', 'core.users.suspend'), 'archive' => ! in_array($row->status, ['archived', 'revoked'], true) && $this->authorization->allows($context, 'core', 'core.users.archive'), 'manageGroups' => $this->authorization->allows($context, 'core', 'core.groups.edit')]];
        if ($includeAccount) {
            $result['account'] = $this->account($context, $user);
        }

        return $result;
    }

    /** @return array<string,mixed> */
    public function groups(ExecutionContext $context, bool $includeRichText = false): array
    {
        $this->resetSnapshot();
        $this->authorization->require($context, 'core', 'core.groups.view');
        $rows = DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->where('status', 'active')->orderBy('public_id')->limit(101)
            ->select($includeRichText ? ['*'] : ['id', 'public_id', 'name', 'description', 'type', 'is_protected', 'version'])->get();
        $total = DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->where('status', 'active')->count();
        $rows = $rows->take(GroupCapacity::LIMIT);

        return ['groups' => $rows->map(fn ($r) => $this->group($context, $r, $includeRichText))->all(), 'can' => ['create' => $total < GroupCapacity::LIMIT && $this->authorization->allows($context, 'core', 'core.groups.create')], 'capacity' => ['limit' => GroupCapacity::LIMIT, 'active' => $total, 'truncated' => $total > GroupCapacity::LIMIT]];
    }

    /** @return array<string,mixed> */
    public function groupDetail(ExecutionContext $context, string $id, bool $includeAssignmentEffects = false, bool $includeRichText = false): array
    {
        $this->resetSnapshot();
        $this->authorization->require($context, 'core', 'core.groups.view');
        $r = $this->find($context, 'organisation_roles', $id);
        $protected = (bool) $r->is_protected;
        $this->permissionStates = [];
        foreach (app(PermissionDecisions::class)->listing($context) as $decision) {
            $this->permissionStates[$decision['permission']] = $decision['reason'] === 'app_unavailable' ? 'inactive' : $decision['status'];
        }
        $canViewEmployees = $this->authorization->allows($context, 'core', 'core.users.view');
        $members = DB::table('memberships')->where('organisation_id', $context->organisationId)->whereIn('id', DB::table('membership_roles')->where('organisation_id', $context->organisationId)->where('role_id', $r->id)->select('membership_id'))->orderBy('public_id')->limit(1001)->get();
        abort_if($members->count() > 1000, 409);
        $this->preload($context, array_values($members->all()));
        $options = DB::table('memberships')->where('organisation_id', $context->organisationId)->where(fn ($query) => $query->whereIn('status', ['active', 'invited', 'pending'])->orWhereIn('id', $members->pluck('id')))->orderBy('public_id')->limit(1001)->get();
        abort_if($options->count() > 1000, 409);
        $this->preload($context, array_values($options->all()));
        $permissions = [];
        if ($this->authorization->allows($context, 'core', 'core.permissions.view')) {
            $definitions = DB::table('permission_definitions')->orderBy('app_key')->orderBy('permission_key')->limit(1001)->get();
            abort_if($definitions->count() > 1000, 409);
            $allowed = DB::table('role_permissions')->where('organisation_id', $context->organisationId)->where('role_id', $r->id)->where('effect', 'ALLOW')->pluck('permission')->all();
            $denied = DB::table('role_permissions')->where('organisation_id', $context->organisationId)->where('role_id', $r->id)->where('effect', 'DENY')->pluck('permission')->all();
            foreach ($definitions as $d) {
                $definition = $this->definition($d);
                $blocked = in_array($d->permission_key, $denied, true);
                if ($blocked) {
                    $definition['description'] = trim(($definition['description'] ?? '').' Deze groep blokkeert dit recht expliciet. De blokkering blijft beschermd bij gewone wijzigingen.');
                }
                $permissions[] = [...$definition, 'enabled' => in_array($d->permission_key, $allowed, true), ...($includeAssignmentEffects ? ['assignmentEffect' => $blocked ? 'DENY' : (in_array($d->permission_key, $allowed, true) ? 'ALLOW' : null)] : []), 'canManage' => $this->authorization->allows($context, 'core', 'core.permissions.manage') && ! $protected && ! $blocked && ($this->permissionStates[$d->permission_key] ?? 'inactive') === 'active' && $this->canDelegate($context, $d->permission_key)];
            }
        }

        if (! $canViewEmployees) {
            $members = collect();
            $options = collect();
        }

        return ['group' => $this->group($context, $r, $includeRichText), 'members' => $members->map(fn ($m) => $this->employee($context, $m))->all(), 'employeeOptions' => $options->map(fn ($m) => $this->employee($context, $m))->all(), 'permissions' => $permissions, 'can' => ['edit' => ! $protected && $this->authorization->allows($context, 'core', 'core.groups.edit'), 'delete' => ! $protected && $this->authorization->allows($context, 'core', 'core.groups.delete'), 'manageMembers' => $canViewEmployees && ! $protected && $this->authorization->allows($context, 'core', 'core.groups.edit'), 'managePermissions' => ! $protected && $this->authorization->allows($context, 'core', 'core.permissions.manage')]];
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function mutate(ExecutionContext $context, string $operation, ?string $id, array $input): array
    {
        $this->resetSnapshot();
        $permission = match ($operation) {
            'employees.create','employees.invite' => 'core.users.create','employees.update' => 'core.users.edit','employees.groups','groups.members','groups.update' => 'core.groups.edit','employees.status' => (($input['status'] ?? null) === 'archived' ? 'core.users.archive' : 'core.users.suspend'),'groups.create' => 'core.groups.create','groups.delete' => 'core.groups.delete','groups.permissions' => 'core.permissions.manage',default => abort(404)
        };

        try {
            return DB::transaction(function () use ($context, $operation, $id, $input, $permission): array {
                abort_unless(DB::table('organisations')->where('id', $context->organisationId)->where('status', 'active')->lockForUpdate()->first() !== null, 404);
                $this->authorization->require($context, 'core', $permission);
                $actor = User::query()->findOrFail($context->actorId);
                abort_unless($actor->hasEnabledTwoFactorAuthentication(), 403);
                $input = AccessMutationInput::validate($operation, $id, $input);
                $hash = hash('sha256', json_encode([$operation, $id, $input], JSON_THROW_ON_ERROR));
                $key = hash('sha256', $input['idempotencyKey']);
                $receipt = DB::table('identity_access_receipts')->where('organisation_id', $context->organisationId)->where('actor_id', $context->actorId)->where('operation', $operation)->where('key_hash', $key)->first();
                if ($receipt !== null) {
                    abort_unless(hash_equals($receipt->payload_hash, $hash), 409, 'access_idempotency_conflict');

                    return ['id' => $receipt->resource_public_id, 'version' => (int) $receipt->result_version];
                }
                $table = str_starts_with($operation, 'employees.') ? 'memberships' : 'organisation_roles';
                $row = $id === null ? null : $this->find($context, $table, $id);
                if ($row !== null) {
                    abort_unless((int) $row->version === (int) $input['version'], 412, 'access_version_changed');
                }
                if ($table === 'organisation_roles' && $row !== null) {
                    abort_if((bool) $row->is_protected, 403, 'protected_group');
                }
                $publicId = $id ?? (string) Str::uuid7();
                $version = $row === null ? 1 : (int) $row->version + 1;
                if ($operation === 'groups.create') {
                    GroupCapacity::requireRoom($context->organisationId);
                    DB::table($table)->insert(['public_id' => $publicId, 'organisation_id' => $context->organisationId, 'name' => $input['name'], 'description' => $input['description'] ?? null, ...GroupRichText::values($input), 'type' => 'custom', 'status' => 'active', 'is_protected' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
                } elseif ($operation === 'groups.update') {
                    DB::table($table)->where('id', $row->id)->update(['name' => $input['name'], 'description' => $input['description'] ?? null, ...GroupRichText::values($input)]);
                } elseif ($operation === 'groups.delete') {
                    abort_if(DB::table('membership_roles')->where('organisation_id', $context->organisationId)->where('role_id', $row->id)->exists(), 409, 'group_has_members');
                    DB::table($table)->where('id', $row->id)->update(['status' => 'archived']);
                } elseif ($operation === 'groups.permissions') {
                    $this->delegable($context, $input['permissions']);
                    $oldPermissions = DB::table('role_permissions')->where('organisation_id', $context->organisationId)->where('role_id', $row->id)->where('effect', 'ALLOW')->pluck('permission')->all();
                    $editable = [];
                    foreach (DB::table('permission_definitions')->where('status', 'active')->get() as $d) {
                        if ($this->canDelegate($context, $d->permission_key)) {
                            $editable[] = $d->permission_key;
                        }
                    }$denied = DB::table('role_permissions')->where('organisation_id', $context->organisationId)->where('role_id', $row->id)->where('effect', 'DENY')->pluck('permission')->all();
                    abort_if(array_intersect($denied, $input['permissions']) !== [], 409, 'explicit_deny_requires_security_review');
                    DB::table('role_permissions')->where('organisation_id', $context->organisationId)->where('role_id', $row->id)->where('effect', 'ALLOW')->whereIn('permission', $editable)->delete();
                    foreach ($input['permissions'] as $p) {
                        DB::table('role_permissions')->insert(['organisation_id' => $context->organisationId, 'role_id' => $row->id, 'permission' => $p, 'effect' => 'ALLOW']);
                    }
                    $newPermissions = array_merge(array_diff($oldPermissions, $editable), $input['permissions']);
                    foreach (['grant' => array_diff($newPermissions, $oldPermissions), 'revoke' => array_diff($oldPermissions, $newPermissions)] as $action => $keys) {
                        foreach (DB::table('permission_definitions')->whereIn('permission_key', $keys)->get() as $definition) {
                            $this->recorder->record($context, 'core.access.permission.'.$action, $definition->id, $definition->version, ['permission']);
                        }
                    }
                } elseif ($operation === 'groups.members') {
                    $previous = DB::table('membership_roles')->where('organisation_id', $context->organisationId)->where('role_id', $row->id)->pluck('membership_id')->all();
                    $members = [];
                    foreach ($input['employeeIds'] as $employee) {
                        $m = $this->find($context, 'memberships', $employee);
                        abort_unless(in_array($m->status, ['active', 'invited', 'pending'], true) || in_array($m->id, $previous, true), 409, 'inactive_employee_assignment_forbidden');
                        if ($m->contact_id !== null && ! in_array($m->id, $previous, true)) {
                            app(CatalogProfiles::class)->requireUsablePerson($context->organisationId, (int) $m->contact_id);
                        }
                        $members[] = $m->id;
                    }
                    $adding = array_diff($members, $previous) !== [];
                    $adding ? $this->delegableRole($context, $row) : $this->revocableRole($context, $row);
                    $changedMembers = array_merge(array_diff($previous, $members), array_diff($members, $previous));
                    DB::table('memberships')->where('organisation_id', $context->organisationId)->whereIn('id', $changedMembers)->increment('version', 1, ['updated_at' => now()]);
                    DB::table('membership_roles')->where('organisation_id', $context->organisationId)->where('role_id', $row->id)->delete();
                    foreach (['grant' => array_diff($members, $previous), 'revoke' => array_diff($previous, $members)] as $action => $changed) {
                        foreach (DB::table('memberships')->where('organisation_id', $context->organisationId)->whereIn('id', $changed)->get() as $affected) {
                            $this->recorder->record($context, 'core.access.group.member.'.$action, $affected->public_id, $affected->version, ['groups']);
                        }
                    }
                    foreach ($members as $m) {
                        DB::table('membership_roles')->insert(['organisation_id' => $context->organisationId, 'role_id' => $row->id, 'membership_id' => $m]);
                    }
                } elseif ($operation === 'employees.create') {
                    $email = mb_strtolower(trim($input['email']));
                    $u = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
                    if ($u === null) {
                        $u = User::query()->create(['email' => $email, 'name' => $input['lastName'], 'first_name' => $input['firstName'], 'password' => Str::password(64)]);
                    }abort_if(DB::table('memberships')->where('organisation_id', $context->organisationId)->where('user_id', $u->id)->exists(), 409, 'employee_already_exists');
                    $mid = DB::table($table)->insertGetId(['public_id' => $publicId, 'organisation_id' => $context->organisationId, 'user_id' => $u->id, 'first_name' => $input['firstName'], 'last_name' => $input['lastName'], 'email' => $email, 'locale' => $input['locale'], 'status' => 'invited', 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
                    $row = $this->find($context, $table, $publicId);
                    $this->assignGroups($context, $row, $input['groupIds']);
                    app(EmployeeInvitations::class)->issue($context, $row);
                } elseif ($operation === 'employees.update') {
                    DB::table($table)->where('id', $row->id)->update(['first_name' => $input['firstName'], 'last_name' => $input['lastName'], 'email' => mb_strtolower(trim($input['email'])), 'locale' => $input['locale']]);
                    if ($row->contact_id !== null) {
                        app(CatalogProfiles::class)->requireUsablePerson($context->organisationId, (int) $row->contact_id);
                        DB::table('contacts')->where('organisation_id', $context->organisationId)->where('id', $row->contact_id)->increment('version', 1, ['first_name' => $input['firstName'], 'last_name' => $input['lastName'], 'email' => mb_strtolower(trim($input['email'])), 'locale' => $input['locale'], 'updated_at' => now()]);
                        app(CatalogProfiles::class)->invalidateInvitations($context->organisationId, (int) $row->contact_id);
                    }
                } elseif ($operation === 'employees.status') {
                    abort_unless(in_array($input['status'], ['active', 'suspended', 'archived'], true), 422);
                    $transitions = match ($row->status) {
                        'active' => ['suspended', 'archived'],'suspended' => ['active', 'archived'],'pending','invited' => ['archived'],default => []
                    };
                    abort_unless(in_array($input['status'], $transitions, true), 409, 'employee_status_transition_invalid');
                    abort_if(in_array($row->status, ['pending', 'invited'], true) && $input['status'] === 'active', 409, 'employee_activation_required');
                    if ($input['status'] === 'active' && $row->contact_id !== null) {
                        app(CatalogProfiles::class)->requireUsablePerson($context->organisationId, (int) $row->contact_id);
                    }
                    DB::table($table)->where('id', $row->id)->update(['status' => $input['status']]);
                } elseif ($operation === 'employees.groups') {
                    if ($row->contact_id !== null) {
                        app(CatalogProfiles::class)->requireUsablePerson($context->organisationId, (int) $row->contact_id);
                    }
                    $this->assignGroups($context, $row, $input['groupIds']);
                } elseif ($operation === 'employees.invite') {
                    app(EmployeeInvitations::class)->issue($context, $row);
                }
                if ($id !== null) {
                    DB::table($table)->where('id', $row->id)->update(['version' => $version, 'updated_at' => now()]);
                }$this->protectedAdministrator($context->organisationId);
                $fields = match ($operation) {
                    'employees.create' => ['first_name', 'last_name', 'email', 'locale', 'status', 'groups', 'invitation'],'employees.update' => ['first_name', 'last_name', 'email', 'locale'],'employees.status' => ['status'],'employees.groups','groups.members' => ['groups'],'employees.invite' => ['invitation'],'groups.create','groups.update' => ['name', 'description'],'groups.delete' => ['status'],'groups.permissions' => ['permissions']
                };
                if ($row !== null && in_array($operation, ['employees.update', 'groups.update'], true)) {
                    $mapping = $operation === 'employees.update' ? ['first_name' => 'firstName', 'last_name' => 'lastName', 'email' => 'email', 'locale' => 'locale'] : ['name' => 'name', 'description' => 'description'];
                    $fields = [];
                    foreach ($mapping as $field => $inputField) {
                        $value = $input[$inputField] ?? null;
                        if ($field === 'email' && is_string($value)) {
                            $value = mb_strtolower(trim($value));
                        }
                        if (($row->{$field} ?? null) !== $value) {
                            $fields[] = $field;
                        }
                    }
                }
                if (in_array($operation, ['groups.create', 'groups.update'], true) && array_key_exists('descriptionRichText', $input)) {
                    $fields[] = 'description_rich_text';
                }
                $this->recorder->record($context, 'core.access.'.$operation, $publicId, $version, $fields);
                DB::table('identity_access_receipts')->insert(['organisation_id' => $context->organisationId, 'actor_id' => $context->actorId, 'operation' => $operation, 'key_hash' => $key, 'payload_hash' => $hash, 'resource_public_id' => $publicId, 'result_version' => $version, 'created_at' => now()]);

                return ['id' => $publicId, 'version' => $version];
            }, 3);
        } catch (QueryException $error) {
            if (! in_array($operation, ['groups.create', 'groups.update'], true) || ! array_key_exists('descriptionRichText', $input)) {
                throw $error;
            }
            // QueryException messages interpolate SQL/bindings, including private rich content.
            // Never attach the original exception to reporting or the public failure.
            Log::error('rich_text.storage_failed', ['resource' => 'core.group.description', 'operation' => $operation, 'category' => 'database_write_failed']);
            throw new HttpException(500, 'rich_text_storage_failed');
        }
    }

    private function resetSnapshot(): void
    {
        $this->delegationKeys = null;
        $this->permissionStates = null;
        $this->loadedUsers = [];
        $this->loadedGroups = [];
    }

    /** @param list<string> $ids */
    private function assignGroups(ExecutionContext $c, stdClass $m, array $ids): void
    {
        $existing = DB::table('organisation_roles')->where('organisation_id', $c->organisationId)->whereIn('id', DB::table('membership_roles')->where('organisation_id', $c->organisationId)->where('membership_id', $m->id)->select('role_id'))->get()->keyBy('public_id');
        $roles = [];
        foreach ($ids as $id) {
            $r = $this->find($c, 'organisation_roles', $id);
            if (! $existing->has($id)) {
                abort_unless(in_array($m->status, ['active', 'invited', 'pending'], true), 409, 'inactive_employee_assignment_forbidden');
                $this->delegableRole($c, $r);
            }$roles[] = $r->id;
        }
        foreach ($existing as $key => $r) {
            if (! in_array($key, $ids, true)) {
                $this->revocableRole($c, $r);
            }
        }
        $previousRoles = $existing->pluck('id')->all();
        $changedRoles = array_merge(array_diff($previousRoles, $roles), array_diff($roles, $previousRoles));
        DB::table('organisation_roles')->where('organisation_id', $c->organisationId)->whereIn('id', $changedRoles)->increment('version', 1, ['updated_at' => now()]);
        foreach (['grant' => array_diff($roles, $previousRoles), 'revoke' => array_diff($previousRoles, $roles)] as $action => $changed) {
            foreach (DB::table('organisation_roles')->where('organisation_id', $c->organisationId)->whereIn('id', $changed)->get() as $affected) {
                $this->recorder->record($c, 'core.access.employee.group.'.$action, $affected->public_id, $affected->version, ['members']);
            }
        }
        DB::table('membership_roles')->where('organisation_id', $c->organisationId)->where('membership_id', $m->id)->whereNotIn('role_id', $roles)->delete();
        foreach ($roles as $r) {
            if (! $existing->contains('id', $r)) {
                DB::table('membership_roles')->insert(['organisation_id' => $c->organisationId, 'membership_id' => $m->id, 'role_id' => $r]);
            }
        }
    }

    public function requireDelegablePermission(ExecutionContext $context, string $permission): void
    {
        $this->resetSnapshot();
        $this->delegable($context, [$permission]);
    }

    /** @param list<string> $permissions */
    private function delegable(ExecutionContext $c, array $permissions): void
    {
        if ($this->delegationKeys === null) {
            $this->delegationKeys = [];
            $ceiling = DB::table('delegation_limits')->where('organisation_id', $c->organisationId)->where('user_id', $c->actorId)->limit(1001)->pluck('permission')->all();
            abort_if(count($ceiling) > 1000, 409);
            $member = DB::table('memberships')->where('organisation_id', $c->organisationId)->where('user_id', $c->actorId)->where('status', 'active')->first();
            $superSources = $member === null ? [] : TenantSuperAdmins::permissionSources($c->organisationId, (int) $member->id);
            abort_if(count($superSources) > 1000, 409, 'delegation_ceiling');
            foreach (app(PermissionDecisions::class)->listing($c) as $d) {
                if ($d['allowed'] && $d['status'] === 'active' && (in_array($d['permission'], $ceiling, true) || isset($superSources[$d['permission']]))) {
                    $this->delegationKeys[$d['permission']] = true;
                }
            }
        }
        foreach ($permissions as $p) {
            abort_unless($this->delegationKeys[$p] ?? false, 403, 'delegation_ceiling');
        }
    }

    public function validateInvitationGroups(ExecutionContext $c, int $membership): void
    {
        $this->resetSnapshot();
        foreach (DB::table('organisation_roles')->where('organisation_id', $c->organisationId)->whereIn('id', DB::table('membership_roles')->where('organisation_id', $c->organisationId)->where('membership_id', $membership)->select('role_id'))->get() as $r) {
            $this->delegableRole($c, $r);
        }
    }

    private function canDelegate(ExecutionContext $c, string $key): bool
    {
        try {
            $this->delegable($c, [$key]);

            return true;
        } catch (HttpException) {
            return false;
        }
    }

    private function delegableRole(ExecutionContext $c, stdClass $r): void
    {
        abort_if($r->system_type === 'tenant_super_admin', 403, 'protected_group');
        abort_unless($r->status === 'active', 404);
        $this->delegable($c, array_values(DB::table('role_permissions')->where('organisation_id', $c->organisationId)->where('role_id', $r->id)->pluck('permission')->map(static function ($p): string {
            abort_unless(is_string($p), 409);

            return $p;
        })->all()));
    }

    /** Limited login descriptor; private account address/phone never enter tenant projections.
     * @return array{email:string,isOwnAccount:bool,profileUrl:string|null}
     */
    private function account(ExecutionContext $context, User $user): array
    {
        return ['email' => $user->email, 'isOwnAccount' => $user->id === $context->actorId, 'profileUrl' => $user->id === $context->actorId ? '/settings/profile' : null];
    }

    /** @return list<array<string,mixed>> */
    public function groupOptionsForContact(ExecutionContext $context): array
    {
        $this->resetSnapshot();
        $this->authorization->require($context, 'core', 'core.groups.view');

        return $this->groupOptions($context);
    }

    /** Validate configured Contact groups without creating any account or membership.
     * @param  list<string>  $ids
     */
    public function validateContactGroups(ExecutionContext $context, array $ids): void
    {
        $this->resetSnapshot();
        $this->authorization->require($context, 'core', 'core.groups.edit');
        foreach ($ids as $id) {
            $this->delegableRole($context, $this->find($context, 'organisation_roles', $id));
        }
    }

    /** Removing only ALLOW membership cannot grant unavailable App capabilities. */
    private function revocableRole(ExecutionContext $context, stdClass $role): void
    {
        abort_if($role->system_type === 'tenant_super_admin', 403, 'protected_group');
        abort_unless($role->status === 'active', 404);
        $permissions = DB::table('role_permissions')->where('organisation_id', $context->organisationId)->where('role_id', $role->id)->limit(1001)->get();
        abort_if($permissions->count() > 1000, 409);
        if ($permissions->contains(fn ($permission) => $permission->effect !== 'ALLOW')) {
            $this->delegableRole($context, $role);

            return;
        }
        $membership = DB::table('memberships')->where('organisation_id', $context->organisationId)->where('user_id', $context->actorId)->where('status', 'active')->first();
        abort_unless($membership !== null, 404);
        $ceiling = DB::table('delegation_limits')->where('organisation_id', $context->organisationId)->where('user_id', $context->actorId)->limit(1001)->pluck('permission')->all();
        abort_if(count($ceiling) > 1000, 409);
        $superRevoke = TenantSuperAdmins::membershipSource($context->organisationId, (int) $membership->id) !== null && TenantSuperAdmins::permissionSource($context->organisationId, (int) $membership->id, 'core.groups.edit') !== null && $this->authorization->allows($context, 'core', 'core.groups.edit');
        foreach ($permissions as $permission) {
            abort_unless(DB::table('permission_definitions')->where('permission_key', $permission->permission)->exists(), 403, 'delegation_ceiling');
            if ($superRevoke) {
                continue;
            }
            abort_unless(in_array($permission->permission, $ceiling, true), 403, 'delegation_ceiling');
            $effects = array_column(app(GroupPermissions::class)->sources($context->organisationId, (int) $membership->id, $permission->permission), 'effect');
            abort_unless(in_array('ALLOW', $effects, true) && count(array_filter($effects, fn ($effect) => $effect !== 'ALLOW')) === 0, 403, 'delegation_ceiling');
        }
    }

    /** Existing ALLOW-only configuration can be revoked when its App is unavailable.
     * @param  list<string>  $ids
     */
    public function validateContactGroupRemoval(ExecutionContext $context, array $ids): void
    {
        $this->resetSnapshot();
        $this->authorization->require($context, 'core', 'core.groups.edit');
        foreach ($ids as $id) {
            $this->revocableRole($context, $this->find($context, 'organisation_roles', $id));
        }
    }

    private function protectedAdministrator(string $org): void
    {
        app(TenantSuperAdmins::class)->protectLastUsable($org);
        $roles = DB::table('organisation_roles')->where('organisation_id', $org)->where('is_protected', true)->where('system_type', 'administrator')->where('status', 'active')->pluck('id');
        if ($roles->isEmpty()) {
            return;
        }
        // New owner roles explicitly adopt the catalog. Keep historical roles without that grant on their legacy policy.
        // Compare effects in PHP: a case-insensitive database collation must not reinterpret a non-ALLOW effect.
        $catalogRequired = DB::table('role_permissions')->where('organisation_id', $org)->whereIn('role_id', $roles)->where('permission', 'core.contacts.view')->get(['permission', 'effect'])
            ->contains(fn ($grant) => $grant->permission === 'core.contacts.view' && $grant->effect === 'ALLOW');
        $members = DB::table('memberships')->where('organisation_id', $org)->where('status', 'active')->whereIn('id', DB::table('membership_roles')->where('organisation_id', $org)->whereIn('role_id', $roles)->select('membership_id'))->limit(1001)->pluck('user_id');
        abort_if($members->count() > 1000, 409);
        foreach (User::query()->whereIn('id', $members)->get() as $u) {
            if ($u->hasConfirmedIdentity()) {
                $candidate = new ExecutionContext($u->id, $org, (string) Str::uuid7());
                $usable = true;
                foreach (['core.users.view', 'core.groups.edit', 'core.permissions.manage', ...($catalogRequired ? ['core.contacts.view'] : [])] as $required) {
                    if (! $this->authorization->allows($candidate, 'core', $required)) {
                        $usable = false;
                        break;
                    }
                }
                if ($usable) {
                    return;
                }
            }
        }abort(409, 'last_administrator_protected');
    }

    /** @param list<stdClass> $members */
    private function preload(ExecutionContext $c, array $members): void
    {
        if ($members === []) {
            return;
        }$ids = array_map(fn ($m) => $m->id, $members);
        foreach (User::query()->whereIn('id', array_map(fn ($m) => $m->user_id, $members))->get() as $u) {
            $this->loadedUsers[$u->id] = $u;
        }foreach ($ids as $id) {
            $this->loadedGroups[$id] = [];
        }foreach (DB::table('membership_roles as mr')->join('organisation_roles as r', function ($j): void {
            $j->on('r.id', '=', 'mr.role_id')->on('r.organisation_id', '=', 'mr.organisation_id');
        })->where('mr.organisation_id', $c->organisationId)->whereIn('mr.membership_id', $ids)->orderBy('r.public_id')->get(['mr.membership_id', 'r.public_id', 'r.name']) as $r) {
            $this->loadedGroups[$r->membership_id][] = ['id' => $r->public_id, 'name' => $r->name];
        }
    }

    private function lastInvitation(ExecutionContext $c, stdClass $m): ?string
    {
        $at = DB::table('employee_activations')->where('organisation_id', $c->organisationId)->where('membership_id', $m->id)->max('created_at');

        return $at === null ? null : Carbon::parse($at)->toISOString();
    }

    private function find(ExecutionContext $c, string $table, string $id): stdClass
    {
        $row = DB::table($table)->where('organisation_id', $c->organisationId)->where('public_id', $id)->first();
        abort_unless($row !== null, 404);

        return $row;
    }

    /** @return array<string,mixed> */
    private function employee(ExecutionContext $c, stdClass $m, bool $includeAccount = false): array
    {
        $u = $this->loadedUsers[$m->user_id] ?? User::query()->whereKey($m->user_id)->firstOrFail();
        $groups = $this->loadedGroups[$m->id] ?? DB::table('organisation_roles')->where('organisation_id', $c->organisationId)->whereIn('id', DB::table('membership_roles')->where('organisation_id', $c->organisationId)->where('membership_id', $m->id)->select('role_id'))->orderBy('public_id')->get(['public_id', 'name'])->map(fn ($r) => ['id' => $r->public_id, 'name' => $r->name])->all();

        return ['id' => $m->public_id, 'firstName' => $m->first_name ?? $u->first_name ?? '', 'lastName' => $m->last_name ?? $u->name, 'email' => $m->email ?? $u->email, 'locale' => $m->locale, 'status' => match ($m->status) {
            'pending' => 'invited','revoked' => 'archived',default => $m->status
        }, 'version' => (int) $m->version, 'groups' => $groups, 'lastLoginAt' => $u->getAttribute('last_login_at') === null ? null : Carbon::parse($u->getAttribute('last_login_at'))->toISOString(),
            ...($includeAccount ? ['account' => $this->account($c, $u)] : [])];
    }

    /** @return array<string,mixed> */
    private function group(ExecutionContext $c, stdClass $r, bool $includeRichText = false): array
    {
        return ['id' => $r->public_id, 'name' => $r->name, 'description' => $r->description ?? '', 'type' => $r->type, 'isProtected' => (bool) $r->is_protected, 'version' => (int) $r->version, 'membersCount' => DB::table('membership_roles')->where('organisation_id', $c->organisationId)->where('role_id', $r->id)->count(), ...($includeRichText ? GroupRichText::project($r) : [])];
    }

    /** @return list<array<string,mixed>> */
    private function groupOptions(ExecutionContext $c): array
    {
        $result = [];
        foreach (DB::table('organisation_roles')->where('organisation_id', $c->organisationId)->where('status', 'active')->orderBy('public_id')->limit(GroupCapacity::LIMIT)->get() as $r) {
            try {
                $this->delegableRole($c, $r);
                $result[] = $this->group($c, $r);
            } catch (HttpException) {
            }
        }

        return $result;
    }

    private function appLabel(string $key): string
    {
        if ($key === 'core') {
            return 'Kampilo Core';
        }
        foreach (app(InstalledApps::class)->all() as $app) {
            if ($app->id === $key) {
                return $app->name;
            }
        }

        return $key;
    }

    /** @return array<string,mixed> */
    private function definition(stdClass $d): array
    {
        return ['key' => $d->permission_key, 'label' => $d->label, 'description' => $d->description, 'appKey' => $d->app_key, 'appLabel' => $this->appLabel($d->app_key), 'category' => $d->category, 'sensitive' => (bool) $d->sensitive, 'status' => $this->permissionStates === null ? $d->status : ($this->permissionStates[$d->permission_key] ?? 'inactive')];
    }
}
