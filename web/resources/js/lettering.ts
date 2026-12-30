// Writes the names of provinces on the map where units and arrows leave room for them.
import { along, areas, lands, spot, within, type arrows } from './arrows.ts';
import { provinces, startingCenters } from './board.ts';
import shapes from './map-shapes.json';

export interface Name { id: string; type: string; lines: string[]; x: number; y: number; size: number; wide: boolean }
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
/** Lands and seas with room to spare have their names larger and wider, as on any atlas. */
const wide = new Set(areas.filter((a) => {
    const [half, high] = [long(a.lines) * 4.9 + 8, 13 + (a.lines.length - 1) * 8];
    const [x, y] = [a.rest[0], a.rest[1] - 4 + (a.lines.length - 1) * 6];
    return [-1, -0.5, 0, 0.5, 1].every((f) => [-1, 1].every((g) => within(a.id, [x + f * half, y + g * high]))) && !(a.center && Math.abs(a.center[0] - x) < half + 12 && Math.abs(a.center[1] - y) < high + 6);
}).map((a) => a.id));

/** Every name where the arrows leave room for it. Zoomed out, the important ones come first and the rest are left out. */
export function letter({ lines, taken, stands, beaten, labels, scale, size, grow, plain }: Sheet): Name[] {
    if (plain) return [];
    // In a small scene support matters as much as moves, and there is room to keep clear of it.
    const paths = lines.filter((l) => labels || l.kind.startsWith('move')).map(along);
    const around = (x: number, y: number, half: number, rows: number, size: number): Box => [x - half, y - size * 0.85, x + half, y + size * 1.05 * (rows - 1) + size * 0.25];
    const hit = ([l, t, r, b]: Box) => paths.some((path) => path.some(([x, y]) => x > l - 4 && x < r + 4 && y > t - 4 && y < b + 4));
    const piece = ([x, y]: number[]): Box => [x - 17 * grow, y - 10 * grow, x + 17 * grow, y + 10 * grow];
    const losers = beaten.map(piece);
    const pieces = [...[...taken].map((id) => piece(stands[id] ?? spot(id))), ...losers];
    const markers = labels ? [] : lands.filter((a) => a.center).map(({ center: [x, y] = [] }): Box => [x - 7, y - 7, x + 7, y + 7]);
    const list = (labels ? areas.filter((a) => labels.includes(a.id)) : areas).map((a) => {
        const held = taken.has(a.id);
        const [x, y] = held ? a.name : a.rest;
        const large = wide.has(a.id) && !labels;
        const own = large ? size * 1.3 : size;
        const usual = held ? y + (y - a.spot[1]) * (grow - 1) + (own - 11) * 0.7 : y;
        return { id: a.id, type: a.type, lines: a.lines, x, y: usual, half: (long(a.lines) * own * (large ? 1.13 : 1)) / 11 * 3.1 + 3, size: own, wide: large, held, spot: a.spot };
    });
    type Try = (typeof list)[number];
    const boxed = (n: Try, x = n.x, y = n.y) => around(x, y, n.half, n.lines.length, n.size);
    /** Two names in one line need a gap, or they read as one. */
    const apart = ([l, t, r, b]: Box): Box => [l - size * 0.5, t, r + size * 0.5, b];
    /** A name written over another province would name the wrong one, so most of it has to stay at home or over the sea. A small scene names only a few, right beside their pieces. */
    const strays = (n: Try, [l, t, r, b]: Box, most = labels ? 5 : 2) => {
        // Nor may it be nearer to another place, or to a piece that stands in one.
        const away = ([x, y]: number[]) => Math.hypot(Math.max(l - x, 0, x - r), Math.max(t - y, 0, y - b));
        const home = away(stands[n.id] ?? n.spot);
        if (!labels && list.some((o) => o.id !== n.id && (o.held || (o.type === 'sea') === (n.type === 'sea')) && away(stands[o.id] ?? o.spot) < home)) return true;
        const points = [0.05, 0.2, 0.35, 0.5, 0.65, 0.8, 0.95].map((f) => [l + (r - l) * f, (t + b) / 2]);
        return points.filter((p) => !within(n.id, p) && lands.some((a) => a.id !== n.id && within(a.id, p))).length > most;
    };
    /** Moves the name to the next place that is free, and says whether there was one. */
    const move = (n: Try, free: (box: Box) => boolean) => {
        const above = n.spot[1] - 15 * grow - (n.lines.length - 1) * n.size * 1.05;
        // Beside a piece there is little room, so a long name takes two lines there.
        const words = n.lines.join(' ').split(' ');
        const narrower = (long(words) * n.size) / 11 * 3.1 + 3;
        const side = 17 * grow + narrower;
        const level = n.spot[1] + n.size * 0.35 - (words.length - 1) * n.size * 0.5;
        const places = n.held
            ? [[n.x, above], [n.x, n.spot[1] + 14 * grow + n.size], [n.x, above - n.size * 1.3], [n.x, n.y + n.size], [n.spot[0] - side, level], [n.spot[0] + side, level]]
            : [[n.x, n.y + n.size * 1.3], [n.x, n.y - n.size * 1.2], [n.x, n.y + n.size * 2.4], ...[1.8, 3.2].flatMap((far) => [0, 1.3, -1.2, 2.6, 4.7].flatMap((down) => [1, -1].map((side) => [n.x + side * far * n.size, n.y + down * n.size])))];
        const at = places.findIndex(([x, y], i) => {
            const box = n.held && i > 3 ? around(x, y, narrower, words.length, n.size) : boxed(n, x, y);
            return free(box) && !strays(n, box);
        });
        if (at < 0) return false;
        [n.x, n.y] = places[at];
        if (n.held && at > 3) [n.lines, n.half] = [words, narrower];
        return true;
    };
    if (scale > 0.85 || labels) {
        // A name that an arrow or a beaten unit runs over steps aside.
        const covered = (n: Try) => hit(boxed(n)) || losers.some((b) => meet(boxed(n), b));
        const settled = list.filter((n) => !covered(n)).map((n) => apart(boxed(n)));
        const hidden = new Set<Try>();
        for (const n of list.filter(covered)) {
            const moved = move(n, (box) => !hit(box) && ![...pieces, ...settled, ...markers].some((b) => meet(box, b)));
            // Half a name under a beaten unit is worse than none.
            if (!moved && !n.held && losers.some((b) => meet(boxed(n), b))) hidden.add(n);
            else settled.push(apart(boxed(n)));
        }
        return list.filter((n) => !hidden.has(n));
    }
    const rank = (n: Try) => (startingCenters[n.id] ? 0 : provinces[n.id].center ? 1 : n.type === 'sea' ? 2 : 3);
    const full = [...pieces, ...markers];
    const free = (box: Box) => box[0] > RIM && box[2] < shapes.width - RIM && box[1] > RIM && !hit(box) && !full.some((t) => meet(box, t));
    /** With no unit beside it, a name that is mostly elsewhere says nothing. Starting centers are too well known to leave out. */
    const adrift = (n: Try) => { const [l, t, r, b] = boxed(n); return n.type !== 'sea' && !n.held && !startingCenters[n.id] && [0.1, 0.3, 0.5, 0.7, 0.9].filter((f) => within(n.id, [l + (r - l) * f, (t + b) / 2])).length < 2; };
    return list.sort((a, b) => rank(a) - rank(b)).filter((n) => {
        if (n.wide && !free(boxed(n))) Object.assign(n, { wide: false, size, half: (n.half - 3) / 1.3 / 1.13 + 3 });
        if (!free(boxed(n)) && !move(n, free)) return false;
        if (adrift(n)) return false;
        full.push(apart(boxed(n)));
        return true;
    });
}
