import { ModuleList } from '@kampilo/ui/components/module-overview';
import { UsersRound as ListIcon, UserRoundMinus as AttentionIcon, UserRoundCheck as ReadyIcon } from 'lucide-react';
import { Link, useForm } from '@inertiajs/react';
import { EmptyState, StatusPill } from '@kampilo/ui';
import type { RichTextValue } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { MultilineField } from '@kampilo/ui/components/multiline-field';
import { Plus, Search, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import {
    AccessShell,
    Errors,
    panel,
    SecurityNote,
} from '@/components/access/common';
import type { Group, Organisation } from '@/components/access/types';

type Props = {
    organisation: Organisation;
    groups: Group[];
    can: { create: boolean };
    capacity?: { limit: number; active: number; truncated: boolean };
    filters?: { search?: string };
};
export default function Groups({
    organisation,
    groups,
    can,
    capacity,
    filters = {},
}: Props) {
    const [creating, setCreating] = useState(false);
    const [search, setSearch] = useState(filters.search ?? '');
    const form = useForm({
        name: '',
        description: '',
        descriptionRichText: {
            schemaVersion: 1,
            content: { type: 'doc', content: [{ type: 'paragraph' }] },
        } as RichTextValue,
        idempotencyKey: crypto.randomUUID(),
    });
    const base = `/organisations/${organisation.id}/groups`;
    const visibleGroups = groups.filter((group) =>
        `${group.name} ${group.description ?? ''}`
            .toLocaleLowerCase('nl')
            .includes(search.toLocaleLowerCase('nl')),
    );
    return (
        <AccessShell
            organisation={organisation}
            section="groups"
            title="Groepen"
            action={
                can.create && (
                    <Button
                        type="button"
                        className="min-h-11"
                        onClick={() => setCreating(!creating)}
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        Nieuwe groep
                    </Button>
                )
            }
        >
            <p className="max-w-2xl text-sm text-muted-foreground">
                Maak groepen aan en stel hun rechten in. Bij Contacten kies je
                de groepen van een persoon en bekijk je welke groepen toegang
                geven of blokkeren.
            </p>
            {capacity && capacity.active >= capacity.limit && (
                <p
                    role="status"
                    className="rounded-xl border border-border bg-card p-4 text-sm"
                >
                    Je organisatie heeft {capacity.active} actieve groepen. Het
                    maximum is {capacity.limit}. Verwijder eerst een lege groep
                    om ruimte te maken.
                    {capacity.truncated &&
                        ' Hieronder staan de eerste 100 groepen; bestaande toekenningen blijven bewaard.'}
                </p>
            )}
            {creating && can.create && (
                <form
                    className={panel}
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(base, {
                            preserveScroll: true,
                            onSuccess: () => {
                                form.reset();
                                form.setData(
                                    'idempotencyKey',
                                    crypto.randomUUID(),
                                );
                                setCreating(false);
                            },
                        });
                    }}
                >
                    <h2 className="text-xl font-bold">
                        Geef je groep een herkenbare naam
                    </h2>
                    <div className="space-y-2">
                        <Label htmlFor="group-name">Naam *</Label>
                        <Input
                            id="group-name"
                            required
                            maxLength={80}
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="group-description">Omschrijving</Label>
                        <MultilineField
                            richText={false}
                            id="group-description"
                            maxLength={2000}
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                        />
                    </div>
                    <MultilineField
                        name="descriptionRichText"
                        label="Uitgebreide omschrijving"
                        richText="standard"
                        value={form.data.descriptionRichText}
                        onChange={(value) =>
                            form.setData('descriptionRichText', value)
                        }
                        error={form.errors.descriptionRichText}
                        disabled={form.processing}
                        placeholder="Beschrijf de taken en afspraken van deze groep…"
                    />
                    <p className="text-sm text-muted-foreground">
                        Een nieuwe groep begint zonder rechten. Stel daarna de
                        rechten in en voeg gebruikers toe.
                    </p>
                    <SecurityNote />
                    <Errors errors={form.errors} />
                    <div className="flex gap-3">
                        <Button
                            type="submit"
                            disabled={form.processing}
                            className="min-h-11"
                        >
                            {form.processing ? 'Aanmaken…' : 'Groep aanmaken'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => setCreating(false)}
                        >
                            Annuleren
                        </Button>
                    </div>
                </form>
            )}
            <form
                className="flex items-end gap-3"
                onSubmit={(event) => {
                    event.preventDefault();
                }}
            >
                <div className="min-w-0 flex-1 space-y-2">
                    <Label htmlFor="group-search">Zoek een groep</Label>
                    <Input
                        id="group-search"
                        value={search}
                        maxLength={100}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Naam van de groep"
                    />
                </div>
                <Button type="submit" variant="outline" className="min-h-11">
                    <Search className="size-4" aria-hidden="true" />
                    <span className="sr-only sm:not-sr-only">Zoeken</span>
                </Button>
            </form>
            {visibleGroups.length === 0 ? (
                <EmptyState title="Maak samenwerken eenvoudig">
                    Er zijn geen groepen gevonden. Geef je team een eigen groep
                    om passende rechten toe te kennen.
                </EmptyState>
            ) : (
                <ModuleList key={JSON.stringify([search])} items={visibleGroups}
                    label="Groepen · op deze pagina"
                    all={{ name: 'Groepen', icon: ListIcon }}
                    attention={{ name: 'Leeg', icon: AttentionIcon, matches: (r) => r.membersCount === 0 }}
                    ready={{ name: 'Met leden', icon: ReadyIcon, matches: (r) => r.membersCount > 0 }}>
                    {(pageRows) => (
                        <ul className="grid gap-4 sm:grid-cols-2">
                            {pageRows.map((group) => (
                                <li key={group.id} className={panel}>
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <Link
                                            href={`${base}/${group.id}`}
                                            className="text-lg font-semibold break-words underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                                        >
                                            {group.name}
                                        </Link>
                                        {group.isProtected && (
                                            <StatusPill>
                                                <ShieldCheck
                                                    className="mr-1 inline size-3"
                                                    aria-hidden="true"
                                                />
                                                Beschermd
                                            </StatusPill>
                                        )}
                                    </div>
                                    <p className="text-sm text-muted-foreground">
                                        {group.description ||
                                            'Een groep voor gedeelde toegang binnen je organisatie.'}
                                    </p>
                                    <div className="flex flex-wrap justify-between gap-2 text-sm">
                                        <span>
                                            {group.membersCount}{' '}
                                            {group.membersCount === 1
                                                ? 'gebruiker met account'
                                                : 'gebruikers met account'}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {group.isProtected
                                                ? 'Systeemgroep'
                                                : 'Eigen groep'}
                                        </span>
                                    </div>
                                    <Button
                                        asChild
                                        variant="outline"
                                        className="min-h-11 w-full"
                                    >
                                        <Link
                                            href={`${base}/${group.id}#rights`}
                                            aria-label={`${group.isProtected ? 'Rechten bekijken' : 'Rechten instellen'} voor ${group.name}`}
                                        >
                                            {group.isProtected
                                                ? 'Rechten bekijken'
                                                : 'Rechten instellen'}
                                        </Link>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </ModuleList>
            )}
        </AccessShell>
    );
}
