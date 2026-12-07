import { ref, watch, type Ref } from 'vue';

const KEY = 'holdfast.sound';

/**
 * Tell the player it is their turn (or they must answer) when the tab is in the background with a short beep, unless they
 * turned the sound off. (The tab title is set by the page's Head.)
 */
export function useTurnAlert(needsMe: Ref<boolean>) {
    const sound = ref(typeof localStorage === 'undefined' || localStorage.getItem(KEY) !== 'off');
    const toggleSound = () => {
        sound.value = !sound.value;
        localStorage.setItem(KEY, sound.value ? 'on' : 'off');
        if (sound.value) beep(0.05);
    };

    let ctx: AudioContext | undefined;
    function beep(volume = 0.12) {
        try {
            ctx ??= new AudioContext();
            const o = ctx.createOscillator();
            const g = ctx.createGain();
            o.type = 'sine';
            o.frequency.value = 660;
            g.gain.value = volume;
            o.connect(g).connect(ctx.destination);
            o.start();
            g.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.35);
            o.stop(ctx.currentTime + 0.4);
        } catch {
            // no audio available: the title still changes
        }
    }

    watch(needsMe, (now, before) => {
        if (now && !before && document.hidden && sound.value) beep();
    });

    return { sound, toggleSound };
}
