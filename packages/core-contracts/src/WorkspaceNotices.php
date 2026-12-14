<?php

namespace Kampilo\Contracts;

final class WorkspaceNotices
{
    /** @var list<WorkspaceNoticeProvider> */
    private array $providers = [];

    public function register(WorkspaceNoticeProvider $provider): void
    {
        $this->providers[] = $provider;
    }

    /** @return list<array{title:string,href:string}> */
    public function current(ExecutionContext $context): array
    {
        $notices = [];
        foreach ($this->providers as $provider) {
            $notice = $provider->notice($context);
            if ($notice !== null) {
                $notices[] = $notice;
            }
        }

        return $notices;
    }
}
