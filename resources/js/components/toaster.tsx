import { dismissToast, toast, useToasts } from '@/lib/toast';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Info, X } from 'lucide-react';
import { type ReactNode, useEffect, useRef } from 'react';

const ICONS = { success: CheckCircle2, error: AlertCircle, info: Info };

/** Renders toasts and turns server flash messages into them. */
export function ToastProvider({ children }: { children: ReactNode }) {
    const { flash } = usePage<SharedData>().props;
    const items = useToasts();
    const lastFlash = useRef<SharedData['flash']>(undefined);

    useEffect(() => {
        if (!flash || flash === lastFlash.current) {
            return;
        }
        lastFlash.current = flash;

        if (flash.success) toast(flash.success, 'success');
        if (flash.error) toast(flash.error, 'error');
        if (flash.info) toast(flash.info, 'info');
    }, [flash]);

    return (
        <>
            {children}
            <div
                role="region"
                aria-live="polite"
                aria-label="Notifications"
                className="pointer-events-none fixed inset-x-4 bottom-4 z-50 flex flex-col gap-2 sm:left-auto sm:w-full sm:max-w-sm"
            >
                {items.map((item) => {
                    const Icon = ICONS[item.variant];

                    return (
                        <div
                            key={item.id}
                            className="border-border bg-background text-foreground pointer-events-auto flex items-start gap-3 rounded-lg border p-3 text-sm shadow-lg"
                        >
                            <Icon className="text-muted-foreground mt-0.5 h-4 w-4 shrink-0" aria-hidden />
                            <p className="flex-1">{item.message}</p>
                            <button
                                type="button"
                                onClick={() => dismissToast(item.id)}
                                aria-label="Dismiss notification"
                                className="text-muted-foreground hover:bg-muted hover:text-foreground rounded p-0.5"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                    );
                })}
            </div>
        </>
    );
}
