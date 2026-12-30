<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import { failed, neighbors, powers, provinces, startingCenters, type Order, type Report, type Unit } from './board.ts';
import { emblems } from './emblems.ts';
import type { After } from './explain.ts';
import shapes from './map-shapes.json';
import Piece from './Piece.vue';

const props = defineProps<{
    units: Unit[];
    dislodged?: Unit[];
    centers: Record<string, string>;
    orders?: Order[];
    results?: Report[] | null;
    /** The board that the results led to. With it, the map plays the turn: orders open, pieces move, provinces change color. */
    after?: After | null;
    selected?: string | null;
    targets?: string[];
    /** An order that something else on the page points at, by its unit's province. */
    pointed?: string | null;
    /** What to do next. Shown on the map where the order pad is hidden or far away. */
    hint?: string;
    /** Where to open the map: these provinces, or the whole world. */
    focus?: string[] | 'world';
    /** What the selected unit can do instead. Shown where the order pad is hidden. */
    actions?: { id: string; text: string; on: boolean; off?: boolean }[];
    /** Whether a unit is still without an order, which a button then leads to. */
    more?: boolean;
    /** The next step, where the order pad is hidden. `text` says how far the player is. Sealing goes back to the pad, trying things out does not. */
    seal?: { text: string; label: string; off: boolean; stay?: boolean };
    /** Where the page has its own button for skipping. */
    skips?: 'phone' | 'always';
    /** Provinces to bring into view when a turn plays. */
    frame?: string[];
    still?: boolean;
    /** For a small scene: only these provinces are named, and nothing else is written on the map. */
    labels?: string[];
}>();
const emit = defineEmits<{ pick: [province: string]; act: [action: string]; seal: []; next: []; settled: [] }>();

interface Shape { path: string; spot: number[]; name: number[]; rest: number[]; lines: string[]; center?: number[]; leader?: number[] }
const table = shapes.provinces as unknown as Record<string, Shape>;
const areas = Object.entries(table).map(([id, shape]) => ({ id, ...shape, type: provinces[id].type, isCenter: !!provinces[id].center }));
const [seas, lands] = [areas.filter((a) => a.type === 'sea'), areas.filter((a) => a.type !== 'sea')];
const coast = lands.map((a) => a.path).join('') + shapes.scenery.land;
/** The edge of the sheet, marked off like an atlas plate. */
const [W, H, RIM] = [shapes.width, shapes.height, 11];
/** Every other mark, starting and ending with a gap, so that all four corners look the same. */
const marks = (length: number) => { const n = 2 * Math.round(length / 100) - 1; const size = (length - 2 * RIM) / n; return Array.from({ length: (n - 1) / 2 }, (_, i) => [RIM + (2 * i + 1) * size, RIM + (2 * i + 2) * size]); };
const degrees = [
    ...marks(W).flatMap(([a, b]) => [RIM / 2, H - RIM / 2].map((y) => `M${a} ${y}H${b}`)),
    ...marks(H).flatMap(([a, b]) => [RIM / 2, W - RIM / 2].map((x) => `M${x} ${a}V${b}`)),
].join('');
const spot = (id: string) => table[id].spot;
const at = ([x, y]: number[]) => `translate(${x}px, ${y}px)`;
const star = `M${Array.from({ length: 10 }, (_, i) => [0, 1].map((q) => ((i % 2 ? 2 : 4.7) * Math.sin((i * Math.PI) / 5 - (q * Math.PI) / 2)).toFixed(2)).join(' ')).join('L')}Z`;

// ---- playing a turn: 0 the board before, 1 everyone's orders open, 2 the pieces move, 3 the provinces change hands ----
const stage = ref(3);
const playing = computed(() => stage.value < 3);
const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
let timers: number[] = [];
const stop = () => { timers.forEach(clearTimeout); timers = []; };
function finish() { stop(); stage.value = 3; emit('settled'); }
function play() {
    stop();
    if (!props.results || !props.after || props.still) return;
    // Behind another tab nobody would see it, so it waits.
    keyOpen.value = false;
    if (document.visibilityState !== 'visible') { stage.value = 0; document.addEventListener('visibilitychange', play, { once: true }); return; }
    if (props.frame?.length) void show(props.frame, false);
    if (calm) { stage.value = 1; timers = [window.setTimeout(finish, 1600)]; return; }
    stage.value = 0;
    const open = 350 + Math.min(1100, props.results.length * 45);
    timers = [window.setTimeout(() => { stage.value = 1; }, 60), window.setTimeout(() => { stage.value = 2; }, open + 350), window.setTimeout(finish, open + 1250)];
}
// A live update brings the same turn again as a new object, and that is no reason to play it again.
watch(() => props.results && JSON.stringify([props.units, props.results]), () => {
    if (props.after) { play(); return; }
    stop();
    stage.value = 3;
    if (framed) { framed = false; void overview(); } // back to writing orders
});
onUnmounted(() => { stop(); document.removeEventListener('visibilitychange', play); });
const drawing = useTemplateRef('drawing');
/** For a picture of the board: the same on every screen, whatever the zoom. `take` copies the drawing before it first waits for anything. */
const posing = ref(false);
async function posed<T>(take: (drawing: SVGSVGElement) => T): Promise<Awaited<T>> {
    posing.value = true;
    await nextTick();
    const taken = take(drawing.value!);
    posing.value = false;
    return await taken;
}
defineExpose({ play, finish, posed, find: (id: string) => show([id, ...(props.targets ?? [])]) });

