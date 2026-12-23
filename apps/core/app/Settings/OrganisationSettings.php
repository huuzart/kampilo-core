<?php

namespace App\Settings;

use App\Apps\OrganisationProjectAppAccess;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\ProjectAppRegistry;

final class OrganisationSettings
{
    public function __construct(
        private Authorization $authorization,
        private ProjectAppRegistry $apps,
        private OrganisationProjectAppAccess $appAccess,
    ) {}

    /** @return list<array{id:string,title:string,href:string,icon:string}> */
    public function navigation(ExecutionContext $context): array
    {
        $base = '/organisations/'.$context->organisationId;
        $sections = [];
        if ($this->allows($context, 'core.apps.read')) {
            $sections[] = $this->destination('apps-management', 'Apps beheren', $base.'/apps', 'apps');
        }
        if ($this->allows($context, 'core.domains.manage')) {
            $sections[] = $this->destination('domains', 'Domeinen', $base.'/domains', 'domains');
        }
        if ($this->allows($context, 'core.groups.view')) {
            $sections[] = $this->destination('groups', 'Groepen', $base.'/groups', 'groups');
        }
        if ($this->allows($context, 'core.permissions.manage') && $this->appAccess->hasManagedApps()) {
            $sections[] = $this->destination('app-access', 'App-toegang', $base.'/settings/app-access', 'rights');
        }
        if ($this->allows($context, 'core.permissions.view')) {
            $sections[] = $this->destination('rights', 'Rechtencatalogus', $base.'/permissions', 'rights');
        }

        foreach ($this->referenceData($context) as $action) {
            $sections[] = $this->destination($action['href'], $action['label'], $action['href'], 'settings');
        }

        return $sections;
    }

    /**
     * @param  array{id:string,name:string}  $organisation
     * @return array{organisation:array{id:string,name:string},cards:list<array{id:string,title:string,description:string,icon:string,status:string,keywords:list<string>,actions:list<array{label:string,href:string}>}>}
     */
    public function listing(ExecutionContext $context, array $organisation): array
    {
        $base = '/organisations/'.$context->organisationId;
        $actions = fn (array $items): array => array_values(array_filter($items));
        $referenceData = $this->referenceData($context);

        return [
            'organisation' => ['id' => $context->organisationId, 'name' => (string) $organisation['name']],
            'cards' => [
                $this->card('organisation', 'Organisatie & uitstraling', 'Naam, adressen, contactgegevens, logo en documenten.', 'organisation', 'open', ['organisatie', 'adres', 'logo', 'uitstraling'], []),
                $this->card('reference-data', 'Basislijsten', 'Gedeelde registers voor de organisatie.', 'reference-data', $referenceData === [] ? 'open' : 'available', ['basislijsten', ...array_column($referenceData, 'label')], $referenceData),
                $this->card('apps', 'Apps & onderdelen', 'Activering, toegang en instellingen per toepassing.', 'apps', $this->allows($context, 'core.apps.read') ? 'available' : 'open', ['apps', 'toepassingen', 'activering'], $actions([
                    $this->action($context, 'core.apps.read', 'Apps beheren', $base.'/apps'),
                ])),
                $this->card('access', ! $this->appAccess->hasManagedApps() ? 'Gebruikers & toegang' : 'Gebruikers & groepen', 'Gebruikers, groepen, rechten en tenantbeheerders.', 'access', $this->allowsAny($context, ['core.groups.view', 'core.permissions.view', 'core.permissions.manage']) ? 'available' : 'open', ['gebruikers', 'groepen', 'rechten', 'superadmins'], $actions([
                    $this->action($context, 'core.groups.view', 'Groepen beheren', $base.'/groups'),
                    $this->action($context, 'core.permissions.view', 'Rechten bekijken', $base.'/permissions'),
                    ! $this->appAccess->hasManagedApps() ? null : $this->action($context, 'core.permissions.manage', 'App-toegang', $base.'/settings/app-access'),
                ])),
                $this->card('communication', 'Communicatie', 'Meldingen, e-mailsjablonen en documentweergave.', 'communication', 'open', ['communicatie', 'meldingen', 'e-mail', 'documenten'], []),
                $this->card('domains', 'Domeinen & koppelingen', 'Webadressen en gecontroleerde verbindingen.', 'domains', $this->allows($context, 'core.domains.manage') ? 'available' : 'open', ['domeinen', 'webadres', 'koppelingen'], $actions([
                    $this->action($context, 'core.domains.manage', 'Domeinen beheren', $base.'/domains'),
                ])),
                ...(\App\Security\AccessAudit::canReview($context) ? [
                    $this->card('audit', 'Auditlog', 'Controleer wijzigingen en toegang binnen deze organisatie.', 'audit', 'available', ['audit', 'beveiliging', 'wijzigingen'], [
                        ['label' => 'Auditlog bekijken', 'href' => $base.'/audit'],
                    ]),
                ] : []),
            ],
        ];
    }

    public function canView(ExecutionContext $context): bool
    {
        return $this->navigation($context) !== [];
    }

    /** @return list<array{label:string,href:string}> */
    private function referenceData(ExecutionContext $context): array
    {
        $actions = [];
        foreach ($this->apps->all() as $app) {
            if ($app->referenceData === [] || ! $this->appAccess->allowsOpen($context, $app)) {
                continue;
            }
            foreach ($app->referenceData as $route => $definition) {
                if ($this->authorization->allows($context, $app->id, $definition['action'])) {
                    $actions[] = ['label' => $definition['label'], 'href' => route($route, ['organisation' => $context->organisationId], false)];
                }
            }
        }

        if ($this->allows($context, 'core.contacts.relations.manage')) {
            $actions[] = ['label' => 'Persoonsrelaties', 'href' => route('organisation-navigation.web.person-relations', ['organisation' => $context->organisationId], false)];
        }

        return $actions;
    }

    /**
     * @param  list<string>  $keywords
     * @param  list<array{label:string,href:string}>  $actions
     * @return array{id:string,title:string,description:string,icon:string,status:string,keywords:list<string>,actions:list<array{label:string,href:string}>}
     */
    private function card(string $id, string $title, string $description, string $icon, string $status, array $keywords, array $actions): array
    {
        return compact('id', 'title', 'description', 'icon', 'status', 'keywords', 'actions');
    }

    /** @return array{id:string,title:string,href:string,icon:string} */
    private function destination(string $id, string $title, string $href, string $icon): array
    {
        return compact('id', 'title', 'href', 'icon');
    }

    /** @return array{label:string,href:string}|null */
    private function action(ExecutionContext $context, string $permission, string $label, string $href): ?array
    {
        return $this->allows($context, $permission) ? compact('label', 'href') : null;
    }

    /** @param list<string> $permissions */
    private function allowsAny(ExecutionContext $context, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->allows($context, $permission)) {
                return true;
            }
        }

        return false;
    }

    private function allows(ExecutionContext $context, string $permission): bool
    {
        return $this->authorization->allows($context, 'core', $permission);
    }
}
