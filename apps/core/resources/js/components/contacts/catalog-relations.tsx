import { Link, useForm } from '@inertiajs/react';
import { EmptyState } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Link2, Plus } from 'lucide-react';
import { useId, useState } from 'react';
import { CatalogAction } from './catalog-action';
import {
    CatalogFeedback,
    CatalogField,
    CatalogVersion,
    catalogPanel,
    catalogSelect,
} from './catalog-fields';
import { CatalogForm } from './catalog-form';
import { CatalogPicker } from './catalog-picker';
import {
    kindLabels,
    personalRelationTypes,
    relationDetailLabel,
    relationLabels,
} from './catalog-types';
import type {
    CatalogContact,
    CatalogRelation,
    ContactKind,
    ContactReference,
} from './catalog-types';

export function groupRelations(relations: CatalogRelation[]) {
    const groups = new Map<
        string,
        { contact: ContactReference; relations: CatalogRelation[] }
    >();
    for (const relation of relations) {
        const current = groups.get(relation.otherContact.id) ?? {
            contact: relation.otherContact,
            relations: [],
        };
        current.relations.push(relation);
        groups.set(relation.otherContact.id, current);
    }
    return [...groups.values()];
}

function relationDate(value: string) {
    const date = new Date(value);
    return Number.isNaN(date.getTime())
        ? 'Datum niet beschikbaar'
        : new Intl.DateTimeFormat('nl-BE', {
              dateStyle: 'medium',
              timeZone: 'UTC',
          }).format(date);
}

function LinkRelation({
    contact,
    base,
    lookupBase,
    relations,
    onCancel,
}: {
    contact: CatalogContact;
    base: string;
    lookupBase: string;
    relations: CatalogRelation[];
    onCancel: () => void;
}) {
    const id = useId();
    const [target, setTarget] = useState<ContactReference | null>(null);
    const form = useForm({
        targetContactId: '',
        type: (contact.kind === 'branch'
            ? 'branch'
            : contact.kind === 'person'
              ? 'personal'
              : 'contact') as CatalogRelation['type'],
        function: '',
        idempotencyKey: crypto.randomUUID(),
    });
    const targetKind: ContactKind =
        contact.kind === 'person'
            ? personalRelationTypes.includes(form.data.type)
                ? 'person'
                : 'company'
            : contact.kind === 'branch'
              ? 'company'
              : form.data.type === 'branch'
                ? 'branch'
                : form.data.type === 'partner'
                  ? 'company'
                  : 'person';
    const choices = Object.entries(relationLabels).filter(([key]) =>
        contact.kind === 'branch'
            ? key === 'branch'
            : contact.kind === 'person'
              ? [
                    ...personalRelationTypes,
                    'employee',
                    'contact',
                    'billing',
                ].includes(key as CatalogRelation['type'])
              : !personalRelationTypes.includes(key as CatalogRelation['type']),
    );
    return (
        <form
            className={`${catalogPanel} space-y-5`}
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`${base}/relations`, {
                    preserveScroll: true,
                    onSuccess: onCancel,
                });
            }}
        >
            <div>
                <h3 className="text-lg font-bold">Bestaand contact koppelen</h3>
                <p className="mt-1 text-sm text-muted-foreground">
                    Kies een rol en zoek het contact. Dezelfde actieve relatie
                    kun je niet dubbel toevoegen.
                </p>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-2">
                    <label
                        htmlFor={`${id}-type`}
                        className="text-sm font-medium"
                    >
                        Rol *
                    </label>
                    <select
                        id={`${id}-type`}
                        name="type"
                        className={catalogSelect}
                        value={form.data.type}
                        disabled={form.processing}
                        onChange={(event) => {
                            form.setData((data) => ({
                                ...data,
                                type: event.target
                                    .value as CatalogRelation['type'],
                                targetContactId: '',
                            }));
                            setTarget(null);
                        }}
                    >
                        {choices.map(([key, value]) => (
                            <option key={key} value={key}>
                                {value}
                            </option>
                        ))}
                    </select>
                </div>
                <CatalogField
                    label={relationDetailLabel(form.data.type)}
                    name="function"
                    maxLength={160}
                    value={form.data.function}
                    disabled={form.processing}
                    onChange={(event) =>
                        form.setData('function', event.target.value)
                    }
                    error={form.errors.function}
                />
            </div>
            <CatalogPicker
                key={targetKind}
                base={lookupBase}
                kind={targetKind}
                label={`Zoek een ${kindLabels[targetKind].toLocaleLowerCase('nl-BE')} om te koppelen`}
                value={target}
                excludeId={contact.id}
                linkedIds={relations
                    .filter(
                        (relation) =>
                            relation.isCurrent &&
                            (relation.type === form.data.type ||
                                ([
                                    'father',
                                    'mother',
                                    'son',
                                    'daughter',
                                ].includes(relation.type) &&
                                    [
                                        'father',
                                        'mother',
                                        'son',
                                        'daughter',
                                    ].includes(form.data.type))),
                    )
                    .map((relation) => relation.otherContact.id)}
                onSelect={(value) => {
                    setTarget(value);
                    form.setData('targetContactId', value?.id ?? '');
                }}
                disabled={form.processing}
            />
            <CatalogFeedback errors={form.errors} />
            <p className="text-sm text-muted-foreground">
                De relatie begint vandaag. Dit geeft geen aanmeldtoegang.
            </p>
            <div className="flex flex-wrap gap-3">
                <Button
                    type="submit"
                    className="min-h-11"
                    disabled={!target || form.processing}
                >
                    {form.processing ? 'Koppelen…' : 'Contact koppelen'}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    disabled={form.processing}
                    onClick={onCancel}
                >
                    Annuleren
                </Button>
            </div>
        </form>
    );
}

