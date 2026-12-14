<script setup lang="ts">
import ChampionEmblem from '@/components/game/ChampionEmblem.vue';
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import { gameByKey } from '@/lib/games';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { DIFFICULTY_LABEL, DIFFICULTY_SHORT, TIER_TEXT } from '@/lib/gauntlet';
import { SEAT_COLOURS } from '@/types/game';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import type { Difficulty } from '@/types/gauntlet';
import type { SharedData } from '@/types';
import { computed, reactive, ref, watch } from 'vue';

interface Pick {
    id: string;
    name: string;
    text: string;
}
const props = defineProps<{
    last: string | null;
    picks: { commanders: Pick[]; coaches: Pick[]; sponsors: Pick[] };
    /** each Commander's unit ids, cheapest first */
    themeUnits: Record<string, string[]>;
    units: Record<string, { id: string; name: string; tier: number }>;
    /** the day's run: one team, modifier and table for everyone; `played` is the signed-in player's try at it */
    daily: {
        date: string;
        picks: { commander: string; coach: string; sponsor: string };
        modifier: { name: string; text: string };
        players: number;
        played: { uuid: string; finished: boolean; rounds: number | null; won: boolean | null } | null;
    };
}>();
const page = usePage<SharedData>();
const signedIn = computed(() => !!page.props.auth?.user);
const dailyDate = computed(() =>
    new Date(`${props.daily.date}T12:00:00Z`).toLocaleDateString(undefined, { month: 'long', day: 'numeric', timeZone: 'UTC' }),
);
const playDaily = () => router.post(route('gauntlet.daily'));

const random = (list: Pick[]) => list[Math.floor(Math.random() * list.length)].id;
const turnHours = ref(0);
// the table's strength, remembered between runs on this device
const saved = typeof localStorage === 'undefined' ? null : localStorage.getItem('gauntlet-difficulty');
const difficulty = ref<Difficulty>(saved === 'easy' || saved === 'hard' ? saved : 'normal');
watch(difficulty, (d) => localStorage.setItem('gauntlet-difficulty', d));
const chosen = reactive({ commander: random(props.picks.commanders), coach: random(props.picks.coaches), sponsor: random(props.picks.sponsors) });
const groups = computed(() => [
    {
        key: 'commander' as const,
        title: 'Commander',
        note: 'Its theme turns up twice as often in your shop, and you start with its cheapest unit.',
        list: props.picks.commanders,
    },
    { key: 'coach' as const, title: 'Coach', note: 'How you make decisions.', list: props.picks.coaches },
    { key: 'sponsor' as const, title: 'Sponsor', note: 'How your money works.', list: props.picks.sponsors },
]);
const shuffle = () => {
    chosen.commander = random(props.picks.commanders);
    chosen.coach = random(props.picks.coaches);
    chosen.sponsor = random(props.picks.sponsors);
};
const nameOf = (kind: 'commanders' | 'coaches' | 'sponsors', id: string) => props.picks[kind].find((p) => p.id === id)?.name ?? id;
const start = () => router.post(route('gauntlet.runs.start'), { ...chosen, turn_hours: turnHours.value, difficulty: difficulty.value });
</script>

