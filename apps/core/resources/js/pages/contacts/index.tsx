import { ModuleList } from '@kampilo/ui/components/module-overview';
import { ContactRound as ListIcon, UserRoundSearch as AttentionIcon, UserRoundCheck as ReadyIcon } from 'lucide-react';
import { Head, Link, router } from '@inertiajs/react';
import { EmptyState, SectionHeading, StatusPill } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { Plus, Search, Users } from 'lucide-react';
import { useState } from 'react';
import type { Contact, Organisation } from '@/components/access/types';
import { ContactForm } from '@/components/contacts/form';

type Props = {
    organisation: Organisation;
    contacts: { data: Contact[]; nextCursor: string | null };
    filters?: { search?: string };
    can: { create: boolean };
};
export default function Contacts({
    organisation,
    contacts,
    filters = {},
    can,
}: Props) {
    const base = `/organisations/${organisation.id}/contacts`;
    const [creating, setCreating] = useState(false);
    const [search, setSearch] = useState(filters.search ?? '');
    return (
        <>
            <Head title={'Contacten · ' + organisation.name} />
            <div className="mx-auto w-full max-w-6xl space-y-4 p-3 sm:p-5">
                <div className="flex flex-wrap items-start justify-between gap-5">
                    <SectionHeading
                        eyebrow={organisation.name}
                        title="Contacten"
                    >
                        Ook zonder account kan iemand een contact zijn.
                    </SectionHeading>
                    {can.create && (
                        <Button
                            type="button"
                            onClick={() => setCreating(!creating)}
                            className="min-h-11"
                        >
                            <Plus className="size-4" aria-hidden="true" />
                            {creating
                                ? 'Toevoegen sluiten'
                                : 'Contact toevoegen'}
                        </Button>
                    )}
                </div>
                {creating && can.create && <ContactForm url={base} />}
                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        router.get(
                            base,
                            { search },
                            { preserveState: true, replace: true },
                        );
                    }}
                >
                    <div className="min-w-0 flex-1 space-y-2">
                        <Label htmlFor="contact-search">Zoek een contact</Label>
                        <Input
                            id="contact-search"
                            value={search}
                            maxLength={100}
                            placeholder="Naam of e-mailadres"
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </div>
                    <Button
                        type="submit"
                        variant="outline"
                        className="min-h-11"
                    >
                        <Search className="size-4" aria-hidden="true" />
                        Zoeken
                    </Button>
                </form>
                {contacts.data.length === 0 ? (
                    <EmptyState title="Geen contacten gevonden">
                        Pas je zoekopdracht aan of voeg een contact toe.
                    </EmptyState>
                ) : (
                    <ModuleList key={JSON.stringify([filters.search, contacts.nextCursor])} items={contacts.data}
                        label="Contacten · op deze pagina"
                        all={{ name: 'Contacten', icon: ListIcon }}
                        attention={{ name: 'Onvolledig', icon: AttentionIcon, matches: (r) => !r.profileComplete }}
                        ready={{ name: 'Volledig', icon: ReadyIcon, matches: (r) => r.profileComplete }}>
                        {(pageRows) => (
                            <ul className="space-y-3">
                                {pageRows.map((contact) => (
                                    <li
                                        key={contact.id}
                                        className="rounded-xl border border-border bg-card p-5 shadow-sm"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-4">
                                            <div className="flex min-w-0 gap-3">
                                                <Users
                                                    className="mt-1 size-6 shrink-0 text-primary-text"
                                                    aria-hidden="true"
                                                />
                                                <div className="min-w-0">
                                                    <Link
                                                        href={base + '/' + contact.id}
                                                        className="font-semibold break-words underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                                                    >
                                                        {contact.firstName}{' '}
                                                        {contact.lastName}
                                                    </Link>
                                                    <p className="mt-1 text-sm break-all text-muted-foreground">
                                                        {contact.email ||
                                                            'E-mailadres nog aan te vullen'}
                                                    </p>
                                                    <p className="mt-1 text-sm text-muted-foreground">
                                                        {contact.phone ||
                                                            'Telefoon nog aan te vullen'}
                                                    </p>
                                                </div>
                                            </div>
                                            {!contact.profileComplete && (
                                                <StatusPill tone="warning">
                                                    Contactgegevens onvolledig
                                                </StatusPill>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </ModuleList>
                )}
                {contacts.nextCursor && (
                    <Button asChild variant="outline" className="min-h-11">
                        <Link
                            href={
                                base +
                                '?' +
                                new URLSearchParams({
                                    cursor: contacts.nextCursor,
                                    search: filters.search ?? '',
                                })
                            }
                        >
                            Volgende contacten
                        </Link>
                    </Button>
                )}
            </div>
        </>
    );
}
