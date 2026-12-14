<?php

namespace App\Security;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class GroupPermissions
{
    public function __construct(private CentralPermissionRegistry $registry) {}

    /** @return list<array{id:string,name:string,effect:string}> */
    public function sources(string $organisationId, int $membershipId, string $key): array
    {
        return array_values(DB::table('role_permissions')->join('organisation_roles', function (JoinClause $j): void {
            $j->on('organisation_roles.organisation_id', '=', 'role_permissions.organisation_id')->on('organisation_roles.id', '=', 'role_permissions.role_id');
        })
            ->join('membership_roles', function (JoinClause $j): void {
                $j->on('membership_roles.organisation_id', '=', 'role_permissions.organisation_id')->on('membership_roles.role_id', '=', 'role_permissions.role_id');
            })
            ->where('role_permissions.organisation_id', $organisationId)->where('membership_roles.membership_id', $membershipId)->where('organisation_roles.status', 'active')->where('role_permissions.permission', $key)
            ->orderBy('organisation_roles.id')->get(['organisation_roles.public_id', 'organisation_roles.name', 'role_permissions.effect'])->map(fn ($row) => ['id' => (string) $row->public_id, 'name' => (string) $row->name, 'effect' => (string) $row->effect])->all());
    }

    /** @return array{allowed:bool,reason:string,sources:list<array{id:string,name:string,effect:string}>} */
    public function explain(string $organisationId, int $membershipId, string $key): array
    {
        $definition = $this->registry->definition($key);
        if ($definition === null || $definition->status !== 'active') {
            return ['allowed' => false, 'reason' => $definition === null ? 'unknown_permission' : 'permission_inactive', 'sources' => []];
        }
        $sources = $this->sources($organisationId, $membershipId, $key);
        $effects = array_column($sources, 'effect');
        $deny = count(array_filter($effects, fn ($effect) => $effect !== 'ALLOW')) > 0;

        // The explicit source validates current registry, tenant license and App installation/activation/dependencies.
        // CurrentAuthorization still validates identity, credential/client scope and resource execution separately.
        $super = TenantSuperAdmins::permissionSource($organisationId, $membershipId, $key);
        if ($super !== null && ! array_filter($sources, fn ($source) => $source['id'] === $super->public_id)) {
            $sources[] = ['id' => $super->public_id, 'name' => $super->name, 'effect' => 'ALLOW'];
        }
        if (in_array($key, TenantSuperAdmins::SETTINGS, true) && $super === null) {
            return ['allowed' => false, 'reason' => 'tenant_super_admin_required', 'sources' => $sources];
        }
        $allowed = ! $deny && ($super !== null || in_array('ALLOW', $effects, true));

        return ['allowed' => $allowed, 'reason' => $deny ? 'explicit_deny' : ($super !== null ? 'tenant_super_admin' : ($allowed ? 'group_allow' : 'no_assignment')), 'sources' => $sources];
    }

    /** @return array<string,array{allowed:bool,reason:string,sources:list<array{id:string,name:string,effect:string}>}> */
    public function decisions(string $organisationId, int $membershipId): array
    {
        $rows = DB::table('role_permissions')->join('organisation_roles', function (JoinClause $j): void {
            $j->on('organisation_roles.organisation_id', '=', 'role_permissions.organisation_id')->on('organisation_roles.id', '=', 'role_permissions.role_id');
        })
            ->join('membership_roles', function (JoinClause $j): void {
                $j->on('membership_roles.organisation_id', '=', 'role_permissions.organisation_id')->on('membership_roles.role_id', '=', 'role_permissions.role_id');
            })
            ->where('role_permissions.organisation_id', $organisationId)->where('membership_roles.membership_id', $membershipId)->where('organisation_roles.status', 'active')
            ->orderBy('organisation_roles.id')->get(['role_permissions.permission', 'role_permissions.effect', 'organisation_roles.public_id', 'organisation_roles.name'])->groupBy('permission');
        $superSources = TenantSuperAdmins::permissionSources($organisationId, $membershipId);
        $result = [];
        foreach ($this->registry->definitions() as $definition) {
            $sources = [];
            foreach ($rows->get($definition->permission_key, collect()) as $row) {
                $sources[] = ['id' => (string) $row->public_id, 'name' => (string) $row->name, 'effect' => (string) $row->effect];
            }
            $effects = array_column($sources, 'effect');
            $deny = count(array_filter($effects, fn ($effect) => $effect !== 'ALLOW')) > 0;
            $active = $definition->status === 'active';
            $super = $superSources[$definition->permission_key] ?? null;
            if ($super !== null && ! array_filter($sources, fn ($source) => $source['id'] === $super->public_id)) {
                $sources[] = ['id' => $super->public_id, 'name' => $super->name, 'effect' => 'ALLOW'];
            }
            $restricted = in_array($definition->permission_key, TenantSuperAdmins::SETTINGS, true) && $super === null;
            $allow = $active && ! $deny && ! $restricted && ($super !== null || in_array('ALLOW', $effects, true));
            $result[$definition->permission_key] = ['allowed' => $allow, 'reason' => ! $active ? 'permission_inactive' : ($restricted ? 'tenant_super_admin_required' : ($deny ? 'explicit_deny' : ($super !== null ? 'tenant_super_admin' : ($allow ? 'group_allow' : 'no_assignment')))), 'sources' => $sources];
        }

        return $result;
    }

    /** @return list<string> */
    public function allowed(string $organisationId, int $membershipId): array
    {
        return array_keys(array_filter($this->decisions($organisationId, $membershipId), fn ($decision) => $decision['allowed']));
    }
}
