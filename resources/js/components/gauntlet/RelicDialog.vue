<script setup lang="ts">
import type { Relic } from '@/types/gauntlet';
import { onMounted, ref } from 'vue';

/** The reward for a boss: take one of the relics, or the gold instead. It stays open until one is chosen (Esc does not close it). */
defineProps<{ offer: Relic[]; skipGold: number; busy: boolean; augment?: boolean }>();
const emit = defineEmits<{ take: [index: number]; skip: [] }>();
const dialog = ref<HTMLDialogElement | null>(null);
onMounted(() => dialog.value?.showModal());
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-[min(40rem,calc(100vw-1.5rem))] rounded-lg border border-fuchsia-400/60 bg-slate-950 p-4 text-slate-100 backdrop:bg-black/70"
        aria-labelledby="relic-title"
        data-testid="relic-dialog"
        @cancel.prevent
    >
        <h2 id="relic-title" class="text-xl font-bold uppercase tracking-wide text-fuchsia-300">
            {{ augment ? 'Choose an augment' : 'Choose a relic' }}
        </h2>
        <p class="mt-1 text-sm text-slate-300">
            {{
                augment
                    ? 'A new round begins. An augment stays with you for the rest of the run.'
                    : 'The boss is beaten. A relic stays with you for the rest of the run.'
            }}
        </p>
        <ul class="mt-3 grid gap-2 sm:grid-cols-3">
            <li v-for="(r, i) in offer" :key="r.id">
                <button
                    type="button"
                    class="flex h-full w-full flex-col gap-1 rounded-md border border-slate-600 bg-slate-900 p-3 text-left hover:border-fuchsia-300 hover:bg-slate-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-fuchsia-300 disabled:opacity-40"
                    :disabled="busy"
                    :data-relic="i"
                    @click="emit('take', i)"
                >
                    <span class="font-bold text-slate-50">{{ r.name }}</span>
                    <span class="text-sm text-slate-200">{{ r.text }}</span>
                    <span v-if="r.flavor" class="text-xs italic text-slate-300">{{ r.flavor }}</span>
                    <span class="mt-auto pt-1 text-xs font-bold uppercase tracking-wider text-fuchsia-300" aria-hidden="true">Take</span>
                </button>
            </li>
        </ul>
        <div class="mt-3 text-right">
            <button
                type="button"
                class="rounded-sm border border-slate-500 px-4 py-1 text-sm uppercase hover:bg-slate-800 disabled:opacity-40"
                :disabled="busy"
                data-testid="skip-relic"
                @click="emit('skip')"
            >
                Take {{ skipGold }} gold instead
            </button>
        </div>
    </dialog>
</template>
