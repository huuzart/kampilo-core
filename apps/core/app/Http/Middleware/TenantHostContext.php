<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class TenantHostContext
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $selected = $request->attributes->get('kampilo.host_organisation_id');
        $route = $request->route('organisation');
        if (is_string($selected) && $route !== null) {
            abort_unless(is_string($route) && hash_equals($selected, $route), 404);
        }

        $response = $next($request);
        // Keep browser navigation on its verified tenant origin. Identity tokens remain canonical.
        $location = $response->headers->get('Location');
        $root = CanonicalHost::configuredRootUrl();
        if (is_string($selected) && is_string($location) && is_string($root)
            && str_starts_with($location, $root.'/')) {
            $relative = substr($location, strlen($root));
            $path = parse_url($relative, PHP_URL_PATH);
            if (is_string($path) && (in_array($path, ['/login', '/dashboard', '/two-factor-challenge', '/user/confirm-password', '/email/verify'], true)
                || $path === '/organisations/'.$selected || str_starts_with($path, '/organisations/'.$selected.'/'))) {
                $response->headers->set('Location', $relative);
            }
        }

        return $response;
    }
}
