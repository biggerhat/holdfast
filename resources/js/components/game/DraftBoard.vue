<script setup lang="ts">
import CardFace from '@/components/game/CardFace.vue';
import ChampionEmblem from '@/components/game/ChampionEmblem.vue';
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import { seatColour, type Catalogue, type ComponentSummary, type GameView, type Preview } from '@/types/game';
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{ game: GameView; catalogue: Catalogue; preview: Preview | null }>();

const errors = computed(() => usePage().props.errors as Record<string, string>);
const draft = computed(() => props.game.draft!);
const KINDS = { champion: 'champions', coach: 'coaches', sponsor: 'sponsors' } as const;
const STAGES = ['champion', 'coach', 'sponsor'] as const;
const LABEL = { champion: 'Champion', coach: 'Coach', sponsor: 'Sponsor' };

const nameOfSeat = (n: number) => props.game.seats.find((s) => s.number === n)?.name ?? `Seat ${n}`;
const myTurn = computed(() => draft.value.picker === props.game.you);
const stage = computed(() => draft.value.stage);
const options = computed<ComponentSummary[]>(() => (stage.value ? props.catalogue[KINDS[stage.value]] : []));
const takenBy = (kind: (typeof STAGES)[number], id: string): number | null => {
    const hit = Object.entries(draft.value.picks[kind]).find(([, v]) => v === id);
    return hit ? Number(hit[0]) : null;
};
const nameOf = (kind: (typeof STAGES)[number], id: string) => props.catalogue[KINDS[kind]].find((o) => o.id === id)?.name ?? id;

/** The order seats pick in at each stage: champions as drawn, coaches backwards, sponsors forwards again. */
const orderFor = (kind: (typeof STAGES)[number]) => (kind === 'coach' ? [...draft.value.order].reverse() : draft.value.order);

/** The pack being read: any option or anyone's pick can be previewed, whoever's turn it is. */
const looking = ref<{ kind: (typeof STAGES)[number]; id: string } | null>(null);
const looked = computed(() =>
    looking.value && props.preview ? props.preview[KINDS[looking.value.kind]].find((p) => p.id === looking.value!.id) : null,
);
const lookAt = (kind: (typeof STAGES)[number], id: string) =>
    (looking.value = looking.value?.id === id && looking.value.kind === kind ? null : { kind, id });
const deck = computed(() => {
    const cards = props.preview?.cards;
    if (!looked.value || !cards) return [];
    return [...looked.value.cards].sort((a, b) => cards[a.id].cost - cards[b.id].cost || cards[a.id].name.localeCompare(cards[b.id].name));
});

function pick(id: string) {
    if (!myTurn.value) return;
    router.post(route('games.draft', { game: props.game.uuid }), { pick: id }, { preserveScroll: true });
}
const detail = (o: ComponentSummary) =>
    o.stats ? `${o.archetype} · ${o.stats.health} HP · Speed ${o.stats.speed} · Range ${o.stats.range}` : (o.archetype ?? '');
</script>

