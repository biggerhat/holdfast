<script setup lang="ts">
import type { CardDef } from '@/types/game';
import { computed } from 'vue';
import CardArt from './CardArt.vue';
import KeywordText from './KeywordText.vue';

const props = withDefaults(defineProps<{ card: CardDef; count?: number; as?: string }>(), { as: 'article' });
const accent = computed(() => ({ action: 'border-cyan-400/70', reaction: 'border-fuchsia-400/70', item: 'border-emerald-400/60' })[props.card.type]);
const target = computed(() => ({ none: '', self: 'Self', enemy: 'Enemy', tile: 'Tile' })[props.card.target]);
const contest = computed(() => ({ contestable: 'Contestable', high_stakes: 'High stakes' })[props.card.contest] ?? '');
</script>

<template>
    <component :is="as" class="relative flex flex-col gap-1 rounded-sm border-2 bg-slate-900 p-2 text-slate-100" :class="accent">
        <span class="absolute -right-2 -top-2 flex h-7 w-7 items-center justify-center rounded-full bg-cyan-400 text-sm font-bold text-slate-950">{{
            card.cost
        }}</span>
        <span v-if="count && count > 1" class="hud-num absolute -left-2 -top-2 rounded-sm bg-slate-700 px-1.5 text-xs text-slate-100"
            >×{{ count }}</span
        >
        <CardArt :card="card" class="rounded-sm bg-slate-950/60" />
        <h3 class="pr-4 text-base font-bold leading-tight">{{ card.name }}</h3>
        <p class="text-[11px] uppercase tracking-wide text-slate-400">
            {{ card.type }}<template v-if="card.subtype"> · {{ card.subtype }}</template
            ><template v-if="target"> · {{ target }}</template
            ><template v-if="card.range"> · range {{ card.range }}</template
            ><template v-if="contest"> · {{ contest }}</template>
        </p>
        <p class="text-xs leading-snug text-slate-300"><KeywordText :text="card.text" /></p>
        <p v-if="card.pitch > 0" class="mt-auto text-[11px] text-fuchsia-300">Pitch for {{ card.pitch }}⚡</p>
    </component>
</template>
