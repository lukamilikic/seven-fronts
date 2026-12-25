<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { current, subscribe, supported } from '../push.ts';
import TopBar from '../TopBar.vue';

const props = defineProps<{ alerts: string[]; emailAlerts: boolean; quietFrom: string | null; quietTo: string | null; email: string; pushKey: string | null }>();
const page = usePage<{ status: string | null; errors: Record<string, string> }>();

// ---- this device ----
const device = ref<PushSubscription | null>(null);
const problem = ref('');
const busy = ref(false);
const save = (s: PushSubscription) => router.post('/devices', { ...s.toJSON() } as Record<string, string>, { preserveScroll: true, preserveState: true });
onMounted(async () => {
    device.value = await current();
    if (device.value) save(device.value); // the server may have dropped it since
});
async function turnOn() {
    busy.value = true;
    problem.value = '';
    try {
        device.value = await subscribe(props.pushKey!);
        if (device.value) save(device.value);
        else problem.value = 'Notifications are blocked for this site. Allow them in your browser settings, then try again.';
    } catch {
        problem.value = 'This browser could not reach its notification service. Try again, or use another browser.';
    }
    busy.value = false;
}
async function turnOff() {
    const { endpoint } = device.value!;
    await device.value!.unsubscribe();
    device.value = null;
    router.delete('/devices', { data: { endpoint }, preserveScroll: true, preserveState: true });
}

// ---- what and when ----
const choices = [
    { id: 'started', text: 'A phase starts and I have something to decide' },
    { id: 'day_left', text: '24 hours are left and I have not sealed' },
    { id: 'hours_left', text: '2 hours are left and I have not sealed' },
    { id: 'missing', text: '1 hour is left and I have saved nothing' },
    { id: 'resolved', text: 'A phase is resolved, or the game ends' },
    { id: 'message', text: 'I get a message, unless I muted the conversation' },
];
const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
const quiet = ref(!!props.quietFrom);
const form = useForm({ alerts: props.alerts, email_alerts: props.emailAlerts, quiet_from: props.quietFrom ?? '23:00', quiet_to: props.quietTo ?? '08:00', timezone });
const submit = () => form.transform((d) => (quiet.value ? d : { ...d, quiet_from: null, quiet_to: null })).put('/settings', { preserveScroll: true });
</script>

<template>
    <Head title="Settings" />
    <TopBar />
    <main>
        <h1>Settings</h1>

        <section>
            <h2>Notifications on this device</h2>
            <template v-if="device">
                <p>This device gets your alerts.</p>
                <button type="button" @click="turnOff">Turn off on this device</button>
            </template>
            <p v-else-if="!pushKey">Push notifications are not set up on this server yet.</p>
            <template v-else-if="supported">
                <p>Get alerts here even when the game is closed.</p>
                <button type="button" class="main" :disabled="busy" @click="turnOn">Turn on notifications</button>
            </template>
            <p v-else>This browser cannot show notifications. On an iPhone or iPad, use Share, then Add to Home Screen, and open the game from there.</p>
            <p v-if="problem || page.props.errors.endpoint" class="error" role="alert">{{ problem || page.props.errors.endpoint }}</p>
        </section>

        <form @submit.prevent="submit">
            <fieldset>
                <legend>Tell me when</legend>
                <label v-for="c in choices" :key="c.id"><input v-model="form.alerts" type="checkbox" :value="c.id" /> {{ c.text }}</label>
                <p class="note">Reminders longer than the phase itself are skipped.</p>
            </fieldset>
            <fieldset>
                <legend>Quiet hours</legend>
                <label><input v-model="quiet" type="checkbox" /> Hold my alerts at night</label>
                <div v-if="quiet" class="times">
                    <label>From <input v-model="form.quiet_from" type="time" required /></label>
                    <label>To <input v-model="form.quiet_to" type="time" required /></label>
                </div>
                <p v-if="quiet" class="note">In your time zone, {{ timezone }}. Alerts wait until quiet hours end. If a deadline falls inside them, you get no last reminder.</p>
                <p v-if="form.errors.quiet_from || form.errors.quiet_to" class="error" role="alert">{{ form.errors.quiet_from || form.errors.quiet_to }}</p>
            </fieldset>
            <fieldset>
                <legend>Email</legend>
                <label><input v-model="form.email_alerts" type="checkbox" /> Email me when no notification can reach me</label>
                <p class="note">Sent to {{ email }}, with at most one email per conversation until you read it.</p>
            </fieldset>
            <button class="main" :disabled="form.processing">Save settings</button>
            <span v-if="page.props.status && !form.isDirty" role="status">{{ page.props.status }}</span>
        </form>
    </main>
</template>

<style scoped>
main { max-width: 38rem; margin: 1.5rem auto; padding: 1.5rem; background: var(--paper); border-radius: 4px; }
section, fieldset { margin: 1.25rem 0 0; padding: 1rem 0 0; border: 0; border-top: 1px solid var(--line); }
/* A legend sits on its fieldset's border unless it floats. */
legend { float: left; width: 100%; padding: 0; margin-bottom: 0.4rem; font-size: 1.3rem; font-weight: 700; line-height: 1.15; }
legend + * { clear: both; }
h2 { margin-bottom: 0.4rem; }
fieldset label { font-weight: 400; padding: 0.3rem 0; }
.times { display: flex; gap: 1rem; margin-bottom: 0.4rem; }
.times input { width: 9rem; }
form > button { margin: 1.25rem 1rem 0 0; }
</style>
