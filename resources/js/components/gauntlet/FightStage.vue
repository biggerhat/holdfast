<script setup lang="ts">
import ReplayBoard from '@/components/gauntlet/ReplayBoard.vue';
import type { useReplay } from '@/composables/useReplay';
import type { Floater, Strike } from '@/lib/replay';
import type { Fight } from '@/types/gauntlet';
import { computed } from 'vue';

/**
 * A fight played on the run's own board. Nothing about who won is shown until the replay has reached its end (`revealed`):
 * the verdict, the tally of what is left, the gold. Until then there is only the fight and its controls.
 */
const props = defineProps<{
    fight: Fight;
    verdict: string;
    /** the replay has ended and, for a real fight, been paid out */
    revealed: boolean;
    cells: { key: string; q: number; r: number; terrain: string }[];
    themes: Record<string, string>;
    replay: ReturnType<typeof useReplay>;
}>();
const emit = defineEmits<{ continue: []; stats: [] }>();

const { speed } = props.replay;
const floaters = computed<Floater[]>(() => props.replay.fx.value.floaters);
const strikes = computed<Strike[]>(() => props.replay.fx.value.strikes);
const sides = computed(() => {
    const count = (side: 'a' | 'b') => ({
        left: props.replay.units.value.filter((u) => u.side === side && !u.summoned && u.alive).length,
        all: props.replay.units.value.filter((u) => u.side === side && !u.summoned).length,
    });
    return { you: count('a'), them: count('b') };
});
</script>

<template>
    <section class="space-y-3" data-testid="fight" aria-label="Fight">
        <div class="flex flex-wrap items-baseline justify-between gap-x-4">
            <h2 class="text-xl font-bold">Round {{ fight.round }}: {{ fight.opponent }}</h2>
            <span
                v-if="revealed"
                class="font-bold"
                :class="fight.winner === 'a' ? 'text-emerald-300' : fight.winner === 'b' ? 'text-rose-300' : 'text-slate-300'"
                data-testid="fight-result"
                aria-live="polite"
                >{{ verdict }}</span
            >
        </div>
        <!-- sized to the screen's height, so the fight and the line under it are in view together -->
        <div
            class="mx-auto aspect-[8/9] w-full rounded-lg border border-slate-800 bg-slate-950"
            :style="{ maxWidth: 'min(48rem, max(17rem, calc((100vh - 20rem) * 0.89)))' }"
            data-testid="arena-fight"
        >
            <ReplayBoard
                :cells="cells"
                :walls="fight.walls"
                :units="replay.units.value"
                :floaters="floaters"
                :strikes="strikes"
                :themes="themes"
                :glide-ms="replay.glideMs.value"
            />
        </div>
        <p class="text-sm" data-testid="fight-tally" aria-live="polite">
            <span class="text-cyan-300">Your units standing: {{ sides.you.left }} of {{ sides.you.all }}</span>
            <span class="mx-2 text-slate-400">·</span>
            <span class="text-rose-300">Theirs: {{ sides.them.left }} of {{ sides.them.all }}</span>
            <span v-if="revealed && fight.income" class="ml-2 text-amber-300" data-testid="fight-income">+{{ fight.income }} gold</span>
            <span v-else-if="revealed" class="ml-2 text-slate-300">The fight is over.</span>
        </p>
        <div class="flex flex-wrap items-center gap-3">
            <button
                type="button"
                class="w-20 rounded-sm border border-slate-600 px-3 py-1 text-sm uppercase hover:bg-slate-800"
                @click="replay.toggle()"
            >
                {{ replay.playing.value ? 'Pause' : replay.finished.value ? 'Replay' : 'Play' }}
            </button>
            <input
                type="range"
                min="0"
                :max="replay.end.value"
                step="1"
                :value="Math.floor(replay.clock.value)"
                class="min-w-32 flex-1"
                aria-label="Time in the fight"
                @input="replay.scrubTo(Number(($event.target as HTMLInputElement).value))"
            />
            <div class="flex gap-1" role="group" aria-label="Speed">
                <button
                    v-for="s in [1, 2, 4]"
                    :key="s"
                    type="button"
                    class="rounded-sm border px-2 py-1 text-xs hover:bg-slate-800"
                    :class="speed === s ? 'border-cyan-400 text-cyan-300' : 'border-slate-600 text-slate-300'"
                    @click="speed = s"
                >
                    {{ s }}x
                </button>
            </div>
            <button
                type="button"
                class="rounded-sm border border-slate-600 px-3 py-1 text-sm uppercase hover:bg-slate-800"
                data-testid="skip-fight"
                @click="replay.skipToEnd()"
            >
                Skip
            </button>
            <button
                type="button"
                class="rounded-sm border border-slate-600 px-3 py-1 text-sm uppercase hover:bg-slate-800"
                data-testid="fight-stats"
                @click="emit('stats')"
            >
                Stats
            </button>
            <button
                type="button"
                class="rounded-sm bg-fuchsia-400 px-5 py-1.5 font-bold uppercase text-slate-950 hover:bg-fuchsia-300 disabled:opacity-40"
                :disabled="!revealed"
                data-testid="continue"
                @click="emit('continue')"
            >
                Continue
            </button>
        </div>
    </section>
</template>
