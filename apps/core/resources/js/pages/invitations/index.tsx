import { ModuleList } from '@kampilo/ui/components/module-overview';
import { Mail as ListIcon, Clock3 as AttentionIcon, CheckCheck as ReadyIcon } from 'lucide-react';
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
    DialogTrigger,
} from '@kampilo/ui/components/dialog';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@kampilo/ui/components/select';
import { ArrowLeft, Mail, ShieldCheck } from 'lucide-react';
import { useState } from 'react';

type Role = { id: number; name: string };
type Invitation = {
    id: string;
    email: string;
    role: Role;
    status: 'pending' | 'accepted' | 'revoked' | 'expired';
    expiresAt: string;
    createdAt: string;
};

type Props = {
    organisation: { id: string; name: string };
    invitations: { data: Invitation[]; nextCursor: string | null };
    roles: Role[];
    canIssue: boolean;
    deliveryMode: 'managed_email';
    newAccountActivation: 'open';
    status?: string;
};

const statusLabels: Record<Invitation['status'], string> = {
    pending: 'Wacht op acceptatie',
    accepted: 'Geaccepteerd',
    revoked: 'Ingetrokken',
    expired: 'Verlopen',
};

function dateTime(value: string): string {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return 'Onbekend';
    return new Intl.DateTimeFormat('nl-BE', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'UTC',
    }).format(date);
}

function InvitationRow({
    invitation,
    organisationId,
    canIssue,
}: {
    invitation: Invitation;
    organisationId: string;
    canIssue: boolean;
}) {
    const [dialogOpen, setDialogOpen] = useState(false);
    const form = useForm({});

    return (
        <li className="min-w-0 rounded-xl border border-border bg-card p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0 space-y-2">
                    <p className="font-semibold break-words">
                        {invitation.email}
                    </p>
                    <StatusPill>{statusLabels[invitation.status]}</StatusPill>
                </div>
                {canIssue && invitation.status === 'pending' && (
                    <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                        <DialogTrigger asChild>
                            <Button variant="outline" className="min-h-11">
                                Intrekken
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogHeader>
                                <DialogTitle>
                                    Uitnodiging intrekken?
                                </DialogTitle>
                                <DialogDescription>
                                    Deze nog niet geaccepteerde uitnodiging
                                    geeft daarna geen toegang meer. Je wijzigt
                                    hiermee geen bestaande memberships.
                                </DialogDescription>
                            </DialogHeader>
                            <p className="text-sm font-medium break-words">
                                {invitation.email}
                            </p>
                            <DialogFooter className="gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={form.processing}
                                    onClick={() => setDialogOpen(false)}
                                >
                                    Annuleren
                                </Button>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    disabled={form.processing}
                                    onClick={() =>
                                        form.delete(
                                            `/organisations/${organisationId}/invitations/${invitation.id}`,
                                            {
                                                preserveScroll: true,
                                                onSuccess: () =>
                                                    setDialogOpen(false),
                                            },
                                        )
                                    }
                                >
                                    {form.processing
                                        ? 'Intrekken…'
                                        : 'Uitnodiging intrekken'}
                                </Button>
                            </DialogFooter>
                            {form.hasErrors && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    De uitnodiging kon niet worden ingetrokken.
                                    Controleer je actuele toegang en probeer
                                    opnieuw.
                                </p>
                            )}
                        </DialogContent>
                    </Dialog>
                )}
            </div>
            <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                <div className="min-w-0">
                    <dt className="text-muted-foreground">Beperkte rol</dt>
                    <dd className="mt-1 break-words">{invitation.role.name}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Aangemaakt</dt>
                    <dd className="mt-1">
                        {dateTime(invitation.createdAt)} UTC
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Geldig tot</dt>
                    <dd className="mt-1">
                        {dateTime(invitation.expiresAt)} UTC
                    </dd>
                </div>
            </dl>
        </li>
    );
}

