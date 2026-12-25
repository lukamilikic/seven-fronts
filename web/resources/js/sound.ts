import { ref, watch } from 'vue';
import key from '../sounds/key.wav';

/** Remembered on this device. A browser that blocks storage just starts with sound on. */
export const sound = ref(true);
try { sound.value = localStorage.getItem('sound') !== 'off'; } catch { /* keep it on */ }
watch(sound, (on) => { try { localStorage.setItem('sound', on ? 'on' : 'off'); } catch { /* lasts until the page closes */ } });

// Not an <audio> element: on a phone that would stop the music someone is playing.
let context: AudioContext | undefined;
let loaded: Promise<AudioBuffer> | undefined;
export async function click() {
    context ??= new AudioContext();
    void context.resume(); // must run inside the press itself
    loaded ??= fetch(key).then((r) => r.arrayBuffer()).then((b) => context!.decodeAudioData(b));
    const source = new AudioBufferSourceNode(context, { buffer: await loaded });
    source.connect(context.destination);
    source.start();
}
