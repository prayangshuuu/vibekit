import { DateTime } from '@/components/date-time';
import { ErrorNotice } from '@/components/error-notice';
import { ResourceView } from '@/components/resource-view';
import { Button } from '@/components/ui/button';
import { useApiAction } from '@/hooks/use-api-action';
import { useApiResource } from '@/hooks/use-api-resource';
import { apiRequest, type PageMeta } from '@/lib/api';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface NotificationItem {
    id: string;
    title: string;
    body: string;
    read_at: string | null;
    created_at: string | null;
}

const NOTIFICATIONS_PATH = '/api/v1/notifications';

export function NotificationBell() {
    const { impersonation } = usePage<SharedData>().props;
    const [open, setOpen] = useState(false);
    // The API is off during impersonation, so do not offer a panel that can only fail.
    const notifications = useApiResource<NotificationItem[]>(impersonation?.active ? null : NOTIFICATIONS_PATH);
    const { run, pending, error } = useApiAction();
    const containerRef = useRef<HTMLDivElement>(null);
    const buttonRef = useRef<HTMLButtonElement>(null);
    const unread = (notifications.meta as (PageMeta & { unread_count?: number }) | null)?.unread_count ?? 0;

    useEffect(() => {
        if (!open) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setOpen(false);
                buttonRef.current?.focus();
            }
        };

        const onPointerDown = (event: MouseEvent) => {
            if (containerRef.current && !containerRef.current.contains(event.target as Node)) {
                setOpen(false);
            }
        };

        document.addEventListener('keydown', onKeyDown);
        document.addEventListener('mousedown', onPointerDown);

        return () => {
            document.removeEventListener('keydown', onKeyDown);
            document.removeEventListener('mousedown', onPointerDown);
        };
    }, [open]);

    if (impersonation?.active) {
        return null;
    }

    function toggle() {
        setOpen(!open);
        if (!open) {
            void notifications.reload();
        }
    }

    async function markAllRead() {
        const result = await run('read-all', () => apiRequest(`${NOTIFICATIONS_PATH}/read-all`, { method: 'POST' }));
        if (result.ok) {
            await notifications.reload();
        }
    }

    return (
        <div ref={containerRef} className="relative">
            <Button
                ref={buttonRef}
                type="button"
                variant="ghost"
                size="icon"
                aria-label={unread > 0 ? `Notifications, ${unread} unread` : 'Notifications'}
                aria-expanded={open}
                onClick={toggle}
            >
                <Bell className="h-4 w-4" />
                {unread > 0 && (
                    <span className="bg-primary text-primary-foreground absolute -top-1 -right-1 rounded-full px-1.5 text-[10px] font-medium">
                        {unread > 99 ? '99+' : unread}
                    </span>
                )}
            </Button>

            {open && (
                <section
                    aria-label="Notifications"
                    className="bg-popover text-popover-foreground absolute right-0 z-50 mt-2 w-80 max-w-[calc(100vw-2rem)] rounded-lg border p-3 shadow-lg"
                >
                    <div className="mb-2 flex items-center justify-between">
                        <h2 className="text-sm font-semibold">Notifications</h2>
                        {unread > 0 && (
                            <button
                                type="button"
                                className="text-muted-foreground text-xs hover:underline disabled:opacity-50"
                                disabled={pending !== null}
                                onClick={() => void markAllRead()}
                            >
                                Mark all read
                            </button>
                        )}
                    </div>
                    <ErrorNotice error={error} />
                    <ResourceView resource={notifications} empty="No notifications yet.">
                        {(items) => (
                            <ul tabIndex={0} aria-label="Notification list" className="max-h-80 space-y-2 overflow-y-auto">
                                {items.map((item) => (
                                    <li key={item.id} className={cn('rounded border p-2 text-xs', !item.read_at && 'bg-accent')}>
                                        <p className="font-medium">
                                            {!item.read_at && <span className="sr-only">Unread: </span>}
                                            {item.title}
                                        </p>
                                        <p className="text-muted-foreground mt-0.5">{item.body}</p>
                                        <p className="text-muted-foreground mt-1">
                                            <DateTime value={item.created_at} fallback="" />
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </ResourceView>
                </section>
            )}
        </div>
    );
}
