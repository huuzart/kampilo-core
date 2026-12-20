<?php

namespace App\Security;

use Illuminate\Support\Facades\DB;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\GroupDirectory;

final class OrganisationGroups implements GroupDirectory
{
    public function __construct(private Authorization $authorization) {}

    public function memberships(ExecutionContext $context, string $app, string $permission): array
    {
        $this->authorization->require($context, $app, $permission);

        return DB::table('membership_roles as link')
            ->join('memberships as m', fn ($j) => $j->on('m.id', 'link.membership_id')->on('m.organisation_id', 'link.organisation_id'))
            ->join('organisation_roles as g', fn ($j) => $j->on('g.id', 'link.role_id')->on('g.organisation_id', 'link.organisation_id'))
            ->where('link.organisation_id', $context->organisationId)->where('m.user_id', $context->actorId)
            ->where('m.status', 'active')->where('g.status', 'active')->whereNotNull('g.public_id')
            ->pluck('g.public_id')->all();
    }

    public function options(ExecutionContext $context, string $app, string $managementPermission): array
    {
        $this->authorization->require($context, $app, $managementPermission);

        return DB::table('organisation_roles')->where('organisation_id', $context->organisationId)
            ->where('status', 'active')->whereNotNull('public_id')->orderBy('name')->pluck('name', 'public_id')->all();
    }
}
