import assert from 'node:assert/strict';
import { beforeEach, mock, test } from 'node:test';
import { effectScope, nextTick, reactive, ref } from 'vue';
import type { Order, State } from './board.ts';
import { useDrafts, type Answer, type Mine } from './drafts.ts';

const kept = new Map<string, string>();
Object.assign(globalThis, { sessionStorage: { getItem: (k: string) => kept.get(k) ?? null, setItem: (k: string, v: string) => kept.set(k, v), removeItem: (k: string) => kept.delete(k) } });
mock.timers.enable({ apis: ['setTimeout', 'Date'] });
beforeEach(() => kept.clear());

const paris = (to?: string): Order[] => [to ? { at: 'PAR', action: 'move', to } : { at: 'PAR', action: 'hold' }];
/** A page with one French army, and a server that answers when told to. */
function desk(server: Partial<Mine> = {}, waiting = 3) {
    const page = reactive({
        turn: { id: 1, open: true, waiting, state: { phase: 'orders', units: [], centers: {} } as unknown as State },
        mine: { power: 'FR', decides: true, orders: null, ready: false, version: '', ...server } as Mine,
    });
    const orders = ref<Order[]>([]);
    const calls: { orders: Order[]; ready: boolean; over: string; quiet: boolean; answer: Answer }[] = [];
    let drawn = 0;
    const scope = effectScope();
    const drafts = scope.run(() => useDrafts({
        turn: () => page.turn, mine: () => page.mine, practice: false, orders,
        redraft: () => { drawn++; orders.value = page.mine.orders ? structuredClone(JSON.parse(JSON.stringify(page.mine.orders))) : paris(); },
        send: (_, body, quiet, answer) => calls.push({ ...body, quiet, answer }), saved: () => {},
    }))!;
    /** The server took the last request, and the page comes back with new objects. */
    const accept = async () => {
        const { orders: sent, ready, answer } = calls.at(-1)!;
        page.mine = { ...page.mine, orders: sent.map(({ at, action, ...rest }) => ({ action, at, ...rest })) as Order[], ready, version: `v${calls.length}` };
        answer.saved(page.mine);
        answer.done();
        await nextTick();
        await nextTick();
    };
    const write = async (to?: string) => { orders.value = paris(to); await nextTick(); };
    const wait = () => mock.timers.tick(1000);
    return { page, scope, orders, calls, drafts, accept, write, wait, resets: () => drawn };
}

test('a draft saves itself after a pause, and the answer leaves the player at what they were doing', async () => {
    const d = desk();
    assert.match(d.drafts.kept.value, /Nothing saved yet/);
    await d.write('BOR');
    await d.write('LOW');
    d.wait();
    assert.equal(d.calls.length, 1);
    assert.deepEqual([d.calls[0].orders[0].to, d.calls[0].ready, d.calls[0].quiet], ['LOW', false, true]);
    await d.accept();
    assert.match(d.drafts.kept.value, /Draft saved/);
    assert.equal(d.resets(), 1, 'drawing the draft again would drop the unit the player has picked');
    d.wait();
    assert.equal(d.calls.length, 1);
});

test('one unfinished order does not hold up the others', async () => {
    const d = desk();
    const two = async (paris: Order, bordeaux: Order) => { d.orders.value = [paris, bordeaux]; await nextTick(); };
    d.page.turn = { ...d.page.turn, id: 2 };
    await nextTick();
    // Nothing decided yet: opening a menu is not an order.
    d.orders.value = [{ at: 'PAR', action: 'move' }];
    await nextTick();
    d.wait();
    assert.equal(d.calls.length, 0);
    await two({ at: 'PAR', action: 'move', to: 'LOW' }, { at: 'AQU', action: 'move' });
    d.wait();
    assert.deepEqual(d.calls[0].orders.map((o) => o.at), ['PAR']);
    await d.accept();
    assert.equal(d.drafts.kept.value, 'Saved. Until you finish it, Bordeaux counts as: hold.');
    assert.equal(d.drafts.clash.value, false);
    d.wait();
    assert.equal(d.calls.length, 1, 'the same orders are not sent again');
    await two({ at: 'PAR', action: 'move', to: 'LOW' }, { at: 'AQU', action: 'move', to: 'IBE' });
    d.wait();
    assert.equal(d.calls[1].orders.length, 2);
    await d.accept();
    assert.match(d.drafts.kept.value, /Draft saved/);
    // Changing one that was saved: until the new order is finished, the old one stands.
    await two({ at: 'PAR', action: 'support', from: 'AQU' }, { at: 'AQU', action: 'hold' });
    d.wait();
    assert.deepEqual(d.calls[2].orders.map((o) => [o.at, o.action, o.to]), [['PAR', 'move', 'LOW'], ['AQU', 'hold', undefined]]);
    await d.accept();
    assert.equal(d.drafts.kept.value, 'Saved. Until you finish it, Paris counts as: move to Low Countries.');
    assert.equal(d.orders.value[0].action, 'support');
});

