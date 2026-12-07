<script setup lang="ts">
defineProps<{ kind: 'heart' | 'bolt' | 'tile' | 'cards' | 'discard' }>();
const PATHS = {
    heart: 'M8,14 C2,10 1,6 1,4.5 C1,2.5 2.6,1.5 4,1.5 C5.5,1.5 7,2.5 8,4 C9,2.5 10.5,1.5 12,1.5 C13.4,1.5 15,2.5 15,4.5 C15,6 14,10 8,14 Z',
    bolt: 'M9,1 L3,9 H7.5 L6.5,15 L13,6.5 H8.5 Z',
    tile: 'M8,1 L14,4.5 V11.5 L8,15 L2,11.5 V4.5 Z',
    cards: 'M3,3 H11 V13 H3 Z M5,1.5 H13 V11.5',
    discard: 'M3,5 H13 V14 H3 Z M2,3 H14 M6,3 V1.5 H10 V3',
};
</script>

<template>
    <svg width="14" height="14" viewBox="0 0 16 16" class="inline-block shrink-0 align-[-2px]" aria-hidden="true">
        <path
            :d="PATHS[kind]"
            :fill="kind === 'cards' || kind === 'discard' ? 'none' : 'currentColor'"
            fill-opacity="0.85"
            stroke="currentColor"
            stroke-width="1.2"
            stroke-linejoin="round"
        />
    </svg>
</template>
