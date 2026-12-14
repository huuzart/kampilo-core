<?php

namespace App\Tenancy;

use App\Security\AccessPolicy;
use App\Models\Membership;
use App\Models\Organisation;
use App\Models\User;
use App\Security\GroupPermissions;
use Illuminate\Support\Facades\DB;

/**
 * Request-local access operations. Never resolve a tenant from a session/header fallback.
 * A context is a current read snapshot, not a credential for a later job or write.
 */
final class OrganisationAccess
{
    /** @return list<array{id: string, name: string,status?:string,onboardingUrl?:string}> */
    public function organisations(User $actor): array
    {
        $organisations = Organisation::query()
            ->select(['organisations.id', 'organisations.name', 'organisations.status'])
            ->join('memberships', 'memberships.organisation_id', '=', 'organisations.id')
            ->where('memberships.user_id', $actor->id)
            ->where('memberships.status', 'active')
            ->where('organisations.status', 'active')
            ->orderBy('organisations.name')
            ->orderBy('organisations.id')
            ->get()
            ->filter(fn (Organisation $org): bool => app(AccessPolicy::class)->organisationAllowed($org->id))
            ->map(fn (Organisation $org): array => ['id' => $org->id, 'name' => $org->name])
            ->values()
            ->all();

        return array_values($organisations);
    }

    public function resolve(User $actor, string $organisationId): OrganisationContext
    {
        $membership = Membership::query()
            ->with('organisation')
            ->where('organisation_id', $organisationId)
            ->where('user_id', $actor->id)
            ->where('status', 'active')
            ->whereHas('organisation', fn ($query) => $query->where('status', 'active'))
            ->first();

        // Uniform absence for unknown, inaccessible and revoked tenant membership.
        if ($membership === null) {
            abort(404);
        }

        // A recorded contact is authoritative; missing or archived metadata never becomes a person by inference.
        if ($membership->contact_id !== null) {
            abort_unless(DB::table('contact_profiles')->where('organisation_id', $organisationId)->where('contact_id', $membership->contact_id)->where('kind', 'person')->whereNull('archived_at')->exists(), 404);
        }

        abort_unless(app(AccessPolicy::class)->organisationAllowed($organisationId), 403);

        // Registry-known active permissions only; explicit group DENY overrides every ALLOW.
        $permissions = app(GroupPermissions::class)->allowed($organisationId, $membership->id);

        return new OrganisationContext($membership->organisation->id, $membership->organisation->name, $permissions);
    }

    public function requirePermission(User $actor, string $organisationId, string $permission): OrganisationContext
    {
        $context = $this->resolve($actor, $organisationId);
        abort_unless($context->allows($permission), 403);

        return $context;
    }
}
