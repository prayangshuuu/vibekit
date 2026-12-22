import { SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Info, X } from 'lucide-react';
import { createContext, ReactNode, useCallback, useContext, useEffect, useRef, useState } from 'react';

export type ToastVariant = 'success' | 'error' | 'info';

export interface ToastItem {
    id: string;
    message: string;
    variant: ToastVariant;
}

interface ToastContextValue {
    toast: (message: string, variant?: ToastVariant) => void;
    dismiss: (id: string) => void;
}

const ToastContext = createContext<ToastContextValue | null>(null);

export function useToast(): ToastContextValue {
    const ctx = useContext(ToastContext);
    if (!ctx) {
        return {
            toast: () => {},
            dismiss: () => {},
        };
    }

    return ctx;
}

export function ToastProvider({ children }: { children: ReactNode }) {
    const { flash } = usePage<SharedData>().props;
    const [items, setItems] = useState<ToastItem[]>([]);
    const lastFlashRef = useRef<string>('');

    const dismiss = useCallback((id: string) => {
        setItems((prev) => prev.filter((item) => item.id !== id));
    }, []);

    const toast = useCallback(
        (message: string, variant: ToastVariant = 'info') => {
            const id = `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
            setItems((prev) => [...prev, { id, message, variant }]);
            window.setTimeout(() => dismiss(id), 5000);
        },
        [dismiss],
    );

    useEffect(() => {
        if (!flash) {
            return;
        }
        const key = JSON.stringify(flash);
        if (key === lastFlashRef.current) {
            return;
        }
        lastFlashRef.current = key;

        if (flash.success) {
            toast(flash.success, 'success');
        }
        if (flash.error) {
            toast(flash.error, 'error');
        }
        if (flash.info) {
            toast(flash.info, 'info');
        }
    }, [flash, toast]);

    return (
        <ToastContext.Provider value={{ toast, dismiss }}>
            {children}
            <div
                aria-live="polite"
                aria-label="Notifications"
                className="pointer-events-none fixed right-4 bottom-4 z-50 flex w-full max-w-sm flex-col gap-2"
            >
                {items.map((item) => {
                    const Icon = item.variant === 'success' ? CheckCircle2 : item.variant === 'error' ? AlertCircle : Info;

                    return (
                        <div
                            key={item.id}
                            role="status"
                            className="border-border bg-background text-foreground pointer-events-auto flex items-start gap-3 rounded-lg border p-3 text-sm shadow-lg"
                        >
                            <Icon className="text-muted-foreground mt-0.5 h-4 w-4 shrink-0" />
                            <p className="flex-1">{item.message}</p>
                            <button
                                type="button"
                                onClick={() => dismiss(item.id)}
                                aria-label="Dismiss notification"
                                className="text-muted-foreground hover:bg-muted hover:text-foreground rounded p-0.5"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                    );
                })}
            </div>
        </ToastContext.Provider>
    );
}
