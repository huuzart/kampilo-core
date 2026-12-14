<?php

namespace App\Contacts;

use App\Concerns\PasswordValidationRules;
use App\Identity\Access\AccessManagement;
use App\Identity\Access\OriginalOwnerBootstrap;
use App\Models\User;
use App\Security\AccessPolicy;
use App\Security\PrivilegedMfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use stdClass;

/**
 * Mailbox proof is separate from final account ownership and runtime membership authorization.
 */
final class ContactInvitations
{
    use PasswordValidationRules;

    public function __construct(private Authorization $authorization, private MutationRecorder $recorder) {}

    public function issue(ExecutionContext $context, stdClass $contact, string $email): void
    {
        $this->authorization->require($context, 'core', 'core.users.create');
        app(CatalogProfiles::class)->requireUsablePerson($context->organisationId, (int) $contact->id);
        $issuer = User::query()->findOrFail($context->actorId);
        abort_unless($issuer->hasConfirmedIdentity() && $issuer->hasEnabledTwoFactorAuthentication(), 403);
        abort_unless(ContactData::complete($contact), 409);
        $roles = app(ContactService::class)->roles($context, $contact);
        if ($roles->isNotEmpty()) {
            app(AccessManagement::class)->validateContactGroups($context, app(ContactService::class)->roleIds($roles));
        }
        abort_if(DB::table('contact_account_links')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->exists(), 409);
        abort_if(DB::table('contact_invitations')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->where('status', 'pending')->where('expires_at', '>', now())->exists(), 409, 'contact_invitation_pending');
        $id = (string) Str::uuid7();
        $expires = now()->addDay();
        DB::table('contact_invitations')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->where('status', 'pending')->update(['status' => 'superseded', 'updated_at' => now()]);
        DB::table('contact_invitations')->insert(['id' => $id, 'organisation_id' => $context->organisationId, 'contact_id' => $contact->id,
            'contact_version' => (int) $contact->version + 1, 'issuer_id' => $context->actorId, 'issuer_credential_id' => $context->credentialId,
            'issuer_auth_version' => $issuer->api_auth_version, 'issuer_mfa_digest' => app(PrivilegedMfa::class)->configuration($issuer),
            'email' => mb_strtolower(trim($email)), 'groups_hash' => $this->groupsHash($context, $contact), 'status' => 'pending', 'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now()]);
        $url = URL::temporarySignedRoute('contacts.activation.show', $expires, ['invitation' => $id]);
        DB::table('contact_invitation_deliveries')->insert(['organisation_id' => $context->organisationId, 'invitation_id' => $id, 'encrypted_url' => Crypt::encryptString($url), 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Pure recipient preview: no User model, recipient lookup, broker, credential write, or access activation.
     *
     * @return array<string,mixed>
     */
    public function preview(string $id, Request $request): array
    {
        $this->signed($id, $request);
        [$invitation, $contact, $organisation] = $this->previewState($id);

        return ['activationId' => $id, 'token' => '', 'organisation' => ['id' => $organisation->id, 'name' => $organisation->name],
            'email' => $invitation->email, 'contactLabel' => trim($contact->first_name.' '.$contact->last_name), 'accountMode' => 'new',
            'passwordRules' => Password::defaults()->toPasswordRulesString()];
    }

    /**
     * Read-only revalidation DTO for the separately managed, bounded mail outbox consumer.
     *
     * @return array{recipient:string,url:string,organisationName:string}
     */
    public function delivery(string $id, string $organisationId, string $url): array
    {
        $request = Request::create($url);
        $this->signed($id, $request);
        [$invitation, $contact, $organisation] = $this->previewState($id);
        abort_unless($invitation->organisation_id === $organisationId, 404);
        $this->currentIssuer($invitation, $contact);

        return ['recipient' => $invitation->email, 'url' => $url, 'organisationName' => $organisation->name];
    }

    /**
     * Final signed POST alone may register a new account or link an actually authenticated confirmed account.
     *
     * @param  array<string,mixed>  $input
     */
    public function accept(string $id, Request $request, array $input, ?User $loggedIn): User
    {
        $this->signed($id, $request);
        abort_unless(($input['token'] ?? '') === '', 422);
        abort_if(array_diff(array_keys($input), $loggedIn === null ? ['token', 'password', 'password_confirmation'] : ['token']) !== [], 422);
        if ($loggedIn === null) {
            Validator::make($input, ['password' => $this->passwordRules()])->validate();
        }
        [$initial] = $this->previewState($id);

        return DB::transaction(function () use ($id, $request, $input, $loggedIn, $initial): User {
            DB::table('organisations')->where('id', $initial->organisation_id)->lockForUpdate()->first();
            $this->signed($id, $request);
            [$invitation, $contact] = $this->previewState($id);
            $context = $this->currentIssuer($invitation, $contact);
            $user = $loggedIn === null ? null : User::query()->whereKey($loggedIn->id)->lockForUpdate()->first();
            if ($loggedIn !== null) {
                abort_unless($user !== null && $user->hasConfirmedIdentity() && hash_equals($invitation->email, mb_strtolower($user->email)), 403, 'existing_account_login_required');
            } else {
                // The mailbox signature has already been verified; existing accounts still require their own normal login/activation.
                abort_if(User::query()->where('email', $invitation->email)->exists(), 409, 'existing_account_login_required');
                $user = User::query()->create(['name' => trim($contact->first_name.' '.$contact->last_name), 'first_name' => $contact->first_name,
                    'email' => $invitation->email, 'password' => $input['password']]);
                $user->forceFill(['identity_activated_at' => now(), 'identity_activation_method' => 'controlled_invitation'])->save();
            }
            abort_if(DB::table('memberships')->where('organisation_id', $invitation->organisation_id)->where('user_id', $user->id)->exists(), 409, 'account_already_member');
            $roles = app(ContactService::class)->roles($context, $contact);
            $publicId = (string) Str::uuid7();
            DB::table('contact_account_links')->insert(['organisation_id' => $invitation->organisation_id, 'contact_id' => $contact->id, 'user_id' => $user->id,
                'status' => 'active', 'source' => 'accepted_contact_invitation', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $memberId = DB::table('memberships')->insertGetId(['organisation_id' => $invitation->organisation_id, 'user_id' => $user->id, 'contact_id' => $contact->id, 'public_id' => $publicId,
                'first_name' => $contact->first_name, 'last_name' => $contact->last_name, 'email' => $contact->email, 'locale' => $contact->locale, 'status' => 'active', 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($roles as $role) {
                DB::table('membership_roles')->insert(['organisation_id' => $invitation->organisation_id, 'membership_id' => $memberId, 'role_id' => $role->id]);
            }
            DB::table('contact_group_assignments')->where('organisation_id', $invitation->organisation_id)->where('contact_id', $contact->id)->delete();
            abort_unless(DB::table('contact_invitations')->where('id', $id)->where('status', 'pending')->update(['status' => 'accepted', 'accepted_user_id' => $user->id, 'accepted_at' => now(), 'updated_at' => now()]) === 1, 409);
            DB::table('contact_invitation_deliveries')->where('organisation_id', $invitation->organisation_id)->where('invitation_id', $id)->update(['status' => 'completed', 'encrypted_url' => null, 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now()]);
            DB::table('contacts')->where('organisation_id', $invitation->organisation_id)->where('id', $contact->id)->update(['version' => (int) $contact->version + 1, 'updated_at' => now()]);
            $this->recorder->record(new ExecutionContext($user->id, $invitation->organisation_id, (string) Str::uuid7()), 'core.contacts.account.accept', $contact->public_id, (int) $contact->version + 1, ['account_link', 'access_configuration']);

            return $user;
        }, 3);
    }

    private function signed(string $id, Request $request): void
    {
        abort_unless(Str::isUuid($id) && $request->getPathInfo() === parse_url(route('contacts.activation.show', ['invitation' => $id]), PHP_URL_PATH) && URL::hasValidSignature($request), 404);
    }

    /**
     * No User query: safe current tenant/contact/group/issuer-authority metadata only.
     *
     * @return array{stdClass,stdClass,stdClass}
     */
    private function previewState(string $id): array
    {
        $invitation = DB::table('contact_invitations')->where('id', $id)->where('status', 'pending')->where('expires_at', '>', now())->first();
        abort_unless($invitation !== null, 404);
        $organisation = DB::table('organisations')->where('id', $invitation->organisation_id)->where('status', 'active')->first();
        abort_unless($organisation !== null && app(AccessPolicy::class)->allows($invitation->organisation_id, 'core'), 404);
        $contact = DB::table('contacts')->where('organisation_id', $invitation->organisation_id)->where('id', $invitation->contact_id)->first();
        abort_unless($contact !== null && ContactData::complete($contact) && (int) $contact->version === (int) $invitation->contact_version, 404);
        app(CatalogProfiles::class)->requireUsablePerson($invitation->organisation_id, (int) $contact->id);
        abort_if(DB::table('contact_account_links')->where('organisation_id', $invitation->organisation_id)->where('contact_id', $contact->id)->exists(), 404);
        $context = new ExecutionContext((int) $invitation->issuer_id, $invitation->organisation_id, (string) Str::uuid7(), $invitation->issuer_credential_id === null ? null : (int) $invitation->issuer_credential_id);
        $member = DB::table('memberships')->where('organisation_id', $invitation->organisation_id)->where('user_id', $invitation->issuer_id)->where('status', 'active')->first();
        abort_unless($member !== null && $this->previewPermission($invitation->organisation_id, (int) $member->id, 'core.users.create'), 404);
        if (app(ContactService::class)->roles($context, $contact)->isNotEmpty()) {
            abort_unless($this->previewPermission($invitation->organisation_id, (int) $member->id, 'core.groups.edit'), 404);
        }
        abort_unless(hash_equals($invitation->groups_hash, $this->groupsHash($context, $contact)), 404);

        return [$invitation, $contact, $organisation];
    }

    /** Minimal signed preview only: current tenant grant/DENY/canonical-owner metadata, no User lookup or effective access publication. */
    private function previewPermission(string $organisationId, int $membershipId, string $permission): bool
    {
        if (! DB::table('permission_definitions')->where('permission_key', $permission)->where('app_key', 'core')->where('status', 'active')->exists()) {
            return false;
        }
        $effects = DB::table('membership_roles as assignment')->join('organisation_roles as role', fn ($j) => $j->on('role.organisation_id', '=', 'assignment.organisation_id')->on('role.id', '=', 'assignment.role_id'))
            ->join('role_permissions as grant', fn ($j) => $j->on('grant.organisation_id', '=', 'role.organisation_id')->on('grant.role_id', '=', 'role.id'))
            ->where('assignment.organisation_id', $organisationId)->where('assignment.membership_id', $membershipId)->where('role.status', 'active')->where('grant.permission', $permission)->pluck('grant.effect')->all();
        if (count(array_filter($effects, fn ($effect) => $effect !== 'ALLOW')) > 0) {
            return false;
        }
        if (in_array('ALLOW', $effects, true)) {
            return true;
        }

        return DB::table('memberships as member')->join('contact_account_links as link', fn ($j) => $j->on('link.organisation_id', '=', 'member.organisation_id')->on('link.user_id', '=', 'member.user_id')->on('link.contact_id', '=', 'member.contact_id'))
            ->join('membership_roles as assignment', fn ($j) => $j->on('assignment.organisation_id', '=', 'member.organisation_id')->on('assignment.membership_id', '=', 'member.id'))
            ->join('organisation_roles as role', fn ($j) => $j->on('role.organisation_id', '=', 'assignment.organisation_id')->on('role.id', '=', 'assignment.role_id'))
            ->join('identity_access_receipts as proof', fn ($j) => $j->on('proof.organisation_id', '=', 'role.organisation_id')->on('proof.resource_public_id', '=', 'role.public_id'))
            ->where('member.organisation_id', $organisationId)->where('member.id', $membershipId)->where('member.status', 'active')->where('link.status', 'active')
            ->where('role.status', 'active')->where('role.type', 'system')->where('role.is_protected', true)->where('role.system_type', 'tenant_super_admin')->where('proof.operation', OriginalOwnerBootstrap::CONSUMED)->exists();
    }

    private function currentIssuer(stdClass $invitation, stdClass $contact): ExecutionContext
    {
        $context = new ExecutionContext((int) $invitation->issuer_id, $invitation->organisation_id, (string) Str::uuid7(), $invitation->issuer_credential_id === null ? null : (int) $invitation->issuer_credential_id);
        $this->authorization->require($context, 'core', 'core.users.create');
        $issuer = User::query()->findOrFail($context->actorId);
        abort_unless($issuer->hasConfirmedIdentity() && $issuer->hasEnabledTwoFactorAuthentication() && (int) $invitation->issuer_auth_version === $issuer->api_auth_version
            && hash_equals($invitation->issuer_mfa_digest, app(PrivilegedMfa::class)->configuration($issuer)), 403);
        $roles = app(ContactService::class)->roles($context, $contact);
        if ($roles->isNotEmpty()) {
            app(AccessManagement::class)->validateContactGroups($context, app(ContactService::class)->roleIds($roles));
        }

        return $context;
    }

    private function groupsHash(ExecutionContext $context, stdClass $contact): string
    {
        $roles = app(ContactService::class)->roles($context, $contact);
        abort_if($roles->count() > 100, 409);
        $snapshots = [];
        foreach ($roles as $role) {
            $permissions = DB::table('role_permissions')->where('organisation_id', $context->organisationId)->where('role_id', $role->id)->orderBy('permission')->limit(1001)->get(['permission', 'effect']);
            abort_if($permissions->count() > 1000, 409);
            $snapshots[] = ['id' => $role->public_id, 'version' => (int) $role->version, 'status' => $role->status, 'permissions' => $permissions->map(fn ($p) => ['permission' => $p->permission, 'effect' => $p->effect])->all()];
        }

        return hash('sha256', json_encode($snapshots, JSON_THROW_ON_ERROR));
    }
}
