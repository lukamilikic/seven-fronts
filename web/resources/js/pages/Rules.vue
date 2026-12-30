<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { neighbors, powers, provinces, startingCenters, type Report, type Unit } from '../board.ts';
import TopBar from '../TopBar.vue';
import WorldMap from '../WorldMap.vue';
defineProps<{ sections: { title: string; html: string }[]; examples: { title: string; orders: string; result: string; names: string[]; units: Unit[]; results: Report[] }[] }>();

const units: Unit[] = Object.entries(powers).flatMap(([power, p]) => p.units.map(([type, at]) => ({ power, type, at })));
const names = (ids: string[]) => ids.map((id) => provinces[id].name).sort().join(', ');
/** Every province and where a unit can go from it, for whoever would rather read it than look for it on the map. */
const borders = Object.entries(provinces).map(([id, p]) => ({ id, name: p.name, center: p.center, army: names(neighbors('army', id)), fleet: names(neighbors('fleet', id)) })).sort((a, b) => a.name.localeCompare(b.name));
</script>

<template>
    <Head title="Rules" />
    <TopBar />
    <main>
        <h1>Rules</h1>
        <nav aria-label="Sections">
            <ul><li v-for="(s, i) in sections" :key="s.title"><a :href="`#section-${i + 1}`">{{ s.title }}</a></li></ul>
        </nav>
        <article class="pad">
            <section v-for="(s, i) in sections" :id="`section-${i + 1}`" :key="s.title">
                <h2>{{ s.title }}</h2>
                <div v-if="s.title.endsWith('Examples')" class="scenes">
                    <figure v-for="(e, n) in examples" :key="e.title">
                        <div class="scene"><WorldMap :units="e.units" :centers="{}" :results="e.results" :labels="e.names" /></div>
                        <figcaption><b>{{ n + 1 }}. {{ e.title }}</b><p>{{ e.orders }}</p><p class="so">{{ e.result }}</p></figcaption>
                    </figure>
                    <p class="note">An arrow head means the move worked. A bar means it did not, and a red dotted line is support that was cut.</p>
                </div>
                <figure v-if="s.title.includes('Setup')" class="start">
                    <div class="world"><WorldMap :units :centers="startingCenters" focus="world" /></div>
                    <figcaption>The board in spring 1939. Squares are armies, and circles are fleets. Zoom in for the names.</figcaption>
                </figure>
                <!-- Our own docs/rules.md, never anything a player wrote. -->
                <div v-html="s.html" />
                <details v-if="s.title.includes('Setup')">
                    <summary>All borders, province by province</summary>
                    <dl><div v-for="b in borders" :key="b.id"><dt>{{ b.name }}<template v-if="b.center">, supply center</template></dt><dd v-if="b.army">Armies: {{ b.army }}</dd><dd v-if="b.fleet">Fleets: {{ b.fleet }}</dd></div></dl>
                </details>
            </section>
        </article>
    </main>
</template>

<style scoped>
main { --focus: var(--pencil); display: grid; grid-template-columns: 15rem minmax(0, 46rem); gap: 1.2rem 2.5rem; justify-content: center; width: min(100% - 2.8rem, 64rem); margin: 1.75rem auto 3rem; }
h1 { grid-column: 1 / -1; font-size: clamp(1.75rem, 4vw, 2.3rem); color: #fff; }
nav { position: sticky; top: 1.75rem; align-self: start; color: #fff; }
nav a { display: block; padding: 0.3rem 0; }
nav a:not(:hover) { text-decoration: none; }
article { --focus: #1c6ea4; padding: 1.9rem 1.6rem 1.6rem; }
section { scroll-margin-top: 1rem; }
section + section { margin-top: 1.6rem; padding-top: 1.4rem; border-top: 1px solid var(--rule); }
h2 { margin-bottom: 0.7rem; }
.scenes { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: 1.4rem 1.2rem; margin-bottom: 1.4rem; }
.scenes .note { grid-column: 1 / -1; margin: 0; }
figure { margin: 0; }
.scene { height: 13rem; pointer-events: none; }
summary { padding: 0.4rem 0; font-weight: 600; cursor: pointer; }
dl { margin: 0.4rem 0 0; columns: 2; column-gap: 1.6rem; }
dl > div { break-inside: avoid; padding-bottom: 0.6rem; }
dt { font-weight: 600; }
dd { margin: 0; font-size: 0.94rem; }
.start { margin-bottom: 1.2rem; }
.world { position: relative; height: 24rem; }
figcaption { margin-top: 0.4rem; }
figcaption p { margin: 0.1rem 0 0; }
.so { font-weight: 500; }
article :deep(:is(ul, ol)) { margin: 0 0 0.75rem; padding-left: 1.4rem; max-width: 65ch; }
article :deep(ul) { list-style: disc; }
article :deep(li) { margin-bottom: 0.25rem; }
article :deep(table) { width: 100%; margin-bottom: 0.75rem; border-collapse: collapse; }
article :deep(:is(th, td)) { padding: 0.5rem 0.9rem 0.5rem 0; text-align: left; vertical-align: top; border-bottom: 1px solid var(--rule); }
article :deep(td:first-child) { font-weight: 500; }
@media (max-width: 52rem) {
    main { grid-template-columns: minmax(0, 1fr); }
    nav { position: static; }
    nav ul { columns: 2; }
    dl { columns: 1; }
    .world { height: 17rem; }
    nav li { break-inside: avoid; }
}
/* Three columns are too narrow to read on a phone, so each row becomes a short block. */
@media (max-width: 40rem) {
    article :deep(thead) { display: none; }
    article :deep(:is(table, tbody, tr, td)) { display: block; }
    article :deep(tr) { padding: 0.6rem 0; border-bottom: 1px solid var(--rule); }
    article :deep(td) { padding: 0.1rem 0; border: 0; }
}
</style>