<template>
    <div class="mx-auto flex max-w-4xl flex-col gap-5 p-6" data-testid="draft">
        <div>
            <h1 class="text-2xl font-bold">Draft</h1>
            <p
                v-if="draft.picker !== null"
                class="text-sm"
                :class="myTurn ? 'font-semibold text-emerald-300' : 'text-slate-400'"
                data-testid="draft-turn"
            >
                <template v-if="myTurn">Your pick: choose a {{ LABEL[stage!] }}.</template>
                <template v-else>Waiting for {{ nameOfSeat(draft.picker) }} to choose a {{ LABEL[stage!] }}.</template>
                <span class="text-slate-400"> Pick {{ draft.step + 1 }} of {{ draft.total }}. Every pick is public: counter what others take.</span>
            </p>
            <p v-else class="text-sm text-slate-400">The draft is over. The match is starting.</p>
            <p v-if="errors.draft" class="text-sm text-rose-400">{{ errors.draft }}</p>
        </div>

        <section class="grid gap-3 sm:grid-cols-3">
            <div
                v-for="kind in STAGES"
                :key="kind"
                class="rounded-lg border bg-slate-900 p-3"
                :class="stage === kind ? 'border-sky-500' : 'border-slate-700'"
            >
                <h2 class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-400">{{ LABEL[kind] }} order</h2>
                <ol class="space-y-1 text-sm">
                    <li v-for="n in orderFor(kind)" :key="n" class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full" :style="{ background: seatColour(n) }" />
                        <span class="w-24 truncate" :class="stage === kind && draft.picker === n ? 'font-bold text-white' : 'text-slate-300'">{{
                            nameOfSeat(n)
                        }}</span>
                        <button
                            v-if="draft.picks[kind][n]"
                            type="button"
                            class="text-left text-slate-100 underline decoration-dotted underline-offset-2 hover:text-sky-300"
                            :data-testid="`pick-${kind}-${n}`"
                            @click="lookAt(kind, draft.picks[kind][n])"
                        >
                            {{ nameOf(kind, draft.picks[kind][n]) }}
                        </button>
                        <span v-else-if="stage === kind && draft.picker === n" class="text-sky-300">picking…</span>
                        <span v-else class="text-slate-400">…</span>
                    </li>
                </ol>
            </div>
        </section>

        <section v-if="stage" class="rounded-lg border border-slate-700 bg-slate-900 p-4">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-400">Choose a {{ LABEL[stage] }}</h2>
            <div class="grid gap-2 sm:grid-cols-2">
                <div v-for="o in options" :key="o.id" class="flex gap-1">
                    <button
                        type="button"
                        :disabled="!myTurn || takenBy(stage, o.id) !== null"
                        class="min-w-0 flex-1 rounded-md border px-3 py-2 text-left text-sm transition"
                        :class="
                            takenBy(stage, o.id) !== null
                                ? 'cursor-not-allowed border-slate-800 bg-slate-950 text-slate-400'
                                : myTurn
                                  ? 'border-slate-600 hover:border-sky-400 hover:bg-sky-600/10'
                                  : 'cursor-default border-slate-700 text-slate-300'
                        "
                        :data-testid="`option-${o.id}`"
                        @click="pick(o.id)"
                    >
                        <span class="flex items-center gap-3">
                            <ChampionEmblem :id="o.id" :size="36" :colour="takenBy(stage, o.id) !== null ? '#475569' : '#22d3ee'" class="shrink-0" />
                            <span class="min-w-0">
                                <span class="font-semibold">{{ o.name }}</span>
                                <span v-if="takenBy(stage, o.id) !== null" class="ml-2 text-xs"
                                    >taken by {{ nameOfSeat(takenBy(stage, o.id)!) }}</span
                                >
                                <span class="block text-xs text-slate-400">{{ detail(o) }}</span>
                            </span>
                        </span>
                    </button>
                    <button
                        type="button"
                        class="shrink-0 rounded-md border px-2 text-xs uppercase tracking-wide"
                        :class="looking?.id === o.id ? 'border-sky-400 text-sky-300' : 'border-slate-700 text-slate-400 hover:text-slate-200'"
                        :data-testid="`preview-${o.id}`"
                        @click="lookAt(stage!, o.id)"
                    >
                        {{ looking?.id === o.id ? 'Hide' : 'Preview' }}
                    </button>
                </div>
            </div>
        </section>

        <section v-if="looked && preview" class="flex flex-col gap-4 rounded-lg border border-sky-500/60 bg-slate-900 p-4" data-testid="preview">
            <div class="flex items-start justify-between gap-3">
                <ChampionPortrait v-if="looking!.kind === 'champion'" :id="looked.id" :size="88" class="shrink-0 rounded-sm" />
                <ChampionEmblem v-else :id="looked.id" :size="64" class="shrink-0" />
                <div class="flex-1">
                    <p class="text-xs uppercase tracking-widest text-slate-400">{{ LABEL[looking!.kind] }} · {{ looked.archetype }}</p>
                    <h2 class="text-xl font-bold">{{ looked.name }}</h2>
                    <p v-if="looked.blurb" class="text-sm text-slate-300">{{ looked.blurb }}</p>
                </div>
                <button type="button" class="text-xs uppercase tracking-wide text-slate-400 hover:text-white" @click="looking = null">Close</button>
            </div>
            <p v-if="looked.stats" class="hud-num text-sm text-slate-200">
                {{ looked.stats.health }} HP · Speed {{ looked.stats.speed }} · Range {{ looked.stats.range }}
            </p>
            <div v-if="looked.signature?.passive" class="rounded-sm border border-cyan-400/30 bg-cyan-400/5 p-3">
                <p class="text-xs uppercase tracking-widest text-cyan-300">Passive: {{ looked.signature.passive.name }}</p>
                <p class="text-sm text-slate-200">{{ looked.signature.passive.text }}</p>
            </div>
            <ul v-if="looked.tips?.length" class="list-disc space-y-1 pl-5 text-sm text-slate-300">
                <li v-for="t in looked.tips" :key="t">{{ t }}</li>
            </ul>
            <div
                v-if="looked.signature && (looked.signature.action || looked.signature.reaction)"
                class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4"
            >
                <CardFace
                    v-for="id in [looked.signature.action, looked.signature.reaction].filter(Boolean) as string[]"
                    :key="id"
                    :card="preview.cards[id]"
                />
            </div>
            <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-400">The 20-card deck</h3>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                <CardFace v-for="c in deck" :key="c.id" :card="preview.cards[c.id]" :count="c.count" />
            </div>
        </section>
    </div>
</template>
