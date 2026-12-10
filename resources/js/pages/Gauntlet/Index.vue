<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

interface Pick {
    id: string;
    name: string;
    text: string;
}
const props = defineProps<{ last: string | null; picks: { commanders: Pick[]; coaches: Pick[]; sponsors: Pick[] } }>();

const random = (list: Pick[]) => list[Math.floor(Math.random() * list.length)].id;
const turnHours = ref(0);
const chosen = reactive({ commander: random(props.picks.commanders), coach: random(props.picks.coaches), sponsor: random(props.picks.sponsors) });
const groups = computed(() => [
    {
        key: 'commander' as const,
        title: 'Commander',
        note: 'Its theme turns up twice as often in your shop, and you start with its cheapest unit.',
        list: props.picks.commanders,
    },
    { key: 'coach' as const, title: 'Coach', note: 'How you make decisions.', list: props.picks.coaches },
    { key: 'sponsor' as const, title: 'Sponsor', note: 'How your money works.', list: props.picks.sponsors },
]);
const shuffle = () => {
    chosen.commander = random(props.picks.commanders);
    chosen.coach = random(props.picks.coaches);
    chosen.sponsor = random(props.picks.sponsors);
};
const start = () => router.post(route('gauntlet.runs.start'), { ...chosen, turn_hours: turnHours.value });
</script>

<template>
    <Head title="Gauntlet" />
    <SiteLayout>
        <div class="mx-auto max-w-3xl space-y-8 px-4 py-12">
            <header>
                <h1 class="text-4xl font-bold uppercase tracking-wider">Gauntlet</h1>
                <p class="mt-3 text-lg text-slate-300">
                    A solo auto-battler on the Holdfast hex board. Each round you buy units from a shared pool, set them out on your half of the board
                    and watch them fight on their own. Lose a fight and you lose health; last thirty rounds and the Gauntlet is yours.
                </p>
            </header>
            <ul class="list-disc space-y-1 pl-5 text-slate-300">
                <li>Three copies of a unit merge into a stronger one, up to three stars.</li>
                <li>Units sharing a trait buff each other: field two or four different units with the same trait.</li>
                <li>Save gold for interest, spend it on levels to field more units, or reroll for the unit you need.</li>
                <li>From round 3 you may put up a wall on the edge between two of your tiles. Nothing walks or shoots across it.</li>
            </ul>
            <section class="space-y-5" aria-label="Choose your team">
                <fieldset v-for="g in groups" :key="g.key" class="space-y-2">
                    <legend class="text-sm font-bold uppercase tracking-wider text-slate-300">
                        {{ g.title }} <span class="font-normal normal-case tracking-normal text-slate-500">· {{ g.note }}</span>
                    </legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label
                            v-for="p in g.list"
                            :key="p.id"
                            class="cursor-pointer rounded-sm border px-3 py-2 text-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-cyan-300"
                            :class="chosen[g.key] === p.id ? 'border-cyan-400 bg-cyan-400/10' : 'border-slate-700 hover:bg-slate-900'"
                        >
                            <input v-model="chosen[g.key]" type="radio" class="sr-only" :name="g.key" :value="p.id" :data-pick="`${g.key}:${p.id}`" />
                            <span class="font-bold text-slate-100">{{ p.name }}</span>
                            <span class="block text-slate-400">{{ p.text }}</span>
                        </label>
                    </div>
                </fieldset>
                <div class="flex flex-wrap items-center gap-4">
                    <button type="button" class="text-sm text-slate-400 underline hover:text-cyan-300" data-testid="shuffle" @click="shuffle">
                        Pick for me
                    </button>
                    <label class="text-sm text-slate-300">
                        Pace
                        <select v-model.number="turnHours" class="ml-2 rounded-sm border border-slate-600 bg-slate-900 px-2 py-1" data-testid="pace">
                            <option :value="0">Live</option>
                            <option :value="24">Daily: a day a round</option>
                            <option :value="72">Relaxed: three days a round</option>
                        </select>
                    </label>
                </div>
            </section>
            <div class="flex flex-wrap items-center gap-3">
                <button
                    type="button"
                    class="rounded-sm bg-cyan-400 px-6 py-2 font-bold uppercase tracking-wide text-slate-950 hover:bg-cyan-300"
                    data-testid="start-run"
                    @click="start"
                >
                    Start a run
                </button>
                <Link
                    v-if="last"
                    :href="route('gauntlet.runs.show', last)"
                    class="rounded-sm border border-slate-600 px-4 py-2 text-sm uppercase tracking-wide hover:bg-slate-800"
                    data-testid="continue-run"
                >
                    Continue your last run
                </Link>
                <Link
                    :href="route('gauntlet.leaderboard')"
                    class="text-sm text-slate-400 underline hover:text-cyan-300"
                    data-testid="leaderboard-link"
                    >Best runs</Link
                >
                <Link :href="route('gauntlet.replay')" class="text-sm text-slate-400 underline hover:text-cyan-300">Fight test bench</Link>
            </div>
        </div>
    </SiteLayout>
</template>
