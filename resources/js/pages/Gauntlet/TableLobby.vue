<script setup lang="ts">
import PickTeam from '@/components/gauntlet/PickTeam.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { useGameSync } from '@/composables/useGameSync';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

interface Pick {
    id: string;
    name: string;
    text: string;
}
const props = defineProps<{
    uuid: string;
    version: number;
    picks: { commanders: Pick[]; coaches: Pick[]; sponsors: Pick[] };
    lobby: {
        status: string;
        /** your seat number, or null if you have not joined */
        you: number | null;
        host: boolean;
        full: boolean;
        max: number;
        bots: number;
        shopSeconds: number;
        difficulty: string;
        seats: {
            number: number;
            name: string;
            you: boolean;
            commander: string;
            coach: string;
            sponsor: string;
            picks: { commander: string; coach: string; sponsor: string } | null;
        }[];
    };
}>();
// people joining and leaving show up as they happen
useGameSync(props.uuid, () => props.version, ['lobby', 'version']);

const page = usePage();
const error = computed(() => (page.props.errors as Record<string, string>)?.table ?? null);
const mine = computed(() => props.lobby.seats.find((s) => s.you) ?? null);
const random = (list: Pick[]) => list[Math.floor(Math.random() * list.length)].id;
const chosen = reactive({
    commander: mine.value?.picks?.commander ?? random(props.picks.commanders),
    coach: mine.value?.picks?.coach ?? random(props.picks.coaches),
    sponsor: mine.value?.picks?.sponsor ?? random(props.picks.sponsors),
});
const name = ref('');
const url = computed(() => (typeof window === 'undefined' ? '' : window.location.href.split('?')[0]));
const copied = ref(false);
async function copy() {
    await navigator.clipboard?.writeText(url.value);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}
const timer = computed(() =>
    props.lobby.shopSeconds === 0
        ? 'no shop timer'
        : `${props.lobby.shopSeconds / 60 >= 2 ? props.lobby.shopSeconds / 60 + ' minute' : props.lobby.shopSeconds + ' second'} shop timer`,
);
const join = () => router.post(route('gauntlet.tables.join', props.uuid), { ...chosen, name: name.value || undefined });
const save = () => router.patch(route('gauntlet.tables.picks', props.uuid), { ...chosen }, { preserveScroll: true });
const leave = (seat?: number) => router.post(route('gauntlet.tables.leave', props.uuid), seat ? { seat } : {});
const start = () => router.post(route('gauntlet.tables.start', props.uuid));
</script>

