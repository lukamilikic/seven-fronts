<script setup lang="ts">
import { computed, onMounted, ref, useTemplateRef } from 'vue';
import { failed, powers, provinces, type Order, type Report, type Unit } from './board.ts';
import shapes from './map-shapes.json';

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
}>();
const emit = defineEmits<{ pick: [province: string] }>();

type Shape = { path: string; spot: number[]; room: number };
const areas = Object.entries(shapes.provinces as Record<string, Shape>).map(([id, shape]) => {
    const { name, type, center } = provinces[id];
    const lines = shape.room > 21 ? name.split(' ') : [name];
    const fits = Math.max(...lines.map((l) => l.length)) * 2.9 < shape.room * 1.25;
    return { id, ...shape, name, type, center, lines: fits ? lines : [id] };
});
const spot = (id: string) => (shapes.provinces as Record<string, Shape>)[id].spot;
const occupied = computed(() => new Set(props.units.map((u) => u.at)));
const info = ref('');
const tell = (id: string) => {
    const p = provinces[id];
    const owner = props.centers[id];
    info.value = p.name + (p.center ? (owner ? `, supply center of ${powers[owner].name}` : ', neutral supply center') : p.type === 'sea' ? '' : `, ${p.type === 'land' ? 'inland' : 'coast'}`);
};

/** Lines for the player's drafts, or for everybody's orders once revealed. */
const arrows = computed(() => {
    const list = props.results ? props.results.map((r) => ({ ...r.order, bad: failed(r) })) : (props.orders ?? []).map((o) => ({ ...o, bad: false }));
    return list.flatMap((o) => {
        if ((o.action === 'move' || o.action === 'retreat') && o.to) return [{ kind: 'move', bad: o.bad, a: spot(o.at), b: spot(o.to) }];
        if ((o.action === 'support' || o.action === 'convoy') && o.from && o.to !== undefined) {
            const [f, t] = [spot(o.from), spot(o.to ?? o.from)];
            return [{ kind: o.action, bad: o.bad, a: spot(o.at), b: [(f[0] + t[0]) / 2, (f[1] + t[1]) / 2] }];
        }
        return [];
    }).map(({ kind, bad, a, b }) => {
        const len = Math.hypot(b[0] - a[0], b[1] - a[1]) || 1;
        const cut = (d: number) => Math.min(d, len / 3) / len;
        const at = (from: number[], to: number[], d: number) => from.map((v, i) => Math.round(v + (to[i] - v) * cut(d))).join(' ');
        return { kind, bad, path: `M${at(a, b, 13)}L${at(b, a, kind === 'move' ? 13 : 2)}` };
    });
});

const box = useTemplateRef('box');
const zoom = ref(1);
const steps = [1, 1.5, 2, 3, 4.5];
async function setZoom(to: number, center?: number[]) {
    const el = box.value!;
    const middle = center ?? [((el.scrollLeft + el.clientWidth / 2) / el.scrollWidth) * shapes.width, ((el.scrollTop + el.clientHeight / 2) / el.scrollHeight) * shapes.height];
    zoom.value = to;
    await new Promise(requestAnimationFrame);
    el.scrollTo((middle[0] / shapes.width) * el.scrollWidth - el.clientWidth / 2, (middle[1] / shapes.height) * el.scrollHeight - el.clientHeight / 2);
}
const step = (by: number) => setZoom(steps[Math.max(0, Math.min(steps.length - 1, steps.indexOf(zoom.value) + by))]);
onMounted(() => {
    if (!props.still && box.value!.clientWidth < 700) setZoom(3, props.focus ? spot(props.focus) : [720, 330]);
});
</script>

