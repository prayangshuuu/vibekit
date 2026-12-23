import AxeBuilder from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';

import { configure, dialog, resetRateLimits, signInAsDemo, test } from './helpers';

async function confirmIdentity(page: Page) {
    const identity = page.getByRole('dialog', { name: 'Confirm your identity' });
    await identity.getByLabel('Current password').fill('password');
    await identity.getByRole('button', { name: 'Confirm', exact: true }).click();
}

const confirmInDialog = (page: Page, name: string) => page.getByRole('dialog').getByRole('button', { name, exact: true }).click();

test('create and revoke an API token', async ({ page }) => {
    await signInAsDemo(page, 'User');
    await page.goto('/developer/tokens');
    await page.getByLabel('Name', { exact: true }).fill('Deploy script');
    await page.getByRole('button', { name: 'Create token' }).click();
    await confirmIdentity(page);
    await expect(page.getByText('Your new access token')).toBeVisible();

    await page.getByRole('button', { name: 'Revoke Deploy script' }).click();
    await confirmInDialog(page, 'Revoke token');
    await expect(page.getByText('No API tokens yet.')).toBeVisible();
});

test('add, pause and delete a webhook endpoint', async ({ page }) => {
    await signInAsDemo(page, 'User');
    await page.goto('/developer/webhooks');
    // An IP address, so that the server's safety check needs no DNS lookup.
    await page.getByLabel('URL').fill('https://1.1.1.1/webhooks');
    await page.getByRole('button', { name: 'Create endpoint' }).click();
    await confirmIdentity(page);
    await expect(page.getByText('Your signing secret')).toBeVisible();

    await page.getByRole('button', { name: 'Pause' }).click();
    await expect(page.getByRole('button', { name: 'Resume' })).toBeVisible();
    await page.getByRole('button', { name: 'Deliveries' }).click();
    await expect(page.getByText(/No deliveries/)).toBeVisible();

    await page.getByRole('button', { name: 'Delete' }).click();
    await confirmInDialog(page, 'Delete endpoint');
    await expect(page.getByText('No webhook endpoints yet.')).toBeVisible();
});

test('publish an AI prompt, run it, and open the run from the dashboard', async ({ page, browser }) => {
    await signInAsDemo(page, 'Admin');
    const toggleAi = async (reason: string) => {
        await configure(page, /^\s*AI\b/);
        await dialog(page).getByRole('switch', { name: 'Switched on' }).click();
        await dialog(page).getByLabel('Reason').fill(reason);
        await dialog(page).getByRole('button', { name: 'Save' }).click();
        await expect(page.getByText('Done')).toBeVisible();
    };
    await toggleAi('Try it');

    await page.goto('/admin/ai-prompts');
    await page.getByRole('button', { name: 'New prompt' }).click();
    await dialog(page).getByLabel('Name').fill('Summarize');
    await dialog(page).getByLabel('Key').fill('text.summary');
    await dialog(page).getByRole('button', { name: 'Submit' }).click();
    await page.getByRole('button', { name: 'New draft' }).click();
    await dialog(page).getByLabel('Instructions for the AI').fill('Summarize the text.');
    await dialog(page).getByRole('button', { name: 'Save draft' }).click();
    await page.getByRole('button', { name: 'Publish' }).click();
    await dialog(page).getByLabel('Reason').fill('First version');
    await dialog(page).getByRole('button', { name: 'Confirm' }).click();
    await expect(page.getByRole('button', { name: 'Publish' })).toHaveCount(0);

    const user = await (await browser.newContext()).newPage();
    await signInAsDemo(user, 'User');
    await user.goto('/ai');
    await user.getByLabel('Input').fill('A long story.');
    await user.getByRole('button', { name: 'Submit run' }).click();
    await expect(user.getByText('It is a long story.')).toBeVisible();

    await user.goto('/dashboard');
    await user.getByRole('link', { name: /Run #/ }).click();
    await expect(user).toHaveURL(/\/ai\?run=\d+$/);
    await expect(user.getByText('Tokens: 12 in / 8 out')).toBeVisible();

    await toggleAi('Back to the default');
});

async function expectAccessible(page: Page, paths: string[]) {
    for (const colorScheme of ['light', 'dark'] as const) {
        resetRateLimits();
        await page.emulateMedia({ colorScheme, reducedMotion: 'reduce' });
        for (const path of paths) {
            await page.goto(path);
            await expect(page.getByRole('heading').first()).toBeVisible();
            await expect(page.getByRole('status', { name: 'Loading' })).toHaveCount(0);
            const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
            const found = violations.flatMap(({ id, nodes }) => nodes.map((node) => `${id}: ${node.target.join(' ')}`));
            expect.soft(found, `${path} (${colorScheme})`).toEqual([]);
        }
    }
}

test('public pages have no detectable accessibility problems, in light and dark', async ({ page }) => {
    await expectAccessible(page, ['/', '/login', '/register', '/forgot-password', '/login/otp', '/faq']);
});

test('workspace pages have no detectable accessibility problems, in light and dark', async ({ page }) => {
    await signInAsDemo(page, 'User');
    await expectAccessible(page, [
        '/dashboard',
        '/tickets',
        '/developer/tokens',
        '/developer/webhooks',
        '/security/account',
        '/security/mfa',
        '/account/profile',
    ]);
});
