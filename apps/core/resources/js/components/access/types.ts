import type { RichTextValue } from '@kampilo/ui';

export type Organisation = { id: string; name: string };
export type EmployeeStatus = 'invited' | 'active' | 'suspended' | 'archived';
export type GroupSummary = { id: string; name: string; isProtected?: boolean };
export type Employee = {
    id: string;
    firstName: string;
    lastName: string;
    email: string;
    status: EmployeeStatus;
    locale: string;
    version: number;
    lastLoginAt: string | null;
    groups: GroupSummary[];
    account?: CoreAccount;
};
export type EmployeeCapabilities = {
    edit: boolean;
    invite: boolean;
    suspend: boolean;
    reactivate: boolean;
    archive: boolean;
    manageGroups: boolean;
};
export type Group = {
    id: string;
    name: string;
    description: string | null;
    descriptionRichText?: RichTextValue | null;
    descriptionRichTextText?: string;
    type: string;
    isProtected: boolean;
    version: number;
    membersCount: number;
};
export type Permission = {
    key: string;
    label: string;
    appKey: string;
    appLabel: string;
    category: string;
    sensitive: boolean;
    status: string;
    enabled: boolean;
    assignmentEffect?: 'ALLOW' | 'DENY' | null;
    canManage: boolean;
    description?: string;
};
export type EffectivePermission = Omit<Permission, 'enabled' | 'canManage'> & {
    allowed: boolean;
    sources: (GroupSummary & { effect?: 'ALLOW' | 'DENY' })[];
    reason: string | null;
};
export type GroupCapabilities = {
    edit: boolean;
    delete: boolean;
    manageMembers: boolean;
    managePermissions: boolean;
};
export type EmployeeSecurity = {
    mfaEnabled: boolean;
    identityConfirmed: boolean;
    invitationEmail?: string;
    lastInvitationAt?: string | null;
};

export type CoreAccount = {
    email: string;
    isOwnAccount: boolean;
    profileUrl: '/settings/profile' | null;
};
export type Contact = {
    id: string;
    firstName: string;
    lastName: string;
    email: string | null;
    phone: string | null;
    address: {
        street: string | null;
        number: string | null;
        postalCode: string | null;
        city: string | null;
        country: string | null;
    };
    locale: string;
    profileComplete: boolean;
    version: number;
};
export type ContactAccess = {
    membershipId: string | null;
    membershipVersion: number | null;
    status: string | null;
    groups: GroupSummary[];
};
/** Browser-only removal readiness; the server rechecks it when applying a change. */
export type SuperAdminRemoval = {
    allowed: boolean;
    reason: 'available' | 'last_super_admin_protected';
};
export type AppAccess = {
    appId: string;
    appLabel: string;
    available: boolean;
    presetKey: 'user' | 'admin' | null;
    canManage: boolean;
    presets: { key: 'user' | 'admin'; label: string; description: string }[];
};
