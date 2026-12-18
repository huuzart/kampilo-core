import { ModulePages } from '@kampilo/ui/components/module-overview';
import { Head, Link, useForm } from '@inertiajs/react';
import { EmptyState, SectionHeading, StatusPill } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Bell, Check, Mail, Settings2 } from 'lucide-react';

type InboxItem = {
    id: string;
    eventId: string;
    type: string;
    category: string;
    title: string;
    text: string;
    href: string;
    readAt: string | null;
    createdAt: string;
    emailStatus: string | null;
};

const mailLabels: Record<string, string> = {
    queued: 'E-mail wacht op verwerking',
    processing: 'E-mail wordt verwerkt',
    provideraccepted: 'E-mailverzoek aanvaard',
    failed: 'E-mail niet verstuurd',
    uncertain: 'E-mailuitkomst onzeker',
    suppressed: 'E-mail tegengehouden',
    cancelled: 'E-mail geannuleerd',
};

function InboxRow({
    item,
    base,
    archived,
}: {
    item: InboxItem;
    base: string;
    archived: boolean;
}) {
    const form = useForm({ read: item.readAt === null });
    const unread = item.readAt === null;

    return (
        <li className="rounded-xl border border-border bg-card p-4 sm:p-6">
            <div className="flex items-start gap-3">
                <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-text">
                    <Bell className="size-5" aria-hidden="true" />
                </div>
                <div className="min-w-0 flex-1 space-y-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="font-semibold break-words">
                            {item.title}
                        </h2>
                        {unread && <StatusPill>Ongelezen</StatusPill>}
                    </div>
                    <p className="text-sm leading-relaxed break-words text-muted-foreground">
                        {item.text}
                    </p>
                    <time
                        dateTime={item.createdAt}
                        className="block text-xs text-muted-foreground"
                    >
                        {new Date(item.createdAt).toLocaleString('nl-BE', {
                            dateStyle: 'medium',
                            timeStyle: 'short',
                        })}
                    </time>
                    {item.emailStatus && (
                        <p className="flex items-center gap-2 text-xs text-muted-foreground">
                            <Mail
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {mailLabels[item.emailStatus] ??
                                'E-mailstatus nog niet bevestigd'}
                        </p>
                    )}
                </div>
            </div>
            <div className="mt-4 flex flex-wrap gap-2 sm:pl-13">
                <Button variant="outline" asChild>
                    <Link href={item.href}>Melding openen</Link>
                </Button>
                {!archived && (
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.transform(() => ({ read: unread }));
                            form.patch(`${base}/${item.id}/read`, {
                                preserveScroll: true,
                            });
                        }}
                    >
                        <Button
                            variant="ghost"
                            disabled={form.processing}
                            aria-label={`${unread ? 'Gelezen' : 'Ongelezen'} markeren: ${item.title}`}
                        >
                            <Check className="size-4" aria-hidden="true" />
                            {form.processing
                                ? 'Bezig…'
                                : unread
                                  ? 'Gelezen markeren'
                                  : 'Ongelezen markeren'}
                        </Button>
                    </form>
                )}
            </div>
            {form.errors.read && (
                <p role="alert" className="mt-3 text-sm text-destructive">
                    {form.errors.read}
                </p>
            )}
        </li>
    );
}

