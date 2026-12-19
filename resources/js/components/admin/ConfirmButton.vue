<script setup lang="ts">
import { ref } from 'vue';

/** A button that asks first (a native dialog): for the admin actions that cannot be undone. `confirm` runs when they agree. */
const props = defineProps<{ label: string; title: string; body: string; danger?: boolean; testid?: string }>();
const emit = defineEmits<{ confirm: [] }>();
const dialog = ref<HTMLDialogElement | null>(null);
const yes = () => {
    dialog.value?.close();
    emit('confirm');
};
</script>

<template>
    <button
        type="button"
        class="min-h-9 rounded-sm border px-3 text-sm font-semibold"
        :class="danger ? 'border-rose-500/70 text-rose-200 hover:bg-rose-950' : 'border-slate-500 text-slate-100 hover:bg-slate-800'"
        :data-testid="testid"
        @click="dialog?.showModal()"
    >
        {{ props.label }}
    </button>
    <dialog
        ref="dialog"
        class="m-auto w-[min(26rem,calc(100vw-1.5rem))] rounded-lg border border-slate-600 bg-slate-950 p-4 text-slate-100 backdrop:bg-black/70"
        :aria-label="title"
    >
        <h2 class="text-lg font-bold">{{ title }}</h2>
        <p class="mt-2 text-sm text-slate-200">{{ body }}</p>
        <div class="mt-4 flex justify-end gap-2">
            <button type="button" class="min-h-9 rounded-sm border border-slate-600 px-4 text-sm hover:bg-slate-800" @click="dialog?.close()">
                Cancel
            </button>
            <button
                type="button"
                class="min-h-9 rounded-sm px-4 text-sm font-bold text-slate-950"
                :class="danger ? 'bg-rose-400 hover:bg-rose-300' : 'bg-cyan-300 hover:bg-cyan-200'"
                :data-testid="testid ? `${testid}-yes` : undefined"
                @click="yes"
            >
                {{ props.label }}
            </button>
        </div>
    </dialog>
</template>
