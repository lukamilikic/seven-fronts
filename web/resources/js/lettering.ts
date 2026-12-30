// Writes the names of provinces on the map where units and arrows leave room for them.
import { along, areas, lands, spot, within, type arrows } from './arrows.ts';
import { provinces, startingCenters } from './board.ts';
import shapes from './map-shapes.json';

export interface Name { id: string; type: string; lines: string[]; x: number; y: number; size: number; wide: boolean; tie?: number[] }
type Box = [number, number, number, number];
const meet = (a: Box, b: Box) => a[0] < b[2] && a[2] > b[0] && a[1] < b[3] && a[3] > b[1];
export interface Sheet {
    lines: ReturnType<typeof arrows>;
    /** Where units stand, and where their pieces are drawn if not in the usual place. */
    taken: Set<string>;
    stands: Record<string, number[]>;
    /** Beaten units, beside the province they lost. */
    beaten: number[][];
    /** Only these are named, as in a small scene. */
    labels?: string[];
    /** Screen pixels per map unit, the size of a letter, and how much pieces have grown. */
    scale: number;
    size: number;
    grow: number;
    /** Seen from so far that pieces are only marks. */
    plain: boolean;
}
/** The edge of the sheet. */
export const RIM = 11;

const long = (lines: string[]) => Math.max(...lines.map((l) => l.length));

// ---- what lies where ----
const corners = (path: string) => { const n = path.match(/-?[\d.]+/g)!.map(Number); return [0, 1].map((q) => n.filter((_, i) => i % 2 === q)); };
/** Twice the ground a province covers, near enough to rank them. */
const ground = (path: string) => Math.abs(path.split('M').filter(Boolean).reduce((sum, part) => { const [x, y] = corners(part); return sum + x.reduce((a, _, i) => a + x[i] * y[(i + 1) % x.length] - x[(i + 1) % x.length] * y[i], 0); }, 0));
const bounds = areas.map((a) => { const [x, y] = corners(a.path); return { id: a.id, box: [Math.min(...x), Math.min(...y), Math.max(...x), Math.max(...y)] }; });
const wild = new Path2D(shapes.scenery.land);
const fence = new Path2D(shapes.closed);
const pen = document.createElement('canvas').getContext('2d')!;
pen.lineWidth = 9;
const known = new Map<number, string>();
/** The province at a point, 'wild' for closed land, '|' on a closed border, or nothing. Asked for the same places again and again, so it remembers. */
function ask(x: number, y: number): string {
    const [cx, cy] = [Math.round(x / 3), Math.round(y / 3)];
    const key = cy * 1000 + cx;
    let there = known.get(key);
    if (there === undefined) {
        const [px, py] = [cx * 3, cy * 3];
        there = pen.isPointInStroke(fence, px, py) ? '|' : (bounds.find(({ id, box: [l, t, r, b] }) => px >= l && px <= r && py >= t && py <= b && within(id, [px, py]))?.id ?? (pen.isPointInPath(wild, px, py, 'evenodd') ? 'wild' : ''));
        known.set(key, there);
    }
    return there;
}

/** Big lands and seas have their names larger and wider, as on any atlas. */
const grounds = new Map(areas.map((a) => [a.id, ground(a.path) * (a.type === 'sea' ? 0.65 : 1)]));
const wide = (id: string, scale: number) => grounds.get(id)! > (scale > 0.85 ? 22_000 : 37_000);

interface Try { id: string; type: string; lines: string[]; x: number; y: number; half: number; size: number; wide: boolean; held: boolean; spot: number[]; tie?: number[] }
/**
 * Every name where units, arrows and other names leave room for it. Each has a usual place, and takes the best of the places around it if that one is covered.
 * A name that finds nothing near its province is written further off with a line to it, if a player has to know it, and left out otherwise.
 */
