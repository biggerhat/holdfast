<script setup lang="ts">
import type { CardDef } from '@/types/game';
import { computed } from 'vue';
import CardArt from './CardArt.vue';
import KeywordText from './KeywordText.vue';

// Every card is the same 5:7 shape and looks the same at any width: the whole face is laid out in container units
// (1cqw = 1% of the card's width), so it scales like a printed card instead of growing with its text.
const props = withDefaults(defineProps<{ card: CardDef; count?: number; as?: string }>(), { as: 'article' });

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
// Long rules text steps down one size so it never spills out of its box.
// Signature cards say so in the footer, where the pitch value goes, not in their rules text.
const signature = computed(() => props.card.text.startsWith('Signature.'));
const body = computed(() => props.card.text.replace(/^Signature\.\s*/, ''));
const textSize = computed(() => (body.value.length > 150 ? 'text-[max(9px,4.5cqw)]' : 'text-[max(9px,5.3cqw)]'));
</script>

<template>
    <component :is="as" class="relative block aspect-[5/7] w-full text-slate-100" style="container-type: inline-size">
        <span
            v-if="count && count > 1"
            class="hud-num absolute -left-[2cqw] -top-[2cqw] z-10 rounded-sm bg-slate-700 px-[1.8cqw] text-[4.5cqw] text-slate-100 ring-1 ring-slate-500"
            >×{{ count }}</span
        >
        <div class="absolute inset-0 rounded-[3.4cqw] bg-gradient-to-b p-[0.9cqw] shadow-md" :class="theme.frame">
            <div class="flex h-full flex-col gap-[2cqw] overflow-hidden rounded-[2.6cqw] bg-gradient-to-b from-slate-800 to-slate-950 p-[3cqw]">
                <div class="flex shrink-0 items-center gap-[2.5cqw]">
                    <span
                        class="flex h-[11cqw] w-[11cqw] shrink-0 items-center justify-center rounded-full text-[6.2cqw] font-bold shadow ring-2"
                        :class="theme.gem"
                        :title="`Costs ${card.cost} Energy`"
                        >{{ card.cost }}</span
                    >
                    <h3 class="min-w-0 flex-1 truncate text-[max(10px,6.2cqw)] font-bold leading-tight tracking-tight">{{ card.name }}</h3>
                </div>
                <div
                    class="aspect-[8/5] w-full shrink-0 overflow-hidden rounded-[2cqw] bg-slate-950/70 ring-1 ring-slate-600/70 [&>img]:h-full [&>svg]:h-full"
                >
                    <CardArt :card="card" />
                </div>
                <p
                    class="shrink-0 truncate rounded-sm px-[2cqw] py-[0.8cqw] text-center text-[max(8px,3.8cqw)] font-semibold uppercase tracking-[0.08em]"
                    :class="theme.ribbon"
                >
                    {{ line }}
                </p>
                <p
                    class="min-h-0 flex-1 overflow-hidden rounded-[2cqw] border border-slate-700/70 bg-slate-950/50 px-[2.5cqw] py-[2cqw] leading-snug text-slate-200"
                    :class="textSize"
                >
                    <KeywordText :text="body" />
                </p>
                <p class="flex h-[6.5cqw] shrink-0 items-center justify-between gap-[2cqw] text-[max(8px,4.2cqw)]">
                    <span
                        v-if="signature"
                        class="rounded-full bg-amber-950/70 px-[2.6cqw] py-[0.4cqw] font-semibold text-amber-300 ring-1 ring-amber-400/50"
                        >★ Signature</span
                    >
                    <span
                        v-if="card.pitch > 0"
                        class="ml-auto rounded-full bg-fuchsia-950/70 px-[2.6cqw] py-[0.4cqw] text-fuchsia-300 ring-1 ring-fuchsia-500/40"
                        >Pitch for {{ card.pitch }}⚡</span
                    >
                </p>
            </div>
        </div>
    </component>
</template>
