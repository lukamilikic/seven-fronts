<script setup lang="ts">
import { ref, useId } from 'vue';
/** One field that can be read back, in place of typing the password twice. */
defineProps<{ label: string; fresh?: boolean; error?: string }>();
const text = defineModel<string>({ required: true });
const shown = ref(false);
const id = useId();
</script>

<template>
    <div>
        <label :for="id">{{ label }}</label>
        <span class="box">
            <input :id="id" v-model="text" :type="shown ? 'text' : 'password'" :autocomplete="fresh ? 'new-password' : 'current-password'" :minlength="fresh ? 8 : undefined" required :aria-invalid="!!error" :aria-describedby="error || fresh ? `${id}-note` : undefined" />
            <button type="button" class="link" :aria-pressed="shown" :aria-label="shown ? 'Hide the password' : 'Show the password'" @click="shown = !shown">{{ shown ? 'Hide' : 'Show' }}</button>
        </span>
        <p v-if="error" :id="`${id}-note`" class="error" role="alert">{{ error }}</p>
        <p v-else-if="fresh" :id="`${id}-note`" class="note">At least 8 characters.</p>
    </div>
</template>

<style scoped>
.box { position: relative; display: block; }
input { padding-right: 4.2rem; }
button.link { position: absolute; right: 0; top: 0; min-height: 2.75rem; padding: 0 0.8rem; font-weight: 500; }
button.link:hover:not(:disabled) { background: none; }
p { margin: 0.2rem 0 0; }
</style>
