import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';

const require = createRequire(new URL('../../apps/core/package.json', import.meta.url));
const React = require('react');
const { renderToStaticMarkup } = require('react-dom/server');
const ts = require('typescript');
const icon = (name) => () => React.createElement('span', { 'data-icon': name });
// These regression tests cover restored settings after opting in.
const optedIn = {
    allowsPreferences: () => true,
    allowsNavigation: () => true,
    allowsInstall: () => true,
    subscribeCookieChoice: () => () => {},
};
const stubs = {
    '@inertiajs/react': { Link: ({ href, children }) => React.createElement('a', { href }, children) },
    '@kampilo/ui': { EmptyState: ({ title }) => React.createElement('h2', null, title) },
    'lucide-react': { ArrowUpRight: icon('arrow'), Boxes: icon('generic'), NotebookPen: icon('notes') },
};
function loadComponent(file) {
    const component = readFileSync(new URL('../../apps/core/resources/js/components/' + file, import.meta.url), 'utf8');
    const { outputText } = ts.transpileModule(component, {
        compilerOptions: { jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 },
    });
    const module = { exports: {} };
    new Function('require', 'module', 'exports', outputText)((name) => stubs[name] ?? require(name), module, module.exports);
    return module.exports;
}
const { AppLauncherGrid } = loadComponent('app-launcher-grid.tsx');
const render = (apps) => renderToStaticMarkup(React.createElement(AppLauncherGrid, { apps }));

test('the app grid preserves navigation and has a fallback icon', () => {
    const markup = render([
        { title: 'Notities', href: '/organisations/example/notes', icon: 'notes' },
        { title: 'Voorbeeldapp', href: '/organisations/example/example-app', icon: 'unlisted' },
    ]);
    assert.match(markup, /href="\/organisations\/example\/notes"/u);
    assert.match(markup, /href="\/organisations\/example\/example-app"/u);
    assert.match(markup, /data-icon="notes"/u);
    assert.match(markup, /data-icon="generic"/u);
});

test('the app grid shows an empty state without links when there are no apps', () => {
    const markup = render([]);
    assert.match(markup, /Je apps verschijnen hier/u);
    assert.doesNotMatch(markup, /<a\b/u);
});

test('the app launcher and app pages omit the duplicate top row while other sections remain accessible', () => {
    const { OrganisationSectionLinks } = loadComponent('organisation-sections.tsx');
    const navigation = [
        { block: 'apps', kind: 'section', section: 'launcher', title: 'Overzicht', href: '/app-launcher' },
        { block: 'apps', kind: 'app', section: 'memo', title: 'Memo', href: '/notes' },
        { block: 'apps', kind: 'app', section: 'kompas', title: 'Kompas', href: '/projects' },
        { block: 'users', kind: 'section', section: 'overview', title: 'Contacten', href: '/contacts' },
        { block: 'settings', kind: 'section', section: 'overview', title: 'Overzicht', href: '/settings' },
    ];
    const links = (block, section) => renderToStaticMarkup(
        React.createElement(OrganisationSectionLinks, { navigation, active: { block, section } }),
    );
    for (const section of ['launcher', 'memo', 'kompas', null]) {
        assert.equal(links('apps', section), '');
    }
    assert.match(links('users', 'overview'), /href="\/contacts"/u);
    assert.match(links('settings', 'overview'), /href="\/settings"/u);
});

function trailModule() {
    const source = readFileSync(new URL('../../apps/core/resources/js/lib/navigation-trail.ts', import.meta.url), 'utf8');
    const { outputText } = ts.transpileModule(source, {
        compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 },
    });
    let value;
    const session = {
        setItem: (_, data) => { value = data; },
        getItem: () => value,
        removeItem: () => { value = undefined; },
    };
    const api = {};
    const resolve = (name) => name === '@/lib/cookie-preferences' ? optedIn : require(name);
    new Function('require', 'exports', 'sessionStorage', 'location', outputText)(
        resolve, api, session, { origin: 'https://example.test' },
    );
    return { ...api, session };
}

