<?php

namespace App\Organisations;

use App\Licensing\VerifiedLicenses;
use Illuminate\Support\Facades\DB;

/** Historical commit evidence, never an instruction to restore rights or repeat a mutation. */
final class CommandReceipt
{
    /** @return array<string,mixed> */
    public function read(string $token, bool $includeWelcomeStatus = false): array
    {
        $document = app(VerifiedLicenses::class)->verifyForInstalledInstance($token);
        abort_unless($document['document_type'] === 'command_receipt_request', 422, 'protocol_document_type');

        return DB::transaction(function () use ($document, $token, $includeWelcomeStatus): array {
            DB::table('system_installations')->where('id', 1)->lockForUpdate()->first();
            abort_unless(app(VerifiedLicenses::class)->verifyForInstalledInstance($token) === $document, 403, 'protocol_context_changed');
            $receipt = DB::table('control_protocol_receipts')->where('id', $document['target_command_id'])
                ->where('instance_id', $document['instance_id'])->where('organisation_id', $document['organisation_id'])
                ->where('operation', 'provision_organisation_admin')->where('document_hash', $document['document_hash'])
                ->where('outcome', 'succeeded')->first();
            $status = $receipt === null ? null : DB::table('organisations')->where('id', $document['organisation_id'])->value('status');
            $confirmed = $receipt !== null && in_array($status, ['pending_license', 'active', 'license_blocked'], true);

            $result = ['request_id' => $document['command_id'], 'command_id' => $document['target_command_id'],
                'document_hash' => $document['document_hash'], 'instance_id' => $document['instance_id'],
                'organisation_id' => $document['organisation_id'], 'outcome' => $confirmed ? 'committed' : 'unknown',
                'status' => $confirmed ? ($status === 'license_blocked' ? 'revoked' : $status) : null];
            if ($includeWelcomeStatus) {
                $result['welcome_state'] = $confirmed ? $this->welcomeState($document['organisation_id']) : null;
            }

            return $result;
        });
    }

    private function welcomeState(string $organisationId): ?string
    {
        $invitation = DB::table('control_onboardings')->where('control_onboardings.organisation_id', $organisationId)
            ->leftJoin('identity_welcome_deliveries', 'identity_welcome_deliveries.activation_id', '=', 'control_onboardings.id')
            ->first(['control_onboardings.status as invitation_status', 'control_onboardings.accepted_at',
                'identity_welcome_deliveries.status as delivery_status']);
        if ($invitation?->invitation_status === 'accepted' && $invitation->accepted_at !== null) {
            return 'activated';
        }
        if ($invitation?->invitation_status !== 'pending') {
            return null;
        }

        return match ($invitation->delivery_status) {
            'queued', 'processing', 'failed', 'blocked', 'uncertain', 'suppressed' => $invitation->delivery_status,
            'fakeaccepted' => 'fake_accepted',
            'provideraccepted' => 'provider_accepted',
            default => null,
        };
    }
}
