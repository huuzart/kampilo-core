<?php

namespace Kampilo\Contracts;

interface ProjectRoleDefinitions
{
    /** Internal projection after the calling operation has authorized the organisation and resource.
     * @return array<string,array{label:string,actions:array<string,string>}>
     */
    public function roles(ExecutionContext $context, ProjectApp $app): array;

    /** Historical labels for already-recorded assignments, including archived definitions.
     * @return array<string,string>
     */
    public function labels(ExecutionContext $context, ProjectApp $app): array;

    /** Call under the same organisation lock that protects a validated assignment. */
    public function retainPreset(ExecutionContext $context, ProjectApp $app, string $key): void;

    public function managementUrl(ExecutionContext $context, ProjectApp $app): ?string;
}