export default function Inbox({
    organisation,
    items,
    unreadCount,
    nextCursor,
    state,
    capacityState,
    notices = [],
}: {
    organisation: { id: string; name: string };
    items: InboxItem[];
    unreadCount: number;
    nextCursor: string | null;
    state: 'all' | 'unread' | 'archived';
    capacityState: 'available' | 'waiting_for_read';
    notices?: { title: string; href: string }[];
}) {
    const base = `/organisations/${organisation.id}/notifications`;
    const attention = unreadCount + notices.length;

    return (
        <>
            <Head title={`Meldingen · ${organisation.name}`} />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-3 sm:p-5">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <SectionHeading
                        eyebrow={organisation.name}
                        title="Meldingen"
                    >
                        {attention === 0
                            ? 'Je hebt geen ongelezen meldingen.'
                            : `${attention} ${attention === 1 ? 'melding vraagt' : 'meldingen vragen'} je aandacht.`}
                    </SectionHeading>
                    <Button variant="outline" asChild>
                        <Link
                            href={`/organisations/${organisation.id}/notification-preferences`}
                        >
                            <Settings2 className="size-4" aria-hidden="true" />
                            Voorkeuren
                        </Link>
                    </Button>
                </div>
                {notices.length > 0 && (
                    <ul className="space-y-3">
                        {notices.map((notice) => (
                            <li
                                key={notice.href}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4"
                            >
                                <span className="font-semibold">
                                    {notice.title}
                                </span>
                                <Button variant="outline" asChild>
                                    <Link href={notice.href}>Beoordelen</Link>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
                <nav
                    aria-label="Meldingen filteren"
                    className="flex flex-wrap gap-2"
                >
                    <Button
                        variant={state === 'all' ? 'default' : 'outline'}
                        asChild
                    >
                        <Link
                            href={base}
                            aria-current={state === 'all' ? 'page' : undefined}
                        >
                            Inbox
                        </Link>
                    </Button>
                    <Button
                        variant={state === 'unread' ? 'default' : 'outline'}
                        asChild
                    >
                        <Link
                            href={`${base}?state=unread`}
                            aria-current={
                                state === 'unread' ? 'page' : undefined
                            }
                        >
                            Ongelezen
                        </Link>
                    </Button>
                    <Button
                        variant={state === 'archived' ? 'default' : 'outline'}
                        asChild
                    >
                        <Link
                            href={`${base}?state=archived`}
                            aria-current={
                                state === 'archived' ? 'page' : undefined
                            }
                        >
                            Archief
                        </Link>
                    </Button>
                </nav>
                {capacityState === 'waiting_for_read' && (
                    <p
                        role="status"
                        className="rounded-xl border border-border bg-card p-4 text-sm"
                    >
                        Je inbox is vol met ongelezen meldingen. Markeer
                        meldingen gelezen om ruimte te maken. Nieuwe meldingen
                        blijven wachten op verwerking.
                    </p>
                )}
                {state === 'archived' && (
                    <p className="text-sm text-muted-foreground">
                        Gelezen meldingen worden naar het archief verplaatst
                        wanneer je inbox ruimte nodig heeft. Je kunt ze hier
                        openen zolang je toegang hebt.
                    </p>
                )}
                {items.length === 0 ? (
                    <EmptyState
                        title={
                            state === 'unread'
                                ? 'Helemaal bijgewerkt'
                                : 'Nog geen meldingen'
                        }
                    >
                        <p>
                            {state === 'unread'
                                ? 'Alle meldingen die je hier mag bekijken zijn gelezen.'
                                : 'Wanneer een actieve app een melding voor je heeft, vind je die hier. Meldingen horen altijd bij deze organisatie.'}
                        </p>
                    </EmptyState>
                ) : (
                    <ModulePages label="Meldingen" items={items} size={4} key={JSON.stringify([state, nextCursor])}>
                        {(pageRows) => (
                            <ul className="space-y-3" aria-label="Meldingen">
                                {pageRows.map((item) => (
                                    <InboxRow
                                        key={item.id}
                                        item={item}
                                        base={base}
                                        archived={state === 'archived'}
                                    />
                                ))}
                            </ul>
                        )}
                    </ModulePages>
                )}
                {nextCursor && (
                    <div>
                        <Button variant="outline" asChild>
                            <Link
                                href={`${base}?state=${state}&cursor=${encodeURIComponent(nextCursor)}`}
                            >
                                Oudere meldingen
                            </Link>
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}

Inbox.layout = { breadcrumbs: [{ title: 'Organisaties', href: '/dashboard' }] };
