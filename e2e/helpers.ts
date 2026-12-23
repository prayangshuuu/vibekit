import { test as base, expect, type Page } from '@playwright/test';
import { rmSync } from 'node:fs';

/** All tests share one address and the demo accounts, so together they would run into the app's rate limits. */
export function resetRateLimits() {
    rmSync('storage/framework/testing/e2e/framework/cache/data', { recursive: true, force: true });
}

export const test = base.extend<{ freshLimits: void }>({
    freshLimits: [
        // eslint-disable-next-line no-empty-pattern
        async ({}, use) => {
            resetRateLimits();
            await use();
        },
        { auto: true },
    ],
});

export async function signInAsDemo(page: Page, role: 'User' | 'Admin') {
    await page.goto('/login');
    await page.getByRole('button', { name: `Demo ${role}` }).click();
    await page.waitForURL(role === 'Admin' ? '**/admin' : '**/dashboard');
}

export async function expectNoSidewaysScroll(page: Page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
}

/** The open dialog in the admin panel. */
export const dialog = (page: Page) => page.locator('.fi-modal-open:is([role=dialog], [role=alertdialog])').last();

/** Opens the form of one admin app setting. */
export async function configure(page: Page, setting: string | RegExp) {
    await page.goto('/admin/app-settings');
    await page.locator('.vk-row', { hasText: setting }).getByRole('button', { name: 'Configure' }).click();
}
