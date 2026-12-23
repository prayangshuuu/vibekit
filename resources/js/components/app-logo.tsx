import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import AppLogoIcon from './app-logo-icon';
import { BrandLogo } from './brand-logo';

export default function AppLogo() {
    const { branding, name } = usePage<SharedData>().props;
    const label = branding?.name || name || 'vibekit';

    return (
        <>
            <BrandLogo
                className="size-8 shrink-0"
                fallback={
                    <div className="bg-sidebar-primary text-sidebar-primary-foreground flex aspect-square size-8 items-center justify-center rounded-md">
                        <AppLogoIcon className="size-5 fill-current text-white dark:text-black" />
                    </div>
                }
            />
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-none font-semibold">{label}</span>
            </div>
        </>
    );
}
