export interface PageMeta {
    current_page: number;
    per_page: number;
    total: number;
}

export interface ApiEnvelope<T, M = PageMeta> {
    data: T;
    meta: M | null;
}

export interface ApiRequestOptions {
    method?: 'GET' | 'POST' | 'PATCH' | 'DELETE';
    body?: unknown;
    headers?: Record<string, string>;
}

/** A failed request, carrying the API's error code, message and per-field messages. */
export class ApiRequestError extends Error {
    constructor(
        readonly status: number,
        readonly code: string,
        message: string,
        readonly details: Record<string, string[]> = {},
    ) {
        super(message);
        this.name = 'ApiRequestError';
    }

    /** First message for a field, including nested keys such as `abilities.0`. */
    field(name: string): string | undefined {
        const key = Object.keys(this.details).find((candidate) => candidate === name || candidate.startsWith(`${name}.`));
        return key === undefined ? undefined : this.details[key]?.[0];
    }
}

const FALLBACK_MESSAGE = 'Something went wrong. Please try again.';

function readCookie(name: string): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const prefix = `${encodeURIComponent(name)}=`;
    for (const part of document.cookie.split('; ')) {
        if (part.startsWith(prefix)) {
            return decodeURIComponent(part.slice(prefix.length));
        }
    }

    return null;
}

export async function apiFetch(input: string, init: RequestInit = {}): Promise<Response> {
    const headers = new Headers(init.headers);
    if (!headers.has('Accept')) {
        headers.set('Accept', 'application/json');
    }

    const method = (init.method ?? 'GET').toUpperCase();
    if (!['GET', 'HEAD', 'OPTIONS'].includes(method) && !headers.has('X-XSRF-TOKEN')) {
        const xsrf = readCookie('XSRF-TOKEN');
        if (xsrf) {
            headers.set('X-XSRF-TOKEN', xsrf);
        }
    }

    try {
        return await fetch(input, { ...init, credentials: 'include', headers });
    } catch {
        throw new ApiRequestError(0, 'network_error', 'Could not reach the server. Check your connection and try again.');
    }
}

/** Reads both the v1 error envelope and Laravel's default `{ message, errors }` shape. */
export async function toApiError(response: Response): Promise<ApiRequestError> {
    const body = (await response.json().catch(() => null)) as {
        error?: { code?: string; message?: string; details?: Record<string, string[]> };
        message?: string;
        errors?: Record<string, string[]>;
    } | null;

    const code = body?.error?.code ?? (body?.errors ? 'validation_failed' : 'request_failed');
    const message = code === 'sudo_required' ? 'Confirm your identity to continue.' : body?.error?.message || body?.message || FALLBACK_MESSAGE;

    return new ApiRequestError(response.status, code, message, body?.error?.details ?? body?.errors ?? {});
}

/** Sends a JSON request and returns the parsed envelope. Every failure is an ApiRequestError. */
export async function apiRequest<T, M = PageMeta>(path: string, options: ApiRequestOptions = {}): Promise<ApiEnvelope<T, M>> {
    const { method = 'GET', body, headers } = options;
    const response = await apiFetch(path, {
        method,
        headers: { ...(body === undefined ? {} : { 'Content-Type': 'application/json' }), ...headers },
        ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });

    if (!response.ok) {
        throw await toApiError(response);
    }

    if (response.status === 204) {
        return { data: null as T, meta: null };
    }

    const json = (await response.json().catch(() => null)) as { data: T; meta?: M } | null;
    if (json === null) {
        throw new ApiRequestError(response.status, 'invalid_response', FALLBACK_MESSAGE);
    }

    return { data: json.data, meta: json.meta ?? null };
}

/** For web routes that answer success with a redirect meant for full-page visits, which must not be followed. */
export async function apiSubmit(path: string, method: 'POST' | 'DELETE', body?: unknown): Promise<void> {
    const response = await apiFetch(path, {
        method,
        redirect: 'manual',
        ...(body === undefined ? {} : { headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }),
    });

    if (!response.ok && response.type !== 'opaqueredirect') {
        throw await toApiError(response);
    }
}

/** Downloads a file through fetch, so an API error is shown in the page and not as raw JSON. */
export async function apiDownload(path: string, filename: string): Promise<void> {
    const response = await apiFetch(path);
    if (!response.ok) {
        throw await toApiError(response);
    }

    const url = URL.createObjectURL(await response.blob());
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.append(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}
