<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Security\AccountAttemptLimits;
use App\Security\AuthenticationEvents;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ProgressiveAccountThrottle
{
    /** @param Closure(Request):Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $email = $request->input('email');
        if (! is_string($email) || strlen($email) > 255 || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false) {
            return $next($request);
        }
        $action = $request->is('login') ? 'login' : 'reset';
        try {
            $seconds = app(AccountAttemptLimits::class)->admit($email, $action);
        } catch (Throwable) {
            abort(503, 'account_limit_unavailable');
        }
        if ($seconds > 0) {
            AuthenticationEvents::mark('throttled');
            $text = 'Te veel pogingen. Probeer opnieuw over '.(int) ceil($seconds / 60).' minuut/minuten.';

            return $request->expectsJson() ? response()->json(['message' => $text, 'retry_after' => $seconds], 429, ['Retry-After' => (string) $seconds]) : redirect()->back()->withErrors(['email' => $text])->withHeaders(['Retry-After' => (string) $seconds]);
        }
        $response = $next($request);
        if ($action === 'login') {
            $actor = Auth::guard(config('fortify.guard'))->user();
            $valid = $actor instanceof User && strcasecmp($actor->email, trim($email)) === 0;
            if (! $valid && $response instanceof RedirectResponse && $response->getTargetUrl() === route('two-factor.login') && $request->session()->has('login.id')) {
                $id = $request->session()->get('login.id');
                $candidate = is_int($id) || is_string($id) ? User::query()->where('id', $id)->first() : null;
                $valid = $candidate !== null && strcasecmp($candidate->email, trim($email)) === 0;
            }
            if ($valid) {
                try {
                    app(AccountAttemptLimits::class)->clear($email, 'login');
                } catch (Throwable) {
                    abort(503, 'account_limit_unavailable');
                }
            }
        }

        return $response;
    }
}
