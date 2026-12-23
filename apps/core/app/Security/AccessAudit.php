<?php

namespace App\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\ExecutionContext;
use LogicException;

/**
 * HTTP outcomes and committed mutations are different facts. A response never proves
 * that content was read, downloaded, printed, or that a command modified a record.
 */
final class AccessAudit
{
    public static function enabled(): bool
    {
        return config('access_audit.enabled') === true;
    }

    public static function canReview(ExecutionContext $context): bool
    {
        if (! self::enabled() || $context->credentialId !== null) {
            return false;
        }
        $member = DB::table('memberships')->where('organisation_id', $context->organisationId)
            ->where('user_id', $context->actorId)->where('status', 'active')->value('id');

        return $member !== null
            && TenantSuperAdmins::membershipSource($context->organisationId, (int) $member) !== null
            && app(CurrentAuthorization::class)->allows($context, 'core', 'core.audit.view');
    }

    public static function unavailable(): void
    {
        // A separate watchdog observes this marker. Do not copy exception details into logs.
        try {
            @touch(storage_path('framework/kampilo-audit-unavailable'));
            error_log('KAMPILO_ACCESS_AUDIT_UNAVAILABLE');
        } catch (\Throwable) {
            // A read-only filesystem must never change the underlying failure response.
        }
    }

    /** Called only by the transaction-bound mutation recorder. */
    public static function mutation(string $id, ExecutionContext $context, string $operation, string $object): void
    {
        $request = request();
        $channel = match (true) {
            $context->credentialId !== null => 'api',
            $request->route() === null => 'job',
            $request->is('api/*') => 'api',
            default => 'web',
        };
        $current = $request->attributes->get('kampilo.context');
        $client = $current instanceof ExecutionContext && $current->requestId === $context->requestId
            ? $request->attributes->get('kampilo.api_client') : null;
        self::write($id, $context->organisationId, $context->actorId, $context->requestId, $channel,
            'mutation', $operation, 'committed', $client, $object);
    }

    public static function response(Request $request, string $kind, string $operation, string $outcome, ?string $object): void
    {
        $context = $request->attributes->get('kampilo.context');
        $context = $context instanceof ExecutionContext ? $context : null;
        // A pre-context denial must never inherit the organisation claimed in the URL.
        $actor = $context?->actorId ?? $request->attributes->get('kampilo.audit_actor');
        $organisation = $context?->organisationId;
        if ($organisation === null && $request->routeIs('organisations.show') && $outcome === 'released') {
            // OrganisationController resolves this workspace outside the standard middleware group.
            $organisation = $request->attributes->get('kampilo.organisation')['id'] ?? null;
        }
        self::write((string) Str::uuid7(), $organisation, $actor,
            $context?->requestId ?? (string) Str::uuid7(), $request->is('api/*') ? 'api' : 'web',
            $kind, $operation, $outcome, $request->attributes->get('kampilo.api_client'), $object);
    }

    public static function pruned(): void
    {
        self::write((string) Str::uuid7(), null, null, (string) Str::uuid7(), 'job', 'maintenance',
            'audit.prune', 'committed', null, null);
    }

    public static function tag(?string $organisation, string $purpose, string $value): string
    {
        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            throw new LogicException('KAMPILO_AUDIT_KEY_MISSING');
        }

        return substr(hash_hmac('sha256', "kampilo.audit.v1\0".$organisation."\0".$purpose."\0".$value, $key), 0, 32);
    }

    private static function write(
        string $id, ?string $organisation, ?int $actor, string $requestId, string $channel,
        string $kind, string $operation, string $outcome, ?string $client, ?string $object,
    ): void {
        $now = now('UTC');
        $row = [
            'id' => $id,
            'organisation_id' => $organisation,
            'actor_id' => $actor,
            'actor_tag' => $actor === null ? null : self::tag($organisation, 'actor', (string) $actor),
            'client_tag' => $client === null ? null : self::tag($organisation, 'client', $client),
            'object_tag' => $object === null ? null : self::tag($organisation, 'object', $object),
            'request_id' => $requestId, 'channel' => $channel, 'kind' => $kind,
            'operation' => $operation, 'outcome' => $outcome,
            'occurrences' => 1, 'created_at' => $now,
        ];
        if (in_array($outcome, ['denied', 'unavailable', 'throttled', 'invalid'], true)) {
            // Compress repeated refusals within one UTC second, retaining the first request ID.
            $row['bucket_tag'] = hash('sha256', implode('|', [
                $now->format('YmdHis'), $organisation, $actor, $client, $channel, $kind, $operation, $outcome,
            ]));
            DB::table('access_audit')->upsert([$row], ['bucket_tag'], ['occurrences' => DB::raw('occurrences + 1')]);

            return;
        }

        DB::table('access_audit')->insert($row);
    }
}
