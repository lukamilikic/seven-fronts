<script setup lang="ts">
import { computed } from 'vue';
/** How much of a phase is left, as a clock. The time itself is always written beside it. */
const props = defineProps<{ deadline: string; hours: number; now: number }>();
const share = computed(() => Math.min(0.9999, Math.max(0, (Date.parse(props.deadline) - props.now) / (props.hours * 3600000))));
const end = computed(() => { const a = share.value * 2 * Math.PI; return `${(20 * Math.sin(a)).toFixed(2)} ${(-20 * Math.cos(a)).toFixed(2)}`; });
</script>

<template>
    <svg viewBox="-24 -24 48 48" aria-hidden="true">
        <circle r="22" fill="#fff" stroke="var(--ink)" stroke-width="2.4" />
        <path :d="`M0 0V-20A20 20 0 ${share > 0.5 ? 1 : 0} 1 ${end}Z`" fill="var(--pencil)" />
        <path v-for="i in 12" :key="i" d="M0-20V-17" stroke="var(--ink)" stroke-width="1.4" :transform="`rotate(${i * 30})`" />
        <path :d="`M0 0L${end}`" stroke="var(--ink)" stroke-width="2.6" stroke-linecap="round" />
        <circle r="2.6" fill="var(--ink)" />
    </svg>
</template>
