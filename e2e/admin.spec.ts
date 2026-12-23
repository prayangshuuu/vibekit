import { expect, type Page, test } from '@playwright/test';

import { signInAsDemo } from './helpers';

const dialog = (page: Page) => page.locator('.fi-modal-open:is([role=dialog], [role=alertdialog])').last();

async function configure(page: Page, setting: string) {
    await page.goto('/admin/app-settings');
    await page.locator('.vk-row', { hasText: setting }).getByRole('button', { name: 'Configure' }).click();
}

test('support conversation between a user and an admin', async ({ browser }) => {
    const user = await (await browser.newContext()).newPage();
    await signInAsDemo(user, 'User');
    await user.goto('/tickets');
    await user.getByLabel('Subject').fill('Cannot pay');
    await user.getByLabel('Message').fill('My card is declined.');
    await user.getByLabel('Message').press('Tab');
    await user
        .locator('form', { has: user.getByLabel('Subject') })
        .getByRole('button')
        .last()
        .click();
    await expect(user.getByText('Cannot pay').first()).toBeVisible();

    const admin = await (await browser.newContext()).newPage();
    await signInAsDemo(admin, 'Admin');
    const reply = async (text: string, internal: boolean) => {
        await admin.goto('/admin/support-tickets');
        await admin.getByRole('button', { name: 'Open', exact: true }).first().click();
        await expect(dialog(admin).getByText('My card is declined.')).toBeVisible();
        await dialog(admin).getByLabel('Reply').fill(text);
        if (internal) {
            await dialog(admin).getByRole('switch', { name: 'Internal note' }).click();
        }
        await dialog(admin).getByRole('button', { name: 'Send' }).click();
        await expect(admin.getByText('Done')).toBeVisible();
    };
    await reply('Please try another card.', false);
    await reply('Looks like a bank issue.', true);

    await user.reload();
    await user.getByRole('button', { name: /Cannot pay/ }).click();
    await expect(user.getByText('Please try another card.')).toBeVisible();
    await expect(user.getByText('Looks like a bank issue.')).toHaveCount(0);
});

test('publish an FAQ entry', async ({ page }) => {
    await signInAsDemo(page, 'Admin');

    await page.goto('/admin/faq-categories');
    await page.getByRole('button', { name: 'New category' }).click();
    await dialog(page).getByLabel('Name').fill('Billing');
    await dialog(page).getByRole('switch', { name: 'Published' }).click();
    await dialog(page).getByRole('button', { name: 'Create', exact: true }).click();
    await expect(page.getByRole('cell', { name: 'Billing' })).toBeVisible();

    await page.goto('/admin/faq');
    await page.getByRole('button', { name: 'New question' }).click();
    await dialog(page).getByLabel('Category').selectOption('Billing');
    await dialog(page).getByLabel('Question').fill('How do I pay?');
    await dialog(page).locator('.CodeMirror').click();
    await page.keyboard.type('Use a card.');
    await dialog(page).getByRole('switch', { name: 'Published' }).click();
    await dialog(page).getByRole('button', { name: 'Create', exact: true }).click();
    await expect(page.getByRole('cell', { name: 'How do I pay?' })).toBeVisible();

    await page.goto('/faq');
    await page.getByRole('button', { name: 'How do I pay?' }).click();
    await expect(page.getByText('Use a card.')).toBeVisible();
});

test('sensitive changes: publish terms, then close and reopen the app', async ({ page, browser }) => {
    const visitor = await (await browser.newContext()).newPage();
    await signInAsDemo(page, 'Admin');

    await page.goto('/admin/legal');
    await page.getByRole('button', { name: 'New document' }).click();
    await dialog(page).getByLabel('Title').fill('Terms');
    await dialog(page).getByRole('switch', { name: 'Users must accept it' }).click();
    await dialog(page).getByRole('button', { name: 'Submit' }).click();
    await page.getByRole('button', { name: 'New draft' }).click();
    await dialog(page).locator('.CodeMirror').click();
    await page.keyboard.type('Be kind.');
    await dialog(page).getByRole('button', { name: 'Save draft' }).click();
    await page.getByRole('button', { name: 'Publish' }).click();
    await dialog(page).getByLabel('Reason').fill('First version');
    await dialog(page).getByRole('button', { name: 'Confirm' }).click();
    await expect(page.getByRole('button', { name: 'Publish' })).toHaveCount(0);
    await visitor.goto('/legal/terms');
    await expect(visitor.getByText('Be kind.')).toBeVisible();

    const maintenance = async (reason: string) => {
        await configure(page, 'Maintenance mode');
        await dialog(page).getByRole('switch', { name: 'Switched on' }).click();
        await dialog(page).getByLabel('Reason').fill(reason);
        await dialog(page).getByRole('button', { name: 'Save' }).click();
        await expect(page.getByText('Done')).toBeVisible();
    };
    await maintenance('Upgrade');
    expect((await visitor.goto('/faq'))?.status()).toBe(503);
    await maintenance('Finished');
    expect((await visitor.goto('/faq'))?.status()).toBe(200);
});

test('switching a module off removes it for users and admins', async ({ page, browser }) => {
    const user = await (await browser.newContext()).newPage();
    await signInAsDemo(user, 'User');
    await signInAsDemo(page, 'Admin');
    const sidebar = page.locator('.fi-sidebar');
    const toggleTickets = async (reason: string) => {
        await configure(page, 'Support tickets');
        await dialog(page).getByRole('switch', { name: 'Switched on' }).click();
        await dialog(page).getByLabel('Reason').fill(reason);
        await dialog(page).getByRole('button', { name: 'Save' }).click();
        await expect(page.getByText('Done')).toBeVisible();
    };

    // AI and referrals are off by default.
    await expect(user.getByRole('link', { name: 'Support Tickets' }).first()).toBeVisible();
    await expect(user.getByText(/AI|Referral/)).toHaveCount(0);

    await toggleTickets('Not needed');
    await page.goto('/admin');
    await expect(sidebar.getByText('Users')).toBeVisible();
    await expect(page.getByText(/ticket|referral|\bAI\b/i)).toHaveCount(0);
    expect((await page.goto('/admin/support-tickets'))?.status()).toBe(404);

    await user.goto('/dashboard');
    await expect(user.getByRole('heading', { name: /Welcome back/ })).toBeVisible();
    await expect(user.getByText(/ticket/i)).toHaveCount(0);
    expect((await user.goto('/tickets'))?.status()).toBe(404);

    await toggleTickets('Needed again');
    expect((await user.goto('/tickets'))?.status()).toBe(200);
});