const told = computed(() => !!(props.results && props.after));
const owners = computed(() => (told.value && stage.value === 3 ? props.after!.centers : props.centers));
interface Shown { key: string; at: string; power: string; type: Unit['type']; where: number[]; out?: boolean; gone?: boolean; fresh?: boolean; ghost?: boolean; push?: string }
/** Every piece keeps its key for as long as the turn plays, so the browser slides it from one place to the next. */
const pieces = computed<Shown[]>(() => {
    const beside = (id: string) => [spot(id)[0] + 25, spot(id)[1] - 13];
    const list: Shown[] = [
        ...props.units.map((u) => ({ key: u.at, at: u.at, power: u.power, type: u.type, where: spot(u.at) })),
        ...(props.dislodged ?? []).map((u) => ({ key: `out ${u.at}`, at: u.at, power: u.power, type: u.type, where: beside(u.at), out: true })),
    ];
    if (!told.value) {
        for (const o of props.orders ?? []) {
            const piece = list.find((p) => p.key === o.at);
            if (o.action === 'build' && !piece) list.push({ key: `new ${o.at}`, at: o.at, power: startingCenters[o.at], type: o.unit!, where: spot(o.at), ghost: true });
            if (o.action === 'disband') { const p = list.find((x) => x.key === `out ${o.at}`) ?? piece; if (p) p.gone = true; }
        }
        return list;
    }
    for (const r of props.results!) {
        const { at: from, to, action, unit, power } = r.order;
        const piece = list.find((p) => p.key === (action === 'retreat' ? `out ${from}` : from) && p.power === power) ?? list.find((p) => p.key === `out ${from}` && p.power === power);
        if (r.outcome === 'built') { if (stage.value === 3) list.push({ key: `new ${from}`, at: from, power, type: unit!, where: spot(from), fresh: true }); continue; }
        if (!piece || stage.value < 2) continue;
        if ((r.outcome === 'moved' || r.outcome === 'retreated') && to) { piece.where = spot(to); piece.at = to; piece.out = false; }
        else if (r.dislodged) { piece.where = beside(from); piece.out = true; }
        if (r.outcome === 'bounced' && to && !r.dislodged && stage.value === 2) piece.push = at([(spot(to)[0] - spot(from)[0]) * 0.3, (spot(to)[1] - spot(from)[1]) * 0.3]);
        if (r.outcome === 'disbanded') piece.gone = true;
    }
    // A dislodged unit that is not in the next board had nowhere to go.
    if (stage.value === 3)
        for (const p of list) if (p.out && !props.after!.dislodged?.some((d) => `${d.at}` === p.key.replace('out ', ''))) p.gone = true;
    return list.filter((p) => !(p.gone && stage.value === 3 && props.results!.some((r) => r.outcome === 'disbanded')));
});
/** Zoomed out, pieces grow against the map. Those that would cover each other step apart a little. */
const stands = computed<Record<string, number[]>>(() => {
    const list = props.units.map((u) => ({ id: u.at, x: spot(u.at)[0], y: spot(u.at)[1] }));
    if (grown.value === 1 || plain.value) return {};
    const [wide, high] = [33 * grown.value, 19 * grown.value];
    for (let round = 0; round < 6; round++)
        for (const [i, a] of list.entries()) for (const b of list.slice(i + 1)) {
            const [dx, dy] = [b.x - a.x, b.y - a.y];
            const [ox, oy] = [wide - Math.abs(dx), high - Math.abs(dy)];
            if (ox <= 0 || oy <= 0) continue;
            if (oy < ox) { const by = (oy / 2) * (dy < 0 ? -1 : 1); a.y -= by; b.y += by; } else { const by = (ox / 2) * (dx < 0 ? -1 : 1); a.x -= by; b.x += by; }
        }
    return Object.fromEntries(list.map((u) => [u.id, [u.x, u.y]]));
});
/** Only a piece that is still where its turn began: the others are on their way. */
const place = (p: Shown) => (!p.out && p.where === spot(p.at) && p.key === p.at ? (stands.value[p.at] ?? p.where) : p.where);
/** Where a unit stands, the name makes room for it. */
const holders = computed<Record<string, string>>(() => Object.fromEntries((told.value && stage.value > 1 ? props.after!.units : props.units).map((u) => [u.at, u.power])));
const occupied = computed(() => new Set(Object.keys(holders.value)));

// ---- what the player is told about a province ----
const info = ref('');
let fading = 0;
/** After a tap it goes away by itself. A mouse takes it along. */
const mention = (id: string) => { tell(id); clearTimeout(fading); fading = window.setTimeout(() => { info.value = ''; }, 3000); };
const tell = (id: string) => {
    const p = provinces[id];
    const owner = owners.value[id];
    const home = startingCenters[id];
    const held = owner ? `, held by ${powers[owner].name}` : ', neutral supply center';
    info.value = p.name + (home ? `, starting center of ${powers[home].name}` : '') + (p.center ? (home && home === owner ? '' : held) : p.type === 'sea' ? '' : `, ${p.type === 'land' ? 'inland' : 'coast'}`);
};

/** Pencil lines for the player's drafts, or for everybody's orders once revealed. A failed move ends in a bar, not an arrowhead. */
const lines = computed(() => {
    if (props.results && stage.value === 0) return [];
    const list = props.results ? props.results.map((r) => ({ ...r.order, bad: failed(r) })) : (props.orders ?? []).map((o) => ({ ...o, bad: false }));
    return list.flatMap((o) => {
        const by = { at: o.at, power: 'power' in o ? (o.power as string) : '' };
        if ((o.action === 'move' || o.action === 'retreat') && o.to) {
            // A convoyed move is only a wish until a fleet carries it.
            const wish = !props.results && o.convoy && !list.some((c) => c.action === 'convoy' && c.from === o.at && c.to === o.to);
            return [{ ...by, kind: wish ? 'move promised' : 'move', bad: o.bad, ...course(o.at, o.to, props.units.find((u) => u.at === o.at)?.type) }];
        }
        if ((o.action === 'support' || o.action === 'convoy') && o.from && o.to !== undefined) {
            // Someone else's move is only a promise until the orders open, so it is drawn faintly.
            const promised = !props.results && o.to && !list.some((m) => m.at === o.from) ? [{ ...by, kind: 'move promised', bad: false, ...course(o.from, o.to) }] : [];
            // A fleet on the army's way needs no line to it, only a mark that it carries.
            const route = o.action === 'convoy' && o.to ? along(course(o.from, o.to)) : [];
            if (route.some(([x, y]) => Math.hypot(x - spot(o.at)[0], y - spot(o.at)[1]) < 34)) {
                const here = spot(o.at);
                return [...promised, { ...by, kind: 'convoy', bad: o.bad, from: here, to: here, control: here, middle: here, ring: true }];
            }
            return [...promised, { ...by, kind: o.action, bad: o.bad, ...bend(spot(o.at), o.to ? course(o.from, o.to).middle : spot(o.from), o.to ? 5 : 17) }];
        }
        return [];
    }).map(({ at: id, power, kind, bad, from, middle, to, control, ...shape }, i) => {
        const angle = Math.atan2(to[1] - control[1], to[0] - control[0]);
        const wing = (turn: number, size: number) => `${(to[0] + size * Math.cos(angle + turn)).toFixed(1)} ${(to[1] + size * Math.sin(angle + turn)).toFixed(1)}`;
        const tip = !kind.startsWith('move') ? '' : bad ? `M${wing(Math.PI / 2, 6)}L${wing(-Math.PI / 2, 6)}` : `M${wing(2.55, 8)}L${to}L${wing(-2.55, 8)}`;
        return { id, power, kind, bad, from, control, to, path: 'ring' in shape ? `M${from[0] - 21} ${from[1]}a21 15 0 1 0 42 0a21 15 0 1 0 -42 0` : `M${from}Q${control} ${to}`, tip, middle, delay: Math.min(1100, i * 45) };
    });
});
/** Markers that an arrow runs over step back while it is there. */
const crossed = computed(() => new Set(lands.filter((a) => a.center && lines.value.some((l) => along(l).some(([x, y]) => Math.hypot(x - a.center![0], y - a.center![1]) < 10))).map((a) => a.id)));
/** An empty province has its name in the middle, so the arrow stops further out. */
function course(from: string, to: string, type?: Unit['type']) {
    const via = type === 'fleet' ? channel(from, to) : undefined;
    const usual = bend(spot(from), spot(to), occupied.value.has(to) ? 17 : 23, via);
    // In a small province the tip would stop at the border, so there the arrow comes over the piece as well.
    const lands = (line: typeof usual) => within(to, along(line).at(-2)!);
    if (lands(usual)) return usual;
    const hop = bend(spot(from), spot(to), 17, via, 1);
    return lands(hop) ? hop : bend(spot(from), spot(to), 9, via);
}
const pen = document.createElement('canvas').getContext('2d')!;
const outlines = new Map(areas.map((a) => [a.id, new Path2D(a.path)]));
const within = (id: string, [x, y]: number[]) => pen.isPointInPath(outlines.get(id)!, x, y, 'evenodd');
/** The way round for the few fleets whose shared sea is far from the straight line. */
const ways: Record<string, number[]> = { 'KOR VLA': [1625, 330], 'SAF WAF': [560, 900], 'MUR NOR': [684, -57], 'LEN POL': [686, 104], 'CAN NYC': [365, 405] };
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
const along = ({ from, control, to }: { from: number[]; control: number[]; to: number[] }) => walk.map((t) => [0, 1].map((q) => (1 - t) ** 2 * from[q] + 2 * t * (1 - t) * control[q] + t * t * to[q]));

