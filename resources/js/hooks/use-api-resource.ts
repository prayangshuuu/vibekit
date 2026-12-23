import { apiRequest, ApiRequestError, type PageMeta } from '@/lib/api';
import { useCallback, useEffect, useRef, useState } from 'react';

interface ResourceState<T> {
    data: T | null;
    meta: PageMeta | null;
    error: ApiRequestError | null;
    loading: boolean;
}

export interface ApiResource<T> extends ResourceState<T> {
    reload: () => Promise<void>;
}

interface Options<T> {
    /** Refresh quietly while this returns true. Pass a stable function. */
    pollWhile?: (data: T) => boolean;
    pollInterval?: number;
}

const EMPTY = { data: null, meta: null, error: null };

/** Loads an API path and keeps loading, error and empty states apart. Pass null to load nothing. */
export function useApiResource<T>(path: string | null, { pollWhile, pollInterval = 3000 }: Options<T> = {}): ApiResource<T> {
    const [state, setState] = useState<ResourceState<T>>({ ...EMPTY, loading: path !== null });
    const requests = useRef({ latest: 0 });

    const load = useCallback(
        async (mode: 'replace' | 'refresh' | 'silent') => {
            // Only the newest request may write state, so a slow earlier response cannot overwrite it.
            const request = ++requests.current.latest;
            if (path === null) {
                setState({ ...EMPTY, loading: false });
                return;
            }

            if (mode === 'replace') {
                setState((previous) => ({ ...EMPTY, meta: previous.meta, loading: true }));
            } else if (mode === 'refresh') {
                setState((previous) => ({ ...previous, loading: true }));
            }

            try {
                const { data, meta } = await apiRequest<T>(path);
                if (request === requests.current.latest) {
                    setState({ data, meta, error: null, loading: false });
                }
            } catch (cause) {
                if (request === requests.current.latest) {
                    const error =
                        cause instanceof ApiRequestError ? cause : new ApiRequestError(0, 'unknown', 'Something went wrong. Please try again.');
                    setState((previous) => ({ ...previous, error, loading: false }));
                }
            }
        },
        [path],
    );

    useEffect(() => {
        const tracker = requests.current;
        void load('replace');
        return () => {
            tracker.latest++;
        };
    }, [load]);

    useEffect(() => {
        if (state.loading || state.error || state.data === null || !pollWhile?.(state.data)) {
            return;
        }
        const timer = setTimeout(() => void load('silent'), pollInterval);
        return () => clearTimeout(timer);
    }, [state, pollWhile, pollInterval, load]);

    const reload = useCallback(() => load('refresh'), [load]);

    return { ...state, reload };
}
