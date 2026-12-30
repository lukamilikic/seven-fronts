import assert from 'node:assert/strict';
import { test } from 'node:test';
import { nextTick, reactive, ref } from 'vue';
import type { Order, State, Unit } from './board.ts';
import { useIdeas } from './ideas.ts';
import { inside } from './inside.test-help.ts';

const units: Unit[] = [{ power: 'FR', type: 'army', at: 'PAR' }, { power: 'DE', type: 'army', at: 'BER' }, { power: 'IT', type: 'army', at: 'MIL' }];
const board = (year: number): State => ({ year, season: 'spring', phase: 'orders', units, centers: {} });
const drafted: Order[] = [{ at: 'PAR', action: 'move', to: 'LOW' }];

function lab(own = true) {
    const page = reactive({ id: 1, state: board(1939), open: true });
    const orders = ref<Order[]>(structuredClone(drafted));
    return { page, orders, ...inside(() => useIdeas(7, () => page, () => own, orders, ref(null))) };
}

test('an idea starts from the real draft, and a cleared board from nothing', () => {
    const l = lab();
    l.openLab(true);
    assert.deepEqual(l.plan.value.map((o) => [o.at, o.to]), [['PAR', 'LOW']]);
    l.restart([]);
    assert.deepEqual(l.plan.value, []);
    assert.equal(l.lab.orders.value.length, 3, 'every unit on the board can be given an order');
    l.restart();
    assert.equal(l.plan.value.length, 1);
    assert.deepEqual(l.orders.value, drafted, 'trying things out never touches the real orders');
});

test('a unit counts as holding in a plan only if somebody said so', () => {
    const l = lab();
    l.openLab(true);
    l.restart([]);
    l.hold('BER', true);
    assert.deepEqual(l.plan.value.map((o) => o.at), ['BER']);
    l.hold('BER', false);
    assert.deepEqual(l.plan.value, []);
});

test('only the player own orders come out of an idea', async () => {
    const l = lab();
    l.study([{ at: 'PAR', action: 'move', to: 'AQU' }, { at: 'BER', action: 'move', to: 'POL' }, { at: 'MIL', action: 'hold' }], 'Plan from Germany', 'If Italy holds');
    await nextTick();
    assert.deepEqual([l.trying.value, l.author.value, l.remark.value, l.usable.value], [true, 'Plan from Germany', 'If Italy holds', true]);
    assert.deepEqual(l.plan.value.map((o) => o.at).sort(), ['BER', 'MIL', 'PAR']);
    l.adopt();
    assert.deepEqual(l.orders.value.map((o) => [o.at, o.to]), [['PAR', 'AQU']]);
    assert.equal(l.trying.value, false);
});

test('an idea can be followed for a turn and back, and ends with the phase', async () => {
    const l = lab(false);
    l.openLab(true);
    l.tried.value = { results: [], after: { units, centers: {} }, next: { state: board(1940), from: 'sealed', filled: [] } };
    l.goAhead();
    assert.deepEqual([l.board.value.year, l.past.value.length, l.plan.value.length], [1940, 1, 1], 'the plan is still about the turn that is open');
    l.lab.orders.value = l.lab.orders.value.map((o) => (o.at === 'BER' ? { at: 'BER', action: 'move', to: 'POL' } : o));
    l.goBack();
    assert.deepEqual([l.board.value.year, l.past.value.length], [1939, 0]);
    l.goAhead();
    assert.equal(l.lab.orders.value.find((o) => o.at === 'BER')!.to, 'POL', 'the turn that was left is still there');
    l.page.id = 2;
    await nextTick();
    assert.deepEqual([l.trying.value, l.past.value.length, l.usable.value], [false, 0, false]);
});