// ---- names ----
/** Zoomed out, pieces and names grow against the map so that they stay about the same on the screen. */
const grown = computed(() => (props.still || props.labels || posing.value ? 1 : Math.max(1, Math.min(1.45, 0.92 / scale.value))));
/** From very far away a piece is only a mark in its owner's color: a square for an army, a disc for a fleet. */
const plain = computed(() => !props.still && !props.labels && !posing.value && scale.value < 0.5);
/** From that far, names keep their size on the screen as well, and only the wide seas have room for one. */
const letters = computed(() => (plain.value ? 10.5 / scale.value : 11 * Math.max(1, Math.min(2.1, 1 / scale.value))));
interface Name { id: string; type: string; lines: string[]; x: number; y: number; crossed: boolean }
type Box = [number, number, number, number];
const meet = (a: Box, b: Box) => a[0] < b[2] && a[2] > b[0] && a[1] < b[3] && a[3] > b[1];
/** Every name where the arrows leave room for it. Zoomed out, the important ones come first and the rest are left out. */
const written = computed<Name[]>(() => {
    if (props.still || scale.value < 0.15) return [];
    const size = letters.value;
    const grow = grown.value;
    // In a small scene support matters as much as moves, and there is room to keep clear of it.
    const paths = lines.value.filter((l) => props.labels || l.kind.startsWith('move')).map(along);
    const around = (x: number, y: number, half: number, rows: number): Box => [x - half, y - size * 0.85, x + half, y + size * 1.05 * (rows - 1) + size * 0.25];
    const hit = ([l, t, r, b]: Box) => paths.some((path) => path.some(([x, y]) => x > l - 4 && x < r + 4 && y > t - 4 && y < b + 4));
    const [wide, high] = plain.value ? [9 * (0.75 / scale.value), 9 * (0.75 / scale.value)] : [17 * grow, 10 * grow];
    const pieces = [...occupied.value].map((id): Box => { const [x, y] = stands.value[id] ?? spot(id); return [x - wide, y - high, x + wide, y + high]; });
    const markers = plain.value || props.labels ? [] : lands.filter((a) => a.center).map(({ center: [x, y] = [] }): Box => [x - 7, y - 7, x + 7, y + 7]);
    const list = (props.labels ? areas.filter((a) => props.labels!.includes(a.id)) : areas).map((a) => {
        const held = occupied.value.has(a.id);
        const [x, y] = held ? a.name : a.rest;
        const usual = held ? y + (y - a.spot[1]) * (grow - 1) + (size - 11) * 0.7 : y;
        return { id: a.id, type: a.type, lines: a.lines, x, y: usual, crossed: false, half: (Math.max(...a.lines.map((l) => l.length)) * size) / 11 * 3.1 + 3, held, spot: a.spot };
    });
    type Try = (typeof list)[number];
    const boxed = (n: Try, x = n.x, y = n.y) => around(x, y, n.half, n.lines.length);
    /** A name written over another province would name the wrong one, so most of it has to stay at home or over the sea. A small scene names only a few, right beside their pieces. */
    const strays = (n: Try, [l, t, r, b]: Box, most = props.labels ? 5 : 2) => {
        const points = [0.05, 0.2, 0.35, 0.5, 0.65, 0.8, 0.95].map((f) => [l + (r - l) * f, (t + b) / 2]);
        return points.filter((p) => !within(n.id, p) && lands.some((a) => a.id !== n.id && within(a.id, p))).length > most;
    };
    /** Moves the name to the next place that is free, and says whether there was one. */
    const move = (n: Try, free: (box: Box) => boolean) => {
        const above = n.spot[1] - 15 * grow - (n.lines.length - 1) * size * 1.05;
        // Beside a piece there is little room, so a long name takes two lines there.
        const words = n.lines.join(' ').split(' ');
        const narrower = (Math.max(...words.map((w) => w.length)) * size) / 11 * 3.1 + 3;
        const side = 17 * grow + narrower;
        const level = n.spot[1] + size * 0.35 - (words.length - 1) * size * 0.5;
        const places = n.held
            ? [[n.x, above], [n.x, n.spot[1] + 14 * grow + size], [n.x, above - size * 1.3], [n.x, n.y + size], [n.spot[0] - side, level], [n.spot[0] + side, level]]
            : [[n.x, n.y + size * 1.3], [n.x, n.y - size * 1.2], [n.x, n.y + size * 2.4], ...[1.8, 3.2].flatMap((far) => [0, 1.3, -1.2, 2.6, 4.7].flatMap((down) => [1, -1].map((side) => [n.x + side * far * size, n.y + down * size])))];
        const at = places.findIndex(([x, y], i) => {
            const box = n.held && i > 3 ? around(x, y, narrower, words.length) : boxed(n, x, y);
            return free(box) && !strays(n, box);
        });
        if (at < 0) return false;
        [n.x, n.y] = places[at];
        if (n.held && at > 3) [n.lines, n.half] = [words, narrower];
        return true;
    };
    if (scale.value > 0.85 || props.labels) {
        // A name that an arrow runs over steps aside. Where it cannot, it goes pale.
        const settled = list.filter((n) => !hit(boxed(n))).map((n) => boxed(n));
        for (const n of list.filter((l) => hit(boxed(l)))) {
            n.crossed = !move(n, (box) => !hit(box) && ![...pieces, ...settled, ...markers].some((b) => meet(box, b)));
            settled.push(boxed(n));
        }
        return list;
    }
    const rank = (n: Try) => (startingCenters[n.id] ? 0 : provinces[n.id].center ? 1 : n.type === 'sea' ? 2 : 3);
    const taken = [...pieces, ...markers];
    const free = (box: Box) => box[0] > RIM && box[2] < W - RIM && box[1] > RIM && !hit(box) && !taken.some((t) => meet(box, t));
    return list.filter((n) => !plain.value || (n.type === 'sea' && !strays(n, boxed(n), 0))).sort((a, b) => rank(a) - rank(b)).filter((n) => {
        if (!free(boxed(n)) && (plain.value || !move(n, free))) return false;
        taken.push(boxed(n));
        return true;
    });
});

