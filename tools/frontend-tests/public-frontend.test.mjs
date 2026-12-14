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