<template>
    <Head title="Gauntlet table" />
    <SiteLayout>
        <div class="mx-auto max-w-3xl space-y-6 px-4 py-10">
            <header>
                <p class="text-sm uppercase tracking-[0.3em] text-fuchsia-300">Gauntlet table</p>
                <h1 class="mt-1 text-3xl font-bold uppercase tracking-wider">Waiting for players</h1>
                <p class="mt-2 text-slate-300">
                    {{ lobby.seats.length }} of {{ lobby.max }} seats taken; {{ lobby.bots }} will be made-up players. {{ timer }},
                    {{ lobby.difficulty }}
                    table.
                </p>
            </header>

            <section class="rounded-lg border border-fuchsia-400/40 bg-fuchsia-950/20 p-3" aria-label="Invite people">
                <p class="text-sm text-slate-300">Share this link; anyone who opens it can join until the table starts.</p>
                <div class="mt-2 flex flex-wrap items-center gap-2">
                    <input
                        :value="url"
                        readonly
                        aria-label="Link to this table"
                        class="min-w-0 flex-1 rounded-sm border border-slate-600 bg-slate-900 px-2 py-1.5 text-sm"
                        data-testid="table-link"
                        @focus="($event.target as HTMLInputElement).select()"
                    />
                    <button
                        type="button"
                        class="min-h-9 rounded-sm border border-fuchsia-400 px-3 text-sm font-bold uppercase text-fuchsia-200 hover:bg-fuchsia-400/10"
                        data-testid="copy-link"
                        @click="copy"
                    >
                        {{ copied ? 'Copied' : 'Copy link' }}
                    </button>
                </div>
            </section>

            <section aria-label="Who is at the table">
                <ol class="grid gap-1.5" data-testid="seats">
                    <li
                        v-for="n in lobby.max"
                        :key="n"
                        class="flex items-center gap-3 rounded-sm border px-3 py-2 text-sm"
                        :class="lobby.seats[n - 1]?.you ? 'border-fuchsia-400/70 bg-fuchsia-400/10' : 'border-slate-700'"
                        :data-seat="n"
                    >
                        <span class="hud-num w-5 text-xs text-slate-400">{{ n }}</span>
                        <template v-if="lobby.seats[n - 1]">
                            <span class="min-w-0 flex-1">
                                <span class="font-bold text-slate-100">{{ lobby.seats[n - 1].name }}</span>
                                <span v-if="n === 1" class="ml-1 text-xs text-fuchsia-300">host</span>
                                <span v-if="lobby.seats[n - 1].you" class="ml-1 text-xs text-slate-300">(you)</span>
                                <span class="block truncate text-xs text-slate-300">
                                    {{ lobby.seats[n - 1].commander }} · {{ lobby.seats[n - 1].coach }} · {{ lobby.seats[n - 1].sponsor }}
                                </span>
                            </span>
                            <button
                                v-if="lobby.host && n !== 1"
                                type="button"
                                class="min-h-8 rounded-sm border border-slate-600 px-2 text-xs uppercase text-slate-300 hover:bg-slate-800"
                                :data-testid="`remove-${n}`"
                                @click="leave(n)"
                            >
                                Remove
                            </button>
                        </template>
                        <span v-else class="text-slate-400">A made-up player takes this seat</span>
                    </li>
                </ol>
            </section>

            <p v-if="error" class="text-sm text-rose-300" role="alert">{{ error }}</p>

            <section v-if="lobby.you === null" class="space-y-4" aria-label="Join this table">
                <template v-if="lobby.full">
                    <p class="text-slate-200" data-testid="table-full">This table is full.</p>
                </template>
                <template v-else>
                    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-300">Join</h2>
                    <label class="block text-sm text-slate-300">
                        <span class="mb-1 block">Your name at the table</span>
                        <input
                            v-model="name"
                            type="text"
                            maxlength="40"
                            placeholder="Bo"
                            class="w-full max-w-xs rounded-sm border border-slate-600 bg-slate-900 px-2 py-1.5"
                            data-testid="join-name"
                        />
                    </label>
                    <PickTeam v-model="chosen" :picks="picks" prefix="join" />
                    <button
                        type="button"
                        class="rounded-sm bg-fuchsia-400 px-6 py-2 font-bold uppercase tracking-wide text-slate-950 hover:bg-fuchsia-300"
                        data-testid="join-table"
                        @click="join"
                    >
                        Join the table
                    </button>
                </template>
            </section>

            <section v-else class="space-y-4" aria-label="Your team and the start">
                <details class="rounded-sm border border-slate-700 p-3">
                    <summary class="cursor-pointer text-sm font-bold uppercase tracking-wider text-slate-300">Change your team</summary>
                    <div class="mt-3 space-y-4">
                        <PickTeam v-model="chosen" :picks="picks" prefix="mine" />
                        <button
                            type="button"
                            class="rounded-sm border border-fuchsia-400 px-4 py-2 text-sm font-bold uppercase text-fuchsia-200 hover:bg-fuchsia-400/10"
                            data-testid="save-picks"
                            @click="save"
                        >
                            Save
                        </button>
                    </div>
                </details>
                <div class="flex flex-wrap items-center gap-3">
                    <button
                        v-if="lobby.host"
                        type="button"
                        class="rounded-sm bg-fuchsia-400 px-6 py-2 font-bold uppercase tracking-wide text-slate-950 hover:bg-fuchsia-300"
                        data-testid="start-table"
                        @click="start"
                    >
                        Start with {{ lobby.seats.length }} {{ lobby.seats.length === 1 ? 'player' : 'players' }}
                    </button>
                    <p v-else class="text-sm text-slate-300" data-testid="waiting-host">The host starts the table when everyone is here.</p>
                    <button
                        v-if="!lobby.host"
                        type="button"
                        class="min-h-9 rounded-sm border border-slate-600 px-3 text-sm uppercase text-slate-300 hover:bg-slate-800"
                        data-testid="leave-table"
                        @click="leave()"
                    >
                        Leave
                    </button>
                </div>
                <p v-if="lobby.host" class="text-xs text-slate-400">
                    {{ lobby.bots }} made-up {{ lobby.bots === 1 ? 'player fills' : 'players fill' }} the rest.
                </p>
            </section>
            <p class="text-sm">
                <Link :href="route('gauntlet.tables.index')" class="text-slate-300 underline hover:text-fuchsia-300">All tables</Link>
            </p>
        </div>
    </SiteLayout>
</template>
