<?php

namespace App\Identity;

use App\Licensing\VerifiedLicenses;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;

final class WelcomeResend
{
    /** @return array<string,mixed> */
    public function request(string $signed): array
    {
        $document = app(VerifiedLicenses::class)->verifyForInstalledInstance($signed);
        abort_unless($document['document_type'] === 'resend_welcome', 422, 'protocol_document_type');

        return DB::transaction(function () use ($document, $signed): array {
            $instance = DB::table('system_installations')->where('id', 1)->where('state', 'installed')->lockForUpdate()->first();
            abort_unless($instance !== null && $instance->instance_id === $document['instance_id'], 403);
            abort_unless(app(VerifiedLicenses::class)->verifyForInstalledInstance($signed) === $document, 403);
            $org = DB::table('organisations')->where('id', $document['organisation_id'])->where('status', 'active')->lockForUpdate()->first();
            abort_unless($org !== null && app(VerifiedLicenses::class)->organisationAllowed($document['organisation_id']), 409, 'welcome_license_unavailable');
            $licence = DB::table('verified_control_licenses')->where('organisation_id', $document['organisation_id'])->first();
            abort_unless($licence !== null && app(VerifiedLicenses::class)->verifyForInstalledInstance($licence->signed_document)['expires_at'] > now()->timestamp, 409, 'welcome_license_expired');
            $activation = DB::table('control_onboardings')->where('organisation_id', $document['organisation_id'])->first();
            abort_unless($activation !== null, 404);
            $user = User::query()->whereKey($activation->user_id)->lockForUpdate()->first();
            abort_unless($user !== null && hash_equals((string) $activation->email, $user->email) && hash_equals($user->email, $document['expected_admin_email']), 409, 'welcome_identity_changed');
            $previous = DB::table('control_protocol_receipts')->where('id', $document['command_id'])->first();
            if ($previous !== null) {
                abort_unless($previous->operation === 'resend_welcome' && hash_equals((string) $previous->document_hash, hash('sha256', $signed)), 409, 'protocol_replay_conflict');

                return $this->receipt($document['organisation_id'], true);
            }
            abort_unless($activation->status === 'pending' && DB::table('memberships')->where('organisation_id', $document['organisation_id'])->where('user_id', $user->id)->where('status', 'pending')->exists(), 409, 'welcome_already_activated');
            abort_if(DB::table('control_protocol_receipts')->where('organisation_id', $document['organisation_id'])->where('operation', 'resend_welcome')->where('created_at', '>', now()->subMinute())->exists(), 429, 'welcome_resend_limited');
            $pending = DB::table('control_onboardings')->where('user_id', $user->id)->where('email', $user->email)->where('status', 'pending')->orderBy('id')->limit(101)->lockForUpdate()->get();
            abort_if($pending->count() > 100, 409, 'identity_activation_batch_limit');
            $deliveries = DB::table('identity_welcome_deliveries')->whereIn('activation_id', $pending->pluck('id'))->lockForUpdate()->get();
            abort_if($deliveries->contains(fn ($row): bool => $row->status === 'processing'), 409, 'welcome_delivery_busy');
            // The framework broker is email-scoped. Rotate all pending encrypted links coherently;
            // only the explicitly selected organisation receives a new delivery.
            $token = app(ActivationBroker::class)->broker()->createToken($user);
            foreach ($pending as $invitation) {
                DB::table('identity_welcome_deliveries')->where('activation_id', $invitation->id)->update(['encrypted_url' => Crypt::encryptString(route('welcome.show', ['activation' => $invitation->id, 'token' => $token])), 'updated_at' => now()]);
            }
            DB::table('control_onboardings')->where('id', $activation->id)->update(['account_mode' => $user->hasConfirmedIdentity() ? 'existing' : 'new', 'expires_at' => now()->addDay(), 'updated_at' => now()]);
            abort_unless(DB::table('identity_welcome_deliveries')->where('activation_id', $activation->id)->update(['status' => 'queued', 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now()]) === 1, 409);
            DB::table('control_protocol_receipts')->insert(['id' => $document['command_id'], 'instance_id' => $document['instance_id'], 'organisation_id' => $document['organisation_id'], 'operation' => 'resend_welcome', 'document_hash' => hash('sha256', $signed), 'key_id' => config('control_licenses.key_id'), 'outcome' => 'succeeded', 'created_at' => now()]);
            app(MutationRecorder::class)->record(new ExecutionContext($user->id, $document['organisation_id'], $document['command_id']), 'core.identity.welcome_resend', (string) $activation->id, 1, ['activation_challenge', 'delivery_status']);

            return $this->receipt($document['organisation_id'], false);
        });
    }

    /** @return array<string,mixed> */
    private function receipt(string $organisation, bool $replayed): array
    {
        return ['organisation_id' => $organisation, 'status' => 'active', 'replayed' => $replayed, 'welcome_state' => 'queued'];
    }
}
