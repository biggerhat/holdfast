<script setup lang="ts">
import QuitButton from '@/components/game/QuitButton.vue';
import ExpeditionMap from '@/components/expedition/ExpeditionMap.vue';
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import SkirmishBoard from '@/components/skirmish/SkirmishBoard.vue';
import { useSkirmishControls } from '@/composables/useSkirmishControls';
import { KIND } from '@/lib/expedition';
import { TIER_BORDER, TIER_TEXT } from '@/lib/gauntlet';
import type { ExpeditionOffer, ExpeditionState } from '@/types/expedition';
import type { SkirmishLog } from '@/types/skirmish';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{ expedition: ExpeditionState }>();
const page = usePage();
const errors = computed(() => (page.props.errors ?? {}) as Record<string, string>);
const x = computed(() => props.expedition);

const busy = ref(false);
const send = (action: Record<string, string | number | null>) => {
    if (busy.value || !x.value.mine) return;
    busy.value = true;
    router.post(route('expedition.actions', x.value.uuid), action, { preserveScroll: true, onFinish: () => (busy.value = false) });
};

// the fight, played on the Skirmish board
const f = computed(() => x.value.fight);
const pieces = computed(() => f.value?.pieces ?? []);
const myTurn = computed(() => x.value.mine && x.value.phase === 'fight' && !!f.value && !f.value.finished && f.value.active === 1);
const { selected, aiming, chosen, options, reach, targets, onTile, useAbility, cancel } = useSkirmishControls({
    pieces,
    you: computed(() => (x.value.mine ? 1 : null)),
    myTurn,
    acting: computed(() => f.value?.activation?.piece ?? null),
    version: computed(() => x.value.version),
    send,
});
const endTurn = () => send({ type: 'end_turn' });
const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape') cancel();
    if (e.key.toLowerCase() === 'e' && myTurn.value && !busy.value) endTurn();
};
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));

const pieceName = (i?: number) => (i === undefined ? '' : (pieces.value[i]?.name ?? ''));
const line = (l: SkirmishLog): string => {
    switch (l.kind) {
        case 'move':
            return `${pieceName(l.piece)} walks.`;
        case 'hit':
            return `${pieceName(l.piece)} hits ${pieceName(l.victim)} for ${l.amount}.`;
        case 'fall':
            return `${pieceName(l.piece)} falls.`;
        case 'ability':
            return `${pieceName(l.piece)} uses ${l.name}.`;
        case 'heal':
            return l.by !== undefined
                ? `${pieceName(l.by)} heals ${pieceName(l.piece)} for ${l.amount}.`
                : `${pieceName(l.piece)} heals ${l.amount}.`;
        default:
            return l.seat === 1 ? 'You pass.' : 'They wait.';
    }
};
const log = computed(() => [...(f.value?.log ?? [])].reverse());
const lastMove = computed(() => {
    const mv = [...(f.value?.log ?? [])].reverse().find((l) => l.kind === 'move');
    return mv?.from && mv.to ? { from: mv.from, to: mv.to } : null;
});

const title = computed(() => {
    switch (x.value.phase) {
        case 'map':
            return x.value.floor === 0 ? 'Choose your road' : 'Where next?';
        case 'fight':
            return f.value?.kind === 'boss' ? 'The beast' : f.value?.kind === 'elite' ? 'An elite fight' : 'A fight';
        case 'reward':
            return 'Victory: take one';
        case 'shop':
            return 'A trader';
        case 'rest':
            return 'A quiet camp';
        case 'event':
            return x.value.event?.title ?? '';
        default:
            return x.value.won ? 'You reached the top' : 'The expedition ends';
    }
});
const status = computed(() => {
    if (!f.value) return '';
    if (myTurn.value) return f.value.activation ? 'Attack, use its ability, or end the turn.' : 'Pick one of your party.';
    return f.value.finished ? '' : 'They move…';
});
const offerTitle = (o: ExpeditionOffer) =>
    o.type === 'recruit' ? `Recruit: ${o.unit!.name}` : o.type === 'relic' ? o.relic!.name : `Mend everyone ${o.pct}%`;
const offerText = (o: ExpeditionOffer) =>
    o.type === 'recruit'
        ? `${o.unit!.hp} Health · attack ${o.unit!.attack} · range ${o.unit!.range} · speed ${o.unit!.speed}${o.full ? ' · your party is full' : ''}`
        : o.type === 'relic'
          ? o.relic!.text
          : `Everyone heals ${o.pct}% of their Health.`;
