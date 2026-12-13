<script setup lang="ts">
import { traitIcon } from '@/lib/art';
import { computed } from 'vue';

/** A trait's icon in the current text colour (a white shape on a transparent square, used as a mask). Nothing when it has none. */
const props = withDefaults(defineProps<{ id: string; size?: number }>(), { size: 14 });
const url = computed(() => traitIcon(props.id));
</script>

<template>
    <span
        v-if="url"
        class="inline-block shrink-0 bg-current align-[-2px]"
        :style="{
            width: `${size}px`,
            height: `${size}px`,
            maskImage: `url(${url})`,
            WebkitMaskImage: `url(${url})`,
            maskSize: 'contain',
            maskRepeat: 'no-repeat',
            maskPosition: 'center',
        }"
        :data-trait-icon="id"
        aria-hidden="true"
    />
</template>
