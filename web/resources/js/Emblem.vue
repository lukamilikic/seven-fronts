<script setup lang="ts">
import { emblems } from './emblems.ts';
/** A power's color and mark, beside its name wherever that is written. */
defineProps<{ power: string }>();
</script>

<template><svg class="emblem" viewBox="0 0 16 16" aria-hidden="true"><rect width="16" height="16" rx="2.5" :fill="`var(--${power})`" /><path :d="emblems[power]" fill="#fff" /></svg></template>

<style scoped>
.emblem { flex: none; display: inline-block; width: 1.05em; height: 1.05em; margin-right: 0.45em; vertical-align: -0.16em; }
</style>
