<script setup lang="ts">
import StandingsTable from '@/components/gauntlet/StandingsTable.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { useGameSync } from '@/composables/useGameSync';
import type { Standing } from '@/types/gauntlet';
import { Head, Link } from '@inertiajs/vue3';
import { useNow } from '@vueuse/core';
import { computed } from 'vue';

/** A Gauntlet table seen by someone with no seat: the standings and how the round went, nothing of anyone's shop or board. */
const props = defineProps<{
    uuid: string;
    version: number;
    deadline: string | null;
    watch: {
        round: number;
        over: boolean;
        maxRounds: number;
        maxHp: number;
        standings: Standing[];
        playersLeft: number;
        people: { id: number; name: string; doing: Standing['doing'] }[];
        recent: { a: string; b: string; winner: 'a' | 'b' | 'draw'; damage: number }[];
    };
}>();
useGameSync(props.uuid, () => props.version, ['watch', 'deadline', 'version']);

const now = useNow({ interval: 1000 });
const left = computed(() => (props.deadline ? Math.max(0, Math.round((new Date(props.deadline).getTime() - now.value.getTime()) / 1000)) : null));
const clock = computed(() => (left.value === null ? '' : `${Math.floor(left.value / 60)}:${String(left.value % 60).padStart(2, '0')}`));
const winner = computed(() => (props.watch.over ? props.watch.standings[0] : null));
</script>

<template>
    <Head title="Watching a Gauntlet table" />
    <SiteLayout>
        <div class="mx-auto max-w-3xl space-y-5 px-4 py-10">
            <header>
                <p class="text-sm uppercase tracking-[0.3em] text-fuchsia-300">Gauntlet table</p>
                <h1 class="mt-1 text-3xl font-bold uppercase tracking-wider">Watching</h1>
                <p class="mt-2 text-slate-300" data-testid="watch-status">
                    <template v-if="watch.over"
                        >The table is over<template v-if="winner">: {{ winner.name }} won</template>.</template
                    >
                    <template v-else>
                        Round {{ watch.round }} of {{ watch.maxRounds }} · {{ watch.playersLeft }} still in<template v-if="clock">
                            · shop closes in <span class="hud-num text-amber-300" data-testid="watch-clock">{{ clock }}</span></template
                        >.
                    </template>
                </p>
                <p class="mt-1 text-sm text-slate-400">You are only watching: shops and boards stay private to the people playing.</p>
            </header>

            <section aria-label="Standings">
                <StandingsTable :standings="watch.standings" :max-hp="watch.maxHp" :round="watch.round" />
            </section>

            <section v-if="watch.recent.length" aria-label="The last round">
                <h2 class="text-sm font-bold uppercase tracking-wider text-slate-300">The last round</h2>
                <ul class="mt-1 space-y-0.5 text-sm text-slate-300" data-testid="watch-recent">
                    <li v-for="(r, i) in watch.recent" :key="i">
                        {{ r.winner === 'a' ? r.a : r.winner === 'b' ? r.b : 'Draw' }} beat {{ r.winner === 'a' ? r.b : r.a }}
                    </li>
                </ul>
            </section>
            <p class="text-sm">
                <Link :href="route('gauntlet.tables.index')" class="text-slate-300 underline hover:text-fuchsia-300"
                    >Play at a table of your own</Link
                >
            </p>
        </div>
    </SiteLayout>
</template>
