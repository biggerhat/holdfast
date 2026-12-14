<script setup lang="ts">
import TraitIcon from '@/components/gauntlet/TraitIcon.vue';
import { tierText, TRAIT_LEVEL_CLASS, traitLevel } from '@/lib/gauntlet';
import type { RunState, TraitInfo } from '@/types/gauntlet';
import { computed, ref } from 'vue';

/**
 * The traits at a glance, right under the board (as autobattlers keep a trait tracker beside theirs): a chip per trait with
 * its icon on a badge coloured by the step reached (bronze, silver, gold), the count against the next step, and pips:
 * filled for units on the board, outlined for what the bench would add. Tap a chip for what it gives.
 */
const props = defineProps<{ run: RunState; traitInfo: Record<string, TraitInfo>; vertical?: boolean }>();
const open = ref<string | null>(null);
const chips = computed(() =>
    props.run.traits.map((t) => {
        const steps = props.traitInfo[t.id]?.tiers ?? [];
        const goal = t.next ?? steps[steps.length - 1]?.count ?? t.count;
        const pips = Math.max(goal, t.count);
        return {
            ...t,
            name: props.traitInfo[t.id]?.name ?? t.id,
            level: traitLevel(t.reached, steps.length),
            goal,
            pips: Array.from({ length: Math.min(pips, 9) }, (_, i) => (i < t.count ? 'on' : i < t.count + t.bench ? 'bench' : 'off')),
            ladder: steps.map((s, i) => ({ count: s.count, lit: i < t.reached })),
            now: t.reached > 0 ? tierText(steps[t.reached - 1]) : null,
            soon: t.next !== null ? tierText(steps.find((s) => s.count === t.next) ?? { buffs: {} }) : null,
        };
    }),
);
const detail = computed(() => chips.value.find((c) => c.id === open.value) ?? null);
</script>

<template>
    <section aria-label="Traits" data-testid="trait-strip">
        <p v-if="!chips.length" class="text-xs text-slate-300">Place units to see their traits.</p>
        <ul :class="vertical ? 'flex flex-col gap-1' : 'flex flex-wrap gap-1'">
            <li v-for="c in chips" :key="c.id">
                <button
                    type="button"
                    class="flex items-center gap-1.5 rounded-md border px-1.5 py-1 text-xs"
                    :style="vertical ? { width: '100%' } : undefined"
                    :class="[
                        c.count > 0 ? TRAIT_LEVEL_CLASS[c.level] : 'border-dashed border-slate-600 bg-slate-950 text-slate-300',
                        open === c.id ? 'ring-2 ring-white' : '',
                    ]"
                    :aria-pressed="open === c.id"
                    :aria-label="`${c.name}: ${c.count} of ${c.goal}${c.bench ? `, ${c.bench} more on the bench` : ''}`"
                    :data-trait-chip="c.id"
                    :data-level="c.level"
                    @click="open = open === c.id ? null : c.id"
                >
                    <TraitIcon :id="c.id" :size="16" />
                    <span v-if="vertical" class="min-w-0 flex-1 truncate text-left font-bold">{{ c.name }}</span>
                    <span class="hud-num font-bold">{{ c.count }}/{{ c.goal }}</span>
                    <span class="flex gap-0.5" aria-hidden="true">
                        <span
                            v-for="(p, i) in c.pips"
                            :key="i"
                            class="h-2.5 w-1.5 rounded-[1px]"
                            :class="p === 'on' ? 'bg-current' : p === 'bench' ? 'border border-dashed border-current opacity-90' : 'bg-slate-600/60'"
                        />
                    </span>
                </button>
            </li>
        </ul>
        <div v-if="detail" class="mt-1 rounded-md border border-slate-600 bg-slate-900 px-2 py-1.5 text-xs text-slate-200" data-testid="trait-detail">
            <p class="flex flex-wrap items-center gap-x-2 font-bold text-slate-100">
                <TraitIcon :id="detail.id" :size="15" />{{ detail.name }}
                <span class="hud-num font-normal">
                    <template v-for="(s, i) in detail.ladder" :key="s.count"
                        ><span v-if="i" class="text-slate-400"> › </span
                        ><span :class="s.lit ? 'font-bold text-amber-300' : 'text-slate-300'">{{ s.count }}</span></template
                    >
                </span>
            </p>
            <p v-if="detail.now" class="mt-0.5 text-cyan-200">Now: {{ detail.now }}</p>
            <p v-if="detail.soon" class="mt-0.5 text-slate-300">At {{ detail.next }}: {{ detail.soon }}</p>
            <p v-if="detail.bench" class="mt-0.5 text-slate-300">
                Your bench holds {{ detail.bench }} more (the outlined marks): field {{ detail.bench > 1 ? 'them' : 'it' }} to count.
            </p>
        </div>
    </section>
</template>