// ---- looking around ----
const box = useTemplateRef('box');
const zoom = ref(1);
const big = ref(false);
const keyOpen = ref(false);
/** Screen pixels per map unit. Below about 0.9 there is no room for every name. */
const width = ref(1000);
const scale = computed(() => (width.value * zoom.value) / shapes.width || 1);
const furthest = computed(() => (6 * shapes.width) / width.value);
/** Zoomed out all the way, the whole world stands beside the order pad and not behind it. */
const closest = ref(1);
const limit = (z: number) => Math.max(closest.value, Math.min(furthest.value, z));
/** The part of the box that the order pad does not cover. */
const visible = (el: HTMLElement) => el.clientWidth - parseFloat(getComputedStyle(el, '::after').width || '0');
/** A phone, or a map as narrow as one. */
const narrow = () => visible(box.value!) < 700;
/** What the buttons at the bottom take from the view. */
const floor = () => (props.labels || (narrow() && !big.value) ? 0 : narrow() ? 200 : 56);
/** A map lower than its box is centered, so it starts some way down. */
const rise = () => Math.max(0, (box.value!.clientHeight - shapes.height * scale.value - 72) / 2);
/** And one narrower than the free part of its box is centered there. */
const room = ref(1000);
const inset = computed(() => (props.still ? 0 : Math.max(0, (room.value - shapes.width * scale.value) / 2)));
/** Zooms so that the map point under this place in the box stays where it is. */
async function zoomAt(to: number, x: number, y: number) {
    const el = box.value!;
    const [mx, my] = [(el.scrollLeft + x - inset.value) / scale.value, (el.scrollTop + y - rise()) / scale.value];
    zoom.value = limit(to);
    await nextTick();
    el.scrollTo(mx * scale.value + inset.value - x, my * scale.value + rise() - y);
}
async function look(to: number, [x, y]: number[], smooth = false) {
    const el = box.value!;
    zoom.value = limit(to);
    await nextTick();
    el.scrollTo({ left: x * scale.value + inset.value - visible(el) / 2, top: y * scale.value + rise() - (el.clientHeight - floor()) / 2, behavior: smooth && !calm ? 'smooth' : 'auto' });
}
/** Draws back slowly to the whole world, for the end of a game. */
async function glide() {
    const el = box.value!;
    const [from, to] = [zoom.value, closest.value];
    if (calm || document.visibilityState !== 'visible' || from <= to) { await look(0, [800, 400]); return; }
    const start = [(el.scrollLeft + visible(el) / 2 - inset.value) / scale.value, (el.scrollTop + el.clientHeight / 2 - rise()) / scale.value];
    const began = performance.now();
    const frame = async (now: number) => {
        const t = Math.max(0, Math.min(1, (now - began) / 1400));
        const eased = t * t * (3 - 2 * t);
        await look(from * (to / from) ** eased, [start[0] + (800 - start[0]) * eased, start[1] + (400 - start[1]) * eased]);
        if (t < 1 && box.value) gliding = requestAnimationFrame(frame);
    };
    cancelAnimationFrame(gliding);
    gliding = requestAnimationFrame(frame);
}
let gliding = 0;
watch(() => props.focus === 'world', (ending) => { framed = false; if (ending) void glide(); });
/** The paper moves with the map, and arrows at the edges tell where else the picked unit could go. */
const paper = ref('0 0');
const edges = ref<Record<string, string[]>>({});
function moved() {
    const el = box.value;
    if (!el) return;
    paper.value = `${-el.scrollLeft}px ${-el.scrollTop}px`;
    const found: Record<string, string[]> = {};
    if (props.selected && !props.labels) for (const id of props.targets ?? []) {
        const [x, y] = [spot(id)[0] * scale.value + inset.value - el.scrollLeft, spot(id)[1] * scale.value + rise() - el.scrollTop];
        const side = x < 0 ? 'west' : x > visible(el) ? 'east' : y < 0 ? 'north' : y > el.clientHeight - floor() ? 'south' : '';
        if (side) (found[side] ??= []).push(id);
    }
    edges.value = found;
}
watch(() => [props.selected, props.targets, zoom.value], () => void nextTick(moved));
const step = (by: number) => { const el = box.value!; void zoomAt(zoom.value * by, visible(el) / 2, el.clientHeight / 2); };
/** The button in the corner of a phone's map should not sit on a unit: moves the view just enough. */
function aloof([x, y]: number[], spots: number[][], to: number) {
    if (!narrow() || big.value || props.labels) return [x, y];
    const [w, h] = [visible(box.value!) / to / 2, box.value!.clientHeight / to / 2];
    const reach = 80 / to;
    const hidden = spots.filter((s) => s[0] - (x - w) < reach && s[0] > x - w && y + h - s[1] < reach && s[1] < y + h);
    if (!hidden.length) return [x, y];
    const [left, down] = [Math.max(...hidden.map((s) => reach - (s[0] - (x - w)))), Math.max(...hidden.map((s) => reach - (y + h - s[1])))];
    return left < down ? [x - left, y] : [x, y + down];
}
let framed = false;
/** The view to write orders from. */
async function overview() {
    if (props.focus === 'world') { await look(0, [800, 400]); return; }
    // Straight to what has to be decided: a retreat, or where to build.
    const asked = [...(props.selected ? [props.selected] : []), ...(props.targets ?? [])];
    if (asked.length) { await show(asked, false, 1.8); framed = false; return; }
    if (!props.focus?.length) { await look((1.8 * shapes.width) / width.value, [620, 340]); return; }
    await show(props.focus, false, 1.8);
    framed = false;
}
/** Brings these provinces into view: only by moving the map, or by changing the zoom as well. */
async function show(ids: string[], keepZoom = true, nearest = props.labels ? 2.8 : 2.2) {
    const el = box.value;
    let spots = ids.filter((id) => table[id]).map(spot);
    if (!el || !spots.length) return;
    if (!keepZoom) {
        // A power on both sides of the world: closer to where most of it happens beats everything at once and tiny.
        const [w, h] = [visible(el) / 0.95 - 90, (el.clientHeight - floor()) / 0.95 - (narrow() ? 75 : 90)];
        const windows = spots.flatMap(([x]) => spots.map(([, y]) => spots.filter((s) => s[0] >= x && s[0] <= x + w && s[1] >= y && s[1] <= y + h)));
        // Where an enemy is near, a unit counts for more.
        const foes = ids.length > 1 ? props.units.filter((u) => holders.value[ids[0]] && u.power !== holders.value[ids[0]]).map((u) => spot(u.at)) : [];
        const worth = (group: number[][]) => group.reduce((sum, s) => sum + (foes.some((f) => Math.hypot(f[0] - s[0], f[1] - s[1]) < 130) ? 1.6 : 1), 0);
        spots = windows.reduce((a, b) => (worth(b) > worth(a) ? b : a));
        framed = true;
    }
    const [xs, ys] = [spots.map((s) => s[0]), spots.map((s) => s[1])];
    const [left, right, top, bottom] = [Math.min(...xs) - (props.labels ? 78 : 45), Math.max(...xs) + 45, Math.min(...ys) - 45, Math.max(...ys) + (props.labels ? 45 : narrow() ? 62 : 75)];
    const middle = [(left + right) / 2, (top + bottom) / 2];
    if (!keepZoom) { const to = Math.min(visible(el) / (right - left), (el.clientHeight - floor()) / (bottom - top), nearest); await look((to * shapes.width) / width.value, aloof(middle, spots, to)); return; }
    const inView = left * scale.value >= el.scrollLeft && right * scale.value <= el.scrollLeft + visible(el) && top * scale.value >= el.scrollTop && bottom * scale.value <= el.scrollTop + el.clientHeight - floor();
    if (inView) return;
    // A phone draws back until everything fits, but never so far that the names go.
    const whole = Math.min(visible(el) / (right - left), (el.clientHeight - floor()) / (bottom - top));
    const to = narrow() ? Math.min(scale.value, Math.max(whole, 0.87)) : scale.value;
    // If they still do not all fit, as many as possible together with the unit. The rest is pointed at.
    const [w, h] = [visible(el) / to - 70, (el.clientHeight - floor()) / to - 70];
    const best = spots.flatMap(([x]) => spots.map(([, y]) => spots.filter((s) => s[0] >= x && s[0] <= x + w && s[1] >= y && s[1] <= y + h)))
        .filter((group) => group.includes(spots[0])).reduce((a, b) => (b.length > a.length ? b : a), [spots[0]]);
    const center = whole >= to ? middle : [0, 1].map((q) => (Math.min(...best.map((s) => s[q])) + Math.max(...best.map((s) => s[q]))) / 2);
    await look((to * shapes.width) / width.value, center, true);
}
/** A unit picked in the list may be anywhere, so the map goes there. One picked on the map is already in view. */
let fromMap = false;
watch(() => props.selected, async (id) => {
    const here = fromMap;
    fromMap = false;
    await nextTick();
    if (!id || (here && !narrow())) return;
    // What a convoy could reach is far away. The arrows at the edges point there.
    const beside = (props.targets ?? []).filter((to) => (['army', 'fleet'] as const).some((type) => neighbors(type, id).includes(to)));
    void show([id, ...(beside.length ? beside : (props.targets ?? []))]);
});
watch(() => props.pointed, (id) => { if (id && !playing.value) void show([id]); });

