<script setup lang="ts">
import { emblemArt } from '@/lib/art';
import { EMBLEMS, FILLED } from '@/lib/emblems';

const props = defineProps<{ id: string; colour?: string; size?: number }>();
const art = emblemArt(props.id);
const clip = `em-${props.id}-${Math.random().toString(36).slice(2, 6)}`;
</script>

<template>
    <svg :width="size ?? 56" :height="size ?? 56" viewBox="-16 -16 32 32" aria-hidden="true">
        <clipPath :id="clip"><circle r="14.5" /></clipPath>
        <circle r="15" fill="#05080f" :stroke="colour ?? '#22d3ee'" stroke-width="1.6" />
        <image
            v-if="art"
            :href="art"
            x="-15"
            y="-15"
            width="30"
            height="30"
            preserveAspectRatio="xMidYMid slice"
            :clip-path="`url(#${clip})`"
            data-testid="emblem-art"
        />
        <path
            v-else-if="EMBLEMS[id]"
            :d="EMBLEMS[id]"
            :fill="FILLED.has(id) ? (colour ?? '#22d3ee') : 'none'"
            fill-opacity="0.35"
            :stroke="colour ?? '#22d3ee'"
            stroke-width="1.5"
            stroke-linejoin="round"
            stroke-linecap="round"
            style="filter: drop-shadow(0 0 2px currentColor)"
            :style="{ color: colour ?? '#22d3ee' }"
        />
    </svg>
</template>
