<?php

namespace App\Apps;

use App\Identity\Access\GroupCapacity;
use App\Security\AccessPolicy;
use App\Security\CentralPermissionRegistry;
use App\Security\GroupPermissions;
use App\Security\PrivilegedMfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;

/** Explicit first owner only. A durable receipt prevents restoration after revocation. */
final class AppManagementGrant
{
    public function __construct(private InstalledApps $installed, private Authorization $authorization, private MutationRecorder $recorder) {}

    /** @return array{permissions:list<array{key:string,label:string,sensitive:bool}>,permissionsHash:string,available:bool} */
    public function preview(ExecutionContext $context, string $appId): array
    {
        $this->requireAvailable($context, $appId);
        $permissions = $this->permissions($appId);
        $keys = array_column($permissions, 'key');

        return ['permissions' => $permissions, 'permissionsHash' => $this->hash($permissions), 'available' => ! DB::table('app_management_grants')->where('organisation_id', $context->organisationId)->where('app_id', $appId)->exists() && ! DB::table('delegation_limits')->where('organisation_id', $context->organisationId)->whereIn('permission', $keys)->exists() && ! DB::table('role_permissions')->where('organisation_id', $context->organisationId)->whereIn('permission', $keys)->exists()];
    }

    /** @param array{permissionsHash:string,idempotencyKey:string} $input
     * @return array{appId:string,roleId:string,replayed:bool}
     */
    public function grant(ExecutionContext $context, string $appId, array $input, ?Request $request = null): array
    {
        $this->validateInput($input);

        return DB::transaction(function () use ($context, $appId, $input, $request): array {
            abort_unless(DB::table('organisations')->where('id', $context->organisationId)->where('status', 'active')->lockForUpdate()->first() !== null, 404);
            $this->requireAvailable($context, $appId);
            app(PrivilegedMfa::class)->requireCurrent($context, $request);
            $permissions = $this->permissions($appId);
            $keys = array_column($permissions, 'key');
            $snapshot = $this->hash($permissions);
            abort_unless(hash_equals($snapshot, $input['permissionsHash']), 409, 'app_management_preview_changed');
            $key = hash('sha256', $input['idempotencyKey']);
            $member = DB::table('memberships')->where('organisation_id', $context->organisationId)->where('user_id', $context->actorId)->where('status', 'active')->lockForUpdate()->first();
            abort_unless($member !== null, 404);
            $receipt = DB::table('app_management_grants')->where('organisation_id', $context->organisationId)->where('app_id', $appId)->first();
            if ($receipt !== null) {
                abort_unless((int) $receipt->actor_id === $context->actorId && hash_equals($receipt->key_hash, $key) && hash_equals($receipt->permissions_hash, $snapshot), 409, 'app_management_already_initialized');
                $role = DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->where('id', $receipt->role_id)->where('status', 'active')->where('is_protected', true)->where('type', 'system')->where('system_type', 'app_management')->first();
                abort_unless($role !== null && DB::table('membership_roles')->where('organisation_id', $context->organisationId)->where('membership_id', $member->id)->where('role_id', $role->id)->exists(), 409, 'app_management_revoked');
                $actual = DB::table('role_permissions')->where('organisation_id', $context->organisationId)->where('role_id', $role->id)->orderBy('permission')->get();
                abort_unless($actual->pluck('permission')->all() === $keys && $actual->every(fn ($p) => $p->effect === 'ALLOW') && count(array_diff($keys, DB::table('delegation_limits')->where('organisation_id', $context->organisationId)->where('user_id', $context->actorId)->pluck('permission')->all())) === 0, 409, 'app_management_revoked');
                $this->requireEffective($context, $member->id, $keys);

                return ['appId' => $appId, 'roleId' => $role->public_id, 'replayed' => true];
            }
            abort_if(DB::table('delegation_limits')->where('organisation_id', $context->organisationId)->whereIn('permission', $keys)->exists(), 409, 'app_management_owner_exists');
            // Historical assignment rows also make this a recovery task, never a new bootstrap.
            abort_if(DB::table('role_permissions')->where('organisation_id', $context->organisationId)->whereIn('permission', $keys)->exists(), 409, 'app_management_existing_assignments');
            GroupCapacity::requireRoom($context->organisationId);
            $publicId = (string) Str::uuid7();
            $roleId = DB::table('organisation_roles')->insertGetId(['public_id' => $publicId, 'organisation_id' => $context->organisationId, 'name' => 'App-beheer: '.$appId, 'description' => 'Expliciet eerste beheerrecht; geen automatische uitbreiding bij nieuwe permissions.', 'status' => 'active', 'type' => 'system', 'is_protected' => true, 'system_type' => 'app_management', 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($keys as $permission) {
                DB::table('role_permissions')->insert(['organisation_id' => $context->organisationId, 'role_id' => $roleId, 'permission' => $permission, 'effect' => 'ALLOW']);
                DB::table('delegation_limits')->insert(['organisation_id' => $context->organisationId, 'user_id' => $context->actorId, 'permission' => $permission]);
            }
            DB::table('membership_roles')->insert(['organisation_id' => $context->organisationId, 'membership_id' => $member->id, 'role_id' => $roleId]);
            $this->requireEffective($context, $member->id, $keys);
            DB::table('memberships')->where('id', $member->id)->where('organisation_id', $context->organisationId)->increment('version', 1, ['updated_at' => now()]);
            DB::table('app_management_grants')->insert(['organisation_id' => $context->organisationId, 'app_id' => $appId, 'actor_id' => $context->actorId, 'role_id' => $roleId, 'key_hash' => $key, 'permissions_hash' => $snapshot, 'created_at' => now()]);
            $this->recorder->record($context, 'core.apps.management_granted', $publicId, 1, ['app_management', 'delegation_limits']);

            return ['appId' => $appId, 'roleId' => $publicId, 'replayed' => false];
        }, 3);
    }

    /** @param array<string,mixed> $input */
    private function validateInput(array $input): void
    {
        abort_unless(count($input) === 2 && count(array_diff(array_keys($input), ['permissionsHash', 'idempotencyKey'])) === 0 && is_string($input['permissionsHash'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $input['permissionsHash']) === 1 && is_string($input['idempotencyKey'] ?? null) && Str::isUuid($input['idempotencyKey']), 422);
    }

    private function requireAvailable(ExecutionContext $context, string $appId): void
    {
        $this->authorization->require($context, 'core', 'core.apps.manage');
        $this->authorization->require($context, 'core', 'core.permissions.manage');
        abort_unless($appId !== 'core' && $this->installed->has($appId), 404);
        abort_unless(DB::table('organisation_apps')->where('organisation_id', $context->organisationId)->where('app_id', $appId)->where('enabled', true)->exists() && app(AccessPolicy::class)->allows($context->organisationId, $appId), 403);
        $this->installed->requireDependencies($context->organisationId, $appId);
    }

    /** @return list<array{key:string,label:string,sensitive:bool}> */
    private function permissions(string $appId): array
    {
        $result = [];
        foreach (app(CentralPermissionRegistry::class)->definitions() as $definition) {
            if ($definition->app_key === $appId && $definition->status === 'active') {
                $result[] = ['key' => (string) $definition->permission_key, 'label' => (string) $definition->label, 'sensitive' => (bool) $definition->sensitive];
            }
        }
        usort($result, fn ($a, $b) => strcmp($a['key'], $b['key']));
        abort_unless(count($result) > 0 && count($result) <= 200, 409, 'app_management_permissions_unavailable');

        return $result;
    }

    /** @param list<array{key:string,label:string,sensitive:bool}> $permissions */
    private function hash(array $permissions): string
    {
        return hash('sha256', json_encode($permissions, JSON_THROW_ON_ERROR));
    }

    /** @param list<string> $keys */
    private function requireEffective(ExecutionContext $context, int $memberId, array $keys): void
    {
        foreach ($keys as $permission) {
            abort_unless(app(GroupPermissions::class)->explain($context->organisationId, $memberId, $permission)['allowed'], 409, 'app_management_not_effective');
        }
    }
}
