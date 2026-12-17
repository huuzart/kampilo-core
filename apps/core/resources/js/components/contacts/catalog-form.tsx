import { useForm } from '@inertiajs/react';
import { Button } from '@kampilo/ui/components/button';
import { useId, useState } from 'react';
import {
    CatalogFeedback,
    CatalogField,
    CatalogVersion,
    catalogSelect,
} from './catalog-fields';
import { CatalogPicker } from './catalog-picker';
import {
    defaultRelationType,
    kindLabels,
    relationDetailLabel,
    relationFamily,
    relationLabels,
    relationTypesFor,
} from './catalog-types';
import type {
    CatalogContact,
    CatalogRelation,
    ContactKind,
    ContactReference,
} from './catalog-types';

type CatalogInput = {
    kind: ContactKind;
    firstName: string;
    lastName: string;
    name: string;
    email: string;
    phone: string;
    locale: string;
    addressStreet: string;
    addressNumber: string;
    addressPostalCode: string;
    addressCity: string;
    addressCountry: string;
    parentContactId: string;
    relationType: CatalogRelation['type'];
    function: string;
    idempotencyKey: string;
    version?: number;
};

export function catalogProfilePayload(
    data: CatalogInput,
    editing: boolean,
    related: boolean,
) {
    const {
        kind,
        firstName,
        lastName,
        name,
        parentContactId,
        relationType,
        function: roleFunction,
        ...shared
    } = data;
    return {
        ...shared,
        ...(!editing ? { kind } : {}),
        ...(kind === 'person' ? { firstName, lastName } : { name }),
        ...(kind === 'branch' && !editing && !related
            ? { parentContactId }
            : {}),
        ...(related ? { relationType, function: roleFunction } : {}),
    };
}

