<?php

namespace App\Identity\Access;

use App\Apps\InstalledApps;
use App\Security\PermissionDecisions;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;

/** Read projection of the existing registry and tenant groups; never grants rights. */
final class PermissionCatalogue
{
    public function __construct(private Authorization $authorization, private PermissionDecisions $decisions, private InstalledApps $apps) {}

    /** @return array<string,mixed> */
    public function listing(ExecutionContext $context, ?string $cursor = null, string $search = '', ?string $appKey = null, ?string $groupId = null, string $availability = 'all'): array
    {
        $this->authorization->require($context, 'core', 'core.permissions.view');
        $canViewGroups = $this->authorization->allows($context, 'core', 'core.groups.view');
        $selectedGroup = null;
        if ($groupId !== null) {
            abort_unless($canViewGroups, 403);
            $selectedGroup = DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->where('public_id', $groupId)->where('status', 'active')->first();
            abort_unless($selectedGroup !== null, 404);
        }

        $labels = ['core' => 'Kampilo Core'];
        foreach ($this->apps->all() as $app) {
            $labels[$app->id] = $app->name;
        }
        $definitions = $this->decisions->listing($context);
        abort_if(count($definitions) > 1000, 409, 'permission_catalogue_capacity');
        $appOptions = [];
        foreach ($definitions as $definition) {
            $key = $definition['appKey'];
            $appOptions[$key] = ['id' => $key, 'name' => $labels[$key] ?? $key];
        }

        $selectedKeys = $selectedGroup === null ? null : DB::table('role_permissions')->where('organisation_id', $context->organisationId)->where('role_id', $selectedGroup->id)->pluck('permission')->all();
        $needle = mb_strtolower(trim($search));
        $filtered = array_values(array_filter($definitions, static function (array $definition) use ($needle, $appKey, $availability, $selectedKeys, $labels): bool {
            $available = $definition['status'] === 'active' && $definition['reason'] !== 'app_unavailable';

            return ($appKey === null || $definition['appKey'] === $appKey)
                && ($selectedKeys === null || in_array($definition['permission'], $selectedKeys, true))
                && ($availability === 'all' || ($availability === 'active' ? $available : ! $available))
                && ($needle === '' || str_contains(mb_strtolower(implode(' ', [$definition['label'], $definition['description'], $definition['category'], $definition['permission'], $labels[$definition['appKey']] ?? $definition['appKey']])), $needle));
        }));
        usort($filtered, static fn (array $left, array $right): int => strcmp($left['id'], $right['id']));
        $total = count($filtered);
        $after = $cursor === null ? $filtered : array_values(array_filter($filtered, static fn (array $definition): bool => strcmp($definition['id'], $cursor) > 0));
        $page = array_slice($after, 0, 25);

        $groups = [];
        $truncated = false;
        if ($canViewGroups) {
            $rows = DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->where('status', 'active')->orderBy('public_id')->limit(GroupCapacity::LIMIT + 1)->get();
            $truncated = $rows->count() > GroupCapacity::LIMIT;
            foreach ($rows->take(GroupCapacity::LIMIT) as $row) {
                $groups[$row->id] = ['id' => (string) $row->public_id, 'name' => (string) $row->name, 'isProtected' => (bool) $row->is_protected];
            }
            if ($selectedGroup !== null && ! isset($groups[$selectedGroup->id])) {
                $groups[$selectedGroup->id] = ['id' => (string) $selectedGroup->public_id, 'name' => (string) $selectedGroup->name, 'isProtected' => (bool) $selectedGroup->is_protected];
            }
        }

        $assignments = [];
        if ($canViewGroups && $page !== [] && $groups !== []) {
            $rows = DB::table('role_permissions')->join('organisation_roles', function (JoinClause $join): void {
                $join->on('organisation_roles.organisation_id', '=', 'role_permissions.organisation_id')->on('organisation_roles.id', '=', 'role_permissions.role_id');
            })->where('role_permissions.organisation_id', $context->organisationId)->where('organisation_roles.status', 'active')
                ->whereIn('role_permissions.role_id', array_keys($groups))->whereIn('role_permissions.permission', array_column($page, 'permission'))
                ->orderBy('organisation_roles.public_id')->get(['role_permissions.permission', 'role_permissions.role_id', 'role_permissions.effect']);
            foreach ($rows as $row) {
                $assignments[$row->permission][] = [...$groups[$row->role_id], 'effect' => $row->effect === 'ALLOW' ? 'ALLOW' : 'DENY'];
            }
        }

        return [
            'permissions' => ['data' => array_map(static fn (array $definition): array => [
                'id' => $definition['id'], 'key' => $definition['permission'], 'label' => $definition['label'], 'description' => $definition['description'],
                'category' => $definition['category'], 'appKey' => $definition['appKey'], 'appLabel' => $labels[$definition['appKey']] ?? $definition['appKey'],
                'sensitive' => $definition['sensitive'], 'status' => $definition['status'], 'available' => $definition['status'] === 'active' && $definition['reason'] !== 'app_unavailable',
                'ownAllowed' => $definition['allowed'], 'groups' => $assignments[$definition['permission']] ?? [],
            ], $page), 'nextCursor' => count($after) > 25 ? $page[24]['id'] : null, 'total' => $total],
            'filters' => ['search' => $search, 'appKey' => $appKey, 'groupId' => $groupId, 'availability' => $availability],
            'appOptions' => array_values($appOptions), 'groupOptions' => array_values($groups), 'groupAssignmentsVisible' => $canViewGroups, 'groupsTruncated' => $truncated,
            'groupsUrl' => $canViewGroups ? '/organisations/'.$context->organisationId.'/groups' : null,
            'ownRightsUrl' => '/organisations/'.$context->organisationId.'/access-rights',
        ];
    }
}