<template>
    <div class="map">
        <div ref="box" class="scroll" :class="{ still }">
            <svg :viewBox="`0 0 ${shapes.width} ${shapes.height}`" :style="{ width: `${zoom * 100}%` }" role="img" aria-label="Map of the world. Every order can also be given in the orders panel.">
                <defs>
                    <marker v-for="m in ['good', 'bad']" :id="`tip-${m}`" :key="m" viewBox="0 0 8 8" refX="6" refY="4" markerWidth="4.5" markerHeight="4.5" orient="auto"><path d="M0 0L8 4L0 8Z" :class="m" /></marker>
                </defs>
                <path :d="shapes.scenery.land" class="wild" fill-rule="evenodd" />
                <path
                    v-for="a in areas" :key="a.id" :d="a.path" fill-rule="evenodd" :class="['area', a.type, { center: a.center, target: targets?.includes(a.id), selected: selected === a.id }]"
                    :style="centers[a.id] ? { '--owner': `var(--${centers[a.id]})` } : undefined" @click="tell(a.id); emit('pick', a.id)" @mouseenter="tell(a.id)"
                />
                <g class="over">
                    <path :d="shapes.closed" class="closed" />
                    <path v-for="(l, i) in shapes.links" :key="i" :d="`M${l[0]}L${l[1]}`" class="link" />
                    <text v-for="a in areas" :key="a.id" :class="a.type" :x="a.spot[0]" :y="a.spot[1] + (occupied.has(a.id) ? 24 : 4 - (a.lines.length - 1) * 6)">
                        <tspan v-for="(l, i) in a.lines" :key="i" :x="a.spot[0]" :dy="i ? 12 : 0">{{ l }}</tspan>
                    </text>
                    <circle v-for="a in areas.filter((x) => x.center)" :key="a.id" class="dot" :cx="a.spot[0] + (occupied.has(a.id) ? 17 : 0)" :cy="a.spot[1] - (occupied.has(a.id) ? 9 : 11 + (a.lines.length - 1) * 6)" r="3" />
                    <g v-for="u in units" :key="u.at" class="unit" :transform="`translate(${spot(u.at)[0]} ${spot(u.at)[1]})`" :style="{ '--owner': `var(--${u.power})` }">
                        <rect v-if="u.type === 'army'" x="-10" y="-10" width="20" height="20" rx="3" />
                        <path v-else d="M-13-4H13L8 9H-8ZM-2-4V-13L7-4Z" />
                    </g>
                    <g v-for="u in dislodged ?? []" :key="u.at" class="unit out" :transform="`translate(${spot(u.at)[0] + 13} ${spot(u.at)[1] + 13})`" :style="{ '--owner': `var(--${u.power})` }">
                        <rect v-if="u.type === 'army'" x="-10" y="-10" width="20" height="20" rx="3" />
                        <path v-else d="M-13-4H13L8 9H-8ZM-2-4V-13L7-4Z" />
                    </g>
                    <path v-for="(a, i) in arrows" :key="i" :d="a.path" :class="['arrow', a.kind, { bad: a.bad }]" :marker-end="a.kind === 'move' ? `url(#tip-${a.bad ? 'bad' : 'good'})` : undefined" />
                </g>
            </svg>
        </div>
        <div v-if="!still" class="tools">
            <p aria-live="off">{{ info || 'Pick a province to see its name.' }}</p>
            <button type="button" aria-label="Zoom out" :disabled="zoom === steps[0]" @click="step(-1)">−</button>
            <button type="button" aria-label="Zoom in" :disabled="zoom === steps.at(-1)" @click="step(1)">+</button>
        </div>
    </div>
</template>

<style scoped>
.map { position: relative; }
.scroll { overflow: auto; max-height: calc(100vh - 8.5rem); max-height: calc(100dvh - 8.5rem); }
.scroll.still { overflow: hidden; max-height: none; }
svg { display: block; font-family: inherit; }
.wild { fill: var(--wild); }
.area { fill: var(--land); stroke: var(--line); stroke-width: 0.8; cursor: pointer; }
.still .area { cursor: default; }
.area.sea { fill: var(--sea); stroke: #9fb8c2; }
.area.center { fill: color-mix(in oklab, var(--owner, #cfc7ae) 42%, var(--land)); }
.area.target { fill: var(--pick); stroke: var(--seal); stroke-width: 1.4; }
.area.selected { stroke: var(--ink); stroke-width: 3; }
.over { pointer-events: none; }
.closed { fill: none; stroke: var(--ink); stroke-width: 3; }
.link { stroke: var(--ink); stroke-width: 1.6; stroke-dasharray: 3 3; }
text { font-size: 11.5px; font-weight: 500; text-anchor: middle; fill: var(--ink); paint-order: stroke; stroke: rgb(255 255 255 / 0.65); stroke-width: 2px; }
text.sea { font-style: italic; fill: #38616f; stroke: none; }
.dot { fill: var(--ink); stroke: #fff; }
.unit { fill: var(--owner); stroke: #fff; stroke-width: 2; stroke-linejoin: round; }
.unit.out { stroke: var(--seal); stroke-dasharray: 3 2; }
.arrow { fill: none; stroke: var(--ink); stroke-width: 3; }
.arrow.support { stroke-width: 2; stroke-dasharray: 2 4; }
.arrow.convoy { stroke-width: 2.4; stroke: #2b6f86; stroke-dasharray: 8 4; }
.arrow.bad { stroke: var(--seal); }
marker .good { fill: var(--ink); }
marker .bad { fill: var(--seal); }
.tools { display: flex; align-items: center; gap: 0.4rem; padding: 0.4rem 0.8rem; }
.tools p { flex: 1; margin: 0; }
.tools button { width: 2.5rem; height: 2.5rem; padding: 0; font-size: 1.4rem; line-height: 1; }
</style>