let sizes: ResizeObserver;
let measure = () => {};
onMounted(() => {
    if (props.still) return;
    const el = box.value!;
    measure = () => {
        width.value = el.clientWidth;
        room.value = visible(el);
        const outMost = zoom.value === closest.value;
        const margin = props.labels ? 0 : room.value < 700 ? 8 : 16;
        closest.value = Math.min((room.value - 2 * margin) / shapes.width, props.labels ? Infinity : (el.clientHeight - (narrow() && !big.value ? 0 : 72) - margin) / shapes.height) * (shapes.width / width.value);
        if (outMost || zoom.value < closest.value) zoom.value = closest.value;
    };
    measure();
    // A small scene has one thing to show, at any size.
    sizes = new ResizeObserver(() => { measure(); if (props.labels) void show(props.labels, false); });
    sizes.observe(el);
    if (!props.labels) void overview();
    el.addEventListener('wheel', wheel, { passive: false });
    el.addEventListener('touchmove', pinch, { passive: false });
    if (props.after) play();
});
onUnmounted(() => { sizes?.disconnect(); clearTimeout(fading); cancelAnimationFrame(gliding); });

const inBox = (x: number, y: number) => { const r = box.value!.getBoundingClientRect(); return [x - r.left, y - r.top] as const; };
const wheel = (e: WheelEvent) => {
    const close = e.ctrlKey || e.metaKey; // which is also how a trackpad reports a pinch
    if (!close && (props.labels || Math.abs(e.deltaX) > Math.abs(e.deltaY))) return;
    e.preventDefault();
    const turn = Math.max(-100, Math.min(100, e.deltaY * (e.deltaMode ? 33 : 1)));
    void zoomAt(zoom.value * Math.exp(-turn * (close ? 0.006 : 0.0019)), ...inBox(e.clientX, e.clientY));
};
let spread = 0;
const pinch = (e: TouchEvent) => {
    if (e.touches.length !== 2) { spread = 0; return; }
    e.preventDefault();
    const [a, b] = e.touches;
    const now = Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY);
    if (spread) void zoomAt((zoom.value * now) / spread, ...inBox((a.clientX + b.clientX) / 2, (a.clientY + b.clientY) / 2));
    spread = now;
};
async function toggle() {
    const el = box.value!;
    const whole = zoom.value === closest.value;
    big.value = !big.value;
    if (!big.value) keyOpen.value = false;
    await nextTick();
    measure();
    // On a phone held upright the whole world is only a strip, so there it starts taller than that.
    if (whole && big.value && narrow()) await look((el.clientHeight - floor()) / shapes.height * (shapes.width / width.value) * 0.8, [800, 400]);
}
const keys = (e: KeyboardEvent) => {
    const by = { '+': 1.35, '=': 1.35, '-': 1 / 1.35 }[e.key];
    if (by && !e.ctrlKey && !e.metaKey) { e.preventDefault(); step(by); }
    if (e.key !== 'Escape') return;
    if (keyOpen.value) keyOpen.value = false;
    else if (big.value && !props.selected) toggle();
};
/** Dragging with a mouse moves the map. Touch already scrolls it. */
let grip: { x: number; y: number; left: number; top: number; moved: boolean } | null = null;
const grab = (e: PointerEvent) => { grip = e.pointerType === 'mouse' && e.button === 0 ? { x: e.clientX, y: e.clientY, left: box.value!.scrollLeft, top: box.value!.scrollTop, moved: false } : null; };
const drag = (e: PointerEvent) => {
    if (!grip || !(e.buttons & 1)) return;
    const [dx, dy] = [e.clientX - grip.x, e.clientY - grip.y];
    grip.moved ||= Math.hypot(dx, dy) > 5;
    if (grip.moved) box.value!.scrollTo(grip.left - dx, grip.top - dy);
};
const click = (id: string) => {
    if (grip?.moved) return;
    mention(id);
    if (playing.value) { finish(); return; }
    fromMap = true;
    emit('pick', id);
    void nextTick(() => { fromMap = false; });
};
</script>