function EditRelation({
    relation,
    base,
    onCancel,
}: {
    relation: CatalogRelation;
    base: string;
    onCancel: () => void;
}) {
    const form = useForm({
        function: relation.function ?? '',
        version: relation.version,
        idempotencyKey: crypto.randomUUID(),
    });
    return (
        <form
            className="space-y-3 rounded-lg bg-muted/50 p-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.patch(`${base}/relations/${relation.id}`, {
                    preserveScroll: true,
                    onSuccess: onCancel,
                });
            }}
        >
            <CatalogField
                label={relationDetailLabel(relation.type)}
                name="function"
                maxLength={160}
                value={form.data.function}
                disabled={form.processing}
                error={form.errors.function}
                onChange={(event) =>
                    form.setData('function', event.target.value)
                }
            />
            <CatalogFeedback errors={form.errors} />
            <CatalogVersion
                expected={form.data.version}
                current={relation.version}
                errors={form.errors}
                latest={{
                    Rol: relation.label,
                    [relationDetailLabel(relation.type)]: relation.function,
                }}
                onUseCurrent={() => {
                    form.setData((data) => ({
                        ...data,
                        version: relation.version,
                        idempotencyKey: crypto.randomUUID(),
                    }));
                    form.clearErrors();
                }}
            />
            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={form.processing}>
                    Opslaan
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    disabled={form.processing}
                    onClick={onCancel}
                >
                    Annuleren
                </Button>
            </div>
        </form>
    );
}

