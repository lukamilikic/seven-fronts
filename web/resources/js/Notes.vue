<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { onUnmounted, ref, watch } from 'vue';
import { unsent } from './unsent.ts';

/** Room to write down who promised what. Saves itself, and only its writer ever sees it. */
const props = defineProps<{ gameId: number; notes: string }>();
/** Until the server has it, this tab keeps what was written. */
const key = `notes-${usePage<{ user: { id: number } }>().props.user.id}-${props.gameId}`;
const text = ref(unsent.read(key) ?? props.notes);
let saved = props.notes;
const state = ref('');
let timer: ReturnType<typeof setTimeout>;
let busy = false;
function save() {
    clearTimeout(timer);
    if (busy || text.value === saved) return;
    const sent = text.value;
    busy = true;
    state.value = 'Saving…';
    router.put(`/games/${props.gameId}/notes`, { notes: sent }, {
        async: true, showProgress: false, preserveState: true, preserveScroll: true, only: ['notes'],
        onSuccess: () => { saved = sent; state.value = 'Saved'; if (text.value === sent) unsent.keep(key, ''); },
        onError: (errors) => { state.value = Object.values(errors)[0]; },
        onNetworkError: () => { state.value = 'Not saved. Check your connection.'; return false; },
        onFinish: () => { busy = false; if (text.value !== sent) later(); },
    });
}
function later() { clearTimeout(timer); timer = setTimeout(save, 900); }
watch(text, () => { state.value = ''; unsent.keep(key, text.value); later(); });
if (text.value !== saved) later();
onUnmounted(save);
</script>

<template>
    <section>
        <h2><label for="notes">Your notes</label></h2>
        <textarea id="notes" v-model="text" rows="4" maxlength="10000" placeholder="Who promised what?" aria-describedby="notes-who" @blur="save" />
        <p id="notes-who" class="note">Only you can read them. <span role="status">{{ state }}</span></p>
    </section>
</template>

<style scoped>
h2 { margin-bottom: 0.4rem; }
label { font: inherit; }
textarea { margin: 0; field-sizing: content; min-height: 6rem; max-height: 24rem; resize: vertical; }
p { margin: 0.3rem 0 0; }
</style>
