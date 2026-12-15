import { ref, watch } from 'vue';

/**
 * Gauntlet sounds, made in the browser (Web Audio oscillators and a little noise): nothing to download or credit. One
 * switch for all of them, kept in the browser (`gauntlet-sound`). The audio context starts on the first sound after a
 * click or key, as browsers require; until then sounds are skipped silently.
 */
export type Sound =
    | 'buy'
    | 'sell'
    | 'merge'
    | 'reroll'
    | 'level'
    | 'place'
    | 'hit'
    | 'crit'
    | 'death'
    | 'win'
    | 'lose'
    | 'draw'
    | 'relic'
    | 'fight'
    | 'shot'
    | 'leak'
    | 'horn';

const KEY = 'gauntlet-sound';
const stored = typeof localStorage !== 'undefined' ? localStorage.getItem(KEY) : null;
export const soundOn = ref(stored !== 'off');
watch(soundOn, (on) => localStorage.setItem(KEY, on ? 'on' : 'off'));

let ctx: AudioContext | null = null;
let master: GainNode | null = null;
let noise: AudioBuffer | null = null;
const last: Partial<Record<Sound, number>> = {};
/** the shortest gap between two of the same sound, in ms: a fight's hits come many to a tick */
const GAP: Partial<Record<Sound, number>> = { hit: 70, crit: 120, death: 90, place: 40, shot: 55, leak: 140 };

function audio(): AudioContext | null {
    if (typeof window === 'undefined' || !('AudioContext' in window)) return null;
    if (!ctx) {
        ctx = new AudioContext();
        master = ctx.createGain();
        master.gain.value = 0.22;
        master.connect(ctx.destination);
        noise = ctx.createBuffer(1, ctx.sampleRate * 0.3, ctx.sampleRate);
        const data = noise.getChannelData(0);
        for (let i = 0; i < data.length; i++) data[i] = Math.random() * 2 - 1;
    }
    if (ctx.state === 'suspended') void ctx.resume();
    return ctx.state === 'running' ? ctx : null;
}

/** One note: a frequency (or a slide from one to another), a wave, a start offset and a length, in seconds. */
function tone(a: AudioContext, freq: number, at: number, length: number, options: { to?: number; wave?: OscillatorType; volume?: number } = {}) {
    const o = a.createOscillator();
    const g = a.createGain();
    const t = a.currentTime + at;
    o.type = options.wave ?? 'triangle';
    o.frequency.setValueAtTime(freq, t);
    if (options.to) o.frequency.exponentialRampToValueAtTime(options.to, t + length);
    g.gain.setValueAtTime(0.0001, t);
    g.gain.exponentialRampToValueAtTime(options.volume ?? 0.6, t + 0.01);
    g.gain.exponentialRampToValueAtTime(0.0001, t + length);
    o.connect(g).connect(master!);
    o.start(t);
    o.stop(t + length + 0.02);
}

/** A burst of filtered noise: thuds and swishes. */
function burst(a: AudioContext, at: number, length: number, filter: number, volume: number, type: BiquadFilterType = 'lowpass') {
    const s = a.createBufferSource();
    s.buffer = noise;
    const f = a.createBiquadFilter();
    f.type = type;
    f.frequency.value = filter;
    const g = a.createGain();
    const t = a.currentTime + at;
    g.gain.setValueAtTime(volume, t);
    g.gain.exponentialRampToValueAtTime(0.0001, t + length);
    s.connect(f).connect(g).connect(master!);
    s.start(t);
    s.stop(t + length + 0.02);
}

const SOUNDS: Record<Sound, (a: AudioContext) => void> = {
    buy: (a) => tone(a, 520, 0, 0.09, { to: 780 }),
    sell: (a) => {
        tone(a, 1320, 0, 0.06, { wave: 'square', volume: 0.18 });
        tone(a, 1760, 0.06, 0.12, { wave: 'square', volume: 0.18 });
    },
    merge: (a) => [523, 659, 784, 1047].forEach((f, i) => tone(a, f, i * 0.06, 0.16, { volume: 0.5 })),
    reroll: (a) => burst(a, 0, 0.16, 2400, 0.35, 'bandpass'),
    level: (a) => {
        tone(a, 440, 0, 0.12);
        tone(a, 660, 0.1, 0.22);
    },
    place: (a) => tone(a, 300, 0, 0.05, { to: 220, volume: 0.35 }),
    hit: (a) => burst(a, 0, 0.07, 900, 0.5),
    crit: (a) => {
        burst(a, 0, 0.12, 2200, 0.7);
        tone(a, 180, 0, 0.12, { to: 90, wave: 'sawtooth', volume: 0.25 });
    },
    death: (a) => tone(a, 330, 0, 0.3, { to: 110, wave: 'sawtooth', volume: 0.22 }),
    fight: (a) => {
        burst(a, 0, 0.25, 600, 0.4);
        tone(a, 196, 0, 0.3, { wave: 'square', volume: 0.15 });
    },
    win: (a) => [523, 659, 784, 1047].forEach((f, i) => tone(a, f, i * 0.09, i === 3 ? 0.45 : 0.14, { volume: 0.5 })),
    lose: (a) => [392, 330, 262].forEach((f, i) => tone(a, f, i * 0.14, i === 2 ? 0.5 : 0.16, { wave: 'sawtooth', volume: 0.2 })),
    draw: (a) => [440, 440].forEach((f, i) => tone(a, f, i * 0.14, 0.14, { volume: 0.4 })),
    shot: (a) => tone(a, 880, 0, 0.05, { to: 520, wave: 'square', volume: 0.1 }),
    leak: (a) => {
        tone(a, 120, 0, 0.35, { to: 60, wave: 'sawtooth', volume: 0.35 });
        burst(a, 0, 0.2, 400, 0.5);
    },
    horn: (a) => {
        tone(a, 220, 0, 0.5, { wave: 'sawtooth', volume: 0.18 });
        tone(a, 330, 0.12, 0.5, { wave: 'sawtooth', volume: 0.14 });
    },
    relic: (a) => [784, 988, 1175, 1568].forEach((f, i) => tone(a, f, i * 0.05, 0.3, { wave: 'sine', volume: 0.35 })),
};

export function play(sound: Sound): void {
    if (!soundOn.value) return;
    const now = performance.now();
    if (now - (last[sound] ?? -Infinity) < (GAP[sound] ?? 0)) return;
    last[sound] = now;
    const a = audio();
    if (a) SOUNDS[sound](a);
}