export function CatalogForm({
    url,
    lookupBase,
    contact,
    related = false,
    defaultKind = 'person',
    parentCompany,
    sourceContact,
    allowedKinds = ['person', 'company', 'branch'],
    onCancel,
    onSaved,
}: {
    url: string;
    lookupBase: string;
    contact?: CatalogContact;
    related?: boolean;
    defaultKind?: ContactKind;
    parentCompany?: ContactReference;
    sourceContact?: ContactReference;
    allowedKinds?: ContactKind[];
    onCancel?: () => void;
    onSaved?: (saved?: CatalogContact) => void;
}) {
    const id = useId();
    const [parent, setParent] = useState<ContactReference | null>(
        parentCompany ?? null,
    );
    const form = useForm<CatalogInput>({
        kind: contact?.kind ?? defaultKind,
        firstName: contact?.firstName ?? '',
        lastName: contact?.lastName ?? '',
        name: contact?.name ?? '',
        email: contact?.email ?? '',
        phone: contact?.phone ?? '',
        locale: contact?.locale ?? 'nl',
        addressStreet: contact?.address.street ?? '',
        addressNumber: contact?.address.number ?? '',
        addressPostalCode: contact?.address.postalCode ?? '',
        addressCity: contact?.address.city ?? '',
        addressCountry: contact?.address.country ?? '',
        parentContactId: parentCompany?.id ?? '',
        relationType: defaultRelationType(
            sourceContact?.kind ?? 'company',
            defaultKind,
        ),
        function: '',
        idempotencyKey: crypto.randomUUID(),
        ...(contact ? { version: contact.version } : {}),
    });
    const person = form.data.kind === 'person';
    const nameOnlyAvailable =
        person &&
        (!related || sourceContact?.kind === 'person') &&
        (!contact ||
            (!contact.email && !contact.phone && !contact.primaryAddressId));
    const [nameOnly, setNameOnly] = useState(
        Boolean(contact && nameOnlyAvailable),
    );
    const nameOnlyMode = nameOnlyAvailable && nameOnly;
    const allFields = [
        ...(person
            ? ([
                  ['firstName', 'Voornaam', 100, 'text'],
                  ['lastName', 'Achternaam', 100, 'text'],
              ] as const)
            : ([
                  [
                      'name',
                      form.data.kind === 'company'
                          ? 'Bedrijfsnaam'
                          : 'Naam van de vestiging',
                      255,
                      'text',
                  ],
              ] as const)),
        ['email', 'E-mailadres', 254, 'email'],
        ['phone', 'Telefoonnummer', 40, 'tel'],
        ['addressStreet', 'Straat', 255, 'text'],
        ['addressNumber', 'Nummer / bus', 40, 'text'],
        ['addressPostalCode', 'Postcode', 32, 'text'],
        ['addressCity', 'Plaats', 100, 'text'],
        ['addressCountry', 'Land', 100, 'text'],
    ] as const;
    const fields = nameOnlyMode
        ? allFields.filter(([key]) => key === 'firstName' || key === 'lastName')
        : allFields;
    return (
        <form
            className="space-y-5"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) =>
                    nameOnlyMode
                        ? {
                              firstName: data.firstName,
                              lastName: data.lastName,
                              locale: data.locale,
                              idempotencyKey: data.idempotencyKey,
                              ...(related
                                  ? {
                                        nameOnly: true,
                                        relationType: data.relationType,
                                        function: data.function,
                                    }
                                  : {}),
                              ...(contact
                                  ? { version: contact.version }
                                  : { kind: 'person' }),
                          }
                        : catalogProfilePayload(
                              data,
                              Boolean(contact),
                              related,
                          ),
                );
                form.submit(
                    contact ? 'patch' : 'post',
                    nameOnlyMode && !related ? url + '/name-only' : url,
                    {
                        preserveScroll: true,
                        onSuccess: (page) => {
                            form.setData('idempotencyKey', crypto.randomUUID());
                            onSaved?.(page.props.contact as CatalogContact | undefined);
                        },
                    },
                );
            }}
        >
            <div className="space-y-2">
                <h2 className="text-xl font-bold">
                    {contact
                        ? 'Contactgegevens aanpassen'
                        : related
                          ? 'Nieuw contact maken en koppelen'
                          : 'Contact toevoegen'}
                </h2>
                <p className="text-sm text-muted-foreground">
                    Je maakt een gedeelde contactfiche. Dit maakt geen account
                    aan en geeft geen toegang. Velden met * zijn verplicht.
                </p>
            </div>
            {!contact && (
                <div className="space-y-2">
                    <label
                        htmlFor={`${id}-kind`}
                        className="text-sm font-medium"
                    >
                        Type contact *
                    </label>
                    <select
                        id={`${id}-kind`}
                        name="kind"
                        className={catalogSelect}
                        value={form.data.kind}
                        disabled={form.processing}
                        onChange={(event) => {
                            const kind = event.target.value as ContactKind;
                            form.setData((data) => ({
                                ...data,
                                kind,
                                relationType: defaultRelationType(
                                    sourceContact?.kind ?? 'company',
                                    kind,
                                ),
                            }));
                        }}
                    >
                        {allowedKinds.map((kind) => (
                            <option key={kind} value={kind}>
                                {kindLabels[kind]}
                            </option>
                        ))}
                    </select>
                </div>
            )}
            {nameOnlyAvailable && (
                <label className="flex min-h-11 items-center gap-3 text-sm font-medium">
                    <input
                        type="checkbox"
                        checked={nameOnlyMode}
                        onChange={(event) => setNameOnly(event.target.checked)}
                    />
                    Alleen naam vastleggen
                </label>
            )}
            {form.data.kind === 'branch' && !contact && !related && (
                <CatalogPicker
                    base={lookupBase}
                    kind="company"
                    label="Bij welk bedrijf hoort deze vestiging? *"
                    value={parent}
                    onSelect={(value) => {
                        setParent(value);
                        form.setData('parentContactId', value?.id ?? '');
                    }}
                    disabled={form.processing}
                />
            )}
            <fieldset
                disabled={form.processing}
                className="grid min-w-0 gap-4 sm:grid-cols-2"
            >
                <legend className="sr-only">
                    Contactgegevens en hoofdadres
                </legend>
                {fields.map(([key, label, maxLength, type]) => (
                    <CatalogField
                        key={key}
                        name={key}
                        label={label}
                        maxLength={maxLength}
                        type={type}
                        required
                        value={form.data[key]}
                        error={form.errors[key]}
                        onChange={(event) =>
                            form.setData(key, event.target.value)
                        }
                    />
                ))}
                <div className="space-y-2">
                    <label
                        htmlFor={`${id}-locale`}
                        className="text-sm font-medium"
                    >
                        Taal *
                    </label>
                    <select
                        id={`${id}-locale`}
                        name="locale"
                        className={catalogSelect}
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
            </fieldset>
            {related && (
                <fieldset
                    disabled={form.processing}
                    className="grid gap-4 sm:grid-cols-2"
                >
                    <legend className="mb-3 font-semibold">
                        Relatie met deze fiche
                    </legend>
                    <div className="space-y-2">
                        <label
                            htmlFor={`${id}-relation`}
                            className="text-sm font-medium"
                        >
                            Rol *
                        </label>
                        <select
                            id={`${id}-relation`}
                            className={catalogSelect}
                            value={form.data.relationType}
                            onChange={(event) =>
                                form.setData(
                                    'relationType',
                                    event.target
                                        .value as CatalogRelation['type'],
                                )
                            }
                        >
                            {Object.entries(relationLabels)
                                .filter(([key]) =>
                                    relationTypesFor(
                                        sourceContact?.kind ?? 'company',
                                        form.data.kind,
                                    ).includes(key as CatalogRelation['type']),
                                )
                                .map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                        </select>
                        {relationFamily(form.data.relationType) === 'sibling' && form.data.relationType !== 'sibling' && (
                            <p className="text-sm text-muted-foreground">
                                Op de andere fiche staat ‘Broer of zus’.
                            </p>
                        )}
                    </div>
                    <CatalogField
                        label={relationDetailLabel(form.data.relationType)}
                        name="function"
                        maxLength={160}
                        value={form.data.function}
                        onChange={(event) =>
                            form.setData('function', event.target.value)
                        }
                    />
                </fieldset>
            )}
            <CatalogFeedback errors={form.errors} />
            {contact && (
                <CatalogVersion
                    expected={form.data.version}
                    current={contact.version}
                    errors={form.errors}
                    latest={{
                        Naam: contact.displayName,
                        'E-mailadres': contact.email,
                        Telefoon: contact.phone,
                        Straat: contact.address.street,
                        Nummer: contact.address.number,
                        Postcode: contact.address.postalCode,
                        Plaats: contact.address.city,
                        Land: contact.address.country,
                        Taal: contact.locale,
                    }}
                    onUseCurrent={() => {
                        form.setData((data) => ({
                            ...data,
                            version: contact.version,
                            idempotencyKey: crypto.randomUUID(),
                        }));
                        form.clearErrors();
                    }}
                />
            )}
            <p className="text-xs text-muted-foreground">
                Opslaan vraagt een actuele MFA-controle. Je hoofdadres blijft
                onderdeel van de contactgegevens.
            </p>
            <div className="flex flex-wrap gap-3">
                <Button
                    type="submit"
                    className="min-h-11"
                    disabled={
                        form.processing ||
                        (form.data.kind === 'branch' &&
                            !contact &&
                            !related &&
                            !parent)
                    }
                >
                    {form.processing
                        ? 'Opslaan…'
                        : contact
                          ? 'Wijzigingen opslaan'
                          : related
                            ? 'Maken en koppelen'
                            : 'Contact maken'}
                </Button>
                {onCancel && (
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        disabled={form.processing}
                        onClick={onCancel}
                    >
                        Annuleren
                    </Button>
                )}
            </div>
        </form>
    );
}
