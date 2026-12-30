// What a player may order, worked out from the map. The server's resolver has the final say:
// this only keeps the menus and highlights to orders that can make sense.
import data from '../../../data/map.json' with { type: 'json' };

export type Kind = 'army' | 'fleet';
export interface Unit { power: string; type: Kind; at: string }
export interface Dislodged extends Unit { attackedFrom: string; options: string[] }
export interface State {
    year: number; season: string; phase: 'orders' | 'retreats' | 'builds' | 'finished';
    units: Unit[]; centers: Record<string, string>; dislodged?: Dislodged[]; winner?: string | null;
}
/** While drafting, `to` is undefined until chosen. For a support, null means "to hold". */
export interface Order {
    at: string; action: 'hold' | 'move' | 'support' | 'convoy' | 'retreat' | 'disband' | 'build';
    from?: string | null; to?: string | null; convoy?: boolean | null; unit?: Kind | null;
}
export interface Report { order: Order & { power: string }; outcome: string; dislodged?: boolean }

interface Province { name: string; type: 'land' | 'coast' | 'sea'; center?: boolean }
export const provinces = data.provinces as Record<string, Province>;
export const powers = data.powers as unknown as Record<string, { name: string; home: string[]; units: [Kind, string][] }>;

/** Names as they read inside a sentence: "the North Sea", but "Paris". */
const articled = new Set(['US', 'SU', 'GUL', 'LOW', 'RHI', 'BAL', 'CAU', 'VOL', 'LEV', 'ECH', 'PHI', 'EIN', 'CAL']);
export const the = (id: string) => `${articled.has(id) || provinces[id]?.type === 'sea' ? 'the ' : ''}${(provinces[id] ?? powers[id])?.name ?? id}`;
export const The = (id: string) => the(id).replace(/^t/, 'T');

/** Who holds what before the first turn. */
export const startingCenters = Object.fromEntries(Object.entries(powers).flatMap(([power, p]) => p.home.map((h) => [h, power])));

const links = { army: new Map<string, string[]>(), fleet: new Map<string, string[]>() };
for (const kind of ['army', 'fleet'] as const)
    for (const [a, b] of data.edges[kind])
        for (const [p, q] of [[a, b], [b, a]]) links[kind].set(p, [...(links[kind].get(p) ?? []), q]);

const byName = (a: string, b: string) => provinces[a].name.localeCompare(provinces[b].name);
export const neighbors = (kind: Kind, at: string) => links[kind].get(at) ?? [];

/** The coasts that a chain of fleets, starting from these sea provinces, can connect. */
function coastsAlong(start: string[], units: Unit[]): string[] {
    const fleets = new Set(units.filter((u) => provinces[u.at].type === 'sea').map((u) => u.at));
    const seas = new Set(start.filter((p) => fleets.has(p)));
    const coasts = new Set<string>();
    for (const sea of seas)
        for (const next of neighbors('fleet', sea))
            if (fleets.has(next)) seas.add(next);
            else if (provinces[next].type === 'coast') coasts.add(next);
    return [...coasts].sort(byName);
}

export interface Options {
    move: string[];
    convoyTo: string[];
    /** Unit to help -> where to. null means "to hold". */
    support: Record<string, (string | null)[]>;
    convoy: Record<string, string[]>;
}

export function optionsFor(unit: Unit, units: Unit[]): Options {
    const move = [...neighbors(unit.type, unit.at)].sort(byName);
    const byConvoy = (u: Unit) =>
        u.type === 'army' && provinces[u.at].type === 'coast' ? coastsAlong(neighbors('fleet', u.at), units).filter((p) => p !== u.at) : [];
    const support: Options['support'] = {};
    const convoy: Options['convoy'] = {};
    const carried = unit.type === 'fleet' && provinces[unit.at].type === 'sea' ? coastsAlong([unit.at], units) : [];
    for (const other of [...units].sort((a, b) => byName(a.at, b.at))) {
        if (other.at === unit.at) continue;
        const reach = new Set([...neighbors(other.type, other.at), ...byConvoy(other)]);
        const into: (string | null)[] = move.filter((p) => reach.has(p));
        if (move.includes(other.at)) into.unshift(null);
        if (into.length) support[other.at] = into;
        if (other.type === 'army' && carried.includes(other.at)) {
            const to = carried.filter((p) => p !== other.at);
            if (to.length) convoy[other.at] = to;
        }
    }
    return { move, convoyTo: byConvoy(unit), support, convoy };
}

export function isComplete(o: Order): boolean {
    if (o.action === 'move' || o.action === 'retreat') return !!o.to;
    if (o.action === 'support') return !!o.from && o.to !== undefined;
    if (o.action === 'convoy') return !!o.from && !!o.to;
    return true;
}

/** Provinces that mean something if picked on the map next. */
export function targets(draft: Order, options: Options): string[] {
    if (draft.action === 'support' || draft.action === 'convoy') {
        const table = options[draft.action];
        if (draft.from && !isComplete(draft)) return table[draft.from]?.map((p) => p ?? draft.from!) ?? [];
        return Object.keys(table);
    }
    return [...new Set([...options.move, ...options.convoyTo])];
}

