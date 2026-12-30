// Why an order came to what it came to, and what a turn meant for one power.
import { failed, isLost, neighbors, startingCenters, the, The, type Order, type Report, type State, type Unit } from './board.ts';

export type After = Pick<State, 'units' | 'dislodged' | 'centers'>;
const who = (r: Report) => the(r.order.power);
const Who = (r: Report) => The(r.order.power);
const moves = (r: Report) => r.order.action === 'move';

/** A move or a holding unit counts 1, and 1 more for every support that got through. */
const helpers = (r: Report, results: Report[]) => results.filter((s) => s.outcome === 'supported' && s.order.from === r.order.at && (s.order.to ?? null) === (moves(r) ? r.order.to : null));
const strength = (r: Report, results: Report[]) => 1 + helpers(r, results).length;
/** Whoever took the province this unit stood in. */
const victor = (at: string, results: Report[]) => results.find((r) => moves(r) && r.outcome === 'moved' && r.order.to === at);

/** Finishes a sentence such as "Vienna: move to Berlin", for everyone to read. Empty when the outcome says it all. */
export function reason(r: Report, results: Report[], units: Unit[]): string {
    const { order } = r;
    const parts: string[] = [];
    if (r.outcome === 'bounced' && moves(r)) parts.push(blocked(r, results, units));
    if (r.outcome === 'support_cut') {
        const by = results.filter((m) => moves(m) && m.order.to === order.at && m.order.power !== order.power && m.outcome !== 'convoy_failed' && m.outcome !== 'convoy_paradox');
        if (by.length) parts.push(`by ${who(by[0])} from ${the(by[0].order.at)}`);
    }
    if (r.outcome === 'no_match') {
        const helped = results.find((m) => m.order.at === order.from);
        if (helped) parts.push(moves(helped) ? `${the(helped.order.at)} was going to ${the(helped.order.to!)}` : `${the(helped.order.at)} did not move`);
    }
    if (r.outcome === 'convoy_failed') parts.push('the chain of fleets was not complete');
    const winner = r.dislodged && victor(order.at, results);
    if (winner) parts.push(`${r.outcome === 'bounced' && parts.length ? 'then ' : ''}driven out by ${who(winner)} from ${the(winner.order.at)}`);
    return parts.filter(Boolean).join(', ');
}

function blocked(r: Report, results: Report[], units: Unit[]): string {
    const { at, to, power } = r.order;
    const mine = strength(r, results);
    const rivals = results.filter((m) => m !== r && moves(m) && m.order.to === to && (m.outcome === 'moved' || m.outcome === 'bounced'))
        .map((m) => ({ m, force: strength(m, results) })).sort((a, b) => b.force - a.force);
    const holder = units.find((u) => u.at === to);
    const stands = holder && results.find((h) => h.order.at === to && h.outcome !== 'moved');
    // Two units that attack each other compare their attacks. Any other unit that failed to leave defends with 1.
    const guard = !stands ? 0 : moves(stands) ? (stands.order.to === at ? strength(stands, results) : 1) : strength(stands, results);
    if (rivals[0]?.m.outcome === 'moved') return rivals[0].force > mine ? `${who(rivals[0].m)} got there, ${rivals[0].force} against ${mine}` : `${who(rivals[0].m)} got there`;
    if (rivals[0] && rivals[0].force >= Math.max(mine, guard)) return `${mine} against ${rivals[0].force} with ${who(rivals[0].m)} from ${the(rivals[0].m.order.at)}`;
    if (stands?.order.power === power) return 'its own unit is still there';
    if (stands && guard >= mine) return `${mine} against ${guard} with ${who(stands)}`;
    return '';
}

export interface Line { text: string; tone: 'good' | 'bad' | 'plain'; at: string }

