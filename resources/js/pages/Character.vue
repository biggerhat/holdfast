<script setup lang="ts">
import CardFace from '@/components/game/CardFace.vue';
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { gameByKey } from '@/lib/games';
import { TIER_TEXT } from '@/lib/gauntlet';
import type { CardDef } from '@/types/game';
import type { SkirmishAbility } from '@/types/skirmish';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    champion: {
        id: string;
        name: string;
        archetype?: string;
        blurb?: string;
        lore?: string;
        quote?: string;
        tips?: string[];
        stats?: { health: number; speed: number; range: number };
        signature?: { action: string | null; reaction: string | null; passive?: { name: string; text: string } | null };
    };
    commander: { text: string; units: { id: string; name: string; tier: number }[] } | null;
    skirmish: { hp: number; speed: number; range: number; attack: number; ability: SkirmishAbility; passive: string | null } | null;
    siege: { text: string; range: number } | null;
    cards: Record<string, CardDef>;
    previous: { id: string; name: string };
    next: { id: string; name: string };
}>();
const c = computed(() => props.champion);
const signatures = computed(() => [c.value.signature?.action, c.value.signature?.reaction].filter((id): id is string => !!id && !!props.cards[id]));
const g = (key: string) => gameByKey(key)!;
</script>

<template>
    <Head :title="`${champion.name} · Characters`" />
    <PageMeta :description="champion.blurb ?? `${champion.name}, one of the eight Champions of Moor.`" />
    <SiteLayout>
        <article class="mx-auto max-w-6xl px-4 py-10" data-testid="character">
            <nav class="flex justify-between gap-4 text-sm" aria-label="Other Champions">
                <Link
                    :href="route('characters.show', previous.id)"
                    class="inline-flex min-h-10 items-center text-slate-300 hover:text-white"
                    data-testid="character-previous"
                    >← {{ previous.name }}</Link
                >
                <Link :href="route('characters')" class="inline-flex min-h-10 items-center text-slate-300 hover:text-white">All characters</Link>
                <Link
                    :href="route('characters.show', next.id)"
                    class="inline-flex min-h-10 items-center text-slate-300 hover:text-white"
                    data-testid="character-next"
                    >{{ next.name }} →</Link
                >
            </nav>

            <header class="mt-8 grid items-center gap-8 md:grid-cols-[auto_1fr]">
                <ChampionPortrait :id="champion.id" :size="220" class="mx-auto rounded-sm md:mx-0" />
                <div>
                    <p class="text-sm uppercase tracking-[0.3em] text-slate-400">{{ champion.archetype }}</p>
                    <h1 class="mt-1 text-5xl font-bold uppercase tracking-wide" data-testid="character-name">{{ champion.name }}</h1>
                    <p v-if="champion.quote" class="mt-4 text-xl italic text-slate-200">{{ champion.quote }}</p>
                    <p v-if="champion.blurb" class="mt-3 max-w-2xl text-slate-300">{{ champion.blurb }}</p>
                </div>
            </header>

            <section v-if="champion.lore" class="mt-10 max-w-3xl">
                <h2 class="text-xs uppercase tracking-[0.3em] text-slate-400">Their story</h2>
                <p class="mt-2 text-lg leading-relaxed text-slate-200">{{ champion.lore }}</p>
                <Link :href="route('lore')" class="mt-2 inline-block text-sm text-slate-300 underline underline-offset-4">More of Moor's story</Link>
            </section>

            <h2 class="mt-12 text-2xl font-bold uppercase tracking-wide">In every game</h2>
            <div class="mt-4 grid gap-5 lg:grid-cols-2">
                <!-- the card duel -->
                <section
                    class="rounded-sm border border-l-4 border-slate-800 bg-slate-900/60 p-5 lg:col-span-2"
                    :class="g('holdfast').accent.edge"
                    data-testid="role-holdfast"
                >
                    <p class="text-xs uppercase tracking-widest" :class="g('holdfast').accent.text">Holdfast · the piece you play</p>
                    <div class="mt-3 grid gap-5 md:grid-cols-[1fr_auto]">
                        <div class="space-y-3">
                            <dl v-if="champion.stats" class="flex gap-6">
                                <div>
                                    <dt class="text-xs uppercase text-slate-400">Health</dt>
                                    <dd class="text-2xl font-bold">{{ champion.stats.health }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs uppercase text-slate-400">Speed</dt>
                                    <dd class="text-2xl font-bold">{{ champion.stats.speed }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs uppercase text-slate-400">Range</dt>
                                    <dd class="text-2xl font-bold">{{ champion.stats.range }}</dd>
                                </div>
                            </dl>
                            <p v-if="champion.signature?.passive" class="text-slate-200">
                                <b>{{ champion.signature.passive.name }}.</b> {{ champion.signature.passive.text }}
                            </p>
                            <ul v-if="champion.tips?.length" class="list-disc space-y-1 pl-5 text-sm text-slate-300">
                                <li v-for="t in champion.tips" :key="t">{{ t }}</li>
                            </ul>
                            <Link
                                :href="`${route('characters')}#${champion.id}`"
                                class="inline-block text-sm text-slate-200 underline underline-offset-4"
                                >See the twenty-card deck</Link
                            >
                        </div>
                        <div v-if="signatures.length" class="flex flex-wrap gap-3">
                            <div v-for="id in signatures" :key="id" class="w-44 shrink-0 sm:w-52"><CardFace :card="cards[id]" /></div>
                        </div>
                    </div>
                </section>

                <section
                    v-if="commander"
                    class="rounded-sm border border-l-4 border-slate-800 bg-slate-900/60 p-5"
                    :class="g('gauntlet').accent.edge"
                    data-testid="role-gauntlet"
                >
                    <p class="text-xs uppercase tracking-widest" :class="g('gauntlet').accent.text">Gauntlet · Commander</p>
                    <p class="mt-2 text-slate-200">{{ commander.text }}</p>
                    <p class="mt-3 text-xs uppercase tracking-widest text-slate-400">The units who follow them</p>
                    <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                        <li v-for="u in commander.units" :key="u.id" class="flex items-center gap-1.5">
                            <UnitIcon :id="u.id" :size="18" /><span :class="TIER_TEXT[u.tier]">{{ u.name }}</span>
                            <span class="text-slate-400">tier {{ u.tier }}</span>
                        </li>
                    </ul>
                </section>

                <section
                    v-if="skirmish"
                    class="rounded-sm border border-l-4 border-slate-800 bg-slate-900/60 p-5"
                    :class="g('skirmish').accent.edge"
                    data-testid="role-skirmish"
                >
                    <p class="text-xs uppercase tracking-widest" :class="g('skirmish').accent.text">
                        Skirmish and <span :class="g('expedition').accent.text">Expedition</span> · a piece on the small board
                    </p>
                    <p class="mt-2 text-sm text-slate-300">
                        {{ skirmish.hp }} Health · Speed {{ skirmish.speed }} · range {{ skirmish.range }} · attacks for {{ skirmish.attack }}
                    </p>
                    <p class="mt-2 text-slate-200">
                        <b>{{ skirmish.ability.name }}.</b> {{ skirmish.ability.text }} Rests {{ skirmish.ability.cooldown }} turns after.
                    </p>
                    <p v-if="skirmish.passive" class="mt-1 text-sm text-slate-300">{{ skirmish.passive }}</p>
                </section>

                <section
                    v-if="siege"
                    class="rounded-sm border border-l-4 border-slate-800 bg-slate-900/60 p-5"
                    :class="g('siege').accent.edge"
                    data-testid="role-siege"
                >
                    <p class="text-xs uppercase tracking-widest" :class="g('siege').accent.text">Siege · defender of the core</p>
                    <p class="mt-2 text-slate-200">{{ siege.text }}</p>
                    <p class="mt-1 text-sm text-slate-300">Reaches {{ siege.range }} {{ siege.range === 1 ? 'tile' : 'tiles' }}.</p>
                </section>
            </div>

            <div class="mt-10 flex flex-wrap gap-3">
                <Link
                    v-for="key in ['holdfast', 'gauntlet', 'skirmish', 'expedition', 'siege']"
                    :key="key"
                    :href="route(g(key).landing)"
                    class="min-h-10 rounded-sm border px-4 py-2 text-sm font-semibold uppercase tracking-wide"
                    :class="g(key).accent.button"
                    >Play {{ g(key).name }}</Link
                >
            </div>
        </article>
    </SiteLayout>
</template>
