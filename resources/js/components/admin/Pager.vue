<script setup lang="ts">
import { router } from '@inertiajs/vue3';

/** Previous and next for a page of rows (`paged()` on the server); keeps the filters in the URL. */
const props = defineProps<{ page: number; lastPage: number; total: number; noun: string }>();
const go = (n: number) => {
    const url = new URL(window.location.href);
    url.searchParams.set('page', String(n));
    router.get(url.pathname + url.search, {}, { preserveScroll: false, preserveState: true });
};
</script>

<template>
    <nav class="mt-3 flex items-center justify-between text-sm text-slate-300" :aria-label="`${noun} pages`">
        <span data-testid="pager-total">{{ total }} {{ noun }}</span>
        <span v-if="lastPage > 1" class="flex items-center gap-2">
            <button
                class="min-h-8 rounded-sm border border-slate-600 px-3 hover:bg-slate-800 disabled:opacity-40"
                :disabled="props.page <= 1"
                @click="go(props.page - 1)"
            >
                Previous
            </button>
            <span>{{ page }} / {{ lastPage }}</span>
            <button
                class="min-h-8 rounded-sm border border-slate-600 px-3 hover:bg-slate-800 disabled:opacity-40"
                :disabled="props.page >= lastPage"
                @click="go(props.page + 1)"
            >
                Next
            </button>
        </span>
    </nav>
</template>
