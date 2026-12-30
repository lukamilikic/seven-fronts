// What only a real browser can show: the reveal, a dropped connection, and news that arrives by itself.
import { devices, expect, test, type Browser, type BrowserContextOptions, type Page } from '@playwright/test';

async function signIn(browser: Browser, player: number, options: BrowserContextOptions = {}): Promise<Page> {
    const page = await (await browser.newContext(options)).newPage();
    await page.goto('/login');
    await page.getByLabel('Email').fill(`player${player}@example.test`);
    await page.getByLabel('Password', { exact: true }).fill('password');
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

test('watching a turn again saves no orders for the next one', async ({ browser }) => {
    const page = await signIn(browser, 1);
    const saved: string[] = [];
    page.on('request', (r) => { if (r.method() === 'PUT' && r.url().endsWith('/orders')) saved.push(r.url()); });
    await page.getByRole('button', { name: 'Practice against the computer' }).click();
    await page.getByRole('button', { name: 'Seal orders' }).click();
    await expect(page.getByText('All orders are open')).toBeVisible();
    const sealed = saved.length;
    await page.getByRole('button', { name: 'Play it again' }).click();
    await page.getByRole('button', { name: 'Continue to Autumn 1939' }).click();
    await expect(page.getByRole('button', { name: 'Seal orders' })).toBeVisible();
    await page.waitForTimeout(2500); // longer than a draft waits before it is saved
    expect(saved.length).toBe(sealed);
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

test('orders that did not arrive are said to be unsealed, and a second window follows', async ({ browser }) => {
    const [page, guest] = await Promise.all([signIn(browser, 4), signIn(browser, 5)]);
    await join(guest, await startGame(page));
    await page.getByRole('button', { name: 'Start now with 5 computer players' }).click();
    await expect(page.getByRole('button', { name: 'Seal orders' })).toBeVisible();
    const other = await page.context().newPage();
    await other.goto(page.url());
    await expect(other.getByRole('button', { name: 'Seal orders' })).toBeVisible();

    await page.route('**/phases/*/orders', (route) => route.abort());
    await page.getByRole('button', { name: 'Seal orders' }).click();
    await expect(page.getByText('Not sealed. Check your connection')).toBeVisible();
    await page.unroute('**/phases/*/orders');

    const order = page.getByLabel(/^Order for /).first();
    const label = (await order.getAttribute('aria-label'))!;
    await order.selectOption('move');
    await page.getByLabel(label.replace('Order', 'Destination'), { exact: true }).selectOption({ index: 1 });
    // Nobody has to press anything: a finished order saves itself.
    await expect(page.getByText(/^Draft saved, /)).toBeVisible();
    await expect(other.getByLabel(label, { exact: true })).toHaveValue('move');

    // Whoever seals last is told that this opens the turn.
    await guest.getByRole('button', { name: 'Seal orders' }).click();
    await expect(guest.getByText('Your orders are sealed')).toBeVisible();
    await page.getByRole('button', { name: 'Seal and open the turn' }).click();
    await expect(page.getByText('All orders are open')).toBeVisible({ timeout: 30_000 });
});

test('an idea keeps the units that should hold', async ({ browser }) => {
    const page = await signIn(browser, 6);
    await startGame(page);
    await page.getByRole('button', { name: /^Start now with 6 computer players/ }).click();
    await page.getByRole('button', { name: 'Try out ideas' }).click();
    const add = page.getByLabel('Add a unit');
    const [first, second] = await add.locator('option:not([value=""])').evaluateAll((list) => list.map((o) => (o as HTMLOptionElement).value));
    await add.selectOption(first);
    await add.selectOption(second);
    await expect(page.getByRole('button', { name: /^Leave .* out$/ })).toHaveCount(2);
    await page.getByRole('button', { name: /^Leave .* out$/ }).last().click();
    await page.getByRole('button', { name: 'See what would happen' }).click();
    await expect(page.getByText('held', { exact: true })).toHaveCount(1);
    await page.getByRole('button', { name: 'Change the orders' }).click();
    await expect(page.getByRole('button', { name: /^Leave .* out$/ })).toHaveCount(1);
});

test('orders written without a connection are not replaced by those of another device', async ({ browser }) => {
    const page = await signIn(browser, 2);
    await join(await signIn(browser, 3), await startGame(page));
    await page.getByRole('button', { name: 'Start now with 5 computer players' }).click();
    const order = page.getByLabel(/^Order for /).first();
    const label = (await order.getAttribute('aria-label'))!;
    const other = await signIn(browser, 2);
    await other.goto(page.url());
    await expect(other.getByLabel(label, { exact: true })).toHaveValue('hold');

    const move = async (on: Page, index: number) => {
        await on.getByLabel(label, { exact: true }).selectOption('move');
        await on.getByLabel(label.replace('Order', 'Destination'), { exact: true }).selectOption({ index });
    };
    await page.context().setOffline(true);
    await move(page, 1);
    await expect(page.getByText('Not saved. Check your connection.')).toBeVisible();
    await move(other, 2);
    await expect(other.getByText(/^Draft saved, /)).toBeVisible();
    const destination = page.getByLabel(label.replace('Order', 'Destination'), { exact: true });
    const mine = await destination.inputValue();

    await page.context().setOffline(false);
    await expect(page.getByText('Which ones count?')).toBeVisible({ timeout: 30_000 });
    expect(await destination.inputValue()).toBe(mine);
    // Nor does closing and opening the page decide it.
    await page.reload();
    await expect(page.getByText('Which ones count?')).toBeVisible();
    expect(await destination.inputValue()).toBe(mine);

    await page.getByRole('button', { name: 'Use the other ones' }).click();
    await expect(page.getByText('Which ones count?')).toHaveCount(0);
    await expect(page.getByText('You saved other orders')).toHaveCount(0);
    expect(await destination.inputValue()).not.toBe(mine);
});

test('a guest is told when the host cancels', async ({ browser }) => {
    const [host, guest] = await Promise.all([signIn(browser, 4), signIn(browser, 5)]);
    await join(guest, await startGame(host));
    await host.getByRole('button', { name: 'Cancel this game' }).click();
    await host.getByRole('button', { name: 'Cancel the game' }).click();
    await expect(guest.getByText('That game is gone.')).toBeVisible({ timeout: 15_000 });
});

async function practice(page: Page) {
    await page.getByRole('button', { name: 'Practice against the computer' }).click();
    await expect(page.getByRole('heading', { name: 'Spring 1939' })).toBeVisible();
}

test('ideas can be tried over two turns and then used', async ({ browser }) => {
    const page = await signIn(browser, 6);
    await practice(page);
    // Whatever power was dealt, its first unit goes to the first place in its list.
    const order = page.getByLabel(/^Order for /).first();
    const label = (await order.getAttribute('aria-label'))!.replace('Order for ', '');
    await page.getByRole('button', { name: 'Try out ideas' }).click();
    await expect(page.getByRole('heading', { name: 'Try it out' })).toBeFocused();
    await page.getByLabel('Add a unit').selectOption({ label: await page.locator('.add option', { hasText: new RegExp(` in ${label}$`) }).innerText() });
    await page.getByLabel(`Order for ${label}`, { exact: true }).selectOption('move');
    const target = page.getByLabel(`Destination for ${label}`, { exact: true });
    const to = (await target.locator('option').nth(1).getAttribute('value'))!;
    await target.selectOption(to);
    await page.getByRole('button', { name: 'See what would happen' }).click();
    await page.getByRole('button', { name: 'On to Autumn 1939' }).click();
    await expect(page.getByRole('heading', { name: 'What if: Autumn 1939' })).toBeFocused();
    await page.getByRole('button', { name: 'One turn back, to Spring 1939' }).click();
    await page.getByRole('button', { name: 'On to Autumn 1939' }).click();
    await page.getByRole('button', { name: 'Make these my real Spring 1939 orders' }).click();
    await expect(page.getByLabel(`Order for ${label}`, { exact: true })).toHaveValue('move');
    await expect(page.getByLabel(`Destination for ${label}`, { exact: true })).toHaveValue(to);
});

test('a phone gives and seals orders on the map alone', async ({ browser }) => {
    const page = await signIn(browser, 7, devices['iPhone 13']);
    await practice(page);
    const code = (await page.locator('form .chip text').first().textContent())!;
    await page.getByRole('button', { name: 'Show only the map' }).click();
    await expect(page.getByText('0 of ')).toBeVisible();
    const hint = page.locator('.map .hint');
    await expect(hint).toHaveText('Pick one of your units.');
    await page.locator('.stand').filter({ hasText: code }).first().evaluate((unit) => unit.scrollIntoView({ block: 'center', inline: 'center' }));
    const unit = (await page.locator('.stand').filter({ hasText: code }).first().boundingBox())!;
    await page.touchscreen.tap(unit.x + unit.width / 2, unit.y + unit.height / 2);
    await expect(hint).toHaveText(/pick where to move/);
    await page.waitForTimeout(800); // the map draws back until every target is in view

    // Somewhere a finger reaches a lit province: not under a button, and not outside the screen.
    const spot = await page.locator('.area.target').evaluateAll((areas) => {
        for (let y = 80; y < innerHeight; y += 8) for (let x = 4; x < innerWidth; x += 8) if (areas.includes(document.elementFromPoint(x, y) as Element)) return [x, y];
        return null;
    });
    expect(spot).not.toBeNull();
    await page.touchscreen.tap(spot![0], spot![1]);
    await expect(page.getByText('1 of ')).toBeVisible();
    await page.getByRole('button', { name: 'Seal orders' }).click();
    await expect(page.getByText('All orders are open')).toBeVisible();
});

test('a message that was not sent survives a reload, and a plan leaves out the real orders', async ({ browser }) => {
    const [page, guest] = await Promise.all([signIn(browser, 4), signIn(browser, 5)]);
    await join(guest, await startGame(page));
    await page.getByRole('button', { name: 'Start now with 5 computer players' }).click();
    const order = page.getByLabel(/^Order for /).first();
    const label = (await order.getAttribute('aria-label'))!;
    await order.selectOption('move');
    await page.getByLabel(label.replace('Order', 'Destination'), { exact: true }).selectOption({ index: 1 });
    // The second order is not finished, and does not hold up the first.
    await page.getByLabel(/^Order for /).nth(1).selectOption('move');
    await expect(page.getByText(/^Saved\. Until you finish it, /)).toBeVisible();

    await page.getByRole('link', { name: 'Messages' }).click();
    await page.getByRole('button', { name: /Nothing has been said here yet/ }).click();
    const box = page.getByRole('textbox', { name: /^Message to / });
    await box.fill('Not sent yet');
    await page.reload();
    await page.getByRole('button', { name: /Draft: Not sent yet/ }).click();
    await expect(box).toHaveValue('Not sent yet');

    await page.getByRole('button', { name: 'Add orders' }).click();
    const plan = page.getByRole('group', { name: /^They see the ticked/ });
    await expect(plan.getByText('This is your real order.')).toHaveCount(1);
    await expect(plan.getByRole('checkbox')).not.toBeChecked();
    await expect(page.getByRole('button', { name: /^Send +orders to / })).toBeDisabled();
    await plan.getByRole('checkbox').check();
    await page.getByRole('button', { name: /^Send 1 order to / }).click();
    await expect(page.getByText(/^A plan for Spring 1939/)).toBeVisible();
    await expect(page.getByRole('log').getByText('Not sent yet')).toBeVisible();
    await expect(page.getByRole('textbox', { name: /^Message to / })).toBeEmpty();
});