test('looking at a turn saves nothing, however the player got there', async () => {
    const d = desk();
    d.wait();
    d.page.turn = { ...d.page.turn, id: 2 };
    d.page.mine = { ...d.page.mine };
    await nextTick();
    d.wait();
    d.drafts.autosave();
    assert.deepEqual([d.calls.length, kept.size], [0, 0]);
});

test('orders changed while a draft is on its way are saved after it', async () => {
    const d = desk();
    await d.write('LOW');
    d.wait();
    await d.write('BOR');
    await d.accept();
    assert.equal(d.orders.value[0].to, 'BOR');
    d.wait();
    assert.deepEqual([d.calls[1].orders[0].to, d.calls[1].over], ['BOR', 'v1']);
});

test('sealing during a save waits for it, and then seals what is on the page', async () => {
    const d = desk();
    await d.write('LOW');
    d.wait();
    d.drafts.save(true);
    assert.equal(d.calls.length, 1);
    await d.accept();
    assert.deepEqual([d.calls.length, d.calls[1].ready, d.calls[1].over], [2, true, 'v1']);
});

test('refused orders are not sent again until they change', async () => {
    const d = desk();
    await d.write('LOW');
    d.wait();
    d.calls[0].answer.refused('Not like this.');
    d.calls[0].answer.done();
    d.wait();
    assert.equal(d.calls.length, 1);
    assert.equal(d.drafts.lost.value, 'Not like this.');
    await d.write('BOR');
    d.wait();
    assert.equal(d.calls.length, 2);
});

test('without a connection nothing is lost, and the next change or return tries again', async () => {
    const d = desk();
    await d.write('LOW');
    d.wait();
    d.calls[0].answer.offline();
    d.calls[0].answer.done();
    assert.match(d.drafts.lost.value, /Not saved/);
    assert.match(kept.get('orders-1-FR')!, /LOW/);
    d.drafts.autosave();
    await d.accept();
    assert.equal(d.drafts.lost.value, '');
    assert.equal(kept.size, 0);
});

test('a busy server is asked again by itself, until the page is left', async () => {
    const d = desk();
    await d.write('LOW');
    d.wait();
    const busy = () => { d.calls.at(-1)!.answer.offline(true); d.calls.at(-1)!.answer.done(); };
    busy();
    assert.match(d.drafts.lost.value, /The server is busy/);
    mock.timers.tick(14_000);
    assert.equal(d.calls.length, 1);
    mock.timers.tick(1_000);
    assert.equal(d.calls.length, 2);
    d.scope.stop();
    busy();
    mock.timers.tick(60_000);
    assert.equal(d.calls.length, 2);
});

test('orders from another window replace a page left alone, but not a draft that was worked on', async () => {
    const alone = desk();
    alone.page.mine = { ...alone.page.mine, orders: paris('BOR'), version: 'other' };
    await nextTick();
    assert.equal(alone.orders.value[0].to, 'BOR');

    const busy = desk();
    await busy.write('LOW');
    busy.page.mine = { ...busy.page.mine, orders: paris('BOR'), version: 'other' };
    await nextTick();
    assert.equal(busy.orders.value[0].to, 'LOW');
    assert.equal(busy.drafts.clash.value, true);
    busy.wait();
    assert.equal(busy.calls.length, 0, 'the player has not said yet which one counts');
    busy.page.mine = { ...busy.page.mine, orders: paris('BOR'), version: 'sealed', ready: true };
    await nextTick();
    assert.equal(busy.orders.value[0].to, 'BOR', 'sealed orders are the ones that count');
});

