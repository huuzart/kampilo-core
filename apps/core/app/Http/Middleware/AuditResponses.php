<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Security\AccessAudit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Outer HTTP middleware. Laravel has rendered the controller's response or exception
 * and unwound any business transaction. Nothing has been sent to the browser yet.
 */
final class AuditResponses
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! AccessAudit::enabled()) {
            return $next($request);
        }

        $request->attributes->set('kampilo.audit_ready', true);
        $response = $next($request);
        $name = $request->route()?->getName();
        if (! is_string($name) || ! $this->protectedRoute($request)) {
            return $response;
        }

        $review = $name === 'audit.web.index';
        $read = $request->isMethod('GET') || $request->isMethod('HEAD');
        $kind = match (true) {
            $review => 'review',
            str_ends_with($name, '.print'), str_ends_with($name, '.download'),
            str_contains($name, '.export'), str_contains($name, '.reports.') => 'output',
            $read => 'read',
            default => 'request',
        };
        $status = $response->getStatusCode();
        $outcome = match (true) {
            $status >= 500 => 'failed',
            $status === 429 => 'throttled',
            $request->attributes->get('kampilo.audit_mfa_required') === true,
            in_array($status, [401, 403, 419], true) => 'denied',
            $status === 404 => 'unavailable',
            $status >= 400 => 'invalid',
            $status >= 300 => 'redirected',
            $request->isMethod('HEAD'), $status === 204 => 'accepted',
            $read, $review => 'released',
            default => 'accepted',
        };
        // This is the server's route name. Never include a path, query, user input or response body.
        $operation = preg_match('/\A[a-z][a-z0-9._-]{1,99}\z/', $name) === 1 ? $name : 'application.request';
        $object = null;
        if ($review) {
            $object = $request->attributes->get('kampilo.audit_detail');
            $operation = $object === null ? 'audit.review' : 'audit.detail';
        } elseif ($outcome === 'released' && $request->attributes->get('kampilo.context') instanceof ExecutionContext) {
            foreach (['resource', 'contact', 'record', 'page', 'participant', 'project', 'recipe', 'group'] as $key) {
                $reference = $request->route($key);
                if (is_string($reference) && Str::isUuid($reference)) {
                    $object = $reference;
                    break;
                }
            }
        }

        try {
            if (! $request->is('api/*') && ! $request->attributes->has('kampilo.audit_actor')
                && $request->hasSession() && $request->user() instanceof User) {
                $request->attributes->set('kampilo.audit_actor', $request->user()->getKey());
            }
            AccessAudit::response($request, $kind, $operation, $outcome, $object);
        } catch (Throwable) {
            AccessAudit::unavailable();
            // Withhold protected data when evidence cannot be written. Never turn a
            // refusal into a disclosure or make a committed write appear retryable.
            if ($response->isSuccessful() && ($review || $read || $kind === 'output')) {
                return response()->json(['code' => 'service_error'], 503, ['Cache-Control' => 'private, no-store']);
            }
        }

        return $response;
    }

    private function protectedRoute(Request $request): bool
    {
        return $request->attributes->get('kampilo.context') instanceof ExecutionContext
            || $request->route()->hasParameter('organisation')
            || $request->routeIs(
                'dashboard', 'organisations.*', 'profile.*', 'security.*', 'bank.*', 'preferences.*', 'rights.*',
                'user-password.update', 'logout', 'password.update', 'two-factor.enable', 'two-factor.confirm',
                'two-factor.disable', 'two-factor.qr-code', 'two-factor.secret-key', 'two-factor.recovery-codes',
                'two-factor.regenerate-recovery-codes', 'invitations.*', 'welcome.*', 'contacts.activation.*',
                'access.activation.*', 'instance.*',
            );
    }
}
