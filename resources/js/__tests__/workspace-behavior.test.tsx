import { SudoDialog } from '@/components/sudo-dialog';
import { ToastProvider } from '@/components/toaster';
import AiRunsPage from '@/pages/ai/index';
import TokensPage from '@/pages/developer/tokens';
import WebhooksPage from '@/pages/developer/webhooks';
import TicketsPage from '@/pages/tickets/index';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { type ReactNode } from 'react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
    router: { visit: vi.fn() },
    usePage: () => ({ url: '/', props: { auth: { user: { id: 1, role: 'user' } } } }),
}));
vi.mock('@/layouts/app-layout', () => ({ default: ({ children }: { children: ReactNode }) => <main>{children}</main> }));

type Handler = (init: RequestInit) => Response | Promise<Response>;

let routes: Record<string, Handler>;
const fetchMock = vi.fn((input: string, init: RequestInit = {}) => {
    const handler = routes[`${init.method ?? 'GET'} ${input}`];
    return handler ? Promise.resolve(handler(init)) : Promise.reject(new Error(`Unexpected request: ${init.method ?? 'GET'} ${input}`));
});

const ok = (data: unknown, meta?: unknown) => new Response(JSON.stringify({ data, meta }), { status: 200 });
const fail = (status: number, code: string, message = 'Failed.', details = {}) =>
    new Response(JSON.stringify({ error: { code, message, details } }), { status });

const token = { id: '3', name: 'CI token', abilities: ['profile:read'], expires_at: null, last_used_at: null };
const ticket = { id: '9', subject: 'Broken invoice', status: 'open', priority: 'normal', last_reply_at: null };

