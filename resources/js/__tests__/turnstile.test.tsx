import { act, cleanup, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';

import { useTurnstile } from '@/hooks/use-turnstile';

function Form({ siteKey }: { siteKey: string | null }) {
    const turnstile = useTurnstile(siteKey, 'login');
    return (
        <>
            {turnstile.widget({ 'cf-turnstile-response': 'Human verification failed.' })}
            <button disabled={!turnstile.ready} onClick={turnstile.reset}>
                Send
            </button>
            <output>{JSON.stringify(turnstile.addToken({ email: 'a@b.c' }))}</output>
        </>
    );
}

const button = () => screen.getByRole<HTMLButtonElement>('button');

afterEach(() => {
    cleanup();
    delete window.turnstile;
});

it('stays out of the way when Turnstile is off', () => {
    render(<Form siteKey={null} />);

    expect(button().disabled).toBe(false);
    expect(screen.getByRole('status').textContent).toContain('{"email":"a@b.c"}');
    expect(document.querySelector('script[src*="turnstile"]')).toBeNull();
});

it('waits for a token, sends it, and asks for a new one after each submit', async () => {
    const api = { render: vi.fn<(element: HTMLElement, options: Record<string, unknown>) => string>(() => 'widget'), remove: vi.fn() };
    window.turnstile = api;
    await act(async () => void render(<Form siteKey="site-key" />));

    expect(button().disabled).toBe(true);
    screen.getByText('Human verification failed.');
    const options = api.render.mock.calls[0][1] as { sitekey: string; action: string; callback: (token: string) => void };
    expect(options).toMatchObject({ sitekey: 'site-key', action: 'login' });

    act(() => options.callback('token-1'));
    expect(screen.getByRole('status').textContent).toContain('"cf-turnstile-response":"token-1"');

    await act(async () => screen.getByRole('button').click());
    expect(api.remove).toHaveBeenCalledWith('widget');
    expect(api.render).toHaveBeenCalledTimes(2);
    expect(button().disabled).toBe(true);
});
