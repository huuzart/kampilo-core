import { ModuleList } from '@kampilo/ui/components/module-overview';
import { Settings2 as ListIcon, Clock3 as AttentionIcon, CircleCheck as ReadyIcon } from 'lucide-react';
import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { SectionHeading, StatusPill } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
} from '@kampilo/ui/components/card';
import {
    Blocks,
    Building2,
    Globe2,
    ListTree,
    MessagesSquare,
    Search,
    ShieldCheck,
    UserCog,
    type LucideIcon,
} from 'lucide-react';

type SettingsAction = { label: string; href: string };
type SettingsCard = {
    id: string;
    title: string;
    description: string;
    icon: string;
    status: 'available' | 'open';
    keywords: string[];
    actions: SettingsAction[];
};

const icons: Record<string, LucideIcon> = {
    organisation: Building2,
    'reference-data': ListTree,
    apps: Blocks,
    access: UserCog,
    communication: MessagesSquare,
    domains: Globe2,
    audit: ShieldCheck,
};

export default function OrganisationSettings({
    organisation,
    cards,
    personalRelations,
}: {
    organisation: { id: string; name: string };
    cards: SettingsCard[];
    personalRelations?: { label: string; inverse: string }[];
}) {
    const [search, setSearch] = useState('');
    const visible = useMemo(() => {
        const query = search.trim().toLocaleLowerCase('nl');
        if (query === '') return cards;

        return cards.filter((card) =>
            [card.title, card.description, ...card.keywords]
                .join(' ')
                .toLocaleLowerCase('nl')
                .includes(query),
        );
    }, [cards, search]);

    if (personalRelations) {
        const query = search.trim().toLocaleLowerCase('nl');
        const rows = personalRelations.filter(({ label, inverse }) =>
            [label, inverse].some((text) => text.toLocaleLowerCase('nl').includes(query)),
        );
        return (
            <>
                <Head title={`Persoonsrelaties · ${organisation.name}`} />
                <main className="mx-auto grid w-full max-w-3xl gap-4 p-3 sm:p-5">
                    <SectionHeading eyebrow="Basislijsten" title="Persoonsrelaties">
                        In Connect kies je op de eerste fiche welke rol de andere persoon heeft.
                        De tweede fiche toont automatisch de tegenrol.
                    </SectionHeading>
                    <label className="grid gap-2 text-sm font-medium">
                        Zoek een rol of tegenrol
                        <input
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Bijvoorbeeld moeder of kind"
                            className="min-h-11 rounded-lg border border-input bg-card px-3 text-base"
                        />
                    </label>
                    <Card>
                        <CardContent>
                            <table className="w-full table-fixed text-left text-sm">
                                <caption className="sr-only">Rollen op beide contactfiches</caption>
                                <thead>
                                    <tr>
                                        <th scope="col" className="py-3 pr-3">Rol in Connect</th>
                                        <th scope="col" className="py-3">Tegenrol</th>
                                    </tr>
                                </thead>
                                <tbody className="break-words">
                                    {rows.map(({ label, inverse }) => (
                                        <tr key={label} className="border-t">
                                            <th scope="row" className="py-3 pr-3 font-medium">{label}</th>
                                            <td className="py-3">{inverse}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {rows.length === 0 && <p role="status" className="py-3">Geen passende rol gevonden.</p>}
                        </CardContent>
                    </Card>
                    <p className="text-sm text-muted-foreground">
                        Dit zijn de vaste rollen van Connect. Kies bij twijfel ‘Broer of zus’.
                        De tegenrol hangt nooit af van de voornaam.
                    </p>
                    <div>
                        <Button variant="outline" asChild>
                            <Link href={`/organisations/${organisation.id}/settings`}>Terug naar instellingen</Link>
                        </Button>
                    </div>
                </main>
            </>
        );
    }

    return (
        <>
            <Head title={`Instellingen · ${organisation.name}`} />
            <main className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-3 sm:p-5">
                <SectionHeading
                    eyebrow={organisation.name}
                    title="Instellingen"
                >
                    Beheer de configuratie, gedeelde gegevens en toepassingen
                    van deze organisatie.
                </SectionHeading>

                <label className="relative block max-w-2xl">
                    <span className="sr-only">Zoeken in instellingen</span>
                    <Search
                        className="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        type="search"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Zoeken in instellingen…"
                        className="min-h-11 w-full rounded-xl border border-input bg-card py-2 pr-4 pl-12 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring sm:text-sm"
                    />
                </label>

                <p className="sr-only" aria-live="polite">
                    {visible.length} instellingenonderdelen gevonden.
                </p>

                {visible.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-border bg-card p-6">
                        <h2 className="font-semibold">
                            Geen onderdeel gevonden
                        </h2>
                        <p className="mt-2 text-sm text-muted-foreground">
                            Probeer een andere zoekterm. Alleen relevante
                            onderdelen worden getoond.
                        </p>
                    </div>
                ) : (
                    <ModuleList key={JSON.stringify([search])} items={visible}
                        label="Instellingen · op deze pagina"
                        all={{ name: 'Onderdelen', icon: ListIcon }}
                        attention={{ name: 'Open', icon: AttentionIcon, matches: (r) => r.status === 'open' }}
                        ready={{ name: 'Beschikbaar', icon: ReadyIcon, matches: (r) => r.status === 'available' }}>
                        {(pageRows) => (
                            <div className="grid gap-4 lg:grid-cols-2">
                                {pageRows.map((card) => {
                                    const Icon = icons[card.icon] ?? Blocks;
                                    return (
                                        <Card key={card.id} className="min-w-0">
                                            <CardHeader>
                                                <div className="flex items-start gap-3">
                                                    <div className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-text">
                                                        <Icon
                                                            className="size-6"
                                                            aria-hidden="true"
                                                        />
                                                    </div>
                                                    <div className="min-w-0 flex-1">
                                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                                            <CardTitle className="text-lg break-words">
                                                                {card.title}
                                                            </CardTitle>
                                                            <StatusPill>
                                                                {card.status ===
                                                                'available'
                                                                    ? 'Beschikbaar'
                                                                    : 'OPEN'}
                                                            </StatusPill>
                                                        </div>
                                                        <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                                                            {card.description}
                                                        </p>
                                                    </div>
                                                </div>
                                            </CardHeader>
                                            <CardContent>
                                                {card.actions.length === 0 ? (
                                                    <p className="text-sm text-muted-foreground">
                                                        Dit onderdeel is zichtbaar als
                                                        ontwerprichting en is nog niet
                                                        beschikbaar.
                                                    </p>
                                                ) : (
                                                    <div className="flex flex-wrap gap-2">
                                                        {card.actions.map((action) => (
                                                            <Button
                                                                key={action.href}
                                                                variant="outline"
                                                                asChild
                                                            >
                                                                <Link
                                                                    href={action.href}
                                                                >
                                                                    {action.label}
                                                                </Link>
                                                            </Button>
                                                        ))}
                                                    </div>
                                                )}
                                            </CardContent>
                                        </Card>
                                    );
                                })}
                            </div>
                        )}
                    </ModuleList>
                )}
            </main>
        </>
    );
}
