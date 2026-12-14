<script setup lang="ts">
import PageMeta from '@/components/site/PageMeta.vue';
import { gameByKey } from '@/lib/games';
import SiteLayout from '@/components/site/SiteLayout.vue';
import TeamPicker from '@/components/skirmish/TeamPicker.vue';
import type { SkirmishChampion } from '@/types/skirmish';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps<{
    champions: SkirmishChampion[];
    mine: { uuid: string; status: string; won: boolean | null; when: string | null }[];
}>();

const team = ref<string[]>([]);
const opponent = ref<'normal' | 'easy' | 'friend'>('normal');
const busy = ref(false);
const start = () => {
    busy.value = true;
    router.post(route('skirmish.start'), { team: team.value, opponent: opponent.value }, { onFinish: () => (busy.value = false) });
};
const OPPONENTS = [
    { key: 'normal', label: 'A bot', note: 'It looks a turn ahead.' },
    { key: 'easy', label: 'An easy bot', note: 'It slips now and then.' },
    { key: 'friend', label: 'A friend', note: 'You get a link to send them.' },
] as const;
</script>

<template>
    <Head title="Skirmish" />
    <PageMeta :description="gameByKey('skirmish')!.tagline + ' Tactics on a small hex board, against a bot or a friend.'" />
    <SiteLayout>
        <div class="mx-auto max-w-6xl px-4 py-10">
            <p class="text-sm uppercase tracking-[0.3em] text-violet-300">Tactics · no cards</p>
            <h1 class="mt-2 text-4xl font-bold uppercase tracking-wide">Skirmish</h1>
            <p class="mt-3 max-w-2xl text-slate-300">
                Three Champions a side on a small board, and nothing left to luck. Each turn you use one of your Champions (never the same one twice
                running, unless it is your last): walk up to its Speed, then attack or use its ability. Defeat all three of theirs.
            </p>

            <h2 class="mt-8 text-lg font-semibold uppercase tracking-wide">Your three ({{ team.length }} of 3)</h2>
            <div class="mt-3"><TeamPicker v-model="team" :champions="champions" :size="3" /></div>

            <h2 class="mt-8 text-lg font-semibold uppercase tracking-wide">Against</h2>
            <div class="mt-3 flex flex-wrap gap-3" role="radiogroup" aria-label="Opponent">
                <button
                    v-for="o in OPPONENTS"
                    :key="o.key"
                    type="button"
                    role="radio"
                    :aria-checked="opponent === o.key"
                    class="min-h-11 rounded-sm border px-4 py-2 text-left"
                    :class="opponent === o.key ? 'border-violet-400 bg-violet-400/10 text-violet-100' : 'border-slate-700 text-slate-300'"
                    :data-testid="`skirmish-vs-${o.key}`"
                    @click="opponent = o.key"
                >
                    <span class="block font-semibold">{{ o.label }}</span>
                    <span class="block text-xs text-slate-400">{{ o.note }}</span>
                </button>
            </div>
            <button
                type="button"
                class="mt-6 min-h-11 rounded-sm border border-violet-400 bg-violet-400/15 px-6 py-2 text-lg font-semibold uppercase tracking-wide text-violet-100 hover:bg-violet-400/25 disabled:opacity-50"
                :disabled="busy || team.length !== 3"
                data-testid="skirmish-start"
                @click="start"
            >
                {{ team.length === 3 ? 'Begin' : `Pick ${3 - team.length} more` }}
            </button>

            <section v-if="mine.length" class="mt-10">
                <h2 class="text-lg font-semibold uppercase tracking-wide">Your skirmishes</h2>
                <ul class="mt-3 space-y-1 text-sm">
                    <li v-for="m in mine" :key="m.uuid">
                        <Link :href="route('skirmish.show', m.uuid)" class="text-violet-300 hover:underline">{{ m.when }}</Link>
                        <span class="text-slate-300">
                            ·
                            {{
                                m.status === 'finished'
                                    ? m.won
                                        ? 'won'
                                        : 'lost or drawn'
                                    : m.status === 'lobby'
                                      ? 'waiting for a friend'
                                      : 'still going'
                            }}</span
                        >
                    </li>
                </ul>
            </section>
        </div>
    </SiteLayout>
</template>
