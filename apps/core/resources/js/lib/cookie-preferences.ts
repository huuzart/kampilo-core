export type CookieChoice = 'essential' | 'preferences';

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
        if (matches[0] === name + '=v1.preferences') return 'preferences';
        if (matches[0] === name + '=v1.essential') return 'essential';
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
    return temporary === null && savedChoice() === 'preferences';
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

function clearTabPreferences() {
    for (const key of ['kampilo.navigation.v1', 'kampilo:pwa-install:v1:shown']) {
        try { window.sessionStorage.removeItem(key); } catch { /* Storage is optional. */ }
    }
}

function clearPreferences() {
    // Clear only the optional Core keys, leaving authentication and CSRF intact.
    for (const key of ['appearance', 'sidebar_state']) writeCookie(key, '', 0);
    for (const key of [
        'appearance', 'kampilo.palette',
        'kampilo:pwa-install:v1:suppressed', 'kampilo:pwa-install:v1:next-eligible-at',
    ]) {
        try { window.localStorage.removeItem(key); } catch { /* Storage is optional. */ }
    }
    clearTabPreferences();
}

let lastChoice = getCookieChoice();

function notify() {
    lastChoice = getCookieChoice();
    listeners.forEach(callback => callback());
}

function refresh() {
    const choice = getCookieChoice();
    if (choice === lastChoice) return;
    if (choice === 'essential') clearTabPreferences();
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
    if (choice === 'essential') clearPreferences();
    notify();
    if (saved) channel?.postMessage('changed');
    return saved;
}
