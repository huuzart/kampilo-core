<?php

namespace App\Http\Middleware;

use App\Models\CoreAccessToken;
use App\Models\User;
use App\Tenancy\OrganisationAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;

class OrganisationApiContext
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $bearer = $request->bearerToken();
        abort_unless(is_string($bearer) && strlen($bearer) <= 256, 401);
        $token = CoreAccessToken::findToken($bearer);
        $id = $request->route('organisation');
        abort_unless($token !== null && is_string($id) && $token->organisation_id === $id
            && $token->expires_at !== null && $token->expires_at->isFuture(), 401);
        $actor = $token->tokenable;
        abort_unless($actor instanceof User && $actor->hasConfirmedIdentity(), 401);
        $client = DB::table('api_clients')->where('id', $token->api_client_id)->where('organisation_id', $id)->first();
        abort_unless($client !== null && $client->status === 'active' && (int) $client->user_id === $actor->id
                && (int) $client->account_auth_version === $actor->api_auth_version
            && $client->expires_at !== null && now()->lt($client->expires_at), 401);
        $request->attributes->set('kampilo.audit_actor', $actor->id);
        $request->attributes->set('kampilo.api_client', $client->id);
        $organisation = app(OrganisationAccess::class)->resolve($actor, $id);
        $request->setUserResolver(fn () => $actor);
        $request->attributes->set('kampilo.context', new ExecutionContext($actor->id, $id, (string) Str::uuid(), (int) $token->id));
        $request->attributes->set('kampilo.organisation', $organisation->organisation());

        return $next($request);
    }
}
