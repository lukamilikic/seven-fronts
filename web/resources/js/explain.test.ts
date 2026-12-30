import assert from 'node:assert/strict';
import { test } from 'node:test';
import type { Report, Unit } from './board.ts';
import { elsewhere, reason, sights, summary, touches } from './explain.ts';

const units = (text: string): Unit[] => text.split(', ').map((u) => { const [power, type, at] = u.split(' '); return { power, type: type as Unit['type'], at }; });
/** "DE BER>POL bounced", "DE VIE s BER>POL supported", "FR POL held out". */
const reports = (text: string): Report[] => text.split(', ').map((line) => {
    const [, power, at, to, from, dest, outcome, out] = line.match(/^(\w\w) (\w+)(?:>(\w+))?(?: s (\w+)(?:>(\w+))?)? (\w+)( out)?$/)!;
    return { order: { power, at, action: to ? 'move' : from ? 'support' : 'hold', to: to ?? dest, from }, outcome, dislodged: !!out } as Report;
});

test('a standoff names the rival and the strengths', () => {
    const r = reports('DE HAM>NTH bounced, GB LON>NTH bounced, GB SCO s LON>NTH supported');
    assert.equal(reason(r[0], r, units('DE fleet HAM, GB fleet LON, GB fleet SCO')), '1 against 2 with Britain from London');
});

test('a defender with support, a cut support and a unit driven out are explained', () => {
    const board = units('DE army BER, FR army POL, FR army MOS, IT army VIE, SU army BAL');
    const r = reports('DE BER>POL bounced, FR POL held, FR MOS s POL supported');
    assert.equal(reason(r[0], r, board), '1 against 2 with France');
    const cut = reports('IT VIE s BER>POL support_cut, SU BAL>VIE bounced');
    assert.equal(reason(cut[0], cut, board), 'by the Soviet Union from the Balkans');
    const out = reports('FR POL held out, DE BER>POL moved, IT VIE s BER>POL supported');
    assert.equal(reason(out[0], out, board), 'driven out by Germany from Berlin');
    assert.equal(reason(out[1], out, board), '');
});

test('the summary tells a player what they lost, and who helped whom', () => {
    const before = { phase: 'orders' as const, units: units('FR army POL, FR army PAR, DE army BER, IT army VIE, GB fleet CHN'), centers: { POL: 'FR', PAR: 'FR', BER: 'DE' } };
    const r = reports('FR POL held out, DE BER>POL moved, IT VIE s BER>POL supported, FR PAR>LOW moved, GB CHN s PAR>LOW supported');
    const text = summary('FR', before, r, { units: [], centers: { POL: 'DE', PAR: 'FR', BER: 'DE', LOW: 'FR' } }).map((l) => l.text);
    assert.deepEqual(text, [
        'Germany took Poland from you.', 'You took the Low Countries.', 'Germany drove your army out of Poland. It had nowhere to retreat and is lost.',
        'Italy supported an attack on Poland.', 'Britain supported your army in Paris.',
    ]);
    assert.deepEqual(summary('DE', before, r, null).map((l) => l.text), ['You drove France out of Poland.', 'Italy supported your army in Berlin.']);
    assert(touches(r[1], 'FR', before) && !touches(r[4], 'IT', before));
});

test('what the others did to each other is told in a few lines, without what concerns the player', () => {
    const before = { units: units('FR army POL, FR army PAR, DE army BER, SU army UKR, IT army BAL'), centers: { POL: 'FR', UKR: 'SU', BER: 'DE' } };
    const r = reports('FR POL held out, DE BER>POL moved, SU UKR held out, IT BAL>UKR moved, FR PAR>LOW moved');
    const after = { units: [], centers: { POL: 'DE', UKR: 'IT', BER: 'DE', LOW: 'FR', DEN: 'GB' } };
    assert.deepEqual(elsewhere('FR', before, r, after).map((l) => l.text), ['Italy took Ukraine from the Soviet Union.', 'Britain took Denmark.']);
    // Before the autumn no center changes hands, but a unit can still be driven out.
    assert.deepEqual(elsewhere('DE', before, r, { units: [], centers: before.centers }).map((l) => l.text), ['Italy drove the Soviet Union out of Ukraine.']);
    assert.deepEqual(elsewhere('IT', before, r, { units: [], centers: before.centers }).map((l) => l.text), ['Germany drove France out of Poland.']);
});

test('a turn is watched from where the player stands and was attacked', () => {
    const before = { units: [{ power: 'FR', type: 'army' as const, at: 'PAR' }, { power: 'DE', type: 'army' as const, at: 'PRO' }, { power: 'JP', type: 'army' as const, at: 'MAN' }], centers: { ALG: 'FR', TOK: 'JP' } };
    const move = (power: string, at: string, to: string): Report => ({ order: { power, at, action: 'move', to }, outcome: 'bounced' });
    const seen = new Set(sights('FR', before, [move('DE', 'PRO', 'PAR'), move('JP', 'MAN', 'NCH')]));
    assert.deepEqual([...seen].sort(), ['ALG', 'PAR', 'PRO']);
});

test('an enemy in an empty center is a warning for as long as it stands there', () => {
    const before = { phase: 'orders' as const, season: 'spring' as const, units: units('IT army MIL, FR army TUN'), centers: { TRI: 'IT', MIL: 'IT', TUN: 'FR' } };
    const r = reports('IT MIL held, FR TUN>TRI moved');
    const after = { units: units('IT army MIL, FR army TRI'), centers: before.centers };
    assert.deepEqual(summary('IT', before, r, after).map((l) => l.text), ['France moved into Tripoli. You lose the center if they are still there after the autumn turn.']);
    const late = summary('IT', { ...before, season: 'autumn', units: after.units }, reports('IT MIL held, FR TRI held'), after);
    assert.deepEqual(late.map((l) => l.text), ['France is still in Tripoli, and takes it once the retreats are done.']);
});

test('a rival who came too late is mentioned', () => {
    const before = { phase: 'orders' as const, units: units('FR army LOW, DE army BAV'), centers: {} };
    const r = reports('FR LOW>RHI moved, DE BAV>RHI bounced');
    assert.deepEqual(summary('FR', before, r, null).map((l) => l.text), ['Germany also tried for the Rhineland, and failed.']);
});

test('one attack is one line, also when it cost a unit and threatens the center', () => {
    const before = { phase: 'orders' as const, season: 'spring' as const, units: units('IT army TRI, FR army TUN, FR army EGY'), centers: { TRI: 'IT' } };
    const r = reports('IT TRI held out, FR TUN>TRI moved, FR EGY s TUN>TRI supported');
    const after = { units: units('FR army TRI, FR army EGY'), centers: before.centers };
    assert.deepEqual(summary('IT', before, r, after).map((l) => l.text), ['France drove your army out of Tripoli. It had nowhere to retreat and is lost. You lose the center if they are still there after the autumn turn.']);
});
