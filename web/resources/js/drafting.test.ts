import assert from 'node:assert/strict';
import { test } from 'node:test';
import { nextTick, reactive } from 'vue';
import type { State, Unit } from './board.ts';
import { useDrafting, type Turn } from './drafting.ts';
import { inside } from './inside.test-help.ts';

const units = (text: string): Unit[] => text.split(', ').map((u) => { const [power, type, at] = u.split(' '); return { power, type: type as Unit['type'], at }; });
const state = (phase: State['phase'], board: Unit[], rest: Partial<State> = {}): State => ({ year: 1939, season: 'spring', phase, units: board, centers: {}, ...rest });
/** A pad for one power. */
function pad(turn: Partial<Turn> & { state: State }) {
    const now = reactive({ power: 'FR', saved: null, open: true, ...turn }) as Turn;
    const drafting = inside(() => useDrafting(() => now));
    drafting.reset();
    return drafting;
}

test('picking a unit and then a lit province moves it, and a slip keeps the unit picked', () => {
    const d = pad({ state: state('orders', units('FR army PAR, FR fleet AQU, DE army BER')) });
    assert.deepEqual(d.idle.value, ['PAR', 'AQU']);
    d.pick('BER');
    assert.equal(d.selected.value, null, 'the unit belongs to someone else');
    d.pick('PAR');
    assert(d.highlighted.value.includes('LOW') && !d.highlighted.value.includes('RHI'), 'the Maginot Line is closed');
    d.pick('BER');
    assert.deepEqual([d.selected.value, d.warned.value], ['PAR', true]);
    d.pick('LOW');
    assert.deepEqual(d.orders.value[0], { at: 'PAR', action: 'move', to: 'LOW', convoy: false });
    assert.deepEqual([d.selected.value, d.idle.value], [null, ['AQU']]);
});

test('a support takes over the move that the helped unit already has', () => {
    const d = pad({ state: state('orders', units('FR army PAR, FR fleet AQU, FR army LOW')) });
    d.pick('PAR');
    d.pick('AQU');
    assert.equal(d.orders.value[0].to, 'AQU');
    d.pick('AQU');
    d.act('support');
    d.pick('PAR');
    assert.equal(d.selected.value, 'AQU', 'it cannot support a move into its own province, so it still asks where');
    d.act('hold');
    assert.deepEqual(d.idle.value, ['LOW'], 'told to hold is an order');
    d.next();
    assert.equal(d.selected.value, 'LOW');
});

test('builds go from nothing to an army, a fleet and nothing, and never beyond what is owed', () => {
    const centers = { PAR: 'FR', AQU: 'FR', MOR: 'FR' };
    const d = pad({ state: state('builds', units('FR army LOW, FR army HAM'), { centers, season: 'autumn' }) });
    d.pick('AQU');
    assert.deepEqual(d.orders.value, [{ at: 'AQU', action: 'build', unit: 'army' }]);
    d.pick('PAR');
    assert.deepEqual([d.orders.value.length, d.warned.value], [1, true]);
    d.pick('AQU');
    assert.equal(d.orders.value[0].unit, 'fleet');
    d.pick('AQU');
    assert.deepEqual(d.orders.value, []);
    d.pick('LOW');
    assert.deepEqual([d.orders.value, d.warned.value], [[], true], 'only at home');
});

test('a power with too many units picks which ones go', () => {
    const d = pad({ state: state('builds', units('FR army LOW, FR army HAM, FR army PAR'), { centers: { PAR: 'FR', HAM: 'FR' }, season: 'autumn' }) });
    d.pick('LOW');
    d.pick('HAM');
    assert.deepEqual([d.orders.value, d.warned.value], [[{ at: 'LOW', action: 'disband' }], true]);
    d.pick('LOW');
    assert.deepEqual(d.orders.value, []);
});

test('a beaten unit is picked by itself, and the next one after it', async () => {
    const dislodged = [{ ...units('FR army PAR')[0], attackedFrom: 'LOW', options: ['AQU', 'PRO'] }, { ...units('FR fleet MOR')[0], attackedFrom: 'WAF', options: ['ALG'] }, { ...units('FR army ALG')[0], attackedFrom: 'TUN', options: [] }];
    const d = pad({ state: state('retreats', [], { dislodged }) });
    assert.deepEqual([d.selected.value, d.orders.value.length], ['PAR', 2], 'one has nowhere to go, so there is nothing to decide');
    d.pick('PRO');
    assert.deepEqual([d.orders.value[0].to, d.selected.value], ['PRO', 'MOR']);
    d.pick('ALG');
    await nextTick();
    assert.equal(d.selected.value, null);
});
