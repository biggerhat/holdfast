<script setup lang="ts">
import { hexPoints } from '@/lib/hex';

defineProps<{ terrain: 'plain' | 'mountain' | 'forest' | 'reactor_core' | 'energy_well' | 'comms_array'; size?: number }>();
const outline = hexPoints(32);
</script>

<template>
    <svg :width="size ?? 56" :height="size ?? 56" viewBox="-36 -36 72 72" aria-hidden="true">
        <polygon
            :points="outline"
            :fill="terrain === 'mountain' ? '#060d17' : terrain === 'forest' ? '#0e2a1f' : '#09121f'"
            :stroke="terrain === 'mountain' ? '#3b5566' : '#17485c'"
            stroke-width="2"
            stroke-linejoin="round"
        />
        <g v-if="terrain === 'mountain'" fill="#b5deec" fill-opacity="0.12" stroke="#8fc0d3" stroke-width="1.4" stroke-linejoin="round">
            <polygon points="-16,10 -5,-10 5,10" />
            <polygon points="-2,10 8,-4 18,10" />
        </g>
        <g v-else-if="terrain === 'forest'" fill="#4ade80" fill-opacity="0.18" stroke="#4ade80" stroke-width="1.3" stroke-linejoin="round">
            <polygon points="-9,6 -4,-6 1,6" />
            <polygon points="0,8 6,-8 12,8" />
        </g>
        <g v-else-if="terrain === 'reactor_core'" fill="none" stroke="#fbbf24" stroke-width="2.5">
            <circle r="11" />
            <circle r="4" fill="#fbbf24" fill-opacity="0.5" />
        </g>
        <g v-else-if="terrain === 'comms_array'" fill="none" stroke="#a78bfa" stroke-width="2">
            <path d="M-9,4 A12,12 0 0 1 9,4" />
            <path d="M-5,5 A7,7 0 0 1 5,5" />
            <circle cy="7" r="1.5" fill="#a78bfa" />
        </g>
        <polygon
            v-else-if="terrain === 'energy_well'"
            points="0,-10 8,0 0,10 -8,0"
            fill="#22d3ee"
            fill-opacity="0.3"
            stroke="#22d3ee"
            stroke-width="1.6"
            stroke-linejoin="round"
        />
    </svg>
</template>
