<script setup lang="ts">
import UnitCard from '@/components/gauntlet/UnitCard.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { tierText } from '@/lib/gauntlet';
import type { UnitInfo } from '@/types/gauntlet';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface Trait {
    id: string;
    name: string;
    kind: string;
    tiers: { count: number; buffs: Record<string, number>; rules: Record<string, number> }[];
}
const props = defineProps<{ units: UnitInfo[]; traits: Trait[]; commanders: { id: string; name: string }[] }>();

const traitNames = computed(() => Object.fromEntries(props.traits.map((t) => [t.id, t.name])));
const commanderName = (id: string) => props.commanders.find((c) => c.id === id)?.name ?? id;

const theme = ref<string>('');
const shown = computed(() =>
    props.units.filter((u) => !theme.value || u.theme === theme.value).sort((a, b) => a.tier - b.tier || a.name.localeCompare(b.name)),
);
const roles = computed(() => props.traits.filter((t) => t.kind === 'role'));
const themes = computed(() => props.traits.filter((t) => t.kind === 'theme'));
const classes = computed(() => props.traits.filter((t) => t.kind === 'class'));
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
                    <li v-for="u in shown" :key="u.id" class="h-full">
                        <UnitCard :unit="u" :trait-names="traitNames" :badge="`Tier ${u.tier}`" :commander="commanderName(u.theme)" roomy perks />
                    </li>
                </ul>
            </section>

            <section
                v-for="group in [
                    { title: 'Role traits', list: roles },
                    { title: 'Theme traits', list: themes },
                    { title: 'Class traits', list: classes },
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
