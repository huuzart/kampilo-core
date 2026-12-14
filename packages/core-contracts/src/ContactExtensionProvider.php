<?php

namespace Kampilo\Contracts;

interface ContactExtensionProvider
{
    /** Use the same actor, contact, status and row filters as the app's destination list. */
    public function read(ExecutionContext $context, ContactRef $contact): ContactExtensionResult;
}