test('the three latest steps keep earlier links, update list filters and unwind on return', () => {
    const trail = trailModule();
    const scope = { user: 'one', organisation: 'north' };
    const go = (title, path) => trail.visit(scope, [{ title, href: '/organisations/north/' + path }]);
    go('Apps', 'app-launcher');
    go('Voorbeeld', 'example');
    go('Team', 'example/team?date=2027-07-20');
    go('Team', 'example/team?date=2027-07-21&search=Private');
    const { visible, older } = trail.visibleTrail(go('Contacten', 'contacts'));
    assert.deepEqual(visible.map(item => item.title), ['Voorbeeld', 'Team', 'Contacten']);
    assert.equal(older.length, 1);
    const compact = trail.visibleTrail([...older, ...visible], true);
    assert.deepEqual(compact.visible, visible.slice(-2));
    assert.deepEqual(compact.older, [...older, visible[0]]);
    assert.equal(visible[1].href, '/organisations/north/example/team?date=2027-07-21&search=Private');
    assert.doesNotMatch(trail.session.getItem(), /Private/);
    assert.equal(go('Voorbeeld', 'example').length, 2);
    trail.resetTrail();
    assert.deepEqual(go('Voorbeeld', 'example').map(item => item.title), ['Voorbeeld']);
    trail.resetTrail();
    assert.equal(go('Contacten', 'contacts').length, 1);
});

test('workspace paths use supplied destinations and never cross accounts or organisations', () => {
    const trail = trailModule();
    const scope = { user: 'one', organisation: 'north' };
    const index = '/organisations/north/example';
    const home = index + '/projects/p';
    const team = home + '/team';
    const menu = { name: 'Voorbeeld', projectIndex: index, project: { id: 'p', name: 'Proefkamp' },
        projectHome: home, links: [{ label: 'Team', href: team, current: true }], reports: [], configuration: [] };
    const steps = trail.pageSteps('example/team', team, { appWorkspace: menu }, 'Team');
    assert.deepEqual(trail.visit(scope, steps).map(item => item.href), [index, home, team]);
    for (const bad of ['//example.test', '/organisations/south/list', index + '/../../south', index + '/%2e%2e/%2e%2e/south', 'https://example.test', '/organisations/north/\\evil']) {
        assert.equal(trail.inScope(bad, scope), false);
    }
    const contacts = [{ title: 'Contacten', href: '/organisations/north/contacts' }];
    assert.deepEqual(trail.visit({ ...scope, user: 'two' }, contacts), contacts);
    assert.equal(trail.visit({ ...scope, organisation: 'south' }, contacts).length, 0);
});

test('ordinary contact creation needs a name, with optional contact details and no step-up', () => {
    const source = readFileSync(new URL('../../apps/core/resources/js/lib/contact-requirements.ts', import.meta.url), 'utf8');
    const { outputText } = ts.transpileModule(source, {
        compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 },
    });
    const api = {};
    new Function('exports', outputText)(api);
    const profile = (kind = 'person', fields = {}, edit = false, address = false, related = false) =>
        api.profileRequirements({ kind, ...fields }, edit, address, related);
    for (const kind of ['person', 'company']) {
        assert.equal(profile(kind).requireMfa, false);
        assert.equal(profile(kind).required(kind === 'person' ? 'firstName' : 'name'), true);
        for (const key of ['email', 'phone', 'addressStreet']) assert.equal(profile(kind).required(key), false);
    }
    assert.equal(profile('person', { addressCity: 'Test' }).required('addressStreet'), true);
    assert.equal(profile('person', {}, true, true).required('addressCity'), true);
    assert.equal(profile('branch').requireMfa, true);
    assert.equal(profile('person', {}, true).requireMfa, true);
    assert.equal(profile('person', {}, false, false, true).requireMfa, true);
});

