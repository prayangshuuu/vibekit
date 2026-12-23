import { CommandPalette } from '@/components/command-palette';
import { ErrorBoundary } from '@/components/error-boundary';
import { initializeTheme, useAppearance } from '@/hooks/use-appearance';
import { handleInvalidResponse } from '@/lib/invalid-response';
import { mainNavItems } from '@/lib/navigation';
import OtpLogin from '@/pages/auth/otp-login';
import Mfa from '@/pages/security/mfa';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { type ReactNode, useState } from 'react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';

const inertia = vi.hoisted(() => ({ visit: vi.fn(), post: vi.fn(), role: 'user' }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
    router: { visit: inertia.visit, post: vi.fn(), delete: vi.fn() },
    usePage: () => ({ url: '/', props: { auth: { user: { id: 1, role: inertia.role } } } }),
    // Mirrors the real hook: initial values are only read on mount.
    useForm: (initial: Record<string, string>) => {
        const [data, setAll] = useState(initial);
        let transform = (value: Record<string, string>): Record<string, string> => value;
        return {
            data,
            errors: {},
            processing: false,
            reset: vi.fn(),
            setData: (key: string, value: string) => setAll((previous) => ({ ...previous, [key]: value })),
            transform: (callback: typeof transform) => (transform = callback),
            post: (url: string) => inertia.post(url, transform(data)),
        };
    },
}));
vi.mock('@/layouts/app-layout', () => ({ default: ({ children }: { children: ReactNode }) => <main>{children}</main> }));
vi.mock('@/layouts/settings/layout', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));
vi.mock('@/layouts/auth-layout', () => ({ default: ({ children }: { children: ReactNode }) => <main>{children}</main> }));

beforeEach(() => {
    inertia.visit.mockReset();
    inertia.post.mockReset();
    inertia.role = 'user';
    // Newer Node versions define their own unusable localStorage, which hides the one from jsdom.
    const stored = new Map<string, string>();
    vi.stubGlobal('localStorage', {
        getItem: (key: string) => stored.get(key) ?? null,
        setItem: (key: string, value: string) => stored.set(key, value),
    });
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
});

test('email sign-in sends the challenge that arrives after the page has mounted', () => {
    const { rerender } = render(<OtpLogin challengeId={null} />);
    rerender(<OtpLogin challengeId="challenge-1" />);
    fireEvent.change(screen.getByLabelText('6-digit code'), { target: { value: '123456' } });
    fireEvent.click(screen.getByRole('button', { name: 'Verify and sign in' }));

    expect(inertia.post).toHaveBeenCalledWith('/login/otp/verify', { code: '123456', challenge_id: 'challenge-1' });
});

test('authenticator setup survives a wrong code, when the server no longer sends the QR code', () => {
    const enrollment = { secret: 'JBSWY3DP', otpauth_url: 'otpauth://x', qr_svg: '<svg></svg>' };
    const { rerender } = render(<Mfa totpEnabled={false} enrollment={enrollment} />);
    rerender(<Mfa totpEnabled={false} enrollment={null} />);
    expect(screen.getByText('JBSWY3DP')).toBeTruthy();

    rerender(<Mfa totpEnabled enrollment={null} />);
    expect(screen.queryByText('JBSWY3DP')).toBeNull();
});

test('the command palette is keyboard operable and lists workspace pages', () => {
    const onOpenChange = vi.fn();
    render(<CommandPalette open onOpenChange={onOpenChange} />);
    const input = screen.getByRole('combobox', { name: 'Search commands' });

    fireEvent.change(input, { target: { value: 'to' } });
    fireEvent.change(input, { target: { value: 'webhooks' } });
    expect(screen.getAllByRole('option')).toHaveLength(1);
    fireEvent.change(input, { target: { value: '' } });
    fireEvent.keyDown(input, { key: 'ArrowDown' });
    expect(screen.getByRole('option', { selected: true }).textContent).toContain('Dashboard');
    fireEvent.keyDown(input, { key: 'Enter' });

    expect(inertia.visit).toHaveBeenCalledWith('/dashboard');
    expect(onOpenChange).toHaveBeenCalledWith(false);
});

test('admins are not offered pages that would return 403', () => {
    const urls = mainNavItems(true, () => true).map((item) => item.url);
    expect(urls).toContain('/admin');
    expect(urls).not.toContain('/dashboard');
    expect(urls).not.toContain('/tickets');
});

test('modules that are off are left out of the menu', () => {
    const urls = mainNavItems(false, (module) => module === 'tickets').map((item) => item.url);
    expect(urls).toContain('/tickets');
    expect(urls).not.toContain('/ai');
    expect(urls).not.toContain('/referrals');
});

test('every theme control sees the same theme, including the system preference', () => {
    vi.stubGlobal('matchMedia', () => ({ matches: true, addEventListener: vi.fn() }));
    function Probe({ name }: { name: string }) {
        const { appearance, isDark, updateAppearance } = useAppearance();
        return (
            <button onClick={() => updateAppearance('light')}>
                {name}:{appearance}:{String(isDark)}
            </button>
        );
    }
    initializeTheme();
    render(
        <>
            <Probe name="a" />
            <Probe name="b" />
        </>,
    );
    expect(document.documentElement.classList.contains('dark')).toBe(true);

    fireEvent.click(screen.getByText('a:system:true'));
    expect(screen.getByText('b:light:false')).toBeTruthy();
    expect(document.documentElement.classList.contains('dark')).toBe(false);
});

test('a render error shows a recovery screen', () => {
    vi.spyOn(console, 'error').mockImplementation(() => {});
    function Broken(): ReactNode {
        throw new Error('boom');
    }
    render(
        <ErrorBoundary>
            <Broken />
        </ErrorBoundary>,
    );
    expect(screen.getByRole('button', { name: 'Reload page' })).toBeTruthy();
});

test('visits that leave the React app load the right page instead of a popup', () => {
    const assign = vi.fn();
    expect(handleInvalidResponse(200, '/admin', assign)).toBe(true);
    expect(assign).toHaveBeenLastCalledWith('/admin');
    expect(handleInvalidResponse(403, '/dashboard', assign)).toBe(true);
    expect(assign).toHaveBeenLastCalledWith('/security/mfa');
    expect(handleInvalidResponse(429, '/login', assign)).toBe(true);
    expect(handleInvalidResponse(500, '/login', assign)).toBe(false);
    expect(assign).toHaveBeenCalledTimes(2);
});
