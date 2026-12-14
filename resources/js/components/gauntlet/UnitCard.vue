<script setup lang="ts">
import TraitIcon from '@/components/gauntlet/TraitIcon.vue';
import UnitPortrait from '@/components/gauntlet/UnitPortrait.vue';
import { ATTACK_LABEL, ruleText, TIER_BORDER, TIER_TEXT } from '@/lib/gauntlet';
import type { UnitInfo } from '@/types/gauntlet';
import { computed } from 'vue';

/**
 * One unit, always laid out the same way so cards can be compared at a glance: a header (picture, name, badge), the
 * traits (only traits: a unit's role is not one), six stats in a fixed grid, then Attack, Passive and Ultimate in that order, the star perks, and a footer slot.
 * Rows that a unit lacks still show ("Basic attack", "None"), so a card never changes shape.
 */
const props = withDefaults(
    defineProps<{
        unit: UnitInfo;
        /** trait id => name */
        traitNames: Record<string, string>;
        /** the badge at the top right: a price in the shop, a tier elsewhere */
        badge: string;
        /** the stars of the unit being looked at; the perks it already has are lit */
        star?: number;
        /** the Commander the unit belongs to, shown under the name when given */
        commander?: string;
        /** a roomier layout for the sidebar and the catalogue */
        roomy?: boolean;
        /** show what two and three stars add */
        perks?: boolean;
        /** names only, one line each: the short card of the shop (the whole text is one click away) */
        brief?: boolean;
        /** a ring around the card (a purchase that completes a merge) */
        ring?: boolean;
        /** the docked shop's card: the brief card with its stats on one line and without the ability names (the i opens them) */
        compact?: boolean;
    }>(),
    { star: 0, commander: undefined, roomy: false, perks: false, ring: false, brief: false, compact: false },
);

const s = computed(() => props.unit.stats);
const cells = computed(() => [
    { label: 'Health', value: String(s.value.hp) },
    { label: 'Attack', value: String(s.value.attack) },
    { label: 'Range', value: String(s.value.range) },
    { label: 'Speed', value: `${(10 / s.value.attack_interval).toFixed(1)}/s` },
    { label: 'Armor', value: s.value.armor ? String(s.value.armor) : '–' },
    {
        label: 'Crit',
        value: s.value.crit_pct ? `${s.value.crit_pct}%` : '–',
        title: s.value.crit_pct ? `Crits deal ${s.value.crit_dmg_pct ?? 150}% damage` : undefined,
    },
]);
const text = computed(() => (props.roomy ? 'text-sm' : 'text-xs'));
const perkLines = computed(() => Object.entries(props.unit.star_perks ?? {}).map(([star, rules]) => ({ star: Number(star), text: ruleText(rules) })));
</script>

