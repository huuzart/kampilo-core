import { ModulePages } from '@kampilo/ui/components/module-overview';
import { Head, Link, useForm } from '@inertiajs/react';
import { EmptyState, SectionHeading, StatusPill } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { ArrowRight, Search, ShieldCheck, Users } from 'lucide-react';
import type { GroupSummary, Organisation } from '@/components/access/types';

type CataloguePermission = {
    id: string;
    key: string;
    label: string;
    description: string;
    category: string;
    appKey: string;
    appLabel: string;
    sensitive: boolean;
    status: 'active' | 'inactive' | 'deprecated';
    available: boolean;
    ownAllowed: boolean;
    groups: (GroupSummary & { effect: 'ALLOW' | 'DENY' })[];
};
type Filters = {
    search: string;
    appKey: string | null;
    groupId: string | null;
    availability: 'all' | 'active' | 'unavailable';
};
type Props = {
    organisation: Organisation;
    permissions: {
        data: CataloguePermission[];
        nextCursor: string | null;
        total: number;
    };
    filters: Filters;
    appOptions: { id: string; name: string }[];
    groupOptions: GroupSummary[];
    groupAssignmentsVisible: boolean;
    groupsTruncated: boolean;
    groupsUrl: string | null;
    ownRightsUrl: string;
};

function pageUrl(base: string, filters: Filters, cursor?: string): string {
    const query = new URLSearchParams();
    if (filters.search) query.set('search', filters.search);
    if (filters.appKey) query.set('appKey', filters.appKey);
    if (filters.groupId) query.set('groupId', filters.groupId);
    if (filters.availability !== 'all')
        query.set('availability', filters.availability);
    if (cursor) query.set('cursor', cursor);

    return base + (query.size ? '?' + query.toString() : '');
}

