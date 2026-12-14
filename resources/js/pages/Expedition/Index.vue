<script setup lang="ts">
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import { gameByKey } from '@/lib/games';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { KIND } from '@/lib/expedition';
import type { SkirmishAbility } from '@/types/skirmish';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    champions: { id: string; name: string; hp: number; speed: number; range: number; attack: number; ability: SkirmishAbility }[];
    mine: { uuid: string; status: string; won: boolean | null; champion: string; when: string | null }[];
}>();

const picked = ref<string | null>(null);
const busy = ref(false);
const start = () => {
    if (!picked.value) return;
    busy.value = true;
    router.post(route('expedition.start'), { champion: picked.value }, { onFinish: () => (busy.value = false) });
};
const nameOf = (id: string) => props.champions.find((c) => c.id === id)?.name ?? '';
const unfinished = computed(() => props.mine.filter((r) => r.status === 'active'));
</script>

<template>
    <Head title="Expedition" />
    <PageMeta :description="gameByKey('expedition')!.tagline + ' A tactics roguelike set on Moor.'" />
    <SiteLayout>
        <div class="mx-auto max-w-6xl px-4 py-10">
            <p class="text-sm uppercase tracking-[0.3em] text-emerald-300">Tactics roguelike · solo</p>
            <h1 class="mt-2 text-4xl font-bold uppercase tracking-wide">Expedition</h1>
            <p class="mt-3 max-w-2xl text-slate-300">
                Take one Champion and two hired units up a branching road to a beast at the top. Choose your way: fights, elite fights, rests, shops
                and strangers. Win a fight and take a recruit, a relic or some mending. Health carries from fight to fight, and a recruit who falls is
                gone for good.
            </p>
            <ul class="mt-4 flex flex-wrap gap-x-5 gap-y-1 text-sm text-slate-300" aria-label="Places on the map">
                <li v-for="(k, key) in KIND" :key="key">
                    <span :style="{ color: k.colour }" aria-hidden="true">{{ k.mark }}</span> {{ k.label }}
                </li>
            </ul>

            <section v-if="unfinished.length" class="mt-8">
                <h2 class="text-lg font-semibold uppercase tracking-wide">Carry on</h2>
                <ul class="mt-2 flex flex-wrap gap-2">
                    <li v-for="r in unfinished" :key="r.uuid">
                        <Link
                            :href="route('expedition.show', r.uuid)"
                            class="inline-block rounded-sm border border-slate-700 px-3 py-2 text-slate-200 hover:bg-slate-800"
                            >{{ nameOf(r.champion) }} · {{ r.when }}</Link
                        >
                    </li>
                </ul>
            </section>

            <h2 class="mt-8 text-lg font-semibold uppercase tracking-wide">Your Champion</h2>
            <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4" role="radiogroup" aria-label="Champion">
                <button
                    v-for="c in champions"
                    :key="c.id"
                    type="button"
                    role="radio"
                    :aria-checked="picked === c.id"
                    class="flex min-h-11 flex-col items-center gap-1 rounded-sm border p-3 text-center"
                    :class="picked === c.id ? 'border-emerald-400 bg-emerald-400/10' : 'border-slate-700 hover:border-slate-500'"
                    :data-testid="`exp-pick-${c.id}`"
                    @click="picked = c.id"
                >
                    <ChampionPortrait :id="c.id" :size="64" />
                    <span class="font-semibold">{{ c.name }}</span>
                    <span class="text-xs text-slate-400">{{ c.hp }} Health · Speed {{ c.speed }} · Range {{ c.range }}</span>
                    <span class="text-xs text-slate-300">{{ c.ability.name }}</span>
                </button>
            </div>
            <button
                type="button"
                class="mt-6 min-h-11 rounded-sm border border-emerald-400 bg-emerald-400/15 px-6 py-2 text-lg font-semibold uppercase tracking-wide text-emerald-100 hover:bg-emerald-400/25 disabled:opacity-50"
                :disabled="!picked || busy"
                data-testid="exp-start"
                @click="start"
            >
                Set out
            </button>

            <section v-if="mine.some((r) => r.status === 'finished')" class="mt-10">
                <h2 class="text-lg font-semibold uppercase tracking-wide">Past expeditions</h2>
                <ul class="mt-2 space-y-1 text-sm text-slate-300">
                    <li v-for="r in mine.filter((x) => x.status === 'finished')" :key="r.uuid">
                        <Link :href="route('expedition.show', r.uuid)" class="underline underline-offset-4">{{ nameOf(r.champion) }}</Link>
                        · {{ r.won ? 'reached the top' : 'fell on the way' }} · {{ r.when }}
                    </li>
                </ul>
            </section>
        </div>
    </SiteLayout>
</template>
