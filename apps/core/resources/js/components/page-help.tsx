import { usePage } from '@inertiajs/react';
import { ContextHelp } from '@kampilo/ui';
import { helpTopics } from '@/help/topics';
export function PageHelp({ compact = false }: { compact?: boolean }) {
    const { component } = usePage();
    const topic = helpTopics[component];
    return topic ? (
        <ContextHelp key={component} topic={topic} compact={compact} />
    ) : null;
}