export function letter({ lines, taken, stands, beaten, labels, scale, size, grow, plain }: Sheet): Name[] {
    if (plain) return [];
    // In a small scene support matters as much as moves, and there is room to keep clear of it.
    const paths = lines.filter((l) => labels || l.kind.startsWith('move')).map(along);
    const helps = labels ? [] : lines.filter((l) => l.kind === 'support').map(along);
    const boxed = (n: Try, x = n.x, y = n.y): Box => [x - n.half, y - n.size * 0.85, x + n.half, y + n.size * 1.05 * (n.lines.length - 1) + n.size * 0.25];
    const piece = ([x, y]: number[]): Box => [x - 17 * grow, y - 10 * grow, x + 17 * grow, y + 10 * grow];
    const pieces = [...[...taken].map((id) => piece(stands[id] ?? spot(id))), ...beaten.map(piece)];
    const markers = labels ? [] : lands.filter((a) => a.center).map(({ id, center: [x, y] = [] }): Box => { const w = startingCenters[id] ? 13 : 7; return [x - w, y - 7, x + w, y + 7]; });
    const blocks = [...pieces, ...markers];
    const struck = ([l, t, r, b]: Box, by = paths) => by.some((path) => path.some(([x, y]) => x > l - 4 && x < r + 4 && y > t - 4 && y < b + 4));
    /** Two names in one line need a gap, or they read as one. */
    const apart = ([l, t, r, b]: Box): Box => [l - size * 0.5, t, r + size * 0.5, b];
    const half = (lines: string[], own: number, large = false) => ((long(lines) * own * (large ? 1.22 : 1)) / 11) * 3.1 + 3;

    const list = (labels ? areas.filter((a) => labels.includes(a.id)) : areas).map((a): Try => {
        const held = taken.has(a.id);
        const [x, y] = held ? a.name : a.rest;
        const large = !labels && wide(a.id, scale);
        const own = large ? size * 1.3 : size;
        return { id: a.id, type: a.type, lines: a.lines, x, y: held ? y + (y - a.spot[1]) * (grow - 1) + (own - 11) * 0.7 : y, half: half(a.lines, own, large), size: own, wide: large, held, spot: stands[a.id] ?? a.spot };
    });
    /** How much a name here would tell the reader something wrong: on another province or closed land, across a closed border, or nearer to another piece. */
    const wrong = (n: Try, [l, t, r, b]: Box) => {
        if (labels) return 0;
        let cost = 0;
        let home = 0;
        for (const f of [0.04, 0.2, 0.35, 0.5, 0.65, 0.8, 0.96])
            for (const g of [0.25, 0.85]) {
                const there = ask(l + (r - l) * f, t + (b - t) * g);
                if (there === n.id) home++;
                else if (there === '|') cost += 9;
                else if (n.type === 'sea') cost += provinces[there]?.type === 'sea' ? 5 : 3.5;
                else cost += there === '' || provinces[there]?.type === 'sea' ? 1 : 5;
            }
        const away = ([x, y]: number[]) => Math.hypot(Math.max(l - x, 0, x - r), Math.max(t - y, 0, y - b));
        const near = away(n.spot);
        if (home < 5 && list.some((o) => o !== n && o.held && away(o.spot) < near)) cost += 30;
        if (!home) cost += Math.max(0, near - 12 * grow) * 1.5;
        return cost;
    };
    const inside = ([l, t, r, b]: Box) => l > RIM + 2 && r < shapes.width - RIM - 2 && t > RIM && b < shapes.height - RIM;
    const done: Box[] = [];
    const cost = (n: Try, box: Box, usual: Box[]) => {
        if (!inside(box) || [...blocks, ...done].some((b) => meet(box, b))) return Infinity;
        return wrong(n, box) + (struck(box) ? 45 : 0) + (struck(box, helps) ? 10 : 0) + (usual.some((b) => meet(box, b)) ? 12 : 0);
    };
    /** The best place around the piece, or around the usual place of the name. */
    const settle = (n: Try, usual: Box[]) => {
        const start = { x: n.x, y: n.y, lines: n.lines, half: n.half, worth: cost(n, boxed(n), usual) };
        if (start.worth < 12) return start.worth;
        const words = n.lines.join(' ').split(' ');
        const slim = { lines: words, half: half(words, n.size, n.wide) };
        const [cx, cy] = n.spot;
        const level = (rows: number) => n.size * 0.35 - (rows - 1) * n.size * 0.5;
        const options = [n, ...(words.length > n.lines.length ? [slim] : [])].flatMap(({ lines, half }) => {
            const rows = lines.length;
            const over = -14 * grow - (rows - 1) * n.size * 1.05;
            const under = 13 * grow + n.size;
            const side = 18 * grow + half;
            return [
                ...[0, -0.45, 0.45, -0.8, 0.8].flatMap((f) => [[cx + f * half, cy + under], [cx + f * half, cy + over]]),
                [cx - side, cy + level(rows)], [cx + side, cy + level(rows)],
                ...[-1.3, 1.3, 2.6].flatMap((down) => [[cx - side, cy + level(rows) + down * n.size], [cx + side, cy + level(rows) + down * n.size]]),
                ...[-2.4, -1.2, 0, 1.2, 2.4].flatMap((down) => [0, -1.8, 1.8, -3.4, 3.4].map((far) => [n.x + far * n.size, n.y + down * n.size])),
            ].map(([x, y]) => ({ x, y, lines, half }));
        });
        const best = options.map((o) => ({ ...o, worth: cost({ ...n, ...o }, boxed({ ...n, ...o }), usual) + Math.hypot(o.x - start.x, o.y - start.y) * 0.12 })).reduce((a, b) => (b.worth < a.worth ? b : a), start);
        Object.assign(n, { x: best.x, y: best.y, lines: best.lines, half: best.half });
        return best.worth;
    };
    /** Far enough to be free, with a line that says where it belongs. */
    const tie = (n: Try) => {
        const from = n.spot;
        const rows = n.lines.length;
        const places = [2, 2.7, 3.4].flatMap((far) => Array.from({ length: 16 }, (_, i) => (i * Math.PI) / 8).map((turn) => [from[0] + Math.cos(turn) * (far * n.size + n.half * 0.7), from[1] + Math.sin(turn) * far * n.size * 1.25 + n.size * 0.35 - (rows - 1) * n.size * 0.5]));
        const at = places.map(([x, y]) => {
            const box = boxed(n, x, y);
            if (!inside(box) || [...blocks, ...done].some((b) => meet(box, b)) || struck(box)) return { x, y, worth: Infinity };
            const abroad = [0.05, 0.3, 0.5, 0.7, 0.95].filter((f) => { const there = ask(box[0] + (box[2] - box[0]) * f, (box[1] + box[3]) / 2); return there === '|' || (there !== n.id && !!provinces[there] && provinces[there].type !== 'sea'); }).length;
            return { x, y, worth: abroad * 60 + Math.hypot(x - from[0], y - from[1]) };
        }).reduce((a, b) => (b.worth < a.worth ? b : a));
        if (at.worth > 60 + 4 * n.size) return false;
        const [l, t, r, b] = boxed(n, at.x, at.y);
        const end = [Math.max(l, Math.min(r, from[0])), Math.max(t, Math.min(b, from[1]))];
        // Out from under the piece.
        const [dx, dy] = [end[0] - from[0], end[1] - from[1]];
        const reach = n.held ? Math.min(1, 1 / Math.max(Math.abs(dx) / (17 * grow), Math.abs(dy) / (11 * grow), 0.001)) : 0;
        Object.assign(n, { x: at.x, y: at.y, tie: [from[0] + dx * reach, from[1] + dy * reach, ...end] });
        return true;
    };
    const rank = (n: Try) => (n.held && startingCenters[n.id] ? 0 : startingCenters[n.id] ? 1 : provinces[n.id].center ? 2 : n.held ? 3 : n.type === 'sea' ? 4 : 5) - (n.wide ? 0.5 : 0);
    list.sort((a, b) => rank(a) - rank(b));
    // A name whose usual place is free keeps it, whatever happens around it. Names that jump from turn to turn are hard to learn.
    const homes = new Map(list.map((n) => [n, apart(boxed(n))]));
    const free = new Set(list.filter((n) => scale > 0.85 && cost(n, boxed(n), []) < 12));
    return list.filter((n, i) => {
        const usual = [...free].filter((o) => o !== n && list.indexOf(o) > i).map((o) => homes.get(o)!);
        const { x, y, lines, half: h } = n;
        let worth = settle(n, usual);
        if (n.wide && worth > 20) {
            Object.assign(n, { x, y, lines, wide: false, size, half: (h - 3) / 1.3 / 1.22 + 3 });
            worth = settle(n, usual);
        }
        if (worth > (n.type === 'sea' ? 30 : 34) && !labels) {
            Object.assign(n, { lines, half: half(lines, n.size, n.wide) });
            if (n.type === 'sea' || !(provinces[n.id].center || n.held) || !tie(n)) return false;
        }
        if (!Number.isFinite(worth) && labels) Object.assign(n, { x, y, lines, half: h });
        done.push(apart(boxed(n)));
        return true;
    });
}
