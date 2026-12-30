import { ref, watch } from 'vue';

/** Remembered on this device. A browser that blocks storage just starts with sound on. */
export const sound = ref(true);
try { sound.value = localStorage.getItem('sound') !== 'off'; } catch { /* keep it on */ }
watch(sound, (on) => { try { localStorage.setItem('sound', on ? 'on' : 'off'); } catch { /* lasts until the page closes */ } });

// Everything is made here from noise and a falling tone, so there are no recordings to license or load.
// Not an <audio> element: on a phone that would stop the music someone is playing.
let context: AudioContext | undefined;
let noise: AudioBuffer | undefined;

interface Burst { at?: number; length: number; volume: number; from: number; to?: number; kind?: BiquadFilterType; sharp?: number; rise?: number }
function burst(c: AudioContext, { at = 0, length, volume, from, to = from, kind = 'bandpass', sharp = 1, rise = 0.002 }: Burst) {
    noise ??= (() => { const b = c.createBuffer(1, c.sampleRate, c.sampleRate); b.getChannelData(0).forEach((_, i, d) => { d[i] = Math.random() * 2 - 1; }); return b; })();
    const start = c.currentTime + at;
    const source = new AudioBufferSourceNode(c, { buffer: noise, loop: true });
    const filter = new BiquadFilterNode(c, { type: kind, frequency: from, Q: sharp });
    const gain = new GainNode(c, { gain: 0 });
    filter.frequency.setValueAtTime(from, start);
    filter.frequency.exponentialRampToValueAtTime(to, start + length);
    gain.gain.setValueAtTime(0.0001, start);
    gain.gain.exponentialRampToValueAtTime(volume, start + rise);
    gain.gain.exponentialRampToValueAtTime(0.0001, start + length);
    source.connect(filter).connect(gain).connect(c.destination);
    source.start(start, Math.random() * 0.5, length + 0.02);
}
function thump(c: AudioContext, from: number, to: number, length: number, volume: number) {
    const tone = new OscillatorNode(c, { frequency: from });
    const gain = new GainNode(c, { gain: volume });
    tone.frequency.exponentialRampToValueAtTime(to, c.currentTime + length);
    gain.gain.exponentialRampToValueAtTime(0.0001, c.currentTime + length);
    tone.connect(gain).connect(c.destination);
    tone.start();
    tone.stop(c.currentTime + length);
}

const sounds = {
    /** A typewriter key, for writing. */
    key: (c: AudioContext) => { burst(c, { length: 0.035, volume: 0.22, from: 2600, sharp: 1.6 }); burst(c, { at: 0.012, length: 0.05, volume: 0.12, from: 900 }); thump(c, 190, 90, 0.05, 0.12); },
    /** The seal pressed into wax. */
    seal: (c: AudioContext) => { thump(c, 130, 42, 0.22, 0.55); burst(c, { length: 0.09, volume: 0.3, from: 500, to: 180, kind: 'lowpass' }); burst(c, { at: 0.13, length: 0.16, volume: 0.035, from: 3200, to: 1800 }); },
    /** Envelopes torn open. */
    open: (c: AudioContext) => { burst(c, { length: 0.34, volume: 0.16, from: 1300, to: 5200, sharp: 0.7, rise: 0.12 }); burst(c, { at: 0.3, length: 0.18, volume: 0.09, from: 4200, to: 1500, sharp: 0.6, rise: 0.03 }); },
};
/** A sound that cannot play must never get in the way. */
export function play(name: keyof typeof sounds) {
    if (!sound.value) return;
    try {
        context ??= new AudioContext();
        void context.resume(); // must run inside the press itself
        if (context.state !== 'suspended' || navigator.userActivation?.isActive) sounds[name](context);
    } catch { /* no sound, then */ }
}
