import { NavigationTrail } from '@/components/navigation-trail';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { StatusPill } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import {
    ArrowLeft,
    Building2,
    Mail,
    MapPin,
    Phone,
    UserRound,
    UsersRound,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { Organisation } from '@/components/access/types';
import { CatalogAccess } from '@/components/contacts/catalog-access';
import { CatalogAction } from '@/components/contacts/catalog-action';
import { CatalogAddresses } from '@/components/contacts/catalog-addresses';
import { CatalogExtension } from '@/components/contacts/catalog-extension';
import { catalogPanel } from '@/components/contacts/catalog-fields';
import { CatalogForm } from '@/components/contacts/catalog-form';
import { CatalogRelations } from '@/components/contacts/catalog-relations';
import { CatalogParent } from '@/components/contacts/catalog-parent';
import { CatalogPagination } from '@/components/contacts/catalog-pagination';
import { CatalogRecheckProvider } from '@/components/contacts/catalog-recheck';
import { CatalogTabs } from '@/components/contacts/catalog-tabs';
import { addressLines, kindLabels } from '@/components/contacts/catalog-types';
import type {
    CatalogAccessData,
    CatalogAddress,
    CatalogContact,
    CatalogPermissions,
    CatalogParentRelation,
    CatalogRelation,
} from '@/components/contacts/catalog-types';
import type { ContactExtensionDescriptor } from '@/lib/contact-extensions';

type Props = {
    organisation: Organisation;
    contact: CatalogContact;
    addresses: CatalogAddress[];
    relations: CatalogRelation[];
    counts: { addresses: number; relatedContacts: number };
    parentRelation: CatalogParentRelation | null;
    pagination: {
        addresses: { nextCursor: string | null };
        relations: { nextCursor: string | null };
    };
    can: CatalogPermissions;
    accessData?: CatalogAccessData | null;
    extensions?: ContactExtensionDescriptor[];
};

export function catalogReturnUrl(base: string, value: string | null) {
    if (!value || value.includes('\\') || !value.startsWith(base)) return base;
    const suffix = value.slice(base.length);
    return suffix === '' || suffix.startsWith('?') ? value : base;
}

export function catalogTabId(hash: string) {
    const value = hash.replace(/^#/, '');
    if (['security', 'groups', 'app-rights'].includes(value)) return 'access';
    return value === 'general' || !value ? 'overview' : value;
}

export function catalogLocationTab(search: string, hash: string) {
    const params = new URLSearchParams(search);
    return catalogTabId(
        hash ||
            params.get('section') ||
            (params.has('address') || params.has('addressCursor')
                ? 'addresses'
                : params.has('relationCursor')
                  ? 'relations'
                  : ''),
    );
}

export default function CatalogShow({
    organisation,
    contact,
    addresses,
    relations,
    counts,
    parentRelation,
    pagination,
    can,
    accessData,
    extensions = [],
}: Props) {
    const { url } = usePage();
    const readBase = `/organisations/${organisation.id}/contacts`;
    const lookupBase = `/organisations/${organisation.id}/contact-catalog`;
    const mutationBase = `${lookupBase}/${contact.id}`;
    const accountBase = `${readBase}/${contact.id}`;
    const [selected, setSelected] = useState(() =>
        typeof window === 'undefined'
            ? 'overview'
            : catalogLocationTab(window.location.search, window.location.hash),
    );
    const [editing, setEditing] = useState(false);
    const [blocked, setBlocked] = useState<string[]>([]);
    const [notice, setNotice] = useState<string | null>(null);
    const [epoch, setEpoch] = useState(0);
    const [confirmedRead, setConfirmedRead] = useState(0);
    const [recheckStatus, setRecheckStatus] = useState<
        'current' | 'checking' | 'unavailable' | 'revoked' | 'update-required'
    >('current');
    const [readRevoked, setReadRevoked] = useState(false);
    const retryRecheck = useRef<(() => void) | null>(null);
    const identity = `${organisation.id}:${contact.id}`;
    const currentIdentity = useRef(identity);
    currentIdentity.current = identity;
    const rechecking = recheckStatus !== 'current';
    const active = !contact.archivedAt;
    const accessVisible =
        active &&
        contact.kind === 'person' &&
        can.viewAccess &&
        Boolean(accessData);
    const available = extensions.filter(
        (extension) =>
            extension.kinds.includes(contact.kind) &&
            !blocked.includes(extension.id),
    );
    const tabs = [
        { id: 'overview', label: 'Overzicht' },
        { id: 'relations', label: 'Relaties' },
        { id: 'addresses', label: 'Adressen' },
        ...(accessVisible
            ? [{ id: 'access', label: 'Toegang en rechten' }]
            : []),
        ...available.map((extension) => ({
            id: `app-${extension.id}`,
            label: extension.label,
        })),
    ];
    const current = tabs.some((tab) => tab.id === selected)
        ? selected
        : 'overview';
    const extension = available.find((item) => `app-${item.id}` === current);
    const Icon = contact.kind === 'person' ? UserRound : Building2;
    const returnTo =
        typeof window === 'undefined'
            ? readBase
            : catalogReturnUrl(
                  readBase,
                  new URLSearchParams(window.location.search).get('returnTo'),
              );
    const select = useCallback((id: string) => {
        setSelected(id);
        const params = new URLSearchParams(window.location.search);
        if (['overview', 'relations', 'addresses', 'access'].includes(id)) {
            params.set('section', id);
        } else {
            params.delete('section');
        }
        const query = params.toString();
        window.history.replaceState(
            window.history.state,
            '',
            window.location.pathname + (query ? `?${query}` : '') + '#' + id,
        );
    }, []);
    useEffect(() => {
        const update = () =>
            setSelected(
                catalogLocationTab(
                    window.location.search,
                    window.location.hash,
                ),
            );
        update();
        window.addEventListener('hashchange', update);
        return () => window.removeEventListener('hashchange', update);
    }, [url]);
    useEffect(() => {
        setEditing(false);
        setBlocked([]);
        setNotice(null);
        setRecheckStatus('current');
        setReadRevoked(false);
        setConfirmedRead(0);
        setSelected(
            catalogLocationTab(window.location.search, window.location.hash),
        );
    }, [contact.id, organisation.id]);
    useEffect(() => {
        let pending = false;
        let mounted = true;
        let failed = false;
        let generation = 0;
        let cancel: (() => void) | undefined;
        let stopLocation: (() => void) | undefined;
        const recheck = (explicit = false) => {
            if (
                document.visibilityState !== 'visible' ||
                pending ||
                (failed && !explicit)
            )
                return;
            pending = true;
            const request = ++generation;
            let outcomeHandled = false;
            const isCurrent = () =>
                mounted &&
                currentIdentity.current === identity &&
                request === generation;
            const unavailable = (revoked = false) => {
                if (!isCurrent() || outcomeHandled) return;
                outcomeHandled = true;
                failed = true;
                if (revoked) setReadRevoked(true);
                setRecheckStatus(revoked ? 'revoked' : 'unavailable');
            };
            setRecheckStatus('checking');
            setEpoch((value) => value + 1);
            stopLocation = router.on('location', (event) => {
                if (
                    !pending ||
                    !isCurrent() ||
                    outcomeHandled ||
                    !event.detail.versionChange ||
                    event.detail.url.origin !== window.location.origin ||
                    event.detail.url.pathname !== accountBase
                )
                    return;
                outcomeHandled = true;
                failed = true;
                setRecheckStatus('update-required');
                return false;
            });
            router.reload({
                onCancelToken: (token) => {
                    cancel = () => token.cancel();
                },
                onSuccess: (page) => {
                    if (isCurrent() && !outcomeHandled) {
                        const refreshed = page.props as Partial<Props>;
                        if (
                            page.component !== 'contacts/catalog-show' ||
                            `${refreshed.organisation?.id}:${refreshed.contact?.id}` !==
                                identity
                        ) {
                            unavailable(true);
                            return;
                        }
                        outcomeHandled = true;
                        failed = false;
                        setBlocked([]);
                        setReadRevoked(false);
                        setRecheckStatus('current');
                        setConfirmedRead((value) => value + 1);
                    }
                },
                onError: () => unavailable(),
                onHttpException: ({ status }) => {
                    unavailable([401, 403, 404, 419].includes(status));
                    return false;
                },
                onNetworkError: () => {
                    unavailable();
                    return false;
                },
                onCancel: () => unavailable(),
                onFinish: () => {
                    if (isCurrent()) {
                        if (!outcomeHandled) unavailable();
                        pending = false;
                        stopLocation?.();
                    }
                },
            });
        };
        const automaticRecheck = () => recheck();
        retryRecheck.current = () => recheck(true);
        window.addEventListener('focus', automaticRecheck);
        document.addEventListener('visibilitychange', automaticRecheck);
        const timer = window.setInterval(automaticRecheck, 60_000);
        return () => {
            mounted = false;
            generation++;
            cancel?.();
            stopLocation?.();
            retryRecheck.current = null;
            window.clearInterval(timer);
            window.removeEventListener('focus', automaticRecheck);
            document.removeEventListener('visibilitychange', automaticRecheck);
        };
    }, [identity, accountBase]);
    function unavailable(id: string) {
        setBlocked((values) => [...values, id]);
        setNotice(
            'Dit app-onderdeel is niet meer beschikbaar met je huidige toegang.',
        );
        select('overview');
    }
    return (
        <CatalogRecheckProvider
            key={identity}
            value={{ blocked: rechecking || readRevoked, confirmedRead }}
        >
            <NavigationTrail contact={rechecking || readRevoked ? undefined : {
                name: contact.displayName,
                tab: current === 'overview' ? (editing ? 'Bewerken' : undefined) : tabs.find((entry) => entry.id === current)?.label,
                returnTo,
                overview: () => { setEditing(false); select('overview'); },
            }} />
            <Head
                title={
                    rechecking || readRevoked
                        ? 'Contacten'
                        : `${contact.displayName} · ${organisation.name}`
                }
            />
            <div className="w-full min-w-0 max-w-none space-y-4 p-3 wrap-anywhere sm:p-5">
                <Link
                    href={returnTo}
                    className="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    Terug naar contacten
                </Link>
                {rechecking && (
                    <section
                        role={recheckStatus === 'checking' ? 'status' : 'alert'}
                        className={`${catalogPanel} space-y-3`}
                    >
                        <p>
                            {recheckStatus === 'checking'
                                ? 'Je huidige toegang controleren…'
                                : recheckStatus === 'revoked'
                                  ? 'Deze contactfiche is niet meer beschikbaar met je huidige toegang. Meld je zo nodig opnieuw aan.'
                                  : recheckStatus === 'update-required'
                                    ? 'Er is een nieuwe versie van de applicatie beschikbaar. Vernieuw deze pagina om verder te gaan.'
                                    : 'Je toegang kon niet worden gecontroleerd. De fiche blijft verborgen. Probeer opnieuw zodra de verbinding hersteld is.'}
                        </p>
                        {recheckStatus === 'unavailable' && !readRevoked && (
                            <p>Je niet-opgeslagen invoer blijft bewaard.</p>
                        )}
                        {recheckStatus === 'update-required' ? (
                            <>
                                <p>
                                    Bij het vernieuwen gaat niet-opgeslagen
                                    invoer verloren. De pagina wordt pas
                                    vernieuwd als je op de knop klikt.
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11"
                                    onClick={() => window.location.reload()}
                                >
                                    Pagina vernieuwen
                                </Button>
                            </>
                        ) : recheckStatus !== 'checking' ? (
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11"
                                onClick={() => retryRecheck.current?.()}
                            >
                                Opnieuw controleren
                            </Button>
                        ) : null}
                    </section>
                )}
                {!readRevoked && (
                    <div
                        className="space-y-6"
                        hidden={rechecking}
                        inert={rechecking}
                    >
                        <header className={`${catalogPanel} space-y-5`}>
                            <div className="flex flex-col items-start justify-between gap-5 sm:flex-row sm:flex-wrap">
                                <div className="flex w-full min-w-0 items-start gap-3 sm:w-auto sm:flex-[1_1_19rem] sm:gap-4">
                                    <div className="shrink-0 rounded-xl bg-accent p-2.5 text-primary sm:p-4">
                                        <Icon
                                            className="size-5 sm:size-7"
                                            aria-hidden="true"
                                        />
                                    </div>
                                    <div className="min-w-0">
                                        <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            {kindLabels[contact.kind]} ·{' '}
                                            {organisation.name}
                                        </p>
                                        <h1 className="mt-1 text-2xl font-bold tracking-tight break-words sm:text-3xl">
                                            {contact.displayName}
                                        </h1>
                                        <div className="mt-3 flex flex-wrap gap-2">
                                            {contact.archivedAt && (
                                                <StatusPill tone="neutral">
                                                    Gearchiveerd
                                                </StatusPill>
                                            )}
                                            {!contact.email && !contact.address.street && counts.addresses === 0 && (
                                                <StatusPill tone="warning">
                                                    Geen adres of e-mail
                                                </StatusPill>
                                            )}
                                            {contact.kind === 'company' && !contact.companyNumber && !contact.vatNumber && (
                                                <StatusPill tone="warning">
                                                    Geen ondernemings- of btw-nummer
                                                </StatusPill>
                                            )}
                                        </div>
                                    </div>
                                </div>
                                <div className="flex min-w-0 max-w-full flex-wrap gap-2">
                                    {can.edit && active && (
                                        <Button
                                            type="button"
                                            className="min-h-11"
                                            onClick={() => {
                                                select('overview');
                                                setEditing(true);
                                            }}
                                        >
                                            Gegevens aanpassen
                                        </Button>
                                    )}
                                    {can.archive && (
                                        <CatalogAction
                                            label={
                                                active
                                                    ? 'Archiveren'
                                                    : 'Contact herstellen'
                                            }
                                            description={
                                                active
                                                    ? 'De fiche verdwijnt uit het actieve overzicht. Eerst moeten actieve aanmeldtoegang en open uitnodigingen worden beëindigd. Relaties en gegevens blijven bewaard.'
                                                    : 'De fiche wordt opnieuw actief. Eerdere aanmeldtoegang en rechten worden hierdoor niet opnieuw ingeschakeld.'
                                            }
                                            url={`${mutationBase}/${active ? 'archive' : 'restore'}`}
                                            version={contact.version}
                                        />
                                    )}
                                </div>
                            </div>
                            <div className="flex flex-wrap gap-x-6 gap-y-3 border-t border-border pt-4 text-sm text-muted-foreground">
                                {contact.email && (
                                    <span className="flex min-w-0 items-center gap-2 break-all">
                                        <Mail
                                            className="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        {contact.email}
                                    </span>
                                )}
                                {contact.phone && (
                                    <span className="flex min-w-0 items-center gap-2">
                                        <Phone
                                            className="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        {contact.phone}
                                    </span>
                                )}
                                {contact.address.city && (
                                    <span className="flex min-w-0 items-center gap-2">
                                        <MapPin
                                            className="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        {contact.address.city}
                                    </span>
                                )}
                            </div>
                        </header>
                        <div
                            className="flex flex-wrap gap-3"
                            aria-label="Gekoppelde gegevens"
                        >
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 gap-3 bg-card"
                                onClick={() => select('relations')}
                                aria-label={`Gerelateerde contacten: ${counts.relatedContacts}`}
                            >
                                <UsersRound
                                    className="size-4 text-primary"
                                    aria-hidden="true"
                                />
                                <span>Relaties</span>
                                <span className="rounded-md bg-accent px-2 py-1 font-bold tabular-nums">
                                    {counts.relatedContacts}
                                </span>
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 gap-3 bg-card"
                                onClick={() => select('addresses')}
                                aria-label={`Adressen: ${counts.addresses}`}
                            >
                                <MapPin
                                    className="size-4 text-primary"
                                    aria-hidden="true"
                                />
                                <span>Adressen</span>
                                <span className="rounded-md bg-accent px-2 py-1 font-bold tabular-nums">
                                    {counts.addresses}
                                </span>
                            </Button>
                        </div>
                        {notice && (
                            <p
                                role="status"
                                className="rounded-xl border border-border bg-accent p-4 text-sm"
                            >
                                {notice}
                            </p>
                        )}
                        <CatalogTabs
                            tabs={tabs}
                            selected={current}
                            onSelect={select}
                        >
                            {current === 'overview' && (
                                <>
                                    {editing && can.edit && active ? (
                                        <div className={catalogPanel}>
                                            <CatalogForm
                                                url={mutationBase}
                                                lookupBase={lookupBase}
                                                contact={contact}
                                                onCancel={() =>
                                                    setEditing(false)
                                                }
                                                onSaved={() =>
                                                    setEditing(false)
                                                }
                                            />
                                        </div>
                                    ) : (
                                        <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-3">
                                            <section
                                                className={`${catalogPanel} space-y-5 lg:col-span-2`}
                                            >
                                                <h2 className="text-xl font-bold">
                                                    Contactgegevens
                                                </h2>
                                                <dl className="grid grid-cols-1 gap-5 text-sm sm:grid-cols-2 xl:grid-cols-3">
                                                    {[
                                                        [
                                                            contact.kind ===
                                                            'person'
                                                                ? 'Naam'
                                                                : 'Naam van de organisatie',
                                                            contact.displayName,
                                                        ],
                                                        ...(contact.kind === 'company'
                                                            ? [
                                                                  ['Ondernemingsnummer', contact.companyNumber],
                                                                  ['Btw-nummer', contact.vatNumber],
                                                              ]
                                                            : []),
                                                        [
                                                            'E-mailadres',
                                                            contact.email,
                                                        ],
                                                        [
                                                            'Telefoonnummer',
                                                            contact.phone,
                                                        ],
                                                        [
                                                            'Taal',
                                                            {
                                                                nl: 'Nederlands',
                                                                fr: 'Frans',
                                                                en: 'Engels',
                                                            }[contact.locale] ??
                                                                contact.locale,
                                                        ],
                                                    ].map(([label, value]) => (
                                                        <div key={label} className="min-w-0">
                                                            <dt className="text-muted-foreground">
                                                                {label}
                                                            </dt>
                                                            <dd className="mt-1 font-medium break-words">
                                                                {value ||
                                                                    'Nog niet ingevuld'}
                                                            </dd>
                                                        </div>
                                                    ))}
                                                </dl>
                                                <div className="border-t border-border pt-5">
                                                    <h3 className="text-sm text-muted-foreground">
                                                        Hoofdadres
                                                    </h3>
                                                    {addressLines(
                                                        contact.address,
                                                    ).length ? (
                                                        <address className="mt-1 text-sm leading-6 not-italic">
                                                            {addressLines(
                                                                contact.address,
                                                            ).map(
                                                                (
                                                                    line,
                                                                    index,
                                                                ) => (
                                                                    <div
                                                                        key={
                                                                            index
                                                                        }
                                                                    >
                                                                        {line}
                                                                    </div>
                                                                ),
                                                            )}
                                                        </address>
                                                    ) : (
                                                        <p className="mt-1 text-sm">
                                                            Nog geen hoofdadres
                                                            ingevuld
                                                        </p>
                                                    )}
                                                </div>
                                                {accessData?.ownProfileUrl && (
                                                    <Button
                                                        asChild
                                                        variant="outline"
                                                    >
                                                        <Link
                                                            href={
                                                                accessData.ownProfileUrl
                                                            }
                                                        >
                                                            Mijn gegevens
                                                            aanpassen
                                                        </Link>
                                                    </Button>
                                                )}
                                            </section>
                                            <aside className="min-w-0 space-y-5">
                                                <section
                                                    className={`${catalogPanel} space-y-3`}
                                                >
                                                    <h2 className="font-bold">
                                                        Apps bij dit contact
                                                    </h2>
                                                    {available.length ? (
                                                        <div className="flex flex-col gap-2">
                                                            {available.map(
                                                                (item) => (
                                                                    <Button
                                                                        key={
                                                                            item.id
                                                                        }
                                                                        type="button"
                                                                        variant="outline"
                                                                        className="h-auto min-h-11 max-w-full justify-start text-left whitespace-normal"
                                                                        onClick={() =>
                                                                            select(
                                                                                `app-${item.id}`,
                                                                            )
                                                                        }
                                                                    >
                                                                        {
                                                                            item.label
                                                                        }
                                                                    </Button>
                                                                ),
                                                            )}
                                                        </div>
                                                    ) : (
                                                        <p className="text-sm leading-6 text-muted-foreground">
                                                            Er zijn momenteel
                                                            geen app-onderdelen
                                                            beschikbaar voor
                                                            deze fiche.
                                                            Gekoppelde apps
                                                            kunnen hier later
                                                            hun eigen gegevens
                                                            tonen.
                                                        </p>
                                                    )}
                                                </section>
                                            </aside>
                                        </div>
                                    )}
                                </>
                            )}
                            {current === 'relations' && (
                                <>
                                    {contact.kind === 'branch' &&
                                        parentRelation && (
                                            <CatalogParent
                                                parent={parentRelation}
                                                base={mutationBase}
                                                lookupBase={lookupBase}
                                                readBase={readBase}
                                                canChange={
                                                    active &&
                                                    can.manageRelations &&
                                                    can.lookup === true
                                                }
                                            />
                                        )}
                                    <CatalogRelations
                                        key={contact.id}
                                        contact={contact}
                                        relations={relations}
                                        base={mutationBase}
                                        lookupBase={lookupBase}
                                        readBase={readBase}
                                        canManage={
                                            active && can.manageRelations
                                        }
                                        canLookup={can.lookup === true}
                                        canCreate={can.create}
                                    />
                                    <CatalogPagination
                                        base={accountBase}
                                        kind="relations"
                                        nextCursor={
                                            pagination.relations.nextCursor
                                        }
                                    />
                                </>
                            )}
                            {current === 'addresses' && (
                                <>
                                    <CatalogAddresses
                                        key={contact.id}
                                        contact={contact}
                                        addresses={addresses}
                                        base={mutationBase}
                                        canManage={
                                            active && can.manageAddresses
                                        }
                                        canEditPrimary={active && can.edit}
                                    />
                                    <CatalogPagination
                                        base={accountBase}
                                        kind="addresses"
                                        nextCursor={
                                            pagination.addresses.nextCursor
                                        }
                                    />
                                </>
                            )}
                            {current === 'access' &&
                                accessVisible &&
                                accessData && (
                                    <>
                                        {rechecking && (
                                            <p
                                                role="status"
                                                className={`${catalogPanel} text-muted-foreground`}
                                            >
                                                Je huidige toegang controleren…
                                            </p>
                                        )}
                                        <div
                                            hidden={rechecking}
                                            inert={rechecking}
                                        >
                                            <CatalogAccess
                                                key={`${organisation.id}:${contact.id}`}
                                                contact={contact}
                                                data={accessData}
                                                organisationId={organisation.id}
                                                base={accountBase}
                                            />
                                        </div>
                                    </>
                                )}
                            {extension &&
                                (rechecking ? (
                                    <p
                                        role="status"
                                        className={`${catalogPanel} text-muted-foreground`}
                                    >
                                        Je huidige toegang controleren…
                                    </p>
                                ) : (
                                    <CatalogExtension
                                        key={`${organisation.id}:${contact.id}:${extension.id}`}
                                        descriptor={extension}
                                        contactId={contact.id}
                                        organisationId={organisation.id}
                                        epoch={epoch}
                                        onUnavailable={unavailable}
                                    />
                                ))}
                        </CatalogTabs>
                    </div>
                )}
            </div>
        </CatalogRecheckProvider>
    );
}
