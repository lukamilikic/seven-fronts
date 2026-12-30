<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import PasswordField from '../PasswordField.vue';
import { current, subscribe, supported } from '../push.ts';
import { sound } from '../sound.ts';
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

// ---- the account ----
const doing = ref<'password' | 'email' | 'delete' | null>(null);
const account = useForm({ current_password: '', password: '', email: '' });
const texts = { password: { title: 'Change the password', button: 'Change password' }, email: { title: 'Change the email address', button: 'Change address' }, delete: { title: 'Delete this account', button: 'Delete my account for good' } };
function begin(what: typeof doing.value) { doing.value = what; account.reset(); account.clearErrors(); }
function change() {
    const done = { preserveScroll: true, onSuccess: () => begin(null) };
    if (doing.value === 'delete') account.delete('/account', { onSuccess: () => sessionStorage.clear() });
    else account.put(`/account/${doing.value}`, done);
}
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

        <fieldset>
            <legend>Sound on this device</legend>
            <label><input v-model="sound" type="checkbox" />Play sounds: typewriter keys, the seal, and orders being opened</label>
        </fieldset>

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
            <span v-if="page.props.status && form.recentlySuccessful" role="status">{{ page.props.status }}</span>
        </form>

        <section class="account">
            <h2>Account</h2>
            <p>You sign in with {{ email }}. <a href="/privacy" target="_blank">What we keep about you</a></p>
            <p v-if="page.props.status && account.recentlySuccessful" role="status"><strong>{{ page.props.status }}</strong></p>
            <div v-if="!doing" class="ways">
                <button v-for="(t, what) in texts" :key="what" type="button" @click="begin(what)">{{ t.title }}</button>
            </div>
            <form v-else class="one" @submit.prevent="change">
                <h3>{{ texts[doing].title }}</h3>
                <p v-if="doing === 'delete'">Your name, address and devices are erased, and you leave the games that are still running, so your seats open for others. Nobody can undo this. What you wrote and ordered stays in those games.</p>
                <PasswordField v-model="account.current_password" label="Your password now" :error="account.errors.current_password" />
                <PasswordField v-if="doing === 'password'" v-model="account.password" label="New password" fresh :error="account.errors.password" />
                <div v-if="doing === 'email'"><label>New address <input v-model="account.email" type="email" autocomplete="email" required :aria-invalid="!!account.errors.email" /></label><p v-if="account.errors.email" class="error" role="alert">{{ account.errors.email }}</p></div>
                <p v-if="page.props.errors.game" class="error" role="alert">{{ page.props.errors.game }}</p>
                <div class="ways"><button class="main" :class="{ danger: doing === 'delete' }" :disabled="account.processing">{{ texts[doing].button }}</button><button type="button" @click="begin(null)">Cancel</button></div>
            </form>
        </section>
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
.account { margin-top: 1.8rem; padding-top: 1.4rem; border-top: 1px solid var(--rule); }
.ways { display: flex; flex-wrap: wrap; gap: 0.6rem; }
.one { display: grid; gap: 1rem; }
.one p { margin: 0; }
button.danger { background: var(--wax); border-color: var(--wax); }
button.danger:hover:not(:disabled) { background: #7f1a22; }
</style>
