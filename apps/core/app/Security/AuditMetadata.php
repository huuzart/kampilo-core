<?php

namespace App\Security;

/** Only schema labels, never field values or arbitrary caller-provided strings. */
final class AuditMetadata
{
    /** @var array<string, array{string,string}> Each group defines operation suffixes and field codes. */
    private const DEFINITIONS = [
        'core.access' => [
            'employees.create employees.update employees.status employees.groups employees.invite groups.create groups.update groups.delete groups.permissions groups.members permission.grant permission.revoke group.member.grant group.member.revoke employee.group.grant employee.group.revoke employee.activate',
            'name description description_rich_text first_name last_name email locale status groups members invitation permissions permission',
        ],
        'core.apps' => ['activation_changed management_granted access_changed', 'app_activation app_management delegation_limits enabled'],
        'core.project_role_definition' => ['saved archived restored deleted', 'name permissions archived_at definition'],
        'core.catalog' => [
            'create update related_create address_create address_update address_delete address_primary relation_create relation_update relation_end branch_parent archive restore',
            'contact_profile contact_relation contact_address',
        ],
        'core.contacts' => ['create update groups invitations app_access account_status super_admin own_profile.update account.accept', 'contact_profile account_link access_configuration'],
        'core.domains' => [
            'reopened requested verification_requested withdrawn ownership_verified verification_failed verification_suppressed',
            'hostname status challenge_expires_at verification_requested_at verification_error ownership_verified_at hosting_verified_at',
        ],
        'core.identity' => ['activate welcome_resend', 'identity_status membership_status activation_challenge delivery_status'],
        'core.invitations' => ['issue revoke accept', 'email role_id expires_at status accepted_by'],
        'core.licenses' => ['activate import', 'license_revision license_status'],
        'core.organisations' => ['create', 'name status'],
        'core.tenant' => ['owner.bootstrap super_admin.grant super_admin.revoke', 'tenant_super_admin members'],
        'notes.records' => ['create update archive', 'title internal_note internal_note_rich_text internal_note_rich_text_schema_version status'],
        'notes.pages' => ['create save publish revert move access archive restore', 'page rules version draft published structure inherited_context'],
        'projects.crew' => ['added app_participation archived restored period_changed', 'contact_id apps archived_at starts_on ends_on'],
        'projects.types' => ['create update', 'name default_app_ids'],
        'projects.records' => ['create update apps archive reactivate', 'name type_id starts_on ends_on status location age_group notes app_ids archived_at'],
        'projects.roles' => ['changed', 'role_key enabled'],
        'kitchen.contacts' => ['diet_confirmed', 'diet_profile'],
        'kitchen.crew' => ['preference_saved attendance_changed', 'meal_preference attendance'],
        'kitchen.diners' => ['count_changed confirmed attendance_changed removed', 'total_count ordinary_count project_diet meal_attendance'],
        'kitchen.menu' => ['service_saved dish_saved dish_archived', 'meal_distribution planned_dish'],
        'kitchen.purchases' => ['standards.save items.save ingredients.save archive restore delete', 'purchase_standard purchase_item purchase_amounts'],
        'kitchen.recipe' => ['version_saved', 'recipe'],
        'kitchen.retention' => ['reconfirmed', 'retention'],
        'kitchen.roster' => ['activated', 'calculation_source'],
        'kitchen.substances' => ['created changed', 'substance archived'],
    ];

    /** @param list<string> $fields
     * @return array{string,list<string>}
     */
    public static function mutation(string $operation, array $fields): array
    {
        foreach (self::DEFINITIONS as $prefix => [$actions, $keys]) {
            if (str_starts_with($operation, $prefix.'.')
                && in_array(substr($operation, strlen($prefix) + 1), explode(' ', $actions), true)) {
                return [$operation, array_values(array_intersect($fields, explode(' ', $keys)))];
            }
        }

        // New packages remain operational, with an explicit signal to review their schema.
        error_log('KAMPILO_AUDIT_OPERATION_UNCLASSIFIED');

        return ['unclassified.mutation', []];
    }
}
