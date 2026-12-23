import { useSyncExternalStore } from 'react';
import { allowsPreferences, subscribeCookieChoice } from '@/lib/cookie-preferences';

const SUPPRESSED_KEY = 'kampilo:pwa-install:v1:suppressed';
const NEXT_ELIGIBLE_KEY = 'kampilo:pwa-install:v1:next-eligible-at';
const SESSION_SHOWN_KEY = 'kampilo:pwa-install:v1:shown';
const COOLDOWN_MS = 30 * 24 * 60 * 60 * 1000;

type InstallOutcome = { outcome: 'accepted' | 'dismissed' };
type BeforeInstallPromptEvent = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<InstallOutcome>;
};

export type PwaInstallPlatform = 'installed' | 'prompt' | 'ios' | 'unsupported';

export type PwaInstallSnapshot = {
    platform: PwaInstallPlatform;
    suppressed: boolean;
    coolingDown: boolean;
    shownThisSession: boolean;
};

const listeners = new Set<() => void>();
let installPrompt: BeforeInstallPromptEvent | null = null;
let initialized = false;
let cachedSnapshotKey = '';
let cachedSnapshot: PwaInstallSnapshot | null = null;

function storageGet(storage: () => Storage, key: string): string | null {
    if (!allowsPreferences()) return null;
    try {
        return storage().getItem(key);
    } catch {
        return null;
    }
}

function storageSet(
    storage: () => Storage,
    key: string,
    value: string,
): boolean {
    if (!allowsPreferences()) return false;
    try {
        storage().setItem(key, value);
        return true;
    } catch {
        return false;
    }
}

function storageRemove(storage: () => Storage, key: string): void {
    if (!allowsPreferences()) return;
    try {
        storage().removeItem(key);
    } catch {
        // The preference remains session-only when storage is unavailable.
    }
}

function standalone(): boolean {
    if (typeof window === 'undefined') return false;
    const navigatorWithStandalone = navigator as Navigator & {
        standalone?: boolean;
    };
    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        navigatorWithStandalone.standalone === true
    );
}

function isIos(): boolean {
    if (typeof navigator === 'undefined') return false;
    return /iPad|iPhone|iPod/.test(navigator.userAgent);
}

function emit(): void {
    listeners.forEach((listener) => listener());
}

function initialize(): void {
    if (initialized || typeof window === 'undefined') return;
    initialized = true;
    subscribeCookieChoice(emit);
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        installPrompt = event as BeforeInstallPromptEvent;
        emit();
    });
    window.addEventListener('appinstalled', () => {
        installPrompt = null;
        storageSet(() => localStorage, SUPPRESSED_KEY, 'true');
        emit();
    });
    window
        .matchMedia('(display-mode: standalone)')
        .addEventListener('change', emit);
}

export function getPwaInstallSnapshot(): PwaInstallSnapshot {
    initialize();
    if (typeof window === 'undefined') {
        return {
            platform: 'unsupported',
            suppressed: false,
            coolingDown: false,
            shownThisSession: false,
        };
    }

    const nextEligible = Number(
        storageGet(() => localStorage, NEXT_ELIGIBLE_KEY) ?? '0',
    );
    const snapshot: PwaInstallSnapshot = {
        platform: standalone()
            ? 'installed'
            : installPrompt
              ? 'prompt'
              : isIos()
                ? 'ios'
                : 'unsupported',
        suppressed: !allowsPreferences() || storageGet(() => localStorage, SUPPRESSED_KEY) === 'true',
        coolingDown: Number.isFinite(nextEligible) && nextEligible > Date.now(),
        shownThisSession:
            storageGet(() => sessionStorage, SESSION_SHOWN_KEY) === 'true',
    };
    const key = JSON.stringify(snapshot);
    if (cachedSnapshot !== null && key === cachedSnapshotKey) {
        return cachedSnapshot;
    }
    cachedSnapshotKey = key;
    cachedSnapshot = snapshot;
    return snapshot;
}

export function subscribePwaInstall(listener: () => void): () => void {
    initialize();
    listeners.add(listener);
    return () => listeners.delete(listener);
}

export function usePwaInstall(): PwaInstallSnapshot {
    return useSyncExternalStore(
        subscribePwaInstall,
        getPwaInstallSnapshot,
        getPwaInstallSnapshot,
    );
}

export function markPwaPromptShown(): void {
    if (typeof window === 'undefined') return;
    storageSet(() => sessionStorage, SESSION_SHOWN_KEY, 'true');
    emit();
}

export function deferPwaPrompt(): void {
    if (typeof window === 'undefined') return;
    storageSet(
        () => localStorage,
        NEXT_ELIGIBLE_KEY,
        String(Date.now() + COOLDOWN_MS),
    );
    emit();
}

export function suppressPwaPrompt(): boolean {
    if (typeof window === 'undefined') return false;
    const stored = storageSet(() => localStorage, SUPPRESSED_KEY, 'true');
    emit();
    return stored;
}

export function resetPwaPromptPreference(): void {
    if (typeof window === 'undefined') return;
    storageRemove(() => localStorage, SUPPRESSED_KEY);
    storageRemove(() => localStorage, NEXT_ELIGIBLE_KEY);
    storageRemove(() => sessionStorage, SESSION_SHOWN_KEY);
    emit();
}

export async function requestPwaInstallation(): Promise<InstallOutcome | null> {
    if (!installPrompt) return null;
    const prompt = installPrompt;
    installPrompt = null;
    await prompt.prompt();
    const choice = await prompt.userChoice;
    if (choice.outcome === 'accepted') {
        storageSet(() => localStorage, SUPPRESSED_KEY, 'true');
    } else {
        deferPwaPrompt();
    }
    emit();
    return choice;
}
