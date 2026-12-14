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
}: {
    organisation: { id: string; name: string };
    cards: SettingsCard[];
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

    return (
        <>
            <Head title={`Instellingen · ${organisation.name}`} />
            <main className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 p-4 sm:p-8">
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
                    <div className="grid gap-4 lg:grid-cols-2">
                        {visible.map((card) => {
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
            </main>
        </>
    );
}
