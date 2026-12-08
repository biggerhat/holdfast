<script setup lang="ts">
import { annotate } from '@/lib/glossary';
import { computed } from 'vue';

/** Card text with game words underlined; hover (or focus) one for its meaning. */
const props = defineProps<{ text: string }>();
const parts = computed(() => annotate(props.text));
</script>

<template>
    <span
        ><template v-for="(p, i) in parts" :key="i"
            ><abbr
                v-if="p.hint"
                :title="p.hint"
                class="cursor-help underline decoration-slate-500 decoration-dotted underline-offset-2"
                :class="p.bold && 'font-bold text-slate-50'"
                >{{ p.text }}</abbr
            ><template v-else>{{ p.text }}</template></template
        ></span
    >
</template>