test('project context precedes one app menu and destinations occur once', () => {
    const source = readFileSync(new URL('../../apps/core/resources/js/components/app-workspace-menu.tsx', import.meta.url), 'utf8');
    const { outputText } = ts.transpileModule(source, {
        compilerOptions: { jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 },
    });
    const pass = ({ children }) => children;
    const mocks = {
        ...stubs,
        'lucide-react': { ChevronDown: icon('down') },
        '@kampilo/ui/components/dropdown-menu': {
            DropdownMenu: pass, DropdownMenuTrigger: pass, DropdownMenuContent: pass, DropdownMenuItem: pass,
        },
    };
    const exports = {};
    new Function('require', 'exports', outputText)((name) => mocks[name] ?? require(name), exports);
    const home = { label: 'Overzicht', href: '/example/a', current: true };
    const menu = {
        name: 'Voorbeeld', project: { id: 'a', name: 'Voorjaar' }, projectIndex: '/example',
        links: [home], configuration: [], reports: [], switches: [{ label: 'Najaar', href: '/example/b' }],
        sections: [{ label: 'Projecten', items: [{ label: 'Alle projecten', href: '/example' }] }],
        projectApps: [home, { label: 'Andere app', href: '/other/a' }],
    };
    const markup = renderToStaticMarkup(React.createElement(exports.AppWorkspaceMenu, { menu }));
    assert.match(markup, /Voorjaar.*Menu Voorbeeld.*Projecten.*Werkapps.*Andere app/u);
    assert.equal(markup.split('Alle projecten').length, 2);
    assert.equal(markup.split('href="/example/a"').length, 2);
    const index = renderToStaticMarkup(React.createElement(exports.AppWorkspaceMenu, { menu: { ...menu, project: null } }));
    assert.doesNotMatch(index, /Project wisselen|Werkapps/u);
});

test('a contact reference list is distinct from the settings overview in the trail', () => {
    const trail = trailModule();
    const scope = { user: 'one', organisation: 'north' };
    const settings = '/organisations/north/settings';
    const visit = (path) => trail.visit(scope, trail.pageSteps('organisation-settings', settings + path, {}, ''));
    visit('');
    assert.deepEqual(visit('/person-relations').map((item) => item.title), ['Instellingen', 'Persoonsrelaties']);
    assert.equal(visit('').length, 1);
});

test('direct contact visits include the list but a project link preserves the actual route', () => {
    const trail = trailModule();
    const scope = { user: 'one', organisation: 'north' };
    const base = '/organisations/north/';
    const person = [{ title: 'Connect', href: base + 'contacts' }, { title: 'Contactfiche', href: base + 'contacts/a' }];
    assert.deepEqual(trail.visit(scope, person), person);
    trail.resetTrail();
    const home = { title: 'Werkapp', href: base + 'work/projects/a' };
    const team = { title: 'Team', href: home.href + '/team?date=2027-07-20' };
    trail.visit(scope, [home]);
    trail.visit(scope, [team]);
    assert.deepEqual(trail.visibleTrail(trail.visit(scope, person)).visible, [home, team, person[1]]);
    assert.deepEqual(trail.visit(scope, [team]), [home, team]);
    assert.deepEqual(trail.visit(scope, [home]), [home]);
});

const paletteIds = [
    'campfire', 'gone-fishin', 'desert', 'mountain-air', 'canyon',
    'sunrise', 'sequoia', 'garden', 'seaside',
];

