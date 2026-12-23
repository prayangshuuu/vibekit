import ForgotPassword from '@/pages/auth/forgot-password';
import Login from '@/pages/auth/login';
import Register from '@/pages/auth/register';
import ResetPassword from '@/pages/auth/reset-password';
import Sudo from '@/pages/auth/sudo';
import TwoFactorChallenge from '@/pages/auth/two-factor-challenge';
import VerifyEmail from '@/pages/auth/verify-email';
import FaqIndex from '@/pages/faq/index';
import LegalAccept from '@/pages/legal/accept';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { type ReactNode, useRef, useState } from 'react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';

const inertia = vi.hoisted(() => ({
    post: vi.fn(),
    routerPost: vi.fn(),
    routerGet: vi.fn(),
    formErrors: {} as Record<string, string>,
    pageErrors: {} as Record<string, string>,
    modules: {} as Record<string, boolean>,
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
    router: { post: inertia.routerPost, get: inertia.routerGet },
    usePage: () => ({ url: '/', props: { auth: { user: null }, errors: inertia.pageErrors, modules: inertia.modules } }),
    // Mirrors the real hook: reset() restores the initial values of the named fields.
    useForm: (initial: Record<string, unknown>) => {
        const [data, setAll] = useState(initial);
        const transform = useRef((value: Record<string, unknown>) => value);
        return {
            data,
            errors: inertia.formErrors,
            processing: false,
            reset: (...fields: string[]) => setAll((now) => ({ ...now, ...Object.fromEntries(fields.map((field) => [field, initial[field]])) })),
            setData: (key: string | Record<string, unknown>, value?: unknown) =>
                setAll((now) => (typeof key === 'string' ? { ...now, [key]: value } : key)),
            transform: (callback: (value: Record<string, unknown>) => Record<string, unknown>) => (transform.current = callback),
            post: (url: string, options?: { onFinish?: () => void }) => {
                inertia.post(url, transform.current(data));
                options?.onFinish?.();
            },
        };
    },
}));
vi.mock('@/layouts/auth-layout', () => ({
    default: ({ title, children }: { title: string; children: ReactNode }) => (
        <main>
            <h1>{title}</h1>
            {children}
        </main>
    ),
}));
vi.mock('@/layouts/public-shell-layout', () => ({ default: ({ children }: { children: ReactNode }) => <main>{children}</main> }));

