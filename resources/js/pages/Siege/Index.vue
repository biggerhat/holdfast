<script setup lang="ts">
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import { gameByKey } from '@/lib/games';
import SiteLayout from '@/components/site/SiteLayout.vue';
import type { SiegeChampion, SiegeLevel } from '@/types/siege';
import type { SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineOptions({ layout: SiteLayout });

defineProps<{
    champions: SiegeChampion[];
    catalogue: Record<string, { name: string; text: string; levels: SiegeLevel[] }>;
    rules: { waves: number; lives: number; gold: number; wave_bonus: number };
    mine: { uuid: string; champion: string; held: number; finished: boolean; won: boolean; endless: boolean }[];
    best: { name: string; champion: string; held: number; won: boolean }[];
    best_endless: { name: string; champion: string; held: number; won: boolean }[];
    daily: {
        date: string;
        champion: string;
        board: { name: string; held: number; kills: number; won: boolean }[];
        mine: { uuid: string; finished: boolean; held: number } | null;
        streak: number;
    };
    weekly: {
        week: string;
        name: string;
        text: string;
        tries_left: number;
        tries: { uuid: string; finished: boolean; held: number }[];
        board: { name: string; champion: string; held: number; kills: number; won: boolean }[];
    };
}>();

const signedIn = computed(() => !!usePage<SharedData>().props.auth?.user);
const chosen = ref('warden');
const busy = ref(false);
const endless = ref(false);
const playCoop = () => {
    busy.value = true;
    router.post(route('siege.coop'), { champion: chosen.value }, { onFinish: () => (busy.value = false) });
};
const playLapse = () => {
    busy.value = true;
    router.post(route('siege.lapse'), { champion: chosen.value }, { onFinish: () => (busy.value = false) });
};
const playWeekly = () => {
    busy.value = true;
    router.post(route('siege.weekly'), { champion: chosen.value }, { onFinish: () => (busy.value = false) });
};
const playDaily = () => {
    busy.value = true;
    router.post(route('siege.daily'), {}, { onFinish: () => (busy.value = false) });
};
const start = () => {
    busy.value = true;
    router.post(route('siege.start'), { champion: chosen.value, endless: endless.value }, { onFinish: () => (busy.value = false) });
};
</script>

<template>
    <Head title="Siege" />
    <PageMeta :description="gameByKey('siege')!.tagline + ' A tower defence on the classic Holdfast map.'" />
    <div class="mx-auto max-w-6xl px-4 py-10">
        <p class="text-sm uppercase tracking-[0.3em] text-amber-300">Tower defence · solo</p>
        <h1 class="mt-2 text-4xl font-bold uppercase tracking-wide">Siege</h1>
        <p class="mt-3 max-w-2xl text-slate-300">
            The Reactor Core of the classic map, {{ rules.waves }} waves coming down its six walled lanes, and {{ rules.lives }} lives. You start with
            {{ rules.gold }} gold; every enemy you bring down pays, and so does every wave you hold (+{{ rules.wave_bonus }}). Pick the Champion who
            stands with you.
        </p>

        <fieldset class="mt-8">
            <legend class="text-lg font-semibold uppercase tracking-wide">Your Champion</legend>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <label
                    v-for="c in champions"
                    :key="c.id"
                    class="flex cursor-pointer items-start gap-3 rounded-sm border p-3"
                    :class="chosen === c.id ? 'border-amber-400 bg-amber-400/10' : 'border-slate-800 bg-slate-900/60 hover:border-slate-600'"
                    :data-testid="`siege-champion-${c.id}`"
                >
                    <input v-model="chosen" type="radio" name="champion" :value="c.id" class="sr-only" />
                    <ChampionPortrait :id="c.id" :size="44" :colour="chosen === c.id ? '#fbbf24' : undefined" />
                    <span class="min-w-0">
                        <span class="block font-semibold">{{ c.name }}</span>
                        <span class="block text-sm text-slate-300">{{ c.text }}</span>
                        <span class="block text-xs text-amber-200">{{ c.ability.name }}: {{ c.ability.text }}</span>
                        <span class="block text-xs text-slate-400"
                            >{{ c.damage }} damage · range {{ c.range }} · every {{ (c.every / 10).toFixed(1) }}s</span
                        >
                    </span>
                </label>
            </div>
        </fieldset>
        <label class="mt-6 flex max-w-xl cursor-pointer items-start gap-3 rounded-sm border border-slate-800 bg-slate-900/60 p-3 text-sm">
            <input v-model="endless" type="checkbox" class="mt-1 size-4" data-testid="siege-endless" />
            <span
                ><span class="block font-semibold">Endless</span
                ><span class="block text-slate-300"
                    >No last wave: the siege goes on, harder every wave, until the core falls. The waves you hold are your score (and have a list of
                    their own).</span
                ></span
            >
        </label>
        <button
            type="button"
            class="mt-4 min-h-11 rounded-sm border border-amber-400 bg-amber-400/15 px-6 py-2 text-lg font-semibold uppercase tracking-wide text-amber-100 hover:bg-amber-400/25 disabled:opacity-50"
            :disabled="busy"
            data-testid="siege-begin"
            @click="start"
        >
            Begin the siege
        </button>

        <section class="mt-6 rounded-sm border border-slate-700 bg-slate-900/60 p-4" data-testid="siege-coop" aria-label="Co-op siege">
            <h2 class="text-lg font-semibold uppercase tracking-wide">Co-op siege</h2>
            <p class="mt-1 text-sm text-slate-300">
                Up to six defenders on one board with the same lives, each with their own Champion and their own gold. Anyone can build; you move only
                your own Champion. A wave goes when everyone is ready. You open a lobby, send the link, and begin when they are in: the more
                defenders, the bigger the board, and the tougher the waves.
            </p>
            <button
                type="button"
                class="mt-3 min-h-11 rounded-sm border border-amber-400 px-4 py-2 font-semibold uppercase tracking-wide text-amber-100 hover:bg-amber-400/15 disabled:opacity-50"
                :disabled="busy"
                data-testid="siege-coop-begin"
                @click="playCoop"
            >
                Open a co-op siege
            </button>
        </section>

        <section class="mt-6 rounded-sm border border-rose-500/50 bg-rose-500/5 p-4" data-testid="siege-lapse" aria-label="The Lapse">
            <h2 class="text-lg font-semibold uppercase tracking-wide">The Lapse</h2>
            <p class="mt-1 text-sm text-slate-300">
                Three to eight defenders hold the core, and one to three of them are secretly plants who want it to fall. Plants can jam a tower or
                skim a purse. Defenders vote one out before each wave, and everyone learns what the one who goes was. Hold every wave and the
                defenders win; let the core fall, or outnumber them, and the plants do.
            </p>
            <button
                type="button"
                class="mt-3 min-h-11 rounded-sm border border-rose-400 px-4 py-2 font-semibold uppercase tracking-wide text-rose-100 hover:bg-rose-400/15 disabled:opacity-50"
                :disabled="busy"
                data-testid="siege-lapse-begin"
                @click="playLapse"
            >
                Open a Lapse
            </button>
        </section>

        <section class="mt-10 rounded-sm border border-amber-400/40 bg-amber-400/5 p-4" data-testid="siege-daily" aria-label="The daily siege">
            <h2 class="text-lg font-semibold uppercase tracking-wide">The daily siege · {{ daily.date }}</h2>
            <p class="mt-1 text-sm text-slate-300">
                Everyone gets the same waves and the same Champion today ({{ daily.champion }}), and one try. It never ends until the core falls:
                waves held count, then enemies slain.
            </p>
            <div class="mt-3">
                <Link
                    v-if="daily.mine"
                    :href="route('siege.show', daily.mine.uuid)"
                    class="inline-flex min-h-11 items-center rounded-sm border border-amber-400 px-4 py-2 font-semibold text-amber-100 hover:bg-amber-400/25"
                    data-testid="siege-daily-resume"
                >
                    {{ daily.mine.finished ? `Your try: held ${daily.mine.held} waves` : 'Back to your try' }}
                </Link>
                <button
                    v-else-if="signedIn"
                    type="button"
                    class="min-h-11 rounded-sm border border-amber-400 bg-amber-400/15 px-4 py-2 font-semibold uppercase tracking-wide text-amber-100 hover:bg-amber-400/25 disabled:opacity-50"
                    :disabled="busy"
                    data-testid="siege-daily-begin"
                    @click="playDaily"
                >
                    Play today's siege
                </button>
                <p v-else class="text-sm text-slate-300">Sign in to play the daily siege.</p>
            </div>
            <p v-if="daily.streak" class="mt-2 text-sm text-amber-200" data-testid="siege-streak">
                {{ daily.streak }} day{{ daily.streak === 1 ? '' : 's' }} in a row
            </p>
            <ol class="mt-3 space-y-1 text-sm" data-testid="siege-daily-board">
                <li v-for="(b, i) in daily.board" :key="i" class="flex justify-between gap-2">
                    <span class="truncate">{{ i + 1 }}. {{ b.name }}</span>
                    <span class="text-amber-200">{{ b.held }} waves, {{ b.kills }} slain</span>
                </li>
            </ol>
            <p v-if="!daily.board.length" class="mt-2 text-sm text-slate-400">Nobody has finished today's siege yet.</p>
        </section>

        <section class="mt-6 rounded-sm border border-fuchsia-400/40 bg-fuchsia-400/5 p-4" data-testid="siege-weekly" aria-label="The weekly siege">
            <h2 class="text-lg font-semibold uppercase tracking-wide">The weekly siege · {{ weekly.week }}: {{ weekly.name }}</h2>
            <p class="mt-1 text-sm text-slate-300">
                {{ weekly.text }} The same waves for everyone all week, with the Champion you picked above. {{ weekly.tries_left }} of 3 tries left.
            </p>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <button
                    v-if="signedIn && weekly.tries_left > 0"
                    type="button"
                    class="min-h-11 rounded-sm border border-fuchsia-400 bg-fuchsia-400/15 px-4 py-2 font-semibold uppercase tracking-wide text-fuchsia-100 hover:bg-fuchsia-400/25 disabled:opacity-50"
                    :disabled="busy"
                    data-testid="siege-weekly-begin"
                    @click="playWeekly"
                >
                    Try this week's siege
                </button>
                <p v-else-if="!signedIn" class="text-sm text-slate-300">Sign in to play the weekly siege.</p>
                <Link
                    v-for="(t, i) in weekly.tries"
                    :key="t.uuid"
                    :href="route('siege.show', t.uuid)"
                    class="text-sm text-fuchsia-200 hover:underline"
                >
                    Try {{ i + 1 }}: {{ t.finished ? `held ${t.held}` : 'still going' }}
                </Link>
            </div>
            <ol class="mt-3 space-y-1 text-sm" data-testid="siege-weekly-board">
                <li v-for="(b, i) in weekly.board" :key="i" class="flex justify-between gap-2">
                    <span class="truncate"
                        >{{ i + 1 }}. {{ b.name }} <span class="text-slate-400">({{ b.champion }})</span></span
                    >
                    <span class="text-fuchsia-200">{{ b.held }} waves, {{ b.kills }} slain</span>
                </li>
            </ol>
            <p v-if="!weekly.board.length" class="mt-2 text-sm text-slate-400">Nobody has finished this week's siege yet.</p>
        </section>

        <div class="mt-12 grid gap-8 lg:grid-cols-3">
            <section class="lg:col-span-1">
                <h2 class="text-lg font-semibold uppercase tracking-wide">What you can build</h2>
                <ul class="mt-3 space-y-2">
                    <li v-for="(s, kind) in catalogue" :key="kind" class="rounded-sm border border-slate-800 bg-slate-900/60 p-3 text-sm">
                        <span class="font-semibold">{{ s.name }}</span>
                        <span class="text-amber-200"> · {{ s.levels.map((l) => l.cost).join(' / ') }} gold</span>
                        <p class="text-slate-300">{{ s.text }}</p>
                    </li>
                </ul>
            </section>
            <section>
                <h2 class="text-lg font-semibold uppercase tracking-wide">Your sieges</h2>
                <p v-if="!mine.length" class="mt-3 text-sm text-slate-400">None yet<template v-if="!signedIn"> (sign in to keep them)</template>.</p>
                <ul class="mt-3 space-y-1 text-sm">
                    <li v-for="m in mine" :key="m.uuid">
                        <Link :href="route('siege.show', m.uuid)" class="text-amber-300 hover:underline">{{ m.champion }}</Link>
                        <span class="text-slate-300">
                            · {{ m.endless ? 'endless, ' : ''
                            }}{{ m.finished ? (m.won ? 'held them all' : `held ${m.held} waves`) : `wave ${m.held + 1}, still going` }}</span
                        >
                    </li>
                </ul>
            </section>
            <section>
                <h2 class="text-lg font-semibold uppercase tracking-wide">Longest held</h2>
                <p v-if="!best.length" class="mt-3 text-sm text-slate-400">Nobody has finished a siege yet.</p>
                <ol class="mt-3 space-y-1 text-sm" data-testid="siege-best">
                    <li v-for="(b, i) in best" :key="i" class="flex justify-between gap-2">
                        <span class="truncate"
                            >{{ i + 1 }}. {{ b.name }} <span class="text-slate-400">({{ b.champion }})</span></span
                        >
                        <span class="text-amber-200">{{ b.won ? 'all' : b.held }} waves</span>
                    </li>
                </ol>
                <h2 class="mt-6 text-lg font-semibold uppercase tracking-wide">Longest endless</h2>
                <p v-if="!best_endless.length" class="mt-3 text-sm text-slate-400">No endless siege has fallen yet.</p>
                <ol class="mt-3 space-y-1 text-sm" data-testid="siege-best-endless">
                    <li v-for="(b, i) in best_endless" :key="i" class="flex justify-between gap-2">
                        <span class="truncate"
                            >{{ i + 1 }}. {{ b.name }} <span class="text-slate-400">({{ b.champion }})</span></span
                        >
                        <span class="text-amber-200">{{ b.held }} waves</span>
                    </li>
                </ol>
            </section>
        </div>
    </div>
</template>
