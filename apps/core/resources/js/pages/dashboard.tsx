import { Head, Link, usePage } from '@inertiajs/react';
import { EmptyState, SectionHeading } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { ArrowUpRight, Building2, Plus, ShieldCheck } from 'lucide-react';

type Organisation = {
    id: string;
    name: string;
    status?: string;
    onboardingUrl?: string;
    workspaceUrl?: string;
};
export default function Dashboard({
    organisations,
}: {
    organisations: Organisation[];
}) {
    const { provisioning, auth } = usePage<{
        provisioning?: { canCreate: boolean };
    }>().props;
    return (
        <>
            <Head title="Mijn organisaties" />
            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-3 sm:p-5">
                <div className="flex flex-wrap items-start justify-between gap-6">
                    <SectionHeading
                        eyebrow="Jouw digitale werkplek"
                        title="Mijn organisaties"
                    >
                        Alles begint bij de juiste organisatie. Kies waar je
                        vandaag aan de slag wilt.
                    </SectionHeading>
                    {provisioning?.canCreate && (
                        <Button asChild className="min-h-11">
                            <Link href="/organisations/create">
                                <Plus className="size-4" aria-hidden="true" />
                                Organisatie toevoegen
                            </Link>
                        </Button>
                    )}
                </div>
                {auth.user?.profile_incomplete && (
                    <aside className="flex flex-wrap items-center justify-between gap-4 rounded-lg border border-border bg-card p-5">
                        <div className="space-y-1">
                            <h2 className="font-semibold">
                                Maak je account compleet.
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Vul de ontbrekende gegevens van je eigen account
                                aan.
                            </p>
                        </div>
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href="/settings/profile">
                                Profiel aanvullen
                            </Link>
                        </Button>
                    </aside>
                )}
                <section
                    aria-labelledby="organisations-heading"
                    className="space-y-5"
                >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2
                            id="organisations-heading"
                            className="text-2xl leading-8 font-bold"
                        >
                            Jouw organisaties
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Alleen jouw actieve toegang
                        </p>
                    </div>
                    {organisations.length === 0 ? (
                        <EmptyState title="Je organisatie staat nog niet klaar">
                            Je bent aangemeld. Vraag je beheerder om toegang tot
                            een organisatie; daarna verschijnt die hier.
                        </EmptyState>
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {organisations.map((organisation) => (
                                <a
                                    key={organisation.id}
                                    href={
                                        organisation.onboardingUrl ??
                                        organisation.workspaceUrl ??
                                        '/organisations/' + organisation.id
                                    }
                                    className="group flex min-w-0 flex-col rounded-lg border border-border bg-card p-6 transition-colors hover:border-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
                                >
                                    <div className="flex items-center justify-between gap-3">
                                        <span className="flex size-12 items-center justify-center rounded-lg bg-primary-subtle text-primary-text">
                                            <Building2
                                                className="size-6"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <ArrowUpRight
                                            className="size-5 text-muted-foreground group-hover:text-primary-text"
                                            aria-hidden="true"
                                        />
                                    </div>
                                    <h3 className="mt-6 text-lg leading-7 font-semibold break-words">
                                        {organisation.name}
                                    </h3>
                                    <p className="mt-2 text-sm text-muted-foreground">
                                        {organisation.status ===
                                        'pending_license'
                                            ? 'Bekijk de licentiestatus van je organisatie.'
                                            : organisation.status ===
                                                'license_blocked'
                                              ? 'Je appgebruik is geblokkeerd; bekijk de licentie.'
                                              : 'Een eigen ruimte voor je team.'}
                                    </p>
                                    <p className="mt-6 text-sm font-semibold text-primary-text">
                                        {organisation.status &&
                                        organisation.status !== 'active'
                                            ? 'Organisatiestatus bekijken'
                                            : 'Dashboard openen'}
                                    </p>
                                </a>
                            ))}
                        </div>
                    )}
                </section>
                <aside className="mt-auto flex items-start gap-3 rounded-lg border border-border bg-accent p-5 text-accent-foreground">
                    <ShieldCheck
                        className="mt-0.5 size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <div className="space-y-1">
                        <p className="text-sm font-semibold">
                            De juiste context, altijd zichtbaar.
                        </p>
                        <p className="max-w-2xl text-sm leading-relaxed">
                            Elke organisatie heeft eigen gegevens en rechten. Je
                            kunt wisselen zonder de organisatie van een al
                            geopend formulier te veranderen.
                        </p>
                    </div>
                </aside>
            </div>
        </>
    );
}
Dashboard.layout = {
    breadcrumbs: [{ title: 'Mijn organisaties', href: '/organisations' }],
};
