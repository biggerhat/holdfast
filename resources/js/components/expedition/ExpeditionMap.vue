<script setup lang="ts">
import { KIND } from '@/lib/expedition';
import type { ExpeditionState, NodeKind } from '@/types/expedition';
import { computed } from 'vue';

const props = defineProps<{ map: ExpeditionState['map'] }>();
const emit = defineEmits<{ go: [node: number] }>();

const W = 70;
const H = 62;
const rows = computed(() => Math.max(...props.map.nodes.map((n) => n.row)) + 1);
// the first floor at the bottom, the boss at the top; the boss sits in the middle
const pos = (n: { row: number; col: number; kind: NodeKind }) => ({
    x: n.kind === 'boss' ? 1.5 * W + W / 2 : n.col * W + W / 2,
    y: (rows.value - 1 - n.row) * H + H / 2,
});
const byId = computed(() => new Map(props.map.nodes.map((n) => [n.id, n])));
const next = computed(() => new Set(props.map.next));
const visited = computed(() => new Set(props.map.path));
const walked = computed(() => {
    const s = new Set<string>();
    props.map.path.forEach((n, i) => i > 0 && s.add(`${props.map.path[i - 1]}-${n}`));
    return s;
});
const lines = computed(() =>
    props.map.edges.map(([a, b]) => ({ a: pos(byId.value.get(a)!), b: pos(byId.value.get(b)!), walked: walked.value.has(`${a}-${b}`) })),
);
const go = (id: number) => next.value.has(id) && emit('go', id);
</script>

<template>
    <svg
        :viewBox="`0 0 ${4 * W} ${rows * H}`"
        class="mx-auto h-auto w-full max-w-md select-none"
        :style="{ maxHeight: 'calc(100vh - 11rem)' }"
        role="group"
        aria-label="The way ahead"
    >
        <line
            v-for="(l, i) in lines"
            :key="i"
            :x1="l.a.x"
            :y1="l.a.y"
            :x2="l.b.x"
            :y2="l.b.y"
            :stroke="l.walked ? '#22d3ee' : '#334155'"
            :stroke-width="l.walked ? 3 : 1.5"
            :stroke-dasharray="l.walked ? undefined : '4 4'"
        />
        <g
            v-for="n in map.nodes"
            :key="n.id"
            :transform="`translate(${pos(n).x},${pos(n).y})`"
            :class="next.has(n.id) ? 'cursor-pointer' : ''"
            :role="next.has(n.id) ? 'button' : undefined"
            :tabindex="next.has(n.id) ? 0 : undefined"
            :aria-label="`${KIND[n.kind].label}, floor ${n.row + 1}${next.has(n.id) ? ': go here' : visited.has(n.id) ? ' (visited)' : ''}`"
            :data-testid="`exp-node-${n.id}`"
            :data-next="next.has(n.id) ? '1' : undefined"
            :data-kind="n.kind"
            @click="go(n.id)"
            @keydown.enter.prevent="go(n.id)"
            @keydown.space.prevent="go(n.id)"
        >
            <circle v-if="next.has(n.id)" :r="n.kind === 'boss' ? 25 : 21" fill="none" stroke="#22d3ee" stroke-width="2" class="animate-pulse" />
            <circle
                :r="n.kind === 'boss' ? 21 : 16"
                :fill="n.id === map.at ? '#164e63' : '#0f172a'"
                :stroke="visited.has(n.id) ? '#22d3ee' : KIND[n.kind].colour"
                :stroke-width="n.id === map.at ? 3 : 1.6"
                :opacity="visited.has(n.id) || next.has(n.id) || n.row >= (map.at === null ? 0 : byId.get(map.at)!.row) ? 1 : 0.45"
            />
            <text text-anchor="middle" dy="6" :font-size="n.kind === 'boss' ? 20 : 16" :fill="KIND[n.kind].colour">{{ KIND[n.kind].mark }}</text>
            <title>{{ KIND[n.kind].label }}</title>
        </g>
    </svg>
</template>