<template>
    <div class="map" :class="{ still, big, playing }" @keydown="keys">
        <div ref="box" class="scroll" :tabindex="still ? undefined : 0" :role="still ? undefined : 'group'" :aria-label="still ? undefined : 'Map. Arrow keys move it, plus and minus zoom.'" @pointerdown="grab" @pointermove="drag" @scroll.passive="moved">
            <svg ref="drawing" :viewBox="`0 0 ${shapes.width} ${shapes.height}`" preserveAspectRatio="xMidYMid slice" :style="still ? undefined : { width: `${zoom * 100}%`, marginLeft: `${inset}px` }" role="img" :aria-label="still || labels ? 'Map of the game' : 'Map of the world. Every order can also be given in the orders panel.'"
                @mouseleave="info = ''" @dblclick="still || zoomAt(zoom * 1.7, ...inBox($event.clientX, $event.clientY))">
                <defs><pattern id="hatch" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="7" height="7" class="wild" /><path d="M0 0V7" class="stripe" /></pattern></defs>
                <path
                    v-for="a in seas" :key="a.id" :d="a.path" fill-rule="evenodd" :class="['area sea', { target: targets?.includes(a.id) }]" @click="click(a.id)" @mouseenter="tell(a.id)"
                />
                <g class="over"><path v-for="w in still ? [] : [13, 8]" :key="w" :d="coast" class="water" :stroke-width="w" /><path :d="coast" class="coast" /></g>
                <path :d="shapes.scenery.land" fill="url(#hatch)" fill-rule="evenodd" />
                <path
                    v-for="a in lands" :key="a.id" :d="a.path" fill-rule="evenodd" :class="['area', { center: a.isCenter, owned: owners[a.id], target: targets?.includes(a.id) }]"
                    :style="owners[a.id] ? { '--owner': `var(--${owners[a.id]}-land)` } : undefined" @click="click(a.id)" @mouseenter="tell(a.id)"
                />
                <g class="over">
                    <path :d="shapes.closed" class="closed" />
                    <path v-for="(l, i) in shapes.links" :key="i" :d="`M${l[0]}L${l[1]}`" class="link" />
                    <template v-for="id in [...(targets ?? []), ...(selected ? [selected] : [])]" :key="id">
                        <path :d="table[id].path" class="ring under" /><path :d="table[id].path" :class="['ring', { chosen: id === selected }]" />
                    </template>
                    <g v-if="!still && !labels && (posing || scale > 0.5)">
                        <g v-for="a in lands.filter((x) => x.isCenter)" :key="a.id" :class="['tag', { held: owners[a.id], crossed: crossed.has(a.id) }]" :transform="`translate(${a.center})`" :style="owners[a.id] ? { '--owner': `var(--${owners[a.id]})` } : undefined">
                            <path v-if="a.leader" class="leader" :d="`M0 0L${a.leader[0] - a.center![0]} ${a.leader[1] - a.center![1]}`" />
                            <circle v-if="!owners[a.id]" r="4" />
                            <!-- The owner's own unit stands there and says the rest. -->
                            <template v-else-if="holders[a.id] === owners[a.id]"><circle r="6.5" class="badge" /><path v-if="startingCenters[a.id]" :d="star" /><circle v-else r="2.2" class="dot" /></template>
                            <template v-else>
                                <rect :x="startingCenters[a.id] ? -12.5 : -7" y="-7" :width="startingCenters[a.id] ? 25 : 14" height="14" rx="7" />
                                <path v-if="startingCenters[a.id]" :d="star" transform="translate(-5.8 0)" /><path :d="emblems[owners[a.id]]" :transform="`translate(${startingCenters[a.id] ? 0.6 : -5.2} -5.2) scale(0.65)`" />
                            </template>
                        </g>
                    </g>
                    <g v-for="(l, i) in lines.filter((x) => !x.kind.startsWith('move'))" :key="`${l.id} ${l.kind} ${i}`" :class="['pencil', l.kind, { bad: l.bad, faded: !playing && pointed && pointed !== l.id, opening: told && playing }]" :style="{ '--delay': `${l.delay}ms` }">
                        <path class="casing" :d="l.path" pathLength="1" /><path class="lead" :d="l.path" :pathLength="told && playing && l.kind === 'move' ? 1 : undefined" />
                    </g>
                    <text v-for="n in written" :key="n.id" :class="['name', n.type, { crossed: n.crossed }]" :x="n.x" :y="n.y" :style="{ fontSize: `${n.type === 'sea' ? letters * 1.045 : letters}px` }" @click="click(n.id)" @mouseenter="tell(n.id)">
                        <tspan v-for="(l, i) in n.lines" :key="i" :x="n.x" :dy="i ? letters * 1.045 : 0">{{ l }}</tspan>
                    </text>
                    <!-- Over the names, because where a move goes matters more. Support and convoys stay under them. -->
                    <g v-for="(l, i) in lines.filter((x) => x.kind.startsWith('move'))" :key="`${l.id} ${l.kind} ${i}`" :class="['pencil', l.kind, { bad: l.bad, faded: !playing && pointed && pointed !== l.id, opening: told && playing }]" :style="{ '--delay': `${l.delay}ms` }">
                        <path class="casing" :d="l.path" pathLength="1" /><path class="lead" :d="l.path" :pathLength="told && playing && l.kind === 'move' ? 1 : undefined" />
                    </g>
                    <g v-for="(l, i) in lines.filter((x) => x.tip)" :key="`tip ${l.id} ${i}`" :class="['pencil', { bad: l.bad, faded: !playing && pointed && pointed !== l.id, opening: told && playing }]" :style="{ '--delay': `${l.delay}ms` }"><path class="casing tip" :d="l.tip" /><path class="lead tip" :d="l.tip" /><circle v-if="l.power" class="tail" :cx="l.from[0]" :cy="l.from[1]" r="3.6" :fill="`var(--${l.power})`" /></g>
                    <g v-for="p in pieces" :key="p.key" :class="['stand', { out: p.out, gone: p.gone, fresh: p.fresh, ghost: p.ghost }]" :style="{ transform: at(place(p)), '--push': p.push }">
                        <rect v-if="!still" class="hit" x="-18" y="-15" width="36" height="30" @click="click(p.at)" @mouseenter="tell(p.at)" />
                        <g v-if="plain" class="mark" :transform="`scale(${Math.min(3, 0.75 / scale)})`"><rect v-if="p.type === 'army'" x="-5.5" y="-5.5" width="11" height="11" :fill="`var(--${p.power})`" /><circle v-else r="6" :fill="`var(--${p.power})`" /></g>
                        <g v-else :class="{ push: p.push }"><Piece :power="p.power" :type="p.type" :transform="grown > 1 ? `scale(${grown})` : undefined" /><path v-if="p.gone && !told" class="cross" d="M-11-11 11 11M11-11-11 11" /></g>
                    </g>
                    <g v-if="!still" class="frame">
                        <path :d="`M0 0H${W}V${H}H0ZM${RIM} ${RIM}V${H - RIM}H${W - RIM}V${RIM}Z`" fill-rule="evenodd" class="rim" />
                        <path :d="degrees" class="degrees" /><rect :x="RIM" :y="RIM" :width="W - 2 * RIM" :height="H - 2 * RIM" class="neat" /><rect x="0.8" y="0.8" :width="W - 1.6" :height="H - 1.6" class="neat" />
                    </g>
                </g>
            </svg>
        </div>
        <div v-if="!still" class="grain" :style="{ backgroundPosition: paper }" />
        <button v-for="(ids, side) in edges" :key="side" type="button" :class="['edge', side]" :aria-label="`Also possible, out of view: ${ids.map((id) => provinces[id].name).join(', ')}`" @click="show(ids)"><svg viewBox="0 0 20 20"><path d="M7 4 13 10 7 16" /></svg></button>
        <div v-if="!playing && (big ? hint || seal : selected && actions?.length && !labels)" class="dock" :class="{ beside: !big }">
            <p v-if="hint && big" class="hint" aria-live="polite">{{ hint }}</p>
            <div v-if="selected && actions?.length" class="acts" role="group" aria-label="What this unit does">
                <button v-for="a in actions" :key="a.id" type="button" :aria-pressed="a.on" :disabled="a.off" @click="emit('act', a.id)">{{ a.text }}<kbd>{{ a.text[0] }}</kbd></button>
            </div>
            <div v-else-if="seal" class="acts sum"><span>{{ seal.text }}</span><button v-if="more" type="button" @click="emit('next')">Next unit<kbd>N</kbd></button><button v-if="seal.label" type="button" :class="seal.stay ? 'on' : 'wax'" :disabled="seal.off" @click="seal.stay || toggle(); emit('seal')">{{ seal.label }}</button></div>
        </div>
        <button v-if="told && playing" type="button" class="skip" :class="skips" @click="finish">Skip</button>
        <template v-if="!still && !labels">
            <p v-if="info && !hint && !playing" class="info">{{ info }}</p>
            <div class="tools">
                <button type="button" class="more" aria-label="Zoom in" title="Zoom in" :disabled="zoom >= furthest" @click="step(1.4)"><svg viewBox="0 0 20 20"><path d="M10 4V16M4 10H16" /></svg></button>
                <button type="button" class="more" aria-label="Zoom out" title="Zoom out" :disabled="zoom <= closest" @click="step(1 / 1.4)"><svg viewBox="0 0 20 20"><path d="M4 10H16" /></svg></button>
                <button type="button" class="more" aria-label="Show the whole world" title="Whole world" @click="look(0, [800, 400])"><svg viewBox="0 0 20 20"><path d="M10 3A7 7 0 1 0 10 17 7 7 0 1 0 10 3M3 10H17M10 3C6.5 6.5 6.5 13.5 10 17M10 3C13.5 6.5 13.5 13.5 10 17" /></svg></button>
                <button type="button" :aria-pressed="big" :aria-label="big ? undefined : 'Show only the map'" :title="big ? undefined : 'Only the map'" @click="toggle"><template v-if="big">Back to the pad</template><svg v-else viewBox="0 0 20 20"><path d="M3 8V3H8M17 12V17H12M3 3 8 8M17 17 12 12" /></svg></button>
                <button type="button" class="more" :aria-expanded="keyOpen" @click="keyOpen = !keyOpen">Key</button>
            </div>
            <dl v-if="keyOpen" class="key">
                <h3>Units</h3>
                <div><dt><svg viewBox="-16 -9 32 18"><Piece power="FR" type="army" transform="scale(0.78)" /></svg></dt><dd>Army. The letters say whose it is</dd></div>
                <div><dt><svg viewBox="-16 -9 32 18"><Piece power="FR" type="fleet" transform="scale(0.78)" /></svg></dt><dd>Fleet</dd></div>
                <div><dt><svg viewBox="-16 -9 32 18"><rect x="-13" y="-5" width="10" height="10" fill="var(--FR)" stroke="#fff" /><circle cx="8" r="5.6" fill="var(--FR)" stroke="#fff" /></svg></dt><dd>From far away: a square is an army, a disc is a fleet</dd></div>
                <h3>Supply centers</h3>
                <div><dt><svg viewBox="-16 -9 32 18"><circle r="4.5" fill="var(--ink)" stroke="#fff" /></svg></dt><dd>Nobody owns it yet</dd></div>
                <div><dt><svg viewBox="-16 -9 32 18"><circle r="7" fill="var(--FR)" /><path :d="emblems.FR" transform="translate(-5.2 -5.2) scale(0.65)" fill="#fff" /></svg></dt><dd>Owned, with its owner's mark</dd></div>
                <div><dt><svg viewBox="-16 -9 32 18"><rect x="-12.5" y="-7" width="25" height="14" rx="7" fill="var(--FR)" /><path :d="star" transform="translate(-5.8 0)" fill="#fff" /><path :d="emblems.FR" transform="translate(0.6 -5.2) scale(0.65)" fill="#fff" /></svg></dt><dd>With a star: a home center, where the power that began there can build</dd></div>
                <div><dt><svg viewBox="-16 -9 32 18"><circle cx="-8" r="7" fill="var(--FR)" /><path :d="star" transform="translate(-8 0)" fill="#fff" /><circle cx="8" r="7" fill="var(--FR)" /><circle cx="8" r="2.4" fill="#fff" /></svg></dt><dd>Star or dot alone: the same, while its owner's unit stands there</dd></div>
                <h3>Orders</h3>
                <div><dt><svg viewBox="-16 -9 32 18"><path d="M-13 0H11M5-5 11 0 5 5" fill="none" stroke="var(--ink)" stroke-width="5" /><path d="M-13 0H11M5-5 11 0 5 5" fill="none" stroke="var(--pencil)" stroke-width="2.6" /><circle cx="-12" r="3.2" fill="var(--FR)" stroke="#fff" /></svg></dt><dd>Move. Once orders are open, it starts with a dot in the color of its power</dd></div>
                <div><dt><svg viewBox="-16 -9 32 18"><path d="M-13 0H10M10-6V6" fill="none" stroke="var(--ink)" stroke-width="5" /><path d="M-13 0H10M10-6V6" fill="none" stroke="#ff8d7d" stroke-width="2.6" /></svg></dt><dd>Blocked, or without effect</dd></div>
                <div><dt><svg viewBox="-16 -9 32 18"><path d="M-13 0H13" stroke="var(--ink)" stroke-width="5.6" stroke-linecap="round" /><path d="M-12 0H13" stroke="var(--pencil)" stroke-width="3" stroke-linecap="round" stroke-dasharray="0.5 6" /></svg></dt><dd>Support</dd></div>
                <div><dt><svg viewBox="-16 -9 32 18"><path d="M-13 0H13" stroke="var(--ink)" stroke-width="5.6" stroke-linecap="round" /><path d="M-12 0H13" stroke="var(--pencil)" stroke-width="3" stroke-linecap="round" stroke-dasharray="7 6" /></svg></dt><dd>Convoy</dd></div>
                <h3>Borders</h3>
                <div><dt><svg viewBox="-16 -9 32 18"><path d="M-14 0H14" stroke="var(--ink)" stroke-width="3.4" /></svg></dt><dd>Cannot be crossed</dd></div>
                <div><dt><svg viewBox="-16 -9 32 18"><path d="M-14 0H14" stroke="var(--ink)" stroke-width="2" stroke-dasharray="3 3" /></svg></dt><dd>Linked across a gap</dd></div>
                <div><dt><svg viewBox="-16 -9 32 18"><rect x="-14" y="-8" width="28" height="16" fill="url(#hatch)" /></svg></dt><dd>Land nobody can enter</dd></div>
            </dl>
        </template>
    </div>
