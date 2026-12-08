<script setup lang="ts">
import CardFace from '@/components/game/CardFace.vue';
import type { CardDef } from '@/types/game';
import { computed, onBeforeUnmount, onMounted } from 'vue';

/** A discard pile, face up: what a player has already used. */
const props = defineProps<{ title: string; ids: string[]; cards: Record<string, CardDef> }>();
const emit = defineEmits<{ close: [] }>();
const grouped = computed(() => {
    const counts = new Map<string, number>();
    for (const id of props.ids) counts.set(id, (counts.get(id) ?? 0) + 1);
    return [...counts.entries()].map(([id, count]) => ({ id, count, card: props.cards[id] })).filter((c) => c.card);
});
const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape') {
        e.stopPropagation();
        emit('close');
    }
};
onMounted(() => window.addEventListener('keydown', onKey, true));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey, true));
</script>

<template>
    <Teleport to="body">
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/80 p-4"
            role="dialog"
            aria-modal="true"
            :aria-label="title"
            @click.self="emit('close')"
        >
            <div
                class="max-h-[85vh] w-full max-w-3xl overflow-y-auto rounded-lg border border-slate-700 bg-slate-900 p-4 text-slate-100"
                data-testid="pile"
            >
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-lg font-bold">
                        {{ title }} <span class="text-sm font-normal text-slate-400">({{ ids.length }})</span>
                    </h2>
                    <button type="button" class="rounded border border-slate-600 px-3 py-1 text-sm hover:bg-slate-800" @click="emit('close')">
                        Close
                    </button>
                </div>
                <p v-if="!grouped.length" class="text-sm text-slate-400">Nothing here yet.</p>
                <ul class="flex flex-wrap gap-3">
                    <li v-for="g in grouped" :key="g.id" class="w-56 shrink-0"><CardFace :card="g.card" :count="g.count" as="div" /></li>
                </ul>
            </div>
        </div>
    </Teleport>
</template>
