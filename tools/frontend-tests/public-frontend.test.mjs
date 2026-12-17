import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';

const require = createRequire(new URL('../../apps/core/package.json', import.meta.url));
const React = require('react');
const { renderToStaticMarkup } = require('react-dom/server');
const ts = require('typescript');
const icon = (name) => () => React.createElement('span', { 'data-icon': name });
const stubs = {
    '@inertiajs/react': { Link: ({ href, children }) => React.createElement('a', { href }, children) },
    '@kampilo/ui': { EmptyState: ({ title }) => React.createElement('h2', null, title) },
    'lucide-react': { ArrowUpRight: icon('arrow'), Boxes: icon('generic'), NotebookPen: icon('notes') },
};
const component = readFileSync(new URL('../../apps/core/resources/js/components/app-launcher-grid.tsx', import.meta.url), 'utf8');
const { outputText } = ts.transpileModule(component, {
    compilerOptions: { jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 },
});
const module = { exports: {} };
new Function('require', 'module', 'exports', outputText)((name) => stubs[name] ?? require(name), module, module.exports);
const { AppLauncherGrid } = module.exports;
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
    new Function('exports', 'sessionStorage', 'location', outputText)(api, session, { origin: 'https://example.test' });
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

test('contact creation only hands off an explicit person and waits for the matching list', () => {
    const source = readFileSync(new URL('../../apps/core/resources/js/lib/contact-return.ts', import.meta.url), 'utf8');
    const { outputText } = ts.transpileModule(source, {
        compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 },
    });
    let channel, closed = false;
    const sent = [];
    class FakeChannel {
        constructor(name) { channel = this; this.name = name; }
        postMessage(message) { sent.push(message); }
        close() {}
    }
    const api = {};
    new Function('exports', 'BroadcastChannel', 'window', outputText)(api, FakeChannel, {
        setTimeout() {}, clearTimeout() {}, close() { closed = true; },
    });
    const id = '2308bd13-9046-4b9b-8c68-4f4ff4dc1bc1';
    assert.equal(api.contactReturn('#new-person=' + id), id);
    assert.equal(api.contactReturn('#new-person=invalid'), undefined);
    api.sendCreatedPerson(id, 'north', { kind: 'company', id: 'B' });
    assert.equal(sent.length, 0);
    api.sendCreatedPerson(id, 'north', { kind: 'person', id: 'P', email: 'private@example.test' });
    assert.deepEqual(sent, [{ organisation: 'north', id: 'P' }]);
    assert.equal(channel.name, 'kampilo.contact.' + id);
    channel.onmessage({ data: { accepted: 'P', organisation: 'south' } });
    assert.equal(closed, false);
    channel.onmessage({ data: { accepted: 'P', organisation: 'north' } });
    assert.equal(closed, true);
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
