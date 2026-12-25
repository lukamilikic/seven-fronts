<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { current, subscribe, supported } from '../push.ts';
import TopBar from '../TopBar.vue';

const props = defineProps<{ alerts: string[]; emailAlerts: boolean; quietFrom: string | null; quietTo: string | null; email: string; owner: boolean; pushKey: string | null }>();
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

// ---- feedback ----
const feedback = useForm({ body: '' });
const sendFeedback = () => feedback.post('/feedback', { preserveScroll: true, preserveState: true, onSuccess: () => feedback.reset() });
</script>

<template>
    <Head title="Settings" />
    <TopBar />
    <main>
        <h1>Settings</h1>
        <div class="pad">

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
                <label v-for="c in choices" :key="c.id"><input v-model="form.alerts" type="checkbox" :value="c.id" />{{ c.text }}</label>
                <p class="note">Reminders longer than the phase itself are skipped.</p>
            </fieldset>
            <fieldset>
                <legend>Quiet hours</legend>
                <label><input v-model="quiet" type="checkbox" />Hold my alerts at night</label>
                <div v-if="quiet" class="times">
                    <label>From <input v-model="form.quiet_from" type="time" required /></label>
                    <label>To <input v-model="form.quiet_to" type="time" required /></label>
                </div>
                <p v-if="quiet" class="note">In your time zone, {{ timezone }}. Alerts wait until quiet hours end. If a deadline falls inside them, you get no last reminder.</p>
                <p v-if="form.errors.quiet_from || form.errors.quiet_to" class="error" role="alert">{{ form.errors.quiet_from || form.errors.quiet_to }}</p>
            </fieldset>
            <fieldset>
                <legend>Email</legend>
                <label><input v-model="form.email_alerts" type="checkbox" />Email me when no notification can reach me</label>
                <p class="note">Sent to {{ email }}, with at most one email per conversation until you read it.</p>
            </fieldset>
            <button class="main" :disabled="form.processing">Save settings</button>
            <span v-if="page.props.status && !form.isDirty" role="status">{{ page.props.status }}</span>
        </form>

        <form class="feedback" @submit.prevent="sendFeedback">
            <h2><label for="feedback">Send feedback</label></h2>
            <p class="note">Tell us what is broken, confusing or missing. Only the owner of this site reads it, with your username.</p>
            <textarea id="feedback" v-model="feedback.body" rows="4" maxlength="2000" required />
            <p v-if="feedback.errors.body" class="error" role="alert">{{ feedback.errors.body }}</p>
            <button class="main" :disabled="feedback.processing || !feedback.body.trim()">Send feedback</button>
            <span v-if="feedback.wasSuccessful && !feedback.body" role="status">Sent. Thank you.</span>
            <p v-if="owner" class="read"><Link href="/feedback">Read all feedback</Link></p>
        </form>
        </div>
    </main>
</template>

<style scoped>
main { width: min(100% - 2.8rem, 40rem); margin: 1.75rem auto 3rem; }
h1 { margin-bottom: 1.2rem; font-size: clamp(1.75rem, 4vw, 2.3rem); color: #fff; }
.pad { padding: 1.9rem 1.6rem 1.6rem; }
fieldset { margin: 1.5rem 0 0; padding: 1.4rem 0 0; border: 0; border-top: 1px solid var(--rule); }
/* A legend sits on its fieldset's border unless it floats. */
legend { float: left; width: 100%; padding: 0; margin-bottom: 0.5rem; font: 600 1.25rem/1.15 var(--display); letter-spacing: -0.01em; }
legend + * { clear: both; }
h2 { margin-bottom: 0.5rem; }
fieldset label { display: flex; font-weight: 400; padding: 0.4rem 0; }
fieldset label input { flex: none; }
fieldset p { margin: 0.3rem 0 0; }
.times { display: flex; gap: 1rem; }
.times label { display: block; font-weight: 600; }
.times input { width: 9rem; }
form > button { margin: 1.6rem 1rem 0 0; }
.feedback { margin-top: 1.9rem; padding-top: 1.4rem; border-top: 1px solid var(--rule); }
.feedback > button { margin-top: 0.9rem; }
.read { margin: 1.2rem 0 0; }
</style>
