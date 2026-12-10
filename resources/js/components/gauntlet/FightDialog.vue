<script setup lang="ts">
import ReplayBoard from '@/components/gauntlet/ReplayBoard.vue';
import type { useReplay } from '@/composables/useReplay';
import type { Floater, Strike } from '@/lib/replay';
import type { Fight } from '@/types/gauntlet';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{
    fight: Fight;
    verdict: string;
    cells: { key: string; q: number; r: number; terrain: string }[];
    themes: Record<string, string>;
    replay: ReturnType<typeof useReplay>;
}>();
const emit = defineEmits<{ close: [] }>();

const { speed } = props.replay;
const floaters = computed<Floater[]>(() => props.replay.fx.value.floaters);
const strikes = computed<Strike[]>(() => props.replay.fx.value.strikes);

// who is left when the fight ends: what the player learns from a loss
const sides = computed(() => {
    const count = (side: 'a' | 'b') => ({
        left: props.replay.units.value.filter((u) => u.side === side && u.alive).length,
        all: props.replay.units.value.filter((u) => u.side === side).length,
    });
    return { you: count('a'), them: count('b') };
});

const dialog = ref<HTMLElement | null>(null);
const keep = ref<HTMLButtonElement | null>(null);
const before = typeof document === 'undefined' ? null : (document.activeElement as HTMLElement | null);
const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape') {
        e.preventDefault();
        emit('close');
    }
    // keep Tab inside the dialog
    if (e.key === 'Tab' && dialog.value) {
        const items = [...dialog.value.querySelectorAll<HTMLElement>('button, input, [tabindex]:not([tabindex="-1"])')].filter(
            (el) => !el.hasAttribute('disabled'),
        );
        if (!items.length) return;
        const first = items[0];
        const last = items[items.length - 1];
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    }
};
onMounted(() => {
    document.addEventListener('keydown', onKey);
    nextTick(() => keep.value?.focus());
});
onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
    before?.focus?.();
});
</script>

<template>
    <div class="fixed inset-0 z-30 flex items-center justify-center bg-black/70 p-3" data-testid="fight">
        <div
            ref="dialog"
            class="w-full max-w-3xl space-y-3 rounded-lg border border-slate-600 bg-slate-950 p-4"
            role="dialog"
            aria-modal="true"
            aria-label="Fight"
        >
            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                <h2 class="text-xl font-bold">{{ fight.rehearsal ? 'Test fight, round' : 'Round' }} {{ fight.round }}: {{ fight.opponent }}</h2>
                <span
                    class="font-bold"
                    :class="fight.winner === 'a' ? 'text-emerald-300' : fight.winner === 'b' ? 'text-rose-300' : 'text-slate-300'"
                    data-testid="fight-result"
                    >{{ verdict }}</span
                >
            </div>
            <div class="aspect-[4/3] max-h-[26rem] w-full rounded-lg border border-slate-800">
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
                <span class="mx-2 text-slate-500">·</span>
                <span class="text-rose-300">Theirs: {{ sides.them.left }} of {{ sides.them.all }}</span>
                <span v-if="replay.finished.value && fight.income" class="ml-2 text-amber-300" data-testid="fight-income"
                    >+{{ fight.income }} gold</span
                >
                <span v-else-if="replay.finished.value" class="ml-2 text-slate-400">The fight is over.</span>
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
                    @click="replay.skipToEnd()"
                >
                    Skip
                </button>
                <button
                    ref="keep"
                    type="button"
                    class="rounded-sm bg-fuchsia-400 px-5 py-1.5 font-bold uppercase text-slate-950 hover:bg-fuchsia-300"
                    data-testid="continue"
                    @click="emit('close')"
                >
                    Continue
                </button>
            </div>
            <p class="text-xs text-slate-400">Esc closes this.</p>
        </div>
    </div>
</template>
