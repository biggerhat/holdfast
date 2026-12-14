<script setup lang="ts">
import CardFace from '@/components/game/CardFace.vue';
import ChampionEmblem from '@/components/game/ChampionEmblem.vue';
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import type { CardDef } from '@/types/game';
import { Head, Link } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref } from 'vue';

interface Pack {
    id: string;
    name: string;
    archetype: string | null;
    blurb?: string;
    lore?: string;
    quote?: string;
    tips?: string[];
    stats?: { health: number; speed: number; range: number };
    signature?: { action: string | null; reaction: string | null; passive?: { name: string; text: string } | null };
    cards: { id: string; count: number }[];
}
const props = defineProps<{
    champions: Pack[];
    coaches: Pack[];
    sponsors: Pack[];
    cards: Record<string, CardDef>;
    commanderRoles: Record<string, { text: string; units: { name: string; tier: number }[] }>;
}>();

const tabs = [
    {
        key: 'champions',
        label: 'Champions',
        blurb: 'Change how you interact with the board: movement, range, tiles, traps and forced movement. Plus a passive and two signature cards.',
    },
    {
        key: 'coaches',
        label: 'Coaches',
        blurb: 'Change how you approach decisions: information, tempo, card flow and what your opponent is allowed to answer with.',
    },
    {
        key: 'sponsors',
        label: 'Sponsors',
        blurb: 'Change how you manage resources: Energy, equipment and supplies, and what your enemy has of each.',
    },
] as const;
const wanted = typeof window === 'undefined' ? null : new URLSearchParams(window.location.search).get('tab');
const tab = ref<(typeof tabs)[number]['key']>(tabs.find((t) => t.key === wanted)?.key ?? 'champions');
const list = computed(() => props[tab.value]);
const open = ref<string | null>(null);
onMounted(() => nextTick(() => window.location.hash && document.getElementById(window.location.hash.slice(1))?.scrollIntoView()));
const COLOURS = ['#22d3ee', '#ff4d7a', '#a3e635', '#fbbf24', '#a78bfa', '#fb923c'];
const colourFor = (i: number) => COLOURS[i % COLOURS.length];

const deckOf = (p: Pack) =>
    [...p.cards].sort((a, b) => props.cards[a.id].cost - props.cards[b.id].cost || props.cards[a.id].name.localeCompare(props.cards[b.id].name));
const counts = (p: Pack) => {
    const t = { action: 0, reaction: 0, item: 0 };
    for (const c of p.cards) t[props.cards[c.id].type] += c.count;
    return t;
};
const bar = (n: number, max: number) => `${Math.min(100, (n / max) * 100)}%`;
</script>

