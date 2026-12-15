<script setup lang="ts">
import { sheetFrames, SPRITE_FEET, type AimedSprite, type SpriteSheet } from '@/lib/art';
import { computed } from 'vue';

/**
 * One animated figure on a board (Siege and the Skirmish and Expedition fights): a frame of a rendered sprite sheet (the same sheets the Gauntlet board plays), its glow
 * filled with a colour, standing with its feet at the origin. `size` is the box a normal unit is drawn in; a beast's own scale grows it.
 */
const props = defineProps<{ art: AimedSprite; sheet: SpriteSheet; frame: number; flip?: 1 | -1; colour: string; size: number }>();
const id = `ss-${Math.random().toString(36).slice(2, 9)}`;
const frames = computed(() => sheetFrames(props.sheet));
const box = computed(() => {
    const k = props.art.scale ?? 1;
    const s = props.size * k;
    return { x: -s / 2, y: -s * SPRITE_FEET, s };
});
</script>

<template>
    <g :transform="flip === -1 ? 'scale(-1 1)' : undefined" data-testid="sprite-figure">
        <svg :x="box.x" :y="box.y" :width="box.s" :height="box.s" :viewBox="`${frame} 0 1 1`" overflow="hidden" :data-sheet="sheet">
            <defs>
                <mask :id="id" maskUnits="userSpaceOnUse" maskContentUnits="userSpaceOnUse" x="0" y="0" :width="frames" height="1">
                    <image :href="art.sheets[sheet]!" x="0" y="-1" :width="frames" height="2" preserveAspectRatio="none" />
                </mask>
            </defs>
            <image :href="art.sheets[sheet]!" x="0" y="0" :width="frames" height="2" preserveAspectRatio="none" />
            <rect x="0" y="0" :width="frames" height="1" :fill="colour" :mask="`url(#${id})`" />
        </svg>
    </g>
</template>
