export function profileRequirements(
    data: { kind: string },
    editing: boolean,
    hasAddress: boolean,
    related: boolean,
) {
    const address = hasAddress || Object.entries(data).some(
        ([key, value]) => key.startsWith('address') &&
            typeof value === 'string' && value.trim() !== '',
    );

    return {
        requireMfa: editing || related || data.kind === 'branch',
        required: (key: string) =>
            ['firstName', 'lastName', 'name'].includes(key) ||
            (address && key.startsWith('address')),
    };
}
