import assert from 'node:assert/strict';
import { test } from 'node:test';
import { neighbors, powers, provinces } from './board.ts';
import { briefings } from './briefings.ts';

/** The moves that each opening recommends. `via` is a move that needs a fleet at sea to carry the army. */
const moves: Record<string, { from: string; to: string; via?: string }[]> = {
    US: [{ from: 'NYC', to: 'CRB' }, { from: 'GUL', to: 'BRA', via: 'CRB' }],
    SU: [{ from: 'MOS', to: 'VOL' }, { from: 'VOL', to: 'CAS' }, { from: 'MOS', to: 'POL' }],
    JP: [{ from: 'MAN', to: 'NCH' }, { from: 'NCH', to: 'ECH' }, { from: 'TOK', to: 'PHS' }, { from: 'KYU', to: 'FOR', via: 'PHS' }],
    IT: [{ from: 'MIL', to: 'BAL' }, { from: 'RME', to: 'CME' }, { from: 'TRI', to: 'TUN' }, { from: 'TUN', to: 'ALG' }],
    GB: [{ from: 'LON', to: 'NTH' }, { from: 'SCO', to: 'DEN', via: 'NTH' }, { from: 'SCO', to: 'LOW', via: 'NTH' }],
    FR: [{ from: 'PAR', to: 'LOW' }, { from: 'PAR', to: 'RHI' }, { from: 'MOR', to: 'MAT' }, { from: 'MAT', to: 'BRA' }],
};

test('every opening that a briefing recommends can be played', () => {
    for (const [power, list] of Object.entries(moves)) {
        const kinds = new Map(powers[power].units.map(([kind, at]) => [at, kind]));
        for (const { from, to, via } of list) {
            const kind = kinds.get(from);
            assert.ok(kind, `${power} has nothing in ${from}`);
            for (const id of [from, to]) assert.ok(briefings[power].opening.includes(provinces[id].name), `${power} does not mention ${id}`);
            if (via) assert.ok([from, to].every((coast) => neighbors('fleet', via).includes(coast)), `${power}: ${via} cannot carry ${from} to ${to}`);
            else assert.ok(neighbors(kind, from).includes(to), `${power}: ${kind} ${from} cannot reach ${to}`);
            kinds.set(to, kind);
        }
    }
});

test('no other opening names a place', () => {
    const named = Object.entries(briefings).filter(([, b]) => Object.values(provinces).some((p) => b.opening.includes(p.name))).map(([power]) => power);
    assert.deepEqual(named.sort(), Object.keys(moves).sort());
});
