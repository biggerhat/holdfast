<script setup lang="ts">
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import type { SiegeResult } from '@/types/siege';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineOptions({ layout: SiteLayout });

const props = defineProps<{ result: SiegeResult }>();

const headline = computed(() =>
    props.result.lapse
        ? `The Lapse: the ${props.result.lapse.side === 'plants' ? 'plants' : 'defenders'} won after ${props.result.held} wave${props.result.held === 1 ? '' : 's'}`
        : props.result.won
          ? 'The core held through every wave'
          : `The core fell after ${props.result.held} wave${props.result.held === 1 ? '' : 's'}`,
);
const summary = computed(
    () =>
        `${props.result.who} defended with the ${props.result.champion}${props.result.daily ? ` in the daily siege of ${props.result.daily}` : ''}: ${props.result.won ? 'held all' : 'held'} ${props.result.held} waves and defeated ${props.result.kills} enemies.`,
);
const worst = computed(() => Math.max(1, ...props.result.history.map((h) => h.lives_lost)));
const copied = ref(false);
const share = async () => {
    try {
        await navigator.clipboard.writeText(`${summary.value} ${window.location.href}`);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2500);
    } catch {
        /* the link is in the address bar */
    }
};
</script>

<template>
    <Head :title="`Siege · ${result.champion}, ${result.held} waves`" />
    <PageMeta :description="summary" />
    <div class="mx-auto max-w-3xl space-y-6 px-4 py-8" data-testid="siege-result">
        <header>
            <p class="text-sm uppercase tracking-wide text-amber-300">
                Siege<template v-if="result.daily"> · daily {{ result.daily }}</template>
            </p>
            <h1 class="mt-1 text-3xl font-bold" :class="result.won ? 'text-emerald-300' : 'text-slate-50'">{{ headline }}</h1>
            <p class="mt-2 text-slate-300">{{ summary }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <button
                    type="button"
                    class="min-h-10 rounded-sm border border-amber-400 px-4 text-amber-100 hover:bg-amber-400/15"
                    data-testid="siege-share"
                    @click="share"
                >
                    {{ copied ? 'Copied!' : 'Copy a link to share' }}
                </button>
                <Link :href="route('siege.index')" class="inline-flex min-h-10 items-center rounded-sm border border-slate-600 px-4 text-slate-100"
                    >Play a siege</Link
                >
            </div>
        </header>

        <section v-if="result.by_player.length > 1" aria-label="Who did the work, by player">
            <h2 class="text-lg font-semibold uppercase tracking-wide">By player</h2>
            <ul class="mt-2 space-y-3" data-testid="siege-credit-players">
                <li v-for="p in result.by_player" :key="p.seat">
                    <div class="flex justify-between gap-2 text-sm">
                        <span>
                            <span class="font-semibold">{{ p.player || `Defender ${p.seat}` }}</span>
                            <span class="text-slate-300"> · {{ p.champion }}</span>
                        </span>
                        <span class="text-amber-200">{{ p.damage.toLocaleString() }} damage · {{ p.pct }}%</span>
                    </div>
                    <div class="mt-1 h-2 rounded-sm bg-slate-800" role="presentation">
                        <div class="h-2 rounded-sm bg-amber-400" :style="{ width: `${Math.max(2, p.pct)}%` }"></div>
                    </div>
                    <p v-if="p.kinds.length" class="mt-1 text-xs text-slate-300">
                        <template v-for="(k, i) in p.kinds" :key="k.name"
                            ><template v-if="i"> · </template>{{ k.name }} {{ k.damage.toLocaleString() }}</template
                        >
                    </p>
                </li>
            </ul>
        </section>

        <section v-if="result.credit.length" aria-label="Who did the work">
            <h2 class="text-lg font-semibold uppercase tracking-wide">Who did the work</h2>
            <ul class="mt-2 space-y-2" data-testid="siege-credit">
                <li v-for="c in result.credit" :key="c.name">
                    <div class="flex justify-between gap-2 text-sm">
                        <span>{{ c.name }}</span>
                        <span class="text-amber-200">{{ c.damage.toLocaleString() }} damage · {{ c.pct }}%</span>
                    </div>
                    <div class="mt-1 h-2 rounded-sm bg-slate-800" role="presentation">
                        <div class="h-2 rounded-sm bg-amber-400" :style="{ width: `${Math.max(2, c.pct)}%` }"></div>
                    </div>
                </li>
            </ul>
        </section>

        <section v-if="result.history.length" aria-label="Wave by wave">
            <h2 class="text-lg font-semibold uppercase tracking-wide">Wave by wave</h2>
            <ol class="mt-2 grid gap-1 text-sm" data-testid="siege-history">
                <li v-for="h in result.history" :key="h.wave" class="flex items-center gap-2">
                    <span class="w-16 shrink-0 text-slate-300">Wave {{ h.wave }}</span>
                    <span class="flex h-3 min-w-0 flex-1 rounded-sm bg-slate-800" role="presentation">
                        <span v-if="h.lives_lost" class="h-3 rounded-sm bg-rose-500" :style="{ width: `${(h.lives_lost / worst) * 100}%` }"></span>
                    </span>
                    <span class="w-40 shrink-0 text-right text-slate-300"
                        >{{ h.lives_lost ? `−${h.lives_lost} ${h.lives_lost === 1 ? 'life' : 'lives'}` : 'held' }}
                        <span v-if="h.mutator" class="text-fuchsia-200">· {{ h.mutator }}</span></span
                    >
                </li>
            </ol>
        </section>

        <section v-if="result.leaked.length" aria-label="What got through">
            <h2 class="text-lg font-semibold uppercase tracking-wide">What got through in the last wave</h2>
            <ul class="mt-2 flex flex-wrap gap-2 text-sm">
                <li v-for="l in result.leaked" :key="l.name" class="flex items-center gap-1 rounded-sm border border-slate-700 px-2 py-1">
                    <UnitIcon :id="l.unit" :size="16" /> {{ l.count }}× {{ l.name }}
                </li>
            </ul>
        </section>

        <section v-if="result.lapse" aria-label="Who was who" data-testid="siege-roles">
            <h2 class="text-lg font-semibold">{{ result.lapse.side === 'plants' ? 'The plants won' : 'The defenders won' }}</h2>
            <ul class="mt-2 space-y-1 text-slate-200">
                <li v-for="r in result.lapse.roles" :key="r.player + r.champion">
                    <span class="font-semibold">{{ r.player }}</span> · {{ r.champion }} ·
                    <span :class="r.role === 'plant' ? 'text-rose-300' : 'text-emerald-300'">{{
                        r.role === 'plant' ? 'a plant' : 'a defender'
                    }}</span>
                    <span v-if="r.out" class="text-slate-400"> (voted out or gone)</span>
                </li>
            </ul>
        </section>

        <section v-if="result.advice.length" aria-label="What to try next">
            <h2 class="text-lg font-semibold uppercase tracking-wide">What to try next</h2>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-slate-200" data-testid="siege-advice">
                <li v-for="a in result.advice" :key="a">{{ a }}</li>
            </ul>
        </section>

        <p v-if="result.boons.length" class="text-sm text-slate-300">Boons taken: {{ result.boons.join(', ') }}.</p>
    </div>
</template>
