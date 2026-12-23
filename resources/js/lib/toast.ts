import { useSyncExternalStore } from 'react';

export type ToastVariant = 'success' | 'error' | 'info';

export interface ToastItem {
    id: number;
    message: string;
    variant: ToastVariant;
}

const DURATION_MS = 6000;
const listeners = new Set<() => void>();
let items: ToastItem[] = [];
let nextId = 1;

function update(next: ToastItem[]) {
    items = next;
    listeners.forEach((listener) => listener());
}

/** Kept outside React because pages render the layout, so a layout context would not reach them. */
export function toast(message: string, variant: ToastVariant = 'info'): void {
    const id = nextId++;
    update([...items, { id, message, variant }]);
    setTimeout(() => dismissToast(id), DURATION_MS);
}

export function dismissToast(id: number): void {
    update(items.filter((item) => item.id !== id));
}

export function useToasts(): ToastItem[] {
    return useSyncExternalStore(
        (listener) => {
            listeners.add(listener);
            return () => listeners.delete(listener);
        },
        () => items,
        () => items,
    );
}