test('with two drafts, the player says which one counts', async () => {
    const start = async () => {
        const d = desk();
        await d.write('LOW');
        d.page.mine = { ...d.page.mine, orders: paris('BOR'), version: 'other' };
        await nextTick();
        return d;
    };
    const ours = await start();
    ours.drafts.ours();
    assert.deepEqual([ours.calls[0].orders[0].to, ours.calls[0].over], ['LOW', 'other']);
    await ours.accept();
    assert.equal(ours.drafts.clash.value, false);

    const theirs = await start();
    theirs.drafts.theirs();
    await nextTick();
    theirs.wait();
    assert.deepEqual([theirs.orders.value[0].to, theirs.drafts.clash.value, theirs.calls.length], ['BOR', false, 0]);
});

test('a save that the server silently did not take is not called saved', async () => {
    const d = desk();
    await d.write('LOW');
    d.wait();
    // Another device was first. The refusal got lost on the way, and only the page came back.
    d.page.mine = { ...d.page.mine, orders: paris('BOR'), version: 'other' };
    d.calls[0].answer.saved(d.page.mine);
    d.calls[0].answer.done();
    await nextTick();
    assert.deepEqual([d.orders.value[0].to, d.drafts.clash.value, d.drafts.kept.value], ['LOW', true, 'Two drafts']);
});

test('a draft from before the page was closed does not replace what was saved elsewhere', async () => {
    const before = desk();
    await before.write('LOW');
    const [name, value] = [...kept][0];
    kept.clear();
    kept.set(name, value);
    const again = desk({ orders: paris('BOR'), version: 'other' });
    assert.deepEqual([again.orders.value[0].to, again.drafts.clash.value], ['LOW', true]);
    again.wait();
    assert.equal(again.calls.length, 0);

    kept.clear();
    kept.set(name, value);
    const same = desk({ orders: paris('LOW'), version: 'own' });
    assert.equal(same.drafts.clash.value, false, 'it was saved after all');
});

test('sealing does not settle which of two drafts counts', async () => {
    const before = desk();
    await before.write('LOW');
    const d = desk({ orders: paris('BOR'), version: 'other' });
    assert.equal(d.drafts.clash.value, true);
    d.drafts.save(true);
    assert.equal(d.calls.length, 0, 'not while the question is open');
    d.page.mine = { ...d.page.mine }; // a live update
    await nextTick();
    d.wait();
    assert.deepEqual([d.orders.value[0].to, d.drafts.clash.value, d.calls.length], ['LOW', true, 0]);
    d.drafts.ours();
    assert.deepEqual([d.calls[0].orders[0].to, d.calls[0].over], ['LOW', 'other']);
    await d.accept();
    assert.equal(d.drafts.clash.value, false);
});

test('two windows that say the same have nothing to settle', async () => {
    const d = desk();
    await d.write('LOW');
    d.page.mine = { ...d.page.mine, orders: paris('LOW'), version: 'other' };
    await nextTick();
    assert.deepEqual([d.drafts.clash.value, d.drafts.dirty.value], [false, false]);
    await d.write('BOR');
    d.wait();
    assert.equal(d.calls[0].over, 'other');
});

test('a live update changes nothing, and a new turn starts afresh', async () => {
    const d = desk();
    await d.write('LOW');
    d.page.turn = { ...d.page.turn, waiting: 2 };
    d.page.mine = { ...d.page.mine };
    await nextTick();
    assert.deepEqual([d.orders.value[0].to, d.resets()], ['LOW', 1]);
    d.page.turn = { ...d.page.turn, id: 2 };
    await nextTick();
    assert.deepEqual([d.orders.value[0].action, d.resets()], ['hold', 2]);
});

test('the last to seal is asked once before a turn in which every unit holds', async () => {
    const d = desk({}, 1);
    d.drafts.save(true);
    assert.deepEqual([d.calls.length, d.drafts.asked.value], [0, true]);
    d.drafts.save(true);
    assert.equal(d.calls.length, 0, 'a double tap is not an answer');
    d.wait();
    d.drafts.save(true);
    assert.deepEqual([d.calls.length, d.calls[0].ready], [1, true]);
});
