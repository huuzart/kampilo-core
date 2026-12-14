// The DNS zone comes from the provider panel, never from a guessed public suffix.
export function relativeDnsName(name: string, zone: string): string | null {
    const suffix = zone.trim().toLowerCase().replace(/\.$/, '');
    const full = name.toLowerCase().replace(/\.$/, '');
    if (
        !/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/.test(
            suffix,
        ) ||
        !full.endsWith(`.${suffix}`)
    ) {
        return null;
    }
    return name.slice(0, full.length - suffix.length - 1);
}

/** Pasted site addresses become a bare host; the server still validates ownership and allowed zones. */
export function domainHostnameInput(input: string): string {
    const trimmed = input.trim();
    const address = /^https?:\/\/([a-z0-9.-]+)\/?$/i.exec(trimmed);
    return (address?.[1] ?? trimmed).toLowerCase();
}

export async function copyDnsValue(
    value: string,
    clipboard: Pick<Clipboard, 'writeText'> | undefined = globalThis.navigator
        ?.clipboard,
): Promise<void> {
    if (!clipboard) throw new Error('clipboard_unavailable');
    await clipboard.writeText(value);
}
