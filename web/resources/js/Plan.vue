<script setup lang="ts">
import { describe, powers, provinces, type Order } from './board.ts';
import Emblem from './Emblem.vue';
/** Orders that came with a message. An idea, and nothing that binds anyone. */
defineProps<{ plan: { phase: number; orders: (Order & { power: string })[] }; turn?: string; current: boolean }>();
defineEmits<{ show: [] }>();
</script>

<template>
    <div class="plan">
        <p><b>A plan{{ turn ? ` for ${turn}` : '' }}</b></p>
        <ul><li v-for="o in plan.orders" :key="o.at"><Emblem :power="o.power" :title="powers[o.power].name" />{{ provinces[o.at].name }}: {{ describe(o) }}</li></ul>
        <button v-if="current" type="button" @click="$emit('show')">Look at it on the map</button>
    </div>
</template>

<style scoped>
.plan { margin-top: 0.3rem; padding: 0.6rem 0.8rem 0.7rem; background: var(--paper); border-left: 3px dashed var(--ink); }
p { margin: 0 0 0.2rem; }
li { padding: 0.1rem 0; }
button { margin-top: 0.5rem; }
</style>
