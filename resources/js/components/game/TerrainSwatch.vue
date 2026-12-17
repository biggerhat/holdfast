<script setup lang="ts">
import { terrainArt, wallArt } from '@/lib/art';
import TerrainGlyph from './TerrainGlyph.vue';

/** One terrain as the board draws it: the tile art when there is some, else the same vector glyph. `wall` is the wall piece. */
defineProps<{ terrain: 'plain' | 'mountain' | 'forest' | 'reactor_core' | 'energy_well' | 'comms_array' | 'wall'; size?: number }>();
</script>

<template>
    <img v-if="terrain === 'wall' && wallArt()" :src="wallArt()" :width="size ?? 32" :height="size ?? 32" alt="" class="shrink-0 object-contain" />
    <svg v-else-if="terrain === 'wall'" :width="size ?? 32" :height="size ?? 32" viewBox="-36 -36 72 72" aria-hidden="true">
        <line x1="-20" y1="0" x2="20" y2="0" stroke="#fbbf24" stroke-width="7" stroke-linecap="round" />
    </svg>
    <img v-else-if="terrainArt(terrain)" :src="terrainArt(terrain)" :width="size ?? 32" :height="size ?? 32" alt="" class="shrink-0 object-contain" />
    <TerrainGlyph v-else :terrain="terrain" :size="size ?? 32" class="shrink-0" />
</template>
