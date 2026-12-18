import { Link } from '@inertiajs/react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@kampilo/ui/components/dropdown-menu';
import { ChevronDown } from 'lucide-react';

type Destination = { label: string; href: string; current: boolean };

export type AppWorkspace = {
    name: string;
    links: Destination[];
    configuration: Destination[];
    reports: Destination[];
    sections?: { label: string; items: Destination[] }[];
    project: { id: string; name: string } | null;
    switches: Destination[];
    projectIndex: string;
    projectApps: Destination[];
    projectAccessHelp?: { app: string; assignmentUrl: string | null }[];
};

const linkStyle =
    'inline-flex min-h-11 max-w-full items-center rounded-lg px-3 py-2 text-sm font-medium break-words hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

function DestinationLink({ item }: { item: Destination }) {
    return (
        <Link
            href={item.href}
            aria-current={item.current ? 'page' : undefined}
            className={`${linkStyle} ${item.current ? 'bg-primary-subtle text-primary-text' : ''}`}
        >
            {item.label}
        </Link>
    );
}

function DestinationMenu({
    label,
    items,
}: {
    label: string;
    items: Destination[];
}) {
    if (items.length === 0) return null;

    const current = items.some((item) => item.current);

    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className={`${linkStyle} group cursor-pointer gap-2 data-[state=open]:bg-accent ${current ? 'bg-primary-subtle text-primary-text' : ''}`}
                >
                    {label}
                    <ChevronDown
                        className="size-4 shrink-0 transition-transform group-data-[state=open]:rotate-180 motion-reduce:transition-none"
                        aria-hidden="true"
                    />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="start"
                sideOffset={6}
                collisionPadding={12}
                className="max-h-[min(24rem,var(--radix-dropdown-menu-content-available-height))] w-max max-w-[min(22rem,var(--radix-dropdown-menu-content-available-width))] min-w-[min(13rem,var(--radix-dropdown-menu-content-available-width))] overflow-x-hidden overflow-y-auto rounded-xl border-border p-1.5 shadow-lg"
            >
                {items.map((item) => (
                    <DropdownMenuItem
                        key={item.href}
                        asChild
                        className={`min-h-11 cursor-pointer rounded-lg px-3 py-2 ${item.current ? 'bg-primary-subtle text-primary-text' : ''}`}
                    >
                        <Link
                            href={item.href}
                            aria-current={item.current ? 'page' : undefined}
                        >
                            <span className="min-w-0 break-words">
                                {item.label}
                            </span>
                        </Link>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export function AppWorkspaceMenu({ menu }: { menu: AppWorkspace }) {
    const accessHelp = menu.projectAccessHelp ?? [];
    const sections = menu.sections ?? [
        { label: 'Rapporten', items: menu.reports },
    ];

    const indexInMenu = sections.some(({ items }) =>
        items.some(({ href }) => href === menu.projectIndex),
    );
    const otherApps = menu.projectApps.filter(
        (app) => !menu.links.some(({ href }) => href === app.href),
    );

    return (
        <div className="grid gap-1 border-b border-border bg-card px-3 py-1.5 sm:px-5">
            {menu.project && (
                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-border pb-1">
                    <nav
                        aria-label="Project wisselen"
                        className="flex flex-wrap items-center gap-x-2"
                    >
                        <p className="max-w-full px-1 py-1 text-sm break-words">
                            <span className="text-muted-foreground">
                                Project{' '}
                            </span>
                            <strong>{menu.project.name}</strong>
                        </p>
                        <DestinationMenu
                            label="Project wisselen"
                            items={
                                indexInMenu
                                    ? menu.switches
                                    : [
                                          ...menu.switches,
                                          {
                                              label: 'Alle projecten',
                                              href: menu.projectIndex,
                                              current: false,
                                          },
                                      ]
                            }
                        />
                    </nav>
                    {accessHelp.length === 0 && menu.projectApps.length === 0 && (
                        <p className="px-1 py-2 text-sm text-muted-foreground">
                            Er zijn voor jou geen werkapps beschikbaar.
                        </p>
                    )}
                    {accessHelp.map(({ app, assignmentUrl }) => (
                        <p
                            key={app}
                            className="basis-full px-1 text-sm text-muted-foreground"
                        >
                            {app} is ingepland.{' '}
                            {assignmentUrl ? (
                                <Link
                                    href={assignmentUrl}
                                    className="font-medium text-primary underline-offset-4 hover:underline"
                                >
                                    Wijs een projectrol toe
                                </Link>
                            ) : (
                                'Vraag je projectverantwoordelijke om toegang.'
                            )}
                        </p>
                    ))}
                </div>
            )}
            <nav
                aria-label={`Menu ${menu.name}`}
                className="flex flex-wrap items-center gap-x-2"
            >
                <span className="px-1 py-3 text-sm font-semibold">
                    {menu.name}
                </span>
                {menu.links.map((item) => (
                    <DestinationLink key={item.href} item={item} />
                ))}
                {sections.map(({ label, items }) => (
                    <DestinationMenu key={label} label={label} items={items} />
                ))}
                {menu.project && (
                    <DestinationMenu label="Werkapps" items={otherApps} />
                )}
                <DestinationMenu
                    label="Configuratie"
                    items={menu.configuration}
                />
            </nav>
        </div>
    );
}
