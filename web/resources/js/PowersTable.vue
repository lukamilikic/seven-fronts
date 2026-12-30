<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { powers, type Unit } from './board.ts';
import Emblem from './Emblem.vue';
import { lastYearRule, type Game, type Outlook, type Seat } from './game.ts';

/** Who plays what, how strong they are, and which seats are free. */
const props = defineProps<{ game: Game; seats: Seat[]; state: { units: Unit[]; centers: Record<string, string>; dislodged?: { power: string; options: string[] }[] }; canWrite: boolean; outlook: Outlook | null }>();
const seat = computed(() => props.seats.find((s) => s.mine));
const count = (power: string) => Object.values(props.state.centers).filter((p) => p === power).length;
const unitCount = (power: string) => props.state.units.filter((u) => u.power === power).length;
/** Builds a power may make, or must take back. Units that can still retreat are not lost yet. */
const due = (power: string) => count(power) - unitCount(power) - (props.state.dislodged ?? []).filter((d) => d.power === power && d.options.length).length;
const signed = (n: number) => (n > 0 ? `+${n}` : `${n}`.replace('-', '−'));
const take = (s: Seat) => router.post(`/seats/${s.id}/take`, {}, { preserveScroll: true });
/** What is at stake, for whoever has to weigh a draw against playing on. */
const stakes = computed(() => {
    if (!props.outlook) return '';
    const { last, draw, win } = props.outlook;
    return `Your rating, on this board: ${signed(last)} if ${props.game.lastYear ? 'the last year ended now' : 'the third still year ended now'}, ${signed(draw)} for a draw by vote, ${signed(win)} for 18 centers.`;
});
</script>

<template>
    <div class="sheet"><table>
        <thead><tr><th>Power</th><th>Player</th><th class="n">Centers</th><th class="n">Units</th></tr></thead>
        <tbody>
            <template v-for="s in seats" :key="s.id">
                <tr :class="{ dead: !s.alive }">
                    <td><Emblem :power="s.power!" />&#8288;{{ powers[s.power!].name }}</td>
                    <td><template v-if="s.mine">You</template><template v-else-if="s.computer">Computer</template><div v-else class="who"><span><Link v-if="s.player" :href="`/players/${encodeURIComponent(s.player)}`">{{ s.player }}</Link><span v-else class="note">Hidden</span><small v-if="s.rating">{{ s.rating }} rating</small></span><Link v-if="canWrite && s.alive && game.press === 'all'" class="write" :href="`/games/${game.id}/messages?to=${s.id}`" preserve-state preserve-scroll :aria-label="`Write to ${powers[s.power!].name}`">Write</Link></div></td>
                    <td class="n">{{ count(s.power!) }}</td>
                    <td class="n">{{ unitCount(s.power!) }}<small v-if="due(s.power!)">{{ signed(due(s.power!)) }}</small></td>
                </tr>
                <tr v-if="s.open && s.alive && game.status === 'active'"><td colspan="4" class="vacant">
                    <p>This player has stopped sending orders, so the seat is open.{{ game.computers ? ' The computer plays it until someone takes it.' : '' }}</p>
                    <button v-if="!seat" type="button" @click="take(s)">Take this seat</button>
                </td></tr>
                <tr v-else-if="s.computer && !seat && s.alive && game.status === 'active'"><td colspan="4" class="vacant"><button type="button" @click="take(s)">Take over from the computer</button></td></tr>
            </template>
        </tbody>
    </table></div>
    <p class="note">18 centers after an autumn turn win the game. {{ lastYearRule(game) }} Three years in a row without a center changing hands are a draw, in which more centers bring more rating. The small number under the units is how many a power may build, or must disband, if its centers stay as they are.</p>
    <p v-if="stakes" class="note">{{ stakes }}</p>
</template>

<style scoped>
td:first-child { white-space: nowrap; }
.who { display: flex; gap: 0.5rem; justify-content: space-between; }
.write { flex: none; font-weight: 600; }
/* As narrow as on a phone, whatever the screen. */
.sheet { container-type: inline-size; }
@container (max-width: 21.9rem) { .who { flex-direction: column; align-items: flex-start; gap: 0; min-width: 4.4rem; } }
@container (max-width: 18rem) { table { font-size: 0.9rem; } td:first-child { white-space: normal; overflow-wrap: normal; } .n { padding-left: 0.2rem; } }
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