beforeEach(() => {
    vi.clearAllMocks();
    inertia.formErrors = {};
    inertia.pageErrors = {};
    inertia.modules = {};
    vi.stubGlobal('route', (name: string) => `/${name}`);
    // The checkbox measures itself, which jsdom cannot do.
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const type = (label: string, value: string) => fireEvent.change(screen.getByLabelText(label), { target: { value } });
const click = (name: string) => fireEvent.click(screen.getByRole('button', { name }));
const valueOf = (label: string) => (screen.getByLabelText(label) as HTMLInputElement).value;

test('login sends the credentials and then clears only the password', () => {
    render(<Login canResetPassword />);
    type('Email address', 'ada@example.com');
    type('Password', 'secret');
    click('Log in');

    expect(inertia.post).toHaveBeenCalledWith('/login', { email: 'ada@example.com', password: 'secret', remember: false });
    expect(valueOf('Password')).toBe('');
    expect(valueOf('Email address')).toBe('ada@example.com');
});

test('login shows field, provider and status messages', () => {
    inertia.formErrors = { email: 'These credentials do not match our records.' };
    inertia.pageErrors = { oauth: 'Google sign-in was cancelled.' };
    render(<Login canResetPassword status="Your password has been reset." />);

    expect(screen.getByText('These credentials do not match our records.')).toBeTruthy();
    const email = screen.getByLabelText('Email address');
    expect(email.getAttribute('aria-invalid')).toBe('true');
    expect(document.getElementById(email.getAttribute('aria-describedby') ?? '')?.textContent).toBe('These credentials do not match our records.');
    expect(screen.getByRole('alert').textContent).toBe('Google sign-in was cancelled.');
    expect(screen.getByRole('status').textContent).toBe('Your password has been reset.');
});

test('login offers sign-up and demo accounts only when they are available', () => {
    inertia.modules = { registrations: false };
    const { unmount } = render(<Login canResetPassword />);
    expect(screen.queryByText('Sign up')).toBeNull();
    expect(screen.queryByRole('button', { name: 'Demo Admin' })).toBeNull();
    unmount();

    inertia.modules = { registrations: true };
    render(<Login canResetPassword demoLoginEnabled />);
    expect(screen.getByText('Sign up')).toBeTruthy();
    click('Demo Admin');
    expect(inertia.routerPost).toHaveBeenCalledWith('/login.demo', { role: 'admin' }, expect.anything());
    expect(screen.queryByText(/Demo Admin can view everything/)).toBeNull();
});

test('login says that the demo admin is read-only on a public site', () => {
    render(<Login canResetPassword demoLoginEnabled demoAdminReadOnly />);
    expect(screen.getByText(/Demo Admin can view everything/)).toBeTruthy();
});

test('registration sends every field and then clears both passwords', () => {
    render(<Register />);
    type('Name', 'Ada');
    type('Email address', 'ada@example.com');
    type('Password', 'Secret!234');
    type('Confirm password', 'Secret!234');
    click('Create account');

    expect(inertia.post).toHaveBeenCalledWith('/register', {
        name: 'Ada',
        email: 'ada@example.com',
        password: 'Secret!234',
        password_confirmation: 'Secret!234',
    });
    expect(valueOf('Password') + valueOf('Confirm password')).toBe('');
});

test('password reset pages send the email, and then the token with the new password', () => {
    const { unmount } = render(<ForgotPassword status="We have emailed your link." />);
    expect(screen.getByText('We have emailed your link.')).toBeTruthy();
    type('Email address', 'ada@example.com');
    click('Email password reset link');
    expect(inertia.post).toHaveBeenCalledWith('/password.email', { email: 'ada@example.com' });
    unmount();

    render(<ResetPassword token="reset-token" email="ada@example.com" />);
    type('Password', 'New!Secret1');
    type('Confirm password', 'New!Secret1');
    click('Reset password');
    expect(inertia.post).toHaveBeenLastCalledWith('/password.update', {
        token: 'reset-token',
        email: 'ada@example.com',
        password: 'New!Secret1',
        password_confirmation: 'New!Secret1',
    });
});

test('switching to a recovery code drops the authenticator code', () => {
    render(<TwoFactorChallenge />);
    type('Authenticator code', '123456');
    click('Use a recovery code');
    type('Recovery code', 'ABCD-EFGH');
    click('Verify');

    expect(inertia.post).toHaveBeenCalledWith('/two-factor-challenge', { code: '', recovery_code: 'ABCD-EFGH' });
});

test('identity confirmation asks for what the account has', () => {
    const { unmount } = render(<Sudo methods={{ password: true, passkey: false, totp: true }} />);
    type('Password', 'secret');
    type('Authenticator code', '123456');
    click('Confirm');
    expect(inertia.post).toHaveBeenCalledWith('/sudo', { password: 'secret', code: '123456' });
    unmount();

    render(<Sudo methods={{ password: false, passkey: false, totp: false }} />);
    expect(screen.getByRole('heading').textContent).toBe('Set a password first');
    click('Email me a link');
    expect(inertia.routerPost).toHaveBeenCalledWith('/sudo/password-link');
});

test('the verification email can be sent again', () => {
    render(<VerifyEmail status="verification-link-sent" />);
    expect(screen.getByText(/sent a new verification link/)).toBeTruthy();
    click('Resend verification email');
    expect(inertia.post).toHaveBeenCalledWith('/verification.send', {});
});

test('legal documents are shown before they are accepted', () => {
    render(<LegalAccept documents={[{ id: '1', slug: 'terms', title: 'Terms', version: '2.0', content: '<p>Be kind.</p>' }]} />);
    expect(screen.getByText('Be kind.')).toBeTruthy();
    click('Accept and continue');
    expect(inertia.post).toHaveBeenCalledWith('/legal/accept', {});
});

test('FAQ search keeps the chosen category, and answers open on request', () => {
    render(
        <FaqIndex
            query=""
            activeCategory="billing"
            categories={[{ id: '1', slug: 'billing', name: 'Billing' }]}
            items={[{ id: '7', category_name: 'Billing', question: 'Can I get a refund?', answer_html: '<p>Within 30 days.</p>' }]}
        />,
    );
    const search = screen.getByRole('searchbox');
    fireEvent.change(search, { target: { value: 'refund' } });
    fireEvent.submit(search.closest('form') as HTMLFormElement);
    expect(inertia.routerGet).toHaveBeenCalledWith('/faq', { q: 'refund', category: 'billing' }, { preserveState: true });

    expect(screen.queryByText('Within 30 days.')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: /Can I get a refund/ }));
    expect(screen.getByText('Within 30 days.')).toBeTruthy();
});