export function PermissionCards({
    organisationId,
    permissions,
    showGroups,
}: {
    organisationId: string;
    permissions: CataloguePermission[];
    showGroups: boolean;
}) {
    const sections = Object.groupBy(
        permissions,
        (permission) => permission.appKey + ':' + permission.category,
    );

    return Object.entries(sections).map(([key, items]) => (
        <section
            key={key}
            className="space-y-4"
            aria-label={items?.[0].appLabel + ' · ' + items?.[0].category}
        >
            <h2 className="text-lg font-bold">
                {items?.[0].appLabel}{' '}
                <span className="font-normal text-muted-foreground">
                    · {items?.[0].category}
                </span>
            </h2>
            <ul className="space-y-3">
                {items?.map((permission) => (
                    <li
                        key={permission.id}
                        className="space-y-4 rounded-xl border border-border bg-card p-5 shadow-sm"
                    >
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div className="min-w-0 flex-1 space-y-1">
                                <h3 className="font-semibold">
                                    {permission.label}
                                </h3>
                                <p className="text-sm text-muted-foreground">
                                    {permission.description}
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {permission.sensitive && (
                                    <StatusPill tone="warning">
                                        <ShieldCheck
                                            className="mr-1 inline size-3.5"
                                            aria-hidden="true"
                                        />
                                        Gevoelig
                                    </StatusPill>
                                )}
                                <StatusPill
                                    tone={
                                        permission.available
                                            ? 'success'
                                            : 'neutral'
                                    }
                                >
                                    {permission.available
                                        ? 'Beschikbaar'
                                        : permission.status === 'deprecated'
                                          ? 'Uitgefaseerd'
                                          : permission.status === 'inactive'
                                            ? 'Recht niet actief'
                                            : 'App niet beschikbaar'}
                                </StatusPill>
                            </div>
                        </div>
                        {showGroups && (
                            <div className="space-y-2 border-t border-border pt-3">
                                <p className="text-xs font-semibold text-muted-foreground">
                                    Toegekend via groepen
                                </p>
                                {permission.groups.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        Geen toekenning in de getoonde groepen.
                                    </p>
                                ) : (
                                    <ul className="flex flex-wrap gap-2">
                                        {permission.groups.map((group) => (
                                            <li key={group.id}>
                                                <Link
                                                    href={
                                                        '/organisations/' +
                                                        organisationId +
                                                        '/groups/' +
                                                        group.id +
                                                        '#rights'
                                                    }
                                                    className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border px-3 text-sm font-medium hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                >
                                                    <Users
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                    {group.name}
                                                    {group.effect ===
                                                        'DENY' && (
                                                        <span className="text-warning-text">
                                                            · blokkeert
                                                        </span>
                                                    )}
                                                    {group.isProtected && (
                                                        <ShieldCheck
                                                            className="size-3.5"
                                                            aria-label="Beschermde groep"
                                                        />
                                                    )}
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                {!permission.available &&
                                    permission.groups.length > 0 && (
                                        <p className="text-sm text-muted-foreground">
                                            De toekenningen blijven bewaard. Dit
                                            recht geeft momenteel geen toegang.
                                        </p>
                                    )}
                            </div>
                        )}
                        <details className="text-xs text-muted-foreground">
                            <summary className="w-fit cursor-pointer rounded py-1 focus-visible:outline-2 focus-visible:outline-ring">
                                Technische sleutel
                            </summary>
                            <code className="mt-2 block font-mono break-all">
                                {permission.key}
                            </code>
                        </details>
                    </li>
                ))}
            </ul>
        </section>
    ));
}

export default function PermissionCatalogue({
    organisation,
    permissions,
    filters,
    appOptions,
    groupOptions,
    groupAssignmentsVisible,
    groupsTruncated,
    groupsUrl,
    ownRightsUrl,
}: Props) {
    const base = '/organisations/' + organisation.id + '/permissions';
    const form = useForm({
        search: filters.search,
        appKey: filters.appKey ?? '',
        groupId: filters.groupId ?? '',
        availability: filters.availability,
    });
    const selectClass =
        'min-h-11 w-full rounded-lg border border-input bg-background px-3 text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

    return (
        <>
            <Head title={'Rechtencatalogus · ' + organisation.name} />
            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-3 sm:p-5">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <SectionHeading
                        eyebrow={organisation.name}
                        title="Rechtencatalogus"
                    >
                        Alle geregistreerde functies van Core en je Apps. Je
                        kent rechten toe via groepen.
                    </SectionHeading>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={ownRightsUrl}>
                                Mijn effectieve rechten
                            </Link>
                        </Button>
                        {groupsUrl && (
                            <Button asChild className="min-h-11">
                                <Link href={groupsUrl}>
                                    <Users
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Groepen beheren
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>
                <form
                    className="space-y-4 rounded-xl border border-border bg-card p-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.get(base, {
                            preserveScroll: true,
                            preserveState: true,
                        });
                    }}
                >
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="space-y-2">
                            <Label htmlFor="catalogue-search">
                                Zoek een recht
                            </Label>
                            <Input
                                id="catalogue-search"
                                value={form.data.search}
                                maxLength={100}
                                placeholder="Functie of categorie"
                                onChange={(event) =>
                                    form.setData('search', event.target.value)
                                }
                            />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="catalogue-app">App</Label>
                            <select
                                id="catalogue-app"
                                className={selectClass}
                                value={form.data.appKey}
                                onChange={(event) =>
                                    form.setData('appKey', event.target.value)
                                }
                            >
                                <option value="">Alle Apps en Core</option>
                                {appOptions.map((app) => (
                                    <option key={app.id} value={app.id}>
                                        {app.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                        {groupAssignmentsVisible && (
                            <div className="space-y-2">
                                <Label htmlFor="catalogue-group">Groep</Label>
                                <select
                                    id="catalogue-group"
                                    className={selectClass}
                                    value={form.data.groupId}
                                    onChange={(event) =>
                                        form.setData(
                                            'groupId',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">Alle groepen</option>
                                    {groupOptions.map((group) => (
                                        <option key={group.id} value={group.id}>
                                            {group.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}
                        <div className="space-y-2">
                            <Label htmlFor="catalogue-availability">
                                Beschikbaarheid
                            </Label>
                            <select
                                id="catalogue-availability"
                                className={selectClass}
                                value={form.data.availability}
                                onChange={(event) =>
                                    form.setData(
                                        'availability',
                                        event.target
                                            .value as Filters['availability'],
                                    )
                                }
                            >
                                <option value="all">Alle rechten</option>
                                <option value="active">Beschikbaar</option>
                                <option value="unavailable">
                                    Niet beschikbaar
                                </option>
                            </select>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            {permissions.total}{' '}
                            {permissions.total === 1
                                ? 'recht gevonden'
                                : 'rechten gevonden'}
                        </p>
                        <Button
                            type="submit"
                            variant="outline"
                            className="min-h-11"
                            disabled={form.processing}
                        >
                            <Search className="size-4" aria-hidden="true" />
                            {form.processing ? 'Zoeken…' : 'Zoeken'}
                        </Button>
                    </div>
                </form>
                {groupsTruncated && (
                    <p
                        role="status"
                        className="rounded-lg border border-border bg-muted p-4 text-sm"
                    >
                        Het overzicht toont de eerste 100 actieve groepen.
                        Bestaande toekenningen blijven behouden; open Groepen
                        voor de overige groepen.
                    </p>
                )}
                {!groupAssignmentsVisible && (
                    <p className="text-sm text-muted-foreground">
                        Groepstoekenningen zijn alleen zichtbaar met toegang tot
                        het groepsbeheer.
                    </p>
                )}
                {permissions.data.length === 0 ? (
                    <EmptyState title="Geen rechten gevonden">
                        Pas je filters aan. Nieuwe goedgekeurde Apps registreren
                        hun functies in deze Core-rechtenmodule.
                    </EmptyState>
                ) : (
                    <ModulePages items={permissions.data} label="Rechten op deze pagina" size={4}
                        key={JSON.stringify([filters, permissions.nextCursor])}>
                        {(rows) => <PermissionCards
                            organisationId={organisation.id}
                            permissions={rows}
                            showGroups={groupAssignmentsVisible}
                        />}
                    </ModulePages>
                )}
                <nav
                    aria-label="Pagina's van het rechtenoverzicht"
                    className="flex flex-wrap justify-between gap-3"
                >
                    <Button asChild variant="outline" className="min-h-11">
                        <Link href={pageUrl(base, filters)}>
                            Naar het begin
                        </Link>
                    </Button>
                    {permissions.nextCursor && (
                        <Button asChild variant="outline" className="min-h-11">
                            <Link
                                href={pageUrl(
                                    base,
                                    filters,
                                    permissions.nextCursor,
                                )}
                            >
                                Volgende rechten
                                <ArrowRight
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </Link>
                        </Button>
                    )}
                </nav>
            </div>
        </>
    );
}
