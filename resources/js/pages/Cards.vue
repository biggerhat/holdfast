<script setup lang="ts">
import CardFace from '@/components/game/CardFace.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import type { CardDef } from '@/types/game';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{ cards: CardDef[]; owners: Record<string, { kind: string; id: string; name: string }[]> }>();

const q = ref('');
const type = ref<'all' | 'action' | 'reaction' | 'item'>('all');
const cost = ref<'all' | number>('all');
const costs = computed(() => [...new Set(props.cards.map((c) => c.cost))].sort((a, b) => a - b));

const shown = computed(() =>
    props.cards
        .filter((c) => type.value === 'all' || c.type === type.value)
        .filter((c) => cost.value === 'all' || c.cost === cost.value)
        .filter((c) => {
            const needle = q.value.trim().toLowerCase();
            return !needle || c.name.toLowerCase().includes(needle) || c.text.toLowerCase().includes(needle);
        })
        .sort((a, b) => a.cost - b.cost || a.name.localeCompare(b.name)),
);
const chip = 'rounded-sm border px-3 py-1 text-sm uppercase tracking-wide';
</script>

<template>
    <Head title="Cards" />
    <SiteLayout>
        <div class="mx-auto max-w-6xl px-4 py-10">
            <h1 class="text-4xl font-bold uppercase tracking-wider">Card library</h1>
            <p class="mt-3 max-w-2xl text-lg text-slate-300">Every card in the game. Each shows which Champion, Coach or Sponsor brings it.</p>

            <div class="mt-6 flex flex-wrap items-center gap-2">
                <input
                    v-model="q"
                    type="search"
                    placeholder="Search name or text"
                    aria-label="Search cards"
                    class="w-56 rounded-sm border border-slate-700 bg-slate-950 px-3 py-1.5 text-sm"
                />
                <button
                    v-for="t in ['all', 'action', 'reaction', 'item'] as const"
                    :key="t"
                    :class="[
                        chip,
                        type === t ? 'border-cyan-400 bg-cyan-400/10 text-cyan-200' : 'border-slate-700 text-slate-300 hover:bg-slate-800',
                    ]"
                    @click="type = t"
                >
                    {{ t }}
                </button>
                <span class="mx-2 hidden h-5 w-px bg-slate-700 sm:block"></span>
                <button
                    :class="[
                        chip,
                        cost === 'all' ? 'border-cyan-400 bg-cyan-400/10 text-cyan-200' : 'border-slate-700 text-slate-300 hover:bg-slate-800',
                    ]"
                    @click="cost = 'all'"
                >
                    Any cost
                </button>
                <button
                    v-for="c in costs"
                    :key="c"
                    :class="[
                        chip,
                        'hud-num',
                        cost === c ? 'border-cyan-400 bg-cyan-400/10 text-cyan-200' : 'border-slate-700 text-slate-300 hover:bg-slate-800',
                    ]"
                    @click="cost = c"
                >
                    {{ c }}⚡
                </button>
            </div>
            <p class="mt-3 text-sm text-slate-400" aria-live="polite">{{ shown.length }} of {{ cards.length }} cards</p>

            <h2 class="sr-only">The cards</h2>
            <div class="mt-4 grid grid-cols-2 gap-5 sm:grid-cols-3 lg:grid-cols-4">
                <div v-for="c in shown" :key="c.id" class="flex flex-col gap-1" :data-card="c.id">
                    <CardFace :card="c" />
                    <p v-if="c.flavor" class="px-1 text-xs italic text-slate-300" data-testid="card-flavor">{{ c.flavor }}</p>
                    <p class="px-1 text-[11px] text-slate-400">
                        <template v-if="owners[c.id]?.length">{{ owners[c.id].map((o) => o.name).join(', ') }}</template>
                        <template v-else>Not in any deck yet</template>
                    </p>
                </div>
            </div>
            <p v-if="!shown.length" class="mt-10 text-center text-slate-400">No cards match.</p>
        </div>
    </SiteLayout>
</template>
