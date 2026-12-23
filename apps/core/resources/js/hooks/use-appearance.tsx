import { useSyncExternalStore } from 'react';
import { allowsPreferences, subscribeCookieChoice } from '@/lib/cookie-preferences';

export type ResolvedAppearance = 'light' | 'dark';
export type Appearance = ResolvedAppearance | 'system';
// Swatches measured row by row from https://rosebenedictdesign.com/earthy-color-palettes/
export const palettes = {
    campfire: {
        name: 'Campfire',
        swatches: ['#994636', '#efe5dc', '#784937', '#bb8034', '#f2d9b1', '#423d37'],
    },
    'gone-fishin': {
        name: 'Gone Fishin’',
        swatches: ['#414836', '#c7c6b4', '#dad4c4', '#f3f2ee', '#7c8d94', '#828069'],
    },
    desert: {
        name: 'Desert',
        swatches: ['#bc6c25', '#dca15d', '#c5ac8e', '#b8b7a3', '#f0e3d3', '#fee8b7'],
    },
    'mountain-air': {
        name: 'Mountain Air',
        swatches: ['#22333b', '#ffffff', '#788daa', '#b09163', '#e5e5e5', '#6c757e'],
    },
    canyon: {
        name: 'Canyon',
        swatches: ['#e9e2d8', '#c09050', '#99724b', '#9a5d40', '#4e513e', '#4f2d2c'],
    },
    sunrise: {
        name: 'Sunrise',
        swatches: ['#f8f3ed', '#e7e8e2', '#bec2cb', '#ded1cb', '#d2c8a4', '#6b6c6e'],
    },
    sequoia: {
        name: 'Sequoia',
        swatches: ['#faf6ed', '#e3e9e7', '#e0cdad', '#c6a18e', '#a4755b', '#6e735f'],
    },
    garden: {
        name: 'Garden',
        swatches: ['#fcf7f1', '#d39a7f', '#aa6b59', '#461711', '#475e4a', '#343b2b'],
    },
    seaside: {
        name: 'Seaside',
        swatches: ['#fffbf8', '#eff1f0', '#dcdfe4', '#ddd0ca', '#c4b3a3', '#6d7a83'],
    },
} as const;
export type Palette = keyof typeof palettes;

const paletteKey = 'kampilo.palette';
const listeners = new Set<() => void>();
let currentAppearance: Appearance = 'system';
let currentPalette: Palette = 'campfire';
let temporary = false;
let temporaryAppearance = false;

function subscribe(callback: () => void) {
    listeners.add(callback);
    return () => listeners.delete(callback);
}

function read(key: string) {
    if (!allowsPreferences()) return null;
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
}

function store(key: string, value: string) {
    if (!allowsPreferences()) return false;
    try {
        window.localStorage.setItem(key, value);
        return true;
    } catch {
        // A locked browser still gets the chosen colours for this page.
        return false;
    }
}

function paletteOf(value: string | null): Palette {
    // Retain the nearest choice from the initial .51 preview.
    if (value === 'forest') return 'gone-fishin';
    if (value === 'coast') return 'seaside';
    return value !== null && Object.hasOwn(palettes, value) ? value as Palette : 'campfire';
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
    if (!allowsPreferences()) return;
    if (event.key !== null && event.key !== paletteKey && event.key !== 'appearance') return;
    try {
        if (event.storageArea !== window.localStorage) return;
    } catch { return; }
    if (event.key !== 'appearance') {
        currentPalette = paletteOf(read(paletteKey));
        temporary = false;
    }
    if (event.key !== paletteKey) {
        currentAppearance = appearanceOf(read('appearance'));
        temporaryAppearance = false;
    }
    applyTheme();
}

export function initializeTheme() {
    if (typeof window === 'undefined') return;
    currentAppearance = appearanceOf(read('appearance'));
    currentPalette = paletteOf(read(paletteKey));
    applyTheme();
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', applyTheme);
    window.addEventListener('storage', syncPreference);
    subscribeCookieChoice(() => {
        if (allowsPreferences()) {
            if (temporary) temporary = !store(paletteKey, currentPalette);
            else currentPalette = paletteOf(read(paletteKey));
            if (temporaryAppearance) saveAppearance(currentAppearance);
            else currentAppearance = appearanceOf(read('appearance'));
        } else {
            // Keep the current colours on screen even after the saved values are cleared.
            temporary ||= currentPalette !== 'campfire';
            temporaryAppearance ||= currentAppearance !== 'system';
        }
        applyTheme();
    });
}

function saveAppearance(mode: Appearance) {
    temporaryAppearance = !store('appearance', mode);
    if (!allowsPreferences()) return;
    try {
        const secure = window.location?.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `appearance=${mode};path=/;max-age=31536000;SameSite=Lax${secure}`;
    } catch {
        // Cookies may be unavailable even when storage is allowed.
    }
}

function updateAppearance(mode: Appearance) {
    currentAppearance = mode;
    saveAppearance(mode);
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
    const palette = useSyncExternalStore<Palette>(subscribe, () => currentPalette, () => 'campfire');
    const unsaved = useSyncExternalStore(subscribe, () => temporary, () => false);
    return { palette, updatePalette, unsaved };
}
