import { type Module, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/** Tells whether a module is on. Only decides what to show: the server closes the routes. */
export function useModules(): (module: Module) => boolean {
    const { modules } = usePage<SharedData>().props;

    return (module) => modules?.[module] ?? true;
}
