<script setup lang="ts">
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import type { SkirmishChampion } from '@/types/skirmish';

/** Choose three different Champions: clicking one adds it, clicking it again takes it out. */
const props = defineProps<{ champions: SkirmishChampion[]; size: number }>();
const team = defineModel<string[]>({ required: true });
const toggle = (id: string) => {
    if (team.value.includes(id)) team.value = team.value.filter((t) => t !== id);
    else if (team.value.length < props.size) team.value = [...team.value, id];
};
</script>

<template>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <button
            v-for="c in champions"
            :key="c.id"
            type="button"
            class="flex items-start gap-3 rounded-sm border p-3 text-left"
            :class="team.includes(c.id) ? 'border-violet-400 bg-violet-400/10' : 'border-slate-800 bg-slate-900/60 hover:border-slate-600'"
            :aria-pressed="team.includes(c.id)"
            :data-testid="`skirmish-pick-${c.id}`"
            @click="toggle(c.id)"
        >
            <ChampionPortrait :id="c.id" :size="44" />
            <span class="min-w-0 text-sm">
                <span class="block font-semibold text-slate-100">
                    {{ c.name }}
                    <span v-if="team.includes(c.id)" class="text-violet-300">✓ {{ team.indexOf(c.id) + 1 }}</span>
                </span>
                <span class="block text-xs text-slate-400"
                    >Health {{ c.hp }} · Speed {{ c.speed }} · Range {{ c.range }} · Attack {{ c.attack }}</span
                >
                <span class="mt-1 block text-slate-300"
                    ><b>{{ c.ability.name }}:</b> {{ c.ability.text }}</span
                >
                <span v-if="c.passive" class="mt-1 block text-xs text-slate-400">{{ c.passive }}</span>
            </span>
        </button>
    </div>
</template>
