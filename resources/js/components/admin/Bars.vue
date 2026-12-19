<script setup lang="ts">
import { computed } from 'vue';

/** A tiny bar chart of one number a day: the bars are scaled to the biggest, the whole series is also written out for a screen reader. */
const props = defineProps<{ title: string; values: number[]; labels: string[]; colour: string }>();
const max = computed(() => Math.max(1, ...props.values));
const total = computed(() => props.values.reduce((a, b) => a + b, 0));
const W = 280;
const H = 56;
const gap = 3;
const bw = computed(() => (W - gap * (props.values.length - 1)) / props.values.length);
</script>

<template>
    <figure class="rounded-sm border border-slate-800 bg-slate-900/60 p-3">
        <figcaption class="flex items-baseline justify-between text-sm">
            <span class="font-semibold text-slate-100">{{ title }}</span>
            <span class="text-slate-300">{{ total }} in {{ values.length }} days</span>
        </figcaption>
        <svg :viewBox="`0 0 ${W} ${H}`" class="mt-2 w-full" role="img" :aria-label="`${title}: ${values.join(', ')}`">
            <g v-for="(v, i) in values" :key="i">
                <title>{{ labels[i] }}: {{ v }}</title>
                <rect
                    :x="i * (bw + gap)"
                    :y="H - (v / max) * (H - 2) - 1"
                    :width="bw"
                    :height="(v / max) * (H - 2) + 1"
                    :fill="colour"
                    :opacity="v ? 1 : 0.25"
                    rx="1"
                />
            </g>
        </svg>
        <div class="mt-1 flex justify-between text-xs text-slate-300">
            <span>{{ labels[0] }}</span>
            <span>{{ labels[labels.length - 1] }}</span>
        </div>
    </figure>
</template>
