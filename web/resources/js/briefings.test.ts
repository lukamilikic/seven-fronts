import assert from 'node:assert/strict';
import { test } from 'node:test';
import { neighbors, powers, provinces } from './board.ts';
import { briefings } from './briefings.ts';

/** The moves that each opening recommends. `via` is a move that needs a fleet at sea to carry the army. */
const moves: Record<string, { from: string; to: string; via?: string }[]> = {
    US: [{ from: 'GUL', to: 'CAM' }, { from: 'NYC', to: 'NWA' }, { from: 'NWA', to: 'MAT' }, { from: 'MAT', to: 'WAF' }],
    SU: [{ from: 'MOS', to: 'VOL' }, { from: 'VOL', to: 'CAS' }, { from: 'MOS', to: 'POL' }],
    JP: [{ from: 'MAN', to: 'NCH' }, { from: 'NCH', to: 'ECH' }, { from: 'TOK', to: 'PHS' }, { from: 'KYU', to: 'FOR', via: 'PHS' }],
    IT: [{ from: 'MIL', to: 'BAL' }, { from: 'TRI', to: 'TUN' }, { from: 'RME', to: 'WME' }, { from: 'TUN', to: 'MOR', via: 'WME' }],
    GB: [{ from: 'LON', to: 'NTH' }, { from: 'SCO', to: 'DEN', via: 'NTH' }, { from: 'SCO', to: 'LOW', via: 'NTH' }],
    FR: [{ from: 'PAR', to: 'LOW' }, { from: 'AQU', to: 'PRO' }, { from: 'ALG', to: 'MOR' }],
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

/** Who can walk into a home center in the first year, and through where: enemy, its starting unit, the way, the home center.
 * Every home center that falls in more than a tenth of the first years of bot games (docs/map-balance.md) has to be here. */
const walks: Record<string, [string, string, string, string][]> = {
    US: [['JP', 'TOK', 'PHS', 'PHI']],
    SU: [['DE', 'BER', 'POL', 'LEN'], ['DE', 'HAM', 'BLS', 'LEN'], ['JP', 'MAN', 'KOR', 'VLA'], ['JP', 'TOK', 'SOJ', 'VLA']],
    JP: [['SU', 'VLA', 'KOR', 'MAN']],
    IT: [['FR', 'PAR', 'PRO', 'MIL'], ['FR', 'ALG', 'WME', 'RME']],
    DE: [['GB', 'LON', 'NTH', 'HAM']],
    GB: [['DE', 'HAM', 'NTH', 'LON']],
    FR: [['GB', 'LON', 'CHN', 'AQU'], ['GB', 'LON', 'CHN', 'PAR'], ['IT', 'RME', 'WME', 'ALG']],
};

test('every danger that a briefing names is a real one', () => {
    assert.deepEqual(Object.keys(walks).sort(), Object.keys(powers).sort());
    for (const [power, list] of Object.entries(walks))
        for (const [enemy, from, through, home] of list) {
            const kind = powers[enemy].units.find(([, at]) => at === from)![0];
            assert.ok(neighbors(kind, from).includes(through) && neighbors(kind, through).includes(home), `${power}: ${enemy} cannot get from ${from} to ${home}`);
            assert.ok(powers[power].home.includes(home));
            for (const name of [powers[enemy].name, provinces[through].name, provinces[home].name]) assert.ok(briefings[power].danger.includes(name), `${power} does not mention ${name}`);
        }
});

test('the home centers that fall most often are named', () => {
    for (const [owner, home, enemy] of [['DE', 'HAM', 'GB'], ['SU', 'VLA', 'JP'], ['FR', 'ALG', 'IT'], ['IT', 'MIL', 'FR'], ['JP', 'MAN', 'SU']])
        assert.ok(walks[owner].some(([who, , , where]) => who === enemy && where === home), `${owner} is not warned about ${home}`);
});

test('no other opening names a place', () => {
    const named = Object.entries(briefings).filter(([, b]) => Object.values(provinces).some((p) => b.opening.includes(p.name))).map(([power]) => power);
    assert.deepEqual(named.sort(), [...Object.keys(moves), 'DE'].sort()); // Germany's says only where France cannot pass
});
