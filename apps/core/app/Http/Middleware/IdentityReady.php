<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class IdentityReady
{
    /** @param Closure(Request):Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->hasConfirmedIdentity()) {
            return $request->expectsJson() ? abort(403, 'identity_confirmation_required') : redirect()->route('verification.notice');
        }

        return $next($request);
    }
}