/** What happened to this power, the most important first. */
export function summary(power: string, before: Pick<State, 'units' | 'dislodged' | 'centers' | 'phase'> & Partial<Pick<State, 'season'>>, results: Report[], after: After | null): Line[] {
    const lines: Line[] = [];
    const add = (tone: Line['tone'], at: string, text: string) => lines.push({ tone, at, text });
    const unit = (at: string) => ([...(before.dislodged ?? []), ...before.units].find((u) => u.at === at && u.power === power)?.type ?? 'unit');
    const mine = results.filter((r) => r.order.power === power);

    for (const [id, owner] of Object.entries(after?.centers ?? {})) {
        const was = before.centers[id];
        if (owner === was) continue;
        if (owner === power) add('good', id, `You took ${the(id)}${was ? ` from ${the(was)}` : ''}.`);
        else if (was === power) add('bad', id, `${The(owner)} took ${the(id)} from you.`);
    }
    /** The one loss that can still be stopped. */
    const threat = (who: string) => (before.season === 'autumn' ? `${who} once the retreats are done.` : 'You lose the center if they are still there after the autumn turn.');
    const expelled = new Set(mine.filter((r) => r.dislodged).map((r) => r.order.at));
    for (const guest of after?.units ?? []) {
        if (guest.power === power || after!.centers[guest.at] !== power || expelled.has(guest.at)) continue;
        const stayed = before.units.some((u) => u.at === guest.at && u.power === guest.power);
        const what = `${The(guest.power)} ${stayed ? 'is still in' : 'moved into'} ${the(guest.at)}`;
        add('bad', guest.at, before.season === 'autumn' ? `${what}, ${threat('and takes it')}` : `${what}. ${threat('')}`);
    }
    for (const r of mine) {
        const { at, action, to } = r.order as Order;
        if (r.dislodged) {
            const by = victor(at, results);
            add('bad', at, `${by ? `${Who(by)} drove` : 'An attack drove'} your ${unit(at)} out of ${the(at)}. ${isLost(r, after) ? 'It had nowhere to retreat and is lost.' : after ? 'You choose its retreat next.' : ''}${by && after?.centers[at] === power ? ` ${threat('They take the center')}` : ''}`.trim());
        } else if (before.phase === 'retreats') {
            add(r.outcome === 'retreated' ? 'plain' : 'bad', at, r.outcome === 'retreated' ? `Your ${unit(at)} retreated from ${the(at)} to ${the(to!)}.` : `Your ${unit(at)} from ${the(at)} is lost.`);
        } else if (action === 'build' || action === 'disband') {
            add(r.outcome === 'built' ? 'good' : 'bad', at, r.outcome === 'built' ? `You built ${r.order.unit === 'army' ? 'an army' : 'a fleet'} in ${the(at)}.` : `You disbanded your ${unit(at)} in ${the(at)}.`);
        } else if (action === 'move' && r.outcome === 'moved') {
            const out = results.find((x) => x.dislodged && x.order.at === to);
            if (out) add('good', to!, `You drove ${the(out.order.power)} out of ${the(to!)}.`);
            for (const late of results.filter((x) => moves(x) && x.outcome === 'bounced' && x.order.to === to && x.order.power !== power)) add('plain', to!, `${Who(late)} also tried for ${the(to!)}, and failed.`);
        } else if (failed(r)) {
            const why = reason(r, results, before.units);
            const what = action === 'move' ? `Your ${unit(at)} in ${the(at)} did not reach ${the(to!)}`
                : action === 'support' ? (r.outcome === 'support_cut' ? `The support from ${the(at)} was cut` : `The support from ${the(at)} did nothing`)
                    : action === 'convoy' ? `The convoy from ${the(at)} did not sail` : `The order for ${the(at)} was not possible`;
            add('bad', at, `${what}${why ? `: ${why}` : ''}.`);
        }
    }
    if (before.phase === 'orders') {
        // Who helped, and who tried to hurt: the two things a player needs to know before writing to anyone.
        for (const s of results.filter((x) => x.order.power !== power && x.outcome === 'supported')) {
            const helped = mine.find((r) => r.order.at === s.order.from && (s.order.to ?? null) === (moves(r) ? r.order.to : null));
            if (helped) add('good', s.order.at, `${Who(s)} supported your ${unit(helped.order.at)} in ${the(helped.order.at)}.`);
            const victim = s.order.to && [...before.units].find((u) => u.at === s.order.to && u.power === power);
            // One attack is one line, unless a second power had a hand in it.
            if (victim && !(expelled.has(victim.at) && victor(victim.at, results)?.order.power === s.order.power)) add('bad', s.order.at, `${Who(s)} supported an attack on ${the(victim.at)}.`);
        }
        for (const m of results.filter((x) => moves(x) && x.order.power !== power && x.outcome === 'bounced'))
            if (mine.some((r) => r.order.at === m.order.to && !moves(r))) add('plain', m.order.to!, `${Who(m)} attacked ${the(m.order.to!)} from ${the(m.order.at)}, and failed.`);
    }
    return lines;
}

/** What changed between the others, the most important first: who took which center, and who drove whom out. */
export function elsewhere(power: string, before: Pick<State, 'units' | 'centers'>, results: Report[], after: After | null): Line[] {
    const taken = Object.entries(after?.centers ?? {}).filter(([id, owner]) => owner !== before.centers[id] && owner !== power && before.centers[id] !== power);
    const lines: Line[] = taken.map(([id, owner]) => ({ tone: 'plain', at: id, text: `${The(owner)} took ${the(id)}${before.centers[id] ? ` from ${the(before.centers[id])}` : ''}.` }));
    for (const r of results.filter((x) => x.dislodged && x.order.power !== power && !taken.some(([id]) => id === x.order.at))) {
        const by = victor(r.order.at, results);
        if (by && by.order.power !== power) lines.push({ tone: 'plain', at: r.order.at, text: `${Who(by)} drove ${the(r.order.power)} out of ${the(r.order.at)}.` });
    }
    return lines;
}

/** The orders that concern this power: its own, and anyone's that touch its units or provinces. */
export const touches = (r: Report, power: string, before: Pick<State, 'units' | 'centers'>) =>
    r.order.power === power || [r.order.to, r.order.from].some((id) => id && (before.centers[id] === power || before.units.some((u) => u.at === id && u.power === power)));

/** The provinces worth looking at while a turn plays for this power: where it stands, what it owns, and what came near. */
export function sights(power: string, before: Pick<State, 'units' | 'centers'> & { dislodged?: Unit[] }, results: Report[]): string[] {
    const own = [...before.units, ...(before.dislodged ?? [])].filter((u) => u.power === power).map((u) => u.at);
    const near = new Set([...own, ...Object.entries(before.centers).filter(([, p]) => p === power).map(([id]) => id)]);
    // Whoever arrives next door is news as well.
    const doors = new Set(before.units.filter((u) => u.power === power).flatMap((u) => neighbors(u.type, u.at)));
    const seen = results.filter((r) => touches(r, power, before) || (r.order.action === 'move' && r.order.power !== power && doors.has(r.order.to!)));
    return [...near, ...seen.flatMap((r) => [r.order.at, r.order.to ?? r.order.at])];
}

/** Where this power stands: its units, and the centers it started with and still owns. */
export const standing = (power: string | null | undefined, { units, dislodged, centers }: Pick<State, 'units' | 'dislodged' | 'centers'>) =>
    {
    const own = [...units, ...(dislodged ?? [])].filter((u) => u.power === power).map((u) => u.at);
    return own.length ? own : Object.keys(startingCenters).filter((id) => startingCenters[id] === power && centers[id] === power);
};
