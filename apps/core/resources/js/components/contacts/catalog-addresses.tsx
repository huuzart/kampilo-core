import { useForm } from '@inertiajs/react';
import { EmptyState, StatusPill } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { MapPin, Plus } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import { CatalogAction } from './catalog-action';
import {
    CatalogFeedback,
    catalogLocationHeaders,
    CatalogField,
    CatalogVersion,
    catalogPanel,
    catalogSelect,
} from './catalog-fields';
import { addressLines, purposeLabels } from './catalog-types';
import type { CatalogAddress, CatalogContact } from './catalog-types';

export function CatalogAddressForm({
    base,
    address,
    onCancel,
}: {
    base: string;
    address?: CatalogAddress;
    onCancel: () => void;
}) {
    const id = useId();
    const form = useForm({
        label: address?.label ?? '',
        purpose: address?.purpose ?? 'general',
        street: address?.street ?? '',
        number: address?.number ?? '',
        postalCode: address?.postalCode ?? '',
        city: address?.city ?? '',
        country: address?.country ?? '',
        idempotencyKey: crypto.randomUUID(),
        ...(address ? { version: address.version } : {}),
    });
    const fields = [
        ['label', 'Naam van dit adres', 100],
        ['street', 'Straat', 255],
        ['number', 'Nummer / bus', 40],
        ['postalCode', 'Postcode', 32],
        ['city', 'Plaats', 100],
        ['country', 'Land', 100],
    ] as const;
    return (
        <form
            className={`${catalogPanel} space-y-5`}
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(
                    address ? 'patch' : 'post',
                    `${base}/addresses${address ? `/${address.id}` : ''}`,
                    { headers: catalogLocationHeaders(), preserveScroll: true, onSuccess: onCancel },
                );
            }}
        >
            <div>
                <h3 className="text-lg font-bold">
                    {address ? 'Adres aanpassen' : 'Adres toevoegen'}
                </h3>
                <p className="mt-1 text-sm text-muted-foreground">
                    Een adres hoort bij dit contact en krijgt geen eigen
                    account. Velden met * zijn verplicht.
                </p>
            </div>
            <fieldset
                className="grid gap-4 sm:grid-cols-2"
                disabled={form.processing}
            >
                <legend className="sr-only">Adresgegevens</legend>
                {fields.map(([key, label, maxLength]) => (
                    <CatalogField
                        key={key}
                        label={label}
                        name={key}
                        required
                        maxLength={maxLength}
                        value={form.data[key]}
                        error={form.errors[key]}
                        onChange={(event) =>
                            form.setData(key, event.target.value)
                        }
                    />
                ))}
                <div className="space-y-2">
                    <label
                        htmlFor={`${id}-purpose`}
                        className="text-sm font-medium"
                    >
                        Gebruik van het adres
                    </label>
                    <select
                        id={`${id}-purpose`}
                        name="purpose"
                        className={catalogSelect}
                        value={form.data.purpose}
                        onChange={(event) =>
                            form.setData(
                                'purpose',
                                event.target.value as CatalogAddress['purpose'],
                            )
                        }
                    >
                        {Object.entries(purposeLabels).map(([key, value]) => (
                            <option key={key} value={key}>
                                {value}
                            </option>
                        ))}
                    </select>
                </div>
            </fieldset>
            <CatalogFeedback errors={form.errors} />
            {address && (
                <CatalogVersion
                    expected={form.data.version}
                    current={address.version}
                    errors={form.errors}
                    latest={{
                        Naam: address.label,
                        Gebruik: purposeLabels[address.purpose],
                        Straat: address.street,
                        Nummer: address.number,
                        Postcode: address.postalCode,
                        Plaats: address.city,
                        Land: address.country,
                    }}
                    onUseCurrent={() => {
                        form.setData((data) => ({
                            ...data,
                            version: address.version,
                            idempotencyKey: crypto.randomUUID(),
                        }));
                        form.clearErrors();
                    }}
                />
            )}
            <div className="flex flex-wrap gap-3">
                <Button
                    type="submit"
                    className="min-h-11"
                    disabled={form.processing}
                >
                    {form.processing ? 'Opslaan…' : 'Adres opslaan'}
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

