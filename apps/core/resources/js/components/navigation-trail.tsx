import { Link, usePage } from '@inertiajs/react';
import { Fragment, useLayoutEffect, useState } from 'react';
import { MoreHorizontal } from 'lucide-react';
import {
    Breadcrumb, BreadcrumbItem, BreadcrumbLink, BreadcrumbList, BreadcrumbPage, BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import {
    DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger,
} from '@kampilo/ui/components/dropdown-menu';
import { useIsMobile } from '@/hooks/use-mobile';
import { openTrailTab, pageSteps, visit, visibleTrail, type PageInfo, type Step } from '@/lib/navigation-trail';

type ContactView = { name: string; tab?: string; overview: () => void; returnTo: string };

export function NavigationTrail({ contact }: { contact?: ContactView }) {
    const { props, url, component } = usePage<PageInfo>();
    const compact = useIsMobile();
    const user = String(props.auth?.user?.id ?? '');
    const organisation = props.organisationContext?.id ?? props.organisation?.id ?? '';
    const [state, setState] = useState<{ page: PageInfo; url: string; steps: Step[] }>();
    const returnTo = contact?.returnTo;

    useLayoutEffect(() => {
        const heading = document.querySelector('main h1')?.textContent?.trim() ?? '';
        const steps = pageSteps(component, url, props, heading);
        if (returnTo) steps.unshift({ title: 'Connect', href: returnTo });
        const items = visit({ user, organisation }, steps);
        setState({ page: props, url, steps: items });
        document.addEventListener('click', openTrailTab);
        return () => document.removeEventListener('click', openTrailTab);
    }, [props, url, component, user, organisation, returnTo]);

    if (!user || !state || state.page !== props || state.url !== url || !state.steps.length) return null;
    const items = [...state.steps];
    const record = items.length - 1;
    if (contact) {
        items[record] = { ...items[record], title: contact.name };
        if (contact.tab) items.push({ title: contact.tab, href: url });
    }
    const { older, visible } = visibleTrail(items, compact);
    const style = 'inline-flex min-h-10 max-w-full items-center rounded-sm text-left font-medium text-primary-text underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-ring';

    return (
        <Breadcrumb aria-label="Kruimelpad" className="min-w-0 border-b border-border bg-card px-4 py-1 sm:px-6">
            <BreadcrumbList className="flex-nowrap gap-x-1 gap-y-0 sm:gap-x-2">
                {older.length > 0 && (
                    <>
                        <BreadcrumbItem>
                            <DropdownMenu modal={false}>
                                <DropdownMenuTrigger asChild>
                                    <button type="button" className={style + ' min-w-10 justify-center hover:bg-accent'}
                                        aria-label="Eerdere stappen" title="Eerdere stappen">
                                        <MoreHorizontal aria-hidden="true" className="size-5" />
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="start" className="max-h-[55dvh] max-w-[85vw] overflow-y-auto">
                                    {[...older].reverse().map((entry) => (
                                        <DropdownMenuItem asChild key={entry.href}>
                                            <Link href={entry.href} className="min-h-10 break-words">{entry.title}</Link>
                                        </DropdownMenuItem>
                                    ))}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </BreadcrumbItem>
                        <BreadcrumbSeparator />
                    </>
                )}
                {visible.map((step, index) => {
                    const last = index === visible.length - 1;
                    const label = <span className="max-w-[65vw] truncate sm:max-w-72" title={step.title}>{step.title}</span>;
                    return (
                        <Fragment key={index}>
                            <BreadcrumbItem className="min-w-0 max-w-full">
                                {last ? (
                                    <BreadcrumbPage className="inline-flex min-h-10 min-w-0 items-center font-semibold">{label}</BreadcrumbPage>
                                ) : contact && index + older.length === record ? (
                                    <button className={style} type="button" onClick={contact.overview}>{label}</button>
                                ) : (
                                    <BreadcrumbLink asChild>
                                        <Link href={step.href} className={style}>{label}</Link>
                                    </BreadcrumbLink>
                                )}
                            </BreadcrumbItem>
                            {!last && <BreadcrumbSeparator />}
                        </Fragment>
                    );
                })}
            </BreadcrumbList>
        </Breadcrumb>
    );
}
