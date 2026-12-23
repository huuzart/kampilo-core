import type { AppWorkspace } from '@/components/app-workspace-menu';
import { allowsPreferences } from '@/lib/cookie-preferences';
import type { RegisteredNavigation } from './organisation-navigation';

export type Step = { title: string; href: string; storedTitle?: string };
export type TrailScope = { user: string; organisation: string };
type Menu = AppWorkspace & { projectHome?: string | null };
export type PageInfo = {
    organisationContext?: { id: string };
    organisation?: { id: string };
    auth?: { user?: { id: number | string } | null };
    appWorkspace?: Menu;
    navigation?: RegisteredNavigation[];
};

const limit = 48;
const key = 'kampilo.navigation.v1';
const pathname = (url: string) => url.split(/[?#]/, 1)[0];

export function inScope(url: string, scope: TrailScope) {
    if (!scope.user || !/^\/(?!\/)/.test(url) || /[\\\u0000-\u001f]/.test(url)) return false;
    const path = pathname(url);
    if (new URL(url, 'https://example.test').pathname !== path || /%2f|%5c/i.test(path)) return false;
    const root = '/organisations/' + scope.organisation;
    if (scope.organisation) return path === root || path.startsWith(root + '/');
    return /^\/(organisations(\/create)?|dashboard|settings(\/[a-z-]+)?|installation\/licenses)$/.test(path);
}

// Revisiting a page goes back to it. A new search or cursor updates its URL in place.
export function follow(previous: Step[], step: Step) {
    const index = previous.findIndex((entry) => pathname(entry.href) === pathname(step.href));
    return [...(index < 0 ? previous : previous.slice(0, index)), step].slice(-limit);
}

export function visibleTrail(steps: Step[], compact = false) {
    const count = compact ? 2 : 3;
    return { older: steps.slice(0, -count), visible: steps.slice(-count) };
}

const titles: Record<string, string> = {
    dashboard: 'Organisaties', workspace: 'Dashboard', 'app-launcher': 'Apps',
    'contacts/catalog-index': 'Contacten', 'contacts/index': 'Contacten',
    'contacts/catalog-show': 'Contactfiche', 'contacts/show': 'Contactfiche',
    'contacts/profile': 'Mijn contactgegevens', 'employees/index': 'Medewerkers',
    'employees/show': 'Medewerker', 'groups/index': 'Groepen', 'groups/show': 'Groep',
    'access-rights': 'Toegangsrechten', 'invitations/index': 'Uitnodigingen',
    'permission-catalogue': 'Rechtencatalogus', 'project-role-definitions': 'Projectrollen',
    'organisation-app-access': 'App-toegang', 'organisation-settings': 'Instellingen',
    'organisations/create': 'Organisatie aanmaken', 'organisations/domains': 'Webadressen',
    'organisations/onboarding': 'Aan de slag', 'notification-preferences': 'Meldingsvoorkeuren',
    inbox: 'Meldingen', apps: 'Apps beheren', 'installation/licenses': 'Licenties',
};

// App-owned pages expose destinations via their existing workspace contract.
export function pageSteps(component: string, href: string, info: PageInfo, heading: string) {
    const path = pathname(href);
    const menu = info.appWorkspace;
    const exact = info.navigation?.find((item) => pathname(item.href) === path);
    if (!menu) {
        if (component === 'organisation-settings' && path.endsWith('/settings/person-relations')) {
            return [{ title: 'Persoonsrelaties', href }];
        }
        const title = titles[component] || exact?.title || (component.startsWith('settings/') ? heading : '') || 'Overzicht';
        return [{ title: title === 'Overzicht' && heading ? heading : title, storedTitle: title, href }];
    }
    const root = { title: menu.name, href: menu.projectIndex };
    const destinations = [...menu.links, ...menu.configuration, ...menu.reports,
        ...(menu.sections ?? []).flatMap((section) => section.items)];
    const selected = destinations.find((item) => item.current);
    const project = menu.project;
    const home = menu.projectHome;
    const steps = [root];
    if (path === pathname(root.href) && !new URLSearchParams(href.split('?')[1]).has('view')) {
        return [{ ...root, href }];
    }
    if (project && home && pathname(home) !== pathname(root.href)) {
        const title = menu.links.some((item) => pathname(item.href) === pathname(home))
            ? menu.name + ' · ' + project.name : project.name;
        if (path === pathname(home)) return [...steps, { title, href }];
        steps.push({ title, href: home });
    }
    const label = selected?.label ?? heading;
    return [...steps, { title: label || menu.name, storedTitle: selected?.label ?? menu.name, href }];
}

type Snapshot = { scope: TrailScope; items: Step[] };
let current: Snapshot | undefined;
let reset = false;

export function resetTrail() {
    current = undefined;
    reset = true;
    if (!allowsPreferences()) return;
    try { sessionStorage.removeItem(key); } catch { /* Storage is optional. */ }
}

function read(scope: TrailScope) {
    try {
        const state: Snapshot | null = current ?? (allowsPreferences()
            ? JSON.parse(sessionStorage.getItem(key) ?? 'null')
            : null);
        if (state?.scope.user === scope.user && state.scope.organisation === scope.organisation &&
            Array.isArray(state.items) && state.items.length <= limit &&
            state.items.every((item) => typeof item?.title === 'string' &&
                typeof item.href === 'string' && inScope(item.href, scope))) return state.items;
    } catch { /* A missing or unreadable snapshot starts a new trail. */ }
    return [];
}

export function visit(scope: TrailScope, direct: Step[]) {
    const steps = direct.filter((item) => inScope(item.href, scope));
    const last = steps.at(-1);
    if (!last) { resetTrail(); return []; }
    const previous = read(scope);
    const items = reset || previous.length ? follow(previous, last) : steps;
    reset = false;
    current = { scope, items };
    if (!allowsPreferences()) return items;
    // Persist only generic labels and non-personal filters. Contact names and tab titles
    // are rendered by the authorised contact page, never stored in the navigation history.
    const safe = items.map(({ title, href, storedTitle }) => {
        const url = new URL(href, location.origin);
        for (const param of Array.from(url.searchParams.keys())) {
            if (!['date', 'page', 'after', 'view', 'archived', 'kind', 'status', 'app',
                'participation', 'cursor', 'section'].includes(param)) url.searchParams.delete(param);
        }
        return { title: storedTitle ?? title, href: url.pathname + url.search };
    });
    try { sessionStorage.setItem(key, JSON.stringify({ scope, items: safe })); } catch { /* Memory still works. */ }
    return items;
}

// Hand off only the scoped trail to an explicitly marked internal link. Never expose an opener.
export function openTrailTab(event: MouseEvent) {
    if (!allowsPreferences()) return;
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey ||
        event.altKey || event.shiftKey || !current || !(event.target instanceof Element)) return;
    const link = event.target.closest<HTMLAnchorElement>('a[data-keep-trail][target="_blank"]');
    if (!link || link.origin !== location.origin || !inScope(link.pathname, current.scope)) return;
    const tab = window.open('about:blank', '_blank');
    if (!tab) return;
    tab.opener = null;
    try {
        const value = sessionStorage.getItem(key);
        if (value) tab.sessionStorage.setItem(key, value);
    } catch { /* Destination can also construct its own path. */ }
    event.preventDefault();
    tab.location.replace(link.href);
}
