<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { powers as names } from '../board.ts';
import Emblem from '../Emblem.vue';
import TopBar from '../TopBar.vue';
defineProps<{ players: { name: string; rating: number; games: number }[]; powers: { power: string; games: number; first: number; shared: number; out: number; centers: number }[] }>();
const page = usePage<{ user: { name: string } }>();
</script>

<template>
    <Head title="Players" />
    <TopBar />
    <main>
        <h1>Players</h1>
        <section class="pad">
            <p class="note">Everyone starts at 1000. Public games with at least four people are rated: among equals, 18 centers bring 86, a draw between three brings 19, and going home with nothing costs 14. When the last year ends a game, the point is shared by centers. <a href="/rules#section-14" target="_blank">How it is worked out</a></p>
            <table v-if="players.length">
                <thead><tr><th class="n">#</th><th>Player</th><th class="n">Games</th><th class="n">Rating</th></tr></thead>
                <tbody>
                    <tr v-for="p in players" :key="p.name" :class="{ you: p.name === page.props.user.name }">
                        <td class="n">{{ players.findIndex((q) => q.rating === p.rating) + 1 }}</td><td><Link :href="`/players/${encodeURIComponent(p.name)}`">{{ p.name }}</Link></td><td class="n">{{ p.games }}</td><td class="n"><b>{{ p.rating }}</b></td>
                    </tr>
                </tbody>
            </table>
            <template v-else>
                <table class="blank" aria-hidden="true">
                    <thead><tr><th class="n">#</th><th>Player</th><th class="n">Games</th><th class="n">Rating</th></tr></thead>
                    <tbody><tr v-for="n in 3" :key="n"><td class="n">{{ n }}</td><td><i /></td><td class="n"><i /></td><td class="n"><i /></td></tr></tbody>
                </table>
                <p class="first"><b>These places are free.</b> No rated game has been finished yet. <Link href="/">Start a public game or join one</Link></p>
            </template>
        </section>
        <section v-if="powers.length" class="pad">
            <h2>The powers</h2>
            <p class="note">How each has done in {{ powers[0].games === 1 ? 'the first rated game' : `the last ${powers[0].games} rated games` }}.{{ powers[0].games < 30 ? ' That is too few to tell luck from strength.' : '' }}</p>
            <table>
                <thead><tr><th>Power</th><th class="n">Came first</th><th class="n">Shared a draw</th><th class="n">Eliminated</th><th class="n">Centers at the end</th></tr></thead>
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
.you td { background: var(--marked); }
</style>
