import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import path from 'node:path';
import test from 'node:test';

const root = path.resolve(import.meta.dirname, '../..');
const app = path.join(root, 'apps/core/resources/js');
const ui = path.join(root, 'packages/ui/src');
const appRequire = createRequire(path.join(root, 'apps/core/package.json'));
const uiRequire = createRequire(path.join(root, 'packages/ui/package.json'));
const ts = appRequire('typescript');
const React = appRequire('react');
const { JSDOM } = uiRequire('jsdom');
const origin = 'https://club.example.test';
const cookieKey = 'kampilo_choice';

// A separate module graph per browser keeps in-memory choices out of later visits.
function browser(t, cookieJar) {
    const dom = new JSDOM('<!doctype html><body><main></main></body>', {
        url: origin + '/login', pretendToBeVisual: true, cookieJar,
    });
    const { window } = dom;
    const { document } = window;
    window.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
    const modules = new Map();
    function load(base) {
        const file = ['.ts', '.tsx'].map(ext => base + ext).find(existsSync);
        assert.ok(file, 'Unable to resolve ' + base);
        if (modules.has(file)) return modules.get(file);
        const api = {};
        modules.set(file, api);
        function resolve(name) {
            if (name.startsWith('@/')) return load(path.join(app, name.slice(2)));
            if (name.startsWith('@kampilo/ui/')) return load(path.join(ui, name.slice('@kampilo/ui/'.length)));
            if (name.startsWith('.')) return load(path.resolve(path.dirname(file), name));
            if (name === '@inertiajs/react') return { usePage: () => ({ props: { sidebarOpen: true } }) };
            if (name === 'lucide-react') return new Proxy({}, { get: () => () => null });
            if (name === 'react' && file.endsWith('use-appearance.tsx')) {
                return { useSyncExternalStore: (_, read) => read() };
            }
            return file.startsWith(ui) ? uiRequire(name) : appRequire(name);
        }
        const { outputText } = ts.transpileModule(readFileSync(file, 'utf8'), {
            compilerOptions: { jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 },
        });
        const context = {
            require: resolve, exports: api, window, document, navigator: window.navigator, location: window.location,
            localStorage: window.localStorage, sessionStorage: window.sessionStorage,
            getComputedStyle: window.getComputedStyle.bind(window), CustomEvent: window.CustomEvent, Event: window.Event,
        };
        new Function(...Object.keys(context), outputText)(...Object.values(context));
        return api;
    }
    t.after(() => window.close());
    const fromApp = name => load(path.join(app, name));
    return { window, document, jar: dom.cookieJar, fromApp, choices: fromApp('lib/cookie-preferences') };
}

test('only an exact supported choice enables storage, on this host and for 180 days', t => {
    const { choices, document, jar } = browser(t);
    for (const invalid of ['other_kampilo_choice=v1.preferences', 'kampilo_choice=v2.preferences',
        'kampilo_choice=v1.preferences-extra', 'kampilo_choice=%invalid']) {
        document.cookie = invalid + '; Path=/';
        assert.equal(choices.getCookieChoice(), null);
        assert.equal(choices.allowsPreferences(), false);
    }
    for (const value of ['preferences', 'essential']) {
        assert.equal(choices.setCookieChoice(value), true);
        const cookie = jar.getCookiesSync(origin).find(c => c.key === cookieKey);
        assert.equal(cookie.value, 'v1.' + value);
        assert.equal(cookie.maxAge, 180 * 24 * 60 * 60);
        assert.equal(cookie.path, '/');
        assert.equal(cookie.hostOnly, true);
        assert.equal(cookie.secure, true);
        assert.equal(cookie.sameSite, 'lax');
        const next = browser(t, jar).choices;
        assert.equal(next.getCookieChoice(), value);
        assert.equal(next.allowsPreferences(), value === 'preferences');
    }
});

test('each optional purpose is independent and revoking just one preserves the rest', t => {
    const { choices, window } = browser(t);
    const { sessionStorage, localStorage } = window;
    for (let mask = 0; mask < 8; mask++) {
        const flags = [1, 2, 4].map(bit => Boolean(mask & bit));
        const value = choices.selectedChoice(...flags);
        assert.equal(choices.setCookieChoice(value), true);
        assert.deepEqual([choices.allowsPreferences(), choices.allowsNavigation(), choices.allowsInstall()], flags);
    }
    localStorage.setItem('appearance', 'dark');
    localStorage.setItem('kampilo:pwa-install:v1:suppressed', 'true');
    sessionStorage.setItem('kampilo.navigation.v1', 'trail');
    choices.setCookieChoice('dn');
    assert.equal(localStorage.getItem('appearance'), 'dark');
    assert.equal(localStorage.getItem('kampilo:pwa-install:v1:suppressed'), null);
    assert.equal(sessionStorage.getItem('kampilo.navigation.v1'), 'trail');
    choices.setCookieChoice('n');
    assert.equal(localStorage.getItem('appearance'), null);
    assert.equal(sessionStorage.getItem('kampilo.navigation.v1'), 'trail');
    choices.setCookieChoice('essential');
    assert.equal(sessionStorage.getItem('kampilo.navigation.v1'), null);
});

