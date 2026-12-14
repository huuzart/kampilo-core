import { Link, useForm } from '@inertiajs/react';

import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { EffectiveRights } from '@/components/access/effective-rights';
import InputError from '@/components/input-error';
import {
    AccessShell,
    ConfirmAction,
    DetailTabs,
    Errors,
    panel,
    SecurityNote,
    Status,
    date,
} from '@/components/access/common';
import type {
    CoreAccount,
    Employee,
    EmployeeCapabilities,
    EmployeeSecurity,
    EffectivePermission,
    GroupSummary,
    Organisation,
} from '@/components/access/types';

type Props = {
    organisation: Organisation;
    employee: Employee;
    groupOptions: GroupSummary[];
    effectivePermissions: EffectivePermission[];
    security: EmployeeSecurity;
    account?: CoreAccount;
    can: EmployeeCapabilities;
};
function Profile({
    employee,
    base,
    can,
}: {
    employee: Employee;
    base: string;
    can: boolean;
}) {
    const [saved, setSaved] = useState(false);
    const form = useForm({
        firstName: employee.firstName,
        lastName: employee.lastName,
        email: employee.email,
        locale: employee.locale,
        version: employee.version,
        idempotencyKey: crypto.randomUUID(),
    });
    return (
        <form
            className={panel}
            onSubmit={(event) => {
                event.preventDefault();
                setSaved(false);
                form.transform((data) => ({
                    ...data,
                    version: employee.version,
                }));
                form.patch(base, {
                    preserveScroll: true,
                    onSuccess: () => {
                        setSaved(true);
                        form.setData('idempotencyKey', crypto.randomUUID());
                    },
                });
            }}
        >
            <h2 className="text-xl font-bold">Profiel in deze organisatie</h2>
            <p className="text-sm text-muted-foreground">
                Deze contactgegevens gelden voor {employee.firstName} binnen
                deze organisatie. Het aanmeldadres en de persoonlijke
                accountbeveiliging wijzigen hier niet.
            </p>
            <div className="grid gap-5 sm:grid-cols-2">
                {[
                    { key: 'firstName', label: 'Voornaam', type: 'text' },
                    { key: 'lastName', label: 'Achternaam', type: 'text' },
                    { key: 'email', label: 'Contactmail', type: 'email' },
                ].map((field) => (
                    <div key={field.key} className="space-y-2">
                        <Label htmlFor={`profile-${field.key}`}>
                            {field.label} *
                        </Label>
                        <Input
                            id={`profile-${field.key}`}
                            type={field.type}
                            value={
                                form.data[
                                    field.key as
                                        | 'firstName'
                                        | 'lastName'
                                        | 'email'
                                ]
                            }
                            required
                            maxLength={field.key === 'email' ? 254 : 100}
                            disabled={!can}
                            onChange={(event) =>
                                form.setData(
                                    field.key as
                                        | 'firstName'
                                        | 'lastName'
                                        | 'email',
                                    event.target.value,
                                )
                            }
                            aria-invalid={Boolean(
                                form.errors[field.key as 'email'],
                            )}
                            aria-describedby={`profile-error-${field.key}`}
                        />
                        <InputError
                            id={`profile-error-${field.key}`}
                            message={form.errors[field.key as 'email']}
                        />
                    </div>
                ))}
                <div className="space-y-2">
                    <Label htmlFor="profile-locale">Taal</Label>
                    <select
                        id="profile-locale"
                        className="min-h-11 w-full rounded-lg border border-input bg-background px-3"
                        value={form.data.locale}
                        disabled={!can}
                        onChange={(event) =>
                            form.setData('locale', event.target.value)
                        }
                    >
                        <option value="nl">Nederlands</option>
                        <option value="fr">Frans</option>
                        <option value="en">Engels</option>
                    </select>
                </div>
            </div>
            <Errors errors={form.errors} />
            {saved && (
                <p role="status" className="text-sm">
                    De profielgegevens zijn opgeslagen.
                </p>
            )}
            {can && (
                <Button
                    type="submit"
                    className="min-h-11"
                    disabled={form.processing}
                >
                    {form.processing ? 'Opslaan…' : 'Profiel opslaan'}
                </Button>
            )}
        </form>
    );
}
export function Memberships({
    employee,
    options,
    base,
    can,
    organisationId,
}: {
    employee: Employee;
    options: GroupSummary[];
    base: string;
    can: boolean;
    organisationId: string;
}) {
    const [selected, setSelected] = useState(
        employee.groups.map((group) => group.id),
    );
    return (
        <div className={panel}>
            <h2 className="text-xl font-bold">Groepen van deze gebruiker</h2>
            <p className="text-sm text-muted-foreground">
                Rechten komen via groepen. Het lidmaatschap van een extra groep
                kan aanvullende toegang geven.
            </p>
            <ul className="flex flex-wrap gap-2">
                {employee.groups.map((group) => (
                    <li key={group.id}>
                        <Link
                            href={`/organisations/${organisationId}/groups/${group.id}`}
                            className="inline-flex min-h-11 items-center rounded-lg border border-border px-3 text-sm font-medium hover:bg-muted"
                        >
                            {group.name}
                        </Link>
                    </li>
                ))}
            </ul>
            {employee.groups.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    Nog geen groepen; er zijn geen groepsrechten toegekend.
                </p>
            )}
            {can && (
                <>
                    <fieldset className="space-y-3">
                        <legend className="mb-3 font-semibold">
                            Groepen kiezen
                        </legend>
                        {(employee.status === 'suspended' ||
                            employee.status === 'archived') && (
                            <p className="text-sm text-muted-foreground">
                                Je kunt bestaande koppelingen behouden of
                                verwijderen. Nieuwe groepen toekennen kan alleen
                                aan actieve of uitgenodigde gebruikers; hun
                                toegang blijft uitgeschakeld.
                            </p>
                        )}
                        {options.map((group) => (
                            <label
                                key={group.id}
                                className="flex min-h-11 items-center gap-3 rounded-lg border border-border p-3"
                            >
                                <input
                                    type="checkbox"
                                    className="size-4 accent-primary"
                                    checked={selected.includes(group.id)}
                                    disabled={
                                        (employee.status === 'suspended' ||
                                            employee.status === 'archived') &&
                                        !employee.groups.some(
                                            (existing) =>
                                                existing.id === group.id,
                                        )
                                    }
                                    onChange={(event) =>
                                        setSelected(
                                            event.target.checked
                                                ? [...selected, group.id]
                                                : selected.filter(
                                                      (id) => id !== group.id,
                                                  ),
                                        )
                                    }
                                />
                                <span>{group.name}</span>
                                {group.isProtected && (
                                    <ShieldCheck
                                        className="ml-auto size-4 text-primary-text"
                                        aria-label="Beschermde groep"
                                    />
                                )}
                            </label>
                        ))}
                    </fieldset>
                    <ConfirmAction
                        label="Groepen opslaan"
                        title="Groepslidmaatschappen aanpassen?"
                        description="De toegang van deze gebruiker wordt opnieuw bepaald aan de hand van de gekozen groepen. Een laatste beheerder kan niet verwijderd worden."
                        method="put"
                        url={`${base}/groups`}
                        payload={{
                            groupIds: selected,
                            version: employee.version,
                        }}
                    />
                </>
            )}
        </div>
    );
}
export function Rights({
    permissions,
    organisationId,
}: {
    permissions: EffectivePermission[];
    organisationId: string;
}) {
    return (
        <section className={panel}>
            <h2 className="text-xl font-bold">Effectieve rechten</h2>
            <p className="text-sm text-muted-foreground">
                Dit overzicht toont de actuele toegang en de herkomst per groep.
                Rechten wijzigen doe je in de groep die ze toekent.
            </p>
            <EffectiveRights
                permissions={permissions}
                organisationId={organisationId}
            />
        </section>
    );
}
export default function EmployeeDetail({
    organisation,
    employee,
    groupOptions,
    effectivePermissions,
    security,
    account,
    can,
}: Props) {
    const base = `/organisations/${organisation.id}/employees/${employee.id}`;
    return (
        <AccessShell
            organisation={organisation}
            section="employees"
            title={`${employee.firstName} ${employee.lastName}`}
            action={<Status status={employee.status} />}
        >
            {account && (
                <section className={panel} aria-label="Core-account">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="space-y-2">
                            <h2 className="text-lg font-bold">Core-account</h2>
                            <p className="text-sm text-muted-foreground">
                                Aanmelden en persoonlijke accountbeveiliging
                                gebruiken dit adres. De toegang hieronder geldt
                                voor {organisation.name}.
                            </p>
                            <p className="font-semibold break-all">
                                {account.email}
                            </p>
                        </div>
                        {account.profileUrl && (
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <Link href={account.profileUrl}>
                                    Mijn accountgegevens
                                </Link>
                            </Button>
                        )}
                    </div>
                </section>
            )}
            <DetailTabs
                ids={['general', 'groups', 'rights', 'security']}
                labels={[
                    'Algemene gegevens',
                    'Groepen',
                    'Effectieve rechten',
                    'Beveiliging',
                ]}
            >
                {(tab) =>
                    tab === 0 ? (
                        <Profile
                            key={`${employee.id}:${employee.version}`}
                            employee={employee}
                            base={base}
                            can={can.edit}
                        />
                    ) : tab === 1 ? (
                        <Memberships
                            key={`${employee.id}:${employee.version}`}
                            employee={employee}
                            options={groupOptions}
                            base={base}
                            can={can.manageGroups}
                            organisationId={organisation.id}
                        />
                    ) : tab === 2 ? (
                        <Rights
                            permissions={effectivePermissions}
                            organisationId={organisation.id}
                        />
                    ) : (
                        <div className={panel}>
                            <h2 className="text-xl font-bold">
                                Veilige toegang
                            </h2>
                            <dl className="grid gap-5 text-sm sm:grid-cols-2">
                                <div>
                                    <dt className="text-muted-foreground">
                                        Account bevestigd
                                    </dt>
                                    <dd className="mt-1 font-semibold">
                                        {security.identityConfirmed
                                            ? 'Bevestigd'
                                            : 'Nog niet bevestigd'}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Tweestapsverificatie
                                    </dt>
                                    <dd className="mt-1 font-semibold">
                                        {security.mfaEnabled
                                            ? 'Ingeschakeld'
                                            : 'Nog niet ingesteld'}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Laatste login
                                    </dt>
                                    <dd className="mt-1">
                                        {date(employee.lastLoginAt)}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Laatste uitnodiging
                                    </dt>
                                    <dd className="mt-1">
                                        {date(security.lastInvitationAt)}
                                    </dd>
                                </div>
                            </dl>
                            <p className="text-sm text-muted-foreground">
                                De gebruiker beheert het eigen wachtwoord en MFA
                                via het persoonlijke account. Een schorsing hier
                                stopt de toegang tot deze organisatie.
                            </p>
                            <SecurityNote />
                            <div className="flex flex-wrap gap-3">
                                {can.invite &&
                                    employee.status === 'invited' && (
                                        <ConfirmAction
                                            label="Uitnodiging verzenden"
                                            title="Uitnodiging verzenden?"
                                            description={`De uitnodiging gaat naar het oorspronkelijke aanmeldadres${security.invitationEmail ? `: ${security.invitationEmail}` : ''}. Een bestaand account behoudt zijn wachtwoord en MFA.`}
                                            url={`${base}/invitations`}
                                            payload={{
                                                version: employee.version,
                                            }}
                                        />
                                    )}
                                {can.suspend &&
                                    employee.status === 'active' && (
                                        <ConfirmAction
                                            label="Toegang schorsen"
                                            title="Gebruiker schorsen?"
                                            description="Deze gebruiker krijgt geen toegang meer tot deze organisatie, ook niet via bestaande groepsrechten."
                                            url={`${base}/status`}
                                            payload={{
                                                status: 'suspended',
                                                version: employee.version,
                                            }}
                                            destructive
                                        />
                                    )}
                                {can.reactivate &&
                                    employee.status === 'suspended' && (
                                        <ConfirmAction
                                            label="Reactiveren"
                                            title="Gebruiker reactiveren?"
                                            description="De gebruiker kan opnieuw toegang krijgen volgens de actuele groepen en organisatiestatus."
                                            url={`${base}/status`}
                                            payload={{
                                                status: 'active',
                                                version: employee.version,
                                            }}
                                        />
                                    )}
                                {can.archive &&
                                    employee.status !== 'archived' && (
                                        <ConfirmAction
                                            label="Archiveren"
                                            title="Gebruiker archiveren?"
                                            description="Deze gebruiker behoudt historische gegevens, maar krijgt geen actieve toegang tot deze organisatie."
                                            url={`${base}/status`}
                                            payload={{
                                                status: 'archived',
                                                version: employee.version,
                                            }}
                                            destructive
                                        />
                                    )}
                            </div>
                        </div>
                    )
                }
            </DetailTabs>
        </AccessShell>
    );
}
