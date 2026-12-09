<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];
const userId = (usePage().props.auth as { user: { id: number } }).user.id;

defineProps<{
    names: Record<string, string>;
    record: { champion: string; games: number; wins: number }[];
    rating: { value: number; games: number; wins: number };
    matches: {
        uuid: string;
        your_move: boolean;
        slow: boolean;
        status: string;
        practice: boolean;
        result: 'won' | 'lost' | null;
        champion: string;
        map: string;
        when: string | null;
    }[];
}>();

const practice = () => router.post(route('games.practice'));
const label = (s: string) =>
    ({ lobby: 'In the lobby', drafting: 'Drafting', deploying: 'Choosing start tiles', active: 'In progress', finished: 'Finished' })[s] ?? s;
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
            <div class="flex flex-wrap items-center gap-3">
                <Link :href="route('games.create')"><Button>New game</Button></Link>
                <Button variant="secondary" @click="practice">Practice against a bot</Button>
                <Link :href="route('rules')" class="text-sm underline">How to play</Link>
            </div>
            <section class="space-y-2" data-testid="my-record">
                <h2 class="text-lg font-semibold">Your record</h2>
                <p class="text-sm text-muted-foreground">
                    Rating <strong class="text-foreground">{{ rating.value }}</strong> ({{ rating.wins }} won of {{ rating.games }} rated).
                    <Link :href="route('stats')" class="underline">Leaderboard and win rates</Link>
                    <Link :href="route('players.show', userId)" class="ml-2 underline" data-testid="public-profile">Your public profile</Link>
                </p>
                <p v-if="!record.length" class="text-sm text-muted-foreground">
                    Finish a match against people and your record by Champion shows here.
                </p>
                <ul v-else class="flex flex-wrap gap-2">
                    <li v-for="r in record" :key="r.champion" class="rounded border px-3 py-1 text-sm">
                        <span class="font-medium">{{ names[r.champion] ?? r.champion }}</span>
                        {{ r.wins }}/{{ r.games }}
                    </li>
                </ul>
            </section>
            <section class="space-y-2">
                <h2 class="text-lg font-semibold">Your matches</h2>
                <p v-if="!matches.length" class="text-sm text-muted-foreground">
                    Nothing yet. Start a game, or try a practice match: it teaches as you play.
                </p>
                <ul class="divide-y rounded-lg border">
                    <li v-for="g in matches" :key="g.uuid" class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 text-sm">
                        <span v-if="g.your_move" class="rounded bg-amber-500 px-2 py-0.5 text-xs font-bold text-slate-950" data-testid="your-move"
                            >Your move</span
                        >
                        <span class="font-medium capitalize">{{ g.champion }}</span>
                        <span class="text-muted-foreground">{{ g.practice ? 'Practice' : g.map }}</span>
                        <span
                            class="rounded px-2 py-0.5 text-xs"
                            :class="
                                g.result === 'won'
                                    ? 'bg-emerald-600/20 text-emerald-700'
                                    : g.result === 'lost'
                                      ? 'bg-rose-600/20 text-rose-700'
                                      : 'bg-muted'
                            "
                            >{{ g.result ? (g.result === 'won' ? 'Won' : 'Lost') : label(g.status) }}</span
                        >
                        <span class="text-muted-foreground">{{ g.when }}</span>
                        <span class="ml-auto flex gap-3">
                            <Link :href="route('games.show', g.uuid)" class="underline">{{ g.status === 'finished' ? 'Open' : 'Resume' }}</Link>
                            <Link v-if="g.status !== 'lobby'" :href="route('games.log', g.uuid)" class="underline">Log</Link>
                        </span>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
