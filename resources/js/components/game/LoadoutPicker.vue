<script setup lang="ts">
import ChampionEmblem from '@/components/game/ChampionEmblem.vue';
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import type { Catalogue, SeatInfo } from '@/types/game';

defineProps<{ catalogue: Catalogue; seat: SeatInfo }>();
const emit = defineEmits<{ pick: [part: 'champion' | 'coach' | 'sponsor', id: string] }>();

const PARTS = [
    { part: 'champion', key: 'champions', title: 'Champion', role: 'Your body on the board: movement, reach and ground' },
    { part: 'coach', key: 'coaches', title: 'Coach', role: 'Your decisions: tempo, information and answers' },
    { part: 'sponsor', key: 'sponsors', title: 'Sponsor', role: 'Your resources: Energy, equipment and supplies' },
] as const;
const cardsLink = (key: string, id: string) => `${route('characters')}?tab=${key}#${id}`;
</script>

<template>
    <div class="space-y-6" data-testid="loadout-picker">
        <section v-for="p in PARTS" :key="p.part" :data-part="p.part">
            <div class="mb-2 flex flex-wrap items-baseline gap-x-3">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-slate-300">{{ p.title }}</h3>
                <span class="text-xs text-slate-400">{{ p.role }}</span>
            </div>
            <ul class="grid gap-2 sm:grid-cols-2">
                <li v-for="o in catalogue[p.key]" :key="o.id" class="flex">
                    <div
                        class="flex w-full gap-3 rounded-md border p-3 transition"
                        :class="seat[p.part] === o.id ? 'border-cyan-400 bg-cyan-400/10' : 'border-slate-700 bg-slate-950/40 hover:border-slate-500'"
                    >
                        <button
                            type="button"
                            class="flex min-w-0 flex-1 gap-3 text-left"
                            :aria-pressed="seat[p.part] === o.id"
                            :data-testid="`pick-${p.part}-${o.id}`"
                            @click="emit('pick', p.part, o.id)"
                        >
                            <ChampionPortrait v-if="p.part === 'champion'" :id="o.id" :size="64" class="shrink-0 rounded-sm" />
                            <ChampionEmblem v-else :id="o.id" :size="48" class="shrink-0" />
                            <span class="min-w-0">
                                <span class="block font-semibold">{{ o.name }}</span>
                                <span class="block text-xs uppercase tracking-wide text-slate-400">
                                    {{ o.archetype
                                    }}<template v-if="o.stats">
                                        · {{ o.stats.health }} HP · Spd {{ o.stats.speed }} · Rng {{ o.stats.range }}</template
                                    >
                                </span>
                                <span v-if="o.blurb" class="mt-1 line-clamp-3 block text-sm text-slate-300">{{ o.blurb }}</span>
                            </span>
                        </button>
                        <a
                            :href="cardsLink(p.key, o.id)"
                            target="_blank"
                            rel="noopener"
                            class="shrink-0 self-start text-xs text-cyan-300 hover:underline"
                            :aria-label="`View ${o.name}'s cards`"
                            >Cards ↗</a
                        >
                    </div>
                </li>
            </ul>
        </section>
    </div>
</template>
