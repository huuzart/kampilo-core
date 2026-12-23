import type {
    AppAccess,
    ContactAccess,
    CoreAccount,
    EffectivePermission,
    GroupSummary,
    SuperAdminRemoval,
} from '@/components/access/types';

export type ContactKind = 'person' | 'company' | 'branch';
export type CatalogAddressFields = {
    street: string | null;
    number: string | null;
    postalCode: string | null;
    city: string | null;
    country: string | null;
};
export type CatalogContact = {
    id: string;
    kind: ContactKind;
    displayName: string;
    firstName: string;
    lastName: string;
    name: string | null;
    companyNumber?: string | null;
    vatNumber?: string | null;
    email: string | null;
    phone: string | null;
    locale: string;
    version: number;
    archivedAt: string | null;
    primaryAddressId: string | null;
    address: CatalogAddressFields;
    profileComplete: boolean;
};
export type CatalogAddress = CatalogAddressFields & {
    id: string;
    label: string;
    purpose: 'general' | 'invoice' | 'delivery' | 'visit';
    version: number;
    isPrimary: boolean;
};
export type ContactReference = Pick<
    CatalogContact,
    'id' | 'kind' | 'displayName'
>;
export type CatalogRelation = {
    id: string;
    otherContact: ContactReference;
    type:
        | 'employee'
        | 'contact'
        | 'billing'
        | 'branch'
        | 'partner'
        | 'personal'
        | 'spouse'
        | 'father'
        | 'mother'
        | 'son'
        | 'daughter'
        | 'brother'
        | 'sister'
        | 'sibling';
    label: string;
    function: string | null;
    startedAt: string;
    endedAt: string | null;
    version: number;
    isCurrent: boolean;
};
export type CatalogParentRelation = Pick<
    CatalogRelation,
    'id' | 'version' | 'otherContact'
>;
export type CatalogResult =
    | (CatalogContact & {
          resultType: 'contact';
          isIncomplete: boolean;
          missingNumbers: boolean;
          missingContact: boolean;
          isDuplicate: boolean;
      })
    | (Omit<CatalogAddress, 'isPrimary'> & {
          resultType: 'address';
          ownerContact: ContactReference;
      });
export type CatalogPermissions = {
    lookup?: boolean;
    create: boolean;
    edit: boolean;
    manageAddresses: boolean;
    manageRelations: boolean;
    archive: boolean;
    viewAccess: boolean;
};
export type CatalogAccessData = {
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
    ownProfileUrl?: string | null;
    can: {
        edit?: boolean;
        invite: boolean;
        manageGroups: boolean;
        manageSuperAdmin?: boolean;
        suspend?: boolean;
        reactivate?: boolean;
        viewPermissions: boolean;
    };
};
export const kindLabels: Record<ContactKind, string> = {
    person: 'Persoon',
    company: 'Bedrijf',
    branch: 'Vestiging',
};
export const purposeLabels: Record<CatalogAddress['purpose'], string> = {
    general: 'Algemeen',
    invoice: 'Facturatie',
    delivery: 'Levering',
    visit: 'Bezoek',
};
export const relationLabels: Record<CatalogRelation['type'], string> = {
    employee: 'Medewerker',
    contact: 'Contactpersoon',
    billing: 'Facturatiecontact',
    branch: 'Vestiging',
    partner: 'Partner',
    personal: 'Persoonlijke relatie',
    spouse: 'Echtgenoot/echtgenote',
    father: 'Vader',
    mother: 'Moeder',
    son: 'Zoon',
    daughter: 'Dochter',
    brother: 'Broer',
    sister: 'Zus',
    sibling: 'Broer of zus',
};

const parentChildRelationTypes: CatalogRelation['type'][] = [
    'father',
    'mother',
    'son',
    'daughter',
];

const siblingRelationTypes: CatalogRelation['type'][] = [
    'brother',
    'sister',
    'sibling',
];

export const personalRelationTypes: CatalogRelation['type'][] = [
    'personal',
    'spouse',
    ...parentChildRelationTypes,
    ...siblingRelationTypes,
];

export function relationFamily(type: CatalogRelation['type']) {
    if (parentChildRelationTypes.includes(type)) return 'parent-child';
    if (siblingRelationTypes.includes(type)) return 'sibling';
    return type;
}

export function relationTypesFor(
    source: ContactKind,
    target: ContactKind,
): CatalogRelation['type'][] {
    if (source === 'branch' || target === 'branch') return ['branch'];
    if (source === 'person' && target === 'person')
        return personalRelationTypes;
    if (source === 'company' && target === 'company') return ['partner'];
    return ['employee', 'contact', 'billing'];
}

export function defaultRelationType(
    source: ContactKind,
    target: ContactKind,
): CatalogRelation['type'] {
    const types = relationTypesFor(source, target);
    return types.includes('contact') ? 'contact' : types[0];
}

export function relationDetailLabel(type: CatalogRelation['type']): string {
    return ['employee', 'contact', 'billing'].includes(type)
        ? 'Functie'
        : 'Toelichting';
}
export function addressLines(address: CatalogAddressFields) {
    return [
        [address.street, address.number].filter(Boolean).join(' '),
        [address.postalCode, address.city].filter(Boolean).join(' '),
        address.country,
    ].filter(Boolean);
}
