<?php

namespace App\Security;

use App\Apps\InstalledApps;
use App\Apps\OrganisationProjectAppAccess;
use App\Contacts\ContactData;
use App\Security\AccessPolicy;
use App\Models\CoreAccessToken;
use App\Models\User;
use App\Tenancy\OrganisationAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\ProjectActor;
use Kampilo\Contracts\ProjectAppRegistry;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CurrentAuthorization implements Authorization
{
    public function __construct(private OrganisationAccess $access, private InstalledApps $apps) {}

    /** @var array<string,int>|null */
    private ?array $readDecisions = null;

    /** A single read operation only. Jobs and subsequent operations always resolve fresh grants. */
    public function readSnapshot(\Closure $operation): mixed
    {
        $previous = $this->readDecisions;
        $this->readDecisions = [];
        try {
            return $operation();
        } finally {
            $this->readDecisions = $previous;
        }
    }

    public function require(ExecutionContext $context, string $appId, string $permission): void
    {
        $cacheable = $this->readDecisions !== null && str_ends_with($permission, '.read');
        $key = json_encode([$context->actorId, $context->organisationId, $context->requestId, $context->credentialId, $appId, $permission], JSON_THROW_ON_ERROR);
        if ($cacheable && array_key_exists($key, $this->readDecisions)) {
            $status = $this->readDecisions[$key];
            abort_unless($status === 200, $status);

            return;
        }
        try {
            $this->requireFresh($context, $appId, $permission);
            if ($cacheable) {
                $this->readDecisions[$key] = 200;
            }
        } catch (HttpException $exception) {
            if ($cacheable) {
                $this->readDecisions[$key] = $exception->getStatusCode();
            }
            throw $exception;
        }
    }

    public function forProjectApp(ExecutionContext $context, string $appId, string $permission): ProjectActor
    {
        $principal = $this->requireFresh($context, $appId, $permission, projectScoped: true);
        abort_unless($principal instanceof ProjectActor, 403);

        return $principal;
    }

    private function requireFresh(ExecutionContext $context, string $appId, string $permission, bool $projectScoped = false): ?ProjectActor
    {
        $actor = User::query()->find($context->actorId);
        abort_unless($actor !== null && $actor->hasConfirmedIdentity(), 401);
        $organisation = $this->access->resolve($actor, $context->organisationId);
        if ($context->credentialId !== null) {
            $token = CoreAccessToken::query()->find($context->credentialId);
            abort_unless($token !== null && $token->tokenable_type === $actor->getMorphClass()
                && (int) $token->tokenable_id === $actor->id && $token->organisation_id === $context->organisationId
                && $token->expires_at !== null && $token->expires_at->isFuture(), 401);
            $client = DB::table('api_clients')->where('id', $token->api_client_id)->where('organisation_id', $context->organisationId)->first();
            abort_unless($client !== null && $client->status === 'active' && (int) $client->user_id === $actor->id
                && (int) $client->account_auth_version === $actor->api_auth_version
                && $client->expires_at !== null && now()->lt($client->expires_at), 401);
            $clientPermissions = json_decode((string) $client->permissions, true, 16, JSON_THROW_ON_ERROR);
            abort_unless(is_array($token->abilities) && in_array($permission, $token->abilities, true)
                && is_array($clientPermissions) && in_array($permission, $clientPermissions, true), 403);
        }
        $definition = app(CentralPermissionRegistry::class)->definition($permission);
        abort_unless($definition !== null && $definition->status === 'active' && $definition->app_key === $appId, 403);
        if ($appId !== 'core') {
            $contact = DB::table('contacts as c')->join('contact_account_links as link', fn ($j) => $j->on('link.organisation_id', '=', 'c.organisation_id')->on('link.contact_id', '=', 'c.id'))
                ->join('memberships as m', fn ($j) => $j->on('m.organisation_id', '=', 'link.organisation_id')->on('m.user_id', '=', 'link.user_id')->on('m.contact_id', '=', 'link.contact_id'))
                ->where('c.organisation_id', $context->organisationId)->where('link.user_id', $context->actorId)->where('link.status', 'active')->where('m.status', 'active')->first(['c.*']);
            // Existing legacy actors with no linked Contact retain their old path; no inference or silent backfill.
            abort_unless($contact === null || ContactData::complete($contact), 409, 'contact_profile_completion_required');
        }
        if ($projectScoped === false) {
            abort_unless($organisation->allows($permission) || app(OrganisationProjectAppAccess::class)->hasOpeningGrant($context, $appId, $permission), 403);
        }
        if ($appId !== 'core') {
            abort_unless($this->apps->has($appId), 404);
            abort_unless(DB::table('organisation_apps')->where('organisation_id', $context->organisationId)->where('app_id', $appId)->where('enabled', true)->exists(), 403);
            abort_unless(app(AccessPolicy::class)->allows($context->organisationId, $appId), 403);
            $this->apps->requireDependencies($context->organisationId, $appId);
        }
        if (app(ProjectAppRegistry::class)->get($appId) === null) {
            return null;
        }
        $principal = app(OrganisationProjectAppAccess::class)->principal($context, $appId);
        if ($projectScoped) {
            $membership = DB::table('memberships')->where('organisation_id', $context->organisationId)->where('public_id', $principal->member)->value('id');
            abort_unless(is_int($membership) || is_string($membership), 403);
            abort_if(app(GroupPermissions::class)->explain($context->organisationId, (int) $membership, $permission)['reason'] === 'explicit_deny', 403);
        }

        return $principal;
    }

    public function allows(ExecutionContext $context, string $appId, string $permission): bool
    {
        try {
            $this->require($context, $appId, $permission);

            return true;
        } catch (HttpException) {
            return false;
        }
    }

    public function recipients(string $organisationId, string $appId, string $permission): array
    {
        $recipients = [];
        $this->eachRecipient($organisationId, $appId, $permission, function (int $id) use (&$recipients): void {
            $recipients[] = $id;
        });

        return $recipients;
    }

    /** Stream durable snapshot candidates in fixed-size query batches; no lifetime audience ceiling. */
    public function eachRecipient(string $organisationId, string $appId, string $permission, \Closure $selected): void
    {
        // Exact group preselection avoids scanning unrelated memberships. No member-count cutoff.
        // Every candidate still passes the canonical current identity/license/app checks.
        $eligible = function ($query, bool $allow) use ($organisationId, $permission): void {
            $query->selectRaw('1')->from('membership_roles as assignment')
                ->join('organisation_roles as role', function ($join): void {
                    $join->on('role.id', '=', 'assignment.role_id')->on('role.organisation_id', '=', 'assignment.organisation_id');
                })->join('role_permissions as grant', function ($join): void {
                    $join->on('grant.role_id', '=', 'role.id')->on('grant.organisation_id', '=', 'role.organisation_id');
                })->whereColumn('assignment.membership_id', 'memberships.id')
                ->where('assignment.organisation_id', $organisationId)->where('role.status', 'active')
                ->where('grant.permission', $permission)->where('grant.effect', $allow ? '=' : '!=', 'ALLOW');
        };
        $superRole = TenantSuperAdmins::role($organisationId);
        DB::table('memberships')->where('organisation_id', $organisationId)->where('status', 'active')
            ->where(function ($query) use ($eligible, $superRole, $organisationId): void {
                $query->whereExists(fn ($allow) => $eligible($allow, true));
                if ($superRole !== null) {
                    $query->orWhereExists(fn ($super) => $super->selectRaw('1')->from('membership_roles')->whereColumn('membership_roles.membership_id', 'memberships.id')->where('membership_roles.organisation_id', $organisationId)->where('membership_roles.role_id', $superRole->id));
                }
            })->whereNotExists(fn ($query) => $eligible($query, false))
            ->select(['memberships.id', 'memberships.user_id'])->chunkById(100, function ($rows) use ($selected, $organisationId, $appId, $permission): void {
                foreach ($rows as $row) {
                    $context = new ExecutionContext((int) $row->user_id, $organisationId, (string) Str::uuid());
                    if ($this->allows($context, $appId, $permission)) {
                        $selected((int) $row->user_id);
                    }
                }
            }, 'memberships.id', 'id');

    }
}
