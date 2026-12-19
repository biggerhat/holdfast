<script setup lang="ts">
import Pager from '@/components/admin/Pager.vue';
import Pill from '@/components/admin/Pill.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import { ago } from '@/lib/admin';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

defineOptions({ layout: AdminLayout });
const props = defineProps<{
    games: {
        items: {
            uuid: string;
            type: string;
            type_name: string;
            mode: string;
            status: string;
            version: number;
            players: { name: string; bot: boolean; user_id: number | null }[];
            updated_at: string;
        }[];
        page: number;
        last_page: number;
        total: number;
    };
    filters: { type: string; status: string; q: string; stuck: boolean };
    types: Record<string, string>;
    stuck_hours: number;
}>();
const f = reactive({ ...props.filters });
const apply = () =>
    router.get(
        route('admin.games'),
        { type: f.type || undefined, status: f.status || undefined, q: f.q || undefined, stuck: f.stuck ? 1 : undefined },
        { preserveState: true },
    );
const TONE: Record<string, string> = { active: 'ok', lobby: 'info', drafting: 'info', deploying: 'info', finished: 'info' };
const input = 'mt-1 block rounded-sm border border-slate-600 bg-slate-950 px-2 py-1.5 text-slate-100';
</script>

<template>
    <Head title="Games · Admin" />
    <PageMeta description="Administration: games." />
    <h1 class="text-2xl font-bold text-slate-100">Games</h1>

    <form class="mt-4 flex flex-wrap items-end gap-3" data-testid="game-filters" @submit.prevent="apply">
        <label class="text-sm text-slate-200"
            >Game
            <select v-model="f.type" :class="input" @change="apply">
                <option value="">All</option>
                <option v-for="(name, id) in types" :key="id" :value="id">{{ name }}</option>
            </select>
        </label>
        <label class="text-sm text-slate-200"
            >Status
            <select v-model="f.status" :class="input" @change="apply">
                <option value="">Any</option>
                <option v-for="s in ['lobby', 'drafting', 'deploying', 'active', 'finished']" :key="s" :value="s">{{ s }}</option>
            </select>
        </label>
        <label class="text-sm text-slate-200"
            >Player or game id
            <input v-model="f.q" type="search" maxlength="60" placeholder="Ada" :class="input" data-testid="game-search" />
        </label>
        <label class="flex min-h-9 items-center gap-2 text-sm text-slate-200">
            <input v-model="f.stuck" type="checkbox" @change="apply" /> Stuck ({{ stuck_hours }}+ h idle)
        </label>
        <button class="min-h-9 rounded-sm border border-cyan-400 bg-cyan-400/15 px-4 text-sm font-semibold text-cyan-100">Search</button>
    </form>

    <div class="mt-4 overflow-x-auto rounded-sm border border-slate-800">
        <table class="w-full text-left text-sm" data-testid="games">
            <thead class="bg-slate-900 text-slate-300">
                <tr>
                    <th scope="col" class="px-3 py-2">Game</th>
                    <th scope="col" class="px-3 py-2">Status</th>
                    <th scope="col" class="px-3 py-2">Players</th>
                    <th scope="col" class="px-3 py-2">Last move</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="g in games.items" :key="g.uuid" class="border-t border-slate-800 align-top">
                    <th scope="row" class="px-3 py-2">
                        <Link :href="route('admin.games.show', g.uuid)" class="font-semibold text-cyan-200 hover:underline">{{ g.type_name }}</Link>
                        <span v-if="g.mode && g.mode !== 'standard'" class="ml-1 text-xs text-slate-300">{{ g.mode }}</span>
                        <span class="block font-mono text-xs font-normal text-slate-300">{{ g.uuid.slice(0, 8) }}</span>
                    </th>
                    <td class="px-3 py-2">
                        <Pill :tone="TONE[g.status]">{{ g.status }}</Pill>
                    </td>
                    <td class="px-3 py-2 text-slate-200">
                        <template v-for="(p, i) in g.players" :key="i"
                            ><template v-if="i">, </template><span :class="{ 'italic text-slate-300': p.bot }">{{ p.name }}</span></template
                        >
                        <span v-if="!g.players.length" class="text-slate-300">nobody</span>
                    </td>
                    <td class="px-3 py-2 text-slate-200">{{ ago(g.updated_at) }}</td>
                </tr>
                <tr v-if="!games.items.length">
                    <td colspan="4" class="px-3 py-4 text-slate-300">No games match.</td>
                </tr>
            </tbody>
        </table>
    </div>
    <Pager :page="games.page" :last-page="games.last_page" :total="games.total" noun="games" />
</template>
