import { Head, Link, useForm } from '@inertiajs/react';
import { SectionHeading } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Card, CardContent } from '@kampilo/ui/components/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@kampilo/ui/components/dialog';
import { Input } from '@kampilo/ui/components/input';
import { Checkbox } from '@kampilo/ui/components/checkbox';
import { Label } from '@kampilo/ui/components/label';
import { useId } from 'react';

type Role = {
    key: string;
    label: string;
    actions: string[];
    version: number;
    proposal: boolean;
    archived: boolean;
};

type DefinitionVerification = {
    operation: 'definition';
    input: Pick<Role, 'label' | 'actions' | 'version'>;
    verified: boolean;
};

type ArchiveVerification = {
    operation: 'archive';
    input: Pick<Role, 'archived' | 'version'>;
    verified: boolean;
};

type DeleteVerification = {
    operation: 'delete';
    input: Pick<Role, 'version'>;
    verified: boolean;
};

type Props = {
    organisation: { id: string; name: string };
    app: { slug: string; name: string };
    rights: Record<string, string>;
    roles: Role[];
    selected: string | null;
    base: string;
    projectRoleMfa:
        | DefinitionVerification
        | ArchiveVerification
        | DeleteVerification
        | null;
};

function RoleForm({
    role,
    rights,
    base,
    verification,
}: {
    role?: Role;
    rights: Props['rights'];
    base: string;
    verification: DefinitionVerification | null;
}) {
    const labelId = useId();
    const form = useForm(
        verification?.input ?? {
            label: role?.label ?? '',
            actions: role?.actions ?? [],
            version: role?.version ?? 0,
        },
    );

    return (
        <form
            className="space-y-5"
            onSubmit={(event) => {
                event.preventDefault();
                if (role) {
                    form.put(`${base}/${role.key}`);
                } else {
                    form.post(base, { onSuccess: () => form.reset() });
                }
            }}
        >
            {verification && (
                <p role="status" className="text-sm text-muted-foreground">
                    {verification.verified
                        ? 'Je invoer is hersteld. Sla de rol op om de wijziging door te voeren.'
                        : 'Je invoer is hersteld. Sla de rol opnieuw op om je MFA te bevestigen.'}
                </p>
            )}
            <div className="space-y-2">
                <Label htmlFor={labelId}>Rolnaam</Label>
                <Input
                    id={labelId}
                    maxLength={120}
                    required
                    value={form.data.label}
                    onChange={(event) =>
                        form.setData('label', event.target.value)
                    }
                />
                {form.errors.label && (
                    <p className="text-sm text-destructive" role="alert">
                        {form.errors.label}
                    </p>
                )}
            </div>
            <fieldset className="space-y-2">
                <legend className="mb-2 text-sm font-semibold">
                    Projectrechten
                </legend>
                {Object.entries(rights).map(([key, label]) => (
                    <label
                        className="flex min-h-11 items-center gap-3"
                        key={key}
                    >
                        <Checkbox
                            checked={form.data.actions.includes(key)}
                            onCheckedChange={(checked) =>
                                form.setData(
                                    'actions',
                                    checked === true
                                        ? [...form.data.actions, key]
                                        : form.data.actions.filter(
                                              (action) => action !== key,
                                          ),
                                )
                            }
                        />
                        {label}
                    </label>
                ))}
            </fieldset>
            {(form.errors.actions || form.errors.version) && (
                <p className="text-sm text-destructive" role="alert">
                    {form.errors.actions ?? form.errors.version}
                </p>
            )}
            <Button
                disabled={form.processing || (!form.isDirty && !verification)}
            >
                {role ? 'Rol opslaan' : 'Rol aanmaken'}
            </Button>
        </form>
    );
}

function RoleStatusForm({
    role,
    base,
    assignmentsUrl,
    verification,
}: {
    role: Role;
    base: string;
    assignmentsUrl: string;
    verification: ArchiveVerification | null;
}) {
    const form = useForm(
        verification?.input ?? {
            archived: !role.archived,
            version: role.version,
        },
    );
    return (
        <form
            className="space-y-3"
            onSubmit={(event) => {
                event.preventDefault();
                if (!form.processing) form.patch(`${base}/${role.key}/status`);
            }}
        >
            <p
                className="text-sm text-muted-foreground"
                role={verification ? 'status' : undefined}
            >
                {verification
                    ? verification.verified
                        ? 'Bevestig de wijziging met de knop hieronder.'
                        : 'Bevestig je MFA om de wijziging door te voeren.'
                    : role.archived
                      ? 'Herstel de rol om ze weer te kunnen toewijzen.'
                      : 'Een gearchiveerde rol verdwijnt uit de keuzelijst en kan later worden hersteld.'}
            </p>
            {(form.errors.archived || form.errors.version) && (
                <p className="text-sm text-destructive" role="alert">
                    {form.errors.archived ?? form.errors.version}{' '}
                    {!role.archived && (
                        <Link className="underline" href={assignmentsUrl}>
                            Rol toewijzen
                        </Link>
                    )}
                </p>
            )}
            <Button variant="outline" type="submit" disabled={form.processing}>
                {form.data.archived ? 'Rol archiveren' : 'Rol herstellen'}
            </Button>
        </form>
    );
}