beforeEach(() => {
    routes = {};
    fetchMock.mockClear();
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

test('a failed load shows an error with a retry, not an empty list', async () => {
    routes['GET /api/v1/webhooks'] = () => fail(500, 'internal_error', 'An unexpected error occurred.');
    render(<WebhooksPage />);

    expect((await screen.findByRole('alert')).textContent).toContain('An unexpected error occurred.');
    expect(screen.queryByText('No webhook endpoints yet.')).toBeNull();

    routes['GET /api/v1/webhooks'] = () => ok([]);
    fireEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(await screen.findByText('No webhook endpoints yet.')).toBeTruthy();
    expect(screen.queryByRole('alert')).toBeNull();
});

test('a dropped connection is reported', async () => {
    vi.stubGlobal('fetch', () => Promise.reject(new TypeError('Failed to fetch')));
    render(<TicketsPage />);
    expect((await screen.findByRole('alert')).textContent).toContain('Could not reach the server');
});

test('tokens stay hidden until identity is confirmed, including a TOTP code', async () => {
    let confirmed = false;
    routes['GET /api/v1/me/tokens'] = () => (confirmed ? ok([token]) : fail(403, 'sudo_required'));
    routes['POST /sudo'] = (init) => {
        const body = JSON.parse(String(init.body)) as { password: string; code: string | null };
        if (body.code === null) {
            return new Response(JSON.stringify({ message: 'Invalid.', errors: { code: ['A valid authenticator code is required.'] } }), {
                status: 422,
            });
        }
        expect(body).toEqual({ password: 'secret', code: '123456' });
        confirmed = true;
        return new Response(null, { status: 204 });
    };
    render(
        <>
            <TokensPage />
            <SudoDialog />
        </>,
    );

    fireEvent.click(await screen.findByRole('button', { name: 'Confirm identity' }));
    expect(screen.queryByText('No API tokens yet.')).toBeNull();

    fireEvent.change(await screen.findByLabelText('Current password'), { target: { value: 'secret' } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirm' }));
    fireEvent.change(await screen.findByLabelText('Authenticator code'), { target: { value: '123456' } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirm' }));

    expect(await screen.findByText('CI token')).toBeTruthy();
});

test('an action that needs identity confirmation is retried without losing input', async () => {
    let confirmed = false;
    const bodies: string[] = [];
    routes['GET /api/v1/webhooks'] = () => ok([]);
    routes['POST /sudo'] = () => {
        confirmed = true;
        return new Response(null, { status: 204 });
    };
    routes['POST /api/v1/webhooks'] = (init) => {
        bodies.push(String(init.body));
        return confirmed ? ok({ signing_secret: 'whsec_new' }) : fail(403, 'sudo_required');
    };
    render(
        <>
            <WebhooksPage />
            <SudoDialog />
        </>,
    );

    fireEvent.change(screen.getByLabelText('URL'), { target: { value: 'https://hooks.example.com' } });
    fireEvent.click(screen.getByRole('button', { name: 'Create endpoint' }));
    fireEvent.change(await screen.findByLabelText('Current password'), { target: { value: 'secret' } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirm' }));

    expect(await screen.findByText('whsec_new')).toBeTruthy();
    expect(bodies).toHaveLength(2);
    expect(bodies[0]).toBe(bodies[1]);
});

test('cancelling identity confirmation keeps the form and does not retry', async () => {
    routes['GET /api/v1/webhooks'] = () => ok([]);
    routes['POST /api/v1/webhooks'] = () => fail(403, 'sudo_required');
    render(
        <>
            <WebhooksPage />
            <SudoDialog />
        </>,
    );
    fireEvent.change(screen.getByLabelText('URL'), { target: { value: 'https://hooks.example.com' } });
    fireEvent.click(screen.getByRole('button', { name: 'Create endpoint' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Cancel' }));

    expect((await screen.findByRole('alert')).textContent).toContain('Confirm your identity');
    expect((screen.getByLabelText('URL') as HTMLInputElement).value).toBe('https://hooks.example.com');
    expect(fetchMock.mock.calls.filter(([, init]) => init?.method === 'POST')).toHaveLength(1);
});

test('field errors from the API appear on the matching input', async () => {
    routes['GET /api/v1/webhooks'] = () => ok([]);
    routes['POST /api/v1/webhooks'] = () => fail(422, 'validation_failed', 'Check the highlighted fields.', { url: ['Webhook URL must use HTTPS.'] });
    render(<WebhooksPage />);

    const input = screen.getByLabelText('URL');
    fireEvent.change(input, { target: { value: 'https://hooks.example.com' } });
    fireEvent.click(screen.getByRole('button', { name: 'Create endpoint' }));

    const message = await screen.findByText('Webhook URL must use HTTPS.');
    expect(input.getAttribute('aria-invalid')).toBe('true');
    expect(input.getAttribute('aria-describedby')).toContain(message.id);
});

test('revoking a token needs confirmation', async () => {
    let revoked = false;
    routes['GET /api/v1/me/tokens'] = () => ok(revoked ? [] : [token]);
    routes['DELETE /api/v1/me/tokens/3'] = () => {
        revoked = true;
        return new Response(null, { status: 204 });
    };
    render(
        <ToastProvider>
            <TokensPage />
        </ToastProvider>,
    );

    fireEvent.click(await screen.findByRole('button', { name: 'Revoke CI token' }));
    expect(revoked).toBe(false);
    fireEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Revoke token' }));

    expect(await screen.findByText('No API tokens yet.')).toBeTruthy();
    expect(screen.getByText('Token "CI token" revoked.')).toBeTruthy();
});

test('lists longer than one page can be paged through', async () => {
    routes['GET /api/v1/tickets'] = () => ok([ticket], { current_page: 1, per_page: 20, total: 21 });
    routes['GET /api/v1/tickets?page=2'] = () => ok([{ ...ticket, id: '1', subject: 'Oldest' }], { current_page: 2, per_page: 20, total: 21 });
    render(<TicketsPage />);

    expect(await screen.findByText('Broken invoice')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));
    expect(await screen.findByText('Oldest')).toBeTruthy();
    expect(screen.getByText('Page 2 of 2')).toBeTruthy();
    expect((screen.getByRole('button', { name: 'Next' }) as HTMLButtonElement).disabled).toBe(true);
});

test('a ticket thread labels who wrote each message and reports a failed reply', async () => {
    routes['GET /api/v1/tickets'] = () => ok([ticket]);
    routes['GET /api/v1/tickets/9/messages'] = () =>
        ok([
            { id: '1', sender_id: '1', body: 'It fails.', created_at: null },
            { id: '2', sender_id: '5', body: 'Looking now.', created_at: null },
        ]);
    routes['POST /api/v1/tickets/9/messages'] = () => fail(409, 'ticket_closed', 'Closed tickets cannot receive new replies.');
    render(<TicketsPage />);

    fireEvent.click(await screen.findByRole('button', { name: /Broken invoice/ }));
    expect((await screen.findByText('It fails.')).parentElement?.textContent).toContain('You');
    expect(screen.getByText('Looking now.').parentElement?.textContent).toContain('Support');

    fireEvent.change(screen.getByLabelText('Your reply'), { target: { value: 'Thanks' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send reply' }));
    expect(await screen.findByText('Closed tickets cannot receive new replies.')).toBeTruthy();
    expect((screen.getByLabelText('Your reply') as HTMLTextAreaElement).value).toBe('Thanks');
});

test('active AI runs refresh until they finish', async () => {
    vi.useFakeTimers();
    let status = 'running';
    routes['GET /api/v1/ai/runs'] = () => ok([{ id: '7', model: 'gemini-test', status, cache_hit: false, result: null, error_code: null }]);
    render(<AiRunsPage prompts={[{ key: 'support.triage', name: 'Support triage' }]} />);
    await act(() => vi.advanceTimersByTimeAsync(0));
    expect(screen.getByText('Running')).toBeTruthy();

    status = 'succeeded';
    await act(() => vi.advanceTimersByTimeAsync(3000));
    expect(screen.getByText('Succeeded')).toBeTruthy();

    const calls = fetchMock.mock.calls.length;
    await act(() => vi.advanceTimersByTimeAsync(30_000));
    expect(fetchMock.mock.calls.length).toBe(calls);
});

test('resubmitting the same AI input reuses its idempotency key', async () => {
    const keys: (string | null)[] = [];
    routes['GET /api/v1/ai/runs'] = () => ok([]);
    routes['POST /api/v1/ai/runs'] = (init) => {
        keys.push(new Headers(init.headers).get('Idempotency-Key'));
        if (keys.length === 1) throw new TypeError('Failed to fetch');
        return ok({ id: '7' });
    };
    fetchMock.mockImplementation(async (input: string, init: RequestInit = {}) => routes[`${init.method ?? 'GET'} ${input}`](init));
    render(<AiRunsPage prompts={[{ key: 'support.triage', name: 'Support triage' }]} />);

    const input = screen.getByLabelText('Input');
    const submit = () => fireEvent.click(screen.getByRole('button', { name: 'Submit run' }));
    fireEvent.change(input, { target: { value: 'Hello' } });
    submit();
    await screen.findByRole('alert');
    submit();
    await waitFor(() => expect((input as HTMLTextAreaElement).value).toBe(''));
    fireEvent.change(input, { target: { value: 'Hello' } });
    submit();
    await waitFor(() => expect(keys).toHaveLength(3));

    expect(keys[0]).toBeTruthy();
    expect(keys[1]).toBe(keys[0]);
    expect(keys[2]).not.toBe(keys[0]);
});

test('an account with only a passkey confirms its identity with that passkey', async () => {
    const get = vi.fn(() =>
        Promise.resolve({
            id: 'AQI',
            rawId: new Uint8Array([1, 2]).buffer,
            type: 'public-key',
            response: {
                clientDataJSON: new Uint8Array([251, 255]).buffer,
                authenticatorData: new Uint8Array([3]).buffer,
                signature: new Uint8Array([4]).buffer,
                userHandle: null,
            },
        }),
    );
    vi.stubGlobal('PublicKeyCredential', class {});
    vi.stubGlobal('navigator', { credentials: { get } });
    let confirmed = false;
    let sent: { challenge_id: string; credential: string } | null = null;
    routes['GET /api/v1/me/tokens'] = () => (confirmed ? ok([token]) : fail(403, 'sudo_required'));
    routes['GET /sudo/methods'] = () => ok({ confirmed: false, password: false, passkey: true, totp: false });
    routes['POST /sudo/passkey/options'] = () => ok({ challenge_id: 'c-1', options: { challenge: '-_8', rpId: 'localhost' } });
    routes['POST /sudo/passkey/verify'] = (init) => {
        sent = JSON.parse(String(init.body));
        confirmed = true;
        return new Response(null, { status: 200 });
    };
    render(
        <>
            <TokensPage />
            <SudoDialog />
        </>,
    );

    fireEvent.click(await screen.findByRole('button', { name: 'Confirm identity' }));
    const dialog = await screen.findByRole('dialog');
    expect(within(dialog).queryByLabelText('Current password')).toBeNull();
    fireEvent.click(within(dialog).getByRole('button', { name: 'Confirm with passkey' }));

    expect(await screen.findByText('CI token')).toBeTruthy();
    const [request] = get.mock.calls[0] as unknown as [{ publicKey: { challenge: Uint8Array } }];
    expect([...request.publicKey.challenge]).toEqual([251, 255]);
    expect(sent!.challenge_id).toBe('c-1');
    expect(JSON.parse(sent!.credential).response.clientDataJSON).toBe('-_8');
});

test('an account with nothing to confirm with is offered a link to set a password', async () => {
    routes['GET /api/v1/me/tokens'] = () => fail(403, 'sudo_required');
    routes['GET /sudo/methods'] = () => ok({ confirmed: false, password: false, passkey: false, totp: false });
    routes['POST /sudo/password-link'] = () =>
        new Response(JSON.stringify({ message: 'x', errors: { email: ['Please wait a minute.'] } }), { status: 422 });
    render(
        <>
            <TokensPage />
            <SudoDialog />
        </>,
    );

    fireEvent.click(await screen.findByRole('button', { name: 'Confirm identity' }));
    const dialog = await screen.findByRole('dialog', { name: 'Set a password first' });
    fireEvent.click(within(dialog).getByRole('button', { name: 'Email me a link' }));
    expect(await within(dialog).findByRole('alert')).toBeTruthy();
});
