<?php

namespace App\Domains;

use App\Security\PrivilegedMfa;
use App\Tenancy\TestTenantHosts;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use stdClass;

final class DomainRequests
{
    public function __construct(private Authorization $authorization, private MutationRecorder $recorder) {}

    public static function hostname(string $input): string
    {
        $hostname = strtolower($input);
        $labels = explode('.', $hostname);
        $supportedSuffix = in_array(end($labels), ['be', 'nl', 'fr', 'de', 'eu', 'com', 'net', 'org', 'lu'], true);
        if ($input !== trim($input) || count($labels) < 3 || ! $supportedSuffix || strlen($hostname) > 244 || filter_var($hostname, FILTER_VALIDATE_IP) !== false || ! preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D', $hostname) || self::reserved($hostname) || preg_match('/\.(?:localhost|local|internal|invalid|test|example)\z/D', $hostname)) {
            throw ValidationException::withMessages(['hostname' => 'Vul een eigen subdomein in, zoals portal.voorbeeld.be, zonder protocol, pad of wildcard. Ondersteunde zones: be, nl, fr, de, eu, com, net, org en lu. Hoofddomeinen en andere zones worden nog niet ondersteund.']);
        }

        return $hostname;
    }

    private static function reserved(string $host): bool
    {
        $reserved = [parse_url((string) config('app.url'), PHP_URL_HOST), parse_url((string) config('control_onboarding.origin'), PHP_URL_HOST), config('test_tenant_hosts.reserved')];
        foreach ($reserved as $suffix) {
            if (is_string($suffix) && $suffix !== '' && ($host === strtolower($suffix) || str_ends_with($host, '.'.strtolower($suffix)))) {
                return true;
            }
        }

        return false;
    }

    private function authorize(ExecutionContext $context): void
    {
        $this->authorization->require($context, 'core', 'core.domains.manage');
    }

    private function key(string $key): string
    {
        abort_unless(Str::isUuid($key), 422, 'domain_idempotency_invalid');

        return hash('sha256', $key);
    }

    private function createPayload(string $hostname): string
    {
        return hash('sha256', json_encode(['hostname' => $hostname], JSON_THROW_ON_ERROR));
    }

    private function rememberCreate(string $organisation, int $actor, string $hash, string $hostname, string $id, int $revision): void
    {
        if (DB::table('users')->where('id', $actor)->exists()) {
            DB::table('identity_access_receipts')->insertOrIgnore(['organisation_id' => $organisation, 'actor_id' => $actor, 'operation' => 'domains.create', 'key_hash' => $hash, 'payload_hash' => $this->createPayload($hostname), 'resource_public_id' => $id, 'result_version' => $revision, 'created_at' => now()]);
        }
    }

