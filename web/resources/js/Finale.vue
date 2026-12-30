<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { powers } from './board.ts';
import Emblem from './Emblem.vue';
import type { Game, Seat } from './game.ts';
import { handOver, picture } from './picture.ts';
import Seal from './Seal.vue';
import Years from './Years.vue';

/** How a game ended, for everyone who was in it. `seats` come with the most centers first, and `posed` hands over the map as it is drawn. */
const props = defineProps<{
    game: Game; seats: Seat[]; centers: Record<string, string>; year: number; turn: string; touring: boolean;
    years: { year: number | null; centers: Record<string, number> }[];
    posed: (take: (drawing: SVGSVGElement) => Promise<File>) => Promise<File>;
}>();
defineEmits<{ tour: [] }>();

const seat = computed(() => props.seats.find((s) => s.mine));
const count = (power: string) => Object.values(props.centers).filter((p) => p === power).length;
const names = new Intl.ListFormat('en-US');
const signed = (n: number) => (n > 0 ? `+${n}` : `${n}`.replace('-', '−'));
/** 18 centers, and not just the most of them when time ran out. */
const outright = computed(() => !!props.game.winner && count(props.game.winner) >= 18);
/** Whoever won or shares the draw, and nobody if the game just stopped. */
const victors = computed(() => (props.game.winner ? [props.game.winner] : props.game.status === 'drawn' ? (props.game.sharers ?? props.seats.filter((s) => s.alive).map((s) => s.power!)) : []));
const ended = computed(() => {
    const { status, winner } = props.game;
    if (status === 'won') return `${powers[winner!].name} ${outright.value ? 'won the game' : 'came out ahead'}`;
    if (status === 'ended') return !seat.value ? 'Nobody is left to play' : seat.value.alive ? `You gave up in ${props.year}` : `You were eliminated in ${props.year}`;
    return status === 'drawn' ? `A draw between ${victors.value.length > 3 ? `${['four', 'five', 'six', 'seven'][victors.value.length - 4]} powers` : names.format(victors.value.map((p) => powers[p].name))}` : '';
});
const bands = computed(() => victors.value.flatMap((p, i, all) => [`var(--${p}) ${(100 * i) / all.length}%`, `var(--${p}) ${(100 * (i + 1)) / all.length}%`]).join(', ') || 'var(--ink), var(--ink)');
const fate = (s: Seat) => (props.game.winner === s.power ? (outright.value ? 'Won' : 'Led at the end') : !s.alive ? 'Eliminated' : props.game.status === 'drawn' && victors.value.includes(s.power!) ? 'Shares the draw' : 'Survived');

/** One picture of how it ended, for the group chat. */
const painting = ref(false);
async function paint() {
    painting.value = true;
    try {
        await handOver(await props.posed((drawing) => picture(drawing, {
            title: ended.value, victors: victors.value, note: `${props.game.name}, ${props.turn}`,
            standings: props.seats.map((s) => ({ power: s.power!, name: powers[s.power!].name, player: s.computer ? 'Computer' : (s.player ?? ''), centers: count(s.power!) })),
        })));
    } finally { painting.value = false; }
}
</script>

<template>
    <header class="finale" :class="{ shared: victors.length > 1 }" :style="{ '--band': bands }">
        <Seal class="stamp" />
        <div>
            <div class="marks"><Emblem v-for="p in victors" :key="p" :power="p" /></div>
            <h1>{{ ended }}</h1>
            <p class="note">{{ turn }}{{ game.winner && !outright ? `. The last year was over, and ${count(game.winner)} centers were the most.` : '' }}</p>
        </div>
    </header>
    <div class="step">
        <button type="button" @click="$emit('tour')">{{ touring ? 'Stop' : 'Watch the whole game' }}</button>
        <button v-if="seat && !game.practice" type="button" class="main" @click="router.post(`/games/${game.id}/rematch`, {}, { preserveScroll: true })">{{ game.rematch ? 'Join the rematch' : 'Play again together' }}</button>
        <button v-else-if="seat" type="button" class="main" @click="router.post('/practice')">Practice again</button>
        <button type="button" :disabled="painting" @click="paint">Save a picture</button>
    </div>
    <p v-if="game.rematch?.status === 'lobby'" class="note lead">{{ game.rematch.seats_count }} of 7 are in the next game already.</p>
    <section>
        <table>
            <thead><tr><th>Power</th><th>Player</th><th class="n">Centers</th></tr></thead>
            <tbody><tr v-for="s in seats" :key="s.id"><td><Emblem :power="s.power!" />{{ powers[s.power!].name }}<small>{{ fate(s) }}</small></td><td>{{ s.mine ? 'You' : s.player }}<small v-if="s.ratingChange !== null">{{ signed(s.ratingChange) }} rating</small></td><td class="n">{{ count(s.power!) }}</td></tr></tbody>
        </table>
        <Years :years />
    </section>
</template>

<style scoped>
.finale { align-items: flex-start; padding: 1.4rem var(--gutter) 1.2rem; color: #fff; background: linear-gradient(rgb(0 0 0 / 0.16), rgb(0 0 0 / 0.16)), linear-gradient(90deg, var(--band)); margin-bottom: 1rem; }
.finale.shared { padding-top: 1.9rem; background: linear-gradient(90deg, var(--band)) top / 100% 0.55rem no-repeat, var(--deep); }
.finale > div { flex: 1; min-width: 0; }
h1 { font-size: 2rem; }
.finale .note { margin-top: 0.5rem; color: #fff; }
.marks { display: flex; gap: 0.35rem; font-size: 2.4rem; line-height: 1; margin-bottom: 0.7rem; }
.shared .marks { font-size: 1.75rem; }
.marks :deep(.emblem) { margin: 0; }
.marks :deep(rect) { stroke: rgb(255 255 255 / 0.75); }
.stamp { order: 1; flex: none; width: 5rem; margin-right: -0.4rem; rotate: 9deg; filter: drop-shadow(0 2px 3px rgb(0 0 0 / 0.35)); }
.step { display: flex; flex-wrap: wrap; gap: 0.6rem; padding: 0.3rem var(--gutter) 1rem; }
td small { display: block; font-size: 0.86rem; font-weight: 400; color: var(--soft); }
table { width: 100%; border-collapse: collapse; margin-bottom: 0.9rem; }
th { text-align: left; font-weight: 500; color: var(--soft); }
td { padding: 0.45rem 0.4rem 0.45rem 0; border-top: 1px solid var(--rule); overflow-wrap: anywhere; }
td:first-child { font-weight: 600; }
.n { padding-left: 0.5rem; text-align: right; font-variant-numeric: tabular-nums; }
</style>
