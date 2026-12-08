<script setup lang="ts">
import type { CardDef } from '@/types/game';
import { computed } from 'vue';
import CardArt from './CardArt.vue';
import KeywordText from './KeywordText.vue';

const props = withDefaults(defineProps<{ card: CardDef; count?: number; as?: string; size?: 'normal' | 'print' }>(), {
    as: 'article',
    size: 'normal',
});

// One colour family per kind of card: the frame, the cost gem and the type ribbon all share it.
const theme = computed(
    () =>
        ({
            action: {
                frame: 'from-cyan-300 via-cyan-600 to-cyan-900',
                gem: 'bg-cyan-400 text-slate-950 ring-cyan-200',
                ribbon: 'bg-cyan-950/80 text-cyan-200',
            },
            reaction: {
                frame: 'from-fuchsia-300 via-fuchsia-600 to-fuchsia-900',
                gem: 'bg-fuchsia-400 text-slate-950 ring-fuchsia-200',
                ribbon: 'bg-fuchsia-950/80 text-fuchsia-200',
            },
            item: {
                frame: 'from-emerald-300 via-emerald-600 to-emerald-900',
                gem: 'bg-emerald-400 text-slate-950 ring-emerald-200',
                ribbon: 'bg-emerald-950/80 text-emerald-200',
            },
        })[props.card.type],
);
const target = computed(() => ({ none: '', self: 'Self', enemy: 'Enemy', tile: 'Tile' })[props.card.target]);
const contest = computed(() => ({ contestable: 'Contestable', high_stakes: 'High stakes' })[props.card.contest] ?? '');
const line = computed(() =>
    [props.card.type, props.card.subtype, target.value, props.card.range ? `range ${props.card.range}` : '', contest.value]
        .filter(Boolean)
        .join(' · '),
);
</script>

<template>
    <component
        :is="as"
        class="relative rounded-lg bg-gradient-to-b p-[3px] text-slate-100 shadow-md"
        :class="[theme.frame, size === 'print' && 'h-full']"
    >
        <span
            v-if="count && count > 1"
            class="hud-num absolute -left-2 -top-2 z-10 rounded-sm bg-slate-700 px-1.5 text-xs text-slate-100 ring-1 ring-slate-500"
            >×{{ count }}</span
        >
        <div class="flex h-full flex-col gap-1.5 rounded-[7px] bg-gradient-to-b from-slate-800 to-slate-950 p-2">
            <div class="flex items-center gap-2">
                <span
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-base font-bold shadow ring-2"
                    :class="theme.gem"
                    :title="`Costs ${card.cost} Energy`"
                    >{{ card.cost }}</span
                >
                <h3 class="min-w-0 flex-1 text-[15px] font-bold leading-tight tracking-tight">{{ card.name }}</h3>
            </div>
            <div
                class="overflow-hidden rounded-md bg-slate-950/70 ring-1 ring-slate-600/70"
                :class="size === 'print' ? '[&>img]:h-52 [&>svg]:h-52' : '[&>img]:h-24 [&>svg]:h-24'"
            >
                <CardArt :card="card" />
            </div>
            <p class="rounded-sm px-2 py-0.5 text-center text-[10px] font-semibold uppercase tracking-[0.14em]" :class="theme.ribbon">{{ line }}</p>
            <p
                class="flex-1 rounded-md border border-slate-700/70 bg-slate-950/50 px-2 py-1.5 leading-snug text-slate-200"
                :class="size === 'print' ? 'text-base' : 'text-xs'"
            >
                <KeywordText :text="card.text" />
            </p>
            <p v-if="card.pitch > 0" class="flex items-center justify-end gap-1 text-[11px] text-fuchsia-300">
                <span class="rounded-full bg-fuchsia-950/70 px-2 py-0.5 ring-1 ring-fuchsia-500/40">Pitch for {{ card.pitch }}⚡</span>
            </p>
        </div>
    </component>
</template>