/** `own` holds the player's other drafts: helping a unit that already has its move needs no second pick. */
export function choose(draft: Order, province: string, options: Options, own: Order[] = []): Order {
    if (!targets(draft, options).includes(province)) return draft;
    if (draft.action === 'support' || draft.action === 'convoy') {
        if (draft.from && !isComplete(draft)) return { ...draft, to: province === draft.from ? null : province };
        const next: Order = { at: draft.at, action: draft.action, from: province };
        const plan = own.find((o) => o.at === province && o.action === 'move' && o.to);
        return plan && options[draft.action][province].includes(plan.to!) ? { ...next, to: plan.to } : next;
    }
    return { at: draft.at, action: 'move', to: province, convoy: !options.move.includes(province) };
}

/** Whether this support counts for that order. A unit that does not move is supported "to hold". */
export const helps = (support: Order, order: Order) =>
    support.action === 'support' && isComplete(support) && isComplete(order) && support.from === order.at && support.to === (order.action === 'move' ? order.to : null);

/** The player's own order that a support was meant for but does not match, so the support would do nothing. */
export const strayFrom = (support: Order, own: Order[]) =>
    support.action === 'support' && isComplete(support) ? own.find((o) => o.at === support.from && isComplete(o) && !helps(support, o)) : undefined;

/** The shortest chain of fleets at sea that could carry this army, through the player's own fleets where it can. */
export function carriers(from: string, to: string, units: Unit[], power: string): Unit[] {
    const fleets = new Map(units.filter((u) => u.type === 'fleet' && provinces[u.at].type === 'sea').map((u) => [u.at, u]));
    const cost = (id: string) => (fleets.get(id)!.power === power ? 1 : 1.9);
    const best = new Map(neighbors('fleet', from).filter((id) => fleets.has(id)).map((id) => [id, { cost: cost(id), path: [id] }]));
    // Few fleets are ever at sea, so going round until nothing improves is quick enough.
    for (let changed = true; changed;) {
        changed = false;
        for (const [id, { cost: so, path }] of best)
            for (const next of neighbors('fleet', id))
                if (fleets.has(next) && so + cost(next) < (best.get(next)?.cost ?? Infinity)) { best.set(next, { cost: so + cost(next), path: [...path, next] }); changed = true; }
    }
    const last = neighbors('fleet', to).filter((id) => best.has(id)).sort((a, b) => best.get(a)!.cost - best.get(b)!.cost)[0];
    return last ? best.get(last)!.path.map((id) => fleets.get(id)!) : [];
}

/** The player's units that are only holding and could support this move instead. `busy` are the fleets that have to carry it. */
export const couldHelp = (move: Order, own: Order[], options: Record<string, Options>, busy: string[] = []) =>
    move.action === 'move' && move.to ? own.filter((o) => o.action === 'hold' && o.at !== move.at && !busy.includes(o.at) && options[o.at]?.support[move.at]?.includes(move.to!)).map((o) => o.at) : [];

/** "*" stands for every power at once, for trying things out. */
export const plays = (power: string, unit: Unit) => power === '*' || unit.power === power;

/** What a power may do in a build phase. `owed` is negative when it must disband. */
export function builds(state: State, power: string) {
    const owed = Object.values(state.centers).filter((p) => p === power).length - state.units.filter((u) => u.power === power).length;
    const sites = powers[power].home.filter((h) => state.centers[h] === power && !state.units.some((u) => u.at === h));
    return { owed, sites, most: Math.min(owed, sites.length) };
}

const name = (id?: string | null) => (id ? provinces[id].name : '?');
export function describe(o: Order): string {
    switch (o.action) {
        case 'move': return `move to ${name(o.to)}${o.convoy ? ' by convoy' : ''}`;
        case 'support': return o.to ? `support ${name(o.from)} to ${name(o.to)}` : `support ${name(o.from)} to hold`;
        case 'convoy': return `convoy ${name(o.from)} to ${name(o.to)}`;
        case 'retreat': return `retreat to ${name(o.to)}`;
        case 'build': return `build ${o.unit === 'army' ? 'an army' : 'a fleet'}`;
        default: return o.action;
    }
}

const outcomes: Record<string, string> = {
    held: 'held', moved: 'moved', bounced: 'blocked', supported: 'support given', support_cut: 'support cut', convoyed: 'convoy sailed',
    convoy_failed: 'convoy failed', convoy_paradox: 'convoy failed (paradox)', no_match: 'did not match an order', retreated: 'retreated',
    built: 'built', disbanded: 'disbanded', invalid: 'not possible',
};
/** Driven out, and with no province to go to. */
export const isLost = (r: Report, after?: Pick<State, 'dislodged'> | null) => !!r.dislodged && !!after && !after.dislodged?.some((d) => d.at === r.order.at && d.options.length);
export const outcomeText = (r: Report, after?: Pick<State, 'dislodged'> | null) => {
    const fate = isLost(r, after) ? 'destroyed' : 'driven out';
    return r.dislodged && r.outcome === 'held' ? fate : (outcomes[r.outcome] ?? r.outcome) + (r.dislodged ? `, ${fate}` : '');
};
export const failed = (r: Report) => ['bounced', 'support_cut', 'convoy_failed', 'convoy_paradox', 'no_match', 'invalid'].includes(r.outcome);

/** What a unit can be told to do. */
export const actionsFor = (unit: Unit, options: Options): { id: Order['action']; text: string; off?: boolean }[] => [
    { id: 'hold', text: 'holds' },
    { id: 'move', text: 'moves to' },
    { id: 'support', text: 'supports', off: !Object.keys(options.support).length },
    ...(unit.type === 'fleet' && provinces[unit.at].type === 'sea' ? [{ id: 'convoy' as const, text: 'carries', off: !Object.keys(options.convoy).length }] : []),
];