function InvitationForm({
    organisation,
    roles,
}: {
    organisation: Props['organisation'];
    roles: Role[];
}) {
    const form = useForm(() => ({
        email: '',
        roleId: roles[0]?.id ?? 0,
        expiresInHours: 72,
        idempotencyKey: crypto.randomUUID(),
    }));

    return (
        <form
            className="space-y-5 rounded-xl border border-border bg-card p-4 sm:p-6"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`/organisations/${organisation.id}/invitations`, {
                    preserveScroll: true,
                    onSuccess: () => {
                        form.reset('email');
                        form.setData('idempotencyKey', crypto.randomUUID());
                    },
                });
            }}
        >
            <h2 className="text-lg font-semibold">
                Een bestaande gebruiker uitnodigen
            </h2>
            <p className="text-sm leading-relaxed text-muted-foreground">
                De ontvanger accepteert met het bedoelde, geverifieerde account.
                Alleen rollen binnen je actuele delegatiebereik zijn
                beschikbaar.
            </p>
            <div className="grid gap-2">
                <Label htmlFor="invitation-email">
                    E-mailadres van de ontvanger
                </Label>
                <Input
                    id="invitation-email"
                    type="email"
                    name="email"
                    value={form.data.email}
                    onChange={(event) =>
                        form.setData('email', event.target.value)
                    }
                    required
                    maxLength={254}
                    autoComplete="off"
                    aria-invalid={!!form.errors.email}
                    aria-describedby="invitation-email-error"
                />
                {form.errors.email && (
                    <p
                        id="invitation-email-error"
                        role="alert"
                        className="text-sm text-destructive"
                    >
                        {form.errors.email}
                    </p>
                )}
            </div>
            <div className="grid gap-5 sm:grid-cols-2">
                <div className="grid content-start gap-2">
                    <Label htmlFor="invitation-role">
                        Rol in {organisation.name}
                    </Label>
                    <Select
                        value={String(form.data.roleId)}
                        onValueChange={(value) =>
                            form.setData('roleId', Number(value))
                        }
                        disabled={form.processing}
                    >
                        <SelectTrigger
                            id="invitation-role"
                            className="min-h-11 w-full"
                            aria-invalid={!!form.errors.roleId}
                            aria-describedby="invitation-role-error"
                        >
                            <SelectValue placeholder="Kies een rol" />
                        </SelectTrigger>
                        <SelectContent>
                            {roles.map((role) => (
                                <SelectItem
                                    key={role.id}
                                    value={String(role.id)}
                                >
                                    {role.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {form.errors.roleId && (
                        <p
                            id="invitation-role-error"
                            role="alert"
                            className="text-sm text-destructive"
                        >
                            {form.errors.roleId}
                        </p>
                    )}
                </div>
                <div className="grid content-start gap-2">
                    <Label htmlFor="invitation-expiry">
                        Geldig gedurende (uren)
                    </Label>
                    <Input
                        id="invitation-expiry"
                        type="number"
                        name="expiresInHours"
                        min={1}
                        max={168}
                        step={1}
                        value={form.data.expiresInHours || ''}
                        onChange={(event) =>
                            form.setData(
                                'expiresInHours',
                                Number(event.target.value),
                            )
                        }
                        required
                        aria-invalid={!!form.errors.expiresInHours}
                        aria-describedby="invitation-expiry-help invitation-expiry-error"
                    />
                    <p
                        id="invitation-expiry-help"
                        className="text-sm text-muted-foreground"
                    >
                        1 tot 168 uur; na verloop vervalt de toegang via deze
                        uitnodiging.
                    </p>
                    {form.errors.expiresInHours && (
                        <p
                            id="invitation-expiry-error"
                            role="alert"
                            className="text-sm text-destructive"
                        >
                            {form.errors.expiresInHours}
                        </p>
                    )}
                </div>
            </div>
            <div className="flex items-start gap-3 text-sm leading-relaxed text-muted-foreground">
                <ShieldCheck
                    className="mt-0.5 size-5 shrink-0"
                    aria-hidden="true"
                />
                <p>
                    Voor uitgifte of intrekking is een recente MFA-controle
                    nodig. Bij acceptatie worden je rechten en delegatie opnieuw
                    gecontroleerd.
                </p>
            </div>
            {form.hasErrors && (
                <p role="alert" className="text-sm text-destructive">
                    De uitnodiging is niet voorbereid. Controleer de aangegeven
                    velden.
                </p>
            )}
            {form.errors.idempotencyKey && (
                <p role="alert" className="text-sm text-destructive">
                    {form.errors.idempotencyKey}
                </p>
            )}
            <div className="flex flex-wrap items-center gap-3">
                <Button
                    type="submit"
                    disabled={form.processing}
                    className="min-h-11"
                >
                    <Mail className="size-4" aria-hidden="true" />
                    {form.processing
                        ? 'Voorbereiden…'
                        : 'Uitnodiging voorbereiden'}
                </Button>
                {form.recentlySuccessful && (
                    <p role="status" className="text-sm text-muted-foreground">
                        Uitnodiging klaargezet voor beheerde e-mailverzending.
                    </p>
                )}
            </div>
        </form>
    );
}

export default function Invitations({
    organisation,
    invitations,
    roles,
    canIssue,
    deliveryMode,
    newAccountActivation,
    status,
}: Props) {
    const base = `/organisations/${organisation.id}`;

    return (
        <>
            <Head title={`Uitnodigingen · ${organisation.name}`} />
            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-3 sm:p-5">
                <div>
                    <Button asChild variant="ghost">
                        <Link href={base}>
                            <ArrowLeft className="size-4" aria-hidden="true" />
                            Naar het dashboard
                        </Link>
                    </Button>
                </div>
                <SectionHeading
                    eyebrow={organisation.name}
                    title="Accountuitnodigingen"
                >
                    Bereid tijdgebonden toegang voor deze organisatie voor. Een
                    uitnodiging geeft pas een membership na geldige acceptatie.
                </SectionHeading>
                {deliveryMode === 'managed_email' && (
                    <div className="rounded-lg border border-border bg-muted p-4 text-sm leading-relaxed">
                        <p className="font-semibold">
                            Beheerde e-mailverzending
                        </p>
                        <p className="mt-1 text-muted-foreground">
                            Kampilo verwerkt dit bericht via de beveiligde
                            mailworker. Aanvaarding door de mailprovider bewijst
                            nog niet dat het bericht in de inbox is afgeleverd.
                            Acceptatielinks worden niet in dit beheerscherm
                            getoond.
                        </p>
                    </div>
                )}
                {newAccountActivation === 'open' && (
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        Acceptatie met een bestaand, geverifieerd account is
                        beschikbaar. Nieuwe-accountactivatie is nog niet
                        gerealiseerd.
                    </p>
                )}
                {status && (
                    <p
                        role="status"
                        className="rounded-lg border border-border bg-card p-4 text-sm leading-relaxed"
                    >
                        {status}
                    </p>
                )}
                {canIssue && roles.length > 0 ? (
                    <InvitationForm organisation={organisation} roles={roles} />
                ) : (
                    <div className="rounded-lg border border-border bg-card p-4 text-sm leading-relaxed text-muted-foreground">
                        Je huidige rechten laten hier geen uitnodiging met een
                        delegabele rol toe. Een bevoegde organisatiebeheerder
                        kan de toegang beoordelen.
                    </div>
                )}
                <section
                    aria-labelledby="invitations-list-title"
                    className="space-y-4"
                >
                    <h2
                        id="invitations-list-title"
                        className="text-xl font-semibold"
                    >
                        Uitnodigingen in deze organisatie
                    </h2>
                    {invitations.data.length === 0 ? (
                        <EmptyState title="Nog geen uitnodigingen">
                            <p>
                                Voor deze organisatie zijn nog geen zichtbare
                                uitnodigingen voorbereid. Uitnodigingen van
                                andere organisaties staan hier niet.
                            </p>
                        </EmptyState>
                    ) : (
                        <ModuleList key={JSON.stringify([invitations.nextCursor])} items={invitations.data}
                            label="Uitnodigingen · op deze pagina"
                            search={{ placeholder: 'Zoek een e-mailadres', text: (r) => r.email }}
                            all={{ name: 'Alle', icon: ListIcon }}
                            attention={{ name: 'Wachtend', icon: AttentionIcon, matches: (r) => r.status === 'pending' }}
                            ready={{ name: 'Aanvaard', icon: ReadyIcon, matches: (r) => r.status === 'accepted' }}>
                            {(pageRows) => (
                                <ul className="space-y-3">
                                    {pageRows.map((invitation) => (
                                        <InvitationRow
                                            key={invitation.id}
                                            invitation={invitation}
                                            organisationId={organisation.id}
                                            canIssue={canIssue}
                                        />
                                    ))}
                                </ul>
                            )}
                        </ModuleList>
                    )}
                    {invitations.nextCursor && (
                        <Button variant="outline" asChild>
                            <Link
                                href={`${base}/invitations?cursor=${encodeURIComponent(invitations.nextCursor)}`}
                                preserveScroll
                            >
                                Volgende uitnodigingen
                            </Link>
                        </Button>
                    )}
                </section>
            </div>
        </>
    );
}

Invitations.layout = {
    breadcrumbs: [{ title: 'Organisaties', href: '/dashboard' }],
};
