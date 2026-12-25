<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import TopBar from '../TopBar.vue';
defineProps<{ sections: { title: string; html: string }[] }>();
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
                <!-- Our own docs/rules.md, never anything a player wrote. -->
                <div v-html="s.html" />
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