<template>
    <Head title="Characters" />
    <PageMeta :description="'The eight Champions of Moor, and the Coaches and Sponsors who back them in the card duel.'" />
    <SiteLayout>
        <div class="mx-auto max-w-6xl px-4 py-10">
            <p class="text-sm uppercase tracking-[0.3em] text-slate-400">The people of Moor</p>
            <h1 class="mt-2 text-4xl font-bold uppercase tracking-wider">Characters</h1>
            <p class="mt-3 max-w-2xl text-lg text-slate-300">
                The eight Champions walk into every game; open one to see who they are and what they do in each. Coaches and Sponsors back them in the
                card duel, where each player brings one of each, every one adding 20 cards to the deck (the
                <Link :href="route('rules')" class="text-cyan-300 underline">rules</Link> explain how it fits together).
            </p>

            <ul class="mt-6 grid gap-3 text-sm sm:grid-cols-3" data-testid="axes">
                <li class="rounded-sm border border-cyan-400/30 bg-cyan-400/5 p-3">
                    <p class="text-xs uppercase tracking-widest text-cyan-300">Champion · the board</p>
                    <p class="text-slate-300">Changes how you interact with the board: where you can stand, reach and claim.</p>
                </li>
                <li class="rounded-sm border border-fuchsia-400/30 bg-fuchsia-400/5 p-3">
                    <p class="text-xs uppercase tracking-widest text-fuchsia-300">Coach · decisions</p>
                    <p class="text-slate-300">
                        Changes how you approach decisions: what you know, how many plays you get, what your opponent may answer with.
                    </p>
                </li>
                <li class="rounded-sm border border-emerald-400/30 bg-emerald-400/5 p-3">
                    <p class="text-xs uppercase tracking-widest text-emerald-300">Sponsor · resources</p>
                    <p class="text-slate-300">Changes how you manage resources: Energy, equipment and supplies, yours and theirs.</p>
                </li>
            </ul>

            <div class="mt-8 flex gap-1 overflow-x-auto border-b border-slate-800" role="tablist">
                <button
                    v-for="t in tabs"
                    :key="t.key"
                    role="tab"
                    :aria-selected="tab === t.key"
                    class="-mb-px shrink-0 border-b-2 px-2.5 py-2 uppercase tracking-wide sm:px-4"
                    :class="tab === t.key ? 'border-cyan-400 text-cyan-300' : 'border-transparent text-slate-400 hover:text-slate-200'"
                    @click="((tab = t.key), (open = null))"
                >
                    {{ t.label }}
                </button>
            </div>
            <p class="mt-3 text-sm text-slate-400">{{ tabs.find((t) => t.key === tab)?.blurb }}</p>

            <div class="mt-6 grid gap-6 md:grid-cols-2">
                <section
                    v-for="(p, i) in list"
                    :key="p.id"
                    :id="p.id"
                    :data-pack="p.id"
                    class="flex scroll-mt-24 flex-col gap-4 rounded-sm border border-slate-800 bg-slate-900/60 p-5"
                    :class="open === p.id ? 'md:col-span-2' : ''"
                >
                    <div class="flex items-start gap-4">
                        <ChampionPortrait v-if="tab !== 'sponsors'" :id="p.id" :colour="colourFor(i)" :size="104" class="shrink-0 rounded-sm" />
                        <ChampionEmblem v-else :id="p.id" :colour="colourFor(i)" :size="72" class="shrink-0" />
                        <div class="min-w-0 flex-1">
                            <p class="text-xs uppercase tracking-widest text-slate-400">{{ p.archetype }}</p>
                            <h2 class="text-2xl font-bold">{{ p.name }}</h2>
                            <Link
                                v-if="tab === 'champions'"
                                :href="route('characters.show', p.id)"
                                class="text-sm text-slate-200 underline underline-offset-4 hover:text-white"
                                :data-testid="`profile-${p.id}`"
                                >Profile: {{ p.name }} in every game</Link
                            >
                            <p v-if="p.blurb" class="mt-1 text-slate-300">{{ p.blurb }}</p>
                        </div>
                    </div>

                    <blockquote v-if="p.lore" class="border-l-2 border-cyan-400/50 pl-4">
                        <p class="text-sm leading-relaxed text-slate-400">{{ p.lore }}</p>
                        <footer v-if="p.quote" class="mt-2 italic text-cyan-200">{{ p.quote }}</footer>
                    </blockquote>

                    <dl v-if="p.stats" class="grid grid-cols-3 gap-3">
                        <div
                            v-for="[label, val, max, colour] in [
                                ['Health', p.stats.health, 16, '#4ade80'],
                                ['Speed', p.stats.speed, 5, '#22d3ee'],
                                ['Range', p.stats.range, 3, '#fbbf24'],
                            ]"
                            :key="label as string"
                        >
                            <dt class="text-xs uppercase tracking-wide text-slate-400">{{ label }}</dt>
                            <dd>
                                <span class="hud-num text-xl">{{ val }}</span>
                                <div class="mt-1 h-1.5 bg-slate-800">
                                    <div class="h-full" :style="{ width: bar(val as number, max as number), background: colour as string }"></div>
                                </div>
                            </dd>
                        </div>
                    </dl>

                    <div
                        v-if="tab === 'champions' && commanderRoles[p.id]"
                        class="rounded-sm border border-fuchsia-400/30 bg-fuchsia-400/5 p-3"
                        data-testid="commander-role"
                    >
                        <p class="text-xs uppercase tracking-widest text-fuchsia-300">In the Gauntlet: Commander</p>
                        <p class="text-sm text-slate-200">{{ commanderRoles[p.id].text }}</p>
                        <p class="mt-1 text-xs text-slate-400">
                            Units: {{ commanderRoles[p.id].units.map((u) => `${u.name} (tier ${u.tier})`).join(', ') }}.
                            <Link :href="route('gauntlet.units')" class="text-fuchsia-300 underline">All units</Link>
                        </p>
                    </div>

                    <div v-if="p.signature?.passive" class="rounded-sm border border-cyan-400/30 bg-cyan-400/5 p-3">
                        <p class="text-xs uppercase tracking-widest text-cyan-300">Passive: {{ p.signature.passive.name }}</p>
                        <p class="text-sm text-slate-200">{{ p.signature.passive.text }}</p>
                    </div>

                    <div v-if="p.signature && (p.signature.action || p.signature.reaction)" class="flex flex-wrap gap-4">
                        <div v-for="id in [p.signature.action, p.signature.reaction].filter(Boolean) as string[]" :key="id" class="w-72 shrink-0">
                            <CardFace :card="cards[id]" />
                        </div>
                    </div>

                    <ul v-if="p.tips?.length" class="list-disc space-y-1 pl-5 text-sm text-slate-300">
                        <li v-for="t in p.tips" :key="t">{{ t }}</li>
                    </ul>

                    <div class="mt-auto">
                        <div
                            class="flex h-2 overflow-hidden rounded-sm"
                            :title="`${counts(p).action} Actions, ${counts(p).reaction} Reactions, ${counts(p).item} Items`"
                        >
                            <div class="bg-cyan-400" :style="{ width: `${(counts(p).action / 20) * 100}%` }"></div>
                            <div class="bg-fuchsia-400" :style="{ width: `${(counts(p).reaction / 20) * 100}%` }"></div>
                            <div class="bg-emerald-400" :style="{ width: `${(counts(p).item / 20) * 100}%` }"></div>
                        </div>
                        <p class="mt-1 text-xs text-slate-400">
                            {{ counts(p).action }} Actions · {{ counts(p).reaction }} Reactions · {{ counts(p).item }} Items
                        </p>
                        <button
                            class="mt-3 text-sm uppercase tracking-wide text-cyan-300 hover:underline"
                            @click="open = open === p.id ? null : p.id"
                        >
                            {{ open === p.id ? 'Hide' : 'Show' }} the 20-card deck
                        </button>
                    </div>

                    <div v-if="open === p.id" class="flex flex-wrap gap-4">
                        <div v-for="c in deckOf(p)" :key="c.id" class="w-72 shrink-0"><CardFace :card="cards[c.id]" :count="c.count" /></div>
                    </div>
                </section>
            </div>
        </div>
    </SiteLayout>
</template>
