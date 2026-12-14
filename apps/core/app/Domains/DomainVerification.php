<?php

namespace App\Domains;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class DomainVerification
{
    public function __construct(private DomainTxtResolver $resolver, private Authorization $authorization, private MutationRecorder $recorder) {}

    /** @return array{status:string,processed:int} */
    public function runOne(): array
    {
        $candidate = DB::table('tenant_domain_requests')->where('status', 'awaiting_dns')->whereNotNull('verification_requested_at')->where(function ($q): void {
            $q->whereNull('verification_attempted_at')->orWhere('verification_attempted_at', '<=', now()->subMinutes(5));
        })->where(function ($q): void {
            $q->whereNull('verification_lease_until')->orWhere('verification_lease_until', '<=', now());
        })->orderByRaw('CASE WHEN verification_attempted_at IS NULL THEN 0 ELSE 1 END')->orderBy('verification_attempted_at')->orderBy('verification_requested_at')->orderBy('id')->first();
        if ($candidate === null) {
            return ['status' => 'idle', 'processed' => 0];
        }
        $claimed = DB::transaction(function () use ($candidate): ?array {
            DB::table('organisations')->where('id', $candidate->organisation_id)->lockForUpdate()->first();
            $row = DB::table('tenant_domain_requests')->where('id', $candidate->id)->where('organisation_id', $candidate->organisation_id)->lockForUpdate()->first();
            if ($row === null || $row->status !== 'awaiting_dns' || $row->verification_requested_at === null || ($row->verification_lease_until !== null && now()->lt((string) $row->verification_lease_until)) || ($row->verification_attempted_at !== null && now()->lt(CarbonImmutable::parse($row->verification_attempted_at)->addMinutes(5)))) {
                return null;
            }
            $context = new ExecutionContext((int) $row->verification_actor_id, (string) $row->organisation_id, (string) Str::uuid7());
            try {
                $this->authorization->require($context, 'core', 'core.domains.manage');
            } catch (HttpException) {
                $this->suppress($row, $context, 'access_revoked');

                return null;
            }
            if (now()->gte((string) $row->challenge_expires_at)) {
                $this->suppress($row, $context, 'challenge_expired');

                return null;
            }
            $lease = (string) Str::uuid7();
            DB::table('tenant_domain_requests')->where('id', $row->id)->update(['verification_lease' => $lease, 'verification_lease_until' => now()->addSeconds(15), 'verification_attempted_at' => now()]);

            return ['row' => $row, 'context' => $context, 'lease' => $lease];
        });
        if ($claimed === null) {
            return ['status' => 'suppressed', 'processed' => 0];
        }
        $answer = $this->resolver->resolve((string) $claimed['row']->hostname);

        return DB::transaction(function () use ($claimed, $answer): array {
            $context = $claimed['context'];
            DB::table('organisations')->where('id', $context->organisationId)->lockForUpdate()->first();
            $row = DB::table('tenant_domain_requests')->where('id', $claimed['row']->id)->where('organisation_id', $context->organisationId)->lockForUpdate()->first();
            if ($row === null || $row->status !== 'awaiting_dns' || $row->verification_lease !== $claimed['lease'] || $row->verification_lease_until === null || now()->gte((string) $row->verification_lease_until) || (int) $row->revision !== (int) $claimed['row']->revision || ! hash_equals((string) $row->challenge, (string) $claimed['row']->challenge)) {
                return ['status' => 'stale', 'processed' => 0];
            }
            $changes = ['verification_lease' => null, 'verification_lease_until' => null];
            try {
                $this->authorization->require($context, 'core', 'core.domains.manage');
            } catch (HttpException) {
                $this->suppress($row, $context, 'access_revoked');

                return ['status' => 'suppressed', 'processed' => 0];
            }
            if (now()->gte((string) $row->challenge_expires_at)) {
                $this->suppress($row, $context, 'challenge_expired');

                return ['status' => 'suppressed', 'processed' => 0];
            }
            $found = $answer['status'] === 'ok' && in_array('kampilo-verification='.$row->challenge, $answer['records'], true);
            $next = (int) $row->revision + 1;
            if ($found) {
                DB::table('tenant_domain_requests')->where('id', $row->id)->update([...$changes, 'status' => 'awaiting_hosting', 'revision' => $next, 'ownership_verified_at' => now(), 'verification_requested_at' => null, 'verification_error' => null, 'updated_at' => now()]);
                $this->recorder->record($context, 'core.domains.ownership_verified', (string) $row->id, $next, ['status', 'ownership_verified_at']);

                return ['status' => 'ownership_verified_hosting_pending', 'processed' => 1];
            }
            $code = in_array($answer['status'], ['dns_timeout', 'dns_unavailable', 'response_limit', 'resolver_unavailable'], true) ? $answer['status'] : 'txt_not_found';
            DB::table('tenant_domain_requests')->where('id', $row->id)->update([...$changes, 'verification_error' => $code, 'revision' => $next, 'updated_at' => now()]);
            $this->recorder->record($context, 'core.domains.verification_failed', (string) $row->id, $next, ['verification_error']);

            return ['status' => 'retry_wait', 'processed' => 1];
        });
    }

    private function suppress(\stdClass $row, ExecutionContext $context, string $reason): void
    {
        $next = (int) $row->revision + 1;
        DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->where('id', $row->id)->update(['verification_requested_at' => null, 'verification_error' => $reason, 'verification_lease' => null, 'verification_lease_until' => null, 'revision' => $next, 'updated_at' => now()]);
        $this->recorder->record($context, 'core.domains.verification_suppressed', (string) $row->id, $next, ['verification_requested_at', 'verification_error']);
    }
}
