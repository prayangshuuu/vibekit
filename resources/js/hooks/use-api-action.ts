import { ApiRequestError } from '@/lib/api';
import { requestSudo } from '@/lib/sudo';
import { useCallback, useRef, useState } from 'react';

export type ActionResult<T> = { ok: true; data: T } | { ok: false };

/**
 * Runs one mutation at a time and tracks its pending and error state. If the API asks for
 * identity confirmation, the dialog opens and the same action is then retried.
 */
export function useApiAction() {
    const [pending, setPending] = useState<string | null>(null);
    const [error, setError] = useState<ApiRequestError | null>(null);
    const busy = useRef(false);

    const run = useCallback(async <T>(key: string, action: () => Promise<T>): Promise<ActionResult<T>> => {
        if (busy.current) {
            return { ok: false };
        }
        busy.current = true;
        setPending(key);
        setError(null);

        try {
            try {
                return { ok: true, data: await action() };
            } catch (cause) {
                if (cause instanceof ApiRequestError && cause.code === 'sudo_required' && (await requestSudo())) {
                    return { ok: true, data: await action() };
                }
                throw cause;
            }
        } catch (cause) {
            setError(cause instanceof ApiRequestError ? cause : new ApiRequestError(0, 'unknown', 'Something went wrong. Please try again.'));
            return { ok: false };
        } finally {
            busy.current = false;
            setPending(null);
        }
    }, []);

    return { run, pending, error };
}
