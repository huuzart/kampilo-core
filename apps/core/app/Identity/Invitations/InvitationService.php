<?php

namespace App\Identity\Invitations;

use App\Identity\VerificationSmtp;
use App\Models\CoreAccessToken;
use App\Models\User;
use App\Tenancy\OrganisationAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\NotificationFake;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class InvitationService
{
    public function __construct(private Authorization $authorization, private OrganisationAccess $access, private MutationRecorder $mutations) {}

    /** @return array<string, mixed> */
    public function listing(ExecutionContext $context, ?string $cursor = null): array
    {
        $this->authorization->require($context, 'core', 'core.invitations.manage');
        abort_unless($cursor === null || Str::isUuid($cursor), 422);
        $query = DB::table('organisation_invitations')->where('organisation_id', $context->organisationId)->orderBy('id');
        if ($cursor !== null) {
            $query->where('id', '>', $cursor);
        }
        $rows = $query->limit(26)->get();
        $items = $rows->take(25)->map(fn (stdClass $invitation): array => $this->projection($invitation))->values()->all();
        $roles = DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->where('status', 'active')->orderBy('id')->limit(101)->get();
        abort_if($roles->count() > 100, 409);
        $delegable = [];
        foreach ($roles as $role) {
            if ($this->roleAllowed($context, (int) $role->id)) {
                $delegable[] = ['id' => (int) $role->id, 'name' => (string) $role->name];
            }
        }

        return [
            'invitations' => ['data' => $items, 'nextCursor' => $rows->count() > 25 ? (string) $rows[24]->id : null],
            'roles' => $delegable, 'canIssue' => count($delegable) > 0,
            'deliveryMode' => 'managed_email', 'newAccountActivation' => 'open',
        ];
    }

    /** @return array<string, mixed> */
    public function issue(ExecutionContext $context, string $email, int $roleId, int $expiresInHours, string $idempotencyKey): array
    {
        $email = mb_strtolower(trim($email));
        abort_unless(filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 254 && $expiresInHours >= 1 && $expiresInHours <= 168 && Str::isUuid($idempotencyKey), 422);
        $payloadHash = hash('sha256', json_encode([$email, $roleId, $expiresInHours], JSON_THROW_ON_ERROR));
        $keyHash = hash('sha256', $idempotencyKey);

        return DB::transaction(function () use ($context, $email, $roleId, $expiresInHours, $payloadHash, $keyHash): array {
            $this->lockOrganisation($context->organisationId);
            $this->assertIssuer($context, $roleId);
            $existing = DB::table('organisation_invitations')->where('organisation_id', $context->organisationId)->where('issuer_id', $context->actorId)->where('idempotency_key_hash', $keyHash)->first();
            if ($existing !== null) {
                abort_unless(hash_equals((string) $existing->payload_hash, $payloadHash), 409);

                return $this->projection($existing);
            }
            $id = (string) Str::uuid7();
            $expires = now()->addHours($expiresInHours);
            if ($context->credentialId !== null) {
                $token = CoreAccessToken::query()->findOrFail($context->credentialId);
                abort_unless($token->expires_at !== null, 401);
                $expires = $expires->min($token->expires_at);
            }
            $url = URL::temporarySignedRoute('invitations.accept', $expires, ['invitation' => $id]);
            DB::table('organisation_invitations')->insert([
                'id' => $id, 'organisation_id' => $context->organisationId, 'issuer_id' => $context->actorId,
                'issuer_credential_id' => $context->credentialId, 'role_id' => $roleId, 'email' => $email,
                'status' => 'pending', 'idempotency_key_hash' => $keyHash, 'payload_hash' => $payloadHash,
                'role_permissions_hash' => $this->permissionHash($context->organisationId, $roleId),
                'expires_at' => $expires, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('identity_invitation_deliveries')->insert([
                'organisation_id' => $context->organisationId, 'invitation_id' => $id,
                'encrypted_url' => Crypt::encryptString($url), 'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->mutations->record($context, 'core.invitations.issue', $id, 1, ['email', 'role_id', 'expires_at'], 'core.identity.invitation');

            return $this->projection($this->find($context->organisationId, $id));
        }, 3);
    }

    public function revoke(ExecutionContext $context, string $id): void
    {
        DB::transaction(function () use ($context, $id): void {
            $this->lockOrganisation($context->organisationId);
            $this->authorization->require($context, 'core', 'core.invitations.manage');
            $invitation = $this->find($context->organisationId, $id);
            if ($invitation->status === 'revoked') {
                return;
            }
            abort_unless($invitation->status === 'pending', 409);
            DB::table('organisation_invitations')->where('id', $id)->update(['status' => 'revoked', 'version' => (int) $invitation->version + 1, 'updated_at' => now()]);
            $this->suppressDelivery($context->organisationId, $id);
            $this->mutations->record($context, 'core.invitations.revoke', $id, (int) $invitation->version + 1, ['status'], 'core.identity.invitation');
        }, 3);
    }

    /** @return array<string, mixed> */
    public function preview(User $actor, string $id): array
    {
        $invitation = $this->forRecipient($actor, $id);
        $organisation = DB::table('organisations')->where('id', $invitation->organisation_id)->first();
        abort_unless($organisation !== null && $organisation->status === 'active', 404);
        $role = $this->assertIssuer($this->issuerContext($invitation), (int) $invitation->role_id);
        abort_unless(hash_equals((string) $invitation->role_permissions_hash, $this->permissionHash((string) $invitation->organisation_id, (int) $invitation->role_id)), 409);

        return [
            'id' => (string) $invitation->id,
            'organisation' => ['id' => (string) $organisation->id, 'name' => (string) $organisation->name],
            'role' => ['id' => (int) $role->id, 'name' => (string) $role->name],
            'expiresAt' => Carbon::parse((string) $invitation->expires_at)->toISOString(),
        ];
    }

    public function accept(User $actor, string $id, string $requestId): string
    {
        $initial = $this->forRecipient($actor, $id);

        return DB::transaction(function () use ($actor, $id, $requestId, $initial): string {
            $organisationId = (string) $initial->organisation_id;
            $this->lockOrganisation($organisationId);
            // Single-use check under the same organisation lock as issue/revoke.
            $invitation = $this->forRecipient($actor, $id);
            $this->assertIssuer($this->issuerContext($invitation), (int) $invitation->role_id);
            abort_unless(hash_equals((string) $invitation->role_permissions_hash, $this->permissionHash($organisationId, (int) $invitation->role_id)), 409);
            // Invitations do not silently restore a revoked membership or augment an existing role.
            abort_if(DB::table('memberships')->where('organisation_id', $organisationId)->where('user_id', $actor->id)->exists(), 409);
            $membership = DB::table('memberships')->insertGetId([
                'organisation_id' => $organisationId, 'user_id' => $actor->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('membership_roles')->insert(['organisation_id' => $organisationId, 'membership_id' => $membership, 'role_id' => (int) $invitation->role_id]);
            DB::table('organisation_invitations')->where('id', $id)->where('status', 'pending')->update([
                'status' => 'accepted', 'accepted_by' => $actor->id, 'accepted_at' => now(),
                'version' => (int) $invitation->version + 1, 'updated_at' => now(),
            ]);
            $this->suppressDelivery($organisationId, $id);
            $this->mutations->record(new ExecutionContext($actor->id, $organisationId, $requestId), 'core.invitations.accept', $id, (int) $invitation->version + 1, ['status', 'accepted_by'], 'core.identity.invitation');

            return $organisationId;
        }, 3);
    }

    /** @return array{processed: int, transport: string} */
    public function run(int $limit = 10): array
    {
        $fake = app()->environment(['local', 'testing']) && (Notification::getFacadeRoot() instanceof NotificationFake || config('mail.default') === 'array');
        abort_unless(($fake || app(VerificationSmtp::class)->configured()) && $limit >= 1 && $limit <= 10, 403);
        $processed = 0;
        $deadline = microtime(true) + 2;
        DB::table('identity_invitation_deliveries')->where('status', 'processing')->where('lease_until', '<=', now())->update(['status' => 'uncertain', 'encrypted_url' => null, 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now()]);
        $candidates = DB::table('identity_invitation_deliveries')->where('status', 'queued')->orderBy('invitation_id')->limit($limit)->get();
        foreach ($candidates as $candidate) {
            if (microtime(true) >= $deadline) {
                break;
            }
            $owner = (string) Str::uuid();
            $claimed = DB::table('identity_invitation_deliveries')->where('organisation_id', $candidate->organisation_id)->where('invitation_id', $candidate->invitation_id)->where('status', 'queued')->update([
                'status' => 'processing', 'lease_owner' => $owner, 'lease_until' => now()->addSeconds(5), 'attempted_at' => now(), 'updated_at' => now(),
            ]);
            if ($claimed !== 1) {
                continue;
            }
            $status = 'suppressed';
            try {
                $invitation = $this->find((string) $candidate->organisation_id, (string) $candidate->invitation_id);
                if ($invitation->status === 'pending' && now()->lt((string) $invitation->expires_at) && is_string($candidate->encrypted_url)) {
                    $this->assertIssuer($this->issuerContext($invitation), (int) $invitation->role_id);
                    abort_unless(hash_equals((string) $invitation->role_permissions_hash, $this->permissionHash((string) $invitation->organisation_id, (int) $invitation->role_id)), 409);
                    Notification::route('mail', (string) $invitation->email)->notifyNow(new InvitationMail(Crypt::decryptString($candidate->encrypted_url), (string) $invitation->email));
                    $status = $fake ? 'fakeaccepted' : 'provideraccepted';
                }
            } catch (HttpException) {
                $status = 'suppressed';
            } catch (Throwable) {
                // A failed/uncertain transport never rolls back the committed invitation.
                $status = $fake ? 'failed' : 'uncertain';
            }
            DB::table('identity_invitation_deliveries')->where('organisation_id', $candidate->organisation_id)->where('invitation_id', $candidate->invitation_id)->where('status', 'processing')->where('lease_owner', $owner)->where('lease_until', '>', now())->update([
                'status' => $status, 'encrypted_url' => null, 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now(),
            ]);
            $processed++;
        }

        return ['processed' => $processed, 'transport' => $fake ? 'local_fake_only' : 'managed_identity_invitation'];
    }

    private function lockOrganisation(string $organisationId): void
    {
        abort_unless(DB::table('organisations')->where('id', $organisationId)->where('status', 'active')->lockForUpdate()->first(['id']) !== null, 404);
    }

    private function issuerContext(stdClass $invitation): ExecutionContext
    {
        return new ExecutionContext((int) $invitation->issuer_id, (string) $invitation->organisation_id, (string) Str::uuid(), $invitation->issuer_credential_id === null ? null : (int) $invitation->issuer_credential_id);
    }

    private function assertIssuer(ExecutionContext $context, int $roleId): stdClass
    {
        $this->authorization->require($context, 'core', 'core.invitations.manage');
        $actor = User::query()->find($context->actorId);
        abort_unless($actor !== null && $actor->hasEnabledTwoFactorAuthentication(), 403);
        $role = DB::table('organisation_roles')->where('organisation_id', $context->organisationId)->where('id', $roleId)->where('status', 'active')->first();
        abort_unless($role !== null, 404);
        abort_unless($this->roleAllowed($context, $roleId), 403);

        return $role;
    }

    private function roleAllowed(ExecutionContext $context, int $roleId): bool
    {
        $actor = User::query()->find($context->actorId);
        if ($actor === null || ! $this->authorization->allows($context, 'core', 'core.invitations.manage')) {
            return false;
        }
        $current = $this->access->resolve($actor, $context->organisationId);
        $permissions = DB::table('role_permissions')->where('organisation_id', $context->organisationId)->where('role_id', $roleId)->orderBy('permission')->limit(201)->pluck('permission');
        if ($permissions->count() > 200) {
            return false;
        }
        $ceiling = DB::table('delegation_limits')->where('organisation_id', $context->organisationId)->where('user_id', $context->actorId)->orderBy('permission')->limit(1001)->pluck('permission')->all();
        if (count($ceiling) > 1000) {
            return false;
        }
        foreach ($permissions as $permission) {
            if (! is_string($permission) || ! $current->allows($permission) || ! in_array($permission, $ceiling, true)
                || ! $this->authorization->allows($context, 'core', $permission)) {
                return false;
            }
        }

        return true;
    }

    private function permissionHash(string $organisationId, int $roleId): string
    {
        $permissions = DB::table('role_permissions')->where('organisation_id', $organisationId)->where('role_id', $roleId)->orderBy('permission')->limit(201)->pluck('permission')->all();

        return hash('sha256', json_encode($permissions, JSON_THROW_ON_ERROR));
    }

    private function find(string $organisationId, string $id): stdClass
    {
        $invitation = DB::table('organisation_invitations')->where('organisation_id', $organisationId)->where('id', $id)->first();
        abort_unless($invitation !== null, 404);

        return $invitation;
    }

    private function forRecipient(User $actor, string $id): stdClass
    {
        $fresh = User::query()->find($actor->id);
        $invitation = DB::table('organisation_invitations')->where('id', $id)->where('status', 'pending')->first();
        abort_unless($fresh !== null && $fresh->hasConfirmedIdentity() && $invitation !== null
            && now()->lt((string) $invitation->expires_at) && hash_equals((string) $invitation->email, mb_strtolower(trim($fresh->email))), 404);

        return $invitation;
    }

    private function suppressDelivery(string $organisationId, string $id): void
    {
        DB::table('identity_invitation_deliveries')->where('organisation_id', $organisationId)->where('invitation_id', $id)->whereIn('status', ['queued', 'processing'])->update([
            'status' => 'suppressed', 'encrypted_url' => null, 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function projection(stdClass $invitation): array
    {
        $role = DB::table('organisation_roles')->where('organisation_id', $invitation->organisation_id)->where('id', $invitation->role_id)->first();
        abort_unless($role !== null, 404);

        return [
            'id' => (string) $invitation->id, 'email' => (string) $invitation->email,
            'role' => ['id' => (int) $role->id, 'name' => (string) $role->name],
            'status' => $invitation->status === 'pending' && now()->gte((string) $invitation->expires_at) ? 'expired' : (string) $invitation->status,
            'expiresAt' => Carbon::parse((string) $invitation->expires_at)->toISOString(), 'createdAt' => Carbon::parse((string) $invitation->created_at)->toISOString(),
        ];
    }
}
