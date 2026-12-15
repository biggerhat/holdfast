<script setup lang="ts">
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import { starText, TIER_BORDER, TIER_TEXT } from '@/lib/gauntlet';
import type { PickInfo, RunState, UnitInfo } from '@/types/gauntlet';
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
const props = defineProps<{
    run: RunState;
    uuid: string;
    units: Record<string, UnitInfo>;
    team: { title: string; pick?: PickInfo }[];
    table?: boolean;
    rematch?: 'new' | 'join' | null;
}>();
defineEmits<{ watchAgain: []; stats: [] }>();
const name = (id: string) => props.units[id]?.name ?? id;
const finalBoard = computed(() => Object.values(props.run.board));
/** The same team, a fresh run. */
const again = () =>
    props.run.picks && router.post(route('gauntlet.runs.start'), { ...props.run.picks, difficulty: props.run.difficulty ?? undefined });
/** The finished run as data (`RunReport`), for asking why it went the way it did: copied, or opened where copying is not allowed. */
const reportUrl = computed(() => route('gauntlet.runs.report', props.uuid));
const copied = ref(false);
async function copyReport() {
    try {
        await navigator.clipboard.writeText(reportUrl.value);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2500);
    } catch {
        window.open(reportUrl.value, '_blank', 'noopener');
    }
}
</script>

<template>
    <div
        class="rounded-lg border p-4"
        :class="run.status === 'won' ? 'border-emerald-400/60 bg-emerald-400/10' : 'border-rose-400/60 bg-rose-400/10'"
        data-testid="run-over"
    >
        <h2 class="text-2xl font-bold">
            {{ run.status === 'won' ? (table ? 'You won the table' : 'The Gauntlet is yours') : table ? 'You are out' : 'Your run is over' }}
        </h2>
        <p v-if="run.placement" class="mt-1 text-lg font-bold text-amber-300" data-testid="placement">
            {{ ['', '1st', '2nd', '3rd', '4th', '5th', '6th', '7th', '8th'][run.placement] }} of 8
        </p>
        <p class="mt-1 text-slate-200">
            {{ run.status === 'won' ? `You lasted all ${run.maxRounds} rounds with ${run.hp} health left.` : `You fell in round ${run.round}.` }}
        </p>
        <p v-if="team.length" class="mt-2 text-sm text-slate-300" data-testid="over-team">
            Your team: {{ team.map((t) => t.pick?.name).join(' · ') }}
        </p>
        <ul v-if="finalBoard.length" class="mt-2 flex flex-wrap gap-2" aria-label="Your last board">
            <li
                v-for="(h, i) in finalBoard"
                :key="i"
                class="flex items-center gap-1 rounded-sm border bg-slate-900/70 px-2 py-0.5 text-xs"
                :class="TIER_BORDER[units[h.unit].tier]"
            >
                <UnitIcon :id="h.unit" :size="16" :class="TIER_TEXT[units[h.unit].tier]" />{{ name(h.unit) }}
                <span class="text-amber-300">{{ starText(h.star) }}</span>
            </li>
        </ul>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <Link
                v-if="table"
                :href="route('gauntlet.tables.index')"
                class="rounded-sm bg-fuchsia-400 px-4 py-1.5 font-bold uppercase text-slate-950 hover:bg-fuchsia-300"
                data-testid="new-table"
            >
                Tables
            </Link>
            <button
                v-if="table && rematch"
                type="button"
                class="rounded-sm border border-fuchsia-400 px-4 py-1.5 text-sm font-bold uppercase text-fuchsia-200 hover:bg-fuchsia-400/10"
                data-testid="rematch"
                @click="router.post(route('gauntlet.tables.rematch', uuid))"
            >
                {{ rematch === 'join' ? 'Join the rematch' : 'Rematch' }}
            </button>
            <Link
                v-if="!table"
                :href="route('gauntlet.index')"
                class="rounded-sm bg-fuchsia-400 px-4 py-1.5 font-bold uppercase text-slate-950 hover:bg-fuchsia-300"
                data-testid="new-run"
            >
                New run
            </Link>
            <button
                v-if="run.picks && !table"
                type="button"
                class="rounded-sm border border-slate-600 px-4 py-1.5 text-sm uppercase hover:bg-slate-800"
                data-testid="same-team"
                @click="again"
            >
                Same team again
            </button>
            <button
                v-if="run.history.length"
                type="button"
                class="rounded-sm border border-slate-600 px-4 py-1.5 text-sm uppercase hover:bg-slate-800"
                @click="$emit('watchAgain')"
            >
                Watch the last fight
            </button>
            <button
                v-if="run.history.length"
                type="button"
                class="rounded-sm border border-slate-600 px-4 py-1.5 text-sm uppercase hover:bg-slate-800"
                data-testid="over-stats"
                @click="$emit('stats')"
            >
                Unit stats
            </button>
            <button
                v-if="!table"
                type="button"
                class="rounded-sm border border-slate-600 px-4 py-1.5 text-sm uppercase hover:bg-slate-800"
                data-testid="copy-report"
                :data-report="reportUrl"
                @click="copyReport"
            >
                {{ copied ? 'Link copied' : 'Copy run report' }}
            </button>
            <Link v-if="!table" :href="route('gauntlet.leaderboard')" class="text-sm text-slate-300 underline hover:text-fuchsia-300">Best runs</Link>
        </div>
        <p class="sr-only" aria-live="polite">{{ copied ? 'Run report link copied' : '' }}</p>
    </div>
</template>
