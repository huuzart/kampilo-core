<?php

namespace App\Contacts;

use App\Models\CoreAccessToken;
use App\Models\User;
use App\Security\PrivilegedMfa;
use App\Tenancy\OrganisationAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use JsonException;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use stdClass;

/** Own tenant Contact completion; no directory, credential, role or account-link mutation. */
final class OwnContactProfile
{
    public function __construct(private MutationRecorder $recorder) {}

    /** @return array<string,mixed> */
    public function show(ExecutionContext $context): array
    {
        [$contact,$member] = $this->own($context, false);

        return $this->project($context, $contact, $member);
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function update(ExecutionContext $context, array $input, Request $request): array
    {
        return DB::transaction(function () use ($context, $input, $request): array {
            abort_unless(DB::table('organisations')->where('id', $context->organisationId)->where('status', 'active')->lockForUpdate()->first() !== null, 404);
            [$contact,$member] = $this->own($context, true);
            if ($context->credentialId !== null) {
                app(PrivilegedMfa::class)->requireCurrent($context, $request);
            } else {
                $confirmed = $request->hasSession() ? $request->session()->get('auth.password_confirmed_at') : null;
                abort_unless($request->user() instanceof User && $request->user()->id === $context->actorId && is_int($confirmed) && $confirmed <= now()->timestamp && $confirmed > now()->subSeconds(900)->timestamp, 423, 'password_confirmation_required');
            }
            Validator::make($input, ['membershipVersion' => ['required', 'integer:strict', 'min:1']])->validate();
            $validated = ContactInput::validate('update', array_diff_key($input, ['membershipVersion' => true]));
            $key = hash('sha256', $validated['idempotencyKey']);
            $hash = hash('sha256', json_encode([$contact->public_id, $input], JSON_THROW_ON_ERROR));
            $receipt = DB::table('identity_access_receipts')->where('organisation_id', $context->organisationId)->where('actor_id', $context->actorId)->where('operation', 'contacts.own-profile')->where('key_hash', $key)->first();
            if ($receipt !== null) {
                abort_unless(hash_equals($receipt->payload_hash, $hash), 409);

                return $this->project($context, $contact, $member);
            }
            abort_unless((int) $contact->version === (int) $validated['version'] && (int) $member->version === (int) $input['membershipVersion'], 412);
            $version = (int) $contact->version + 1;
            DB::table('contacts')->where('organisation_id', $context->organisationId)->where('id', $contact->id)->update([...ContactData::values($validated), 'version' => $version, 'updated_at' => now()]);
            app(CatalogProfiles::class)->writePrimaryFromLegacy($context->organisationId, (int) $contact->id);
            DB::table('memberships')->where('organisation_id', $context->organisationId)->where('id', $member->id)->increment('version', 1, ['first_name' => $validated['firstName'], 'last_name' => $validated['lastName'], 'email' => mb_strtolower(trim($validated['email'])), 'locale' => $validated['locale'], 'updated_at' => now()]);
            $pending = DB::table('contact_invitations')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->where('status', 'pending')->pluck('id')->all();
            DB::table('contact_invitations')->where('organisation_id', $context->organisationId)->whereIn('id', $pending)->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('contact_invitation_deliveries')->where('organisation_id', $context->organisationId)->whereIn('invitation_id', $pending)->update(['status' => 'suppressed', 'encrypted_url' => null, 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now()]);
            $this->recorder->record($context, 'core.contacts.own_profile.update', $contact->public_id, $version, ['contact_profile']);
            DB::table('identity_access_receipts')->insert(['organisation_id' => $context->organisationId, 'actor_id' => $context->actorId, 'operation' => 'contacts.own-profile', 'key_hash' => $key, 'payload_hash' => $hash, 'resource_public_id' => $contact->public_id, 'result_version' => $version, 'created_at' => now()]);
            [$fresh,$freshMember] = $this->own($context, true);

            return $this->project($context, $fresh, $freshMember);
        }, 3);
    }

    /** @return array{stdClass,stdClass} */
    private function own(ExecutionContext $context, bool $write): array
    {
        $actor = User::query()->whereKey($context->actorId)->when($write, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($actor !== null && $actor->hasConfirmedIdentity(), 401);
        app(OrganisationAccess::class)->resolve($actor, $context->organisationId);
        if ($context->credentialId !== null) {
            $permission = $write ? 'core.users.edit' : 'core.users.view';
            $token = CoreAccessToken::query()->whereKey($context->credentialId)->when($write, fn ($query) => $query->lockForUpdate())->first();
            abort_unless($token !== null && (int) $token->tokenable_id === $actor->id && $token->tokenable_type === $actor->getMorphClass() && $token->organisation_id === $context->organisationId && $token->expires_at !== null && $token->expires_at->isFuture(), 401);
            $client = DB::table('api_clients')->where('id', $token->api_client_id)->where('organisation_id', $context->organisationId)->where('user_id', $actor->id)->where('status', 'active')->when($write, fn ($query) => $query->lockForUpdate())->first();
            abort_unless($client !== null && (int) $client->account_auth_version === $actor->api_auth_version && $client->expires_at !== null && now()->lt($client->expires_at), 401);
            try {
                $scopes = json_decode($client->permissions, true, 16, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                abort(401);
            }
            abort_unless(is_array($token->abilities) && in_array($permission, $token->abilities, true) && is_array($scopes) && in_array($permission, $scopes, true), 403);
        }
        $member = DB::table('memberships')->where('organisation_id', $context->organisationId)->where('user_id', $actor->id)->where('status', 'active')->when($write, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($member !== null && $member->contact_id !== null, 404);
        $link = DB::table('contact_account_links')->where('organisation_id', $context->organisationId)->where('user_id', $actor->id)->where('contact_id', $member->contact_id)->where('status', 'active')->when($write, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($link !== null, 404);
        $contact = DB::table('contacts')->where('organisation_id', $context->organisationId)->where('id', $member->contact_id)->when($write, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($contact !== null, 404);
        app(CatalogProfiles::class)->requireUsablePerson($context->organisationId, (int) $contact->id);

        return [$contact, $member];
    }

    /** @return array<string,mixed> */
    private function project(ExecutionContext $context, stdClass $contact, stdClass $member): array
    {
        return ['organisation' => ['id' => $context->organisationId, 'name' => DB::table('organisations')->where('id', $context->organisationId)->value('name')], 'contact' => ContactData::project($contact), 'membershipVersion' => (int) $member->version, 'submitUrl' => ($context->credentialId === null ? '' : '/api/v1').'/organisations/'.$context->organisationId.'/contact-profile'];
    }
}
