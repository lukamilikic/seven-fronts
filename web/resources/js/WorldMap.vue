<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useTemplateRef } from 'vue';
import { failed, powers, provinces, startingCenters, type Order, type Report, type Unit } from './board.ts';
import shapes from './map-shapes.json';
import Piece from './Piece.vue';

const props = defineProps<{
    units: Unit[];
    dislodged?: Unit[];
    centers: Record<string, string>;
    orders?: Order[];
    results?: Report[] | null;
    selected?: string | null;
    targets?: string[];
    focus?: string;
    still?: boolean;
    /** For a small scene: full names in these places, and nothing else written on the map. */
    labels?: Record<string, number[]>;
}>();
const emit = defineEmits<{ pick: [province: string] }>();

type Shape = { path: string; spot: number[]; room: number };
const areas = Object.entries(shapes.provinces as Record<string, Shape>).map(([id, shape]) => {
    const { name, type, center } = provinces[id];
    const lines = shape.room > 21 ? name.split(' ') : [name];
    const fits = Math.max(...lines.map((l) => l.length)) * 2.9 < shape.room * 1.25;
    return { id, ...shape, name, type, center, lines: fits ? lines : [id] };
});
const shapeOf = (id: string) => (shapes.provinces as Record<string, Shape>)[id];
const spot = (id: string) => shapeOf(id).spot;
const occupied = computed(() => new Set(props.units.map((u) => u.at)));
const info = ref('');
const tell = (id: string) => {
    const p = provinces[id];
    const owner = props.centers[id];
    const home = startingCenters[id];
    const held = owner ? `, held by ${powers[owner].name}` : ', neutral supply center';
    info.value = p.name + (home ? `, starting center of ${powers[home].name}` : '') + (p.center ? (home && home === owner ? '' : held) : p.type === 'sea' ? '' : `, ${p.type === 'land' ? 'inland' : 'coast'}`);
};

/** Beside the unit, or above the name. */
const mark = (a: (typeof areas)[number]) => [a.spot[0] + (occupied.value.has(a.id) ? 21 : 0), a.spot[1] - (occupied.value.has(a.id) ? 9 : 11 + (a.lines.length - 1) * 6)];
const star = `M${Array.from({ length: 10 }, (_, i) => [0, 1].map((q) => ((i % 2 ? 2.7 : 6.2) * Math.sin((i * Math.PI) / 5 - (q * Math.PI) / 2)).toFixed(2)).join(' ')).join('L')}Z`;

/** Pencil lines for the player's drafts, or for everybody's orders once revealed. A failed move ends in a bar, not an arrowhead. */
const lines = computed(() => {
    const list = props.results ? props.results.map((r) => ({ ...r.order, bad: failed(r) })) : (props.orders ?? []).map((o) => ({ ...o, bad: false }));
    return list.flatMap((o) => {
        if ((o.action === 'move' || o.action === 'retreat') && o.to) return [{ kind: 'move', bad: o.bad, ...course(o.at, o.to) }];
        if ((o.action === 'support' || o.action === 'convoy') && o.from && o.to !== undefined) {
            // Someone else's move is only a promise until the orders open, so it is drawn faintly.
            const promised = !props.results && o.to && !list.some((m) => m.at === o.from) ? [{ kind: 'move promised', bad: false, ...course(o.from, o.to) }] : [];
            return [...promised, { kind: o.action, bad: o.bad, ...bend(spot(o.at), o.to ? course(o.from, o.to).middle : spot(o.from), o.to ? 5 : 17) }];
        }
        return [];
    }).map(({ kind, bad, from, middle, to, control }) => {
        const angle = Math.atan2(to[1] - control[1], to[0] - control[0]);
        const wing = (turn: number, size: number) => `${(to[0] + size * Math.cos(angle + turn)).toFixed(1)} ${(to[1] + size * Math.sin(angle + turn)).toFixed(1)}`;
        const tip = !kind.startsWith('move') ? '' : bad ? `M${wing(Math.PI / 2, 6)}L${wing(-Math.PI / 2, 6)}` : `M${wing(2.55, 8)}L${to}L${wing(-2.55, 8)}`;
        return { kind, bad, path: `M${from}Q${control} ${to}`, tip, middle };
    });
});
/** An empty province has its name in the middle, so the arrow stops further out. */
const course = (from: string, to: string) => bend(spot(from), spot(to), occupied.value.has(to) ? 15 : 23);
/** A slightly curved line that stops short of both ends, so units and opposite moves stay readable. */
function bend(a: number[], b: number[], stop: number) {
    const length = Math.hypot(b[0] - a[0], b[1] - a[1]) || 1;
    const [ux, uy] = [(b[0] - a[0]) / length, (b[1] - a[1]) / length];
    const cut = (d: number) => Math.min(d, length / 3);
    const from = [a[0] + ux * cut(15), a[1] + uy * cut(15)];
    const to = [b[0] - ux * cut(stop), b[1] - uy * cut(stop)];
    const at = (rise: number) => [(from[0] + to[0]) / 2 - uy * length * rise, (from[1] + to[1]) / 2 + ux * length * rise];
    return { from, to, control: at(0.12), middle: at(0.06) };
}

