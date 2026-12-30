<script setup lang="ts">
import { star } from './arrows.ts';
import { emblems } from './emblems.ts';
import Piece from './Piece.vue';
</script>

<!-- What the marks on the map mean. -->
<template>
    <dl class="key">
        <h3>Units</h3>
        <div><dt><svg viewBox="-16 -9 32 18"><Piece power="FR" type="army" transform="scale(0.78)" /></svg></dt><dd>Army. The letters say whose it is</dd></div>
        <div><dt><svg viewBox="-16 -9 32 18"><Piece power="FR" type="fleet" transform="scale(0.78)" /></svg></dt><dd>Fleet</dd></div>
        <div><dt><svg viewBox="-16 -9 32 18"><rect x="-13" y="-5" width="10" height="10" fill="var(--FR)" stroke="#fff" /><circle cx="8" r="5.6" fill="var(--FR)" stroke="#fff" /></svg></dt><dd>From far away: a square is an army, a disc is a fleet</dd></div>
        <div><dt><svg viewBox="-20 -13 40 26"><g class="out"><Piece power="FR" type="army" /></g></svg></dt><dd>Dashed and tilted: beaten, and has to retreat</dd></div>
        <h3>Supply centers</h3>
        <div><dt><svg viewBox="-16 -9 32 18"><circle r="4.5" fill="var(--ink)" stroke="#fff" /></svg></dt><dd>Nobody owns it yet</dd></div>
        <div><dt><svg viewBox="-16 -9 32 18"><circle r="7" fill="var(--FR)" /><path :d="emblems.FR" transform="translate(-5.2 -5.2) scale(0.65)" fill="#fff" /></svg></dt><dd>Owned, with its owner's mark</dd></div>
        <div><dt><svg viewBox="-16 -9 32 18"><rect x="-12.5" y="-7" width="25" height="14" rx="7" fill="var(--FR)" /><path :d="star" transform="translate(-5.8 0)" fill="#fff" /><path :d="emblems.FR" transform="translate(0.6 -5.2) scale(0.65)" fill="#fff" /></svg></dt><dd>With a star: a home center, where the power that began there can build</dd></div>
        <div><dt><svg viewBox="-16 -9 32 18"><circle cx="-8" r="7" fill="var(--FR)" /><path :d="star" transform="translate(-8 0)" fill="#fff" /><circle cx="8" r="7" fill="var(--FR)" /><circle cx="8" r="2.4" fill="#fff" /></svg></dt><dd>Star or dot alone: the same, while its owner's unit stands there</dd></div>
        <h3>Orders</h3>
        <div><dt><svg viewBox="-16 -9 32 18"><path d="M-13 0H11M5-5 11 0 5 5" fill="none" stroke="var(--ink)" stroke-width="5" /><path d="M-13 0H11M5-5 11 0 5 5" fill="none" stroke="var(--pencil)" stroke-width="2.6" /><circle cx="-12" r="3.2" fill="var(--FR)" stroke="#fff" /></svg></dt><dd>Move. Once orders are open, it starts with a dot in the color of its power</dd></div>
        <div><dt><svg viewBox="-16 -9 32 18"><path d="M-13 0H10M10-6V6" fill="none" stroke="var(--ink)" stroke-width="5" /><path d="M-13 0H10M10-6V6" fill="none" stroke="#ff8d7d" stroke-width="2.6" /></svg></dt><dd>Blocked, or without effect</dd></div>
        <div><dt><svg viewBox="-16 -9 32 18"><path d="M-13 0H13" stroke="var(--ink)" stroke-width="5.6" stroke-linecap="round" /><path d="M-12 0H13" stroke="var(--pencil)" stroke-width="3" stroke-linecap="round" stroke-dasharray="0.5 6" /></svg></dt><dd>Support</dd></div>
        <div><dt><svg viewBox="-16 -9 32 18"><path d="M-13 0H13" stroke="var(--ink)" stroke-width="5.6" stroke-linecap="round" /><path d="M-12 0H13" stroke="var(--pencil)" stroke-width="3" stroke-linecap="round" stroke-dasharray="7 6" /></svg></dt><dd>Convoy</dd></div>
        <h3>Borders</h3>
        <div><dt><svg viewBox="-16 -9 32 18"><path d="M-14 0H14" stroke="var(--ink)" stroke-width="3.4" /></svg></dt><dd>Cannot be crossed</dd></div>
        <div><dt><svg viewBox="-16 -9 32 18"><path d="M-14 0H14" stroke="var(--ink)" stroke-width="2" stroke-dasharray="3 3" /></svg></dt><dd>Linked across a gap</dd></div>
        <div><dt><svg viewBox="-16 -9 32 18"><rect x="-14" y="-8" width="28" height="16" fill="url(#hatch)" /></svg></dt><dd>Land nobody can enter</dd></div>
    </dl>
</template>

<style scoped>
.key { position: absolute; left: 1rem; max-width: min(26rem, calc(100% - 2rem)); bottom: 4.4rem; max-height: calc(100% - 5.4rem); overflow-y: auto; margin: 0; padding: 0.7rem 1rem; display: grid; gap: 0.35rem; font-size: 0.94rem; background: var(--paper); border-radius: 3px; box-shadow: 0 1px 8px rgb(8 28 36 / 0.5); }
.key h3 { margin-top: 0.4rem; }
.key h3:first-child { margin-top: 0; }
.key div { display: flex; align-items: center; gap: 0.7rem; }
.key dt { flex: none; width: 2.6rem; }
.key svg { display: block; }
.key dd { margin: 0; }
.out :deep(.top) { stroke: var(--pencil); stroke-dasharray: 3 2; }
.out .piece { rotate: -9deg; }
</style>
