<script setup lang="ts">
import { unitIcon } from '@/lib/art';
import { computed } from 'vue';

/** A unit's icon in the current text colour (the icon files are white on black, so the mask reads brightness). Nothing when it has none. */
const props = withDefaults(defineProps<{ id: string; size?: number }>(), { size: 24 });
const url = computed(() => unitIcon(props.id));
</script>

<template>
    <span
        v-if="url"
        class="inline-block bg-current"
        :style="{
            width: `${size}px`,
            height: `${size}px`,
            maskImage: `url(${url})`,
            WebkitMaskImage: `url(${url})`,
            maskMode: 'luminance',
            maskSize: 'contain',
            maskRepeat: 'no-repeat',
            maskPosition: 'center',
        }"
        aria-hidden="true"
    />
</template>
