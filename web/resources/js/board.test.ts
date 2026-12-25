import assert from 'node:assert/strict';
import { test } from 'node:test';
import { builds, choose, isComplete, optionsFor, targets, type Order, type State, type Unit } from './board.ts';

const units = (text: string): Unit[] => text.split(', ').map((u) => { const [power, type, at] = u.split(' '); return { power, type: type as Unit['type'], at }; });

test('a fleet moves along fleet edges only', () => {
    const [hamburg] = units('DE fleet HAM');
    assert.deepEqual(optionsFor(hamburg, [hamburg]).move.sort(), ['BER', 'BLS', 'DEN', 'LOW', 'NTH']);
});

test('convoys need a chain of fleets at sea', () => {
    const board = units('GB army LON, GB fleet NTH, FR fleet NWS, DE fleet HAM');
    const to = optionsFor(board[0], board).convoyTo;
    assert(to.includes('NOR') && to.includes('MUR') === false && to.includes('SCO') && !to.includes('LON'));
    assert.deepEqual(optionsFor(board[0], units('GB army LON, GB fleet HAM')).convoyTo, []);
    assert(optionsFor(board[1], board).convoy.LON.includes('NOR'));
    assert.deepEqual(optionsFor(board[3], board).convoy, {}, 'a fleet in port carries nobody');
});

test('support reaches only provinces the supporter could enter', () => {
    const board = units('DE army RHI, DE army HAM, FR army LOW, SU army MOS');
    const { support } = optionsFor(board[1], board);
    assert.deepEqual(support.LOW, [null, 'RHI']);
    assert(support.RHI.includes('LOW') && support.RHI.includes(null) && !support.RHI.includes('PAR'));
    assert.equal(support.MOS, undefined);
});

test('a move by convoy can be supported', () => {
    const board = units('GB army LON, GB fleet NTH, GB army SWE');
    assert(optionsFor(board[2], board).support.LON.includes('NOR'));
});

test('picking on the map builds each kind of order', () => {
    const board = units('DE army RHI, DE army HAM, FR army LOW');
    const options = optionsFor(board[1], board);
    assert.deepEqual(choose({ at: 'HAM', action: 'hold' }, 'BER', options), { at: 'HAM', action: 'move', to: 'BER', convoy: false });
    let draft: Order = { at: 'HAM', action: 'support' };
    draft = choose(draft, 'RHI', options);
    assert(!isComplete(draft) && targets(draft, options).includes('LOW'));
    assert.deepEqual(choose(draft, 'LOW', options), { at: 'HAM', action: 'support', from: 'RHI', to: 'LOW' });
    assert.equal(choose(draft, 'RHI', options).to, null);
    assert.equal(choose(draft, 'NYC', options), draft);
});

test('builds count centers, units and free home centers', () => {
    const state = { units: units('DE army BER'), centers: { BER: 'DE', HAM: 'DE', LOW: 'DE', VIE: 'SU' } } as unknown as State;
    assert.deepEqual(builds(state, 'DE'), { owed: 2, sites: ['HAM'], most: 1 });
});
