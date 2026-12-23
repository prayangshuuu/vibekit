import Dashboard from '@/pages/dashboard';
import WebhooksPage from '@/pages/developer/webhooks';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { type ReactNode } from 'react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';

const page = vi.hoisted(() => ({ modules: {} as Record<string, boolean> }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
    router: { visit: vi.fn() },
    usePage: () => ({
        url: '/',
        props: {
            auth: { user: { id: 1, name: 'Ada', email: 'ada@example.com', role: 'user' } },
            branding: { name: 'vibekit' },
            modules: page.modules,
        },
    }),
}));
vi.mock('@/layouts/app-layout', () => ({ default: ({ children }: { children: ReactNode }) => <main>{children}</main> }));

const json = (data: unknown, meta?: unknown) => new Response(JSON.stringify({ data, meta }), { status: 200 });
let routes: Record<string, () => Response>;
const fetchMock = vi.fn((input: string, init: RequestInit = {}) => {
    const handler = routes[`${init.method ?? 'GET'} ${input}`];
    return handler ? Promise.resolve(handler()) : Promise.reject(new Error(`Unexpected request: ${init.method ?? 'GET'} ${input}`));
});
const sent = (method: string, path: string) => fetchMock.mock.calls.filter(([url, init]) => url === path && init?.method === method);

beforeEach(() => {
    page.modules = {};
    routes = {};
    fetchMock.mockClear();
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

test('the dashboard links to each item, and says when a list failed instead of calling it empty', async () => {
    routes = {
        'GET /api/v1/tickets?per_page=4': () => json([{ id: '9', subject: 'Broken invoice', status: 'open', priority: 'normal' }], { total: 41 }),
        'GET /api/v1/ai/runs?per_page=4': () => new Response('{}', { status: 500 }),
        'GET /api/v1/me/tokens': () => json([{ id: '1' }, { id: '2' }]),
        'GET /api/v1/webhooks': () => json([]),
    };
    render(<Dashboard />);

    expect((await screen.findByText('Broken invoice')).closest('a')?.getAttribute('href')).toBe('/tickets?ticket=9');
    expect(screen.getByText('41')).toBeTruthy();
    expect(screen.getByText('—')).toBeTruthy();
    expect(screen.getByRole('heading', { level: 1 }).textContent).toBe('Welcome back, Ada');

    expect(screen.queryByText('No AI runs yet.')).toBeNull();
    const run = { id: '5', model: 'gemini-2.5-flash', status: 'succeeded', input_tokens: 120, output_tokens: 30, cache_hit: false };
    routes['GET /api/v1/ai/runs?per_page=4'] = () => json([run], { total: 1 });
    fireEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect((await screen.findByText(/150 tokens/)).closest('a')?.getAttribute('href')).toBe('/ai?run=5');
});

test('the dashboard neither shows nor requests modules that are off', async () => {
    page.modules = { tickets: false, ai: false };
    routes = { 'GET /api/v1/me/tokens': () => json([]), 'GET /api/v1/webhooks': () => json([]) };
    render(<Dashboard />);

    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(2));
    expect(screen.queryByText('New Ticket')).toBeNull();
    expect(screen.queryByText('AI Workspace')).toBeNull();
});

const endpoint = {
    id: '3',
    url: 'https://hooks.example.com/hook',
    subscribed_events: ['ticket.created'],
    enabled: true,
    created_at: '2026-01-01T00:00:00+00:00',
};

test('an endpoint can be paused, and its secret rotated', async () => {
    let enabled = true;
    routes = {
        'GET /api/v1/webhooks': () => json([{ ...endpoint, enabled }]),
        'PATCH /api/v1/webhooks/3': () => {
            enabled = false;
            return json({ ...endpoint, enabled });
        },
        'POST /api/v1/webhooks/3/rotate-secret': () => json({ id: '3', signing_secret: 'whsec_new' }),
    };
    render(<WebhooksPage />);

    fireEvent.click(await screen.findByRole('button', { name: 'Pause' }));
    expect(await screen.findByRole('button', { name: 'Resume' })).toBeTruthy();
    expect(sent('PATCH', '/api/v1/webhooks/3')[0][1]?.body).toBe(JSON.stringify({ enabled: false }));

    fireEvent.click(screen.getByRole('button', { name: 'Rotate secret' }));
    fireEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: /Rotate/ }));
    expect(await screen.findByText('whsec_new')).toBeTruthy();
});

test('an endpoint is deleted only after confirmation', async () => {
    let items = [endpoint];
    routes = {
        'GET /api/v1/webhooks': () => json(items),
        'DELETE /api/v1/webhooks/3': () => {
            items = [];
            return new Response(null, { status: 204 });
        },
    };
    render(<WebhooksPage />);

    fireEvent.click(await screen.findByRole('button', { name: 'Delete' }));
    expect(sent('DELETE', '/api/v1/webhooks/3')).toHaveLength(0);
    fireEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: /Delete/ }));
    expect(await screen.findByText('No webhook endpoints yet.')).toBeTruthy();
});

test('only failed deliveries can be retried', async () => {
    let status = 'failed';
    const list = '/api/v1/webhooks/3/deliveries';
    routes = {
        'GET /api/v1/webhooks': () => json([endpoint]),
        [`GET ${list}`]: () => json([{ id: '8', event: 'ticket.created', status, attempt_count: 5, created_at: null }]),
        [`GET ${list}?page=1`]: () => json([{ id: '8', event: 'ticket.created', status, attempt_count: 5, created_at: null }]),
        [`POST ${list}/8/retry`]: () => {
            status = 'succeeded';
            return new Response(JSON.stringify({ data: {} }), { status: 202 });
        },
    };
    render(<WebhooksPage />);

    fireEvent.click(await screen.findByRole('button', { name: 'Deliveries' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Retry' }));
    await waitFor(() => expect(screen.queryByRole('button', { name: /Retry/ })).toBeNull());
    expect(sent('POST', `${list}/8/retry`)).toHaveLength(1);
});