<template>
    <Head title="Gauntlet" />
    <PageMeta :description="gameByKey('gauntlet')!.tagline + ' An auto-battler set on Moor, solo or at a table with friends.'" />
    <SiteLayout>
        <div class="mx-auto max-w-4xl space-y-8 px-4 py-10 pb-44 sm:pb-28">
            <header>
                <p class="text-sm uppercase tracking-[0.3em] text-fuchsia-300">Solo auto-battler</p>
                <h1 class="mt-1 text-4xl font-bold uppercase tracking-wider">Gauntlet</h1>
                <p class="mt-3 max-w-2xl text-lg text-slate-300">
                    Buy and merge units, set them on your half of the hex board and watch them fight on their own. Thirty rounds; lose a fight and you
                    lose health. It is the Galaxy Entertainment Network's Proving Grounds: Champions lead companies of their own people, and all of
                    Moor is watching.
                    <Link :href="route('gauntlet.rules')" class="text-fuchsia-300 underline">How it works</Link>
                    ·
                    <Link :href="route('gauntlet.units')" class="text-fuchsia-300 underline">Units and traits</Link>
                </p>
            </header>
            <div class="flex flex-wrap items-center gap-4">
                <Link
                    v-if="last"
                    :href="route('gauntlet.runs.show', last)"
                    class="rounded-sm border border-fuchsia-400 px-4 py-2 text-sm font-bold uppercase tracking-wide text-fuchsia-200 hover:bg-fuchsia-400/10"
                    data-testid="continue-run"
                >
                    Continue your last run
                </Link>
                <Link
                    :href="route('gauntlet.tables.index')"
                    class="rounded-sm border border-slate-600 px-4 py-2 text-sm font-bold uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                    data-testid="tables-link"
                >
                    Play with friends
                </Link>
                <Link
                    :href="route('gauntlet.leaderboard')"
                    class="text-sm text-slate-300 underline hover:text-fuchsia-300"
                    data-testid="leaderboard-link"
                    >Best runs</Link
                >
            </div>

            <section class="rounded-lg border border-fuchsia-400/60 bg-fuchsia-950/20 p-4" aria-labelledby="daily-title" data-testid="daily">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="daily-title" class="text-sm font-bold uppercase tracking-wider text-fuchsia-300">
                            Daily run <span class="font-normal normal-case tracking-normal text-slate-300">· {{ dailyDate }}</span>
                        </h2>
                        <p class="mt-1 text-slate-100">
                            <span class="font-bold">{{ nameOf('commanders', daily.picks.commander) }}</span> ·
                            {{ nameOf('coaches', daily.picks.coach) }} · {{ nameOf('sponsors', daily.picks.sponsor) }}
                        </p>
                        <p class="mt-1 text-sm text-slate-300">
                            <span class="font-bold text-fuchsia-200">{{ daily.modifier.name }}</span> · {{ daily.modifier.text }}
                        </p>
                        <p class="mt-1 text-xs text-slate-400">
                            Everyone plays the same team, shops and table today (Normal).
                            {{ signedIn ? 'You get one try.' : "Sign in to get a place on the day's board." }}
                            <Link
                                :href="route('gauntlet.leaderboard', { board: 'today' })"
                                class="underline hover:text-fuchsia-300"
                                data-testid="daily-board"
                                >Today's board<template v-if="daily.players"> ({{ daily.players }})</template></Link
                            >
                        </p>
                    </div>
                    <p v-if="daily.played?.finished" class="text-sm text-slate-200" data-testid="daily-done">
                        {{ daily.played.won ? 'Won' : `Fell in round ${daily.played.rounds}` }} today.
                        <Link :href="route('gauntlet.runs.show', daily.played.uuid)" class="underline hover:text-fuchsia-300">See it</Link>
                    </p>
                    <Link
                        v-else-if="daily.played"
                        :href="route('gauntlet.runs.show', daily.played.uuid)"
                        class="rounded-sm bg-fuchsia-400 px-4 py-2 text-sm font-bold uppercase tracking-wide text-slate-950 hover:bg-fuchsia-300"
                        data-testid="daily-continue"
                        >Continue today's run</Link
                    >
                    <button
                        v-else
                        type="button"
                        class="rounded-sm bg-fuchsia-400 px-4 py-2 text-sm font-bold uppercase tracking-wide text-slate-950 hover:bg-fuchsia-300"
                        data-testid="daily-start"
                        @click="playDaily"
                    >
                        Play today's run
                    </button>
                </div>
            </section>

            <section class="space-y-5" aria-label="Choose your team">
                <fieldset v-for="g in groups" :key="g.key" class="space-y-2">
                    <legend class="text-sm font-bold uppercase tracking-wider text-slate-300">
                        {{ g.title }} <span class="font-normal normal-case tracking-normal text-slate-400">· {{ g.note }}</span>
                    </legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label
                            v-for="(p, n) in g.list"
                            :key="p.id"
                            class="flex cursor-pointer gap-3 rounded-sm border px-3 py-2 text-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-fuchsia-300"
                            :class="chosen[g.key] === p.id ? 'border-fuchsia-400 bg-fuchsia-400/10' : 'border-slate-700 hover:bg-slate-900'"
                        >
                            <input v-model="chosen[g.key]" type="radio" class="sr-only" :name="g.key" :value="p.id" :data-pick="`${g.key}:${p.id}`" />
                            <ChampionPortrait
                                v-if="g.key !== 'sponsor'"
                                :id="p.id"
                                :colour="SEAT_COLOURS[n % SEAT_COLOURS.length]"
                                :size="56"
                                class="h-14 w-14 shrink-0 rounded-sm"
                            />
                            <ChampionEmblem v-else :id="p.id" colour="#475569" :size="56" class="shrink-0" />
                            <span class="min-w-0 flex-1">
                                <span class="font-bold text-slate-100">{{ p.name }}</span>
                                <span class="block text-slate-300">{{ p.text }}</span>
                                <span v-if="g.key === 'commander'" class="mt-1 flex flex-wrap gap-1.5" :aria-label="`${p.name}'s units`">
                                    <span
                                        v-for="u in themeUnits[p.id] ?? []"
                                        :key="u"
                                        class="inline-flex items-center gap-1 rounded-sm bg-slate-900 px-1.5 py-0.5 text-[11px]"
                                        :class="TIER_TEXT[units[u].tier]"
                                        ><UnitIcon :id="u" :size="14" />{{ units[u].name }}</span
                                    >
                                </span>
                            </span>
                        </label>
                    </div>
                </fieldset>
            </section>
        </div>

        <!-- the choice and the button stay in reach however long the list is -->
        <div class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-700 bg-slate-950/95 backdrop-blur" data-testid="start-bar">
            <div class="mx-auto grid max-w-4xl grid-cols-2 items-center gap-2 px-4 py-3 sm:flex sm:gap-3">
                <p class="hidden min-w-0 flex-1 truncate text-sm text-slate-300 sm:block" data-testid="team-summary">
                    <span class="text-slate-400">Your team:</span>
                    {{ nameOf('commanders', chosen.commander) }} · {{ nameOf('coaches', chosen.coach) }} · {{ nameOf('sponsors', chosen.sponsor) }}
                </p>
                <label class="flex min-w-0 items-center gap-2 text-sm text-slate-300">
                    <span class="shrink-0">Table</span>
                    <select
                        v-model="difficulty"
                        class="min-w-0 flex-1 rounded-sm border border-slate-600 bg-slate-900 px-2 py-1.5"
                        data-testid="difficulty"
                        :title="DIFFICULTY_LABEL[difficulty]"
                    >
                        <option v-for="(label, key) in DIFFICULTY_LABEL" :key="key" :value="key" :title="label">{{ DIFFICULTY_SHORT[key] }}</option>
                    </select>
                </label>
                <label class="flex min-w-0 items-center gap-2 text-sm text-slate-300">
                    <span class="shrink-0">Pace</span>
                    <select
                        v-model.number="turnHours"
                        class="min-w-0 flex-1 rounded-sm border border-slate-600 bg-slate-900 px-2 py-1.5"
                        data-testid="pace"
                    >
                        <option :value="0">Live</option>
                        <option :value="24">Daily</option>
                        <option :value="72">Relaxed</option>
                    </select>
                </label>
                <button
                    type="button"
                    class="whitespace-nowrap rounded-sm border border-slate-600 px-3 py-2 text-sm uppercase hover:bg-slate-800"
                    data-testid="shuffle"
                    @click="shuffle"
                >
                    Pick for me
                </button>
                <button
                    type="button"
                    class="whitespace-nowrap rounded-sm bg-fuchsia-400 px-6 py-2 font-bold uppercase tracking-wide text-slate-950 hover:bg-fuchsia-300"
                    data-testid="start-run"
                    @click="start"
                >
                    Start a run
                </button>
                <p class="col-span-2 text-xs text-slate-400 sm:hidden">{{ DIFFICULTY_LABEL[difficulty] }}</p>
            </div>
        </div>
    </SiteLayout>
</template>
