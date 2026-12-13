<script setup lang="ts">
import type { RunState } from '@/types/gauntlet';
import { onMounted, ref } from 'vue';

/** The camp's visitor: two answers, and the shop opens once one is chosen. It stays open until then (Esc does not close it). */
defineProps<{ event: NonNullable<RunState['event']>; busy: boolean }>();
const emit = defineEmits<{ choose: [index: number] }>();
const dialog = ref<HTMLDialogElement | null>(null);
onMounted(() => dialog.value?.showModal());
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-[min(36rem,calc(100vw-1.5rem))] rounded-lg border border-fuchsia-400/60 bg-slate-950 p-4 text-slate-100 backdrop:bg-black/70"
        aria-labelledby="event-title"
        data-testid="event-dialog"
        @cancel.prevent
    >
        <h2 id="event-title" class="text-xl font-bold uppercase tracking-wide text-fuchsia-300">{{ event.name }}</h2>
        <p class="mt-1 text-sm text-slate-200">{{ event.text }}</p>
        <p v-if="event.flavor" class="mt-1 text-xs italic text-slate-300" data-testid="event-flavor">{{ event.flavor }}</p>
        <ul class="mt-3 grid gap-2 sm:grid-cols-2">
            <li v-for="(c, i) in event.choices" :key="i">
                <button
                    type="button"
                    class="flex h-full w-full flex-col gap-1 rounded-md border border-slate-600 bg-slate-900 p-3 text-left hover:border-fuchsia-300 hover:bg-slate-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-fuchsia-300 disabled:opacity-50"
                    :disabled="busy || !!c.problem"
                    :data-event-choice="i"
                    @click="emit('choose', i)"
                >
                    <span class="font-bold text-slate-50">{{ c.label }}</span>
                    <span class="text-sm text-slate-200">{{ c.text }}</span>
                    <span v-if="c.problem" class="text-xs text-amber-200">{{ c.problem }}</span>
                </button>
            </li>
        </ul>
    </dialog>
</template>
