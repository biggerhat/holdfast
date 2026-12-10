<script setup lang="ts">
import UnitCard from '@/components/gauntlet/UnitCard.vue';
import type { UnitInfo } from '@/types/gauntlet';
import { onMounted, ref } from 'vue';

/** One unit's whole card in a modal (a native dialog: focus stays inside, Esc and the backdrop close it). */
defineProps<{ unit: UnitInfo; traitNames: Record<string, string>; badge: string; commander?: string }>();
const emit = defineEmits<{ close: [] }>();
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
        class="m-auto w-[min(26rem,calc(100vw-1.5rem))] rounded-lg border border-slate-600 bg-slate-950 p-0 text-slate-100 backdrop:bg-black/70"
        :aria-label="`${unit.name}, details`"
        data-testid="unit-dialog"
        @close="emit('close')"
        @click="onClick"
    >
        <UnitCard :unit="unit" :trait-names="traitNames" :badge="badge" :commander="commander" roomy perks />
        <form method="dialog" class="border-t border-slate-700 p-2 text-right">
            <button class="rounded-sm border border-slate-500 px-4 py-1 text-sm uppercase hover:bg-slate-800" autofocus>Close</button>
        </form>
    </dialog>
</template>
