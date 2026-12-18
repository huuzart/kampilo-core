import { ModuleList } from '@kampilo/ui/components/module-overview';
import { ContactRound as ListIcon, MapPinned as AttentionIcon, Contact as ReadyIcon } from 'lucide-react';
import { Head, Link, router, useRemember } from '@inertiajs/react';
import { EmptyState, SectionHeading, StatusPill } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import {
    ArrowRight,
    Building2,
    MapPin,
    Plus,
    Search,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import type { Organisation } from '@/components/access/types';
import {
    catalogPanel,
    catalogSelect,
} from '@/components/contacts/catalog-fields';
import { CatalogForm } from '@/components/contacts/catalog-form';
import {
    addressLines,
    kindLabels,
    purposeLabels,
} from '@/components/contacts/catalog-types';
import type {
    CatalogPermissions,
    CatalogResult,
    ContactKind,
} from '@/components/contacts/catalog-types';

type Filters = {
    search?: string;
    kind?: ContactKind | '';
    status?: 'active' | 'archived' | 'all';
};
type Props = {
    organisation: Organisation;
    contacts: { data: CatalogResult[]; nextCursor: string | null };
    filters?: Filters;
    can: CatalogPermissions;
};

export function catalogQuery(filters: Filters, cursor?: string) {
    const query = new URLSearchParams();
    if (filters.search) query.set('search', filters.search);
    if (filters.kind) query.set('kind', filters.kind);
    if (filters.status && filters.status !== 'active')
        query.set('status', filters.status);
    if (cursor) query.set('cursor', cursor);
    return query.toString();
}

export default function CatalogIndex({
    organisation,
    contacts,
    filters = {},
    can,
}: Props) {
    const base = `/organisations/${organisation.id}/contacts`;
    const mutations = `/organisations/${organisation.id}/contact-catalog`;
    const [draft, setDraft] = useRemember(
        {
            search: filters.search ?? '',
            kind: filters.kind ?? '',
            status: filters.status ?? 'active',
        },
        `contact-catalog-search:${organisation.id}`,
    );
    const [creating, setCreating] = useState(false);
    const returnQuery = catalogQuery(filters);
    const currentCursor =
        typeof window === 'undefined'
            ? null
            : new URLSearchParams(window.location.search).get('cursor');
    const returnTo =
        base +
        (returnQuery || currentCursor
            ? `?${catalogQuery(filters, currentCursor ?? undefined)}`
            : '');
    return (
        <>
            <Head title={`Connect · ${organisation.name}`} />
            <div className="mx-auto w-full max-w-6xl space-y-4 p-3 sm:p-5">
                <div className="flex flex-wrap items-start justify-between gap-5">
                    <SectionHeading
                        eyebrow={`Connect · ${organisation.name}`}
                        title="Contacten"
                    >
                        Alle mensen, bedrijven en vestigingen op één plek. Een
                        contact kan bestaan zonder account of aanmeldtoegang.
                    </SectionHeading>
                    {can.create && (
                        <Button
                            type="button"
                            className="min-h-11"
                            onClick={() => setCreating(!creating)}
                        >
                            <Plus className="size-4" aria-hidden="true" />
                            {creating
                                ? 'Toevoegen sluiten'
                                : 'Contact toevoegen'}
                        </Button>
                    )}
                </div>
                {creating && can.create && (
                    <div className={catalogPanel}>
                        <CatalogForm
                            url={mutations}
                            lookupBase={mutations}
                            allowedKinds={
                                can.lookup && can.manageRelations
                                    ? ['person', 'company', 'branch']
                                    : ['person', 'company']
                            }
                            onCancel={() => setCreating(false)}
                            onSaved={() => setCreating(false)}
                        />
                    </div>
                )}
                <form
                    className={`${catalogPanel} flex flex-wrap items-end gap-4`}
                    onSubmit={(event) => {
                        event.preventDefault();
                        router.get(
                            base,
                            {
                                search: draft.search.trim(),
                                ...(draft.kind ? { kind: draft.kind } : {}),
                                status: draft.status,
                            },
                            {
                                preserveState: true,
                                preserveScroll: true,
                                replace: true,
                            },
                        );
                    }}
                >
                    <div className="min-w-48 flex-1 space-y-2">
                        <Label htmlFor="catalog-search">Zoeken</Label>
                        <Input
                            id="catalog-search"
                            className="min-h-11"
                            value={draft.search}
                            maxLength={100}
                            placeholder="Naam, e-mail of adres"
                            onChange={(event) =>
                                setDraft({
                                    ...draft,
                                    search: event.target.value,
                                })
                            }
                        />
                    </div>
                    <div className="w-full space-y-2 sm:w-40">
                        <Label htmlFor="catalog-kind">Type contact</Label>
                        <select
                            id="catalog-kind"
                            className={catalogSelect}
                            value={draft.kind}
                            onChange={(event) =>
                                setDraft({
                                    ...draft,
                                    kind: event.target.value as
                                        | ContactKind
                                        | '',
                                })
                            }
                        >
                            <option value="">Alle types</option>
                            {Object.entries(kindLabels).map(([key, value]) => (
                                <option key={key} value={key}>
                                    {value}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="w-full space-y-2 sm:w-40">
                        <Label htmlFor="catalog-status">Status</Label>
                        <select
                            id="catalog-status"
                            className={catalogSelect}
                            value={draft.status}
                            onChange={(event) =>
                                setDraft({
                                    ...draft,
                                    status: event.target.value as
                                        | 'active'
                                        | 'archived'
                                        | 'all',
                                })
                            }
                        >
                            <option value="active">Actief</option>
                            <option value="archived">Gearchiveerd</option>
                            <option value="all">Alles</option>
                        </select>
                    </div>
                    <Button
                        type="submit"
                        className="min-h-11"
                        variant="outline"
                    >
                        <Search className="size-4" aria-hidden="true" />
                        Zoeken
                    </Button>
                </form>
                <div
                    aria-live="polite"
                    className="text-sm text-muted-foreground"
                >
                    {filters.search
                        ? `Resultaten voor “${filters.search}”`
                        : 'Contacten van deze organisatie'}
                    {filters.kind ? ` · ${kindLabels[filters.kind]}` : ''}
                    {filters.status === 'archived' ? ' · Gearchiveerd' : ''}
                </div>
                {contacts.data.length === 0 ? (
                    <EmptyState title="Geen contacten gevonden">
                        Pas de filters aan of voeg een contact toe. Een
                        zoekopdracht kan ook adressen van een contact
                        terugvinden.
                    </EmptyState>
                ) : (
                    <ModuleList key={JSON.stringify([returnQuery, contacts.nextCursor])} items={contacts.data}
                        label="Contacten · op deze pagina"
                        all={{ name: 'Resultaten', icon: ListIcon }}
                        attention={{ name: 'Adressen', icon: AttentionIcon, matches: (r) => r.resultType === 'address' }}
                        ready={{ name: 'Contacten', icon: ReadyIcon, matches: (r) => r.resultType !== 'address' }}>
                        {(pageRows) => (
                            <ul className="space-y-3">
                                {pageRows.map((result) => {
                                    const isAddress = result.resultType === 'address';
                                    const owner = isAddress
                                        ? result.ownerContact
                                        : result;
                                    const Icon = isAddress
                                        ? MapPin
                                        : owner.kind === 'person'
                                          ? UserRound
                                          : Building2;
                                    const href = `${base}/${owner.id}?returnTo=${encodeURIComponent(returnTo)}${isAddress ? `&section=addresses&address=${encodeURIComponent(result.id)}#addresses` : ''}`;
                                    return (
                                        <li
                                            key={`${result.resultType}:${result.id}`}
                                            className={`${catalogPanel} flex flex-col items-stretch justify-between gap-4 sm:flex-row sm:items-center`}
                                        >
                                            <div className="flex min-w-0 flex-1 items-start gap-4">
                                                <div className="shrink-0 rounded-xl bg-accent p-3 text-primary">
                                                    <Icon
                                                        className="size-5"
                                                        aria-hidden="true"
                                                    />
                                                </div>
                                                <div className="min-w-0 space-y-1">
                                                    <Link
                                                        href={href}
                                                        className="text-base font-semibold break-words text-primary-text underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                    >
                                                        {isAddress
                                                            ? result.label
                                                            : result.displayName}
                                                    </Link>
                                                    <p className="text-sm text-muted-foreground">
                                                        {isAddress
                                                            ? `Adres · ${purposeLabels[result.purpose]} · ${owner.displayName}`
                                                            : kindLabels[result.kind]}
                                                    </p>
                                                    {isAddress ? (
                                                        <p className="text-sm break-words text-muted-foreground">
                                                            {addressLines(result).join(
                                                                ', ',
                                                            )}
                                                        </p>
                                                    ) : (
                                                        <>
                                                            <p className="text-sm break-words text-muted-foreground">
                                                                {[
                                                                    result.email,
                                                                    result.phone,
                                                                ]
                                                                    .filter(Boolean)
                                                                    .join(' · ') ||
                                                                    'Nog geen e-mail of telefoon'}
                                                            </p>
                                                            {result.archivedAt && (
                                                                <StatusPill tone="neutral">
                                                                    Gearchiveerd
                                                                </StatusPill>
                                                            )}
                                                            {result.kind === 'person' &&
                                                                !result.profileComplete && (
                                                                    <p className="text-xs text-muted-foreground">
                                                                        Contactgegevens
                                                                        nog aanvullen
                                                                    </p>
                                                                )}
                                                        </>
                                                    )}
                                                </div>
                                            </div>
                                            <Button
                                                asChild
                                                variant="ghost"
                                                className="min-h-11"
                                            >
                                                <Link href={href}>
                                                    {isAddress
                                                        ? 'Adres bekijken'
                                                        : 'Fiche openen'}
                                                    <ArrowRight
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                </Link>
                                            </Button>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </ModuleList>
                )}
                <div className="flex flex-wrap justify-between gap-3">
                    {currentCursor && (
                        <Button asChild variant="outline">
                            <Link
                                href={`${base}${returnQuery ? `?${returnQuery}` : ''}`}
                                preserveScroll
                            >
                                Eerste resultaten
                            </Link>
                        </Button>
                    )}
                    {contacts.nextCursor && (
                        <Button asChild variant="outline">
                            <Link
                                href={`${base}?${catalogQuery(filters, contacts.nextCursor)}`}
                                preserveScroll
                            >
                                Volgende resultaten
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
        </>
    );
}
