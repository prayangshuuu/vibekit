import { useSyncExternalStore } from 'react';

export type Appearance = 'light' | 'dark' | 'system';

const listeners = new Set<() => void>();

const darkQuery = () => (typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null);

function readAppearance(): Appearance {
    const saved = typeof localStorage === 'undefined' ? null : localStorage.getItem('appearance');
    return saved === 'light' || saved === 'dark' ? saved : 'system';
}

function readIsDark(): boolean {
    const appearance = readAppearance();
    return appearance === 'dark' || (appearance === 'system' && (darkQuery()?.matches ?? false));
}

function applyTheme() {
    document.documentElement.classList.toggle('dark', readIsDark());
    listeners.forEach((listener) => listener());
}

export function initializeTheme() {
    if (typeof window === 'undefined') {
        return;
    }

    applyTheme();
    darkQuery()?.addEventListener('change', applyTheme);
}

function subscribe(listener: () => void) {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

function updateAppearance(mode: Appearance) {
    localStorage.setItem('appearance', mode);
    applyTheme();
}

/** Shared by every theme control, so they always agree on the current theme. */
export function useAppearance() {
    const appearance = useSyncExternalStore(subscribe, readAppearance, () => 'system' as Appearance);
    const isDark = useSyncExternalStore(subscribe, readIsDark, () => false);

    return { appearance, isDark, updateAppearance };
}