export function CatalogRelations({
    contact,
    relations,
    base,
    lookupBase,
    readBase,
    canManage,
    canCreate,
    canLookup,
}: {
    contact: CatalogContact;
    relations: CatalogRelation[];
    base: string;
    lookupBase: string;
    readBase: string;
    canManage: boolean;
    canCreate: boolean;
    canLookup: boolean;
}) {
    const [mode, setMode] = useState<'link' | 'new' | null>(null);
    const [history, setHistory] = useState(false);
    const [editing, setEditing] = useState<string | null>(null);
    const visible = relations.filter(
        (relation) => history || relation.isCurrent,
    );
    const groups = groupRelations(visible);
    return (
        <div className="space-y-5">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 className="text-xl font-bold">
                        Gerelateerde contacten
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Mensen, bedrijven en vestigingen waarmee dit contact
                        verbonden is.
                    </p>
                </div>
                {canManage && contact.kind !== 'branch' && !mode && (
                    <div className="flex flex-wrap gap-2">
                        {canLookup && (
                            <Button
                                type="button"
                                className="min-h-11"
                                variant="outline"
                                onClick={() => setMode('link')}
                            >
                                <Link2 className="size-4" aria-hidden="true" />
                                Bestaand koppelen
                            </Button>
                        )}
                        {canCreate && (
                            <Button
                                type="button"
                                className="min-h-11"
                                onClick={() => setMode('new')}
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                Nieuw en koppelen
                            </Button>
                        )}
                    </div>
                )}
            </div>
            {mode === 'link' && canManage && canLookup && (
                <LinkRelation
                    contact={contact}
                    base={base}
                    lookupBase={lookupBase}
                    relations={relations}
                    onCancel={() => setMode(null)}
                />
            )}
            {mode === 'new' && canManage && canCreate && (
                <div className={catalogPanel}>
                    <CatalogForm
                        url={`${base}/related-contacts`}
                        lookupBase={lookupBase}
                        related
                        sourceContact={contact}
                        allowedKinds={
                            contact.kind === 'company'
                                ? ['person', 'company', 'branch']
                                : ['person', 'company']
                        }
                        defaultKind={'person'}
                        parentCompany={
                            contact.kind === 'company' ? contact : undefined
                        }
                        onCancel={() => setMode(null)}
                        onSaved={() => setMode(null)}
                    />
                </div>
            )}
            <label className="flex min-h-11 w-fit cursor-pointer items-center gap-3 text-sm">
                <input
                    type="checkbox"
                    checked={history}
                    onChange={(event) => setHistory(event.target.checked)}
                    className="size-4 accent-primary"
                />
                Ook beëindigde relaties tonen
            </label>
            {groups.length === 0 ? (
                <EmptyState
                    title={
                        history ? 'Nog geen relaties' : 'Geen actieve relaties'
                    }
                >
                    Koppel een bestaand contact of maak een nieuw contact aan.
                    De gegevens blijven ook in het algemene contactenoverzicht
                    vindbaar.
                </EmptyState>
            ) : (
                <ul className="space-y-4">
                    {groups.map((group) => (
                        <li
                            key={group.contact.id}
                            className={`${catalogPanel} space-y-4`}
                        >
                            <div className="flex flex-col items-start justify-between gap-3 sm:flex-row">
                                <div className="max-w-full min-w-0 sm:flex-1">
                                    <Link
                                        href={`${readBase}/${group.contact.id}`}
                                        className="text-lg font-semibold break-words text-primary-text underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                    >
                                        {group.contact.displayName}
                                    </Link>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {kindLabels[group.contact.kind]}
                                    </p>
                                </div>
                                <Button
                                    asChild
                                    variant="ghost"
                                    className="shrink-0"
                                >
                                    <Link
                                        href={`${readBase}/${group.contact.id}`}
                                    >
                                        Fiche openen
                                    </Link>
                                </Button>
                            </div>
                            <ul className="space-y-3">
                                {group.relations.map((relation) => (
                                    <li
                                        key={relation.id}
                                        className="space-y-3 rounded-xl border border-border p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-4">
                                            <div className="max-w-full min-w-0">
                                                <p className="font-medium break-words">
                                                    {relation.label ||
                                                        relationLabels[
                                                            relation.type
                                                        ]}
                                                </p>
                                                {relation.function && (
                                                    <p className="mt-1 text-sm break-words">
                                                        {relationDetailLabel(
                                                            relation.type,
                                                        )}
                                                        : {relation.function}
                                                    </p>
                                                )}
                                                <p className="mt-1 text-sm text-muted-foreground">
                                                    {relation.isCurrent
                                                        ? 'Sinds '
                                                        : 'Van '}
                                                    {relationDate(
                                                        relation.startedAt,
                                                    )}
                                                    {relation.endedAt
                                                        ? ` tot ${relationDate(relation.endedAt)}`
                                                        : ''}
                                                    {!relation.isCurrent
                                                        ? ' · Beëindigd'
                                                        : ''}
                                                </p>
                                            </div>
                                            {canManage &&
                                                relation.isCurrent && (
                                                    <div className="flex flex-wrap gap-2">
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setEditing(
                                                                    relation.id,
                                                                )
                                                            }
                                                        >
                                                            {relationDetailLabel(
                                                                relation.type,
                                                            )}{' '}
                                                            aanpassen
                                                        </Button>
                                                        {relation.type !==
                                                            'branch' && (
                                                            <CatalogAction
                                                                label="Relatie beëindigen"
                                                                description="De relatie eindigt vandaag en blijft in de geschiedenis staan. De contactfiche en eventuele aanmeldtoegang blijven bestaan."
                                                                url={`${base}/relations/${relation.id}/end`}
                                                                version={
                                                                    relation.version
                                                                }
                                                            />
                                                        )}
                                                    </div>
                                                )}
                                        </div>
                                        {editing === relation.id &&
                                            canManage && (
                                                <EditRelation
                                                    relation={relation}
                                                    base={base}
                                                    onCancel={() =>
                                                        setEditing(null)
                                                    }
                                                />
                                            )}
                                    </li>
                                ))}
                            </ul>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