// ---- looking around ----
const box = useTemplateRef('box');
const steps = [1, 1.5, 2, 3, 4.5, 7];
const zoom = ref(1);
/** The part of the box that the order pad does not cover. */
const visible = (el: HTMLElement) => el.clientWidth - parseFloat(getComputedStyle(el, '::after').width || '0');
async function setZoom(to: number, center?: number[]) {
    const el = box.value!;
    const unit = (el.clientWidth * zoom.value) / shapes.width;
    const [x, y] = center ?? [(el.scrollLeft + visible(el) / 2) / unit, (el.scrollTop + el.clientHeight / 2) / unit];
    zoom.value = to;
    await nextTick();
    const next = (el.clientWidth * to) / shapes.width;
    el.scrollTo(x * next - visible(el) / 2, y * next - el.clientHeight / 2);
}
const step = (by: number) => setZoom(steps[Math.max(0, Math.min(steps.length - 1, steps.indexOf(zoom.value) + by))]);
onMounted(() => {
    if (props.still) return;
    // Open where names are readable: about 1.8 pixels per map unit. A small scene fills a wide screen better from closer by.
    const ideal = ((props.labels && box.value!.clientWidth > 800 ? 3.4 : 1.8) * shapes.width) / box.value!.clientWidth;
    setZoom(steps.reduce((best, s) => (Math.abs(s - ideal) < Math.abs(best - ideal) ? s : best)), props.focus ? spot(props.focus) : [720, 330]);
});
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
    tell(id);
    emit('pick', id);
};
</script>

<template>
    <div class="map" :class="{ still }">
        <div ref="box" class="scroll" @pointerdown="grab" @pointermove="drag">
            <svg :viewBox="`0 0 ${shapes.width} ${shapes.height}`" preserveAspectRatio="xMidYMid slice" :style="still ? undefined : { width: `${zoom * 100}%` }" role="img" :aria-label="still || labels ? 'Map of the game' : 'Map of the world. Every order can also be given in the orders panel.'">
                <path :d="shapes.scenery.land" class="wild" fill-rule="evenodd" />
                <path
                    v-for="a in areas" :key="a.id" :d="a.path" fill-rule="evenodd" :class="['area', a.type, { center: a.center, owned: centers[a.id], target: targets?.includes(a.id) }]"
                    :style="centers[a.id] ? { '--owner': `var(--${centers[a.id]})` } : undefined" @click="click(a.id)" @mouseenter="tell(a.id)"
                />
                <g class="over">
                    <path :d="shapes.closed" class="closed" />
                    <path v-for="(l, i) in shapes.links" :key="i" :d="`M${l[0]}L${l[1]}`" class="link" />
                    <template v-for="id in [...(targets ?? []), ...(selected ? [selected] : [])]" :key="id">
                        <path :d="shapeOf(id).path" class="ring under" /><path :d="shapeOf(id).path" :class="['ring', { chosen: id === selected }]" />
                    </template>
                    <text v-for="(at, id) in labels ?? {}" :key="id" :class="provinces[id].type" :x="at[0]" :y="at[1]">{{ provinces[id].name }}</text>
                    <template v-if="!still && !labels">
                        <g v-for="a in areas.filter((x) => x.center)" :key="a.id" class="dot" :transform="`translate(${mark(a)})`">
                            <path v-if="startingCenters[a.id]" :d="star" /><circle v-else r="3" />
                        </g>
                        <text v-for="a in areas" :key="a.id" :class="a.type" :x="a.spot[0]" :y="a.spot[1] + (occupied.has(a.id) ? 25 : 4 - (a.lines.length - 1) * 6)">
                            <tspan v-for="(l, i) in a.lines" :key="i" :x="a.spot[0]" :dy="i ? 12 : 0">{{ l }}</tspan>
                        </text>
                    </template>
                    <Piece v-for="u in units" :key="u.at" :power="u.power" :type="u.type" :transform="`translate(${spot(u.at)})`" />
                    <Piece v-for="u in dislodged ?? []" :key="u.at" class="out" :power="u.power" :type="u.type" :transform="`translate(${spot(u.at)[0] + 13} ${spot(u.at)[1] + 13})`" />
                    <g v-for="(l, i) in lines" :key="i" :class="['pencil', l.kind, { bad: l.bad }]">
                        <path class="casing" :d="l.path + l.tip" /><path class="lead" :d="l.path" /><path v-if="l.tip" class="lead tip" :d="l.tip" />
                    </g>
                </g>
            </svg>
        </div>
        <div v-if="!still && !labels" class="tools">
            <button type="button" aria-label="Zoom in" :disabled="zoom === steps.at(-1)" @click="step(1)">+</button>
            <button type="button" aria-label="Zoom out" :disabled="zoom === steps[0]" @click="step(-1)">−</button>
            <p v-if="info">{{ info }}</p>
        </div>
    </div>
