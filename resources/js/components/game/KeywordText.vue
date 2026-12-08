<script setup lang="ts">
import { annotate } from '@/lib/glossary';
import { computed } from 'vue';

/** Card text with game words underlined; hover (or focus) one for its meaning. Spoils always sits on a line of its own. */
const props = defineProps<{ text: string }>();
const lines = computed(() => props.text.split(/\s+(?=Spoils:)/).map((line) => ({ spoils: line.startsWith('Spoils:'), parts: annotate(line) })));
</script>

<template>
    <span
        ><span v-for="(line, n) in lines" :key="n" :class="line.spoils && n > 0 ? 'mt-1 block border-t border-slate-700/60 pt-1' : ''"
            ><template v-for="(p, i) in line.parts" :key="i"
                ><abbr
                    v-if="p.hint"
                    :title="p.hint"
                    class="cursor-help underline decoration-slate-500 decoration-dotted underline-offset-2"
                    :class="p.bold && 'font-bold text-slate-50'"
                    >{{ p.text }}</abbr
                ><template v-else>{{ p.text }}</template></template
            ></span
        ></span
    >
</template>
