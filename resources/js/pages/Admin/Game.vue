<script setup lang="ts">
import ConfirmButton from '@/components/admin/ConfirmButton.vue';
import Pill from '@/components/admin/Pill.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { ago, stamp } from '@/lib/admin';
import { Head, Link, router } from '@inertiajs/vue3';

defineOptions({ layout: AdminLayout });
const props = defineProps<{
    game: {
        uuid: string;
        type: string;
        type_name: string;
        mode: string;
        status: string;
        version: number;
        created_at: string;
        updated_at: string;
        turn_hours: number;
        turn_deadline: string | null;
        practice: boolean;
        puzzle: string | null;
        winner_seat: number | null;
        score: number | null;
        state_kb: number;
        rules: Record<string, unknown> | null;
        seats: {
            number: number;
            name: string;
            is_bot: boolean;
            bot_level: string | null;
            champion: string;
            coach: string;
            sponsor: string;
            user: { id: number; name: string } | null;
        }[];
        events: { version: number; type: string; data: string }[];
        event_count: number;
    };
    watchable: boolean;
}>();
const finish = () => router.post(route('admin.games.finish', props.game.uuid), {}, { preserveScroll: true });
const remove = () => router.delete(route('admin.games.destroy', props.game.uuid));
</script>

<template>
    <Head :title="`${game.type_name} game · Admin`" />
    <PageMeta description="Administration: one game." />
    <p class="text-sm"><Link :href="route('admin.games')" class="text-cyan-300 hover:underline">← Games</Link></p>
    <h1 class="mt-1 text-2xl font-bold text-slate-100">
        {{ game.type_name }} game <Pill>{{ game.status }}</Pill>
    </h1>
    <p class="font-mono text-xs text-slate-300">{{ game.uuid }}</p>

    <dl class="mt-4 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
        <div>
            <dt class="mr-1 inline text-slate-300">Mode:</dt>
            <dd class="inline text-slate-100">{{ game.mode }}</dd>
        </div>
        <div>
            <dt class="mr-1 inline text-slate-300">Created:</dt>
            <dd class="inline text-slate-100">{{ stamp(game.created_at) }} ({{ ago(game.created_at) }})</dd>
        </div>
        <div>
            <dt class="mr-1 inline text-slate-300">Last change:</dt>
            <dd class="inline text-slate-100">{{ stamp(game.updated_at) }} ({{ ago(game.updated_at) }})</dd>
        </div>
        <div>
            <dt class="mr-1 inline text-slate-300">Version:</dt>
            <dd class="inline text-slate-100">{{ game.version }} · {{ game.event_count }} logged events</dd>
        </div>
        <div>
            <dt class="mr-1 inline text-slate-300">Saved state:</dt>
            <dd class="inline text-slate-100">{{ game.state_kb }} kB</dd>
        </div>
        <div v-if="game.turn_hours">
            <dt class="mr-1 inline text-slate-300">Pace:</dt>
            <dd class="inline text-slate-100">{{ game.turn_hours }} h a turn, due {{ stamp(game.turn_deadline) || 'n/a' }}</dd>
        </div>
        <div v-if="game.practice || game.puzzle">
            <dt class="mr-1 inline text-slate-300">Kind:</dt>
            <dd class="inline text-slate-100">{{ game.puzzle ? `puzzle ${game.puzzle}` : 'practice' }}</dd>
        </div>
        <div v-if="game.winner_seat">
            <dt class="mr-1 inline text-slate-300">Winner:</dt>
            <dd class="inline text-slate-100">seat {{ game.winner_seat }}</dd>
        </div>
        <div v-if="game.score !== null">
            <dt class="mr-1 inline text-slate-300">Score:</dt>
            <dd class="inline text-slate-100">{{ game.score }}</dd>
        </div>
    </dl>

    <div class="mt-4 flex flex-wrap items-center gap-2">
        <a
            v-if="watchable"
            :href="route('games.watch', game.uuid)"
            class="inline-flex min-h-9 items-center rounded-sm border border-slate-500 px-3 text-sm font-semibold text-slate-100 hover:bg-slate-800"
            target="_blank"
            rel="noopener"
            >Watch</a
        >
        <ConfirmButton
            v-if="game.status !== 'finished'"
            label="End game"
            title="End this game?"
            body="It is marked finished with no winner and no rating change. Players see it as over."
            testid="game-finish"
            @confirm="finish"
        />
        <ConfirmButton
            label="Delete"
            title="Delete this game?"
            body="The game, its seats and its log are removed for good. Players lose it from their dashboards."
            danger
            testid="game-delete"
            @confirm="remove"
        />
    </div>

    <section class="mt-6" aria-labelledby="seats">
        <h2 id="seats" class="text-sm font-bold uppercase tracking-wider text-slate-300">Seats</h2>
        <div class="mt-2 overflow-x-auto rounded-sm border border-slate-800">
            <table class="w-full text-left text-sm" data-testid="seats">
                <thead class="bg-slate-900 text-slate-300">
                    <tr>
                        <th scope="col" class="px-3 py-2">#</th>
                        <th scope="col" class="px-3 py-2">Name</th>
                        <th scope="col" class="px-3 py-2">Account</th>
                        <th scope="col" class="px-3 py-2">Picks</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in game.seats" :key="s.number" class="border-t border-slate-800">
                        <td class="px-3 py-2 text-slate-200">{{ s.number }}</td>
                        <td class="px-3 py-2 text-slate-100">
                            {{ s.name }} <Pill v-if="s.is_bot">bot {{ s.bot_level }}</Pill>
                        </td>
                        <td class="px-3 py-2">
                            <Link v-if="s.user" :href="route('admin.users.show', s.user.id)" class="text-cyan-200 hover:underline">{{
                                s.user.name
                            }}</Link>
                            <span v-else class="text-slate-300">{{ s.is_bot ? '' : 'guest' }}</span>
                        </td>
                        <td class="px-3 py-2 text-slate-200">{{ s.champion }} · {{ s.coach }} · {{ s.sponsor }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="mt-6" aria-labelledby="log">
        <h2 id="log" class="text-sm font-bold uppercase tracking-wider text-slate-300">Latest log entries</h2>
        <ul class="mt-2 space-y-1 font-mono text-xs text-slate-200" data-testid="events">
            <li v-for="(e, i) in game.events" :key="i" class="break-all">
                <span class="text-slate-300">v{{ e.version }}</span> <span class="font-semibold">{{ e.type }}</span> {{ e.data }}
            </li>
            <li v-if="!game.events.length" class="text-slate-300">Nothing logged.</li>
        </ul>
    </section>
</template>