</template>

<style scoped>
.map { position: relative; height: 100%; background: var(--sea); }
.scroll { display: flex; height: 100%; overflow: auto; scrollbar-width: none; user-select: none; }
/* Room to scroll the far side of the map out from under the order pad. */
.scroll::after { content: ''; flex: none; width: var(--covered, 0px); }
.still .scroll { overflow: hidden; }
svg { display: block; flex: none; margin: auto 0; }
.still svg { width: 100%; height: 100%; }
.wild { fill: var(--wild); }
.area { fill: var(--land); stroke: #7d918c; stroke-width: 0.8; cursor: pointer; }
.still .area { cursor: default; }
.area.sea { fill: var(--sea); stroke: rgb(255 255 255 / 0.22); }
.area.center { fill: var(--center); }
.area.owned { fill: color-mix(in oklab, var(--owner) 55%, var(--land)); }
.area.target { fill: color-mix(in oklab, var(--pencil) 38%, var(--land)); }
.area.sea.target { fill: color-mix(in oklab, var(--pencil) 24%, var(--sea)); }
.over { pointer-events: none; }
.closed { fill: none; stroke: var(--ink); stroke-width: 3.2; }
.link { stroke: #e9eee0; stroke-width: 1.8; stroke-dasharray: 3 3; }
.ring { fill: none; stroke: var(--pencil); stroke-width: 1.8; stroke-dasharray: 5 3.5; }
.ring.under { stroke: var(--ink); stroke-width: 3.4; stroke-dasharray: none; }
.ring.chosen { stroke-width: 3; stroke-dasharray: none; }
text { font: 600 11px var(--text); text-anchor: middle; fill: var(--ink); paint-order: stroke; stroke: rgb(236 239 224 / 0.75); stroke-width: 2.6px; stroke-linejoin: round; }
text.sea { font: italic 500 11.5px var(--display); fill: #b4d0d3; stroke: var(--sea); }
.dot { fill: var(--ink); stroke: #eef1e4; stroke-width: 1; }
.out :deep(.top) { stroke: var(--pencil); stroke-dasharray: 3 2; }
.pencil path { fill: none; stroke-linecap: round; stroke-linejoin: round; }
.casing { stroke: var(--ink); stroke-width: 6.4; }
.lead { stroke: var(--pencil); stroke-width: 3.2; }
.support .lead { stroke-dasharray: 0.5 6; }
.convoy .lead { stroke-dasharray: 9 6; }
.promised { opacity: 0.6; }
.bad .lead { stroke: #ff8d7d; }
.tools { position: absolute; left: 1rem; right: 1rem; bottom: 1rem; display: flex; align-items: center; gap: 0.4rem; pointer-events: none; }
.tools > * { pointer-events: auto; margin: 0; background: var(--paper); }
.tools p { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; padding: 0.35rem 0.7rem; font-weight: 500; font-size: 0.94rem; border-radius: 3px; }
.tools button { flex: none; width: 2.75rem; padding: 0; font-size: 1.4rem; line-height: 1; border-color: transparent; }
.tools button:disabled { opacity: 1; color: var(--line); }
</style>
