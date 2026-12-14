import { Head, Link } from '@inertiajs/react';
import { EmptyState, StatusPill } from '@kampilo/ui';
import { ShieldCheck } from 'lucide-react';
type OrganisationAccess = {
    id: string;
    name: string;
    roles: string[];
    permissions: string[];
    status: string;
};
const statuses: Record<string, string> = {
    active: 'Actieve toegang',
    inactive: 'Niet actief',
    suspended: 'Toegang geschorst',
    revoked: 'Ingetrokken',
    expired: 'Verlopen',
    pending: 'Wacht op activering',
};
export default function Rights({
    organisationAccess,
}: {
    organisationAccess: OrganisationAccess[];
}) {
    return (
        <>
            <Head title="Rechten · Mijn account" />
            <h1 className="sr-only">Mijn rechten</h1>
            <div className="space-y-6">
                <div className="flex items-start gap-3">
                    <span className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-text">
                        <ShieldCheck className="size-5" aria-hidden="true" />
                    </span>
                    <div>
                        <h2 className="text-xl font-semibold">
                            Je toegang per organisatie
                        </h2>
                        <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                            Dit overzicht toont je eigen organisatietoegang en
                            groepen. Open je effectieve rechten om per functie
                            de actuele toegang en de herkomst te zien.
                        </p>
                    </div>
                </div>
                {organisationAccess.length === 0 ? (
                    <EmptyState title="Nog geen organisatietoegang">
                        Je account heeft geen organisatie in dit
                        toegangsregister. Vraag de bevoegde beheerder om een
                        uitnodiging.
                    </EmptyState>
                ) : (
                    <div className="space-y-4">
                        {organisationAccess.map((organisation) => (
                            <article
                                key={organisation.id}
                                className="min-w-0 rounded-lg border border-border p-5"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <h3 className="text-lg font-semibold break-words">
                                        {organisation.name}
                                    </h3>
                                    <StatusPill
                                        tone={
                                            organisation.status === 'active'
                                                ? 'success'
                                                : 'neutral'
                                        }
                                    >
                                        {statuses[organisation.status] ??
                                            'Niet actief'}
                                    </StatusPill>
                                </div>
                                <dl className="mt-5 space-y-4">
                                    <div>
                                        <dt className="text-sm font-semibold">
                                            Groepen
                                        </dt>
                                        <dd className="mt-2 text-sm text-muted-foreground">
                                            {organisation.roles.length
                                                ? organisation.roles.join(', ')
                                                : 'Geen groep toegekend'}
                                        </dd>
                                    </div>
                                </dl>
                                {organisation.status === 'active' && (
                                    <Link
                                        href={
                                            '/organisations/' +
                                            organisation.id +
                                            '/access-rights'
                                        }
                                        className="mt-4 inline-flex min-h-11 items-center rounded-md text-sm font-semibold text-primary-text underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                    >
                                        Mijn effectieve rechten bekijken
                                    </Link>
                                )}
                            </article>
                        ))}
                    </div>
                )}
                <p className="text-sm leading-relaxed text-muted-foreground">
                    Een toegekend recht activeert geen app en vervangt geen
                    gebruikslicentie. Kampilo controleert de actuele toegang
                    opnieuw bij iedere handeling.
                </p>
            </div>
        </>
    );
}
Rights.layout = {
    breadcrumbs: [
        { title: 'Mijn account', href: '/settings/profile' },
        { title: 'Rechten', href: '/settings/rights' },
    ],
};