export function CatalogAddresses({
    contact,
    addresses,
    base,
    canManage,
    canEditPrimary,
}: {
    contact: CatalogContact;
    addresses: CatalogAddress[];
    base: string;
    canManage: boolean;
    canEditPrimary: boolean;
}) {
    const [editing, setEditing] = useState<string | null>(null);
    const selected = addresses.find((address) => address.id === editing);
    const focusedId =
        typeof window === 'undefined'
            ? null
            : new URLSearchParams(window.location.search).get('address');
    const focusVisible =
        focusedId !== null &&
        addresses.some((address) => address.id === focusedId);
    useEffect(() => {
        if (!focusVisible) return;
        const target = document.getElementById(`catalog-address-${focusedId}`);
        target?.focus({ preventScroll: true });
        target?.scrollIntoView({ block: 'center' });
    }, [focusedId, focusVisible]);
    return (
        <div className="space-y-5">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 className="text-xl font-bold">Adressen</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Beheer bezoek-, leverings- en facturatieadressen. Eén
                        adres is het hoofdadres van de fiche.
                    </p>
                </div>
                {canManage && !editing && (
                    <Button
                        type="button"
                        className="min-h-11"
                        variant="outline"
                        onClick={() => setEditing('new')}
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        Adres toevoegen
                    </Button>
                )}
            </div>
            {editing &&
                canManage &&
                (editing === 'new' || selected) &&
                (!selected?.isPrimary || canEditPrimary) && (
                    <CatalogAddressForm
                        key={editing}
                        base={base}
                        address={selected}
                        onCancel={() => setEditing(null)}
                    />
                )}
            {editing && editing !== 'new' && !selected && (
                <p role="alert" className="text-sm text-destructive">
                    Dit adres staat niet meer op deze pagina. Open de actuele
                    adrespagina om verder te werken.{' '}
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setEditing(null)}
                    >
                        Bewerken sluiten
                    </Button>
                </p>
            )}
            {addresses.length === 0 ? (
                <EmptyState title="Nog geen adressen">
                    Voeg een adres toe om dit contact makkelijker terug te
                    vinden.
                </EmptyState>
            ) : (
                <ul className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    {addresses.map((address) => (
                        <li
                            key={address.id}
                            id={`catalog-address-${address.id}`}
                            tabIndex={focusedId === address.id ? -1 : undefined}
                            className={`${catalogPanel} space-y-4 ${focusedId === address.id ? 'ring-2 ring-primary ring-offset-2' : ''}`}
                        >
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div className="flex max-w-full min-w-0 gap-3">
                                    <div className="shrink-0 self-start rounded-xl bg-accent p-3 text-primary">
                                        <MapPin
                                            className="size-5"
                                            aria-hidden="true"
                                        />
                                    </div>
                                    <div className="min-w-0">
                                        <h3 className="font-semibold break-words">
                                            {address.label}
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            {purposeLabels[address.purpose]}
                                        </p>
                                    </div>
                                </div>
                                {address.isPrimary && (
                                    <StatusPill tone="neutral">
                                        Hoofdadres
                                    </StatusPill>
                                )}
                            </div>
                            <address className="text-sm leading-6 break-words not-italic">
                                {addressLines(address).map((line, index) => (
                                    <div key={index}>{line}</div>
                                ))}
                            </address>
                            {canManage && (
                                <div className="flex flex-wrap gap-2 border-t border-border pt-4">
                                    {(!address.isPrimary || canEditPrimary) && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="min-h-11"
                                            onClick={() =>
                                                setEditing(address.id)
                                            }
                                        >
                                            Aanpassen
                                        </Button>
                                    )}
                                    {!address.isPrimary && (
                                        <>
                                            {canEditPrimary && (
                                                <CatalogAction
                                                    label="Als hoofdadres"
                                                    description="Dit wordt het hoofdadres op de contactfiche. Het vorige adres blijft beschikbaar als extra adres."
                                                    url={`${base}/addresses/${address.id}/primary`}
                                                    version={contact.version}
                                                />
                                            )}
                                            <CatalogAction
                                                label="Adres verwijderen"
                                                description="Dit extra adres wordt verwijderd. Het hoofdadres kun je niet verwijderen."
                                                url={`${base}/addresses/${address.id}`}
                                                version={address.version}
                                                method="delete"
                                                destructive
                                            />
                                        </>
                                    )}
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
