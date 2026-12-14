import { BookOpen, ChevronDown, CircleHelp, ShieldCheck } from 'lucide-react';
import type { KeyboardEvent } from 'react';
import { cn } from '../lib/utils';

export type HelpTopic = {
    title: string;
    description: string;
    steps: readonly string[];
    access: string;
    limitations?: readonly string[];
};

/** A function owns its help content; the shared UI only presents it. */
export function ContextHelp({
    topic,
    compact = false,
    className,
}: {
    topic: HelpTopic;
    compact?: boolean;
    className?: string;
}) {
    function dismiss(event: KeyboardEvent<HTMLDetailsElement>) {
        if (event.key !== 'Escape') return;
        event.currentTarget.open = false;
        event.currentTarget.querySelector('summary')?.focus();
    }
    return (
        <details
            className={cn('group/help relative min-w-0', className)}
            onKeyDown={dismiss}
        >
            <summary
                className={cn(
                    'flex min-h-11 cursor-pointer list-none items-center gap-2 rounded-md text-sm font-medium text-primary-text focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden',
                    compact
                        ? 'px-3 hover:bg-primary-subtle'
                        : 'border border-border bg-card px-4 py-3',
                )}
            >
                <CircleHelp className="size-4 shrink-0" aria-hidden="true" />
                <span
                    className={compact ? 'sr-only sm:not-sr-only' : undefined}
                >
                    {compact ? 'Help' : 'Help bij deze functie'}
                </span>
                <span className="sr-only">: {topic.title}</span>
                <ChevronDown
                    className={cn(
                        'ml-auto size-4 shrink-0 transition-transform group-open/help:rotate-180',
                        compact && 'hidden sm:block',
                    )}
                    aria-hidden="true"
                />
            </summary>
            <div
                className={cn(
                    'space-y-5 rounded-lg border border-border bg-popover p-5 text-popover-foreground sm:p-6',
                    compact
                        ? 'fixed inset-x-4 top-24 z-30 max-h-[calc(100svh-7rem)] overflow-y-auto shadow-md sm:absolute sm:inset-x-auto sm:top-full sm:right-0 sm:mt-2 sm:w-[min(28rem,calc(100vw-2rem))]'
                        : 'mt-2',
                )}
            >
                <div className="space-y-2">
                    <p className="flex items-center gap-2 text-xs font-semibold tracking-widest text-primary-text uppercase">
                        <BookOpen className="size-4" aria-hidden="true" /> Zo
                        werkt het
                    </p>
                    <h2 className="text-lg font-semibold">{topic.title}</h2>
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {topic.description}
                    </p>
                </div>
                <ol className="list-decimal space-y-2 pl-5 text-sm leading-relaxed marker:font-semibold marker:text-primary-text">
                    {topic.steps.map((step) => (
                        <li key={step}>{step}</li>
                    ))}
                </ol>
                <div className="flex items-start gap-3 rounded-md bg-primary-subtle p-3 text-sm leading-relaxed">
                    <ShieldCheck
                        className="mt-0.5 size-4 shrink-0 text-primary-text"
                        aria-hidden="true"
                    />
                    <p>
                        <span className="font-semibold">
                            Wie kan dit gebruiken?{' '}
                        </span>
                        {topic.access}
                    </p>
                </div>
                {topic.limitations && topic.limitations.length > 0 && (
                    <div className="space-y-2 border-t border-border pt-4 text-sm leading-relaxed text-muted-foreground">
                        <p className="font-semibold text-foreground">
                            Goed om te weten
                        </p>
                        <ul className="list-disc space-y-2 pl-4">
                            {topic.limitations.map((item) => (
                                <li key={item}>{item}</li>
                            ))}
                        </ul>
                    </div>
                )}
            </div>
        </details>
    );
}
