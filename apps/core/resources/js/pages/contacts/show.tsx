import { Head, Link, useForm } from '@inertiajs/react';
import { EmptyState, SectionHeading } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { useState } from 'react';
import {
    ConfirmAction,
    DetailTabs,
    Errors,
    panel,
} from '@/components/access/common';
import { EffectiveRights } from '@/components/access/effective-rights';
import { contactPermissionView } from '@/components/access/rights-explanation';
import type {
    AppAccess,
    Contact,
    ContactAccess,
    CoreAccount,
    EffectivePermission,
    GroupSummary,
    Organisation,
    SuperAdminRemoval,
} from '@/components/access/types';
import { ContactForm } from '@/components/contacts/form';
import { ContactSuperAdmin } from '@/components/contacts/super-admin';
import { ContactAccountStatus } from '@/components/contacts/account-status';
import { CatalogVersion } from '@/components/contacts/catalog-fields';
import { useContactRequestKey } from '@/components/contacts/use-contact-request-key';

type Props = {
    organisation: Organisation;
    contact: Contact;
    ownProfileUrl?: string | null;
    account: CoreAccount | null;
    access: ContactAccess;
    groupOptions: GroupSummary[];
    effectivePermissions: EffectivePermission[];
    configuredPermissions?: EffectivePermission[];
    appAccess?: AppAccess[];
    superAdminRemoval?: SuperAdminRemoval | null;
    security: {
        mfaEnabled: boolean;
        identityConfirmed: boolean;
        isSuperAdmin?: boolean;
    } | null;
    can: {
        edit: boolean;
        editOwn?: boolean;
        invite: boolean;
        manageGroups: boolean;
        manageSuperAdmin?: boolean;
        suspend?: boolean;
        reactivate?: boolean;
        viewPermissions: boolean;
    };
};
export function ContactGeneral({
    contact,
    base,
    canEdit,
    ownProfileUrl,
}: {
    contact: Contact;
    base: string;
    canEdit: boolean;
    ownProfileUrl?: string | null;
}) {
    const [editing, setEditing] = useState(false);
    const address = [
        [contact.address.street, contact.address.number]
            .filter(Boolean)
            .join(' '),
        [contact.address.postalCode, contact.address.city]
            .filter(Boolean)
            .join(' '),
        contact.address.country,
    ].filter(Boolean);
    return (
        <>
            <section className={panel}>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <h2 className="text-xl font-bold">Contactgegevens</h2>
                    {ownProfileUrl && (
                        <Button asChild variant="outline">
                            <Link href={ownProfileUrl}>
                                Mijn gegevens aanpassen
                            </Link>
                        </Button>
                    )}
                    {canEdit && !ownProfileUrl && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setEditing(!editing)}
                        >
                            {editing
                                ? 'Bewerken sluiten'
                                : 'Gegevens aanpassen'}
                        </Button>
                    )}
                </div>
                <p className="text-sm text-muted-foreground">
                    Deze gegevens zijn gedeeld binnen deze organisatie. Het
                    contact kan door haar apps worden gebruikt, ook zonder
                    account.
                </p>
                <dl className="grid gap-5 text-sm sm:grid-cols-2">
                    {[
                        ['Voornaam', contact.firstName],
                        ['Naam', contact.lastName],
                        ['E-mailadres', contact.email],
                        ['Telefoon', contact.phone],
                    ].map(([label, value]) => (
                        <div key={label}>
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="mt-1 font-semibold break-words">
                                {value || 'Nog niet ingevuld'}
                            </dd>
                        </div>
                    ))}
                    <div className="sm:col-span-2">
                        <dt className="text-muted-foreground">Adres</dt>
                        <dd className="mt-1 font-semibold">
                            {address.length ? (
                                <address className="space-y-1 not-italic">
                                    {address.map((line, index) => (
                                        <p key={index}>{line}</p>
                                    ))}
                                </address>
                            ) : (
                                'Nog niet ingevuld'
                            )}
                        </dd>
                    </div>
                </dl>
                {!contact.profileComplete && (
                    <p className="rounded-lg bg-accent p-4 text-sm text-accent-foreground">
                        Vul de ontbrekende contactgegevens aan. Bestaande lege
                        gegevens zijn niet vervangen door persoonlijke
                        accountgegevens.
                    </p>
                )}
            </section>
            {editing && canEdit && !ownProfileUrl && (
                <ContactForm contact={contact} url={base} />
            )}
        </>
    );
}
export function ContactGroups({
    contact,
    access,
    options,
    base,
    canManage,
    appAssignments = [],
}: {
    contact: Contact;
    access: ContactAccess;
    options: GroupSummary[];
    base: string;
    canManage: boolean;
    appAssignments?: AppAccess[];
}) {
    const [selected, setSelected] = useState(
        access.groups.map((group) => group.id),
    );
    const groups = JSON.stringify(
        [...access.groups]
            .sort((a, b) => a.id.localeCompare(b.id))
            .map((group) => [group.id, group.isProtected]),
    );
    const choices = JSON.stringify(
        [...options]
            .sort((a, b) => a.id.localeCompare(b.id))
            .map((group) => [group.id, group.isProtected]),
    );
    const [baseline, setBaseline] = useState({
        version: contact.version,
        groups,
        choices,
    });
    const changed = baseline.groups !== groups || baseline.choices !== choices;
    const stale = baseline.version !== contact.version || changed;
    return (
        <section className={panel}>
            <h2 className="text-xl font-bold">Groepen van dit contact</h2>
            <p className="text-sm text-muted-foreground">
                Groepen bundelen rechten. Je kunt de toegang voorbereiden
                voordat een account is gekoppeld; aanmelden kan pas na een
                geaccepteerde uitnodiging. Nieuwe groepen en hun rechten beheer
                je bij Instellingen → Groepen.
            </p>
            {access.groups.length ? (
                <ul className="flex flex-wrap gap-2">
                    {access.groups.map((group) => (
                        <li key={group.id}>
                            <span className="rounded-lg border border-border px-3 py-2 text-sm">
                                {group.name}
                                {group.isProtected ? ' · Beschermd' : ''}
                            </span>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm text-muted-foreground">
                    Nog geen groepen gekozen.
                </p>
            )}
            {canManage && (
                <>
                    <CatalogVersion
                        expected={baseline.version}
                        current={contact.version}
                        changed={changed}
                        errors={{}}
                        latest={{
                            Groepen:
                                access.groups
                                    .map((group) => group.name)
                                    .join(', ') || 'Geen groepen',
                            'Beschikbare keuzes':
                                options.map((group) => group.name).join(', ') ||
                                'Geen',
                        }}
                        onUseCurrent={() => {
                            const editable = new Set(
                                options
                                    .filter((group) => !group.isProtected)
                                    .map((group) => group.id),
                            );
                            setSelected([
                                ...new Set([
                                    ...selected.filter((id) =>
                                        editable.has(id),
                                    ),
                                    ...access.groups
                                        .filter(
                                            (group) => !editable.has(group.id),
                                        )
                                        .map((group) => group.id),
                                ]),
                            ]);
                            setBaseline({
                                version: contact.version,
                                groups,
                                choices,
                            });
                        }}
                    />
                    <fieldset className="space-y-3">
                        <legend className="mb-3 font-semibold">
                            Groepen kiezen
                        </legend>
                        {options.length ? (
                            options.map((group) => (
                                <label
                                    key={group.id}
                                    className="flex min-h-11 items-center gap-3 rounded-lg border border-border p-3"
                                >
                                    <input
                                        type="checkbox"
                                        className="size-4 accent-primary"
                                        checked={selected.includes(group.id)}
                                        disabled={group.isProtected}
                                        onChange={(event) =>
                                            setSelected(
                                                event.target.checked
                                                    ? [...selected, group.id]
                                                    : selected.filter(
                                                          (id) =>
                                                              id !== group.id,
                                                      ),
                                            )
                                        }
                                    />
                                    <span>
                                        {group.name}
                                        {group.isProtected
                                            ? ' · Beschermde beheerroute'
                                            : ''}
                                    </span>
                                </label>
                            ))
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                Je kunt momenteel geen extra groepen toekennen.
                            </p>
                        )}
                    </fieldset>
                    <ConfirmAction
                        key={JSON.stringify([baseline, selected])}
                        label="Groepen opslaan"
                        title="Groepen van dit contact aanpassen?"
                        description="De gekozen groepen bepalen de voorbereide of actuele toegang. Zonder geaccepteerde accountkoppeling geeft deze wijziging geen toegang om aan te melden."
                        url={base + '/groups'}
                        disabled={stale}
                        disabledReason="De gegevens zijn intussen gewijzigd. Kies Annuleren om je bewaarde keuze met de huidige gegevens te vergelijken. Gebruik daarna bewust de nieuwe versie en open Groepen opslaan opnieuw."
                        payload={{
                            groupIds: selected,
                            version: baseline.version,
                        }}
                    />
                </>
            )}
            {canManage &&
                appAssignments.some((app) => app.presetKey !== null) && (
                    <div className="space-y-4 border-t border-border pt-4">
                        <h3 className="font-semibold">Bestaande appgroepen</h3>
                        <p className="text-sm text-muted-foreground">
                            De rechten van deze vaste groepen zijn beschermd. Je
                            kunt dit contact uit een appgroep halen; rechten uit
                            andere groepen blijven gelden.
                        </p>
                        {appAssignments
                            .filter((app) => app.presetKey !== null)
                            .map((app) => (
                                <div key={app.appId} className="space-y-2">
                                    <p className="text-sm font-medium">
                                        {app.appLabel} ·{' '}
                                        {app.presetKey === 'admin'
                                            ? 'Beheerdersgroep'
                                            : 'Gebruikersgroep'}
                                    </p>
                                    {app.canManage && (
                                        <ConfirmAction
                                            key={JSON.stringify(baseline)}
                                            label={
                                                'Uit appgroep halen: ' +
                                                app.appLabel
                                            }
                                            title={
                                                'Dit contact uit de appgroep van ' +
                                                app.appLabel +
                                                ' halen?'
                                            }
                                            description="Alleen dit groepslidmaatschap wordt verwijderd. Het contact en andere groepslidmaatschappen blijven behouden."
                                            url={base + '/app-access'}
                                            disabled={stale}
                                            disabledReason="De gegevens zijn intussen gewijzigd. Kies Annuleren, vergelijk de huidige groepen en gebruik bewust de nieuwe versie voordat je deze actie opnieuw opent."
                                            payload={{
                                                appId: app.appId,
                                                presetKey: null,
                                                version: baseline.version,
                                            }}
                                        />
                                    )}
                                </div>
                            ))}
                    </div>
                )}
            {access.status !== 'active' && (
                <p className="rounded-lg bg-accent p-4 text-sm text-accent-foreground">
                    {access.status === 'suspended'
                        ? 'De aanmeldtoegang is geschorst. De groepskeuzes blijven bewaard en geven nu geen toegang.'
                        : access.status === 'archived' ||
                            access.status === 'revoked'
                          ? 'De aanmeldtoegang is niet actief. De groepskeuzes blijven bewaard en geven nu geen toegang.'
                          : 'De gekozen groepen geven nog geen toegang om aan te melden. De accountkoppeling moet eerst worden geaccepteerd.'}
                </p>
            )}
        </section>
    );
}
export function ContactRights({
    access,
    permissions,
    organisationId,
    canView,
    current = false,
    notice = null,
}: {
    access: ContactAccess;
    permissions: EffectivePermission[];
    organisationId: string;
    canView: boolean;
    current?: boolean;
    notice?: string | null;
}) {
    if (!canView)
        return (
            <EmptyState title="Rechten bekijken is niet toegestaan">
                Je hebt geen bevoegdheid voor dit overzicht. Dit zegt niets over
                de toekenningen van het contact.
            </EmptyState>
        );
    const explanation = current
        ? null
        : (notice ??
          contactPermissionView(false, access.status, [], []).notice);
    return (
        <section className={panel}>
            <div>
                <h2 className="text-xl font-bold">
                    {current ? 'Effectieve rechten' : 'Bewaarde groepsrechten'}
                </h2>
                <p className="mt-2 text-sm text-muted-foreground">
                    Hier zie je per functie welke groepen toegang toekennen of
                    blokkeren. Bij Groepen kies je de groepen van dit contact;
                    groepsrechten beheer je via Instellingen → Groepen.
                </p>
            </div>
            {explanation && (
                <p className="rounded-lg bg-accent p-4 text-sm text-accent-foreground">
                    {explanation}
                </p>
            )}
            {access.groups.length > 0 && (
                <div className="space-y-2">
                    <h3 className="font-semibold">Groepen van dit contact</h3>
                    <ul className="flex flex-wrap gap-2">
                        {access.groups.map((group) => (
                            <li key={group.id}>
                                <Link
                                    href={
                                        '/organisations/' +
                                        organisationId +
                                        '/groups/' +
                                        group.id +
                                        '#rights'
                                    }
                                    className="inline-flex min-h-11 items-center rounded-lg border border-border px-3 text-sm text-primary-text underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                >
                                    {group.name}
                                    {group.isProtected ? ' · beschermd' : ''}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            <EffectiveRights
                permissions={permissions}
                organisationId={organisationId}
                current={current}
            />
            <p className="text-sm text-muted-foreground">
                Een recht uitschakelen in één groep laat toekenningen uit andere
                groepen staan. Een expliciete blokkering gaat voor.
            </p>
        </section>
    );
}
export function ContactSecurity({
    contact,
    account,
    access,
    security,
    base,
    canInvite,
}: {
    contact: Contact;
    account: CoreAccount | null;
    access: ContactAccess;
    security: Props['security'];
    base: string;
    canInvite: boolean;
}) {
    const [requested, setRequested] = useState(false);
    const requestKey = useContactRequestKey();
    const form = useForm({
        loginEmail: account?.email ?? contact.email ?? '',
        groupIds: access.groups.map((group) => group.id),
        version: contact.version,
        idempotencyKey: crypto.randomUUID(),
    });
    const currentGroups = access.groups.map((group) => group.id);
    const groupsChanged =
        JSON.stringify([...form.data.groupIds].sort()) !==
        JSON.stringify([...currentGroups].sort());
    const stale = form.data.version !== contact.version || groupsChanged;
    return (
        <section className={panel}>
            <h2 className="text-xl font-bold">Account en aanmeldtoegang</h2>
            <p className="text-sm text-muted-foreground">
                Een contact staat los van een account. De ontvanger accepteert
                de uitnodiging om de accountkoppeling en toegang tot deze
                organisatie te bevestigen.
            </p>
            <p className="font-semibold">
                {account
                    ? 'Account gekoppeld: ' + account.email
                    : access.status === 'invited'
                      ? 'Uitnodiging in behandeling'
                      : access.status === 'prepared'
                        ? 'Toegang voorbereid; account nog niet gekoppeld'
                        : 'Nog geen account gekoppeld'}
            </p>
            {security && account && (
                <dl className="grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt className="text-muted-foreground">
                            Account bevestigd
                        </dt>
                        <dd>
                            {security.identityConfirmed
                                ? 'Bevestigd'
                                : 'Nog niet bevestigd'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">
                            Tweestapsverificatie
                        </dt>
                        <dd>
                            {security.mfaEnabled
                                ? 'Ingeschakeld'
                                : 'Nog niet ingesteld'}
                        </dd>
                    </div>
                </dl>
            )}
            {account?.isOwnAccount && (
                <div className="flex flex-wrap gap-3">
                    {account.profileUrl && (
                        <Button asChild variant="outline">
                            <Link href={account.profileUrl}>
                                Mijn accountgegevens
                            </Link>
                        </Button>
                    )}
                    <Button asChild variant="outline">
                        <Link href="/settings/security">
                            Mijn account beveiligen
                        </Link>
                    </Button>
                </div>
            )}
            {canInvite && (
                <form
                    className="space-y-4 border-t border-border pt-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (stale || form.processing || !canInvite) return;
                        setRequested(false);
                        const payload = {
                            loginEmail: form.data.loginEmail,
                            groupIds: form.data.groupIds,
                            version: form.data.version,
                        };
                        const idempotencyKey = requestKey(
                            [base, payload],
                            form.data.idempotencyKey,
                        );
                        form.setData('idempotencyKey', idempotencyKey);
                        form.transform(() => ({ ...payload, idempotencyKey }));
                        form.post(base + '/invitations', {
                            preserveScroll: true,
                            onSuccess: (page) => {
                                if (
                                    page.component === 'settings/security' ||
                                    page.component === 'auth/login'
                                ) {
                                    form.setError(
                                        'loginEmail',
                                        'De uitnodiging is niet opgeslagen. Bevestig eerst je MFA of meld je opnieuw aan.',
                                    );
                                    return;
                                }
                                setRequested(true);
                                form.setData(
                                    'idempotencyKey',
                                    crypto.randomUUID(),
                                );
                            },
                            onHttpException: (response) => {
                                form.setError(
                                    'version',
                                    response.status === 409 ||
                                        response.status === 412
                                        ? 'Deze gegevens zijn intussen gewijzigd. Je invoer is bewaard. Haal de huidige gegevens op.'
                                        : 'De uitnodiging is niet bevestigd. Controleer je actuele toegang en MFA voordat je opnieuw probeert.',
                                );
                                return false;
                            },
                            onNetworkError: () => {
                                form.setError(
                                    'loginEmail',
                                    'De verbinding is onderbroken. De uitnodiging is niet bevestigd; je invoer is bewaard.',
                                );
                                return false;
                            },
                        });
                    }}
                >
                    <h3 className="font-semibold">Een account uitnodigen</h3>
                    <CatalogVersion
                        expected={form.data.version}
                        current={contact.version}
                        changed={groupsChanged}
                        errors={form.errors}
                        latest={{
                            Contactadres: contact.email,
                            Groepen:
                                access.groups
                                    .map((group) => group.name)
                                    .join(', ') || 'Geen groepen',
                        }}
                        onUseCurrent={() => {
                            form.setData({
                                ...form.data,
                                groupIds: currentGroups,
                                version: contact.version,
                                idempotencyKey: crypto.randomUUID(),
                            });
                            form.clearErrors();
                        }}
                    />
                    <p className="text-sm text-muted-foreground">
                        Kies bewust het aanmeldadres. Een bestaand account
                        behoudt wachtwoord, MFA en persoonlijke gegevens. Dit
                        verandert het contactadres niet.
                    </p>
                    <div className="space-y-2">
                        <Label htmlFor="invite-login-email">
                            Aanmeldadres *
                        </Label>
                        <Input
                            id="invite-login-email"
                            name="loginEmail"
                            type="email"
                            required
                            maxLength={254}
                            value={form.data.loginEmail}
                            onChange={(event) =>
                                form.setData('loginEmail', event.target.value)
                            }
                        />
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Groepen:{' '}
                        {access.groups.map((group) => group.name).join(', ') ||
                            'Nog geen groepen gekozen'}
                        . Pas deze zo nodig eerst aan bij Groepen.
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Een uitnodiging aanvragen vereist actuele MFA.
                    </p>
                    <Errors errors={form.errors} />
                    <Button type="submit" disabled={form.processing || stale}>
                        Account uitnodigen
                    </Button>
                </form>
            )}
            {requested && (
                <p role="status">
                    De uitnodiging is aangevraagd. Aanmeldtoegang volgt pas na
                    geldige acceptatie; dit is nog geen bevestiging van
                    mailbezorging.
                </p>
            )}
        </section>
    );
}
export default function ContactDetail({
    ownProfileUrl,
    organisation,
    contact,
    account,
    access,
    groupOptions,
    effectivePermissions,
    configuredPermissions,
    appAccess = [],
    superAdminRemoval = null,
    security,
    can,
}: Props) {
    const base = `/organisations/${organisation.id}/contacts/${contact.id}`;
    const rightsView = contactPermissionView(
        account !== null,
        access.status,
        effectivePermissions,
        configuredPermissions ?? [],
    );
    return (
        <>
            <Head
                title={
                    contact.firstName +
                    ' ' +
                    contact.lastName +
                    ' · ' +
                    organisation.name
                }
            />
            <div className="mx-auto w-full max-w-6xl space-y-4 p-3 sm:p-5">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <SectionHeading
                        eyebrow={organisation.name}
                        title={contact.firstName + ' ' + contact.lastName}
                    >
                        Contactgegevens, groepen en toegang binnen deze
                        organisatie.
                    </SectionHeading>
                    {can.invite && (
                        <Button asChild className="min-h-11">
                            <a href="#security">Uitnodigen per e-mail</a>
                        </Button>
                    )}
                </div>
                <DetailTabs
                    labels={[
                        'Algemene gegevens',
                        'Bank',
                        'Rechten',
                        'Groepen',
                        'Beveiliging',
                        'Voorkeuren',
                    ]}
                    ids={[
                        'general',
                        'bank',
                        'app-rights',
                        'groups',
                        'security',
                        'preferences',
                    ]}
                >
                    {(tab) =>
                        tab === 0 ? (
                            <ContactGeneral
                                key={contact.version}
                                contact={contact}
                                base={base}
                                canEdit={can.edit}
                                ownProfileUrl={
                                    can.editOwn && account?.isOwnAccount
                                        ? ownProfileUrl
                                        : null
                                }
                            />
                        ) : tab === 1 ? (
                            <EmptyState title="Bankgegevens nog niet beschikbaar">
                                Dit onderdeel biedt nog geen formulier of opslag
                                voor bankgegevens.
                            </EmptyState>
                        ) : tab === 2 ? (
                            <ContactRights
                                access={access}
                                permissions={rightsView.permissions}
                                organisationId={organisation.id}
                                canView={can.viewPermissions}
                                current={rightsView.current}
                                notice={rightsView.notice}
                            />
                        ) : tab === 3 ? (
                            <>
                                <ContactGroups
                                    key={contact.version}
                                    contact={contact}
                                    access={access}
                                    options={groupOptions}
                                    base={base}
                                    canManage={can.manageGroups}
                                    appAssignments={appAccess}
                                />
                                <ContactSuperAdmin
                                    key={'super-admin-' + contact.version}
                                    contact={contact}
                                    account={account}
                                    access={access}
                                    assigned={
                                        typeof security?.isSuperAdmin ===
                                        'boolean'
                                            ? security.isSuperAdmin
                                            : null
                                    }
                                    canManage={can.manageSuperAdmin === true}
                                    removal={superAdminRemoval}
                                    targetMfaEnabled={
                                        security?.mfaEnabled ?? null
                                    }
                                    base={base}
                                />
                            </>
                        ) : tab === 4 ? (
                            <>
                                <ContactSecurity
                                    key={contact.version}
                                    contact={contact}
                                    account={account}
                                    access={access}
                                    security={security}
                                    base={base}
                                    canInvite={can.invite}
                                />
                                <ContactAccountStatus
                                    contact={contact}
                                    access={access}
                                    base={base}
                                    canSuspend={can.suspend === true}
                                    canReactivate={can.reactivate === true}
                                />
                            </>
                        ) : (
                            <section className={panel}>
                                <h2 className="text-xl font-bold">
                                    Voorkeuren
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Contactvoorkeuren zijn nog niet beschikbaar.
                                </p>
                                {account?.isOwnAccount && (
                                    <Button asChild variant="outline">
                                        <Link href="/settings/preferences">
                                            Mijn accountvoorkeuren
                                        </Link>
                                    </Button>
                                )}
                            </section>
                        )
                    }
                </DetailTabs>
            </div>
        </>
    );
}
