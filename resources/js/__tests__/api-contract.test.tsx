import AiRunsPage from '@/pages/ai/index';
import TokensPage from '@/pages/developer/tokens';
import WebhooksPage from '@/pages/developer/webhooks';
import ReferralsPage from '@/pages/referrals/index';
import AccountSecurityPage from '@/pages/security/account';
import PasswordPage from '@/pages/settings/password';
import ProfilePage from '@/pages/settings/profile';
import TicketsPage from '@/pages/tickets/index';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { type ReactNode } from 'react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import contracts from '../../../tests/contracts/ui-api.json';

const { visit } = vi.hoisted(() => ({ visit: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
    router: { visit, reload: vi.fn() },
    usePage: () => ({ url: '/', props: { auth: { user: { id: 1, name: 'Ada', email: 'ada@example.com', role: 'user' } } } }),
}));
vi.mock('@/layouts/app-layout', () => ({ default: ({ children }: { children: ReactNode }) => <main>{children}</main> }));
vi.mock('@/layouts/settings/layout', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));

interface Contract {
    method: string;
    path: string;
    request: unknown;
    status: number;
    response: unknown;
}

const fetchMock = vi.fn<(input: string, init?: RequestInit) => Promise<Response>>();

beforeEach(() => {
    visit.mockReset();
    fetchMock.mockReset();
    fetchMock.mockImplementation(async (input, init) => {
        const method = init?.method ?? 'GET';
        const match = (Object.values(contracts) as Contract[]).find((c) => c.path === input && c.method === method);
        if (match?.status === 204) {
            return new Response(null, { status: 204 });
        }
        return new Response(JSON.stringify({ data: match?.response ?? [] }), { status: match?.status ?? 200 });
    });
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

async function sentBody(contract: Contract): Promise<Record<string, unknown>> {
    return waitFor(() => {
        const call = fetchMock.mock.calls.find(([url, init]) => url === contract.path && init?.method === contract.method);
        expect(call).toBeDefined();
        return JSON.parse(String(call?.[1]?.body)) as Record<string, unknown>;
    });
}

function fill(label: string | RegExp, value: string) {
    fireEvent.change(screen.getByLabelText(label), { target: { value } });
}

function submitFormOf(label: string | RegExp) {
    const form = screen.getByLabelText(label).closest('form');
    if (!form) throw new Error('form not found');
    fireEvent.submit(form);
}

test('AI page submits the payload the API accepts', async () => {
    render(<AiRunsPage prompts={[{ key: contracts.ai_run_create.request.prompt_key, name: 'Support triage' }]} />);
    fill('Prompt', contracts.ai_run_create.request.prompt_key);
    fill('Input', contracts.ai_run_create.request.input);
    submitFormOf('Input');
    expect(await sentBody(contracts.ai_run_create)).toEqual(contracts.ai_run_create.request);
});

test('token page sends an expiry date and reveals the new token', async () => {
    const { container } = render(<TokensPage />);
    const name = container.querySelector('form input');
    if (!name) throw new Error('name input not found');
    fireEvent.change(name, { target: { value: contracts.token_create.request.name } });
    fireEvent.submit(name.closest('form') as HTMLFormElement);

    const body = await sentBody(contracts.token_create);
    expect(body).toEqual({ ...contracts.token_create.request, expires_at: expect.any(String) });
    expect(Date.parse(String(body.expires_at))).toBeGreaterThan(Date.now());
    expect(await screen.findByText(contracts.token_create.response.token)).toBeTruthy();
});

test('account page confirms deletion and leaves the revoked session', async () => {
    render(<AccountSecurityPage />);
    fireEvent.click(screen.getByRole('button', { name: 'Request Account Deletion' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Confirm Deletion' }));
    expect(await sentBody(contracts.account_deletion)).toEqual(contracts.account_deletion.request);
    await waitFor(() => expect(visit).toHaveBeenCalledWith('/login'));
});

test('account page shows session and sign-in details and protects the current session', async () => {
    render(<AccountSecurityPage />);
    expect(await screen.findByText('203.0.113.7')).toBeTruthy();
    expect(screen.getByText(/203\.0\.113\.9/)).toBeTruthy();
    expect(screen.getByText('Current')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Revoke' })).toBeNull();
});

test('webhook page submits the payload the API accepts and reveals the secret', async () => {
    const { container } = render(<WebhooksPage />);
    const url = container.querySelector('form input');
    if (!url) throw new Error('url input not found');
    fireEvent.change(url, { target: { value: contracts.webhook_create.request.url } });
    fireEvent.submit(url.closest('form') as HTMLFormElement);
    const body = await sentBody(contracts.webhook_create);
    expect(Object.keys(body).sort()).toEqual(Object.keys(contracts.webhook_create.request).sort());
    expect(await screen.findByText(contracts.webhook_create.response.signing_secret)).toBeTruthy();
});

test('ticket page submits the payload the API accepts', async () => {
    const { container } = render(<TicketsPage />);
    const form = container.querySelector('form');
    const subject = form?.querySelector('input');
    const message = form?.querySelector('textarea');
    if (!form || !subject || !message) throw new Error('ticket form not found');
    fireEvent.change(subject, { target: { value: contracts.ticket_create.request.subject } });
    fireEvent.change(message, { target: { value: contracts.ticket_create.request.body } });
    fireEvent.submit(form);
    expect(await sentBody(contracts.ticket_create)).toEqual(contracts.ticket_create.request);
});

test('referral page shows the link and counters returned by the API', async () => {
    const { container } = render(<ReferralsPage />);
    expect(await screen.findByText(contracts.referral_summary.response.url)).toBeTruthy();
    expect(container.textContent).toMatch(/Clicks:\s*12/);
    expect(container.textContent).toMatch(/Sign-ups:\s*4/);
});

test('profile page submits the name and email payloads the API accepts', async () => {
    render(<ProfilePage />);
    fill('Full name', contracts.profile_update.request.name);
    submitFormOf('Full name');
    expect(await sentBody(contracts.profile_update)).toEqual(contracts.profile_update.request);

    fill('New email address', contracts.email_change_start.request.email);
    submitFormOf('New email address');
    expect(await sentBody(contracts.email_change_start)).toEqual(contracts.email_change_start.request);
    expect(await screen.findByLabelText('6-digit code')).toBeTruthy();
});

test('password page submits the payload the API accepts', async () => {
    render(<PasswordPage />);
    fill('New password', contracts.password_change.request.password);
    fill('Confirm new password', contracts.password_change.request.password_confirmation);
    submitFormOf('New password');
    expect(await sentBody(contracts.password_change)).toEqual(contracts.password_change.request);
});
