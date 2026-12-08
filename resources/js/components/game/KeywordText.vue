<script setup lang="ts">
import { annotate } from '@/lib/glossary';
import ChargeIcon from './ChargeIcon.vue';
import { computed } from 'vue';

/** Card text with game words underlined; hover (or focus) one for its meaning. Spoils and Discharge always sit on a line of their own, and {charge} is the battery icon. */
const props = defineProps<{ text: string }>();
const lines = computed(() =>
    props.text.split(/\s+(?=(?:Spoils|Discharge \(\d+\)):)/).map((line) => ({
        spoils: /^(Spoils|Discharge)/.test(line),
        parts: line.split(/(\{charge\})/).flatMap((seg) => (seg === '{charge}' ? [{ text: seg, icon: true }] : annotate(seg))),
    })),
);
</script>

<template>
    <span
        ><span v-for="(line, n) in lines" :key="n" :class="line.spoils && n > 0 ? 'mt-1 block border-t border-slate-700/60 pt-1' : ''"
            ><template v-for="(p, i) in line.parts" :key="i"
                ><ChargeIcon v-if="'icon' in p" /><abbr
                    v-else-if="p.hint"
                    :title="p.hint"
                    class="cursor-help underline decoration-slate-500 decoration-dotted underline-offset-2"
                    :class="p.bold && 'font-bold text-slate-50'"
                    >{{ p.text }}</abbr
                ><template v-else>{{ p.text }}</template></template
            ></span
        ></span
    >
</template>
