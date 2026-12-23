import { type ClassValue, clsx } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

/** Reads a query parameter from the Inertia page URL, which has no origin. */
export function queryParam(url: string, name: string): string | null {
    return new URLSearchParams(url.split('?')[1]).get(name);
}
