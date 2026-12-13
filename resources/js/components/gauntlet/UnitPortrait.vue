<script setup lang="ts">
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import { unitPortrait } from '@/lib/art';
import { computed } from 'vue';

/**
 * A unit's rendered profile picture (tools/sprites/profile.py --units), 120:140, framed in its tier colour; its icon where
 * it has no picture yet. `width` is in pixels; the height follows.
 */
const props = withDefaults(defineProps<{ id: string; width?: number }>(), { width: 48 });
const url = computed(() => unitPortrait(props.id));
</script>

<template>
    <img
        v-if="url"
        :src="url"
        alt=""
        class="block shrink-0 rounded-sm border border-current object-cover"
        :style="{ width: `${width}px`, height: `${Math.round((width * 140) / 120)}px` }"
        data-testid="unit-portrait"
        loading="lazy"
    />
    <UnitIcon v-else :id="id" :size="width" />
</template>
