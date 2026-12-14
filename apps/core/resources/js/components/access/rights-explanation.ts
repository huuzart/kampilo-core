import type { EffectivePermission } from './types';

export const permissionReasons: Record<string, string> = {
    no_assignment: 'Geen groep kent deze functie toe.',
    app_access_grant: 'Toegekend via App-toegang.',
    explicit_deny:
        'Een expliciete blokkering via een groep gaat voor op toekenningen uit andere groepen.',
    app_unavailable:
        'De app is uitgeschakeld of momenteel niet beschikbaar voor deze organisatie.',
    permission_inactive: 'Deze functie is momenteel niet actief.',
    contact_profile_incomplete:
        'Vul eerst de verplichte contactgegevens aan om deze app te gebruiken.',
    tenant_super_admin_required:
        'Alleen een SuperAdmin van deze organisatie kan deze tenantinstelling beheren.',
    credential_scope_denied:
        'Deze verbinding heeft geen bevoegdheid voor deze functie.',
    identity_or_credential_invalid:
        'De identiteit of verbinding is niet meer geldig.',
    membership_or_organisation_inactive:
        'De toegang tot deze organisatie is niet actief.',
    organisation_license_required:
        'De organisatie heeft momenteel geen geldige gebruikslicentie.',
};

/** Diagnostic presentation only: never combine saved assignments with current decisions. */
export function contactPermissionView(
    accountLinked: boolean,
    status: string | null,
    effective: EffectivePermission[],
    configured: EffectivePermission[],
) {
    const current = accountLinked && status === 'active';
    return {
        current,
        permissions: current ? effective : configured,
        notice: current
            ? null
            : status === 'suspended'
              ? 'De aanmeldtoegang is geschorst. De groepskeuzes blijven bewaard en geven nu geen toegang.'
              : accountLinked
                ? 'De aanmeldtoegang is niet actief. Je ziet de bewaarde groepsrechten; die zijn nu niet bruikbaar.'
                : 'Je ziet de voorbereide groepsrechten. Zonder geaccepteerde accountkoppeling kan dit contact die rechten nog niet gebruiken.',
    };
}
