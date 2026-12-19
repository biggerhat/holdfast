<script setup lang="ts">
import Bars from '@/components/admin/Bars.vue';
import Pill from '@/components/admin/Pill.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({ layout: AdminLayout });
const props = defineProps<{
    online: { users: number; guests: number };
    users: { total: number; last_day: number; last_week: number; admins: number; suspended: number };
    types: { type: string; name: string; lobby: number; active: number; finished_day: number; started_day: number; total: number }[];
    series: { date: string; signups: number; started: number; finished: number }[];
    attention: { stuck: number; failed_jobs: number };
    problems: { id: string; label: string; status: string; detail: string }[];
    live: { rooms: number; connections: number; arena_rooms: number; delve_rooms: number; tick_p99_ms: number; budget_ms: number } | null;
    stuck_hours: number;
}>();
const labels = computed(() => props.series.map((d) => d.date.slice(5)));
const activeNow = computed(() => props.types.reduce((n, t) => n + t.active, 0));
const calm = computed(() => props.problems.length === 0 && props.attention.stuck === 0 && props.attention.failed_jobs === 0);
</script>

<template>
    <Head title="Admin" />
    <PageMeta description="Administration." />
    <h1 class="text-2xl font-bold text-slate-100">Overview</h1>

    <section class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-label="Right now">
        <div class="rounded-sm border border-slate-800 bg-slate-900/60 p-3" data-testid="stat-online">
            <p class="text-sm text-slate-300">Online (last 5 min)</p>
            <p class="text-3xl font-bold text-slate-50">{{ online.users + online.guests }}</p>
            <p class="text-xs text-slate-300">{{ online.users }} signed in · {{ online.guests }} guests</p>
        </div>
        <div class="rounded-sm border border-slate-800 bg-slate-900/60 p-3">
            <p class="text-sm text-slate-300">Games in progress</p>
            <p class="text-3xl font-bold text-slate-50">{{ activeNow }}</p>
            <Link :href="route('admin.games', { status: 'active' })" class="text-xs text-cyan-300 hover:underline">See them</Link>
        </div>
        <div class="rounded-sm border border-slate-800 bg-slate-900/60 p-3">
            <p class="text-sm text-slate-300">Accounts</p>
            <p class="text-3xl font-bold text-slate-50">{{ users.total }}</p>
            <p class="text-xs text-slate-300">+{{ users.last_day }} today · +{{ users.last_week }} this week</p>
        </div>
        <div class="rounded-sm border border-slate-800 bg-slate-900/60 p-3" data-testid="stat-live">
            <p class="text-sm text-slate-300">Live game server</p>
            <template v-if="live">
                <p class="text-3xl font-bold text-slate-50">{{ live.connections }}</p>
                <p class="text-xs text-slate-300">{{ live.rooms }} rooms · tick p99 {{ live.tick_p99_ms }} of {{ live.budget_ms }} ms</p>
            </template>
            <template v-else>
                <p class="text-xl font-bold text-slate-200">not reporting</p>
                <Link :href="route('admin.system')" class="text-xs text-cyan-300 hover:underline">System</Link>
            </template>
        </div>
    </section>

    <section class="mt-6" aria-labelledby="attention">
        <h2 id="attention" class="text-sm font-bold uppercase tracking-wider text-slate-300">Needs attention</h2>
        <p v-if="calm" class="mt-2 text-slate-200" data-testid="all-clear">Nothing needs attention.</p>
        <ul v-else class="mt-2 space-y-2" data-testid="attention">
            <li
                v-for="p in problems"
                :key="p.id"
                class="flex flex-wrap items-center gap-2 rounded-sm border border-slate-800 bg-slate-900/60 px-3 py-2 text-sm"
            >
                <Pill :tone="p.status">{{ p.status }}</Pill>
                <span class="font-semibold text-slate-100">{{ p.label }}</span>
                <span class="text-slate-300">{{ p.detail }}</span>
                <Link :href="route('admin.system')" class="ml-auto text-cyan-300 hover:underline">System</Link>
            </li>
            <li v-if="attention.stuck" class="flex flex-wrap items-center gap-2 rounded-sm border border-slate-800 bg-slate-900/60 px-3 py-2 text-sm">
                <Pill tone="warn">stuck</Pill>
                <span class="text-slate-100">{{ attention.stuck }} game(s) untouched for {{ stuck_hours }}+ hours, or past their clock</span>
                <Link :href="route('admin.games', { stuck: 1 })" class="ml-auto text-cyan-300 hover:underline">Review</Link>
            </li>
            <li
                v-if="attention.failed_jobs"
                class="flex flex-wrap items-center gap-2 rounded-sm border border-slate-800 bg-slate-900/60 px-3 py-2 text-sm"
            >
                <Pill tone="warn">queue</Pill>
                <span class="text-slate-100">{{ attention.failed_jobs }} failed job(s)</span>
                <Link :href="route('admin.system')" class="ml-auto text-cyan-300 hover:underline">Review</Link>
            </li>
        </ul>
    </section>

    <section class="mt-6" aria-labelledby="by-game">
        <h2 id="by-game" class="text-sm font-bold uppercase tracking-wider text-slate-300">The games</h2>
        <div class="mt-2 overflow-x-auto rounded-sm border border-slate-800">
            <table class="w-full text-left text-sm" data-testid="types">
                <thead class="bg-slate-900 text-slate-300">
                    <tr>
                        <th scope="col" class="px-3 py-2">Game</th>
                        <th scope="col" class="px-3 py-2 text-right">In lobby</th>
                        <th scope="col" class="px-3 py-2 text-right">Playing</th>
                        <th scope="col" class="px-3 py-2 text-right">Started, 24 h</th>
                        <th scope="col" class="px-3 py-2 text-right">Finished, 24 h</th>
                        <th scope="col" class="px-3 py-2 text-right">All time</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="t in types" :key="t.type" class="border-t border-slate-800">
                        <th scope="row" class="px-3 py-2 font-semibold text-slate-100">
                            <Link :href="route('admin.games', { type: t.type })" class="hover:underline">{{ t.name }}</Link>
                        </th>
                        <td class="px-3 py-2 text-right text-slate-200">{{ t.lobby }}</td>
                        <td class="px-3 py-2 text-right text-slate-100" :class="{ 'font-bold': t.active }">{{ t.active }}</td>
                        <td class="px-3 py-2 text-right text-slate-200">{{ t.started_day }}</td>
                        <td class="px-3 py-2 text-right text-slate-200">{{ t.finished_day }}</td>
                        <td class="px-3 py-2 text-right text-slate-200">{{ t.total }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="mt-6 grid gap-3 md:grid-cols-3" aria-label="The last two weeks">
        <Bars title="New accounts" :values="series.map((d) => d.signups)" :labels="labels" colour="#34d399" />
        <Bars title="Games started" :values="series.map((d) => d.started)" :labels="labels" colour="#22d3ee" />
        <Bars title="Games finished" :values="series.map((d) => d.finished)" :labels="labels" colour="#fbbf24" />
    </section>
</template>
