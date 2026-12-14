const fail = () => { throw new Error('COMPOSITION_INVALID_ROLE_PRESETS'); };
const exact = (value, keys) => value && typeof value === 'object' && !Array.isArray(value) && Object.keys(value).sort().join('|') === [...keys].sort().join('|');

// Role declarations are metadata only. No user, group or permission assignment occurs here.
export function normalizeRolePresets(appKey, presets, declaredPermissions) {
    if (presets === undefined) return [];
    if (!Array.isArray(presets) || presets.length > 2 || !Array.isArray(declaredPermissions)) fail();
    if (presets.length === 0) return [];
    const ids = new Set(), keys = new Set();
    const result = presets.map(preset => {
        if (!exact(preset, ['id', 'key', 'label', 'description', 'version', 'permissions'])
            || typeof preset.id !== 'string' || !/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/.test(preset.id)
            || !['user', 'admin'].includes(preset.key) || ids.has(preset.id) || keys.has(preset.key)
            || typeof preset.label !== 'string' || !preset.label.trim() || Buffer.byteLength(preset.label) > 120
            || typeof preset.description !== 'string' || Buffer.byteLength(preset.description) > 1000
            || !Number.isInteger(preset.version) || preset.version < 1 || preset.version > 2147483647
            || !Array.isArray(preset.permissions) || preset.permissions.length < 1 || preset.permissions.length > 200
            || new Set(preset.permissions).size !== preset.permissions.length
            || preset.permissions.some(permission => typeof permission !== 'string' || permission.length > 100 || !/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){2,}$/.test(permission) || !declaredPermissions.includes(permission))) fail();
        ids.add(preset.id); keys.add(preset.key);
        return {...preset, permissions: [...preset.permissions].sort()};
    });
    const user = result.find(preset => preset.key === 'user'), admin = result.find(preset => preset.key === 'admin');
    if (result.length !== 2 || !user || !admin || user.permissions.some(permission => !admin.permissions.includes(permission))) fail();
    return result.sort((left, right) => left.key < right.key ? -1 : left.key > right.key ? 1 : 0);
}
