<script setup lang="ts">
import PickTeam from '@/components/gauntlet/PickTeam.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { DIFFICULTY_LABEL, DIFFICULTY_SHORT } from '@/lib/gauntlet';
import type { SharedData } from '@/types';
import type { Difficulty } from '@/types/gauntlet';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

interface Pick {
    id: string;
    name: string;
    text: string;
}
const props = defineProps<{
    picks: { commanders: Pick[]; coaches: Pick[]; sponsors: Pick[] };
    /** shop timers on offer, in seconds (0 is none) */
    timers: number[];
    difficulties: Difficulty[];
    max: number;
    mine: { uuid: string; status: string; place: number | null; when: string | null }[];
}>();
const page = usePage<SharedData>();
const signedIn = computed(() => !!page.props.auth?.user);
const errors = computed(() => page.props.errors as Record<string, string>);
const random = (list: Pick[]) => list[Math.floor(Math.random() * list.length)].id;
const chosen = reactive({ commander: random(props.picks.commanders), coach: random(props.picks.coaches), sponsor: random(props.picks.sponsors) });
const name = ref('');
const shopSeconds = ref(180);
const difficulty = ref<Difficulty>('normal');
const timerLabel = (s: number) => (s === 0 ? 'No limit: wait for everyone' : s < 120 ? `${s} seconds` : `${s / 60} minutes`);
const open = () =>
    router.post(route('gauntlet.tables.store'), {
        ...chosen,
        name: name.value || undefined,
        shop_seconds: shopSeconds.value,
        difficulty: difficulty.value,
    });
</script>

<template>
    <Head title="Gauntlet tables" />
    <PageMeta
        description="Play Gauntlet with friends: open a table, share the link, and start it when you are ready. Made-up players fill the rest of the eight."
    />
    <SiteLayout>
        <div class="mx-auto max-w-4xl space-y-8 px-4 py-10">
            <header>
                <p class="text-sm uppercase tracking-[0.3em] text-fuchsia-300">Gauntlet with friends</p>
                <h1 class="mt-1 text-4xl font-bold uppercase tracking-wider">Tables</h1>
                <p class="mt-3 max-w-2xl text-lg text-slate-300">
                    Open a table and share its link. Everyone who joins plays the same rounds from one shared pool of units, and you meet each other
                    on the board. Start whenever you like: made-up players fill the rest of the {{ max }} seats.
                    <Link :href="route('gauntlet.index')" class="text-fuchsia-300 underline">Solo runs</Link>
                    ·
                    <Link :href="route('gauntlet.rules')" class="text-fuchsia-300 underline">How it works</Link>
                </p>
            </header>

            <section v-if="mine.length" aria-labelledby="mine-title" data-testid="my-tables">
                <h2 id="mine-title" class="text-sm font-bold uppercase tracking-wider text-slate-300">Your tables</h2>
                <ul class="mt-2 space-y-1 text-sm">
                    <li v-for="t in mine" :key="t.uuid">
                        <Link :href="route('gauntlet.tables.show', t.uuid)" class="text-fuchsia-300 underline">
                            {{
                                t.status === 'lobby'
                                    ? 'Waiting to start'
                                    : t.status === 'active'
                                      ? 'Playing'
                                      : t.place
                                        ? `Finished ${t.place} of ${max}`
                                        : 'Finished'
                            }}
                        </Link>
                        <span v-if="t.when" class="text-slate-400"> · {{ t.when }}</span>
                    </li>
                </ul>
            </section>

            <section class="space-y-5" aria-label="Open a table">
                <h2 class="text-sm font-bold uppercase tracking-wider text-slate-300">Open a table</h2>
                <label class="block text-sm text-slate-300">
                    <span class="mb-1 block">Your name at the table{{ signedIn ? ' (your account name if you leave it empty)' : '' }}</span>
                    <input
                        v-model="name"
                        type="text"
                        maxlength="40"
                        placeholder="Ada"
                        class="w-full max-w-xs rounded-sm border border-slate-600 bg-slate-900 px-2 py-1.5"
                        data-testid="table-name"
                    />
                </label>
                <PickTeam v-model="chosen" :picks="picks" prefix="open" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm text-slate-300">
                        <span class="mb-1 block">Shop timer</span>
                        <select
                            v-model.number="shopSeconds"
                            class="w-full rounded-sm border border-slate-600 bg-slate-900 px-2 py-1.5"
                            data-testid="table-timer"
                        >
                            <option v-for="s in timers" :key="s" :value="s">{{ timerLabel(s) }}</option>
                        </select>
                        <span class="mt-1 block text-xs text-slate-400">
                            When it runs out, a bot finishes the shop of anyone who is not ready, and the round is fought.
                        </span>
                    </label>
                    <label class="block text-sm text-slate-300">
                        <span class="mb-1 block">The made-up players</span>
                        <select
                            v-model="difficulty"
                            class="w-full rounded-sm border border-slate-600 bg-slate-900 px-2 py-1.5"
                            data-testid="table-difficulty"
                        >
                            <option v-for="d in difficulties" :key="d" :value="d">
                                {{ DIFFICULTY_SHORT[d] }}: {{ DIFFICULTY_LABEL[d].split(': ')[1] }}
                            </option>
                        </select>
                    </label>
                </div>
                <p v-if="errors.commander || errors.shop_seconds" class="text-sm text-rose-300" role="alert">
                    {{ errors.commander ?? errors.shop_seconds }}
                </p>
                <button
                    type="button"
                    class="rounded-sm bg-fuchsia-400 px-6 py-2 font-bold uppercase tracking-wide text-slate-950 hover:bg-fuchsia-300"
                    data-testid="open-table"
                    @click="open"
                >
                    Open a table
                </button>
            </section>
        </div>
    </SiteLayout>
</template>
