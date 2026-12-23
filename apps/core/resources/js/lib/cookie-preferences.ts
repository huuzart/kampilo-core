const supported = ['essential', 'preferences', 'd', 'n', 'i', 'dn', 'di', 'ni'] as const;
export type CookieChoice = (typeof supported)[number];
export type Purpose = 'd' | 'n' | 'i';
export function includesPurpose(choice: CookieChoice | null, purpose: Purpose): boolean {
    return choice !== null && choice !== 'essential' && (choice === 'preferences' || choice.includes(purpose));
}
export function selectedChoice(d: boolean, n: boolean, i: boolean): CookieChoice {
    const value = (d ? 'd' : '') + (n ? 'n' : '') + (i ? 'i' : '');
    return value === 'dni' ? 'preferences' : supported.find(key => key === value) ?? 'essential';
}

const name = 'kampilo_choice';
const lifetime = 180 * 24 * 60 * 60;
const listeners = new Set<() => void>();
let temporary: CookieChoice | null = null;
let channel: BroadcastChannel | undefined;

function savedChoice(): CookieChoice | null {
    try {
        const matches = document.cookie.split(';').map(part => part.trim())
            .filter(part => part.startsWith(name + '='));
        if (matches.length !== 1) return null;
        return supported.find(value => matches[0] === name + '=v1.' + value) ?? null;
    } catch {
        // The browser may refuse even reading cookies.
    }
    return null;
}

export function getCookieChoice(): CookieChoice | null {
    return temporary ?? savedChoice();
}

export function allowsPreferences(): boolean {
    // A choice held only in memory must never unlock persistent storage.
    return temporary === null && includesPurpose(savedChoice(), 'd');
}

export function allowsNavigation(): boolean {
    return temporary === null && includesPurpose(savedChoice(), 'n');
}

export function allowsInstall(): boolean {
    return temporary === null && includesPurpose(savedChoice(), 'i');
}

export function isTemporary(): boolean {
    return temporary !== null;
}

function writeCookie(key: string, value: string, seconds: number): boolean {
    try {
        const secure = window.location?.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `${key}=${value}; Path=/; Max-Age=${seconds}; SameSite=Lax${secure}`;
        return true;
    } catch {
        return false;
    }
}

function clearTabPreferences(choice: CookieChoice) {
    if (!includesPurpose(choice, 'n')) {
        try { window.sessionStorage.removeItem('kampilo.navigation.v1'); } catch { /* Optional. */ }
    }
    if (!includesPurpose(choice, 'i')) {
        try { window.sessionStorage.removeItem('kampilo:pwa-install:v1:shown'); } catch { /* Optional. */ }
    }
}

function clearPreferences(choice: CookieChoice) {
    const keys: string[] = [];
    if (!includesPurpose(choice, 'd')) {
        for (const key of ['appearance', 'sidebar_state']) writeCookie(key, '', 0);
        keys.push('appearance', 'kampilo.palette');
    }
    if (!includesPurpose(choice, 'i')) {
        keys.push('kampilo:pwa-install:v1:suppressed', 'kampilo:pwa-install:v1:next-eligible-at');
    }
    for (const key of keys) {
        try { window.localStorage.removeItem(key); } catch { /* Storage is optional. */ }
    }
    clearTabPreferences(choice);
}

let lastChoice = getCookieChoice();

function notify() {
    lastChoice = getCookieChoice();
    listeners.forEach(callback => callback());
}

function refresh() {
    const choice = getCookieChoice();
    if (choice === lastChoice) return;
    if (choice !== null) clearTabPreferences(choice);
    notify();
}

export function subscribeCookieChoice(callback: () => void): () => void {
    listeners.add(callback);
    if (listeners.size === 1 && typeof window !== 'undefined') {
        window.addEventListener?.('focus', refresh);
        window.addEventListener?.('pageshow', refresh);
        try {
            channel = new window.BroadcastChannel('kampilo.cookie-choice');
            channel.onmessage = refresh;
        } catch { /* Focus and page restore also recheck the cookie. */ }
    }
    return () => {
        listeners.delete(callback);
        if (!listeners.size && typeof window !== 'undefined') {
            window.removeEventListener?.('focus', refresh);
            window.removeEventListener?.('pageshow', refresh);
            channel?.close();
            channel = undefined;
        }
    };
}

export function setCookieChoice(choice: CookieChoice): boolean {
    const saved = writeCookie(name, 'v1.' + choice, lifetime) && savedChoice() === choice;
    temporary = saved ? null : choice;
    clearPreferences(saved ? choice : 'essential');
    notify();
    if (saved) channel?.postMessage('changed');
    return saved;
}
