const fields = ['component', 'icon', 'id', 'kinds', 'label', 'order', 'permission'];
const fail = () => { throw new Error('COMPOSITION_INVALID_CONTACT_EXTENSION'); };

export function normalizeContactExtensions(appId, value, permissions) {
    if (value === undefined) return [];
    if (!Array.isArray(value) || value.length > 8) fail();
    const ids = new Set();
    return value.map(entry => {
        if (!entry || typeof entry !== 'object' || Array.isArray(entry) || Object.keys(entry).sort().join('|') !== fields.join('|')) fail();
        if (fields.some(field => typeof entry[field] === 'string' && /[\x00-\x1f\x7f]/.test(entry[field]))) fail();
        if (typeof entry.id !== 'string' || !entry.id.startsWith(`${appId}.contacts.`) || !/^[a-z][a-z0-9.-]{1,149}$/.test(entry.id) || ids.has(entry.id)) fail();
        if (typeof entry.label !== 'string' || !entry.label.trim() || [...entry.label].length > 80 || /[\x00-\x1f\x7f]/.test(entry.label)) fail();
        if (typeof entry.icon !== 'string' || !/^[a-z][a-z0-9-]{0,39}$/.test(entry.icon)) fail();
        if (!Array.isArray(entry.kinds) || !entry.kinds.length || entry.kinds.length > 3 || new Set(entry.kinds).size !== entry.kinds.length || entry.kinds.some(kind => !['person', 'company', 'branch'].includes(kind))) fail();
        if (typeof entry.permission !== 'string' || entry.permission.length > 100 || !/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){2,}$/.test(entry.permission) || !permissions.includes(entry.permission)) fail();
        if (typeof entry.component !== 'string' || entry.component.length > 160 || !/^contact-panels\/(?:[a-z][a-z0-9-]*\/)*[a-z][a-z0-9-]*$/.test(entry.component)) fail();
        if (!Number.isInteger(entry.order) || entry.order < 0 || entry.order > 1000) fail();
        ids.add(entry.id);
        return { ...entry, kinds: [...entry.kinds] };
    });
}

export function componentRegistry(bundles) {
    const entries = bundles.flatMap(bundle => bundle.contactExtensions.map(extension => `    ${JSON.stringify(extension.id)}: () => import(${JSON.stringify(`./${bundle.name}/${extension.component}`)}),`));
    return `// Generated from validated, composed app declarations.\nimport type { ComponentType } from 'react';\nimport type { ContactExtensionProps } from '../lib/contact-extensions';\n\nexport default {\n${entries.join('\n')}\n} satisfies Record<string, () => Promise<{ default: ComponentType<ContactExtensionProps> }>>;\n`;
}