function RoleLinks({
    roles,
    base,
    selected,
}: Pick<Props, 'roles' | 'base' | 'selected'>) {
    return (
        <ul className="divide-y">
            {roles.map((role) => (
                <li key={role.key}>
                    <Link
                        href={`${base}?role=${role.key}`}
                        aria-current={
                            role.key === selected ? 'page' : undefined
                        }
                        className="flex min-h-11 items-center justify-between gap-2 text-sm font-medium hover:underline aria-[current=page]:text-primary"
                    >
                        <span>{role.label}</span>
                        {role.proposal && (
                            <span className="text-xs text-muted-foreground">
                                Voorstel
                            </span>
                        )}
                    </Link>
                </li>
            ))}
        </ul>
    );
}

function RoleDeleteForm({
    role,
    base,
    verification,
}: {
    role: Role;
    base: string;
    verification: DeleteVerification | null;
}) {
    const form = useForm({
        version: verification?.input.version ?? role.version,
        confirmed: true,
    });

    return (
        <div className="space-y-2 border-t pt-4">
            {verification && (
                <p className="text-sm text-muted-foreground" role="status">
                    {verification.verified
                        ? 'Bevestig het wissen opnieuw om door te gaan.'
                        : 'Bevestig je MFA om de rol definitief te wissen.'}
                </p>
            )}
            <Dialog>
                <DialogTrigger asChild>
                    <Button type="button" variant="destructive">
                        Definitief wissen
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Projectrol definitief wissen?</DialogTitle>
                        <DialogDescription>
                            Je wist de rol {role.label} en de rechten die in
                            deze rol zijn ingesteld. Deze handeling kan je niet
                            ongedaan maken.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        className="space-y-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (!form.processing)
                                form.delete(`${base}/${role.key}`);
                        }}
                    >
                        {(form.errors.confirmed || form.errors.version) && (
                            <p
                                className="text-sm text-destructive"
                                role="alert"
                            >
                                {form.errors.confirmed ?? form.errors.version}
                            </p>
                        )}
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button
                                    type="button"
                                    variant="outline"
                                    autoFocus
                                >
                                    Annuleren
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={form.processing}
                            >
                                Definitief wissen
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

export default function ProjectRoleDefinitions({
    organisation,
    app,
    rights,
    roles,
    selected,
    base,
    projectRoleMfa,
}: Props) {
    const current = roles.find((role) => role.key === selected);
    const archived = roles.filter((role) => role.archived);
    const title = `${app.name} · Rollen beheren`;
    const assignmentsUrl = `/organisations/${organisation.id}/${app.slug}/configuration/project-roles`;

    return (
        <>
            <Head title={title} />
            <div className="mx-auto grid w-full max-w-5xl gap-6 p-4 sm:p-8">
                <SectionHeading eyebrow={organisation.name} title={title}>
                    <p className="text-sm text-muted-foreground">
                        Leg vast welke projectrechten samen in een rol zitten.
                        Wijs de rol daarna toe binnen een project.
                    </p>
                </SectionHeading>
                <div className="grid items-start gap-4 md:grid-cols-[minmax(12rem,1fr)_2fr]">
                    <Card>
                        <CardContent className="space-y-3">
                            <Button asChild variant="outline">
                                <Link
                                    href={base}
                                    aria-current={current ? undefined : 'page'}
                                >
                                    Nieuwe rol
                                </Link>
                            </Button>
                            <RoleLinks
                                roles={roles.filter((role) => !role.archived)}
                                base={base}
                                selected={selected}
                            />
                            {archived.length > 0 && (
                                <details
                                    open={current?.archived}
                                    className="border-t pt-3"
                                >
                                    <summary className="cursor-pointer text-sm font-medium">
                                        Gearchiveerde rollen
                                    </summary>
                                    <RoleLinks
                                        roles={archived}
                                        base={base}
                                        selected={selected}
                                    />
                                </details>
                            )}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="space-y-4">
                            <h2 className="font-semibold">
                                {current?.archived
                                    ? current.label
                                    : current
                                      ? 'Rol wijzigen'
                                      : 'Nieuwe rol'}
                            </h2>
                            {current?.archived ? (
                                <ul className="list-disc space-y-1 pl-5 text-sm">
                                    {current.actions.map((action) => (
                                        <li key={action}>
                                            {rights[action] ?? action}
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <RoleForm
                                    key={`${current?.key ?? 'new'}:${current?.version ?? 0}`}
                                    role={current}
                                    rights={rights}
                                    base={base}
                                    verification={
                                        projectRoleMfa?.operation ===
                                        'definition'
                                            ? projectRoleMfa
                                            : null
                                    }
                                />
                            )}
                            {current && (
                                <div className="border-t pt-4">
                                    <RoleStatusForm
                                        key={`${current.key}:${current.version}`}
                                        role={current}
                                        base={base}
                                        assignmentsUrl={assignmentsUrl}
                                        verification={
                                            projectRoleMfa?.operation ===
                                            'archive'
                                                ? projectRoleMfa
                                                : null
                                        }
                                    />
                                </div>
                            )}
                            {current?.archived && (
                                <RoleDeleteForm
                                    key={`${current.key}:${current.version}`}
                                    role={current}
                                    base={base}
                                    verification={
                                        projectRoleMfa?.operation === 'delete'
                                            ? projectRoleMfa
                                            : null
                                    }
                                />
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}
