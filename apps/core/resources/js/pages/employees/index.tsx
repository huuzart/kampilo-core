import { ModuleList } from '@kampilo/ui/components/module-overview';
import { UsersRound as ListIcon, Mail as AttentionIcon, UserRoundCheck as ReadyIcon } from 'lucide-react';
import { Link, router, useForm } from '@inertiajs/react';
import { EmptyState } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { Plus, Search, Users } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import {
    AccessShell,
    Errors,
    panel,
    SecurityNote,
    Status,
    date,
} from '@/components/access/common';
import type {
    Employee,
    GroupSummary,
    Organisation,
} from '@/components/access/types';

type Props = {
    organisation: Organisation;
    employees: { data: Employee[]; nextCursor: string | null };
    groupOptions: GroupSummary[];
    can: { create: boolean };
    filters?: { search?: string; status?: string };
};
export default function Employees({
    organisation,
    employees,
    groupOptions,
    can,
    filters = {},
}: Props) {
    const [creating, setCreating] = useState(false);
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [saved, setSaved] = useState(false);
    const form = useForm({
        firstName: '',
        lastName: '',
        email: '',
        locale: 'nl',
        groupIds: [] as string[],
        idempotencyKey: crypto.randomUUID(),
    });
    const base = `/organisations/${organisation.id}/employees`;
    return (
        <AccessShell
            organisation={organisation}
            section="employees"
            title={
                filters.status === 'invited' ? 'Uitnodigingen' : 'Gebruikers'
            }
            action={
                can.create && (
                    <Button
                        type="button"
                        className="min-h-11"
                        onClick={() => setCreating(!creating)}
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        Gebruiker uitnodigen
                    </Button>
                )
            }
        >
            {creating && can.create && (
                <form
                    className={panel}
                    onSubmit={(event) => {
                        event.preventDefault();
                        setSaved(false);
                        form.post(base, {
                            onSuccess: () => {
                                form.reset();
                                setSaved(true);
                                form.setData(
                                    'idempotencyKey',
                                    crypto.randomUUID(),
                                );
                            },
                            preserveScroll: true,
                        });
                    }}
                >
                    <h2 className="text-xl font-bold">
                        Een gebruiker uitnodigen
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        De toegang en profielgegevens hieronder gelden voor{' '}
                        {organisation.name}. Een bestaand Kampilo-account
                        behoudt het eigen wachtwoord en de eigen beveiliging.
                    </p>
                    <div className="grid gap-5 sm:grid-cols-2">
                        {[
                            {
                                key: 'firstName',
                                label: 'Voornaam',
                                type: 'text',
                                complete: 'given-name',
                            },
                            {
                                key: 'lastName',
                                label: 'Achternaam',
                                type: 'text',
                                complete: 'family-name',
                            },
                            {
                                key: 'email',
                                label: 'E-mailadres',
                                type: 'email',
                                complete: 'email',
                            },
                        ].map((field) => (
                            <div key={field.key} className="space-y-2">
                                <Label htmlFor={`new-${field.key}`}>
                                    {field.label} *
                                </Label>
                                <Input
                                    id={`new-${field.key}`}
                                    type={field.type}
                                    autoComplete={field.complete}
                                    required
                                    maxLength={
                                        field.key === 'email' ? 254 : 100
                                    }
                                    value={
                                        form.data[
                                            field.key as
                                                | 'firstName'
                                                | 'lastName'
                                                | 'email'
                                        ]
                                    }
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
                                    aria-describedby={`error-${field.key}`}
                                />
                                <InputError
                                    id={`error-${field.key}`}
                                    message={form.errors[field.key as 'email']}
                                />
                            </div>
                        ))}
                        <div className="space-y-2">
                            <Label htmlFor="new-locale">Taal *</Label>
                            <select
                                id="new-locale"
                                className="min-h-11 w-full rounded-lg border border-input bg-background px-3"
                                value={form.data.locale}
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
                    <fieldset className="space-y-3">
                        <legend className="mb-3 font-semibold">Groepen</legend>
                        {groupOptions.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Er zijn nog geen groepen die je kunt toekennen.
                                Zonder groep heeft de gebruiker geen functionele
                                rechten.
                            </p>
                        ) : (
                            groupOptions.map((group) => (
                                <label
                                    key={group.id}
                                    className="flex min-h-11 items-center gap-3 rounded-lg border border-border p-3"
                                >
                                    <input
                                        type="checkbox"
                                        className="size-4 accent-primary"
                                        checked={form.data.groupIds.includes(
                                            group.id,
                                        )}
                                        onChange={(event) =>
                                            form.setData(
                                                'groupIds',
                                                event.target.checked
                                                    ? [
                                                          ...form.data.groupIds,
                                                          group.id,
                                                      ]
                                                    : form.data.groupIds.filter(
                                                          (id) =>
                                                              id !== group.id,
                                                      ),
                                            )
                                        }
                                    />
                                    <span>{group.name}</span>
                                </label>
                            ))
                        )}
                    </fieldset>
                    <SecurityNote />
                    <Errors errors={form.errors} />
                    <div className="flex flex-wrap gap-3">
                        <Button
                            type="submit"
                            className="min-h-11"
                            disabled={form.processing}
                        >
                            {form.processing
                                ? 'Uitnodigen…'
                                : 'Gebruiker uitnodigen'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setCreating(false)}
                            disabled={form.processing}
                        >
                            Annuleren
                        </Button>
                    </div>
                </form>
            )}
            {saved && (
                <p
                    role="status"
                    className="rounded-lg bg-accent p-4 text-sm text-accent-foreground"
                >
                    De gebruiker is aangemaakt. De uitnodigingsstatus wordt door
                    Kampilo bijgehouden.
                </p>
            )}
            <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    router.get(
                        base,
                        { search, status },
                        { preserveState: true, replace: true },
                    );
                }}
            >
                <div className="min-w-0 flex-1 space-y-2">
                    <Label htmlFor="employee-search">Zoek in je team</Label>
                    <Input
                        id="employee-search"
                        placeholder="Naam of e-mailadres"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        maxLength={100}
                    />
                </div>
                <div className="space-y-2">
                    <Label htmlFor="employee-status">Status</Label>
                    <select
                        id="employee-status"
                        value={status}
                        onChange={(event) => setStatus(event.target.value)}
                        className="min-h-11 rounded-lg border border-input bg-background px-3"
                    >
                        <option value="">Alle statussen</option>
                        <option value="invited">Uitgenodigd</option>
                        <option value="active">Actief</option>
                        <option value="suspended">Geschorst</option>
                        <option value="archived">Gearchiveerd</option>
                    </select>
                </div>
                <Button type="submit" variant="outline" className="min-h-11">
                    <Search className="size-4" aria-hidden="true" />
                    Zoeken
                </Button>
            </form>
            {employees.data.length === 0 ? (
                <EmptyState title="Hier krijgt je team een plek">
                    Er zijn geen gebruikers gevonden. Pas je zoekopdracht aan of
                    nodig een eerste gebruiker uit.
                </EmptyState>
            ) : (
                <ModuleList key={JSON.stringify([filters.search, filters.status, employees.nextCursor])} items={employees.data}
                    label="Gebruikers · op deze pagina"
                    all={{ name: 'Gebruikers', icon: ListIcon }}
                    attention={{ name: 'Uitgenodigd', icon: AttentionIcon, matches: (r) => r.status === 'invited' }}
                    ready={{ name: 'Actief', icon: ReadyIcon, matches: (r) => r.status === 'active' }}>
                    {(pageRows) => (
                        <ul className="space-y-3">
                            {pageRows.map((employee) => (
                                <li
                                    key={employee.id}
                                    className="rounded-xl border border-border bg-card p-5 shadow-sm"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-4">
                                        <div className="flex min-w-0 gap-3">
                                            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary-subtle text-primary-text">
                                                <Users
                                                    className="size-5"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            <div className="min-w-0">
                                                <Link
                                                    href={`${base}/${employee.id}`}
                                                    className="font-semibold break-words text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                                                >
                                                    {employee.firstName}{' '}
                                                    {employee.lastName}
                                                </Link>
                                                <p className="mt-1 text-sm break-all text-muted-foreground">
                                                    {employee.email}
                                                </p>
                                            </div>
                                        </div>
                                        <Status status={employee.status} />
                                    </div>
                                    <div className="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                                        <p className="text-muted-foreground">
                                            Groepen:{' '}
                                            <span className="text-foreground">
                                                {employee.groups
                                                    .map((group) => group.name)
                                                    .join(', ') || 'Nog geen groepen'}
                                            </span>
                                        </p>
                                        <p className="text-muted-foreground">
                                            Laatste login:{' '}
                                            <span className="text-foreground">
                                                {date(employee.lastLoginAt)}
                                            </span>
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </ModuleList>
            )}
            {employees.nextCursor && (
                <Button asChild variant="outline" className="min-h-11">
                    <Link
                        href={`${base}?${new URLSearchParams({ cursor: employees.nextCursor, search: filters.search ?? '', status: filters.status ?? '' })}`}
                        preserveState
                    >
                        Volgende gebruikers
                    </Link>
                </Button>
            )}
        </AccessShell>
    );
}