test('theme, navigation and installation help avoid optional storage until opt-in and after withdrawal', t => {
    const { choices, window, document, fromApp } = browser(t);
    const { localStorage, sessionStorage } = window;
    localStorage.setItem('appearance', 'dark');
    localStorage.setItem('kampilo.palette', 'garden');
    localStorage.setItem('another-preference', 'keep');
    sessionStorage.setItem('another-tab-key', 'keep');
    document.cookie = 'XSRF-TOKEN=keep; Path=/';
    const calls = [];
    for (const method of ['getItem', 'setItem']) {
        const original = window.Storage.prototype[method];
        window.Storage.prototype[method] = function (...args) {
            calls.push([method, args[0]]);
            return original.apply(this, args);
        };
    }
    const theme = fromApp('hooks/use-appearance');
    const trail = fromApp('lib/navigation-trail');
    const pwa = fromApp('pwa/install');
    const visit = href => trail.visit({ user: 'one', organisation: '' }, [{ title: 'Stap', href }]);
    theme.initializeTheme();
    assert.equal(theme.usePalette().palette, 'campfire');
    assert.equal(theme.useAppearance().resolvedAppearance, 'light');
    theme.usePalette().updatePalette('canyon');
    theme.useAppearance().updateAppearance('dark');
    assert.equal(document.documentElement.dataset.palette, 'canyon');
    assert.equal(document.documentElement.style.colorScheme, 'dark');
    assert.doesNotMatch(document.cookie, /(?:^|; )appearance=/);
    visit('/dashboard');
    assert.equal(visit('/settings/profile').length, 2);
    assert.equal(pwa.getPwaInstallSnapshot().suppressed, true);
    pwa.markPwaPromptShown();
    pwa.deferPwaPrompt();
    assert.deepEqual(calls, []);

    assert.equal(choices.setCookieChoice('preferences'), true);
    theme.useAppearance().updateAppearance('light');
    theme.usePalette().updatePalette('sunrise');
    visit('/settings/security');
    assert.equal(pwa.getPwaInstallSnapshot().suppressed, false);
    pwa.markPwaPromptShown();
    pwa.deferPwaPrompt();
    pwa.suppressPwaPrompt();
    assert.equal(localStorage.getItem('appearance'), 'light');
    assert.equal(localStorage.getItem('kampilo.palette'), 'sunrise');
    assert.match(document.cookie, /(?:^|; )appearance=light/);
    assert.ok(sessionStorage.getItem('kampilo.navigation.v1'));
    assert.equal(sessionStorage.getItem('kampilo:pwa-install:v1:shown'), 'true');
    assert.equal(localStorage.getItem('kampilo:pwa-install:v1:suppressed'), 'true');
    assert.ok(Number(localStorage.getItem('kampilo:pwa-install:v1:next-eligible-at')) > Date.now());
    document.cookie = 'sidebar_state=false; Path=/';
    assert.equal(choices.setCookieChoice('essential'), true);
    assert.doesNotMatch(document.cookie, /(?:^|; )(?:appearance|sidebar_state)=/);
    assert.match(document.cookie, /XSRF-TOKEN=keep/);
    assert.deepEqual(Object.keys(localStorage), ['another-preference']);
    assert.deepEqual(Object.keys(sessionStorage), ['another-tab-key']);
    calls.length = 0;
    theme.usePalette().updatePalette('garden');
    trail.resetTrail();
    visit('/dashboard');
    pwa.getPwaInstallSnapshot();
    pwa.suppressPwaPrompt();
    assert.deepEqual(calls, []);
});

test('a blocked or silently discarded cookie does not enable persistent preferences', t => {
    for (const throws of [true, false]) {
        const { document, choices, fromApp } = browser(t);
        Object.defineProperty(document, 'cookie', {
            get() { if (throws) throw Error('blocked'); return ''; },
            set() { if (throws) throw Error('blocked'); },
        });
        assert.equal(choices.setCookieChoice('preferences'), false);
        assert.equal(choices.getCookieChoice(), 'preferences');
        assert.equal(choices.allowsPreferences(), false);
        const theme = fromApp('hooks/use-appearance');
        theme.initializeTheme();
        theme.usePalette().updatePalette('seaside');
        assert.equal(document.documentElement.dataset.palette, 'seaside');
        assert.equal(choices.setCookieChoice('essential'), false);
        assert.equal(choices.getCookieChoice(), 'essential');
    }
});

