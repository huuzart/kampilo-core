import { Head, Link, useForm } from '@inertiajs/react';
import { EmptyState, SectionHeading, StatusPill } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@kampilo/ui/components/dialog';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { ArrowLeft, Globe, ShieldCheck } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { DnsInstructions } from '@/components/domains/dns-instructions';
import InputError from '@/components/input-error';
import { domainHostnameInput } from '@/lib/domain-dns';

type Domain = {
    id: string;
    hostname: string;
    revision: number;
    status: string;
    ownershipVerified: boolean;
    hostingVerified: boolean;
    createdAt: string;
    updatedAt: string;
    txt: { name: string; value: string };
    cname: { name: string; value: string };
    verificationRequested: boolean;
    controlStatus: 'not_confirmed';
    challengeExpiresAt: string;
    verificationError: string | null;
};

type Props = {
    organisation: { id: string; name: string };
    domains: Domain[];
    canManage: boolean;
    mfaReady?: boolean;
    help: { verification: string; activation: string };
};

function DomainRemovalDialog({
    domain,
    organisationId,
    mfaReady,
    onClose,
    onSaved,
}: {
    domain: Domain;
    organisationId: string;
    mfaReady?: boolean;
    onClose: () => void;
    onSaved: (hostname: string) => void;
}) {
    const form = useForm(() => ({
        revision: domain.revision,
        idempotency_key: crypto.randomUUID(),
    }));
    const [failure, setFailure] = useState<string | null>(null);
    const submitting = useRef(false);
    const errors = form.errors as Record<string, string>;
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing && !submitting.current) onClose();
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Webadres verwijderen?</DialogTitle>
                    <DialogDescription>
                        Je stopt de aanvraag en DNS-controle voor{' '}
                        <strong className="break-all">{domain.hostname}</strong>
                        . Je standaardadres blijft bereikbaar. Eventuele
                        DNS-records verwijder je zelf bij je provider.
                    </DialogDescription>
                </DialogHeader>
                {(failure || Object.keys(errors).length > 0) && (
                    <div
                        role="alert"
                        className="space-y-2 text-sm text-destructive"
                    >
                        {failure && <p>{failure}</p>}
                        {Object.entries(errors).map(([field, message]) => (
                            <InputError key={field} message={message} />
                        ))}
                    </div>
                )}
                {(mfaReady === false || errors.mfa) && (
                    <aside className="space-y-2 rounded-lg border border-border bg-muted p-4 text-sm">
                        <p>
                            Bevestig eerst je MFA om dit webadres te
                            verwijderen.
                        </p>
                        <Link
                            href={
                                '/settings/mfa/confirm?return_to=' +
                                encodeURIComponent(
                                    '/organisations/' +
                                        organisationId +
                                        '/domains',
                                )
                            }
                            className="inline-flex min-h-11 items-center font-medium underline"
                        >
                            MFA opnieuw bevestigen
                        </Link>
                    </aside>
                )}
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        disabled={form.processing}
                        onClick={() => {
                            if (!submitting.current) onClose();
                        }}
                    >
                        Annuleren
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        className="min-h-11"
                        disabled={form.processing || mfaReady === false}
                        onClick={() => {
                            if (
                                submitting.current ||
                                form.processing ||
                                mfaReady === false
                            )
                                return;
                            submitting.current = true;
                            setFailure(null);
                            form.delete(
                                '/organisations/' +
                                    organisationId +
                                    '/domains/' +
                                    domain.id,
                                {
                                    preserveScroll: true,
                                    onHttpException: (response) => {
                                        setFailure(
                                            response.status === 419
                                                ? 'Je sessie is verlopen. Vernieuw deze pagina en meld zo nodig opnieuw aan.'
                                                : response.status === 403
                                                  ? 'Je hebt nu geen toestemming om dit webadres te verwijderen. Controleer je accountbeveiliging en toegang.'
                                                  : response.status === 409
                                                    ? 'Deze aanvraag is intussen gewijzigd. Vernieuw de pagina en controleer de huidige status voordat je opnieuw verwijdert.'
                                                    : 'Het verwijderen is nog niet bevestigd. Vernieuw de pagina om de huidige status te controleren voordat je opnieuw probeert.',
                                        );
                                        return false;
                                    },
                                    onNetworkError: () => {
                                        setFailure(
                                            'De verbinding is onderbroken. Het verwijderen is nog niet bevestigd. Vernieuw de pagina om de huidige status te controleren voordat je opnieuw probeert.',
                                        );
                                        return false;
                                    },
                                    onSuccess: (page) => {
                                        const result =
                                            page.props as unknown as Props;
                                        if (
                                            page.component !==
                                                'organisations/domains' ||
                                            result.organisation?.id !==
                                                organisationId ||
                                            !result.domains?.some(
                                                (removed) =>
                                                    removed.id === domain.id &&
                                                    removed.status ===
                                                        'cancelled',
                                            )
                                        ) {
                                            setFailure(
                                                'Het verwijderen is nog niet bevestigd. Je aanvraag blijft zichtbaar totdat de opgeslagen status is bevestigd.',
                                            );
                                            return;
                                        }
                                        onSaved(domain.hostname);
                                    },
                                    onFinish: () => {
                                        submitting.current = false;
                                    },
                                },
                            );
                        }}
                    >
                        {form.processing
                            ? 'Webadres verwijderen…'
                            : 'Webadres verwijderen'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function DomainRequest({
    domain,
    organisationId,
    canManage,
    onRemove,
}: {
    domain: Domain;
    organisationId: string;
    canManage: boolean;
    onRemove: (domain: Domain) => void;
}) {
    const form = useForm(() => ({
        revision: domain.revision,
        idempotency_key: crypto.randomUUID(),
    }));
    const waitingForHosting = domain.status === 'awaiting_hosting';
    const expiry = new Date(domain.challengeExpiresAt).valueOf();
    const expired =
        !domain.ownershipVerified &&
        (domain.verificationError === 'challenge_expired' ||
            (Number.isFinite(expiry) && Date.now() >= expiry));
    const queued = domain.verificationRequested && !expired;
    const [failure, setFailure] = useState<string | null>(null);
    const errors = form.errors as Record<string, string>;
    return (
        <li className="min-w-0 space-y-5 rounded-xl border border-border bg-card p-5 shadow-sm sm:p-7">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <h3 className="text-lg font-semibold break-all">
                        {domain.hostname}
                    </h3>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Webadres voor deze organisatie
                    </p>
                </div>
                <StatusPill>
                    {waitingForHosting
                        ? 'Hosting voorbereiden'
                        : queued
                          ? 'Controle aangevraagd'
                          : 'Wacht op DNS'}
                </StatusPill>
            </div>
            <dl className="grid gap-4 text-sm sm:grid-cols-3">
                <div>
                    <dt className="text-muted-foreground">Domeineigendom</dt>
                    <dd className="mt-1 font-medium">
                        {domain.ownershipVerified
                            ? 'Bevestigd'
                            : 'Nog niet bevestigd'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Hosting en HTTPS</dt>
                    <dd className="mt-1 font-medium">
                        {domain.hostingVerified
                            ? 'Bevestigd'
                            : 'Nog niet bevestigd'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Kampilo Control</dt>
                    <dd className="mt-1 font-medium">
                        Overdracht nog niet bevestigd
                    </dd>
                </div>
            </dl>
            <DnsInstructions
                id={domain.id}
                hostname={domain.hostname}
                cname={domain.cname}
                txt={domain.txt}
                challengeExpiresAt={domain.challengeExpiresAt}
            />
            <div className="space-y-3">
                <div className="flex flex-wrap gap-3">
                    {canManage &&
                        !domain.hostingVerified &&
                        ['awaiting_dns', 'awaiting_hosting'].includes(
                            domain.status,
                        ) && (
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11"
                                disabled={form.processing}
                                onClick={() => onRemove(domain)}
                            >
                                Webadres verwijderen
                            </Button>
                        )}
                    {canManage && !domain.ownershipVerified && (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            disabled={form.processing || queued}
                            onClick={() => {
                                if (form.processing) return;
                                setFailure(null);
                                form.setData('revision', domain.revision);
                                form.post(
                                    `/organisations/${organisationId}/domains/${domain.id}/verification-requests`,
                                    {
                                        preserveScroll: true,
                                        onHttpException: () => {
                                            setFailure(
                                                'De controleaanvraag kon niet worden bevestigd. Vernieuw deze pagina om de huidige status te bekijken.',
                                            );
                                            return false;
                                        },
                                        onNetworkError: () => {
                                            setFailure(
                                                'De verbinding is onderbroken. Vernieuw deze pagina voordat je de controle opnieuw aanvraagt.',
                                            );
                                            return false;
                                        },
                                    },
                                );
                            }}
                        >
                            {form.processing
                                ? 'Controle aanvragen…'
                                : queued
                                  ? 'Controle staat in de wachtrij'
                                  : expired
                                    ? 'Nieuwe DNS-code aanvragen'
                                    : 'Controle aanvragen'}
                        </Button>
                    )}
                </div>
                {domain.verificationError && (
                    <p role="status" className="text-sm text-muted-foreground">
                        {domain.verificationError === 'challenge_expired'
                            ? 'De controlecode is verlopen. Vraag opnieuw een controle aan om nieuwe DNS-waarden te krijgen, pas het TXT-record aan en vraag daarna de controle opnieuw aan.'
                            : domain.verificationError === 'access_revoked'
                              ? 'De controle is gestopt omdat de benodigde toegang niet meer geldig is.'
                              : 'De DNS-controle is nog niet gelukt. Controleer de getoonde records; DNS-wijzigingen kunnen enige tijd nodig hebben. Kampilo probeert opnieuw zolang je aanvraag geldig is.'}
                    </p>
                )}
                {queued && (
                    <p role="status" className="text-sm text-muted-foreground">
                        De TXT-controle staat in de wachtrij. DNS-wijzigingen
                        kunnen enkele uren nodig hebben. Kampilo probeert
                        opnieuw zolang je code geldig is. Ververs deze pagina om
                        de actuele status te bekijken.
                    </p>
                )}
                {waitingForHosting && (
                    <p role="status" className="text-sm leading-relaxed">
                        Je domeineigendom is bevestigd. Het nieuwe adres is nog
                        niet actief: de CNAME, hostingkoppeling en HTTPS moeten
                        nog worden gecontroleerd. Deze inrichting gebeurt
                        voorlopig handmatig door Kampilo. Neem contact op met
                        Kampilo om deze stap af te ronden; blijf intussen je
                        bestaande werkruimte gebruiken.
                    </p>
                )}
                {failure && (
                    <p role="alert" className="text-sm text-destructive">
                        {failure}
                    </p>
                )}
                {errors.mfa && (
                    <Link
                        href={
                            '/settings/mfa/confirm?return_to=' +
                            encodeURIComponent(
                                '/organisations/' + organisationId + '/domains',
                            )
                        }
                        className="inline-flex min-h-11 items-center text-sm font-medium underline"
                    >
                        MFA opnieuw bevestigen
                    </Link>
                )}
                {Object.entries(errors).map(([field, message]) => (
                    <InputError key={field} message={message} />
                ))}
            </div>
        </li>
    );
}

export default function OrganisationDomains({
    organisation,
    domains,
    canManage,
    mfaReady,
    help,
}: Props) {
    const form = useForm(`domain-request:${organisation.id}`, () => ({
        hostname: '',
        idempotency_key: crypto.randomUUID(),
    }));
    const [saved, setSaved] = useState(false);
    const [removingDomain, setRemovingDomain] = useState<Domain | null>(null);
    const [removedHostname, setRemovedHostname] = useState<string | null>(null);
    const currentDomains = domains.filter(
        (domain) => domain.status !== 'cancelled',
    );
    const removedDomains = domains.filter(
        (domain) => domain.status === 'cancelled',
    );
    const [failure, setFailure] = useState<string | null>(null);
    useEffect(() => {
        if (saved) {
            const heading = document.getElementById('domain-requests-heading');
            heading?.scrollIntoView({ block: 'start' });
            heading?.focus({ preventScroll: true });
        }
    }, [saved, domains.length]);
    const errors = form.errors as Record<string, string>;
    return (
        <>
            <Head title={`${organisation.name} · Webadressen`} />
            <main className="mx-auto w-full max-w-5xl space-y-7 p-4 sm:p-8">
                <Link
                    href={`/organisations/${organisation.id}`}
                    className="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    Terug naar je werkruimte
                </Link>
                <SectionHeading
                    eyebrow={organisation.name}
                    title="Je eigen webadres."
                >
                    Een herkenbare ingang voor je team. Vraag een adres aan en
                    volg hier de inrichting.
                </SectionHeading>
                <aside className="flex gap-3 rounded-xl border border-border bg-accent p-5 text-accent-foreground">
                    <ShieldCheck
                        className="mt-0.5 size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <div className="space-y-2">
                        <p className="font-semibold">
                            Je bestaande werkruimte blijft bereikbaar.
                        </p>
                        <p className="text-sm leading-relaxed">
                            {help.activation}
                        </p>
                    </div>
                </aside>
                <section
                    aria-labelledby="domain-setup-heading"
                    className="space-y-3 rounded-xl border border-border bg-card p-5 text-sm sm:p-7"
                >
                    <h2 id="domain-setup-heading" className="text-xl font-bold">
                        Zo stel je je webadres in
                    </h2>
                    <ol className="list-decimal space-y-2 pl-5 leading-relaxed">
                        <li>
                            Vraag hieronder een subdomein aan, bijvoorbeeld
                            portal.jouworganisatie.be. Daarna verschijnen bij Je
                            webadressen de exacte CNAME- en TXT-records voor
                            jouw aanvraag. Er wordt nog geen DNS aangemaakt.
                        </li>
                        <li>
                            Voeg beide records toe bij jouw DNS-provider. De
                            CNAME verbindt je adres met Kampilo; de unieke
                            TXT-code bewijst je domeinbeheer.
                        </li>
                        <li>
                            Kies Controle aanvragen. Na bevestiging van de
                            TXT-code rondt Kampilo de hostingkoppeling en HTTPS
                            afzonderlijk af. Die stap gebeurt voorlopig
                            handmatig. Je huidige webadres blijft bereikbaar.
                        </li>
                    </ol>
                </section>
                {canManage && (
                    <form
                        className="space-y-5 rounded-xl border border-border bg-card p-5 shadow-sm sm:p-7"
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (form.processing) return;
                            setSaved(false);
                            setFailure(null);
                            const hostname = domainHostnameInput(
                                form.data.hostname,
                            );
                            form.setData('hostname', hostname);
                            form.transform((data) => ({ ...data, hostname }));
                            form.post(
                                `/organisations/${organisation.id}/domains`,
                                {
                                    preserveScroll: true,
                                    onError: () =>
                                        document
                                            .getElementById(
                                                'domain-request-feedback',
                                            )
                                            ?.focus(),
                                    onHttpException: (response) => {
                                        setFailure(
                                            response.status === 419
                                                ? 'Je sessie is verlopen. Vernieuw deze pagina en meld zo nodig opnieuw aan.'
                                                : response.status === 403
                                                  ? 'Je hebt nu geen toestemming om dit webadres aan te vragen. Controleer je accountbeveiliging en toegang.'
                                                  : response.status === 409
                                                    ? 'Dit webadres kan nu niet worden aangevraagd. Controleer je bestaande aanvragen of kies een ander vrij subdomein.'
                                                    : 'De aanvraag kon niet worden bevestigd. Vernieuw deze pagina om te controleren of ze is opgeslagen voordat je opnieuw probeert.',
                                        );
                                        return false;
                                    },
                                    onNetworkError: () => {
                                        setFailure(
                                            'De verbinding is onderbroken. Vernieuw deze pagina om te controleren of je aanvraag is opgeslagen voordat je opnieuw probeert.',
                                        );
                                        return false;
                                    },
                                    onSuccess: (page) => {
                                        const result =
                                            page.props as unknown as Props;
                                        if (
                                            page.component !==
                                                'organisations/domains' ||
                                            result.organisation?.id !==
                                                organisation.id ||
                                            !result.domains?.some(
                                                (domain) =>
                                                    domain.hostname ===
                                                        hostname &&
                                                    domain.status !==
                                                        'cancelled',
                                            )
                                        ) {
                                            setFailure(
                                                'Je aanvraag is nog niet bevestigd. Controleer je toegang en probeer opnieuw; je invoer blijft bewaard.',
                                            );
                                            return;
                                        }
                                        setSaved(true);
                                        form.reset('hostname');
                                        form.setData(
                                            'idempotency_key',
                                            crypto.randomUUID(),
                                        );
                                    },
                                },
                            );
                        }}
                    >
                        <h2 className="text-xl font-bold">
                            Een webadres aanvragen
                        </h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            De knop maakt je aanvraag en de bijbehorende
                            DNS-instructies aan. Je eigen webadres wordt daarmee
                            nog niet actief. Gebruik een vrij subdomein; een
                            hoofddomein zoals jouworganisatie.be wordt niet
                            ondersteund.
                        </p>
                        <p className="text-sm text-muted-foreground">
                            Maximaal twintig verschillende webadressen. Een
                            eerder verwijderd adres kun je opnieuw aanvragen.
                        </p>
                        <div className="space-y-2">
                            <Label htmlFor="hostname">
                                Webadres <span aria-hidden="true">*</span>
                            </Label>
                            <Input
                                id="hostname"
                                name="hostname"
                                value={form.data.hostname}
                                onChange={(event) =>
                                    form.setData('hostname', event.target.value)
                                }
                                type="text"
                                inputMode="url"
                                autoComplete="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                required
                                maxLength={244}
                                placeholder="kampilo.jouworganisatie.be"
                                aria-invalid={Boolean(form.errors.hostname)}
                                aria-describedby={`hostname-hint${form.errors.hostname ? ' hostname-error' : ''}`}
                            />
                            <p
                                id="hostname-hint"
                                className="text-sm text-muted-foreground"
                            >
                                Vul een subdomein in, zoals portal.voorbeeld.be,
                                zonder https:// of een paginapad. Je moet de
                                DNS-instellingen kunnen aanpassen.
                            </p>
                            <InputError
                                id="hostname-error"
                                message={form.errors.hostname}
                            />
                        </div>
                        {(failure || Object.keys(errors).length > 0) && (
                            <div
                                id="domain-request-feedback"
                                role="alert"
                                tabIndex={-1}
                                className="space-y-2 rounded-lg border border-destructive p-4 text-sm"
                            >
                                {failure && <p>{failure}</p>}
                                {Object.entries(errors)
                                    .filter(([field]) => field !== 'hostname')
                                    .map(([field, message]) => (
                                        <InputError
                                            key={field}
                                            message={message}
                                        />
                                    ))}
                                {(errors.mfa || failure) && (
                                    <Link
                                        href={
                                            errors.mfa
                                                ? `/settings/mfa/confirm?return_to=${encodeURIComponent(`/organisations/${organisation.id}/domains`)}`
                                                : '/settings/security'
                                        }
                                        className="inline-flex min-h-11 items-center font-medium underline"
                                    >
                                        {errors.mfa
                                            ? 'MFA opnieuw bevestigen'
                                            : 'Mijn account beveiligen'}
                                    </Link>
                                )}
                            </div>
                        )}
                        {saved && (
                            <p role="status" className="text-sm font-medium">
                                Je aanvraag is opgeslagen. De exacte DNS-records
                                staan hieronder bij{' '}
                                <a
                                    href="#domain-requests-heading"
                                    className="underline"
                                >
                                    Je webadressen
                                </a>
                                .
                            </p>
                        )}
                        {mfaReady === false && (
                            <aside
                                role="status"
                                className="space-y-2 rounded-lg border border-border bg-muted p-4 text-sm"
                            >
                                <p>
                                    Bevestig eerst je MFA om dit webadres aan te
                                    vragen. Je ingevulde adres blijft bewaard.
                                </p>
                                <Link
                                    href={
                                        '/settings/mfa/confirm?return_to=' +
                                        encodeURIComponent(
                                            '/organisations/' +
                                                organisation.id +
                                                '/domains',
                                        )
                                    }
                                    className="inline-flex min-h-11 items-center font-medium underline"
                                >
                                    MFA opnieuw bevestigen
                                </Link>
                            </aside>
                        )}
                        <Button
                            type="submit"
                            disabled={form.processing || mfaReady === false}
                            className="min-h-11"
                        >
                            <Globe className="size-4" aria-hidden="true" />
                            {form.processing
                                ? 'Aanvraag opslaan…'
                                : 'Webadres aanvragen'}
                        </Button>
                    </form>
                )}
                <section
                    aria-labelledby="domain-requests-heading"
                    className="space-y-5"
                >
                    <h2
                        id="domain-requests-heading"
                        tabIndex={-1}
                        className="text-2xl font-bold"
                    >
                        Je webadressen
                    </h2>
                    {removedHostname && (
                        <p
                            role="status"
                            className="rounded-lg border border-border bg-accent p-4 text-sm"
                        >
                            Het webadres{' '}
                            <strong className="break-all">
                                {removedHostname}
                            </strong>{' '}
                            is verwijderd. Je standaardadres blijft bereikbaar.
                            Eventuele DNS-records verwijder je zelf bij je
                            provider.
                        </p>
                    )}
                    {currentDomains.length === 0 ? (
                        <EmptyState title="Een eigen adres begint hier">
                            Er zijn momenteel geen webadresaanvragen voor deze
                            organisatie. Kies eerst Webadres aanvragen. Daarna
                            vind je hier de twee DNS-records met kopieerknoppen
                            en invulinstructies.
                        </EmptyState>
                    ) : (
                        <ul className="space-y-5">
                            {currentDomains.map((domain) => (
                                <DomainRequest
                                    key={`${domain.id}:${domain.revision}`}
                                    domain={domain}
                                    organisationId={organisation.id}
                                    canManage={canManage}
                                    onRemove={setRemovingDomain}
                                />
                            ))}
                        </ul>
                    )}
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {help.verification} Control haalt de status afzonderlijk
                        op; de overdracht is hier nog niet bevestigd.
                    </p>
                    {removedDomains.length > 0 && (
                        <details className="rounded-xl border border-border bg-card p-5 sm:p-7">
                            <summary className="min-h-11 cursor-pointer font-semibold">
                                Verwijderde webadressen ({removedDomains.length}
                                )
                            </summary>
                            <ul className="mt-4 space-y-4">
                                {removedDomains.map((domain) => (
                                    <li
                                        key={domain.id}
                                        className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4"
                                    >
                                        <div className="min-w-0 space-y-1">
                                            <p className="font-medium break-all">
                                                {domain.hostname}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                Aanvraag en DNS-controle
                                                gestopt.
                                            </p>
                                        </div>
                                        {canManage && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                className="min-h-11"
                                                disabled={form.processing}
                                                onClick={() => {
                                                    if (form.processing) return;
                                                    setSaved(false);
                                                    setFailure(null);
                                                    form.clearErrors();
                                                    form.setData({
                                                        hostname:
                                                            domain.hostname,
                                                        idempotency_key:
                                                            crypto.randomUUID(),
                                                    });
                                                    document
                                                        .getElementById(
                                                            'hostname',
                                                        )
                                                        ?.scrollIntoView({
                                                            block: 'center',
                                                        });
                                                    document
                                                        .getElementById(
                                                            'hostname',
                                                        )
                                                        ?.focus({
                                                            preventScroll: true,
                                                        });
                                                }}
                                            >
                                                Opnieuw aanvragen
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </details>
                    )}
                </section>
                {removingDomain && (
                    <DomainRemovalDialog
                        key={removingDomain.id}
                        domain={removingDomain}
                        organisationId={organisation.id}
                        mfaReady={mfaReady}
                        onClose={() => setRemovingDomain(null)}
                        onSaved={(hostname) => {
                            setRemovedHostname(hostname);
                            setRemovingDomain(null);
                        }}
                    />
                )}
            </main>
        </>
    );
}
