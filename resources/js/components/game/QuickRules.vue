<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ team?: boolean }>();
const emit = defineEmits<{ close: [] }>();

const steps = [
    ['Goal', 'Own enough tiles to win (the number is at the top of the board), or knock every rival out.'],
    ['Your turn', 'Walk with your Speed any time, play cards with Energy, then End turn. Energy carries over (up to a cap); unspent Speed does not.'],
    ['Cards', 'Actions and Items are played on your turn. Reactions answer a card played at you. Pitch a card for +1 Energy instead of playing it.'],
    [
        'Hits',
        'Cards that hit an enemy can be contested: they may answer with a Reaction or start a Power Struggle (a bidding fight). One answer per card.',
    ],
    ['Falling', 'At 0 Health your Champion falls and comes back next turn, giving up tiles. Run out of tiles and you are out.'],
    ['Building', 'Once a turn, spend Energy on a Tower, Depot or Barricade on a tile you own. Take over an enemy one for what it cost.'],
    ['Late game', 'From round 8 each Champion earns a veteran perk. From round 15 whoever holds the fewest tiles takes damage.'],
];
</script>

<template>
    <div
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/80 p-4"
        role="dialog"
        aria-modal="true"
        aria-label="Quick rules"
        data-testid="quick-rules"
        @click.self="emit('close')"
        @keydown.esc="emit('close')"
    >
        <div class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-lg border border-slate-700 bg-slate-900 p-4 text-sm text-slate-100">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-lg font-bold">Quick rules</h2>
                <button type="button" class="rounded border border-slate-600 px-3 py-1 hover:bg-slate-800" @click="emit('close')">Close</button>
            </div>
            <dl class="space-y-2.5">
                <div v-for="[title, body] in steps" :key="title">
                    <dt class="font-semibold text-cyan-300">{{ title }}</dt>
                    <dd class="text-slate-200">{{ body }}</dd>
                </div>
                <div v-if="team">
                    <dt class="font-semibold text-cyan-300">Teams</dt>
                    <dd class="text-slate-200">Your team's tiles add up for the win. You cannot hurt your teammate, and they cannot hurt you.</dd>
                </div>
            </dl>
            <p class="mt-3 text-xs text-slate-400">
                Everything in full: <Link :href="route('rules')" class="text-cyan-300 underline" target="_blank">the Rules page</Link>.
            </p>
        </div>
    </div>
</template>
