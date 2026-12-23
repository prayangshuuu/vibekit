import { expect } from '@playwright/test';

import { expectNoSidewaysScroll, signInAsDemo, test } from './helpers';

test('sign in with a password, and out again', async ({ page }) => {
    await page.goto('/tickets');
    await expect(page).toHaveURL(/\/login$/);

    await page.getByLabel('Email address').fill('test@example.com');
    await page.getByLabel('Password', { exact: true }).fill('wrong-password');
    await page.getByRole('button', { name: 'Log in', exact: true }).click();
    await expect(page.getByText('These credentials do not match our records.')).toBeVisible();

    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Log in', exact: true }).click();
    await expect(page).toHaveURL(/\/tickets$/);

    await page.getByRole('button', { name: /Test User/ }).click();
    await page.getByRole('menuitem', { name: 'Log out' }).click();
    await expect(page).not.toHaveURL(/\/tickets$/);
    await page.goto('/dashboard');
    await expect(page).toHaveURL(/\/login$/);
});

test('a new account has to verify its email first', async ({ page }) => {
    await page.goto('/register');
    await page.getByLabel('Name', { exact: true }).fill('New Person');
    await page.getByLabel('Email address').fill('new.person@example.com');
    await page.getByLabel('Password', { exact: true }).fill('a-Long-passw0rd!');
    await page.getByLabel('Confirm password').fill('a-Long-passw0rd!');
    await page.getByRole('button', { name: 'Create account' }).click();

    await expect(page).toHaveURL(/\/email\/verify$/);
});

test('pages fit a phone screen', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signInAsDemo(page, 'User');

    for (const path of ['/dashboard', '/tickets', '/developer/tokens', '/developer/webhooks', '/account/profile', '/faq']) {
        await page.goto(path);
        await expect(page.getByRole('heading').first()).toBeVisible();
        await expectNoSidewaysScroll(page);
    }
});
