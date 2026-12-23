import { profileRequirements } from '@/lib/contact-requirements';
import { useForm } from '@inertiajs/react';
import { Button } from '@kampilo/ui/components/button';
import { useId, useState } from 'react';
import {
    CatalogFeedback,
    catalogLocationHeaders,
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
    companyNumber: string;
    vatNumber: string;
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
        companyNumber,
        vatNumber,
        parentContactId,
        relationType,
        function: roleFunction,
        ...shared
    } = data;
    return {
        ...shared,
        ...(!editing ? { kind } : {}),
        ...(kind === 'person' ? { firstName, lastName } : { name }),
        ...(kind === 'company'
            ? {
                  companyNumber: companyNumber.trim() || null,
                  vatNumber: vatNumber.trim() || null,
              }
            : {}),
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
        companyNumber: contact?.companyNumber ?? '',
        vatNumber: contact?.vatNumber ?? '',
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
    const requirements = profileRequirements(
        form.data,
        Boolean(contact),
        Boolean(contact?.primaryAddressId),
        related,
    );
    const fields = [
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
        ...(form.data.kind === 'company'
            ? ([
                  ['companyNumber', 'Ondernemingsnummer', 40, 'text'],
                  ['vatNumber', 'Btw-nummer', 40, 'text'],
              ] as const)
            : []),
        ['email', 'E-mailadres', 254, 'email'],
        ['phone', 'Telefoonnummer', 40, 'tel'],
        ['addressStreet', 'Straat', 255, 'text'],
        ['addressNumber', 'Nummer / bus', 40, 'text'],
        ['addressPostalCode', 'Postcode', 32, 'text'],
        ['addressCity', 'Plaats', 100, 'text'],
        ['addressCountry', 'Land', 100, 'text'],
    ] as const;
    return (
        <form
            className="w-full min-w-0 space-y-5 wrap-anywhere"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) =>
                    catalogProfilePayload(data, Boolean(contact), related),
                );
                form.submit(
                    contact ? 'patch' : 'post',
                    url,
                    {
                        headers: catalogLocationHeaders(),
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
                            form.clearErrors('companyNumber', 'vatNumber');
                            form.setData((data) => ({
                                ...data,
                                kind,
                                companyNumber: '',
                                vatNumber: '',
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
            <p className="text-sm text-muted-foreground">
                E-mail, telefoon en adres zijn optioneel. Vul een adres volledig
                in als je het opgeeft.
                {form.data.kind === 'company' && (
                    <span className="block">
                        Je kunt het ondernemingsnummer of btw-nummer later aanvullen.
                        Zonder beide nummers blijft de fiche bij Onvolledig staan.
                    </span>
                )}
            </p>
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
                className="grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2"
            >
                <legend className="sr-only">
                    Contactgegevens en hoofdadres
                </legend>
                {fields.map(([key, label, maxLength, type]) => (
                    <CatalogField
                        key={key}
                        name={key}
                        label={label}
                        fullRow={key === 'name'}
                        maxLength={maxLength}
                        type={type}
                        required={requirements.required(key)}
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
                    className="grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2"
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
            <CatalogFeedback
                errors={form.errors}
                requireMfa={requirements.requireMfa}
            />
            {contact && (
                <CatalogVersion
                    expected={form.data.version}
                    current={contact.version}
                    errors={form.errors}
                    latest={{
                        Naam: contact.displayName,
                        ...(contact.kind === 'company'
                            ? {
                                  Ondernemingsnummer: contact.companyNumber ?? null,
                                  'Btw-nummer': contact.vatNumber ?? null,
                              }
                            : {}),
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
