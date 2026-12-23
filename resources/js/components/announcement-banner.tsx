import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

import { cn } from '@/lib/utils';

export function AnnouncementBanner() {
    const announcement = usePage<SharedData>().props.branding?.announcement;

    if (!announcement) {
        return null;
    }

    return (
        <div
            role="region"
            aria-label="Announcement"
            className={cn(
                'border-b px-4 py-2 text-center text-xs font-medium break-words',
                announcement.level === 'warning'
                    ? 'border-amber-300 bg-amber-100 text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100'
                    : 'border-border bg-muted/60',
            )}
        >
            {announcement.message}
        </div>
    );
}
