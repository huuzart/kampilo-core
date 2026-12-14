<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Security\AccountSecurityChanges;
use App\Security\PrivilegedMfa;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ProtectMfaConfiguration
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $protected = $request->routeIs(
            'two-factor.enable', 'two-factor.confirm', 'two-factor.disable',
            'two-factor.qr-code', 'two-factor.secret-key',
            'two-factor.recovery-codes', 'two-factor.regenerate-recovery-codes',
        );
        $user = $request->user();
        if ($protected && $user instanceof User && $user->hasEnabledTwoFactorAuthentication()
            && ! app(PrivilegedMfa::class)->verified($request, $user)) {
            abort(403, 'Recente MFA is vereist.');
        }

        if ($request->routeIs('two-factor.disable') && $user instanceof User && $user->hasEnabledTwoFactorAuthentication()) {
            return app(AccountSecurityChanges::class)->preserveAdministrators($user, 'account_security', fn (User $fresh): bool => $fresh->hasEnabledTwoFactorAuthentication(), function (User $fresh) use ($request, $next): Response {
                abort_unless(! $fresh->hasEnabledTwoFactorAuthentication() || app(PrivilegedMfa::class)->verified($request, $fresh), 403, 'Recente MFA is vereist.');
                Auth::setUser($fresh);
                $request->setUserResolver(fn () => $fresh);

                return $next($request);
            });
        }

        return $next($request);
    }
}
