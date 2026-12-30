// Where things lie on the map, and the pencil lines that orders draw between them.
import { neighbors, provinces, type Order, type Unit } from './board.ts';
import shapes from './map-shapes.json';

export interface Shape { path: string; spot: number[]; name: number[]; rest: number[]; lines: string[]; center?: number[]; leader?: number[] }
export const table = shapes.provinces as unknown as Record<string, Shape>;
export const areas = Object.entries(table).map(([id, shape]) => ({ id, ...shape, type: provinces[id].type, isCenter: !!provinces[id].center }));
export const [seas, lands] = [areas.filter((a) => a.type === 'sea'), areas.filter((a) => a.type !== 'sea')];
export const coast = lands.map((a) => a.path).join('') + shapes.scenery.land;
export const spot = (id: string) => table[id].spot;

/** An empty province has its name in the middle, so the arrow stops further out. */
function course(from: string, to: string, type: Unit['type'] | undefined, taken: Set<string>, start = spot(from)) {
    const via = type === 'fleet' ? channel(from, to) : undefined;
    if (straight.includes(`${from} ${to}`)) return bend(start, spot(to), 13, undefined, 0.25);
    const usual = bend(start, spot(to), taken.has(to) ? 17 : 23, via);
    // In a small province the tip would stop at the border, so there the arrow comes over the piece as well.
    const lands = (line: typeof usual) => within(to, along(line).at(-2)!);
    if (lands(usual)) return usual;
    const hop = bend(start, spot(to), 17, via, 1);
    return lands(hop) ? hop : bend(start, spot(to), 9, via);
}
/** The mark of a home center. */
export const star = `M${Array.from({ length: 10 }, (_, i) => [0, 1].map((q) => ((i % 2 ? 2 : 4.7) * Math.sin((i * Math.PI) / 5 - (q * Math.PI) / 2)).toFixed(2)).join(' ')).join('L')}Z`;
const pen = document.createElement('canvas').getContext('2d')!;
const outlines = new Map(areas.map((a) => [a.id, new Path2D(a.path)]));
export const within = (id: string, [x, y]: number[]) => pen.isPointInPath(outlines.get(id)!, x, y, 'evenodd');
/** The way round for the few fleets whose shared sea is far from the straight line. */
const ways: Record<string, number[]> = { 'KOR VLA': [1625, 330], 'SAF WAF': [560, 900], 'MUR NOR': [684, -57], 'LEN POL': [745, 139], 'CAN NYC': [365, 405] };
/** Where three provinces meet, a bow would come in over the wrong one. */
const straight = ['PAR LOW'];
/** A fleet that follows a coast is drawn over the water it follows, and not across the land between. */
function channel(from: string, to: string): number[] | undefined {
    if (provinces[from].type === 'sea' || provinces[to].type === 'sea') return undefined;
    const known = ways[[from, to].sort().join(' ')];
    if (known) return known;
    const middle = [0, 1].map((q) => (spot(from)[q] + spot(to)[q]) / 2);
    const far = (id: string) => Math.hypot(spot(id)[0] - middle[0], spot(id)[1] - middle[1]);
    const shared = neighbors('fleet', from).filter((id) => provinces[id].type === 'sea' && neighbors('fleet', to).includes(id)).sort((a, b) => far(a) - far(b))[0];
    return shared && far(shared) < 90 ? spot(shared) : undefined;
}
/**
 * A slightly curved line that stops short of both ends, so units and opposite moves stay readable.
 * Between close neighbors two pieces would hide it, so there it hops around them and comes down on the target.
 */
