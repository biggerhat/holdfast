<script setup lang="ts">
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { defenceText, ROLE_LABEL, ruleText, tierText } from '@/lib/gauntlet';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface Unit {
    id: string;
    name: string;
    tier: number;
    theme: string;
    traits: string[];
    stats: { hp: number; attack: number; range: number; armor?: number; crit_pct?: number; crit_dmg_pct?: number };
    attack: { kind: string; text: string } | null;
    role: string | null;
    passive: { name: string; text: string } | null;
    star_perks: Record<string, Record<string, number>>;
    ability: { name: string; text: string } | null;
}
interface Trait {
    id: string;
    name: string;
    kind: string;
    tiers: { count: number; buffs: Record<string, number>; rules: Record<string, number> }[];
}
const props = defineProps<{ units: Unit[]; traits: Trait[]; commanders: { id: string; name: string }[] }>();

const traitName = (id: string) => props.traits.find((t) => t.id === id)?.name ?? id;
const commanderName = (id: string) => props.commanders.find((c) => c.id === id)?.name ?? id;

const theme = ref<string>('');
const shown = computed(() =>
    props.units.filter((u) => !theme.value || u.theme === theme.value).sort((a, b) => a.tier - b.tier || a.name.localeCompare(b.name)),
);
const roles = computed(() => props.traits.filter((t) => t.kind === 'role'));
const themes = computed(() => props.traits.filter((t) => t.kind === 'theme'));
</script>

<template>
    <Head title="Gauntlet units" />
    <SiteLayout>
        <div class="mx-auto max-w-6xl space-y-10 px-4 py-10" data-testid="gauntlet-units">
            <header>
                <h1 class="text-4xl font-bold uppercase tracking-wider">Units and traits</h1>
                <p class="mt-3 max-w-2xl text-lg text-slate-300">
                    {{ units.length }} units, four for each Commander. A unit costs its tier in gold. Field different units that share a trait and all
                    of them get stronger. <Link :href="route('gauntlet.rules')" class="text-cyan-300 underline">How a run works</Link>. To try boards
                    against each other, use the <Link :href="route('gauntlet.replay')" class="text-cyan-300 underline">fight test bench</Link>.
                </p>
            </header>

            <section>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="mr-2 text-2xl font-bold uppercase tracking-wide">Units</h2>
                    <button
                        class="rounded-sm border px-3 py-1 text-sm"
                        :class="theme === '' ? 'border-cyan-400 text-cyan-200' : 'border-slate-700 text-slate-300'"
                        @click="theme = ''"
                    >
                        All
                    </button>
                    <button
                        v-for="c in commanders"
                        :key="c.id"
                        class="rounded-sm border px-3 py-1 text-sm"
                        :class="theme === c.id ? 'border-cyan-400 text-cyan-200' : 'border-slate-700 text-slate-300'"
                        :data-testid="`theme-${c.id}`"
                        @click="theme = c.id"
                    >
                        {{ c.name }}
                    </button>
                </div>
                <ul class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-testid="unit-list">
                    <li v-for="u in shown" :key="u.id" class="rounded-sm border border-slate-800 bg-slate-900/60 p-4">
                        <div class="flex items-center gap-3">
                            <UnitIcon :id="u.id" :size="36" class="shrink-0 text-cyan-300" />
                            <h3 class="min-w-0 flex-1 text-lg font-bold">{{ u.name }}</h3>
                            <span class="hud-num text-sm text-amber-300">Tier {{ u.tier }}</span>
                        </div>
                        <p class="text-xs uppercase tracking-widest text-slate-400">
                            {{ commanderName(u.theme) }} · {{ u.traits.map(traitName).join(' · ') }}
                        </p>
                        <p class="hud-num mt-2 text-sm text-slate-300">HP {{ u.stats.hp }} · ATK {{ u.stats.attack }} · RNG {{ u.stats.range }}</p>
                        <p v-if="defenceText(u.stats)" class="hud-num text-xs text-slate-400">{{ defenceText(u.stats) }}</p>
                        <p v-if="u.attack" class="mt-1 text-sm text-slate-300"><strong class="text-slate-100">Attack:</strong> {{ u.attack.text }}</p>
                        <p v-if="u.role" class="mt-2 text-sm text-slate-300">
                            <strong class="text-slate-100">{{ ROLE_LABEL[u.role] ?? u.role }}.</strong>
                            <template v-if="u.passive">
                                <strong class="text-slate-100">{{ u.passive.name }}:</strong> {{ u.passive.text }}</template
                            >
                        </p>
                        <p v-if="u.ability" class="mt-2 text-sm text-slate-300">
                            <strong class="text-slate-100">Ultimate: {{ u.ability.name }}.</strong> {{ u.ability.text }}
                        </p>
                        <ul class="mt-2 space-y-0.5 text-xs text-amber-200">
                            <li v-for="(rules, star) in u.star_perks" :key="star">{{ '★'.repeat(Number(star)) }} {{ ruleText(rules) }}</li>
                        </ul>
                    </li>
                </ul>
            </section>

            <section
                v-for="group in [
                    { title: 'Role traits', list: roles },
                    { title: 'Theme traits', list: themes },
                ]"
                :key="group.title"
            >
                <h2 class="text-2xl font-bold uppercase tracking-wide">{{ group.title }}</h2>
                <ul class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-testid="trait-list">
                    <li v-for="t in group.list" :key="t.id" class="rounded-sm border border-slate-800 bg-slate-900/60 p-4">
                        <h3 class="font-bold">{{ t.name }}</h3>
                        <p v-for="tier in t.tiers" :key="tier.count" class="mt-1 text-sm text-slate-300">
                            <span class="hud-num text-cyan-300">{{ tier.count }}</span> units: {{ tierText(tier) }}
                        </p>
                    </li>
                </ul>
            </section>
        </div>
    </SiteLayout>
</template>
