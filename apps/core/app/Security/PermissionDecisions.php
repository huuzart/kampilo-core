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
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Diagnostic evaluator using the same current registry/group/context boundaries as public Authorization. */
final class PermissionDecisions
{
    public function __construct(private CentralPermissionRegistry $registry, private GroupPermissions $groups, private OrganisationAccess $access, private InstalledApps $apps) {}

    /** @return array{allowed:bool,permission:string,reason:string,sources:list<array{id:string,name:string,effect:string}>} */
    public function explain(ExecutionContext $context, string $appId, string $permission): array
    {
        foreach ($this->listing($context) as $decision) {
            if ($decision['permission'] === $permission) {
                if ($decision['appKey'] !== $appId) {
                    return ['allowed' => false, 'permission' => $permission, 'reason' => 'app_mismatch', 'sources' => []];
                }

                return ['allowed' => $decision['allowed'], 'permission' => $permission, 'reason' => $decision['reason'], 'sources' => $decision['sources']];
            }
        }

        return ['allowed' => false, 'permission' => $permission, 'reason' => 'unknown_permission', 'sources' => []];
    }

    /** @return list<array{allowed:bool,permission:string,reason:string,sources:list<array{id:string,name:string,effect:string}>,id:string,appKey:string,category:string,label:string,description:string,sensitive:bool,status:string,version:int}> */
    public function listing(ExecutionContext $context): array
    {
        $reason = null;
        $member = null;
        $tokenPermissions = null;
        $contactIncomplete = false;
        try {
            $actor = User::query()->find($context->actorId);
            abort_unless($actor !== null && $actor->hasConfirmedIdentity(), 401, 'identity_unconfirmed');
            $this->access->resolve($actor, $context->organisationId);
            $member = DB::table('memberships')->where('organisation_id', $context->organisationId)->where('user_id', $actor->id)->where('status', 'active')->first();
            abort_unless($member !== null, 404);
            if ($context->credentialId !== null) {
                $token = CoreAccessToken::query()->find($context->credentialId);
                abort_unless($token !== null && $token->tokenable_type === $actor->getMorphClass() && (int) $token->tokenable_id === $actor->id && $token->organisation_id === $context->organisationId && $token->expires_at !== null && $token->expires_at->isFuture(), 401, 'credential_invalid');
                $client = DB::table('api_clients')->where('id', $token->api_client_id)->where('organisation_id', $context->organisationId)->first();
                abort_unless($client !== null && $client->status === 'active' && (int) $client->user_id === $actor->id && (int) $client->account_auth_version === $actor->api_auth_version && $client->expires_at !== null && now()->lt($client->expires_at), 401, 'credential_invalid');
                try {
                    $clientPermissions = json_decode((string) $client->permissions, true, 16, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    abort(401, 'credential_invalid');
                }
                abort_unless(is_array($clientPermissions) && is_array($token->abilities), 401, 'credential_invalid');
                $tokenPermissions = array_intersect($clientPermissions, $token->abilities);
            }
        } catch (HttpException $error) {
            $reason = $error->getStatusCode() === 401 ? 'identity_or_credential_invalid' : ($error->getStatusCode() === 404 ? 'membership_or_organisation_inactive' : 'organisation_license_required');
        }
        if ($reason === null && $member->contact_id !== null) {
            $contact = DB::table('contacts')->join('contact_account_links as link', function ($join): void {
                $join->on('link.organisation_id', '=', 'contacts.organisation_id')->on('link.contact_id', '=', 'contacts.id');
            })->where('contacts.organisation_id', $context->organisationId)->where('contacts.id', $member->contact_id)
                ->where('link.user_id', $context->actorId)->where('link.status', 'active')->select('contacts.*')->first();
            $contactIncomplete = $contact !== null && ! ContactData::complete($contact);
        }
        $groupDecisions = $reason === null ? $this->groups->decisions($context->organisationId, (int) $member->id) : [];
        $appStates = [];
        $result = [];
        foreach ($this->registry->definitions() as $d) {
            if (! isset($appStates[$d->app_key])) {
                $appStates[$d->app_key] = $d->app_key === 'core' || ($this->apps->has($d->app_key) && DB::table('organisation_apps')->where('organisation_id', $context->organisationId)->where('app_id', $d->app_key)->where('enabled', true)->exists() && app(AccessPolicy::class)->allows($context->organisationId, $d->app_key) && $this->apps->dependenciesAvailable($context->organisationId, $d->app_key));
            }
            $decision = $groupDecisions[$d->permission_key] ?? ['allowed' => false, 'reason' => $reason ?? 'no_assignment', 'sources' => []];
            if ($reason !== null) {
                $decision = ['allowed' => false, 'reason' => $reason, 'sources' => []];
            } elseif ($tokenPermissions !== null && ! in_array($d->permission_key, $tokenPermissions, true)) {
                $decision = ['allowed' => false, 'reason' => 'credential_scope_denied', 'sources' => $decision['sources']];
            } elseif ($d->status !== 'active') {
                $decision = ['allowed' => false, 'reason' => 'permission_inactive', 'sources' => $decision['sources']];
            } elseif ($d->app_key !== 'core' && $contactIncomplete) {
                $decision = ['allowed' => false, 'reason' => 'contact_profile_incomplete', 'sources' => $decision['sources']];
            } elseif (! $appStates[$d->app_key]) {
                $decision = ['allowed' => false, 'reason' => 'app_unavailable', 'sources' => $decision['sources']];
            } elseif ($decision['reason'] === 'no_assignment' && app(OrganisationProjectAppAccess::class)->hasOpeningGrant($context, $d->app_key, $d->permission_key)) {
                $decision = ['allowed' => true, 'reason' => 'app_access_grant', 'sources' => []];
            }
            $result[] = ['id' => (string) $d->id, 'appKey' => (string) $d->app_key, 'permission' => (string) $d->permission_key, 'category' => (string) $d->category, 'label' => (string) $d->label, 'description' => (string) $d->description, 'sensitive' => (bool) $d->sensitive, 'status' => (string) $d->status, 'version' => (int) $d->version, ...$decision];
        }

        return $result;
    }
}