test('another tab stops persisting and clears its own trail when consent is withdrawn', t => {
    const first = browser(t);
    first.choices.setCookieChoice('preferences');
    const second = browser(t, first.jar);
    const changes = [];
    const stop = second.choices.subscribeCookieChoice(() => changes.push(second.choices.getCookieChoice()));
    second.window.sessionStorage.setItem('kampilo.navigation.v1', 'history');
    first.choices.setCookieChoice('essential');
    second.window.dispatchEvent(new second.window.Event('focus'));
    assert.equal(second.choices.allowsPreferences(), false);
    assert.equal(second.window.sessionStorage.getItem('kampilo.navigation.v1'), null);
    assert.deepEqual(changes, ['essential']);
    stop();
    first.choices.setCookieChoice('preferences');
    second.window.dispatchEvent(new second.window.Event('pageshow'));
    assert.deepEqual(changes, ['essential']);
});

test('both banner choices, later changes, Escape and sidebar persistence use the same choice', async t => {
    const { choices, document, window, fromApp } = browser(t);
    // Radix portals and focus management need the same document as the mounted React tree.
    for (const key of ['window', 'document', 'navigator', 'HTMLElement', 'HTMLInputElement', 'HTMLButtonElement',
        'Node', 'NodeFilter', 'Element', 'Event', 'MouseEvent', 'KeyboardEvent', 'PointerEvent', 'CustomEvent',
        'DocumentFragment', 'MutationObserver', 'getComputedStyle']) {
        Object.defineProperty(globalThis, key, { value: window[key], configurable: true });
    }
    globalThis.requestAnimationFrame = window.requestAnimationFrame.bind(window);
    globalThis.cancelAnimationFrame = window.cancelAnimationFrame.bind(window);
    globalThis.IS_REACT_ACT_ENVIRONMENT = true;
    const { createRoot } = appRequire('react-dom/client');
    const { CookieBanner, CookieSettingsButton } = fromApp('components/cookie-banner');
    const { AppShell } = fromApp('components/app-shell');
    const { useSidebar } = fromApp('components/ui/sidebar');
    const h = React.createElement;
    function Toggle() {
        const { toggleSidebar } = useSidebar();
        return h('button', { type: 'button', onClick: toggleSidebar }, 'Zijbalk');
    }
    const mount = createRoot(document.querySelector('main'));
    const button = (label, area = document) => {
        const node = Array.from(area.querySelectorAll('button')).find(el => el.textContent.trim() === label);
        assert.ok(node, label);
        return node;
    };
    const dialog = () => document.querySelector('[role="dialog"]');
    const settle = () => new Promise(resolve => setTimeout(resolve, 20));
    const click = async el => {
        await React.act(async () => { el.focus(); el.click(); });
        await React.act(settle);
    };
    try {
        await React.act(async () => {
            mount.render(h(React.Fragment, null, h(CookieBanner), h(CookieSettingsButton),
                h(AppShell, null, h(Toggle))));
        });
        const banner = document.querySelector('[aria-label="Cookiekeuze"]');
        assert.ok(banner);
        assert.ok(banner.querySelector('a[href="/privacy"]'));
        assert.ok(banner.querySelector('a[href="/cookies"]'));
        button('Voorkeuren toestaan', banner);
        await click(button('Zijbalk'));
        assert.doesNotMatch(document.cookie, /sidebar_state=/);
        await click(button('Alleen noodzakelijk', banner));
        assert.equal(choices.getCookieChoice(), 'essential');
        assert.equal(document.querySelector('[aria-label="Cookiekeuze"]'), null);

        const trigger = button('Cookiekeuze wijzigen');
        await click(trigger);
        assert.ok(dialog());
        await React.act(async () => {
            document.activeElement.dispatchEvent(new window.KeyboardEvent('keydown', {
                key: 'Escape', bubbles: true, cancelable: true,
            }));
        });
        await React.act(settle);
        assert.equal(dialog(), null);
        assert.equal(document.activeElement, trigger);
        assert.equal(choices.getCookieChoice(), 'essential');

        await click(trigger);
        await click(button('Voorkeuren toestaan', dialog()));
        assert.equal(choices.allowsPreferences(), true);
        await click(button('Zijbalk'));
        assert.match(document.cookie, /sidebar_state=/);
        await click(trigger);
        await click(button('Alleen noodzakelijk', dialog()));
        assert.equal(choices.getCookieChoice(), 'essential');
        await click(button('Zijbalk'));
        assert.doesNotMatch(document.cookie, /sidebar_state=/);
    } finally {
        await React.act(async () => mount.unmount());
    }
});
