<?php

namespace App\Security;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;

final class AccountSecurityChanges
{
    /**
     * Serialize identity/MFA removal with tenant administrator changes. The callback
     * uses the locked, fresh account; no authentication effects happen on refusal.
     *
     * @template T
     *
     * @param  Closure(User): bool  $changesSecurity
     * @param  Closure(User): T  $change
     * @return T
     */
    public function preserveAdministrators(User $actor, string $errorField, Closure $changesSecurity, Closure $change): mixed
    {
        // Discover before the transaction so MySQL's read snapshot starts only
        // after the organisation locks have serialized competing changes.
        $organisations = DB::table('memberships')->where('user_id', $actor->id)->orderBy('organisation_id')->pluck('organisation_id')->all();

        return DB::transaction(function () use ($actor, $errorField, $changesSecurity, $change, $organisations): mixed {
            DB::table('organisations')->whereIn('id', $organisations)->orderBy('id')->lockForUpdate()->get();
            $fresh = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $memberships = DB::table('memberships')->where('user_id', $actor->id)->get();
            if (array_diff($memberships->pluck('organisation_id')->all(), $organisations) !== []) {
                throw ValidationException::withMessages([$errorField => 'Je organisatietoegang is intussen gewijzigd. Vernieuw de pagina en probeer opnieuw.']);
            }
            if (! $changesSecurity($fresh)) {
                return $change($fresh);
            }
            $administrators = app(TenantSuperAdmins::class);
            foreach ($memberships as $member) {
                if (! $fresh->hasConfirmedIdentity() || ! $fresh->hasEnabledTwoFactorAuthentication()
                    || TenantSuperAdmins::membershipSource($member->organisation_id, (int) $member->id) === null) {
                    continue;
                }
                $context = new ExecutionContext($fresh->id, $member->organisation_id, (string) Str::uuid7());
                foreach (['core.users.view', 'core.groups.edit', 'core.permissions.manage'] as $permission) {
                    if (! app(Authorization::class)->allows($context, 'core', $permission)) {
                        continue 2;
                    }
                }
                if (! $administrators->hasUsableSuperAdmin($member->organisation_id, (int) $member->id)) {
                    throw ValidationException::withMessages([$errorField => 'Deze wijziging is niet uitgevoerd: je bent de laatste bruikbare SuperAdmin van een organisatie. Wijs daar eerst een andere SuperAdmin met bevestigde identiteit en MFA aan.']);
                }
            }

            return $change($fresh);
        }, 3);
    }
}
