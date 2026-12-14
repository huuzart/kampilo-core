<?php

namespace Kampilo\Contracts;

use Closure;

final readonly class NotificationDefinition
{
    /**
     * @param  Closure(ExecutionContext, string): bool  $resourceVisible
     * @param  Closure(ExecutionContext, string): string  $resourceUrl
     */
    public function __construct(
        public string $type,
        public string $appId,
        public string $category,
        public string $title,
        public string $message,
        public string $permission,
        public Closure $resourceVisible,
        public Closure $resourceUrl,
    ) {}
}
