<?php

namespace App\Http\Middleware;

use App\Contacts\CatalogInput;
use App\Http\AppAccessLocation;
use App\Http\CatalogFormLocation;
use App\Http\ProjectRoleConfirmation;
use App\Models\CoreAccessToken;
use App\Models\User;
use App\Security\PrivilegedMfa;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;

class RequirePrivilegedMfa
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        $context = $request->attributes->get('kampilo.context');
        abort_unless($actor instanceof User && $context instanceof ExecutionContext, 403);
        if (CatalogInput::ordinaryCreation($context, $request, $request->input('kind'))) {
            return $next($request);
        }
        if ($context->credentialId !== null) {
            $token = CoreAccessToken::query()->find($context->credentialId);
            $proof = $token === null ? null : DB::table('api_clients')->where('id', $token->api_client_id)->first();
            abort_unless($actor->hasEnabledTwoFactorAuthentication() && $proof !== null && $proof->mfa_verified_until !== null && now()->lt($proof->mfa_verified_until) && now()->addMinutes(15)->gte($proof->mfa_verified_until) && is_string($proof->mfa_configuration_digest) && hash_equals(app(PrivilegedMfa::class)->configuration($actor), $proof->mfa_configuration_digest), 403, 'recent_mfa_required');
        } elseif (! app(PrivilegedMfa::class)->verified($request, $actor)) {
            $request->attributes->set('kampilo.audit_mfa_required', true);
            if (! $request->is('api/*') && ! $request->expectsJson() && $request->routeIs('domains.store', 'domains.verify', 'domains.destroy', 'catalog.web.*')) {
                $error = ValidationException::withMessages(['mfa' => 'Deze handeling is niet uitgevoerd. Bevestig je MFA opnieuw om verder te gaan; je invoer blijft bewaard.']);
                if ($request->routeIs('catalog.web.*')) {
                    $error->redirectTo(app(CatalogFormLocation::class)->validation($request));
                }
                throw $error;
            }
            if ($request->is('api/*') || $request->expectsJson()) {
                abort(403, 'recent_mfa_required');
            }

            if ($request->routeIs('core-project-roles.web.create', 'core-project-roles.web.update', 'core-project-roles.web.archive', 'core-project-roles.web.delete', 'project-roles.web.update')) {
                return app(ProjectRoleConfirmation::class)->challenge($request, $actor, $context->organisationId);
            }

            if ($request->routeIs('organisation-navigation.web.update-app-access')) {
                $return = AppAccessLocation::forSubject($context->organisationId, $request->input('app'), $request->input('kind'), $request->input('subject'), $request->boolean('enabled') ? 'grant' : 'revoke');
                abort_unless($return !== null, 422);

                return redirect(route('core.mfa.show', ['return_to' => $return], false), 303);
            }

            return redirect()->route('security.edit')->with('status', 'recent-mfa-required');
        }

        return $next($request);
    }
}
