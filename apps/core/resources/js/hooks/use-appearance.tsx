import { useSyncExternalStore } from 'react';

export type ResolvedAppearance = 'light' | 'dark';
export type Appearance = ResolvedAppearance | 'system';
export const palettes = {
    earth: 'Warm aards',
    forest: 'Bosgroen',
    coast: 'Kustblauw',
} as const;
export type Palette = keyof typeof palettes;

const paletteKey = 'kampilo.palette';
const listeners = new Set<() => void>();
let currentAppearance: Appearance = 'system';
let currentPalette: Palette = 'earth';
let temporary = false;

function subscribe(callback: () => void) {
    listeners.add(callback);
    return () => listeners.delete(callback);
}

function read(key: string) {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
}

function store(key: string, value: string) {
    try {
        window.localStorage.setItem(key, value);
        return true;
    } catch {
        // A locked browser still gets the chosen colours for this page.
        return false;
    }
}

function paletteOf(value: string | null): Palette {
    return value !== null && Object.hasOwn(palettes, value) ? value as Palette : 'earth';
}

function appearanceOf(value: string | null): Appearance {
    return value === 'light' || value === 'dark' ? value : 'system';
}

function isDark(mode: Appearance) {
    return mode === 'dark' || (mode === 'system' && typeof window !== 'undefined' &&
        window.matchMedia('(prefers-color-scheme: dark)').matches);
}

function applyTheme() {
    const root = document.documentElement;
    const dark = isDark(currentAppearance);
    root.dataset.palette = currentPalette;
    root.classList.toggle('dark', dark);
    root.style.colorScheme = dark ? 'dark' : 'light';
    const meta = document.querySelector<HTMLMetaElement>('meta[name="theme-color"]');
    const colour = getComputedStyle(root).getPropertyValue('--primary').trim();
    if (meta && colour) meta.content = colour;
    listeners.forEach((listener) => listener());
}

function syncPreference(event: StorageEvent) {
    if (event.key !== null && event.key !== paletteKey && event.key !== 'appearance') return;
    if (event.storageArea !== window.localStorage) return;
    if (event.key !== 'appearance') {
        currentPalette = paletteOf(read(paletteKey));
        temporary = false;
    }
    if (event.key !== paletteKey) currentAppearance = appearanceOf(read('appearance'));
    applyTheme();
}

export function initializeTheme() {
    if (typeof window === 'undefined') return;
    currentAppearance = appearanceOf(read('appearance'));
    currentPalette = paletteOf(read(paletteKey));
    applyTheme();
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', applyTheme);
    window.addEventListener('storage', syncPreference);
}

function updateAppearance(mode: Appearance) {
    currentAppearance = mode;
    store('appearance', mode);
    try {
        document.cookie = `appearance=${mode};path=/;max-age=31536000;SameSite=Lax`;
    } catch {
        // Cookies may be unavailable even when storage is allowed.
    }
    applyTheme();
}

function updatePalette(value: Palette) {
    currentPalette = value;
    temporary = !store(paletteKey, value);
    applyTheme();
}

export function useAppearance() {
    const appearance = useSyncExternalStore<Appearance>(subscribe, () => currentAppearance, () => 'system');
    const resolvedAppearance = useSyncExternalStore<ResolvedAppearance>(
        subscribe, () => isDark(currentAppearance) ? 'dark' : 'light', () => 'light',
    );
    return { appearance, resolvedAppearance, updateAppearance } as const;
}

export function usePalette() {
    const palette = useSyncExternalStore<Palette>(subscribe, () => currentPalette, () => 'earth');
    const unsaved = useSyncExternalStore(subscribe, () => temporary, () => false);
    return { palette, updatePalette, unsaved };
}