function bend(a: number[], b: number[], stop: number, via?: number[], close?: number) {
    const length = Math.hypot(b[0] - a[0], b[1] - a[1]) || 1;
    const [u, n] = [[(b[0] - a[0]) / length, (b[1] - a[1]) / length], [-(b[1] - a[1]) / length, (b[0] - a[0]) / length]];
    const cut = (d: number) => Math.min(d, length / 3);
    const near = close ?? Math.max(0, Math.min(1, (64 - length) / 22));
    const mix = (far: number, close: number) => far + (close - far) * near;
    /** So far along the line from one end, and so far beside it. */
    const place = (p: number[], along: number, beside: number) => [0, 1].map((q) => p[q] + u[q] * along + n[q] * beside);
    const from = place(a, mix(cut(15), 3), mix(0, 13));
    const to = place(b, -mix(cut(stop), stop < 20 ? 0 : 7), mix(0, stop < 20 ? 15 : 5));
    const rise = mix(length * 0.12, stop < 20 ? 34 : 27);
    let control = place([(a[0] + b[0]) / 2, (a[1] + b[1]) / 2], 0, rise);
    if (via && !near) control = control.map((c, q) => c + (via[q] - c) * 0.85);
    return { from, to, control, middle: [0, 1].map((q) => (from[q] + 2 * control[q] + to[q]) / 4) };
}
const walk = Array.from({ length: 17 }, (_, i) => i / 16);
export const along = ({ from, control, to }: { from: number[]; control: number[]; to: number[] }) => walk.map((t) => [0, 1].map((q) => (1 - t) ** 2 * from[q] + 2 * t * (1 - t) * control[q] + t * t * to[q]));

export type Drawn = Order & { power?: string; bad: boolean };
/**
 * Pencil lines for the player's drafts, or for everybody's orders once they are open. A failed move ends in a bar, not an arrowhead.
 * `kind` tells what stands in a province, `taken` where a unit does, and `beside` where a beaten unit waits.
 */
export function arrows(list: Drawn[], open: boolean, kind: (id: string) => Unit['type'] | undefined, taken: Set<string>, beside: (id: string) => number[]) {
    return list.flatMap((o) => {
        const by = { at: o.at, power: 'power' in o ? (o.power as string) : '' };
        if ((o.action === 'move' || o.action === 'retreat') && o.to) {
            // A convoyed move is only a wish until a fleet carries it.
            const wish = !open && o.convoy && !list.some((c) => c.action === 'convoy' && c.from === o.at && c.to === o.to);
            return [{ ...by, kind: wish ? 'move promised' : 'move', bad: o.bad, ...course(o.at, o.to, kind(o.at), taken, o.action === 'retreat' ? beside(o.at) : undefined) }];
        }
        if ((o.action === 'support' || o.action === 'convoy') && o.from && o.to !== undefined) {
            // Someone else's move is only a promise until the orders open, so it is drawn faintly.
            const promised = !open && o.to && !list.some((m) => m.at === o.from) ? [{ ...by, kind: 'move promised', bad: false, ...course(o.from, o.to, kind(o.from), taken) }] : [];
            // A fleet on the army's way needs no line to it, only a mark that it carries.
            const route = o.action === 'convoy' && o.to ? along(course(o.from, o.to, 'army', taken)) : [];
            if (route.some(([x, y]) => Math.hypot(x - spot(o.at)[0], y - spot(o.at)[1]) < 34)) {
                const here = spot(o.at);
                return [...promised, { ...by, kind: 'convoy', bad: o.bad, from: here, to: here, control: here, middle: here, ring: true }];
            }
            return [...promised, { ...by, kind: o.action, bad: o.bad, ...bend(spot(o.at), o.to ? course(o.from, o.to, o.action === 'support' ? kind(o.from) : 'army', taken).middle : spot(o.from), o.to ? 5 : 17) }];
        }
        return [];
    }).map(({ at: id, power, kind, bad, from, middle, to, control, ...shape }, i) => {
        const angle = Math.atan2(to[1] - control[1], to[0] - control[0]);
        const wing = (turn: number, size: number) => `${(to[0] + size * Math.cos(angle + turn)).toFixed(1)} ${(to[1] + size * Math.sin(angle + turn)).toFixed(1)}`;
        const tip = !kind.startsWith('move') ? '' : bad ? `M${wing(Math.PI / 2, 6)}L${wing(-Math.PI / 2, 6)}` : `M${wing(2.55, 8)}L${to}L${wing(-2.55, 8)}`;
        return { id, power, kind, bad, from, control, to, path: 'ring' in shape ? `M${from[0] - 21} ${from[1]}a21 15 0 1 0 42 0a21 15 0 1 0 -42 0` : `M${from}Q${control} ${to}`, tip, middle, delay: Math.min(1100, i * 45) };
    });
}
