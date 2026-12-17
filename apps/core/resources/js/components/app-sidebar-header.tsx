import { Link, usePage } from '@inertiajs/react';
import { ThemeSwitch } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@kampilo/ui/components/tooltip';
import { ArrowLeftRight, Bell, Building2 } from 'lucide-react';
import {
    AppWorkspaceMenu,
    type AppWorkspace,
} from '@/components/app-workspace-menu';
import { NavigationTrail } from '@/components/navigation-trail';
import { PageHelp } from '@/components/page-help';
import { OrganisationSections } from '@/components/organisation-sections';
import type { RegisteredNavigation } from '@/lib/organisation-navigation';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAppearance } from '@/hooks/use-appearance';
import type { BreadcrumbItem } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItem[];
}) {
    const {
        component,
        props: { organisation, organisationContext, navigation, appWorkspace },
        url,
    } = usePage<{
        organisation?: { id: string; name: string };
        organisationContext?: { id: string; name: string };
        navigation?: RegisteredNavigation[];
        appWorkspace?: AppWorkspace;
    }>();
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const current = organisationContext ?? organisation;
    const notificationLink = navigation?.find(
        (item) => item.kind === 'block' && item.block === 'notifications',
    );
    const unread = notificationLink?.badge ?? 0;
    const contextName =
        current?.name ?? breadcrumbs.at(-1)?.title ?? 'Organisaties';
    return (
        <>
            <header className="flex min-h-20 shrink-0 items-center gap-2 border-b border-border bg-card px-4 sm:gap-3 sm:px-6">
                <SidebarTrigger className="-ml-1 size-11 shrink-0" />
                <div className="flex min-w-0 flex-1 items-center gap-3">
                    <span className="hidden size-10 shrink-0 items-center justify-center rounded-lg bg-accent text-accent-foreground sm:flex">
                        <Building2 className="size-5" aria-hidden="true" />
                    </span>
                    <div className="min-w-0">
                        <p className="text-[0.625rem] font-semibold tracking-widest text-muted-foreground uppercase">
                            {current ? 'Organisatie' : 'Kampilo Core'}
                        </p>
                        <p
                            className="truncate text-sm font-semibold"
                            title={contextName}
                        >
                            {contextName}
                        </p>
                    </div>
                </div>
                <div className="flex shrink-0 items-center gap-1">
                    <PageHelp compact />
                    <ThemeSwitch
                        dark={resolvedAppearance === 'dark'}
                        onToggle={() =>
                            updateAppearance(
                                resolvedAppearance === 'dark'
                                    ? 'light'
                                    : 'dark',
                            )
                        }
                    />
                    {notificationLink && (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    asChild
                                    className="relative size-11 shrink-0"
                                >
                                    <Link
                                        href={notificationLink.href}
                                        aria-label={
                                            unread > 0
                                                ? 'Meldingen, ' +
                                                  unread +
                                                  ' ongelezen'
                                                : 'Meldingen'
                                        }
                                    >
                                        <Bell
                                            className="size-5"
                                            aria-hidden="true"
                                        />
                                        {unread > 0 && (
                                            <span
                                                aria-hidden="true"
                                                className="absolute top-0 right-0 min-w-5 rounded-md bg-primary px-1 text-center text-[0.625rem] leading-5 font-semibold text-primary-foreground"
                                            >
                                                {unread > 99 ? '99+' : unread}
                                            </span>
                                        )}
                                    </Link>
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>Meldingen</TooltipContent>
                        </Tooltip>
                    )}
                    {current && (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    asChild
                                    className="size-11 shrink-0"
                                >
                                    <Link
                                        href="/organisations"
                                        aria-label="Organisatie wisselen"
                                    >
                                        <ArrowLeftRight
                                            className="size-5"
                                            aria-hidden="true"
                                        />
                                    </Link>
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                Organisatie wisselen
                            </TooltipContent>
                        </Tooltip>
                    )}
                </div>
            </header>
            {appWorkspace ? (
                <AppWorkspaceMenu key={url} menu={appWorkspace} />
            ) : (
                <OrganisationSections />
            )}
            {component !== 'contacts/catalog-show' && <NavigationTrail />}
        </>
    );
}