</template>

<style scoped>
.map { position: relative; height: 100%; background: var(--sea); }
.scroll { display: flex; height: 100%; overflow: auto; scrollbar-width: none; user-select: none; touch-action: pan-x pan-y; }
.scroll:focus-visible { outline-offset: -3px; }
/* Room to scroll the far side of the map out from under the order pad. */
.scroll::after { content: ''; flex: none; width: var(--covered, 0px); }
.still .scroll { overflow: hidden; }
.scroll > svg { display: block; flex: none; margin: auto 0; }
/* And the south out from under the buttons. */
.map:not(.still) .scroll > svg { box-sizing: content-box; padding-bottom: 4.5rem; }
.still .scroll > svg { width: 100%; height: 100%; }
.wild { fill: var(--wild); }
.stripe { stroke: rgb(255 255 255 / 0.13); stroke-width: 3; }
.water { fill: none; stroke: #cfe3df; stroke-opacity: 0.075; stroke-linejoin: round; }
.coast { fill: none; stroke: #15303b; stroke-width: 3; stroke-linejoin: round; }
.area { --base: var(--land); fill: var(--base); stroke: #75847b; stroke-width: 0.9; cursor: pointer; transition: fill 0.7s; }
.still .area { cursor: default; }
.area.sea { fill: var(--sea); stroke: rgb(255 255 255 / 0.2); }
.area.center { --base: var(--center); }
.area.owned { --base: var(--owner); }
/* Lit, and still in its owner's color: whose land it is matters most when choosing where to go. */
.area.target { fill: color-mix(in oklab, #fff 34%, var(--base)); transition: none; }
.area.sea.target { fill: color-mix(in oklab, #fff 20%, var(--sea)); }
.over { pointer-events: none; }
/* A piece or a name stands for its own province, wherever on the map it reaches. */
.map:not(.still) :is(.hit, .name) { pointer-events: auto; cursor: pointer; }
.hit { fill: transparent; }
.mark :is(rect, circle) { stroke: #fff; stroke-width: 1.4; }
.tail { stroke: #fff; stroke-width: 1.3; }
.closed { fill: none; stroke: var(--ink); stroke-width: 3.2; }
.link { stroke: #e9eee0; stroke-width: 1.8; stroke-dasharray: 3 3; }
.ring { fill: none; stroke: var(--pencil); stroke-width: 2.4; stroke-dasharray: 6 3.5; }
.ring.under { stroke: var(--ink); stroke-width: 4.4; stroke-dasharray: none; }
.ring.chosen { stroke-width: 3; stroke-dasharray: none; }
.name { font: 600 11px var(--text); text-anchor: middle; fill: var(--ink); paint-order: stroke; stroke: rgb(240 243 230 / 0.8); stroke-width: 2.6px; stroke-linejoin: round; }
.name { transition: opacity 0.3s; }
.name.crossed { opacity: 0.35; }
.name.sea { font: italic 500 11.5px var(--display); fill: #bdd8da; stroke: var(--sea); }
.tag circle { fill: var(--ink); stroke: #eef1e4; stroke-width: 1.4; }
.tag rect { fill: var(--owner); stroke: #fff; stroke-width: 1.1; }
.tag path { fill: #fff; }
.tag .badge { fill: var(--owner); stroke: #fff; stroke-width: 1.1; }
.tag .dot { fill: #fff; stroke: none; }
.tag { transition: opacity 0.3s; }
.tag.crossed { opacity: 0.3; }
.tag .leader { fill: none; stroke: #eef1e4; stroke-width: 1.2; }
.rim { fill: #dfe2d0; }
.degrees { fill: none; stroke: #15303b; stroke-width: 4; }
.neat { fill: none; stroke: #15303b; stroke-width: 1.6; }
.stand { transition: transform 0.75s cubic-bezier(0.45, 0.05, 0.25, 1), opacity 0.5s; }
.out :deep(.top) { stroke: var(--pencil); stroke-dasharray: 3 2; }
.gone { opacity: 0.45; }
.playing .gone { opacity: 0; }
.ghost { opacity: 0.8; }
.ghost :deep(.top) { stroke: var(--pencil); stroke-dasharray: 3 2; }
.cross { stroke: #ff8d7d; stroke-width: 4; stroke-linecap: round; }
.fresh .piece { animation: land 0.45s cubic-bezier(0.2, 0.9, 0.3, 1.3); }
.push { animation: push 0.75s ease-in-out; }
.pencil path { fill: none; stroke-linecap: round; stroke-linejoin: round; }
.pencil { transition: opacity 0.15s; }
.casing { stroke: var(--ink); stroke-width: 6.4; }
.lead { stroke: var(--pencil); stroke-width: 3.2; }
.support .lead { stroke-dasharray: 0.5 6; }
.convoy .lead { stroke-dasharray: 9 6; }
.promised { opacity: 0.75; }
.promised .lead { stroke-dasharray: 3 6; }
.bad .lead { stroke: #ff8d7d; }
.faded { opacity: 0.16; }
/* Moves are drawn from start to end. Supports and convoys are dashed already, so they fade in. */
.opening { animation: appear 0.3s var(--delay) backwards; }
.opening.move path:not(.tip) { stroke-dasharray: 1; animation: draw 0.5s var(--delay) ease-out backwards; }
.opening .tip { animation: appear 0.15s calc(var(--delay) + 0.4s) backwards; }
@keyframes appear { from { opacity: 0; } }
@keyframes draw { from { stroke-dashoffset: 1; } to { stroke-dashoffset: 0; } }
@keyframes push { 45% { transform: var(--push); } }
@keyframes land { from { transform: translateY(-14px) scale(1.4); opacity: 0; } }
/* A little tooth, as on printed paper. */
.grain { position: absolute; inset: 0; pointer-events: none; opacity: 0.16; mix-blend-mode: multiply; background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='220' height='220'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='.8' numOctaves='3' stitchTiles='stitch'/%3E%3CfeColorMatrix values='0 0 0 0 .1 0 0 0 0 .12 0 0 0 0 .1 0 0 0 1.4 -.45'/%3E%3C/filter%3E%3Crect width='220' height='220' filter='url(%23n)'/%3E%3C/svg%3E"); }
.edge { position: absolute; display: grid; place-items: center; width: 2.75rem; min-height: 2.75rem; padding: 0; border: 0; background: none; }
.edge svg { width: 1.9rem; padding: 0.3rem; border-radius: 50%; fill: none; stroke: var(--ink); stroke-width: 2.6; stroke-linecap: round; stroke-linejoin: round; background: var(--pencil); box-shadow: 0 1px 4px rgb(8 28 36 / 0.5); }
.edge.east { right: calc(var(--covered, 0px) + 0.2rem); top: 38%; }
.edge.west { left: 0.2rem; top: 38%; }
.edge.west svg { rotate: 180deg; }
.edge.north { left: calc(50% - var(--covered, 0px) / 2 - 1.4rem); top: 0.2rem; }
.edge.north svg { rotate: -90deg; }
.edge.south { left: calc(50% - var(--covered, 0px) / 2 - 1.4rem); bottom: 0.6rem; }
.edge.south svg { rotate: 90deg; }
.big .edge.south { bottom: 12.5rem; }
.tools { position: absolute; left: 1rem; bottom: 1rem; display: flex; border-radius: 3px; background: var(--paper); box-shadow: 0 1px 5px rgb(8 28 36 / 0.45); }
.tools button { display: grid; place-items: center; min-width: 2.75rem; padding: 0 0.6rem; border: 0; border-radius: 3px; font-size: 0.94rem; }
.tools button + button { border-left: 1px solid var(--rule); border-radius: 0 3px 3px 0; }
.tools svg { width: 1.25rem; fill: none; stroke: var(--ink); stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
.info, .hint { margin: 0; max-width: calc(100% - var(--covered, 0px) - 2rem); padding: 0.35rem 0.7rem; font-weight: 500; font-size: 0.94rem; border-radius: 3px; background: var(--paper); pointer-events: none; box-shadow: 0 1px 5px rgb(8 28 36 / 0.45); }
.info { position: absolute; left: 1rem; bottom: 4.4rem; }
.dock { position: absolute; left: 50%; bottom: 1rem; translate: -50%; display: grid; justify-items: center; gap: 0.5rem; width: max-content; max-width: calc(100% - 2rem); pointer-events: none; }
.dock .hint { max-width: 100%; }
.dock.beside { left: calc(50% - var(--covered, 0px) / 2); bottom: 1rem; }
kbd { display: inline-grid; place-items: center; min-width: 1.3em; margin-left: 0.5rem; font: 500 0.78rem/1.35 var(--text); text-transform: uppercase; border: 1px solid; border-radius: 3px; opacity: 0.65; }
@media (pointer: coarse) { kbd { display: none; } }
.dock .acts { pointer-events: auto; }
.sum { align-items: center; gap: 0.9rem; padding: 0.4rem 0.4rem 0.4rem 0.9rem; font-weight: 500; }
.acts .wax { color: #fff; background: var(--wax); border-radius: 999px; }
.acts { display: flex; border-radius: 3px; background: var(--paper); box-shadow: 0 1px 5px rgb(8 28 36 / 0.45); }
.acts button { border: 0; padding-inline: 1rem; white-space: nowrap; }
.acts [aria-pressed='true'], .acts .on { color: #fff; background: var(--ink); }
.skip { position: absolute; left: calc(50% - var(--covered, 0px) / 2); top: 1rem; translate: -50%; color: #fff; background: rgb(16 40 50 / 0.82); border-color: transparent; }
.map:not(.big) .skip.always { display: none; }
.skip:hover:not(:disabled) { background: rgb(16 40 50); }
.key { position: absolute; left: 1rem; max-width: min(26rem, calc(100% - 2rem)); bottom: 4.4rem; max-height: calc(100% - 5.4rem); overflow-y: auto; margin: 0; padding: 0.7rem 1rem; display: grid; gap: 0.35rem; font-size: 0.94rem; background: var(--paper); border-radius: 3px; box-shadow: 0 1px 8px rgb(8 28 36 / 0.5); }
.key h3 { margin-top: 0.4rem; }
.key h3:first-child { margin-top: 0; }
.key div { display: flex; align-items: center; gap: 0.7rem; }
.key dt { flex: none; width: 2.6rem; }
.key svg { display: block; }
.key dd { margin: 0; }
/* A phone has little map to spare: pinching zooms, and the rest waits until only the map is shown. */
@media (max-width: 40rem), (max-width: 56rem) and (orientation: portrait) { .dock.beside { display: none; } }
@media (max-width: 40rem) {
    .map:not(.big) .more { display: none; }
    .info { bottom: 1rem; left: 4.6rem; max-width: calc(100% - 5.6rem); }
    .big .info { bottom: 4.4rem; left: 1rem; }
    .dock { bottom: 4.6rem; }
    .map:not(.big) .skip.phone { display: none; }
    .skip { left: auto; right: 1rem; top: auto; bottom: 1rem; translate: none; }
}
@media (prefers-reduced-motion: reduce) { .stand, .area { transition: none; } .push, .fresh .piece, .opening, .opening path { animation: none !important; stroke-dasharray: revert-layer; } }
</style>
