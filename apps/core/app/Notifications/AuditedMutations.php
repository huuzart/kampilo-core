<?php

namespace App\Notifications;

use App\Security\AccessAudit;
use App\Security\AuditMetadata;
use App\Security\CurrentAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use LogicException;

final class AuditedMutations implements MutationRecorder
{
    public function __construct(private RegisteredNotifications $registry, private Authorization $authorization) {}

    /** @param list<string> $changedFields */
    public function record(ExecutionContext $context, string $operation, string $resourceId, int $resourceVersion, array $changedFields, ?string $eventType = null): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('MUTATION_REQUIRES_TRANSACTION');
        }
        if (! preg_match('/\A[a-z][a-z0-9_.]{2,99}\z/', $operation) || ! Str::isUuid($resourceId) || ! Str::isUuid($context->requestId) || $resourceVersion < 1 || count($changedFields) > 30) {
            throw new InvalidArgumentException('AUDIT_METADATA_INVALID');
        }
        foreach ($changedFields as $field) {
            if (! preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $field)) {
                throw new InvalidArgumentException('AUDIT_METADATA_INVALID');
            }
        }
        $definition = $eventType === null ? null : $this->registry->definition($eventType);
        if ($eventType !== null && $definition === null) {
            throw new InvalidArgumentException('NOTIFICATION_TYPE_UNREGISTERED');
        }
        $auditId = (string) Str::uuid7();
        try {
            if (AccessAudit::enabled()) {
                [$operation, $changedFields] = AuditMetadata::mutation($operation, $changedFields);
                AccessAudit::mutation($auditId, $context, $operation, $resourceId);
            }
            DB::table('mutation_audit')->insert([
                'id' => $auditId, 'organisation_id' => $context->organisationId,
                'actor_id' => $context->actorId, 'operation' => $operation, 'resource_id' => $resourceId,
                'resource_version' => $resourceVersion, 'request_id' => $context->requestId,
                'changed_fields' => json_encode(array_values(array_unique($changedFields)), JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);
        } catch (\Throwable $error) {
            if (! AccessAudit::enabled()) {
                throw $error;
            }
            // Roll back the entire business operation. Do not report SQL or its bindings.
            AccessAudit::unavailable();
            throw new \RuntimeException('KAMPILO_ACCESS_AUDIT_UNAVAILABLE');
        }
        if ($definition === null) {
            return;
        }
        $id = (string) Str::uuid7();
        DB::table('notification_outbox')->insert([
            'id' => $id, 'organisation_id' => $context->organisationId, 'actor_id' => $context->actorId,
            'type' => $definition->type, 'schema_version' => 1, 'resource_id' => $resourceId,
            'resource_version' => $resourceVersion, 'request_id' => $context->requestId,
            'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
        ]);
        // This durable selection is never broadened during retries.
        $select = function (int $recipient) use ($context, $definition, $resourceId, $id): void {
            $recipientContext = new ExecutionContext($recipient, $context->organisationId, $context->requestId);
            if (($definition->resourceVisible)($recipientContext, $resourceId)) {
                DB::table('notification_recipients')->insert([
                    'organisation_id' => $context->organisationId, 'event_id' => $id, 'user_id' => $recipient, 'status' => 'selected',
                ]);
            }
        };
        if ($this->authorization instanceof CurrentAuthorization) {
            $this->authorization->eachRecipient($context->organisationId, $definition->appId, $definition->permission, $select);
        } else {
            foreach (array_unique($this->authorization->recipients($context->organisationId, $definition->appId, $definition->permission)) as $recipient) {
                $select($recipient);
            }
        }
    }
}
