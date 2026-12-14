<?php

namespace App\Identity\Access;

use App\Concerns\PasswordValidationRules;
use App\Contacts\CatalogProfiles;
use App\Contacts\ContactMembershipBinder;
use App\Identity\ActivationBroker;
use App\Identity\WelcomeSmtp;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\NotificationFake;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class EmployeeInvitations
{
    use PasswordValidationRules;

    public function __construct(private Authorization $authorization, private MutationRecorder $recorder) {}

    public function issue(ExecutionContext $c, stdClass $member): void
    {
        $this->authorization->require($c, 'core', 'core.users.create');
        abort_unless(in_array($member->status, ['pending', 'invited'], true), 409, 'employee_not_invited');
        if ($member->contact_id !== null) {
            app(CatalogProfiles::class)->requireUsablePerson($c->organisationId, (int) $member->contact_id);
        }
        $user = User::query()->whereKey($member->user_id)->lockForUpdate()->firstOrFail();
        $pending = DB::table('employee_activations')->where('user_id', $user->id)->where('status', 'pending')->where('expires_at', '>', now())->orderBy('id')->limit(101)->get();
        abort_if($pending->count() > 100, 409);
        $token = null;
        foreach ($pending as $p) {
            $encrypted = DB::table('employee_invitation_deliveries')->where('activation_id', $p->id)->value('encrypted_url');
            if (is_string($encrypted)) {
                parse_str((string) parse_url(Crypt::decryptString($encrypted), PHP_URL_QUERY), $q);
                if (is_string($q['token'] ?? null) && app(ActivationBroker::class)->broker()->tokenExists($user, $q['token'])) {
                    $token = $q['token'];
                    break;
                }
            }
        }
        $control = DB::table('control_onboardings')->where('user_id', $user->id)->where('status', 'pending')->where('expires_at', '>', now())->limit(101)->get();
        abort_if($control->count() > 100, 409);
        if ($token === null) {
            foreach ($control as $p) {
                $encrypted = DB::table('identity_welcome_deliveries')->where('activation_id', $p->id)->value('encrypted_url');
                if (is_string($encrypted)) {
                    parse_str((string) parse_url(Crypt::decryptString($encrypted), PHP_URL_QUERY), $q);
                    if (is_string($q['token'] ?? null) && app(ActivationBroker::class)->broker()->tokenExists($user, $q['token'])) {
                        $token = $q['token'];
                        break;
                    }
                }
            }
        }
        abort_if($token === null && ! $user->hasConfirmedIdentity() && ($pending->isNotEmpty() || $control->isNotEmpty()), 409, 'existing_activation_requires_recovery');
        $token ??= app(ActivationBroker::class)->broker()->createToken($user);
        DB::table('employee_activations')->where('organisation_id', $c->organisationId)->where('membership_id', $member->id)->where('status', 'pending')->update(['status' => 'superseded', 'updated_at' => now()]);
        $id = (string) Str::uuid7();
        DB::table('employee_activations')->insert(['id' => $id, 'organisation_id' => $c->organisationId, 'membership_id' => $member->id, 'user_id' => $user->id, 'issuer_id' => $c->actorId, 'issuer_credential_id' => $c->credentialId, 'email' => $user->email, 'account_mode' => $user->hasConfirmedIdentity() ? 'existing' : 'new', 'status' => 'pending', 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
        $url = URL::temporarySignedRoute('access.activation.show', now()->addDay(), ['activation' => $id, 'token' => $token]);
        DB::table('employee_invitation_deliveries')->insert(['activation_id' => $id, 'organisation_id' => $c->organisationId, 'encrypted_url' => Crypt::encryptString($url), 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string,mixed> */
    public function preview(string $id, string $token, ?User $loggedIn = null): array
    {
        [$p,$u] = $this->challenge($id, $token, $loggedIn);
        $org = DB::table('organisations')->where('id', $p->organisation_id)->first();
        $this->issuer($p);

        return ['activationId' => $id, 'token' => $token, 'organisation' => ['id' => $org->id, 'name' => $org->name], 'email' => $u->email, 'accountMode' => $u->hasConfirmedIdentity() ? 'existing' : 'new', 'organisations' => [['id' => $org->id, 'name' => $org->name]], 'passwordRules' => \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString()];
    }

    /** @param array<string,mixed> $input */
    public function accept(string $id, array $input, ?User $loggedIn): User
    {
        $token = $input['token'] ?? null;
        abort_unless(is_string($token) && strlen($token) <= 256, 422);
        [$initial,$user] = $this->challenge($id, $token, $loggedIn);
        $new = ! $user->hasConfirmedIdentity();
        abort_if(array_diff(array_keys($input), $new ? ['token', 'password', 'password_confirmation'] : ['token']) !== [], 422);
        if ($new) {
            Validator::make($input, ['password' => $this->passwordRules()])->validate();
        } else {
            abort_unless($loggedIn !== null && $loggedIn->id === $user->id, 403, 'existing_account_login_required');
        }

        return DB::transaction(function () use ($id, $token, $input, $initial, $user, $new, $loggedIn): User {
            DB::table('organisations')->where('id', $initial->organisation_id)->lockForUpdate()->first();
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            [$p,$fresh] = $this->challenge($id, $token, $loggedIn);
            $this->issuer($p);
            abort_unless($new === ! $fresh->hasConfirmedIdentity(), 409);
            $m = DB::table('memberships')->where('organisation_id', $p->organisation_id)->where('id', $p->membership_id)->whereIn('status', ['pending', 'invited'])->first();
            abort_unless($m !== null, 409);
            if ($m->contact_id !== null) {
                app(CatalogProfiles::class)->requireUsablePerson($p->organisation_id, (int) $m->contact_id);
            }
            $result = ! $new ? Password::PASSWORD_RESET : app(ActivationBroker::class)->broker()->reset(['email' => $fresh->email, 'token' => $token, 'password' => $input['password']], function ($account, $password): void {
                abort_unless($account instanceof User, 403);
                $account->forceFill(['password' => $password, 'identity_activated_at' => now(), 'identity_activation_method' => 'controlled_invitation', 'remember_token' => Str::random(60)])->save();
            });
            abort_unless($result === Password::PASSWORD_RESET, 422);
            DB::table('memberships')->where('id', $m->id)->update(['status' => 'active', 'version' => (int) $m->version + 1, 'updated_at' => now()]);
            DB::table('employee_activations')->where('id', $id)->update(['status' => 'accepted', 'accepted_at' => now(), 'updated_at' => now()]);
            app(ContactMembershipBinder::class)->afterEmployeeAcceptance($id);
            DB::table('employee_invitation_deliveries')->where('activation_id', $id)->update(['status' => 'completed', 'encrypted_url' => null, 'updated_at' => now()]);
            $this->recorder->record(new ExecutionContext($fresh->id, (string) $p->organisation_id, (string) Str::uuid7()), 'core.access.employee.activate', (string) $m->public_id, (int) $m->version + 1, ['status']);

            return $fresh->fresh() ?? $fresh;
        }, 3);
    }

    /** @return array{processed:int,transport:string} */
    public function run(int $limit = 10): array
    {
        $fake = app()->environment(['local', 'testing']) && (Notification::getFacadeRoot() instanceof NotificationFake || config('mail.default') === 'array');
        abort_unless($fake || app(WelcomeSmtp::class)->configured(), 403);
        abort_unless($limit >= 1 && $limit <= 10, 422);
        $count = 0;
        $deadline = microtime(true) + 10;
        DB::table('employee_invitation_deliveries')->where('status', 'processing')->where('lease_until', '<=', now())->update(['status' => 'uncertain', 'encrypted_url' => null, 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now()]);
        $tenantActivity = DB::table('employee_invitation_deliveries')->select('organisation_id')->selectRaw('MAX(attempted_at) as last_attempt')->groupBy('organisation_id');
        $queued = DB::table('employee_invitation_deliveries as d')->leftJoinSub($tenantActivity, 'activity', fn ($join) => $join->on('activity.organisation_id', '=', 'd.organisation_id'))->where('d.status', 'queued')->whereIn('d.activation_id', DB::table('employee_invitation_deliveries')->where('status', 'queued')->selectRaw('MIN(activation_id)')->groupBy('organisation_id'))->orderBy('activity.last_attempt')->orderBy('d.created_at')->orderBy('d.activation_id')->limit($limit)->get(['d.*']);
        foreach ($queued as $row) {
            if (microtime(true) >= $deadline) {
                break;
            }$owner = (string) Str::uuid7();
            if (DB::table('employee_invitation_deliveries')->where('activation_id', $row->activation_id)->where('status', 'queued')->update(['status' => 'processing', 'lease_owner' => $owner, 'lease_until' => now()->addSeconds(15), 'attempted_at' => now(), 'updated_at' => now()]) !== 1) {
                continue;
            }$state = 'suppressed';
            try {
                if (is_string($row->encrypted_url)) {
                    $url = Crypt::decryptString($row->encrypted_url);
                    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
                    abort_unless(is_string($q['token'] ?? null), 404);
                    abort_unless(URL::hasValidSignature(Request::create($url)), 404);
                    $activation = DB::table('employee_activations')->where('id', $row->activation_id)->first();
                    $current = $activation === null ? null : User::query()->whereKey($activation->user_id)->first();
                    [$p,$u] = $this->challenge($row->activation_id, $q['token'], $current);
                    $this->issuer($p);
                    $org = DB::table('organisations')->where('id', $p->organisation_id)->first();
                    Notification::route('mail', $u->email)->notifyNow(new EmployeeInvitationMail($url, $org->name, $u->email));
                    $state = $fake ? 'fakeaccepted' : 'provideraccepted';
                }
            } catch (HttpException) {
                $state = 'suppressed';
            } catch (Throwable) {
                $state = 'uncertain';
            }DB::table('employee_invitation_deliveries')->where('activation_id', $row->activation_id)->where('lease_owner', $owner)->where('lease_until', '>', now())->update(['status' => $state, 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now()]);
            $count++;
        }

        return ['processed' => $count, 'transport' => $fake ? 'local_fake_only' : 'control_managed_welcome'];
    }

    /** @return array{stdClass,User} */
    private function challenge(string $id, string $token, ?User $loggedIn = null): array
    {
        $p = DB::table('employee_activations')->where('id', $id)->where('status', 'pending')->where('expires_at', '>', now())->first();
        $u = $p === null ? null : User::query()->whereKey($p->user_id)->first();
        abort_unless($p !== null && $u !== null && hash_equals($p->email, $u->email) && (app(ActivationBroker::class)->broker()->tokenExists($u, $token) || ($loggedIn !== null && $loggedIn->id === $u->id && $u->hasConfirmedIdentity())), 404);
        $member = DB::table('memberships')->where('organisation_id', $p->organisation_id)->where('id', $p->membership_id)->where('user_id', $u->id)->whereIn('status', ['pending', 'invited'])->first();
        abort_unless($member !== null, 404);
        if ($member->contact_id !== null) {
            app(CatalogProfiles::class)->requireUsablePerson($p->organisation_id, (int) $member->contact_id);
        }

        return [$p, $u];
    }

    private function issuer(stdClass $p): void
    {
        $c = new ExecutionContext((int) $p->issuer_id, (string) $p->organisation_id, (string) Str::uuid7(), $p->issuer_credential_id === null ? null : (int) $p->issuer_credential_id);
        $this->authorization->require($c, 'core', 'core.users.create');
        abort_unless(User::query()->whereKey($c->actorId)->firstOrFail()->hasEnabledTwoFactorAuthentication(), 403);
        app(AccessManagement::class)->validateInvitationGroups($c, (int) $p->membership_id);
    }
}
