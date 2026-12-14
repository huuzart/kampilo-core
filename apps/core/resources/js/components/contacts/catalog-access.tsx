import { contactPermissionView } from '@/components/access/rights-explanation';
import { ContactAccountStatus } from '@/components/contacts/account-status';
import { ContactSuperAdmin } from '@/components/contacts/super-admin';
import {
    ContactGroups,
    ContactRights,
    ContactSecurity,
} from '@/pages/contacts/show';
import type { CatalogAccessData, CatalogContact } from './catalog-types';

export function CatalogAccess({
    contact,
    data,
    organisationId,
    base,
}: {
    contact: CatalogContact;
    data: CatalogAccessData;
    organisationId: string;
    base: string;
}) {
    if (contact.kind !== 'person' || contact.archivedAt) return null;
    const rights = contactPermissionView(
        data.account !== null,
        data.access.status,
        data.effectivePermissions,
        data.configuredPermissions ?? [],
    );
    return (
        <div className="space-y-5">
            <div>
                <h2 className="text-xl font-bold">Toegang en rechten</h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    Een contact kan bestaan zonder account. Alleen een
                    bevestigde persoonlijke accountkoppeling kan aanmeldtoegang
                    geven.
                </p>
            </div>
            <ContactSecurity
                key={`security-${contact.id}`}
                contact={contact}
                account={data.account}
                access={data.access}
                security={data.security}
                base={base}
                canInvite={data.can.invite}
            />
            <ContactAccountStatus
                key={contact.id}
                contact={contact}
                access={data.access}
                base={base}
                canSuspend={data.can.suspend === true}
                canReactivate={data.can.reactivate === true}
            />
            <ContactGroups
                key={`groups-${contact.id}`}
                contact={contact}
                access={data.access}
                options={data.groupOptions}
                base={base}
                canManage={data.can.manageGroups}
                appAssignments={data.appAccess ?? []}
            />
            <ContactRights
                access={data.access}
                permissions={rights.permissions}
                organisationId={organisationId}
                canView={data.can.viewPermissions}
                current={rights.current}
                notice={rights.notice}
            />
            <ContactSuperAdmin
                key={`admin-${contact.id}`}
                contact={contact}
                account={data.account}
                access={data.access}
                assigned={
                    typeof data.security?.isSuperAdmin === 'boolean'
                        ? data.security.isSuperAdmin
                        : null
                }
                targetMfaEnabled={data.security?.mfaEnabled ?? null}
                canManage={data.can.manageSuperAdmin === true}
                removal={data.superAdminRemoval ?? null}
                base={base}
            />
        </div>
    );
}
