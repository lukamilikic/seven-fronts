<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { powers, type Unit } from './board.ts';
import Emblem from './Emblem.vue';
import { endsAfter, type Game, type Seat } from './game.ts';

/** Who plays what, how strong they are, and which seats are free. */
const props = defineProps<{ game: Game; seats: Seat[]; state: { units: Unit[]; centers: Record<string, string> }; canWrite: boolean }>();
const seat = computed(() => props.seats.find((s) => s.mine));
const count = (power: string) => Object.values(props.state.centers).filter((p) => p === power).length;
const unitCount = (power: string) => props.state.units.filter((u) => u.power === power).length;
const signed = (n: number) => (n > 0 ? `+${n}` : `${n}`.replace('-', '−'));
const take = (s: Seat) => router.post(`/seats/${s.id}/take`, {}, { preserveScroll: true });
/** 14.3, with the numbers of this board, for whoever has to weigh a draw against playing on. */
const worth = computed(() => {
    if (!props.game.rated || !props.game.lastYear || props.game.status !== 'active' || !seat.value?.alive) return '';
    const left = props.seats.filter((s) => s.alive);
    const squares = left.map((s) => count(s.power!) ** 2);
    const part = Math.round((100 * count(seat.value.power!) ** 2) / Math.max(1, squares.reduce((a, b) => a + b, 0)));
    return `For the rating: if the last year ended on this board, you would get ${part} of 100 points. A draw now gives each of the ${left.length} powers left ${Math.round(100 / left.length)}, and 18 centers bring all 100.`;
});
</script>

<template>
    <table>
        <thead><tr><th>Power</th><th>Player</th><th class="n">Centers</th><th class="n">Units</th></tr></thead>
        <tbody>
            <template v-for="s in seats" :key="s.id">
                <tr :class="{ dead: !s.alive }">
                    <td><Emblem :power="s.power!" />{{ powers[s.power!].name }}</td>
                    <td><template v-if="s.mine">You</template><template v-else-if="s.computer">Computer</template><div v-else class="who"><span><Link v-if="s.player" :href="`/players/${encodeURIComponent(s.player)}`">{{ s.player }}</Link><span v-else class="note">Hidden</span><small v-if="s.rating">{{ s.rating }} rating</small></span><Link v-if="canWrite && s.alive && game.press === 'all'" class="write" :href="`/games/${game.id}/messages?to=${s.id}`" preserve-state preserve-scroll :aria-label="`Write to ${powers[s.power!].name}`">Write</Link></div></td>
                    <td class="n">{{ count(s.power!) }}</td>
                    <td class="n">{{ unitCount(s.power!) }}<small v-if="count(s.power!) !== unitCount(s.power!)">{{ signed(count(s.power!) - unitCount(s.power!)) }}</small></td>
                </tr>
                <tr v-if="s.open && s.alive && game.status === 'active'"><td colspan="4" class="vacant">
                    <p>This player has stopped sending orders, so the seat is open.{{ game.computers ? ' The computer plays it until someone takes it.' : '' }}</p>
                    <button v-if="!seat" type="button" @click="take(s)">Take this seat</button>
                </td></tr>
                <tr v-else-if="s.computer && !seat && s.alive && game.status === 'active'"><td colspan="4" class="vacant"><button type="button" @click="take(s)">Take over from the computer</button></td></tr>
            </template>
        </tbody>
    </table>
    <p class="note">18 centers after an autumn turn win the game. {{ game.lastYear ? `If nobody has them after ${endsAfter(game)}, whoever has the most comes first.` : '' }} Three years in a row without a center changing hands are a draw. The small number under the units is how many a power may build, or must disband, if its centers stay as they are.</p>
    <p v-if="worth" class="note">{{ worth }}</p>
</template>

<style scoped>
td:first-child { white-space: nowrap; }
.who { display: flex; gap: 0.5rem; justify-content: space-between; }
.write { flex: none; font-weight: 600; }
@media (max-width: 40rem) { .who { flex-direction: column; align-items: flex-start; gap: 0; } }
.dead td { color: var(--soft); text-decoration: line-through; }
td small { display: block; font-size: 0.86rem; font-weight: 400; color: var(--soft); }
table { width: 100%; border-collapse: collapse; margin-bottom: 0.9rem; }
th { text-align: left; font-weight: 500; color: var(--soft); }
td { padding: 0.45rem 0.4rem 0.45rem 0; border-top: 1px solid var(--rule); overflow-wrap: anywhere; }
td:first-child { font-weight: 600; }
.n { padding-left: 0.5rem; text-align: right; font-variant-numeric: tabular-nums; }
.vacant { padding: 0.7rem; font-weight: 400; background: var(--marked); }
.vacant p { margin-bottom: 0.4rem; }
</style>
