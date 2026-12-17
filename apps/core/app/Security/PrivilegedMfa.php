<?php

namespace App\Security;

use App\Models\CoreAccessToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Kampilo\Contracts\ExecutionContext;

class PrivilegedMfa
{
    public const SESSION_KEY = 'core.privileged_mfa';

    private const DEFAULT_BROWSER_MINUTES = 15;

    private const DEV_BROWSER_MINUTES = 1440;

    // This digest binds framework-verified session evidence to the current TOTP
    // configuration. It does not verify TOTP or implement an authentication protocol.
    public function configuration(User $user): string
    {
        return hash('sha256', $user->getAuthPassword().'|'.$user->two_factor_secret.'|'.$user->two_factor_confirmed_at?->toISOString());
    }

    /** Current evidence for one sensitive application operation; no caller-supplied MFA boolean. */
    public function requireCurrent(ExecutionContext $context, ?Request $request = null): void
    {
        $actor = User::query()->find($context->actorId);
        abort_unless($actor !== null && $actor->hasConfirmedIdentity() && $actor->hasEnabledTwoFactorAuthentication(), 403, 'recent_mfa_required');
        if ($context->credentialId !== null) {
            $token = CoreAccessToken::query()->find($context->credentialId);
            abort_unless($token !== null && (int) $token->tokenable_id === $actor->id && $token->tokenable_type === $actor->getMorphClass() && $token->organisation_id === $context->organisationId && $token->expires_at !== null && $token->expires_at->isFuture(), 403, 'recent_mfa_required');
            $proof = DB::table('api_clients')->where('id', $token->api_client_id)->where('organisation_id', $context->organisationId)->where('user_id', $actor->id)->where('status', 'active')->first();
            abort_unless($proof !== null && (int) $proof->account_auth_version === $actor->api_auth_version && $proof->expires_at !== null && now()->lt($proof->expires_at) && $proof->mfa_verified_until !== null && now()->lt($proof->mfa_verified_until) && now()->addMinutes(15)->gte($proof->mfa_verified_until) && is_string($proof->mfa_configuration_digest) && hash_equals($this->configuration($actor), $proof->mfa_configuration_digest), 403, 'recent_mfa_required');

            return;
        }
        abort_unless($request !== null && $request->hasSession() && $request->user() instanceof User && $request->user()->id === $actor->id && $this->verified($request, $actor), 403, 'recent_mfa_required');
    }

    public function record(Request $request, User $user): void
    {
        if (! $request->hasSession() || ! $user->hasEnabledTwoFactorAuthentication()) {
            return;
        }

        $request->session()->put(self::SESSION_KEY, [
            'user_id' => $user->id,
            'configuration' => $this->configuration($user),
            'verified_at' => now()->timestamp,
        ]);
    }

    public function verified(Request $request, User $user): bool
    {
        $proof = $request->session()->get(self::SESSION_KEY);

        return $user->hasEnabledTwoFactorAuthentication()
            && is_array($proof)
            && ($proof['user_id'] ?? null) === $user->id
            && is_string($proof['configuration'] ?? null)
            && hash_equals($this->configuration($user), $proof['configuration'])
            && is_int($proof['verified_at'] ?? null)
            && $proof['verified_at'] <= now()->timestamp
            && $proof['verified_at'] > now()->subMinutes($this->browserMinutes($request))->timestamp;
    }

    /** Display hint only. Each write must still pass requireCurrent. */
    public function browserExpiry(Request $request, User $user): ?int
    {
        if (! $this->verified($request, $user)) {
            return null;
        }
        $proof = $request->session()->get(self::SESSION_KEY);

        return $proof['verified_at'] + 60 * $this->browserMinutes($request);
    }

    private function browserMinutes(Request $request): int
    {
        $origin = config('session.dev_mfa_origin');

        return config('control_onboarding.production') === false
            && config('control_onboarding.management') === 'control'
            && is_string($origin) && str_starts_with($origin, 'https://')
            && $origin === config('app.url')
            && $origin === config('control_onboarding.core_origin')
            && $origin === $request->getSchemeAndHttpHost()
            ? self::DEV_BROWSER_MINUTES
            : self::DEFAULT_BROWSER_MINUTES;
    }
}
