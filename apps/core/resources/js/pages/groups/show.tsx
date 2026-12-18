import { ModulePages } from '@kampilo/ui/components/module-overview';
import { Link, useForm } from '@inertiajs/react';
import { EmptyState, StatusPill } from '@kampilo/ui';
import type { RichTextValue } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { Switch } from '@kampilo/ui/components/switch';
import { MultilineField } from '@kampilo/ui/components/multiline-field';
import { RichTextViewer } from '@kampilo/ui/components/rich-text-viewer';
import { ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import {
    AccessShell,
    ConfirmAction,
    DetailTabs,
    Errors,
    panel,
    Status,
} from '@/components/access/common';
import type {
    Employee,
    Group,
    GroupCapabilities,
    Organisation,
    Permission,
} from '@/components/access/types';

type Props = {
    organisation: Organisation;
    group: Group;
    members: Employee[];
    employeeOptions: Employee[];
    permissions: Permission[];
    can: GroupCapabilities;
};
function General({
    group,
    base,
    can,
    organisationId,
}: {
    group: Group;
    base: string;
    can: GroupCapabilities;
    organisationId: string;
}) {
    const [saved, setSaved] = useState(false);
    const [failure, setFailure] = useState<string | null>(null);
    const form = useForm({
        name: group.name,
        description: group.description ?? '',
        descriptionRichText:
            group.descriptionRichText ??
            ({
                schemaVersion: 1,
                content: { type: 'doc', content: [{ type: 'paragraph' }] },
            } as RichTextValue),
        version: group.version,
        idempotencyKey: crypto.randomUUID(),
    });
    return (
        <div className="space-y-5">
            <form
                className={panel}
                onSubmit={(event) => {
                    event.preventDefault();
                    setSaved(false);
                    setFailure(null);
                    const submittedVersion = form.data.version;
                    form.transform((data) => ({
                        ...data,
                        version: submittedVersion,
                    }));
                    form.patch(base, {
                        preserveScroll: true,
                        onSuccess: (page) => {
                            const confirmedGroup = page.props.group as
                                | Partial<Group>
                                | null
                                | undefined;
                            const confirmedOrganisation = page.props
                                .organisation as
                                | Partial<Organisation>
                                | null
                                | undefined;
                            if (
                                page.component !== 'groups/show' ||
                                Object.keys(page.props.errors ?? {}).length >
                                    0 ||
                                confirmedGroup?.id !== group.id ||
                                confirmedOrganisation?.id !== organisationId ||
                                confirmedGroup.version !== submittedVersion + 1
                            ) {
                                setFailure(
                                    'De opslag is niet bevestigd voor deze bewerkte versie. Vernieuw de gegevens voordat je verdergaat.',
                                );
                                return;
                            }
                            form.setData('version', submittedVersion + 1);
                            setSaved(true);
                            form.setData('idempotencyKey', crypto.randomUUID());
                        },
                    });
                }}
            >
                <h2 className="text-xl font-bold">Over deze groep</h2>
                <div className="space-y-2">
                    <Label htmlFor="edit-name">Naam *</Label>
                    <Input
                        id="edit-name"
                        value={form.data.name}
                        disabled={!can.edit || group.isProtected}
                        required
                        maxLength={80}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                    />
                </div>
                <div className="space-y-2">
                    <Label htmlFor="edit-description">Omschrijving</Label>
                    <MultilineField
                        richText={false}
                        id="edit-description"
                        value={form.data.description}
                        disabled={!can.edit || group.isProtected}
                        maxLength={2000}
                        onChange={(event) =>
                            form.setData('description', event.target.value)
                        }
                    />
                </div>
                {can.edit && !group.isProtected ? (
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
                ) : group.descriptionRichText ? (
                    <div className="space-y-2">
                        <h3 className="text-sm font-medium">
                            Uitgebreide omschrijving
                        </h3>
                        <RichTextViewer
                            content={group.descriptionRichText}
                            profile="standard"
                        />
                    </div>
                ) : null}
                <Errors errors={form.errors} />
                {failure && (
                    <p role="alert" className="text-sm text-destructive">
                        {failure}
                    </p>
                )}
                {saved && (
                    <p role="status" className="text-sm">
                        De groep is bijgewerkt.
                    </p>
                )}
                {can.edit && !group.isProtected && (
                    <Button
                        type="submit"
                        disabled={form.processing}
                        className="min-h-11"
                    >
                        {form.processing ? 'Opslaan…' : 'Groep opslaan'}
                    </Button>
                )}
            </form>
            {can.delete && !group.isProtected && (
                <div className={panel}>
                    <h2 className="font-semibold">Groep verwijderen</h2>
                    <p className="text-sm text-muted-foreground">
                        Gebruikers verliezen de rechten die alleen via deze
                        groep worden toegekend.
                    </p>
                    <ConfirmAction
                        label="Groep verwijderen"
                        title="Deze groep verwijderen?"
                        description="De groepslidmaatschappen en toekenningen van deze groep vervallen. Gebruikers behouden eventuele rechten uit andere groepen."
                        url={base}
                        method="delete"
                        payload={{ version: group.version }}
                        destructive
                    />
                </div>
            )}
        </div>
    );
}
export function Members({
    group,
    members,
    options,
    base,
    can,
    organisationId,
    canViewRights = false,
}: {
    group: Group;
    members: Employee[];
    options: Employee[];
    base: string;
    can: boolean;
    organisationId: string;
    canViewRights?: boolean;
}) {
    const [selected, setSelected] = useState(
        members.map((member) => member.id),
    );
    return (
        <div className={panel}>
            <h2 className="text-xl font-bold">Gebruikers in deze groep</h2>
            {members.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Deze groep heeft nog geen gebruikers.
                </p>
            ) : (
                <ModulePages label="Gebruikers in de groep" items={members} size={6} key={group.id}>
                    {(pageRows) => (
                        <ul className="space-y-3">
                            {pageRows.map((member) => (
                                <li
                                    key={member.id}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-muted/50 p-3"
                                >
                                    <Link
                                        href={`/organisations/${organisationId}/employees/${member.id}`}
                                        className="font-medium underline-offset-4 hover:underline"
                                    >
                                        {member.firstName} {member.lastName}
                                    </Link>
                                    <div className="flex flex-wrap items-center gap-3">
                                        <Status status={member.status} />
                                        {canViewRights && (
                                            <Link
                                                href={`/organisations/${organisationId}/employees/${member.id}#rights`}
                                                className="inline-flex min-h-11 items-center rounded-lg border border-border px-3 text-sm font-medium hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                aria-label={`Effectieve rechten van ${member.firstName} ${member.lastName}`}
                                            >
                                                Effectieve rechten
                                            </Link>
                                        )}
                                    </div>
                                    {member.groups.length > 1 && (
                                        <p className="basis-full text-sm text-muted-foreground">
                                            Ook lid van:{' '}
                                            {member.groups
                                                .filter((item) => item.id !== group.id)
                                                .map((item) => item.name)
                                                .join(', ')}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </ModulePages>
            )}
            {can && !group.isProtected && (
                <>
                    <fieldset className="space-y-3">
                        <legend className="mb-3 font-semibold">
                            Gebruikers kiezen
                        </legend>
                        {options.map((employee) => (
                            <label
                                key={employee.id}
                                className="flex min-h-11 items-center gap-3 rounded-lg border border-border p-3"
                            >
                                <input
                                    type="checkbox"
                                    className="size-4 accent-primary"
                                    checked={selected.includes(employee.id)}
                                    onChange={(event) =>
                                        setSelected(
                                            event.target.checked
                                                ? [...selected, employee.id]
                                                : selected.filter(
                                                      (id) =>
                                                          id !== employee.id,
                                                  ),
                                        )
                                    }
                                />
                                <span className="min-w-0 break-words">
                                    {employee.firstName} {employee.lastName}
                                    {(employee.status === 'suspended' ||
                                        employee.status === 'archived') && (
                                        <span className="block text-xs text-muted-foreground">
                                            Bestaand groepslid: behouden of
                                            verwijderen. De toegang blijft
                                            uitgeschakeld.
                                        </span>
                                    )}
                                </span>
                                <span className="ml-auto">
                                    <Status status={employee.status} />
                                </span>
                            </label>
                        ))}
                    </fieldset>
                    <ConfirmAction
                        label="Gebruikers opslaan"
                        title="Gebruikers in deze groep aanpassen?"
                        description="Toegevoegde gebruikers krijgen de rechten van deze groep. Verwijderde gebruikers behouden eventuele rechten uit andere groepen."
                        method="put"
                        url={`${base}/members`}
                        payload={{
                            employeeIds: selected,
                            version: group.version,
                        }}
                    />
                </>
            )}
            {group.isProtected && (
                <p className="text-sm text-muted-foreground">
                    Deze groep beschermt het beheer van je organisatie. Beheer
                    een toegestaan lidmaatschap via het tabblad Groepen van de
                    gebruiker; de laatste actieve beheerder blijft beschermd.
                </p>
            )}
        </div>
    );
}
export function Permissions({
    permissions,
    group,
    base,
    can,
}: {
    permissions: Permission[];
    group: Group;
    base: string;
    can: boolean;
}) {
    const [selected, setSelected] = useState(
        permissions
            .filter(
                (permission) =>
                    permission.enabled &&
                    permission.assignmentEffect !== 'DENY',
            )
            .map((permission) => permission.key),
    );
    const [search, setSearch] = useState('');
    const visible = permissions.filter((permission) =>
        `${permission.label} ${permission.appLabel} ${permission.category}`
            .toLocaleLowerCase('nl')
            .includes(search.toLocaleLowerCase('nl')),
    );
    const grouped = new Map<string, Permission[]>();
    for (const permission of visible) {
        const key = `${permission.appKey}:${permission.category}`;
        grouped.set(key, [...(grouped.get(key) ?? []), permission]);
    }
    const changed = permissions.some(
        (permission) =>
            permission.canManage &&
            permission.assignmentEffect !== 'DENY' &&
            permission.enabled !== selected.includes(permission.key),
    );
    return (
        <div className="space-y-5">
            <div className={panel}>
                <h2 className="text-xl font-bold">Rechten voor {group.name}</h2>
                <p className="text-sm text-muted-foreground">
                    {group.membersCount}{' '}
                    {group.membersCount === 1
                        ? 'gebruiker met account'
                        : 'gebruikers met account'}{' '}
                    in deze groep. Kies per functie wat deze groep mag doen.
                </p>
            </div>
            <div className="rounded-lg bg-accent p-4 text-sm text-accent-foreground">
                <strong>Aan</strong> geeft dit recht via deze groep.{' '}
                <strong>Uit</strong> betekent dat deze groep het recht niet
                toekent; rechten uit andere groepen blijven gelden.
            </div>
            <div className="space-y-2">
                <Label htmlFor="permission-search">Zoek een recht</Label>
                <Input
                    id="permission-search"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder="Functie, app of categorie"
                    maxLength={80}
                />
            </div>
            {visible.length === 0 ? (
                <EmptyState title="Geen rechten gevonden">
                    Pas je zoekopdracht aan. Rechten verschijnen hier
                    automatisch voor geregistreerde apps.
                </EmptyState>
            ) : (
                [...grouped.entries()].map(([key, items]) => (
                    <section key={key} className={panel}>
                        <h2 className="text-lg font-bold">
                            {items[0].appLabel}{' '}
                            <span className="font-normal text-muted-foreground">
                                · {items[0].category}
                            </span>
                        </h2>
                        <div className="divide-y divide-border">
                            {items.map((permission) => {
                                const active = permission.status === 'active';
                                const denied =
                                    permission.assignmentEffect === 'DENY';
                                const disabled =
                                    !can ||
                                    group.isProtected ||
                                    !active ||
                                    denied ||
                                    !permission.canManage;
                                return (
                                    <div
                                        key={permission.key}
                                        className="flex min-h-14 flex-wrap items-start gap-4 py-4"
                                    >
                                        <div className="min-w-0 flex-1 space-y-1">
                                            <span className="font-semibold">
                                                {permission.label}
                                            </span>
                                            {permission.sensitive && (
                                                <span className="ml-2 inline-flex items-center gap-1 text-xs text-warning-text">
                                                    <ShieldCheck
                                                        className="size-3"
                                                        aria-hidden="true"
                                                    />
                                                    Gevoelig
                                                </span>
                                            )}
                                            {permission.description && (
                                                <p className="text-sm text-muted-foreground">
                                                    {permission.description}
                                                </p>
                                            )}
                                            {active &&
                                                !denied &&
                                                !permission.canManage &&
                                                !group.isProtected && (
                                                    <p className="text-sm text-muted-foreground">
                                                        Dit recht kun je niet
                                                        wijzigen met jouw
                                                        huidige toegang.
                                                    </p>
                                                )}
                                            {!active && (
                                                <p className="text-sm text-muted-foreground">
                                                    Niet actief. De configuratie
                                                    blijft bewaard en geeft nu
                                                    geen toegang.
                                                </p>
                                            )}
                                            {denied && active && (
                                                <p className="text-sm text-muted-foreground">
                                                    Deze blokkering gaat voor op
                                                    rechten uit andere groepen
                                                    en is beschermd tegen gewone
                                                    wijzigingen.
                                                </p>
                                            )}
                                        </div>
                                        {denied ? (
                                            <StatusPill tone="warning">
                                                <ShieldCheck
                                                    className="mr-1 inline size-3"
                                                    aria-hidden="true"
                                                />
                                                Geblokkeerd door deze groep
                                            </StatusPill>
                                        ) : (
                                            <span className="mt-1 flex shrink-0 items-center gap-2 text-sm">
                                                <span aria-hidden="true">
                                                    {selected.includes(
                                                        permission.key,
                                                    )
                                                        ? 'Aan'
                                                        : 'Uit'}
                                                </span>
                                                <Switch
                                                    aria-label={`${permission.label} via ${group.name}`}
                                                    disabled={disabled}
                                                    checked={selected.includes(
                                                        permission.key,
                                                    )}
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        setSelected(
                                                            checked
                                                                ? [
                                                                      ...selected,
                                                                      permission.key,
                                                                  ]
                                                                : selected.filter(
                                                                      (value) =>
                                                                          value !==
                                                                          permission.key,
                                                                  ),
                                                        )
                                                    }
                                                />
                                            </span>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    </section>
                ))
            )}
            {can && !group.isProtected && (
                <div className="sticky bottom-3 rounded-xl border border-border bg-card p-4 shadow-sm">
                    <ConfirmAction
                        label="Rechten opslaan"
                        title="Groepsrechten aanpassen?"
                        description="Deze wijzigingen gelden voor alle gebruikers in deze groep. Controleer extra zorgvuldig de rechten met het label Gevoelig."
                        method="put"
                        url={`${base}/permissions`}
                        payload={{
                            permissions: selected.filter((key) =>
                                permissions.some(
                                    (permission) =>
                                        permission.key === key &&
                                        permission.assignmentEffect !==
                                            'DENY' &&
                                        permission.canManage,
                                ),
                            ),
                            version: group.version,
                        }}
                        disabled={!changed}
                    />
                </div>
            )}
        </div>
    );
}
export default function GroupDetail({
    organisation,
    group,
    members,
    employeeOptions,
    permissions,
    can,
}: Props) {
    const base = `/organisations/${organisation.id}/groups/${group.id}`;
    return (
        <AccessShell
            organisation={organisation}
            section="groups"
            title={group.name}
            action={
                group.isProtected ? (
                    <StatusPill>
                        <ShieldCheck
                            className="mr-1 inline size-4"
                            aria-hidden="true"
                        />
                        Beschermde groep
                    </StatusPill>
                ) : undefined
            }
        >
            {group.isProtected && (
                <aside className="rounded-lg bg-accent p-4 text-sm text-accent-foreground">
                    Deze groep bewaart een veilige beheerroute voor je
                    organisatie. De naam, instellingen en rechten zijn
                    beschermd.
                </aside>
            )}
            <DetailTabs
                labels={['Rechten', 'Gebruikers', 'Gegevens']}
                ids={['rights', 'members', 'general']}
            >
                {(tab) =>
                    tab === 0 ? (
                        <Permissions
                            key={group.version}
                            permissions={permissions}
                            group={group}
                            base={base}
                            can={can.managePermissions}
                        />
                    ) : tab === 1 ? (
                        <Members
                            key={group.version}
                            group={group}
                            members={members}
                            options={employeeOptions}
                            base={base}
                            can={can.manageMembers}
                            organisationId={organisation.id}
                            canViewRights={permissions.length > 0}
                        />
                    ) : (
                        <General
                            key={`${organisation.id}:${group.id}`}
                            group={group}
                            base={base}
                            can={can}
                            organisationId={organisation.id}
                        />
                    )
                }
            </DetailTabs>
        </AccessShell>
    );
}
