<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

/**
 * Give the game up, from any game: a small button and a plain question first (nothing is undone). `what` says in words what
 * happens, because it is different in each game. The server's one door is `games.quit`.
 */
const props = defineProps<{ uuid: string; what: string }>();
const dialog = ref<HTMLDialogElement | null>(null);
const busy = ref(false);
const quit = () => {
    busy.value = true;
    router.post(
        route('games.quit', props.uuid),
        {},
        {
            preserveScroll: true,
            onSuccess: () => dialog.value?.close(),
            onFinish: () => (busy.value = false),
        },
    );
};
</script>

<template>
    <button
        type="button"
        class="min-h-8 rounded-sm border border-slate-600 px-2 text-xs font-bold uppercase tracking-wide text-slate-300 hover:border-rose-400 hover:text-rose-200 focus-visible:outline focus-visible:outline-2 focus-visible:outline-rose-300"
        data-testid="quit"
        @click="dialog?.showModal()"
    >
        Quit
    </button>
    <dialog
        ref="dialog"
        class="m-auto w-[min(26rem,calc(100vw-1.5rem))] rounded-lg border border-rose-400/60 bg-slate-950 p-4 text-slate-100 backdrop:bg-black/70"
        aria-labelledby="quit-title"
        data-testid="quit-dialog"
    >
        <h2 id="quit-title" class="text-lg font-bold uppercase tracking-wide text-rose-200">Quit this game?</h2>
        <p class="mt-2 text-sm text-slate-200">{{ what }}</p>
        <p class="mt-1 text-sm text-slate-300">This cannot be undone.</p>
        <div class="mt-4 flex flex-wrap justify-end gap-2">
            <button
                type="button"
                class="min-h-9 rounded-sm border border-slate-600 px-4 text-sm uppercase hover:bg-slate-800"
                data-testid="quit-cancel"
                @click="dialog?.close()"
            >
                Keep playing
            </button>
            <button
                type="button"
                class="min-h-9 rounded-sm bg-rose-400 px-4 text-sm font-bold uppercase text-slate-950 hover:bg-rose-300 disabled:opacity-50"
                :disabled="busy"
                data-testid="quit-confirm"
                @click="quit"
            >
                Quit
            </button>
        </div>
    </dialog>
</template>
