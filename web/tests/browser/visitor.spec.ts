// What a new player does first. Runs against the production containers too, where the browser enforces the content security policy.
import { expect, test } from '@playwright/test';

test('a visitor signs up and plays a turn, and the browser refuses nothing', async ({ page }) => {
    const refused: string[] = [];
    page.on('console', (m) => { if (m.type() === 'error') refused.push(m.text()); });
    page.on('pageerror', (e) => refused.push(e.message));

    const name = `visitor${Date.now()}`;
    await page.goto('/register');
    await page.getByLabel('Username').fill(name);
    await page.getByLabel('Email').fill(`${name}@example.test`);
    await page.getByLabel('Password', { exact: true }).fill(`${name}-password`);
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page.getByRole('heading', { name: 'Moving' })).toBeVisible(); // the first lesson
    await page.getByRole('link', { name: 'Games', exact: true }).click();

    const socket = page.waitForEvent('websocket');
    await page.getByRole('button', { name: 'Practice against the computer' }).click();
    await expect(page.getByRole('heading', { name: 'Spring 1939' })).toBeVisible();
    expect((await socket).url()).toContain('/app/');
    await page.getByRole('button', { name: /^Seal/ }).click();
    await expect(page.getByRole('heading', { name: 'All orders' })).toBeVisible({ timeout: 30_000 });
    expect(refused).toEqual([]);
});
