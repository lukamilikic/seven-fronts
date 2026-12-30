<script setup lang="ts">
import { the } from './board.ts';
import { briefings } from './briefings.ts';
defineProps<{ power: string; talks: boolean; open?: boolean }>();
/** A phone has no room to spare, so there it waits to be opened. */
const roomy = window.matchMedia('(min-width: 56rem) and (min-height: 45rem)').matches;
</script>

<template>
    <details :open="open && roomy">
        <summary>Playing {{ the(power) }}</summary>
        <dl>
            <dt>In reach</dt><dd>{{ briefings[power].reach }}</dd>
            <dt>Danger</dt><dd>{{ briefings[power].danger }}</dd>
            <dt>One way to begin</dt><dd>{{ briefings[power].opening }}</dd>
            <template v-if="talks"><dt>Write first to</dt><dd>{{ briefings[power].talk }}</dd></template>
        </dl>
    </details>
</template>

<style scoped>
summary { font-weight: 600; cursor: pointer; padding: 0.3rem 0; }
dl { margin: 0.3rem 0 0.6rem; }
dt { font-weight: 500; font-size: 0.94rem; color: var(--soft); }
dd { margin: 0 0 0.5rem; }
</style>
