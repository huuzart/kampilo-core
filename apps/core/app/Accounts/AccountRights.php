<?php

namespace App\Accounts;

use App\Models\User;
use App\Tenancy\OrganisationAccess;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class AccountRights
{
    public function __construct(private readonly OrganisationAccess $access) {}

    /** @return list<array{id: string, name: string, roles: list<string>, permissions: list<string>, status: string}> */
    public function forUser(User $actor): array
    {
        $result = [];
        foreach ($this->access->organisations($actor) as $organisation) {
            if (($organisation['status'] ?? 'active') !== 'active') {
                continue;
            }
            // The same current membership and role-grant boundary as normal tenant requests.
            $context = $this->access->resolve($actor, $organisation['id']);
            $roles = DB::table('organisation_roles')
                ->join('membership_roles', function (JoinClause $join): void {
                    $join->on('membership_roles.organisation_id', '=', 'organisation_roles.organisation_id')
                        ->on('membership_roles.role_id', '=', 'organisation_roles.id');
                })
                ->join('memberships', function (JoinClause $join): void {
                    $join->on('memberships.organisation_id', '=', 'membership_roles.organisation_id')
                        ->on('memberships.id', '=', 'membership_roles.membership_id');
                })
                ->where('organisation_roles.organisation_id', $context->id)
                ->where('organisation_roles.status', 'active')
                ->where('memberships.user_id', $actor->id)
                ->where('memberships.status', 'active')
                ->distinct()->orderBy('organisation_roles.name')
                ->pluck('organisation_roles.name')->map(static fn ($name): string => (string) $name)->values()->all();
            $result[] = [
                'id' => $context->id, 'name' => $context->name, 'roles' => array_values($roles),
                // Assigned grants are not a bypass of app, license, resource or field checks.
                'permissions' => $context->permissions, 'status' => 'active',
            ];
        }

        return $result;
    }
}
