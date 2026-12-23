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
                announcement.level === 'warning' ? 'border-warning/30 bg-warning/10 text-warning' : 'border-border bg-muted/60',
            )}
        >
            {announcement.message}
        </div>
    );
}