<template>
    <article
        class="flex h-full flex-col rounded-md border bg-slate-900"
        :class="[TIER_BORDER[unit.tier], ring ? 'ring-2 ring-amber-300' : '', roomy ? 'p-3' : 'p-2.5', compact ? 'gap-1.5' : 'gap-2']"
        :data-unit-card="unit.id"
    >
        <header class="flex items-center gap-2">
            <UnitPortrait :id="unit.id" :width="roomy ? 56 : compact ? 48 : brief ? 36 : 44" :class="TIER_TEXT[unit.tier]" />
            <div class="min-w-0 flex-1">
                <h3 class="truncate font-bold leading-tight text-slate-100" :class="roomy ? 'text-lg' : 'text-sm'">
                    {{ unit.name }}<span v-if="star > 0" class="ml-1 text-amber-300">{{ '★'.repeat(star) }}</span>
                </h3>
                <p v-if="commander" class="truncate text-xs text-slate-300">{{ commander }}</p>
            </div>
            <span class="hud-num shrink-0 rounded-sm border border-amber-400/60 px-1.5 py-0.5 text-sm text-amber-300">{{ badge }}</span>
        </header>

        <div class="flex flex-wrap gap-1" :class="text">
            <span
                v-for="t in unit.traits"
                :key="t"
                class="inline-flex items-center gap-1 rounded-sm border border-cyan-700 px-1.5 py-0.5 text-cyan-200"
                :data-trait="t"
                ><TraitIcon :id="t" :size="roomy ? 15 : 13" />{{ traitNames[t] ?? t }}</span
            >
        </div>

        <p
            v-if="compact"
            class="hud-num flex justify-between gap-1 rounded-sm bg-slate-950/60 px-2 py-1 text-xs text-slate-100"
            data-testid="unit-stat-line"
        >
            <span>{{ s.hp }}<span class="text-slate-400"> hp</span></span
            ><span>{{ s.attack }}<span class="text-slate-400"> atk</span></span
            ><span><span class="text-slate-400">range </span>{{ s.range }}</span>
        </p>
        <dl v-else class="grid grid-cols-3 gap-x-2 gap-y-1 rounded-sm bg-slate-950/60 px-2 py-1.5">
            <div v-for="c in cells" :key="c.label" :title="c.title">
                <dt class="text-[10px] uppercase tracking-wider text-slate-400">{{ c.label }}</dt>
                <dd class="hud-num leading-tight text-slate-100" :class="roomy ? 'text-base' : 'text-sm'">{{ c.value }}</dd>
            </div>
        </dl>

        <dl v-if="brief && !compact" class="space-y-1" :class="text">
            <div class="flex gap-2">
                <dt class="w-16 shrink-0 font-bold uppercase tracking-wider text-sky-300">Attack</dt>
                <dd class="min-w-0 flex-1 truncate text-slate-100">
                    {{ unit.attack ? (ATTACK_LABEL[unit.attack.kind] ?? unit.attack.kind) : 'Basic' }}
                </dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-16 shrink-0 font-bold uppercase tracking-wider text-emerald-300">Passive</dt>
                <dd class="min-w-0 flex-1 truncate text-slate-100">{{ unit.passive?.name ?? 'None' }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-16 shrink-0 font-bold uppercase tracking-wider text-fuchsia-300">Ultimate</dt>
                <dd class="min-w-0 flex-1 truncate text-slate-100">{{ unit.ability?.name ?? 'None' }}</dd>
            </div>
        </dl>
        <dl v-else-if="!brief" class="space-y-1.5 leading-snug" :class="text">
            <div>
                <dt class="font-bold uppercase tracking-wider text-sky-300">Attack</dt>
                <dd class="text-slate-200">{{ unit.attack?.text ?? 'A plain hit on the nearest enemy.' }}</dd>
            </div>
            <div>
                <dt class="font-bold uppercase tracking-wider text-emerald-300">Passive</dt>
                <dd v-if="unit.passive" class="text-slate-200">
                    <strong class="text-slate-50">{{ unit.passive.name }}.</strong> {{ unit.passive.text }}
                </dd>
                <dd v-else class="text-slate-300">None.</dd>
            </div>
            <div>
                <dt class="font-bold uppercase tracking-wider text-fuchsia-300">Ultimate</dt>
                <dd v-if="unit.ability" class="text-slate-200">
                    <strong class="text-slate-50">{{ unit.ability.name }}.</strong> {{ unit.ability.text }}
                </dd>
                <dd v-else class="text-slate-300">None.</dd>
            </div>
        </dl>

        <ul v-if="perks && perkLines.length" class="space-y-0.5 border-t border-slate-700 pt-1.5" :class="text" data-testid="star-perks">
            <li v-for="p in perkLines" :key="p.star" :class="star >= p.star ? 'text-amber-200' : 'text-slate-300'">
                <span class="font-bold" :class="star >= p.star ? 'text-amber-300' : 'text-slate-300'">{{ '★'.repeat(p.star) }}</span> {{ p.text }}
            </li>
        </ul>

        <p v-if="perks && unit.flavor" class="border-t border-slate-700 pt-1.5 italic text-slate-300" :class="text" data-testid="unit-flavor">
            {{ unit.flavor }}
        </p>

        <div class="mt-auto empty:hidden">
            <slot />
        </div>
    </article>
</template>
