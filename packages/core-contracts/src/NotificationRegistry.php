<?php

namespace Kampilo\Contracts;

interface NotificationRegistry
{
    public function register(NotificationDefinition $definition): void;
}
