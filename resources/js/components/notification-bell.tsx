import { Button } from '@/components/ui/button';
import { apiFetch } from '@/lib/api';
import { Bell } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

interface NotificationItem {
    id: string;
    title: string;
    body: string;
    read_at: string | null;
}

export function NotificationBell() {
    const [open, setOpen] = useState(false);
    const [items, setItems] = useState<NotificationItem[]>([]);
    const [unread, setUnread] = useState(0);
    const containerRef = useRef<HTMLDivElement>(null);

    const load = useCallback(async () => {
        const res = await apiFetch('/api/v1/notifications');
        if (res.ok) {
            const json = (await res.json()) as { data: NotificationItem[]; meta: { unread_count: number } };
            setItems(json.data);
            setUnread(json.meta.unread_count);
        }
    }, []);

    useEffect(() => {
        void load();
    }, [load]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setOpen(false);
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

    async function toggle() {
        const next = !open;
        setOpen(next);
        if (next) {
            await load();
        }
    }

    async function markAllRead() {
        await apiFetch('/api/v1/notifications/read-all', { method: 'POST' });
        await load();
    }

    return (
        <div ref={containerRef} className="relative">
            <Button type="button" variant="ghost" size="icon" aria-label="Notifications" onClick={toggle}>
                <Bell className="h-4 w-4" />
                {unread > 0 && (
                    <span className="bg-primary text-primary-foreground absolute -top-1 -right-1 rounded-full px-1.5 text-[10px] font-medium">
                        {unread}
                    </span>
                )}
            </Button>

            {open && (
                <div className="bg-popover text-popover-foreground absolute right-0 z-50 mt-2 w-80 rounded-lg border p-3 shadow-lg">
                    <div className="mb-2 flex items-center justify-between">
                        <span className="text-sm font-semibold">Notifications</span>
                        <button type="button" className="text-muted-foreground text-xs hover:underline" onClick={markAllRead}>
                            Mark all read
                        </button>
                    </div>
                    {items.length === 0 ? (
                        <p className="text-muted-foreground py-4 text-center text-xs">No notifications yet.</p>
                    ) : (
                        <ul className="max-h-64 space-y-2 overflow-y-auto">
                            {items.map((item) => (
                                <li key={item.id} className="rounded border p-2 text-xs">
                                    <div className="font-medium">{item.title}</div>
                                    <div className="text-muted-foreground mt-0.5">{item.body}</div>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}
