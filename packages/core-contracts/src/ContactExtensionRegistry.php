<?php

namespace Kampilo\Contracts;

interface ContactExtensionRegistry
{
    /** The ID must already be declared by this app in the composed manifest. */
    public function register(string $appId, string $extensionId, ContactExtensionProvider $provider): void;
}
