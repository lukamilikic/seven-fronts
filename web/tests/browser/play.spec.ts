// What only a real browser can show: the reveal, a dropped connection, and news that arrives by itself.
import { expect, test, type Browser, type Page } from '@playwright/test';

async function signIn(browser: Browser, player: number): Promise<Page> {
    const page = await (await browser.newContext()).newPage();
    await page.goto('/login');
    await page.getByLabel('Email').fill(`player${player}@example.test`);
    await page.getByLabel('Password').fill('password');
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page.getByRole('heading', { name: 'Your games' })).toBeVisible();
    return page;
}

const inviteLink = (page: Page) => page.getByRole('textbox', { name: 'Invite link' });

/** Starts a private game and returns its invite link. */
async function startGame(host: Page): Promise<string> {
    await host.getByRole('button', { name: 'Start a game' }).click();
    await host.getByLabel('Name', { exact: true }).fill('Browser test');
    await host.getByLabel('Only people with the invite link').check();
    await host.getByRole('button', { name: 'Start game' }).click();
    return inviteLink(host).inputValue();
}

async function join(guest: Page, link: string) {
    await guest.goto(new URL(link).pathname);
    await guest.getByRole('button', { name: 'Join this game' }).click();
    await expect(guest.getByRole('button', { name: 'Leave this game' })).toBeVisible();
}

test('sealing the last orders shows how the turn went', async ({ browser }) => {
    const page = await signIn(browser, 1);
    await page.getByRole('button', { name: 'Practice against the computer' }).click();
    await expect(page.getByRole('heading', { name: 'Spring 1939' })).toBeVisible();
    await page.getByRole('button', { name: 'Seal orders' }).click();
    await expect(page.getByText('All orders are open')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'All orders', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Seal orders' })).toHaveCount(0);
    await page.getByRole('button', { name: 'Continue to Autumn 1939' }).click();
    await expect(page.getByRole('button', { name: 'Seal orders' })).toBeVisible();
});

test('a page that lost its connection catches up when it is back', async ({ browser }) => {
    const [host, guest] = await Promise.all([signIn(browser, 2), signIn(browser, 3)]);
    let down = false;
    let drop = () => {};
    await host.routeWebSocket(/\/app\//, (socket) => {
        if (down) return void socket.close();
        socket.connectToServer();
        drop = () => void socket.close();
    });
    const link = await startGame(host);
    await host.reload();
    await expect(inviteLink(host)).toBeVisible();
    await expect(host.getByText('Player 3')).toHaveCount(0);

    down = true;
    drop();
    await join(guest, link);
    await host.waitForTimeout(1500);
    await expect(host.getByText('Player 3')).toHaveCount(0);

    down = false;
    await expect(host.getByText('Player 3')).toBeVisible({ timeout: 30_000 }); // well before the page would ask by itself
});

test('a guest is told when the host cancels', async ({ browser }) => {
    const [host, guest] = await Promise.all([signIn(browser, 4), signIn(browser, 5)]);
    await join(guest, await startGame(host));
    await host.getByRole('button', { name: 'Cancel this game' }).click();
    await host.getByRole('button', { name: 'Cancel the game' }).click();
    await expect(guest.getByText('That game is gone.')).toBeVisible({ timeout: 15_000 });
});