</script>

<template>
    <Head :title="`${title} · Expedition`" />
    <SiteLayout>
        <div class="mx-auto grid max-w-6xl gap-4 px-3 py-4 lg:grid-cols-[1fr_20rem]">
            <section class="min-w-0">
                <div class="mb-3 flex flex-wrap items-baseline gap-x-4 gap-y-1">
                    <h1 class="text-2xl font-bold uppercase tracking-wide" data-testid="exp-title">{{ title }}</h1>
                    <span class="text-sm text-slate-300"
                        ><template v-if="expedition.floor">Floor </template
                        ><b class="text-emerald-200" data-testid="exp-floor">{{ expedition.floor || 'At the foot of the road' }}</b
                        ><template v-if="expedition.floor"> of {{ expedition.floors }}</template></span
                    >
                    <span class="text-sm text-amber-200" data-testid="exp-gold">{{ expedition.gold }} gold</span>
                    <QuitButton
                        v-if="expedition.mine && expedition.phase !== 'over'"
                        :uuid="expedition.uuid"
                        what="The expedition ends here, as a lost run."
                        class="ml-auto"
                    />
                </div>

                <!-- the map -->
                <div v-if="expedition.phase === 'map'" class="rounded-sm border border-slate-800 bg-slate-950 p-3" data-testid="exp-map">
                    <p class="mb-2 text-sm text-slate-300">
                        {{ expedition.mine ? 'Choose one of the glowing places. You can only go up.' : `${expedition.name} is choosing a road.` }}
                    </p>
                    <ExpeditionMap :map="expedition.map" @go="(node) => send({ type: 'go', node })" />
                    <ul class="mt-3 flex flex-wrap justify-center gap-x-4 gap-y-1 text-sm text-slate-300" aria-label="Key" data-testid="exp-key">
                        <li v-for="(k, key) in KIND" :key="key">
                            <span :style="{ color: k.colour }" aria-hidden="true">{{ k.mark }}</span> {{ k.label }}
                        </li>
                    </ul>
                </div>

                <!-- a fight -->
                <template v-else-if="f">
                    <div class="mb-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                        <span
                            >Round <b class="text-lg text-emerald-200" data-testid="exp-round">{{ f.round }}</b><template v-if="f.round_limit">
                                / {{ f.round_limit }}</template
                            ></span
                        >
                        <span class="font-semibold" :class="myTurn ? 'text-emerald-200' : 'text-slate-300'" role="status" data-testid="exp-status">{{
                            status
                        }}</span>
                    </div>
                    <div class="rounded-sm border border-slate-800 bg-slate-950 p-1" data-testid="exp-fight">
                        <SkirmishBoard
                            :board="f.board"
                            :pieces="pieces"
                            :selected="selected"
                            :reach="reach"
                            :targets="targets"
                            :last-move="lastMove"
                            :log="f?.log ?? []"
                            @tile="onTile"
                        />
                    </div>
                    <div v-if="myTurn" class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                        <button
                            v-if="chosen && options && chosen.ability"
                            type="button"
                            class="min-h-10 rounded-sm border px-3 disabled:opacity-50"
                            :class="aiming ? 'border-amber-400 bg-amber-400/15 text-amber-100' : 'border-slate-600 text-slate-100'"
                            :disabled="busy || options.ability === null"
                            :title="chosen.ability.text"
                            data-testid="exp-ability"
                            @click="useAbility"
                        >
                            {{ chosen.ability.name
                            }}{{ chosen.cd > 0 ? ` (rests ${chosen.cd})` : chosen.ability.target === 'self' ? '' : aiming ? ': pick a target' : '' }}
                        </button>
                        <button
                            type="button"
                            class="min-h-10 rounded-sm border border-slate-600 px-3 text-slate-100"
                            :disabled="busy"
                            data-testid="exp-end"
                            @click="endTurn"
                        >
                            End turn (E)
                        </button>
                        <span class="text-slate-400">Cyan tiles: walk there. Red rings: {{ aiming ? 'aim the ability' : 'attack' }}.</span>
                    </div>
                </template>

                <!-- spoils, or a shop -->
                <div v-if="expedition.phase === 'reward' || expedition.phase === 'shop'" class="grid gap-3 sm:grid-cols-3" data-testid="exp-offer">
                    <p class="text-sm text-slate-300 sm:col-span-3">
                        {{
                            expedition.phase === 'reward'
                                ? 'You won. Choose one of these, or nothing.'
                                : 'Buy what you can afford, then move on. Prices are in gold.'
                        }}
                    </p>
                    <button
                        v-for="(o, i) in expedition.offer"
                        :key="i"
                        type="button"
                        class="flex min-h-24 flex-col gap-1 rounded-sm border bg-slate-900/60 p-3 text-left hover:bg-slate-800 disabled:opacity-50"
                        :class="o.unit ? TIER_BORDER[o.unit.tier] : 'border-slate-700'"
                        :disabled="busy || !expedition.mine || (o.type === 'recruit' && o.full) || (o.price !== null && o.price > expedition.gold)"
                        :data-testid="`exp-offer-${i}`"
                        :data-type="o.type"
                        @click="send({ type: expedition.phase === 'reward' ? 'pick' : 'buy', index: i })"
                    >
                        <span class="flex items-center gap-2 font-semibold">
                            <UnitIcon v-if="o.unit" :id="o.unit.id" :size="22" />
                            {{ offerTitle(o) }}
                        </span>
                        <span v-if="o.unit" class="text-xs" :class="TIER_TEXT[o.unit.tier]">Tier {{ o.unit.tier }}</span>
                        <span class="text-sm text-slate-300">{{ offerText(o) }}</span>
                        <span v-if="o.price !== null" class="mt-auto text-sm text-amber-200">{{ o.price }} gold</span>
                    </button>
                    <button
                        type="button"
                        class="min-h-10 rounded-sm border border-slate-600 px-4 text-slate-200 sm:col-span-3 sm:justify-self-start"
                        :disabled="busy || !expedition.mine"
                        data-testid="exp-leave"
                        @click="send({ type: 'leave' })"
                    >
                        {{ expedition.phase === 'reward' ? 'Take nothing' : 'Move on' }}
                    </button>
                </div>

                <!-- a rest -->
                <div v-if="expedition.phase === 'rest'" class="rounded-sm border border-slate-800 bg-slate-900/60 p-4" data-testid="exp-rest">
                    <p class="text-slate-300">A fire, a wall at your back, nobody following. Rest here and everyone heals.</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="min-h-11 rounded-sm border border-emerald-400 bg-emerald-400/15 px-5 font-semibold text-emerald-100"
                            :disabled="busy || !expedition.mine"
                            data-testid="exp-rest-go"
                            @click="send({ type: 'rest' })"
                        >
                            Rest (heal {{ expedition.rules.rest_heal_pct }}%)
                        </button>
                        <button
                            type="button"
                            class="min-h-11 rounded-sm border border-slate-600 px-5 text-slate-200"
                            :disabled="busy || !expedition.mine"
                            @click="send({ type: 'leave' })"
                        >
                            Move on
                        </button>
                    </div>
                </div>

                <!-- an event -->
                <div
                    v-if="expedition.phase === 'event' && expedition.event"
                    class="rounded-sm border border-violet-700 bg-violet-950/30 p-4"
                    data-testid="exp-event"
                >
                    <p class="text-slate-200">{{ expedition.event.text }}</p>
                    <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                        <button
                            v-for="(o, i) in expedition.event.options"
                            :key="i"
                            type="button"
                            class="min-h-11 rounded-sm border border-slate-600 px-4 py-2 text-left text-slate-100 hover:bg-slate-800 disabled:opacity-50"
                            :disabled="busy || !expedition.mine || o.cost > expedition.gold"
                            :data-testid="`exp-choice-${i}`"
                            @click="send({ type: 'choose', index: i })"
                        >
                            {{ o.label }}
                        </button>
                    </div>
                </div>

                <!-- the end -->
                <div
                    v-if="expedition.phase === 'over'"
                    class="mt-3 rounded-sm border p-4"
                    :class="expedition.won ? 'border-emerald-500 bg-emerald-950/40' : 'border-rose-700 bg-rose-950/30'"
                    data-testid="exp-result"
                >
                    <p class="text-lg font-semibold">
                        {{
                            expedition.won
                                ? `${expedition.champion.name} beat the beast at the top.`
                                : `${expedition.champion.name} fell on floor ${expedition.floor} of ${expedition.floors}.`
                        }}
                    </p>
                    <Link
                        :href="route('expedition.index')"
                        class="mt-2 inline-block text-emerald-300 underline underline-offset-4"
                        data-testid="exp-again"
                        >Another expedition</Link
                    >
                </div>
                <p v-if="errors.action" class="mt-2 text-rose-300" role="alert" data-testid="exp-error">{{ errors.action }}</p>
            </section>

            <aside class="flex min-w-0 flex-col gap-3 text-sm">
                <section class="rounded-sm border border-slate-800 bg-slate-900/60 p-3" data-testid="exp-party">
                    <h2 class="font-semibold">Party ({{ expedition.party.length }} of {{ expedition.party_max }})</h2>
                    <ul class="mt-2 space-y-2">
                        <li v-for="(p, i) in expedition.party" :key="i" class="flex items-center gap-2">
                            <ChampionPortrait v-if="p.kind === 'champion'" :id="p.id" :size="28" />
                            <UnitIcon v-else :id="p.id" :size="22" class="mx-[3px]" />
                            <div class="min-w-0 flex-1">
                                <div class="flex justify-between gap-2">
                                    <span class="truncate font-medium" :class="p.tier ? TIER_TEXT[p.tier] : 'text-emerald-100'">{{ p.name }}</span>
                                    <span>{{ p.hp }} / {{ p.max }}</span>
                                </div>
                                <div class="mt-0.5 h-1.5 rounded bg-slate-800" aria-hidden="true">
                                    <div
                                        class="h-full rounded"
                                        :class="p.hp * 3 <= p.max ? 'bg-rose-400' : 'bg-emerald-400'"
                                        :style="{ width: `${(100 * p.hp) / p.max}%` }"
                                    />
                                </div>
                                <p class="text-xs text-slate-400">
                                    Attack {{ p.attack }} · range {{ p.range }} · speed {{ p.speed
                                    }}<template v-if="p.ability"> · {{ p.ability.name }}</template>
                                </p>
                            </div>
                        </li>
                    </ul>
                </section>
                <section v-if="f" class="rounded-sm border border-slate-800 bg-slate-900/60 p-3">
                    <h2 class="font-semibold">Enemies</h2>
                    <ul class="mt-1 space-y-1">
                        <li
                            v-for="p in pieces.filter((q) => q.seat === 2)"
                            :key="p.i"
                            class="flex justify-between gap-2"
                            :class="p.hex === null ? 'opacity-50' : ''"
                        >
                            <span class="truncate">{{ p.name }}</span>
                            <span>{{ p.hex === null ? 'fallen' : `${p.hp} / ${p.max}` }} · atk {{ p.attack }} · rng {{ p.range }}</span>
                        </li>
                    </ul>
                </section>
                <section class="rounded-sm border border-slate-800 bg-slate-900/60 p-3" data-testid="exp-relics">
                    <h2 class="font-semibold">Relics</h2>
                    <p v-if="!expedition.relics.length" class="mt-1 text-slate-400">None yet.</p>
                    <ul v-else class="mt-1 space-y-1">
                        <li v-for="r in expedition.relics" :key="r.id">
                            <b class="text-slate-100">{{ r.name }}</b> <span class="text-slate-300">{{ r.text }}</span>
                        </li>
                    </ul>
                </section>
                <section v-if="f" class="rounded-sm border border-slate-800 bg-slate-900/60 p-3">
                    <h2 class="font-semibold">What happened</h2>
                    <ol class="mt-1 max-h-60 space-y-0.5 overflow-y-auto text-slate-300" data-testid="exp-log">
                        <li v-for="(l, i) in log" :key="i">
                            <span class="text-slate-400">R{{ l.round }}</span> {{ line(l) }}
                        </li>
                    </ol>
                </section>
                <details class="rounded-sm border border-slate-800 p-3 text-slate-300">
                    <summary class="cursor-pointer text-slate-200">Rules</summary>
                    <p class="mt-1">
                        Fights are played like a Skirmish: each turn use one of your party (not the one you used last turn, unless it is your last),
                        walk up to its Speed, then attack or use its ability. Enemies who still stand after round
                        {{ expedition.rules.round_limit }} withdraw and the fight counts as won. After a win everyone heals
                        {{ expedition.rules.patch_up_pct }}% and you earn {{ expedition.rules.gold.fight }} gold ({{ expedition.rules.gold.elite }}
                        for an elite). A recruit who falls is gone; your Champion gets up again with 1 Health, but if your whole party falls the
                        expedition ends.
                    </p>
                    <ul class="mt-2 space-y-0.5">
                        <li v-for="(k, key) in KIND" :key="key">
                            <span :style="{ color: k.colour }" aria-hidden="true">{{ k.mark }}</span> {{ k.label }}
                        </li>
                    </ul>
                </details>
            </aside>
        </div>
    </SiteLayout>
</template>
