<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { powers as names } from '../board.ts';
import Emblem from '../Emblem.vue';
import TopBar from '../TopBar.vue';
interface Row { name: string; rating: number; games: number }
const props = defineProps<{ players: Row[]; press: string | null; season: { id: string; from: string; until: string; over: boolean } | null; seasons: string[]; powers: { power: string; games: number; first: number; shared: number; out: number; centers: number }[] }>();
/** What was gained, and not the rating itself: on average for one kind of game, and added up for a season. */
const gains = computed(() => !!props.season || !!props.press);
const signed = (n: number) => { const text = props.press ? n.toFixed(1) : `${n}`; return n > 0 ? `+${text}` : text.replace('-', '−'); };
const ENOUGH = 3;
const placed = (p: Row) => !props.press || p.games >= ENOUGH;
const day = new Intl.DateTimeFormat('en-US', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
const months = ['Jan. to March', 'April to June', 'July to Sept.', 'Oct. to Dec.'];
const title = (id: string) => `${months[Number(id[5]) - 1]} ${id.slice(0, 4)}`;
const kinds = { all: 'with private messages', public: 'with public messages only', none: 'without messages' };
const pick = (season: string, press: string) => router.get('/players', { ...(season && { season }), ...(press && { press }) }, { preserveScroll: true });
const page = usePage<{ user: { name: string } }>();
</script>

<template>
    <Head title="Players" />
    <TopBar />
    <main>
        <h1>Players</h1>
        <section class="pad">
            <div class="which"><label>Show <select :value="season?.id ?? ''" @change="pick(($event.target as HTMLSelectElement).value, press ?? '')"><option value="">All time</option><option v-for="s in seasons" :key="s" :value="s">Season: {{ title(s) }}</option></select></label>
                <label>Games <select :value="press ?? ''" @change="pick(season?.id ?? '', ($event.target as HTMLSelectElement).value)"><option value="">of every kind</option><option v-for="(text, kind) in kinds" :key="kind" :value="kind">{{ text }}</option></select></label></div>
            <p v-if="season" class="note">What ratings gained and lost{{ press ? ` per game ${kinds[press as keyof typeof kinds]}` : '' }}, from {{ day.format(new Date(season.from)) }} {{ season.over ? 'to' : 'until' }} {{ day.format(new Date(season.until)) }}. {{ press ? 'A place takes three such games.' : 'Everyone starts a season from zero.' }} {{ season.over ? 'This one is over.' : 'This one is still open.' }} <a href="/rules#section-14" target="_blank">How it is worked out</a></p>
            <p v-else-if="press" class="note">What ratings gained and lost on average in a game {{ kinds[press as keyof typeof kinds] }}. A place takes three such games. <a href="/rules#section-14" target="_blank">How it is worked out</a></p>
            <p v-else class="note">Everyone starts at 1000. Public games with at least four people are rated: among equals, 18 centers bring 86, a draw between three brings 19, and going home with nothing costs 14. When the last year or a stalemate ends a game, the point is shared by centers. <a href="/rules#section-14" target="_blank">How it is worked out</a></p>
            <table v-if="players.length">
                <thead><tr><th class="n">#</th><th>Player</th><th class="n">Games</th><th class="n">{{ press ? 'Per game' : gains ? 'Gained' : 'Rating' }}</th></tr></thead>
                <tbody>
                    <tr v-for="p in players" :key="p.name" :class="{ you: p.name === page.props.user.name }">
                        <td class="n">{{ placed(p) ? players.findIndex((q) => q.rating === p.rating) + 1 : '' }}</td><td><Link :href="`/players/${encodeURIComponent(p.name)}`">{{ p.name }}</Link></td><td class="n">{{ p.games }}</td><td class="n"><b>{{ gains ? signed(p.rating) : p.rating }}</b></td>
                    </tr>
                </tbody>
            </table>
            <template v-else>
                <table class="blank" aria-hidden="true">
                    <thead><tr><th class="n">#</th><th>Player</th><th class="n">Games</th><th class="n">Rating</th></tr></thead>
                    <tbody><tr v-for="n in 3" :key="n"><td class="n">{{ n }}</td><td><i /></td><td class="n"><i /></td><td class="n"><i /></td></tr></tbody>
                </table>
                <p class="first"><b>These places are free.</b> No rated game {{ press ? `${kinds[press as keyof typeof kinds]} ` : '' }}has been finished {{ season ? 'in this season' : 'yet' }}. <Link href="/">Start a public game or join one</Link></p>
            </template>
        </section>
        <section v-if="powers.length" class="pad">
            <h2>The powers</h2>
            <p class="note">How each has done in {{ powers[0].games === 1 ? 'the first rated game' : `the last ${powers[0].games} rated games` }}: how often it came first, shared a draw or was eliminated, and its centers at the end.{{ powers[0].games < 30 ? ' That is too few to tell luck from strength.' : powers[0].games < 150 ? ' A gap of less than three centers can still be luck.' : ' That is enough to trust all but small gaps.' }}</p>
            <table>
                <thead><tr><th>Power</th><th class="n">First</th><th class="n">Draw</th><th class="n">Out</th><th class="n">Centers</th></tr></thead>
                <tbody><tr v-for="p in powers" :key="p.power"><td><Emblem :power="p.power" />{{ names[p.power].name }}</td><td class="n">{{ p.first }}</td><td class="n">{{ p.shared }}</td><td class="n">{{ p.out }}</td><td class="n"><b>{{ p.centers }}</b></td></tr></tbody>
            </table>
        </section>
    </main>
</template>

<style scoped>
main { --focus: var(--pencil); width: min(100% - 2.8rem, 46rem); margin: 1.75rem auto 3rem; }
h1 { margin-bottom: 1.2rem; font-size: clamp(1.75rem, 4vw, 2.3rem); color: #fff; }
.pad { --focus: #1c6ea4; padding: 1.9rem 1.6rem 1.6rem; }
table { width: 100%; border-collapse: collapse; }
th { text-align: left; font-weight: 500; color: var(--soft); }
td { padding: 0.55rem 0.8rem 0.55rem 0; border-top: 1px solid var(--rule); overflow-wrap: anywhere; }
.n { text-align: right; font-variant-numeric: tabular-nums; }
.n:first-child { width: 2.6rem; padding-right: 1rem; }
.n:last-child { padding-right: 0; }
.pad + .pad { margin-top: 1.4rem; }
.pad + .pad .n:first-child { width: auto; }
.blank i { display: inline-block; width: 2.6rem; height: 0.7rem; background: var(--rule); }
.blank td:nth-child(2) i { width: 9rem; }
.first { margin: 1rem 0 0; }
.which { display: flex; flex-wrap: wrap; gap: 0.6rem 1.2rem; margin-bottom: 0.9rem; }
@media (max-width: 40rem) { td { padding-right: 0.4rem; } }
.you td { background: var(--marked); }
</style>
