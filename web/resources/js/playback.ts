// Plays a turn on the map: the orders open, the pieces move, and the provinces change hands.
import { computed, onUnmounted, ref, watch } from 'vue';
import { lands, spot, within } from './arrows.ts';
import { startingCenters, type Order, type Report, type Unit } from './board.ts';
import type { After } from './explain.ts';

export const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
export const at = ([x, y]: number[]) => `translate(${x}px, ${y}px)`;

export interface Board { units: Unit[]; dislodged?: Unit[]; orders?: Order[]; results?: Report[] | null; after?: After | null; still?: boolean }
/** What the map does when a turn starts to play, when it is over, and when the results are gone again. */
export interface Stage { starts: () => void; over: () => void; cleared: () => void }
export interface Shown { key: string; at: string; power: string; type: Unit['type']; where: number[]; out?: boolean; gone?: boolean; fresh?: boolean; ghost?: boolean; push?: string }

export function usePlayback(props: Board, { starts, over, cleared }: Stage) {
    /** 0 the board before, 1 everyone's orders open, 2 the pieces move, 3 the provinces change hands. */
    const stage = ref(3);
    const playing = computed(() => stage.value < 3);
    let timers: number[] = [];
    const stop = () => { timers.forEach(clearTimeout); timers = []; };
    function finish() { stop(); stage.value = 3; over(); }
    function play() {
        stop();
        if (!props.results || !props.after || props.still) return;
        // Behind another tab nobody would see it, so it waits.
        starts();
        if (document.visibilityState !== 'visible') { stage.value = 0; document.addEventListener('visibilitychange', play, { once: true }); return; }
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
        cleared(); // back to writing orders
    });
    onUnmounted(() => { stop(); document.removeEventListener('visibilitychange', play); });

    const told = computed(() => !!(props.results && props.after));
    /** A beaten unit waits on the side of its province that is most free. Over another land it would look as if it stood there. */
    const beside = (id: string) => {
        const others = [...props.units.filter((u) => u.at !== id), ...(props.after?.units ?? []).filter((u) => u.at !== id)].map((u) => spot(u.at)).concat(lands.flatMap((a) => (a.center ? [a.center] : [])));
        const room = ([x, y]: number[]) => Math.min(30, ...others.map(([a, b]) => Math.hypot((a - x) * 0.7, b - y)));
        const abroad = ([x, y]: number[]) => [-12, 0, 12].filter((d) => lands.some((a) => a.id !== id && within(a.id, [x + d, y]))).length;
        const worth = (p: number[]) => room(p) - abroad(p) * 7;
        return [[25, -13], [-25, -13], [28, 12], [-28, 12], [0, -24]].map(([x, y]) => [spot(id)[0] + x, spot(id)[1] + y]).reduce((best, p) => (worth(p) > worth(best) + 2 ? p : best));
    };
    /** Every piece keeps its key for as long as the turn plays, so the browser slides it from one place to the next. */
    const pieces = computed<Shown[]>(() => {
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

    return { stage, playing, told, pieces, beside, play, finish };
}