    private function mutablePending(stdClass $row): void
    {
        abort_unless(in_array($row->status, ['awaiting_dns', 'awaiting_hosting'], true) && $row->hosting_verified_at === null, 409, 'domain_state_conflict');
        abort_if(self::reserved((string) $row->hostname) || $row->hostname === strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)) || app(TestTenantHosts::class)->organisation((string) $row->hostname) !== null, 409, 'domain_standard_address_protected');
    }

    /** @return list<array<string,mixed>> */
    public function listing(ExecutionContext $context): array
    {
        $this->authorize($context);

        return array_values(DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->orderBy('created_at')->orderBy('id')->limit(20)->get()->map(fn (stdClass $row): array => $this->project($row, true))->all());
    }

    /** @return array<string,mixed> */
    public function create(ExecutionContext $context, string $hostname, string $key, ?Request $request = null): array
    {
        $this->authorize($context);
        $hostname = self::hostname($hostname);
        $hash = $this->key($key);
        try {
            return DB::transaction(function () use ($context, $hostname, $hash, $request): array {
                DB::table('organisations')->where('id', $context->organisationId)->lockForUpdate()->first();
                $this->authorize($context);
                app(PrivilegedMfa::class)->requireCurrent($context, $request);
                $receipt = DB::table('identity_access_receipts')->where('organisation_id', $context->organisationId)->where('actor_id', $context->actorId)->where('operation', 'domains.create')->where('key_hash', $hash)->first();
                if ($receipt !== null) {
                    abort_unless(hash_equals((string) $receipt->payload_hash, $this->createPayload($hostname)), 409, 'domain_idempotency_conflict');
                    $previous = DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->where('id', $receipt->resource_public_id)->first();
                    abort_unless($previous !== null && $previous->hostname === $hostname, 409, 'domain_idempotency_conflict');

                    return $this->project($previous, true);
                }
                $previous = DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->where('create_actor_id', $context->actorId)->where('create_key_hash', $hash)->first();
                if ($previous !== null) {
                    abort_unless($previous->hostname === $hostname, 409, 'domain_idempotency_conflict');

                    return $this->project($previous, true);
                }
                // Keep a hostname with its own tenant history; never transfer a removed name to another tenant.
                $existing = DB::table('tenant_domain_requests')->where('hostname', $hostname)->lockForUpdate()->first();
                if ($existing !== null) {
                    abort_unless($existing->organisation_id === $context->organisationId && $existing->status === 'cancelled' && $existing->hosting_verified_at === null, 409, 'domain_unavailable');
                    $this->rememberCreate($context->organisationId, (int) $existing->create_actor_id, (string) $existing->create_key_hash, $hostname, (string) $existing->id, 1);
                    $next = (int) $existing->revision + 1;
                    DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->where('id', $existing->id)->where('revision', $existing->revision)->update(['status' => 'awaiting_dns', 'revision' => $next, 'create_actor_id' => $context->actorId, 'create_key_hash' => $hash, 'challenge' => bin2hex(random_bytes(32)), 'challenge_expires_at' => now()->addDays(7), 'verification_requested_at' => null, 'verification_actor_id' => null, 'verification_key_hash' => null, 'verification_request_revision' => null, 'verification_attempted_at' => null, 'verification_error' => null, 'verification_lease' => null, 'verification_lease_until' => null, 'ownership_verified_at' => null, 'hosting_verified_at' => null, 'updated_at' => now()]);
                    $this->rememberCreate($context->organisationId, $context->actorId, $hash, $hostname, (string) $existing->id, $next);
                    $this->recorder->record($context, 'core.domains.reopened', (string) $existing->id, $next, ['status', 'challenge_expires_at']);
                    $fresh = DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->where('id', $existing->id)->first();
                    abort_unless($fresh !== null, 500);

                    return $this->project($fresh, true);
                }
                abort_if(DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->count() >= 20, 409, 'domain_capacity_reached');
                $id = (string) Str::uuid7();
                DB::table('tenant_domain_requests')->insert(['id' => $id, 'organisation_id' => $context->organisationId, 'hostname' => $hostname, 'status' => 'awaiting_dns', 'revision' => 1, 'create_actor_id' => $context->actorId, 'create_key_hash' => $hash, 'challenge' => bin2hex(random_bytes(32)), 'challenge_expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now()]);
                $this->rememberCreate($context->organisationId, $context->actorId, $hash, $hostname, $id, 1);
                $this->recorder->record($context, 'core.domains.requested', $id, 1, ['hostname', 'status']);
                $row = DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->where('id', $id)->first();
                abort_unless($row !== null, 500);

                return $this->project($row, true);
            }, 3);
        } catch (QueryException $error) {
            if (in_array((string) $error->getCode(), ['23000', '23505'], true)) {
                abort(409, 'domain_unavailable');
            }throw $error;
        }
    }

    /**
     * Durable intent only: no DNS resolver inside a web request.
     *
     * @return array<string,mixed>
     */
    public function requestVerification(ExecutionContext $context, string $id, int $revision, string $key, ?Request $request = null): array
    {
        $this->authorize($context);
        $hash = $this->key($key);

        return DB::transaction(function () use ($context, $id, $revision, $hash, $request): array {
            DB::table('organisations')->where('id', $context->organisationId)->lockForUpdate()->first();
            $this->authorize($context);
            app(PrivilegedMfa::class)->requireCurrent($context, $request);
            $row = DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->where('id', $id)->lockForUpdate()->first();
            abort_unless($row !== null, 404);
            if ($row->verification_key_hash === $hash && (int) $row->verification_actor_id === $context->actorId) {
                abort_unless((int) $row->verification_request_revision === $revision, 409, 'domain_idempotency_conflict');

                return $this->project($row, true);
            }
            abort_unless((int) $row->revision === $revision, 412, 'domain_version_conflict');
            abort_unless($row->status === 'awaiting_dns', 409, 'domain_state_conflict');
            $next = $revision + 1;
            $values = ['revision' => $next, 'verification_requested_at' => now(), 'verification_actor_id' => $context->actorId, 'verification_key_hash' => $hash, 'verification_request_revision' => $revision, 'verification_error' => null, 'updated_at' => now()];
            if (now()->gte((string) $row->challenge_expires_at)) {
                $values['challenge'] = bin2hex(random_bytes(32));
                $values['challenge_expires_at'] = now()->addDays(7);
                $values['verification_requested_at'] = null;
                $values['verification_key_hash'] = null;
                $values['verification_actor_id'] = null;
                $values['verification_request_revision'] = null;
            }
            DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->where('id', $id)->where('revision', $revision)->update($values);
            $this->recorder->record($context, 'core.domains.verification_requested', $id, $next, ['verification_requested_at', 'verification_error']);
            $fresh = DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->where('id', $id)->first();
            abort_unless($fresh !== null, 500);

            return $this->project($fresh, true);
        });
    }

    /** @return array<string,mixed> */
    public function withdraw(ExecutionContext $context, string $id, int $revision, string $key, ?Request $request = null): array
    {
        $this->authorize($context);
        $hash = $this->key($key);
        $payload = hash('sha256', json_encode(['id' => $id, 'revision' => $revision], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($context, $id, $revision, $hash, $payload, $request): array {
            DB::table('organisations')->where('id', $context->organisationId)->lockForUpdate()->first();
            $this->authorize($context);
            app(PrivilegedMfa::class)->requireCurrent($context, $request);
            $row = DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->where('id', $id)->lockForUpdate()->first();
            abort_unless($row !== null, 404);
            $receipt = DB::table('identity_access_receipts')->where('organisation_id', $context->organisationId)->where('actor_id', $context->actorId)->where('operation', 'domains.withdraw')->where('key_hash', $hash)->first();
            if ($receipt !== null) {
                abort_unless(hash_equals((string) $receipt->payload_hash, $payload), 409, 'domain_idempotency_conflict');
                abort_unless($row->status === 'cancelled' && (int) $row->revision === (int) $receipt->result_version, 409, 'domain_state_conflict');

                return $this->project($row, true);
            }
            abort_unless((int) $row->revision === $revision, 412, 'domain_version_conflict');
            $this->mutablePending($row);
            $this->rememberCreate($context->organisationId, (int) $row->create_actor_id, (string) $row->create_key_hash, (string) $row->hostname, $id, 1);
            $next = $revision + 1;
            DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->where('id', $id)->where('revision', $revision)->update(['status' => 'cancelled', 'revision' => $next, 'challenge' => bin2hex(random_bytes(32)), 'challenge_expires_at' => now(), 'verification_requested_at' => null, 'verification_actor_id' => null, 'verification_key_hash' => null, 'verification_request_revision' => null, 'verification_attempted_at' => null, 'verification_error' => null, 'verification_lease' => null, 'verification_lease_until' => null, 'ownership_verified_at' => null, 'hosting_verified_at' => null, 'updated_at' => now()]);
            $this->recorder->record($context, 'core.domains.withdrawn', $id, $next, ['status', 'verification_requested_at', 'ownership_verified_at', 'hosting_verified_at']);
            DB::table('identity_access_receipts')->insert(['organisation_id' => $context->organisationId, 'actor_id' => $context->actorId, 'operation' => 'domains.withdraw', 'key_hash' => $hash, 'payload_hash' => $payload, 'resource_public_id' => $id, 'result_version' => $next, 'created_at' => now()]);
            $fresh = DB::table('tenant_domain_requests')->where('organisation_id', $context->organisationId)->where('id', $id)->first();
            abort_unless($fresh !== null, 500);

            return $this->project($fresh, true);
        });
    }

    /**
     * Read-only installed-instance protocol projection; caller verifies signed authority.
     *
     * @return list<array<string,mixed>>
     */
    public function report(string $organisationId): array
    {
        return array_values(DB::table('tenant_domain_requests')->where('organisation_id', $organisationId)->orderBy('created_at')->orderBy('id')->limit(20)->get()->map(fn (stdClass $row): array => $this->project($row, false))->all());
    }

    /** @return array<string,mixed> */
    private function project(stdClass $row, bool $instructions): array
    {
        $result = ['id' => (string) $row->id, 'hostname' => (string) $row->hostname, 'revision' => (int) $row->revision, 'status' => (string) $row->status, 'ownershipVerified' => $row->ownership_verified_at !== null, 'hostingVerified' => $row->hosting_verified_at !== null, 'verificationRequested' => $row->verification_requested_at !== null, 'createdAt' => CarbonImmutable::parse($row->created_at)->toISOString(), 'updatedAt' => CarbonImmutable::parse($row->updated_at)->toISOString()];

        return $instructions ? [...$result, 'txt' => ['name' => '_kampilo.'.$row->hostname, 'value' => 'kampilo-verification='.$row->challenge], 'cname' => ['name' => (string) $row->hostname, 'value' => config('test_tenant_hosts.cname')], 'verificationRequested' => $row->verification_requested_at !== null, 'challengeExpiresAt' => CarbonImmutable::parse($row->challenge_expires_at)->toISOString(), 'controlStatus' => 'not_confirmed', 'verificationError' => $row->verification_error, 'verificationAttemptedAt' => $row->verification_attempted_at === null ? null : CarbonImmutable::parse($row->verification_attempted_at)->toISOString()] : $result;
    }
}
