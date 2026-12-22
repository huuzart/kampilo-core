<?php

namespace Kampilo\Contracts;

final class ProjectPanelRegistry
{
    /** @var list<ProjectPanel> */
    private array $panels = [];

    public function register(ProjectPanel $panel): void
    {
        $this->panels[] = $panel;
    }

    /** @return list<array{title:string,href:string,items:list<string>,linkOnly?:true}> */
    public function forProject(ExecutionContext $context, ProjectRef $project): array
    {
        $visible = [];
        foreach ($this->panels as $provider) {
            $panel = $provider->panel($context, $project);
            if ($panel !== null) {
                $visible[] = $panel;
            }
        }

        return $visible;
    }
}
