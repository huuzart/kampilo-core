<?php

namespace Kampilo\Contracts;

interface MutationRecorder
{
    /** @param list<string> $changedFields */
    public function record(ExecutionContext $context, string $operation, string $resourceId, int $resourceVersion, array $changedFields, ?string $eventType = null): void;
}
