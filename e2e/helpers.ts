import { expect, type Page } from '@playwright/test';

export async function signInAsDemo(page: Page, role: 'User' | 'Admin') {
    await page.goto('/login');
    await page.getByRole('button', { name: `Demo ${role}` }).click();
    await page.waitForURL(role === 'Admin' ? '**/admin' : '**/dashboard');
}

export async function expectNoSidewaysScroll(page: Page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
}
