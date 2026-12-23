<?php

namespace App\Http\Middleware;

use App\Identity\Access\OriginalOwnerBootstrap;
use App\Models\User;
use App\Tenancy\OrganisationAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;

class OrganisationWebContext
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        $id = $request->route('organisation');
        abort_unless($actor instanceof User && is_string($id), 404);
        $request->attributes->set('kampilo.audit_actor', $actor->id);
        if ($request->bearerToken() === null && ! $request->routeIs('audit.web.*')) {
            app(OriginalOwnerBootstrap::class)->initialize($actor, $id);
        }
        $organisation = app(OrganisationAccess::class)->resolve($actor, $id);
        $request->attributes->set('kampilo.context', new ExecutionContext($actor->id, $id, (string) Str::uuid()));
        $request->attributes->set('kampilo.organisation', $organisation->organisation());

        return $next($request);
    }
}
