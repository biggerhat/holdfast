<script setup lang="ts">
import ChampionEmblem from '@/components/game/ChampionEmblem.vue';
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import { SEAT_COLOURS } from '@/types/game';
import { computed } from 'vue';

interface Pick {
    id: string;
    name: string;
    text: string;
}
/** The Commander, Coach and Sponsor a person plays at a table, three short lists to choose from (the solo start page has the long version). */
const props = defineProps<{ picks: { commanders: Pick[]; coaches: Pick[]; sponsors: Pick[] }; prefix?: string }>();
const chosen = defineModel<{ commander: string; coach: string; sponsor: string }>({ required: true });
const groups = computed(() => [
    { key: 'commander' as const, title: 'Commander', note: 'Its theme turns up more in your shop.', list: props.picks.commanders },
    { key: 'coach' as const, title: 'Coach', note: 'How you make decisions.', list: props.picks.coaches },
    { key: 'sponsor' as const, title: 'Sponsor', note: 'How your money works.', list: props.picks.sponsors },
]);
</script>

<template>
    <div class="space-y-4">
        <fieldset v-for="g in groups" :key="g.key" class="space-y-2">
            <legend class="text-sm font-bold uppercase tracking-wider text-slate-300">
                {{ g.title }} <span class="font-normal normal-case tracking-normal text-slate-400">· {{ g.note }}</span>
            </legend>
            <div class="grid gap-2 sm:grid-cols-2">
                <label
                    v-for="(p, n) in g.list"
                    :key="p.id"
                    class="flex cursor-pointer gap-3 rounded-sm border px-3 py-2 text-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-fuchsia-300"
                    :class="chosen[g.key] === p.id ? 'border-fuchsia-400 bg-fuchsia-400/10' : 'border-slate-700 hover:bg-slate-900'"
                >
                    <input
                        v-model="chosen[g.key]"
                        type="radio"
                        class="sr-only"
                        :name="`${prefix ?? 'pick'}-${g.key}`"
                        :value="p.id"
                        :data-pick="`${g.key}:${p.id}`"
                    />
                    <ChampionPortrait
                        v-if="g.key !== 'sponsor'"
                        :id="p.id"
                        :colour="SEAT_COLOURS[n % SEAT_COLOURS.length]"
                        :size="48"
                        class="h-12 w-12 shrink-0 rounded-sm"
                    />
                    <ChampionEmblem v-else :id="p.id" colour="#475569" :size="48" class="shrink-0" />
                    <span class="min-w-0 flex-1">
                        <span class="font-bold text-slate-100">{{ p.name }}</span>
                        <span class="block text-slate-300">{{ p.text }}</span>
                    </span>
                </label>
            </div>
        </fieldset>
    </div>
</template>
