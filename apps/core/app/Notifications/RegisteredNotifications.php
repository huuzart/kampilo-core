<?php

namespace App\Notifications;

use InvalidArgumentException;
use Kampilo\Contracts\NotificationDefinition;
use Kampilo\Contracts\NotificationRegistry;

final class RegisteredNotifications implements NotificationRegistry
{
    /** @var array<string, NotificationDefinition> */
    private array $definitions = [];

    public function register(NotificationDefinition $definition): void
    {
        if (isset($this->definitions[$definition->type]) || ! preg_match('/\A[a-z][a-z0-9_.]{2,99}\z/', $definition->type)
            || ! preg_match('/\A[a-z][a-z0-9_.]{1,79}\z/', $definition->category)
            || mb_strlen($definition->title) > 120 || mb_strlen($definition->message) > 300
            || trim($definition->title) === '' || trim($definition->message) === '') {
            throw new InvalidArgumentException('NOTIFICATION_DEFINITION_INVALID');
        }
        $this->definitions[$definition->type] = $definition;
    }

    public function definition(string $type): ?NotificationDefinition
    {
        return $this->definitions[$type] ?? null;
    }

    /** @return list<NotificationDefinition> */
    public function all(): array
    {
        return array_values($this->definitions);
    }
}
