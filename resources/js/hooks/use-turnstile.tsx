import { useCallback, useEffect, useRef, useState } from 'react';

import InputError from '@/components/input-error';
import { useAppearance } from '@/hooks/use-appearance';

const FIELD = 'cf-turnstile-response';
const SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

type TurnstileApi = {
    render: (element: HTMLElement, options: Record<string, unknown>) => string;
    remove: (id: string) => void;
};

declare global {
    interface Window {
        turnstile?: TurnstileApi;
    }
}

let loading: Promise<TurnstileApi> | null = null;

function loadTurnstile(): Promise<TurnstileApi> {
    if (window.turnstile) {
        return Promise.resolve(window.turnstile);
    }

    loading ??= new Promise<TurnstileApi>((resolve, reject) => {
        const script = document.createElement('script');
        const fail = () => {
            loading = null;
            script.remove();
            reject(new Error('Turnstile did not load'));
        };
        script.src = SCRIPT_URL;
        script.async = true;
        script.onload = () => (window.turnstile ? resolve(window.turnstile) : fail());
        script.onerror = fail;
        document.head.append(script);
    });

    return loading;
}

function TurnstileWidget({ siteKey, action, onToken }: { siteKey: string; action: string; onToken: (token: string) => void }) {
    const box = useRef<HTMLDivElement>(null);
    const [failed, setFailed] = useState(false);
    const { isDark } = useAppearance();

    useEffect(() => {
        let id: string | null = null;
        let gone = false;

        loadTurnstile()
            .then((api) => {
                if (gone || !box.current) {
                    return;
                }
                id = api.render(box.current, {
                    sitekey: siteKey,
                    action,
                    theme: isDark ? 'dark' : 'light',
                    size: 'flexible',
                    'response-field': false,
                    callback: (token: string) => {
                        setFailed(false);
                        onToken(token);
                    },
                    'expired-callback': () => onToken(''),
                    'error-callback': () => {
                        onToken('');
                        setFailed(true);
                    },
                });
            })
            .catch(() => !gone && setFailed(true));

        return () => {
            gone = true;
            onToken('');
            if (id !== null) {
                window.turnstile?.remove(id);
            }
        };
    }, [siteKey, action, isDark, onToken]);

    return (
        <>
            <div ref={box} />
            {failed && (
                <p role="alert" className="text-destructive text-sm">
                    The human check could not run. Turn off any content blocker for this page, then reload it.
                </p>
            )}
        </>
    );
}

/** Cloudflare's human check. With no site key it does nothing, so forms can always include it. */
export function useTurnstile(siteKey: string | null, action: 'login' | 'register' | 'otp') {
    const [token, setToken] = useState('');
    const [round, setRound] = useState(0);

    // A token works once, so every submit needs a new widget.
    const reset = useCallback(() => {
        setToken('');
        setRound((current) => current + 1);
    }, []);

    return {
        ready: siteKey === null || token !== '',
        reset,
        addToken: <T extends object>(data: T): T => (siteKey === null ? data : { ...data, [FIELD]: token }),
        widget: (errors: object) =>
            siteKey === null ? null : (
                <div className="grid gap-2">
                    <TurnstileWidget key={round} siteKey={siteKey} action={action} onToken={setToken} />
                    <InputError message={(errors as Record<string, string | undefined>)[FIELD]} />
                </div>
            ),
    };
}
