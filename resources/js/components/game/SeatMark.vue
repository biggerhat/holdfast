<script setup lang="ts">
import { seatColour } from '@/types/game';

/** A seat's colour and shape together, so players are told apart without relying on colour alone. */
defineProps<{ seat: number; size?: number }>();
const SHAPES = [
    '', // unused: seats count from 1
    'M0,-6 A6,6 0 1,0 0.01,-6 Z', // circle
    'M-5.2,-5.2 H5.2 V5.2 H-5.2 Z', // square
    'M0,-6.5 L6.2,5 H-6.2 Z', // triangle
    'M0,-7 L6,0 L0,7 L-6,0 Z', // diamond
    'M0,-6.5 L6.2,-2 L3.8,5.5 H-3.8 L-6.2,-2 Z', // pentagon
    'M-3.2,-5.6 H3.2 L6.4,0 L3.2,5.6 H-3.2 L-6.4,0 Z', // hexagon
];
</script>

<template>
    <svg :width="size ?? 14" :height="size ?? 14" viewBox="-8 -8 16 16" class="inline-block shrink-0 align-[-2px]" aria-hidden="true">
        <path :d="SHAPES[((seat - 1) % 6) + 1]" :fill="seatColour(seat)" />
    </svg>
</template>
