<script setup lang="ts">
import ReplayBoard from '@/components/gauntlet/ReplayBoard.vue';
import { useReplay } from '@/composables/useReplay';
import type { BattleEvent, Floater, SetupUnit, Strike } from '@/lib/replay';
import { computed, onMounted, ref, toRef } from 'vue';

/**
 * A fight another run had against one of your boards, replayed from the board's side: its owner watches how it did. Esc, the
 * backdrop and Close close it.
 */
const props = defineProps<{
    fight: { round: number; challenger: string; winner: 'a' | 'b' | 'draw'; walls: string[]; setup: SetupUnit[]; events: BattleEvent[] };
    cells: { key: string; q: number; r: number; terrain: string }[];
    themes: Record<string, string>;
}>();
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement | null>(null);
onMounted(() => dialog.value?.showModal());
const onClick = (e: MouseEvent) => {
    if (e.target === dialog.value) emit('close');
};
const replay = useReplay(
    toRef(() => props.fight.setup),
    toRef(() => props.fight.events),
);
const floaters = computed<Floater[]>(() => replay.fx.value.floaters);
const strikes = computed<Strike[]>(() => replay.fx.value.strikes);
// your board stands as the second side here: it won when the challenger lost
const result = computed(() => (props.fight.winner === 'b' ? 'Your board won' : props.fight.winner === 'a' ? 'Your board lost' : 'A draw'));
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-[min(48rem,calc(100vw-1rem))] max-w-none rounded-lg border border-fuchsia-400/50 bg-slate-950 p-3 text-slate-100 backdrop:bg-black/70 sm:p-4"
        :aria-label="`Round ${fight.round}: ${fight.challenger} against your board`"
        data-testid="ghost-fight"
        @close="emit('close')"
        @click="onClick"
    >
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-lg font-bold">Round {{ fight.round }}: {{ fight.challenger }} against your board</h2>
            <span
                class="font-bold"
                :class="fight.winner === 'b' ? 'text-emerald-300' : fight.winner === 'a' ? 'text-rose-300' : 'text-slate-300'"
                data-testid="ghost-fight-result"
                >{{ result }}</span
            >
        </div>
        <div class="mx-auto mt-2 aspect-[8/9] w-full max-w-[min(40rem,62vh)] rounded-lg border border-slate-800 bg-slate-950">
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
        <p class="mt-1 text-xs text-slate-300">Your board is the one in rose, the challenger the one in cyan.</p>
        <form method="dialog" class="mt-2 flex items-center justify-between gap-3 border-t border-slate-700 pt-2">
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    class="rounded-sm border border-slate-600 px-3 py-1 text-xs uppercase hover:bg-slate-800"
                    @click="replay.toggle()"
                >
                    {{ replay.playing.value ? 'Pause' : replay.finished.value ? 'Replay' : 'Play' }}
                </button>
                <button
                    type="button"
                    class="rounded-sm border border-slate-600 px-3 py-1 text-xs uppercase hover:bg-slate-800"
                    @click="replay.skipToEnd()"
                >
                    Skip
                </button>
            </div>
            <button class="rounded-sm bg-fuchsia-400 px-5 py-1.5 text-sm font-bold uppercase text-slate-950 hover:bg-fuchsia-300" autofocus>
                Close
            </button>
        </form>
    </dialog>
</template>
