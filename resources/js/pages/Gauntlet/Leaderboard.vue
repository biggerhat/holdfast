<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    rows: {
        name: string;
        rounds: number;
        won: boolean;
        hp: number;
        userId: number | null;
        commander: string | null;
        coach: string | null;
        sponsor: string | null;
    }[];
}>();
</script>

<template>
    <Head title="Gauntlet: best runs" />
    <SiteLayout>
        <div class="mx-auto max-w-4xl space-y-6 px-4 py-10">
            <header>
                <h1 class="text-3xl font-bold uppercase tracking-wider">Best runs</h1>
                <p class="mt-2 text-slate-400">A run that lasted all thirty rounds beats any that fell, then more rounds, then more health left.</p>
            </header>
            <p v-if="!rows.length" class="text-slate-400" data-testid="empty">No run has finished yet.</p>
            <table v-else class="w-full text-left text-sm" data-testid="runs">
                <thead class="text-xs uppercase tracking-wide text-slate-400">
                    <tr>
                        <th class="py-2 pr-3">#</th>
                        <th class="pr-3">Player</th>
                        <th class="pr-3">Result</th>
                        <th class="pr-3 text-right">Health left</th>
                        <th>Team</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(r, i) in rows" :key="i" class="border-t border-slate-800">
                        <td class="hud-num py-2 pr-3 text-slate-500">{{ i + 1 }}</td>
                        <td class="pr-3 font-bold text-slate-100">{{ r.name }}</td>
                        <td class="pr-3" :class="r.won ? 'text-emerald-300' : 'text-slate-300'">
                            {{ r.won ? 'Won all rounds' : `Out in round ${r.rounds}` }}
                        </td>
                        <td class="hud-num pr-3 text-right">{{ r.hp }}</td>
                        <td class="text-slate-400">{{ [r.commander, r.coach, r.sponsor].filter(Boolean).join(' · ') }}</td>
                    </tr>
                </tbody>
            </table>
            <Link :href="route('gauntlet.index')" class="text-sm text-slate-400 underline hover:text-cyan-300">Back</Link>
        </div>
    </SiteLayout>
</template>
