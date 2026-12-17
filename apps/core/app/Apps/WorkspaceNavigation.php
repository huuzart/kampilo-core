<?php

namespace App\Apps;

use App\Licensing\VerifiedLicenses;
use App\Models\User;
use App\Notifications\NotificationService;
use App\Organisations\OrganisationProvisioning;
use App\Settings\OrganisationSettings;
use App\Tenancy\OrganisationAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\ProjectAppRegistry;
use Kampilo\Contracts\WorkspaceNotices;

final class WorkspaceNavigation
{
    public function __construct(private InstalledApps $apps, private Authorization $authorization, private OrganisationSettings $settings) {}

    /** @return list<array{title:string,href:string,icon:string,kind:string,block:string,section?:string,appId?:string,badge?:int}> */
    public function forRequest(Request $request): array
    {
        $navigation = [$this->item('Organisaties', '/organisations', 'workspace', 'block', 'platform', 'organisations')];
        $actor = $request->user();
        if ($actor instanceof User && app(OrganisationProvisioning::class)->canCreate($actor)) {
            $navigation[] = $this->item('Licenties', '/installation/licenses', 'apps', 'block', 'platform', 'licenses');
        }
        $id = $request->route('organisation');
        if (! $actor instanceof User || ! is_string($id)) {
            return $navigation;
        }
        if ($request->routeIs('tenant.onboarding')) {
            app(VerifiedLicenses::class)->tenantReadAuthority($actor, $id);
            $navigation[] = $this->item('Mijn licentie', '/organisations/'.$id.'/onboarding', 'apps', 'block', 'settings');

            return $navigation;
        }
        app(OrganisationAccess::class)->resolve($actor, $id);
        $context = $request->attributes->get('kampilo.context');
        $context = $context instanceof ExecutionContext ? $context : new ExecutionContext($actor->id, $id, (string) Str::uuid());
        $base = '/organisations/'.$id;
        $navigation[] = $this->item('Dashboard', $base, 'workspace', 'block', 'dashboard');
        $navigation[] = $this->item('Apps', $base.'/app-launcher', 'apps', 'block', 'apps');
        $navigation[] = $this->item('Overzicht', $base.'/app-launcher', 'apps', 'section', 'apps', 'launcher');
        foreach ($this->appLinks($context) as $app) {
            $navigation[] = [...$this->item($app['name'], $app['href'], $app['icon'], 'app', 'apps', $app['id']), 'appId' => $app['id']];
        }
        $userSections = [];
        if ($this->authorization->allows($context, 'core', 'core.contacts.view')) {
            $userSections[] = $this->item('Contacten', $base.'/contacts', 'contacts', 'section', 'users', 'overview');
        }
        if ($userSections !== []) {
            $navigation[] = $this->item('Connect', $userSections[0]['href'], 'contacts', 'block', 'users');
            array_push($navigation, ...$userSections);
        }
        $settingsSections = $this->settings->navigation($context);
        if ($settingsSections !== []) {
            $navigation[] = $this->item('Instellingen', $base.'/settings', 'settings', 'block', 'settings');
            $navigation[] = $this->item('Overzicht', $base.'/settings', 'settings', 'section', 'settings', 'overview');
            foreach ($settingsSections as $section) {
                $navigation[] = $this->item($section['title'], $section['href'], $section['icon'], 'section', 'settings', $section['id']);
            }
        }
        if ($this->authorization->allows($context, 'core', 'core.notifications.read')) {
            $unread = app(NotificationService::class)->inbox($context)['unreadCount'];
            $navigation[] = [...$this->item('Meldingen', $base.'/notifications', 'inbox', 'block', 'notifications'),
                'badge' => $unread + count(app(WorkspaceNotices::class)->current($context))];
        }

        return $navigation;
    }

    /** @return list<array{id:string,name:string,version:string,href:string,icon:string}> */
    public function appLinks(ExecutionContext $context): array
    {
        $links = [];
        foreach ($this->apps->all() as $app) {
            $projectApp = app(ProjectAppRegistry::class)->get($app->id);
            $canOpen = $projectApp === null
                ? $this->authorization->allows($context, $app->id, $app->navigationPermission)
                : app(OrganisationProjectAppAccess::class)->allowsOpen($context, $projectApp);
            if ($app->navigationPath !== '' && $canOpen) {
                $links[] = ['id' => $app->id, 'name' => $app->displayName(), 'version' => $app->version, 'href' => str_replace('{organisation}', $context->organisationId, $app->navigationPath), 'icon' => $app->navigationIcon];
            }
        }

        return $links;
    }

    /** @return array{block:string,section:?string} */
    public function selectionForRequest(Request $request): array
    {
        $id = $request->route('organisation');
        if (! is_string($id)) {
            return ['block' => 'platform', 'section' => $request->routeIs('dashboard', 'organisations.index') ? 'organisations' : ($request->is('installation/licenses', 'installation/licenses/*') ? 'licenses' : null)];
        }
        $path = '/'.$request->path();
        $base = '/organisations/'.$id;
        if ($path === $base.'/settings') {
            return ['block' => 'settings', 'section' => 'overview'];
        }
        if ($path === $base.'/settings/person-relations') {
            return ['block' => 'settings', 'section' => $path];
        }
        if ($path === $base.'/app-launcher') {
            return ['block' => 'apps', 'section' => 'launcher'];
        }
        foreach (['contacts' => 'overview', 'contact-profile' => 'overview', 'employees' => 'overview', 'access-rights' => 'overview', 'invitations' => 'overview'] as $suffix => $section) {
            if ($path === $base.'/'.$suffix || str_starts_with($path, $base.'/'.$suffix.'/')) {
                return ['block' => 'users', 'section' => $section];
            }
        }
        foreach (['settings/app-access' => 'app-access', 'apps' => 'apps-management', 'domains' => 'domains', 'groups' => 'groups', 'permissions' => 'rights', 'onboarding' => 'license'] as $suffix => $section) {
            if ($path === $base.'/'.$suffix || str_starts_with($path, $base.'/'.$suffix.'/')) {
                return ['block' => 'settings', 'section' => $section];
            }
        }
        if ($path === $base.'/notifications' || str_starts_with($path, $base.'/notifications/')) {
            return ['block' => 'notifications', 'section' => null];
        }
        foreach ($this->apps->all() as $app) {
            $target = str_replace('{organisation}', $id, $app->navigationPath);
            $projectApp = app(ProjectAppRegistry::class)->get($app->id);
            $appRoot = $projectApp === null ? $target : $base.'/'.$projectApp->slug;
            if ($target !== '' && ($path === $appRoot || str_starts_with($path, $appRoot.'/'))) {
                return ['block' => 'apps', 'section' => $app->id];
            }
        }

        return ['block' => 'dashboard', 'section' => null];
    }

    /** @return array{title:string,href:string,icon:string,kind:string,block:string,section?:string} */
    private function item(string $title, string $href, string $icon, string $kind, string $block, ?string $section = null): array
    {
        return ['title' => $title, 'href' => $href, 'icon' => $icon, 'kind' => $kind, 'block' => $block, ...($section === null ? [] : ['section' => $section])];
    }
}
