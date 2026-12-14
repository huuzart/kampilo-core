<?php

namespace App\Identity;

use App\Concerns\PasswordValidationRules;
use App\Contacts\ContactMembershipBinder;
use App\Identity\Access\OriginalOwnerBootstrap;
use App\Licensing\VerifiedLicenses;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use stdClass;

final class AccountActivation
{
    use PasswordValidationRules;

    /** @return array<string,mixed> */
    public function preview(string $id, string $token, ?User $loggedIn = null): array
    {
        [$activation, $user] = $this->challenge($id, $token, false, $loggedIn);
        $organisation = $this->availableOrganisation((string) $activation->organisation_id);
        abort_unless($organisation !== null, 404);

        return ['activationId' => $id, 'token' => $token, 'organisation' => ['id' => $organisation->id, 'name' => $organisation->name], 'email' => $user->email, 'accountMode' => $user->hasConfirmedIdentity() ? 'existing' : $activation->account_mode, 'organisations' => $this->pendingOrganisations($user), 'passwordRules' => \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString()];
    }

    /** @param array<string,mixed> $input */
    public function accept(string $id, array $input, ?User $loggedIn): User
    {
        $token = $input['token'] ?? null;
        abort_unless(is_string($token) && strlen($token) <= 256, 422);
        [$initial, $initialUser] = $this->challenge($id, $token, false, $loggedIn);
        $new = $initial->account_mode === 'new' && ! $initialUser->hasConfirmedIdentity();
        if (! $new) {
            $this->requireExistingAccount($initialUser, $loggedIn);
        }
        abort_if(array_diff(array_keys($input), $new ? ['token', 'password', 'password_confirmation'] : ['token']) !== [], 422, 'activation_input_invalid');
        if ($new) {
            Validator::make($input, ['password' => $this->passwordRules()])->validate();
        } else {
            $this->requireExistingAccount($initialUser, $loggedIn);
        }

        return DB::transaction(function () use ($id, $token, $input, $new, $initialUser, $loggedIn): User {
            // Membership creation and the single-use broker challenge consume the same transaction.
            User::query()->whereKey($initialUser->id)->lockForUpdate()->firstOrFail();
            [$activation, $user] = $this->challenge($id, $token, true, $loggedIn);
            abort_if($new && $user->hasConfirmedIdentity(), 403, 'existing_account_login_required');
            $org = $this->availableOrganisation((string) $activation->organisation_id, true);
            abort_unless($org !== null, 404);
            $result = ! $new ? Password::PASSWORD_RESET : app(ActivationBroker::class)->broker()->reset(['email' => $user->email, 'token' => $token, 'password' => $input['password']], function ($account, $password): void {
                abort_unless($account instanceof User, 403);
                $account->forceFill(['password' => $password, 'identity_activated_at' => now(), 'identity_activation_method' => 'controlled_invitation', 'remember_token' => Str::random(60)])->save();
                event(new PasswordReset($account));
            });
            abort_unless($result === Password::PASSWORD_RESET, 422, 'activation_challenge_invalid');
            $pending = DB::table('control_onboardings')->where('user_id', $user->id)->where('email', $user->email)->where('status', 'pending')
                ->where('expires_at', '>', now())->orderBy('id')->limit(101)->lockForUpdate()->get();
            abort_if($pending->count() > 100, 409, 'identity_activation_batch_limit');
            foreach ($pending as $invitation) {
                if ($this->availableOrganisation((string) $invitation->organisation_id, true) === null) {
                    continue;
                }
                $changed = DB::table('memberships')->where('organisation_id', $invitation->organisation_id)->where('user_id', $user->id)->where('status', 'pending')
                    ->update(['status' => 'active', 'updated_at' => now()]);
                if ($invitation->id === $id) {
                    abort_unless($changed === 1, 409);
                }
                if ($changed !== 1) {
                    continue;
                }
                DB::table('control_onboardings')->where('id', $invitation->id)->update(['status' => 'accepted', 'accepted_at' => now(), 'updated_at' => now()]);
                app(ContactMembershipBinder::class)->afterControlAcceptance((string) $invitation->id);
                app(OriginalOwnerBootstrap::class)->initialize($user, (string) $invitation->organisation_id);
                DB::table('identity_welcome_deliveries')->where('activation_id', $invitation->id)->update(['encrypted_url' => null, 'status' => 'completed', 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now()]);
                app(MutationRecorder::class)->record(new ExecutionContext($user->id, (string) $invitation->organisation_id, (string) Str::uuid7()), 'core.identity.activate', (string) $invitation->id, 1, ['identity_status', 'membership_status']);
            }

            return $user->fresh() ?? $user;
        });
    }

    private function requireExistingAccount(User $expected, ?User $loggedIn): void
    {
        abort_unless($loggedIn !== null && $loggedIn->id === $expected->id && $loggedIn->hasConfirmedIdentity(), 403, 'existing_account_login_required');
    }

    private function availableOrganisation(string $id, bool $locked = false): ?stdClass
    {
        $query = DB::table('organisations')->where('id', $id)->whereIn('status', ['pending_license', 'active']);
        $organisation = ($locked ? $query->lockForUpdate() : $query)->first();
        if ($organisation === null || ! DB::table('control_organisation_profiles')->where('organisation_id', $id)->exists()) {
            return null;
        }
        $hasLicense = DB::table('verified_control_licenses')->where('organisation_id', $id)->exists();

        return ($hasLicense && ! app(VerifiedLicenses::class)->organisationAllowed($id)) || (! $hasLicense && $organisation->status !== 'pending_license') ? null : $organisation;
    }

    /** @return list<array{id:string,name:string}> */
    private function pendingOrganisations(User $user): array
    {
        $result = [];
        foreach (DB::table('control_onboardings')->where('user_id', $user->id)->where('email', $user->email)->where('status', 'pending')->where('expires_at', '>', now())->orderBy('id')->limit(100)->get() as $pending) {
            $organisation = $this->availableOrganisation((string) $pending->organisation_id);
            if ($organisation !== null && DB::table('memberships')->where('organisation_id', $organisation->id)->where('user_id', $user->id)->where('status', 'pending')->exists()) {
                $result[] = ['id' => (string) $organisation->id, 'name' => (string) $organisation->name];
            }
        }

        return $result;
    }

    /** @return array{stdClass,User} */
    private function challenge(string $id, string $token, bool $locked = false, ?User $loggedIn = null): array
    {
        $query = DB::table('control_onboardings')->where('id', $id)->where('status', 'pending')->where('expires_at', '>', now());
        $activation = ($locked ? $query->lockForUpdate() : $query)->first();
        $user = $activation === null ? null : User::query()->whereKey($activation->user_id)->first();
        abort_unless($activation !== null && $user !== null && hash_equals((string) $activation->email, $user->email) && (app(ActivationBroker::class)->broker()->tokenExists($user, $token) || ($loggedIn !== null && $loggedIn->id === $user->id && $user->hasConfirmedIdentity())), 404);

        return [$activation, $user];
    }
}