test('all nine palettes keep controls, text and total cards readable in both modes', () => {
    const css = readFileSync(new URL('../../packages/ui/src/tokens.css', import.meta.url), 'utf8');
    const block = (selector) => {
        const start = css.indexOf('\n' + selector + ' {');
        assert.ok(start !== -1, selector);
        return Object.fromEntries([...css.slice(start).split('}')[0]
            .matchAll(/--([\w-]+):\s*(#[0-9a-f]{6}|var\(--[\w-]+\));/g)].map(([, key, value]) => [key, value]));
    };
    const luminance = (hex) => hex.slice(1).match(/../g).reduce((sum, channel, i) => {
        const s = parseInt(channel, 16) / 255;
        const linear = s < 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
        return sum + linear * [0.2126, 0.7152, 0.0722][i];
    }, 0);
    const pairs = [
        'text-primary/background',
        'text-secondary/surface',
        'text-secondary/surface-muted',
        'primary/background',
        'primary-text/background',
        'primary-text/primary-subtle',
        'primary-foreground/primary',
        'primary-foreground/primary-hover',
        'primary-foreground/primary-active',
        'secondary-foreground/secondary',
        'secondary-foreground/secondary-hover',
        'text-primary/terracotta-subtle',
        'success-text/accent',
        'warning-text/ochre-subtle',
        'accent-foreground/accent',
        'destructive-foreground/danger',
        'danger/background',
        'success-text/background',
        'warning-text/background',
        'info/background',
        'text-secondary/background',
        'input/surface',
        'input/background',
    ];
    for (const id of paletteIds) {
        for (const dark of [false, true]) {
            const selector = id === 'campfire' ? (dark ? '.dark' : ':root')
                : ':root' + (dark ? '.dark' : '') + '[data-palette="' + id + '"]';
            const theme = {
                ...block(':root'),
                ...(dark ? block('.dark') : {}),
                ...(id === 'campfire' ? {} : block(':root[data-palette="' + id + '"]')),
                ...block(selector),
            };
            const resolve = (key) => {
                const reference = /^var\(--([\w-]+)\)$/.exec(theme[key]);
                return reference ? resolve(reference[1]) : theme[key];
            };
            for (const pair of pairs) {
                const [a, b] = pair.split('/').map((key) => 0.05 + luminance(resolve(key))).sort((x, y) => x - y);
                assert.ok(b / a >= (pair.startsWith('input/') ? 3 : 4.5), selector + ' ' + pair);
            }
        }
    }
});

test('palette survives a reload independently of dark mode and falls back safely', () => {
    const source = readFileSync(new URL('../../apps/core/resources/js/hooks/use-appearance.tsx', import.meta.url), 'utf8');
    const { outputText } = ts.transpileModule(source, {
        compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 },
    });
    let blocked = false;
    const values = new Map([['appearance', 'dark'], ['kampilo.palette', '__proto__']]);
    function boot() {
        const api = {};
        const localStorage = {
            getItem(key) { if (blocked) throw Error(); return values.get(key) ?? null; },
            setItem(key, value) { if (blocked) throw Error(); values.set(key, value); },
        };
        const window = { localStorage, matchMedia: () => ({ matches: false, addEventListener() {} }), addEventListener() {} };
        const root = { dataset: {}, style: {}, classList: { toggle() {} } };
        const document = { documentElement: root, querySelector: () => null };
        new Function('require', 'exports', 'window', 'document', 'getComputedStyle', outputText)(
            (name) => name === '@/lib/cookie-preferences' ? optedIn : { useSyncExternalStore: (_, read) => read() },
            api, window, document, () => ({ getPropertyValue: () => '' }),
        );
        api.initializeTheme();
        return { ...api, root };
    }
    const page = boot();
    assert.equal(page.root.dataset.palette, 'campfire');
    assert.deepEqual(Object.keys(page.palettes), paletteIds);
    for (const id of paletteIds) {
        const { swatches } = page.palettes[id];
        assert.equal(new Set(swatches).size, 6);
        for (const colour of swatches) assert.match(colour, /^#[0-9a-f]{6}$/);
        page.usePalette().updatePalette(id);
        assert.equal(boot().root.dataset.palette, id);
        assert.equal(page.root.style.colorScheme, 'dark');
    }
    values.set('kampilo.palette', 'forest');
    assert.equal(boot().root.dataset.palette, 'gone-fishin');
    values.set('kampilo.palette', 'coast');
    assert.equal(boot().root.dataset.palette, 'seaside');
    page.usePalette().updatePalette('garden');
    assert.equal(page.root.style.colorScheme, 'dark');
    const next = boot();
    assert.equal(next.root.dataset.palette, 'garden');
    next.useAppearance().updateAppearance('light');
    assert.equal(next.root.dataset.palette, 'garden');
    blocked = true;
    const offline = boot();
    offline.usePalette().updatePalette('seaside');
    assert.equal(offline.root.dataset.palette, 'seaside');
    assert.equal(offline.usePalette().unsaved, true);
    assert.equal(values.get('kampilo.palette'), 'garden');
});
