<script setup lang="ts">
import ShopPanel from '@/components/gauntlet/ShopPanel.vue';
import type { RunState, TraitInfo, UnitInfo } from '@/types/gauntlet';
import { onMounted, ref } from 'vue';

/** The shop, in a dialog that opens after every round and from the Shop button. Esc, the backdrop and Done close it. */
defineProps<{ run: RunState; units: Record<string, UnitInfo>; traitInfo: Record<string, TraitInfo>; over: boolean }>();
const emit = defineEmits<{ close: []; buy: [slot: number]; reroll: []; lock: []; buyItem: [slot: number]; xp: []; inspect: [unit: string] }>();
const dialog = ref<HTMLDialogElement | null>(null);
onMounted(() => dialog.value?.showModal());
/** a click on the backdrop (the dialog element itself, outside its box) closes it */
const onClick = (e: MouseEvent) => {
    if (e.target === dialog.value) emit('close');
};
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-[min(70rem,calc(100vw-1rem))] max-w-none rounded-lg border border-fuchsia-400/50 bg-slate-950 p-3 text-slate-100 backdrop:bg-black/70 sm:p-4"
        aria-label="Shop"
        data-testid="shop-dialog"
        @close="emit('close')"
        @click="onClick"
    >
        <div class="flex items-center justify-between gap-3">
            <h2 class="text-lg font-bold uppercase tracking-wide text-fuchsia-300">Round {{ run.round }} shop</h2>
            <span class="hud-num text-xl text-amber-300" aria-label="Gold" data-testid="shop-gold">{{ run.gold }}g</span>
        </div>
        <ShopPanel
            class="mt-2"
            :run="run"
            :units="units"
            :trait-info="traitInfo"
            :over="over"
            @buy="(slot) => emit('buy', slot)"
            @reroll="emit('reroll')"
            @lock="emit('lock')"
            @buy-item="(slot) => emit('buyItem', slot)"
            @xp="emit('xp')"
            @inspect="(unit) => emit('inspect', unit)"
        />
        <form method="dialog" class="mt-2 flex items-center justify-between gap-3 border-t border-slate-700 pt-2">
            <span class="text-xs text-slate-300">1-5 buy · R reroll · K lock the shop · L level up · B reopens this</span>
            <button
                class="rounded-sm bg-fuchsia-400 px-5 py-1.5 text-sm font-bold uppercase text-slate-950 hover:bg-fuchsia-300"
                data-testid="shop-done"
                autofocus
            >
                Done
            </button>
        </form>
    </dialog>
</template>
