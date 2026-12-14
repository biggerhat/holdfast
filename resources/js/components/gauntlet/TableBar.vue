<script setup lang="ts">
import type { TableInfo } from '@/types/gauntlet';
import { useNow } from '@vueuse/core';
import { computed } from 'vue';

/** The table's clock and who everyone is waiting for, above the run. */
const props = defineProps<{ table: TableInfo; deadline: string | null; phase: string }>();
const emit = defineEmits<{ unready: [] }>();
const now = useNow({ interval: 1000 });
const left = computed(() => (props.deadline ? Math.max(0, Math.round((new Date(props.deadline).getTime() - now.value.getTime()) / 1000)) : null));
const clock = computed(() => (left.value === null ? '' : `${Math.floor(left.value / 60)}:${String(left.value % 60).padStart(2, '0')}`));
const DOING: Record<string, string> = { shopping: 'shopping', ready: 'ready', watching: 'watching a fight', out: 'out' };
</script>

<template>
    <section class="rounded-lg border border-fuchsia-400/40 bg-fuchsia-950/20 px-3 py-2 text-sm" aria-label="The table" data-testid="table-bar">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
            <h2 class="text-xs font-bold uppercase tracking-wider text-fuchsia-300">Table · round {{ table.round }}</h2>
            <p v-if="table.over" class="text-slate-200" data-testid="table-over">The table is over.</p>
            <p v-else-if="left !== null" class="hud-num text-amber-300" data-testid="table-countdown">
                Shop closes in {{ clock }}<span class="sr-only">. A bot finishes the shop of anyone who is not ready.</span>
            </p>
            <p v-else class="text-slate-300">No time limit: the round is fought when everyone is ready.</p>
            <ul class="flex flex-wrap gap-x-3 gap-y-0.5" aria-label="The people at the table">
                <li v-for="p in table.people" :key="p.id" class="text-xs text-slate-300" :data-testid="`table-person-${p.id}`">
                    <span class="font-bold" :class="p.you ? 'text-fuchsia-200' : 'text-slate-100'">{{ p.name.replace(/ \(.*\)$/, '') }}</span>
                    <span class="text-slate-400"> · {{ DOING[p.doing ?? 'shopping'] }}</span>
                </li>
            </ul>
        </div>
        <p v-if="phase === 'waiting'" class="mt-1 flex flex-wrap items-center gap-2 text-slate-200" data-testid="table-waiting">
            Ready.
            <span v-if="table.waitingOn.length">Waiting for {{ table.waitingOn.join(', ') }}.</span>
            <button
                type="button"
                class="min-h-8 rounded-sm border border-slate-600 px-2 text-xs font-bold uppercase text-slate-200 hover:bg-slate-800"
                data-testid="unready"
                @click="emit('unready')"
            >
                Take back
            </button>
        </p>
    </section>
</template>
