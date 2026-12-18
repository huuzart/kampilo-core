import { Link } from '@inertiajs/react';
import { EmptyState } from '@kampilo/ui';
import {
    ArrowUpRight,
    Boxes,
    NotebookPen,
    type LucideIcon,
} from 'lucide-react';

export type LauncherApp = { title: string; href: string; icon: string };
const appIcons: Record<string, LucideIcon> = {
    notes: NotebookPen,
};

export function AppLauncherGrid({ apps }: { apps: LauncherApp[] }) {
    if (apps.length === 0) {
        return (
            <EmptyState title="Je apps verschijnen hier">
                Er zijn nog geen actieve apps waarvoor je toegang hebt. Je
                organisatiebeheerder kan de activering en rechten bekijken.
            </EmptyState>
        );
    }
    return (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {apps.map((app) => {
                const Icon = appIcons[app.icon] ?? Boxes;
                return (
                    <Link
                        key={app.href}
                        href={app.href}
                        className="group flex min-w-0 flex-col rounded-xl border border-border bg-card p-4 shadow-sm transition-colors hover:border-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
                    >
                        <div className="flex items-center justify-between gap-3">
                            <span className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-primary-subtle text-primary-text">
                                <Icon className="size-6" aria-hidden="true" />
                            </span>
                            <ArrowUpRight
                                className="size-5 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </div>
                        <h3 className="mt-3 text-lg leading-7 font-semibold break-words">
                            {app.title}
                        </h3>
                        <p className="mt-1 text-sm font-semibold text-primary-text">
                            App openen
                        </p>
                    </Link>
                );
            })}
        </div>
    );
}
