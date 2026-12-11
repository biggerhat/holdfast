import { effectsAt, lastTick, stateAt, TICKS_PER_SECOND, type BattleEvent, type SetupUnit } from '@/lib/replay';
import { computed, onBeforeUnmount, onMounted, ref, watch, type Ref } from 'vue';

/**
 * Playing a recorded fight: a clock that runs from 0 to the end of the fight plus one tick (tick -1 is the board before
 * anything happens), play and pause, speed, scrubbing, and the unit state and effects for wherever the clock is.
 */
export function useReplay(setup: Ref<SetupUnit[]>, events: Ref<BattleEvent[]>, options: { autoplay?: boolean } = {}) {
    const end = computed(() => lastTick(events.value) + 1);
    const clock = ref(0);
    const playing = ref(false);
    const speed = ref(1);

    const tick = computed(() => Math.floor(clock.value) - 1);
    const seconds = computed(() => (Math.max(0, tick.value) / TICKS_PER_SECOND).toFixed(1));
    const finished = computed(() => clock.value >= end.value);

    let frame = 0;
    let last = 0;
    function loop(now: number) {
        if (playing.value) {
            clock.value = Math.min(end.value, clock.value + ((now - last) / 1000) * TICKS_PER_SECOND * speed.value);
            if (clock.value >= end.value) playing.value = false;
        }
        last = now;
        frame = requestAnimationFrame(loop);
    }
    onMounted(() => {
        last = performance.now();
        frame = requestAnimationFrame(loop);
        if (options.autoplay !== false && events.value.length) playing.value = true;
    });
    onBeforeUnmount(() => cancelAnimationFrame(frame));
    // a different fight starts from its beginning
    // (a reload that brings the same fight again, as collecting the result does, is not a different fight)
    watch(events, (now, before) => {
        if (before && now.length === before.length && JSON.stringify(now) === JSON.stringify(before)) return;
        clock.value = 0;
        playing.value = options.autoplay !== false && events.value.length > 0;
    });

    const toggle = () => {
        if (finished.value) clock.value = 0;
        playing.value = !playing.value;
    };
    const restart = () => {
        clock.value = 0;
        playing.value = true;
    };
    const skipToEnd = () => {
        playing.value = false;
        clock.value = end.value;
    };
    const scrubTo = (value: number) => {
        playing.value = false;
        clock.value = value;
    };

    const units = computed(() => Object.values(stateAt(setup.value, events.value, tick.value)));
    const fx = computed(() => effectsAt(events.value, clock.value - 1));
    const glideMs = computed(() => (playing.value ? Math.round(420 / speed.value) : 0));

    return { end, clock, playing, speed, tick, seconds, finished, toggle, restart, skipToEnd, scrubTo, units, fx, glideMs };
}
