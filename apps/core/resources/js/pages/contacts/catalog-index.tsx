import { Head, Link, router, useRemember } from '@inertiajs/react';
import { EmptyState, SectionHeading, StatusPill } from '@kampilo/ui';
import { ModuleTotals } from '@kampilo/ui/components/module-overview';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import {
    ArrowRight,
    Building2,
    ContactRound,
    Copy,
    FilePenLine,
    Mail,
    MapPin,
    Phone,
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
    quality?: 'duplicate' | 'incomplete' | '';
    search?: string;
    kind?: ContactKind | '';
    status?: 'active' | 'archived' | 'all';
};
type Props = {
    organisation: Organisation;
    contacts: {
        data: CatalogResult[];
        nextCursor: string | null;
        totals: { total: number; duplicate: number; incomplete: number };
    };
    filters?: Filters;
    can: CatalogPermissions;
};

export function catalogQuery(filters: Filters, cursor?: string) {
    const query = new URLSearchParams();
    if (filters.search) query.set('search', filters.search);
    if (filters.kind) query.set('kind', filters.kind);
    if (filters.status && filters.status !== 'active')
        query.set('status', filters.status);
    if (filters.quality) query.set('quality', filters.quality);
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
    function selectQuality(quality: Filters['quality']) {
        const query = catalogQuery({ ...filters, quality });
        router.get(query ? `${base}?${query}` : base, {}, {
            preserveScroll: true,
            preserveState: true,
        });
    }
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
            <div className="@container w-full min-w-0 max-w-none space-y-4 p-3 sm:p-5">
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
                    className="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4 shadow-sm"
                    onSubmit={(event) => {
                        event.preventDefault();
                        router.get(
                            base,
                            {
                                search: draft.search.trim(),
                                ...(draft.kind ? { kind: draft.kind } : {}),
                                status: draft.status,
                                ...(filters.quality ? { quality: filters.quality } : {}),
                            },
                            {
                                preserveState: true,
                                preserveScroll: true,
                                replace: true,
                            },
                        );
                    }}
                >
                    <div className="min-w-0 basis-full space-y-2 sm:min-w-48 sm:flex-1">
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
                <ModuleTotals
                    label="Contacten binnen de huidige zoekopdracht"
                    totals={[
                        {
                            label: 'Totaal',
                            value: contacts.totals.total,
                            icon: ContactRound,
                            tone: 'primary',
                            selected: !filters.quality,
                            onSelect: () => selectQuality(''),
                        },
                        {
                            label: 'Mogelijk dubbel',
                            value: contacts.totals.duplicate,
                            icon: Copy,
                            tone: 'attention',
                            selected: filters.quality === 'duplicate',
                            onSelect: () => selectQuality('duplicate'),
                        },
                        {
                            label: 'Onvolledig',
                            value: contacts.totals.incomplete,
                            icon: FilePenLine,
                            tone: 'ready',
                            selected: filters.quality === 'incomplete',
                            onSelect: () => selectQuality('incomplete'),
                        },
                    ]}
                />
                <div aria-live="polite" className="empty:hidden space-y-1 text-sm text-muted-foreground [overflow-wrap:anywhere]">
                    {filters.search && (
                        <p>Resultaten voor “{filters.search}”. Elk contact telt één keer, ook bij meerdere adressen.</p>
                    )}
                    {filters.quality === 'duplicate' && (
                        <p>Contacten van hetzelfde type met dezelfde naam of bedrijven met hetzelfde nummer. Controleer de fiches voor je iets wijzigt.</p>
                    )}
                    {filters.quality === 'incomplete' && (
                        <p>Hier zie je contacten zonder adres én zonder e-mail. Bedrijven zonder ondernemingsnummer én zonder btw-nummer staan hier ook.</p>
                    )}
                </div>
                {contacts.data.length === 0 ? (
                    <EmptyState title={filters.quality === 'duplicate'
                        ? 'Geen mogelijke dubbels gevonden'
                        : filters.quality === 'incomplete'
                          ? 'Geen onvolledige fiches gevonden'
                          : 'Geen contacten gevonden'}>
                        {filters.quality
                            ? 'Kies Totaal om alle contacten binnen je zoekopdracht te bekijken.'
                            : 'Pas je zoekopdracht of filters aan.'}
                    </EmptyState>
                ) : (
                    <ul className="grid min-w-0 grid-cols-1 gap-3 @min-[38rem]:grid-cols-2 @min-[58rem]:grid-cols-3 @min-[78rem]:grid-cols-4">
                        {contacts.data.map((result) => (
                            <ContactCard
                                key={`${result.resultType}:${result.id}`}
                                result={result}
                                base={base}
                                returnTo={returnTo}
                            />
                        ))}
                    </ul>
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

function ContactCard({
    result, base, returnTo,
}: {
    result: CatalogResult;
    base: string;
    returnTo: string;
}) {
    const isAddress = result.resultType === 'address';
    const owner = isAddress ? result.ownerContact : result;
    const Icon = isAddress ? MapPin : owner.kind === 'person' ? UserRound : Building2;
    const href = `${base}/${owner.id}?returnTo=${encodeURIComponent(returnTo)}${isAddress ? `&section=addresses&address=${encodeURIComponent(result.id)}#addresses` : ''}`;
    const address = addressLines(isAddress ? result : result.address).join(', ');

    return (
        <li className="min-w-0">
            <Link
                href={href}
                className="group flex h-full min-w-0 flex-col gap-3 rounded-xl border border-border bg-card p-4 text-sm shadow-xs transition hover:border-primary hover:shadow-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [overflow-wrap:anywhere]"
            >
                <div className="flex min-w-0 items-start gap-3">
                    <span className="shrink-0 rounded-xl bg-accent p-2.5 text-primary">
                        <Icon className="size-5" aria-hidden="true" />
                    </span>
                    <div className="min-w-0">
                        <h2 className="text-base font-semibold leading-snug text-primary-text">
                            {isAddress ? result.label : result.displayName}
                        </h2>
                        <p className="text-muted-foreground">
                            {isAddress
                                ? `Adres · ${purposeLabels[result.purpose]} · ${owner.displayName}`
                                : kindLabels[result.kind]}
                        </p>
                    </div>
                </div>
                <div className="grid min-w-0 gap-1 text-muted-foreground">
                    {!isAddress && result.email && (
                        <p className="flex min-w-0 items-start gap-2">
                            <Mail aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
                            <span className="min-w-0">{result.email}</span>
                        </p>
                    )}
                    {!isAddress && result.phone && (
                        <p className="flex min-w-0 items-start gap-2">
                            <Phone aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
                            <span className="min-w-0">{result.phone}</span>
                        </p>
                    )}
                    {address && (
                        <p className="flex min-w-0 items-start gap-2">
                            <MapPin aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
                            <span className="min-w-0">{address}</span>
                        </p>
                    )}
                </div>
                {!isAddress && (result.archivedAt || result.isDuplicate || result.isIncomplete) && (
                    <div className="flex flex-wrap gap-1.5">
                        {result.archivedAt && <StatusPill>Gearchiveerd</StatusPill>}
                        {result.isDuplicate && <StatusPill tone="warning">Mogelijk dubbel</StatusPill>}
                        {result.missingContact && <StatusPill>Geen adres of e-mail</StatusPill>}
                        {result.missingNumbers && <StatusPill>Geen ondernemings- of btw-nummer</StatusPill>}
                    </div>
                )}
                <span className="mt-auto flex items-center justify-between gap-2 border-t pt-3 font-medium text-primary-text group-hover:underline">
                    {isAddress ? 'Adres bekijken' : 'Fiche openen'}
                    <ArrowRight className="size-4 shrink-0" aria-hidden="true" />
                </span>
            </Link>
        </li>
    );
}
