<?php

namespace App\Http\Controllers;

use App\Http\AppAccessLocation;
use App\Http\ProjectRoleConfirmation;
use App\Models\User;
use App\Security\AuthenticationEvents;
use App\Security\PrivilegedMfa;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

final class ConfirmPrivilegedMfaController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->hasConfirmedIdentity(), 403);
        $return = $this->returnPath($request->query('return_to'), $request);
        $projectRole = ProjectRoleConfirmation::allowed($return);
        if ($projectRole === null) {
            $request->session()->put('core.mfa_return', $return);
        }
        if (! $actor->hasEnabledTwoFactorAuthentication()) {
            return redirect('/settings/security')->with('status', 'recent-mfa-required');
        }

        return Inertia::render('auth/privileged-mfa-challenge', [
            'returnPath' => $return,
            'submitUrl' => route('core.mfa.store', $projectRole === null ? [] : ['return_to' => $projectRole], false),
        ]);
    }

    public function store(Request $request, TwoFactorAuthenticationProvider $provider): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->hasConfirmedIdentity(), 403);
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();
        abort_if(array_diff(array_keys($body), ['_token', 'code']) !== [], 422);
        $projectRoleReturn = $request->query('return_to');
        abort_if($projectRoleReturn !== null && ProjectRoleConfirmation::allowed($projectRoleReturn) === null, 422);
        $input = Validator::make($body, ['code' => ['required', 'string', 'regex:/^[0-9]{6}$/D']])->validate();
        $user = DB::transaction(function () use ($actor, $provider, $input): User {
            $current = User::query()->whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($current instanceof User && $current->hasConfirmedIdentity() && $current->hasEnabledTwoFactorAuthentication(), 403);
            $claim = 'core.mfa.used.'.hash_hmac('sha256', $current->id.'|'.app(PrivilegedMfa::class)->configuration($current).'|'.$input['code'], (string) config('app.key'));
            if (! Cache::add($claim, true, 120)) {
                throw $this->invalidCode();
            }
            try {
                $valid = $provider->verify(Fortify::currentEncrypter()->decrypt($current->two_factor_secret), $input['code']);
            } catch (DecryptException) {
                $valid = false;
            }
            if (! $valid) {
                throw $this->invalidCode();
            }

            return $current;
        });
        $return = $this->returnPath($projectRoleReturn ?? $request->session()->pull('core.mfa_return'), $request);
        $request->session()->regenerate(true);
        app(PrivilegedMfa::class)->record($request, $user);
        AuthenticationEvents::mark('success', $user);

        return redirect($return)->with('appAccessStatus', AppAccessLocation::allowed($return) === null ? null : 'confirm');
    }

    private function returnPath(mixed $value, Request $request): string
    {
        $scopedReturn = AppAccessLocation::allowed($value) ?? ProjectRoleConfirmation::allowed($value);
        if ($scopedReturn !== null) {
            $selected = $request->attributes->get('kampilo.host_organisation_id');

            return ! is_string($selected) || str_starts_with($scopedReturn, '/organisations/'.$selected.'/') ? $scopedReturn : '/settings/security';
        }
        if (! is_string($value) || preg_match('~\A/organisations/([a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12})/(?:domains|audit|contacts(?:/[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12})?)\z~D', $value, $match) !== 1) {
            return '/settings/security';
        }
        $selected = $request->attributes->get('kampilo.host_organisation_id');
        if (is_string($selected) && ! hash_equals($selected, $match[1])) {
            return '/settings/security';
        }

        // Only a relative known read route. Its normal membership and permission checks still apply.
        return $value;
    }

    private function invalidCode(): ValidationException
    {
        AuthenticationEvents::mark('failed');

        return ValidationException::withMessages(['code' => 'Deze code is ongeldig of al gebruikt. Probeer de volgende code uit je authenticator.']);
    }
}
