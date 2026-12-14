<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class VerifyInvitationLink
{
    public const SESSION_PREFIX = 'core.invitation_acceptance.';

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        $id = $request->route('invitation');
        if (! $actor instanceof User || ! is_string($id) || ! $actor->hasConfirmedIdentity()) {
            return $this->unavailable();
        }
        if ($request->isMethod('GET') && $request->query->has('signature')) {
            if (! $request->hasValidSignature() || ! ctype_digit((string) $request->query('expires'))) {
                return $this->unavailable();
            }
            $proofs = $request->session()->get('core.invitation_acceptance', []);
            $proofs = is_array($proofs) ? $proofs : [];
            if (count($proofs) >= 10) {
                array_shift($proofs);
            }
            $proofs[$id] = ['user_id' => $actor->id, 'auth_version' => $actor->api_auth_version, 'expires_at' => (int) $request->query('expires')];
            $request->session()->put('core.invitation_acceptance', $proofs);

            // Strip the authentication signature before Inertia captures page.url.
            return redirect()->route('invitations.accept', ['invitation' => $id], 303)->withHeaders(['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'private, no-store']);
        }
        $proof = $request->session()->get(self::SESSION_PREFIX.$id);
        if (! is_array($proof) || ($proof['user_id'] ?? null) !== $actor->id || ($proof['auth_version'] ?? null) !== $actor->api_auth_version
            || ! is_int($proof['expires_at'] ?? null) || $proof['expires_at'] <= now()->timestamp || count($request->query()) !== 0) {
            return $this->unavailable();
        }
        $response = $next($request);
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function unavailable(): Response
    {
        return response('', 404, ['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'private, no-store']);
    }
}
