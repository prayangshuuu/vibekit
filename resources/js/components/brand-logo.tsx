import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';

/** The uploaded logo, or the fallback while there is none. The app name is always shown or read out next to it. */
export function BrandLogo({ className, fallback }: { className?: string; fallback: ReactNode }) {
    const logos = usePage<SharedData>().props.branding?.logos;

    if (!logos?.light_url.startsWith('/branding/asset/')) {
        return fallback;
    }

    return (
        <>
            <img src={logos.light_url} alt="" className={cn('object-contain dark:hidden', className)} />
            <img src={logos.dark_url} alt="" className={cn('hidden object-contain dark:block', className)} />
        </>
    );
}
