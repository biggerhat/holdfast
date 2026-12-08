<script setup lang="ts">
import { cardIcon, cardIllustration } from '@/lib/art';
import type { CardDef } from '@/types/game';
import { computed } from 'vue';

const props = defineProps<{ card: CardDef }>();

/** One outline glyph per kind of effect, drawn in a 64x40 window. First match wins, most telling first. */
const GLYPHS: [string, string][] = [
    ['steal_equipment', 'M10,30 H40 M32,22 L40,30 L32,38 M46,14 V46 M50,14 L58,22'],
    ['charge_all', 'M36,4 L22,22 H32 L28,36 L44,16 H34 Z M8,46 H56 M14,40 V52 M26,40 V52 M38,40 V52'],
    ['deferred_energy', 'M32,8 A20,20 0 1,0 32,48 A20,20 0 1,0 32,8 M32,16 V28 L40,34'],
    ['bounty', 'M32,6 A22,22 0 1,0 32,50 A22,22 0 1,0 32,6 M32,18 A10,10 0 1,0 32,38 A10,10 0 1,0 32,18 M32,28 h0.1'],
    ['dig', 'M12,48 L30,22 M24,14 L38,26 M30,22 L44,40'],
    ['forecast', 'M32,6 L40,22 L58,24 L45,36 L48,54 L32,45 L16,54 L19,36 L6,24 L24,22 Z'],
    ['spend_renown', 'M32,4 L38,22 L58,22 L42,34 L48,54 L32,42 L16,54 L22,34 L6,22 L26,22 Z M14,58 H50'],
    ['renown', 'M32,8 L38,24 L56,24 L42,35 L47,52 L32,42 L17,52 L22,35 L8,24 L26,24 Z'],
    ['cloak', 'M32,6 C18,6 12,18 12,34 L20,30 L26,40 L32,30 L38,40 L44,30 L52,34 C52,18 46,6 32,6 Z M24,20 h4 M36,20 h4'],
    ['decloak', 'M32,6 C18,6 12,18 12,34 L20,30 L26,40 L32,30 L38,40 L44,30 L52,34 C52,18 46,6 32,6 Z'],
    ['veil', 'M6,34 C16,18 48,18 58,34 M6,34 C16,50 48,50 58,34 M10,52 L54,10'],
    ['shrink_hand', 'M10,34 H38 M30,26 L38,34 L30,42 M46,12 V44 M54,12 V44'],
    ['cull', 'M10,12 H40 V30 H10 Z M16,38 H46 V56 H16 Z M52,20 L58,26 L52,32'],
    ['retaliate', 'M10,30 L30,10 M22,10 H32 V20 M54,10 L34,30 M42,30 H32 V20'],
    ['ward', 'M32,4 L50,11 V22 C50,31 40,35 32,38 C24,35 14,31 14,22 V11 Z M24,20 L30,26 L41,14'],
    ['drain', 'M36,4 L22,22 H32 L28,36 L44,16 H34 Z M8,34 H20 M46,34 H58'],
    ['discard', 'M14,8 H38 V32 H14 Z M42,12 L56,6 M44,20 L58,18 M42,28 L54,34'],
    ['silence', 'M10,14 H22 L34,6 V34 L22,26 H10 Z M40,12 L56,28 M56,12 L40,28'],
    ['reveal', 'M4,20 C14,6 50,6 60,20 C50,34 14,34 4,20 Z M32,13 m-6,7 a6,6 0 1,0 12,0 a6,6 0 1,0 -12,0'],
    ['extra_pitch', 'M8,30 L20,12 L32,30 M26,30 L38,12 L50,30 M12,34 H46'],
    ['refresh', 'M50,18 A18,18 0 1,0 46,32 M50,6 V18 H38'],
    ['tutor', 'M10,8 H40 V32 H10 Z M16,16 H34 M16,24 H28 M44,20 L56,20 M50,14 L56,20 L50,26'],
    ['root', 'M32,4 V24 M20,24 H44 M24,24 L18,36 M32,24 V36 M40,24 L46,36'],
    ['ram', 'M8,32 H40 M32,22 L44,32 L32,42 M48,18 V46'],
    ['overgrow', 'M32,48 V26 M32,34 L22,24 M32,30 L42,20 M20,48 H44 M22,24 C18,18 26,14 28,20 M42,20 C46,14 38,10 36,16'],
    ['deploy_drone', 'M32,10 L44,22 L32,34 L20,22 Z M32,22 V44 M24,46 H40'],
    ['sacrifice', 'M32,10 L44,22 L32,34 L20,22 Z M12,40 L22,34 M52,40 L42,34 M32,50 V40'],
    ['blink', 'M10,30 C20,30 18,10 32,10 C46,10 44,30 54,30 M48,24 L54,30 L46,34'],
    ['pull_area', 'M6,8 L24,20 L6,32 M58,8 L40,20 L58,32 M32,20 m-3,0 a3,3 0 1,0 6,0 a3,3 0 1,0 -6,0'],
    ['extra_range', 'M6,20 H58 M50,12 L58,20 L50,28 M14,14 V26 M26,14 V26 M38,14 V26'],
    ['survive', 'M32,34 C14,22 14,8 24,8 C28,8 31,11 32,14 C33,11 36,8 40,8 C50,8 50,22 32,34 M24,20 H40'],
    ['recycle', 'M14,20 A16,12 0 0 1 44,12 M44,6 V14 H36 M50,20 A16,12 0 0 1 20,28 M20,34 V26 H28'],
    ['recall', 'M18,28 A14,14 0 1 0 18,12 M12,6 V14 H20 M32,14 V22 L38,26'],
    ['foresight', 'M6,20 C16,6 48,6 58,20 C48,34 16,34 6,20 Z M32,20 m-6,0 a6,6 0 1,0 12,0 a6,6 0 1,0 -12,0'],
    ['pull', 'M8,20 H44 M36,12 L46,20 L36,28 M54,8 V32'],
    ['push', 'M20,20 H56 M28,12 L18,20 L28,28 M8,8 V32'],
    ['swap', 'M10,14 H50 M42,7 L52,14 L42,21 M54,28 H14 M22,21 L12,28 L22,35'],
    ['anchor', 'M32,6 V30 M24,13 H40 M14,24 C16,34 26,36 32,32 C38,36 48,34 50,24'],
    ['place_trap', 'M32,6 L40,20 L32,34 L24,20 Z M32,13 V27 M25,20 H39'],
    ['damage', 'M6,34 L24,20 L18,18 L40,6 L34,18 L40,20 L58,34 M32,20 V34'],
    ['cancel', 'M18,8 L46,32 M46,8 L18,32 M32,20 m-14,0 a14,14 0 1,0 28,0 a14,14 0 1,0 -28,0'],
    ['reduce_damage', 'M32,4 L50,11 V22 C50,31 40,35 32,38 C24,35 14,31 14,22 V11 Z'],
    ['heal', 'M32,6 V34 M18,20 H46'],
    ['gain_energy', 'M36,4 L22,22 H32 L28,36 L44,16 H34 Z'],
    ['retreat', 'M50,20 H14 M24,10 L12,20 L24,30 M52,8 V32'],
    ['extra_move', 'M8,20 H50 M40,10 L52,20 L40,30 M8,10 H28 M8,30 H28'],
    ['claim_tile', 'M32,4 L50,13 V27 L32,36 L14,27 V13 Z M32,12 L42,17 V23 L32,28 L22,23 V17 Z'],
    ['claim_adjacent', 'M32,4 L50,13 V27 L32,36 L14,27 V13 Z M32,12 L42,17 V23 L32,28 L22,23 V17 Z'],
    ['neutralize_tile', 'M32,4 L50,13 V27 L32,36 L14,27 V13 Z M20,20 H44'],
    ['neutralize_adjacent', 'M32,4 L50,13 V27 L32,36 L14,27 V13 Z M20,20 H44'],
    ['flip_adjacent', 'M32,4 L50,13 V27 L32,36 L14,27 V13 Z M22,14 L42,26 M42,14 L22,26'],
    ['draw', 'M14,8 H38 V32 H14 Z M22,4 H46 V28'],
    ['draw_self', 'M14,8 H38 V32 H14 Z M22,4 H46 V28'],
    ['destroy_equipment', 'M16,30 L34,12 M30,8 L40,18 M12,34 L20,26'],
];
const ITEM = 'M12,14 H52 V30 H12 Z M22,14 V8 H42 V14 M12,22 H52';

const illustration = computed(() => cardIllustration(props.card.id));
const icon = computed(() => cardIcon(props.card.id));
const glyph = computed(() => {
    for (const [type, d] of GLYPHS) if (props.card.effect_types.includes(type)) return d;
    return props.card.type === 'item' ? ITEM : 'M32,6 L56,34 H8 Z';
});
/** The kind of play a card is, from what it does: it picks the texture behind the glyph. */
const BOARD = [
    'extra_move',
    'extra_range',
    'blink',
    'pull',
    'push',
    'swap',
    'pull_area',
    'claim_tile',
    'claim_adjacent',
    'flip_adjacent',
    'neutralize_tile',
    'neutralize_adjacent',
    'place_trap',
    'root',
    'retreat',
    'deploy_drone',
    'sacrifice',
    'overgrow',
    'ram',
];
const MIND = [
    'draw',
    'draw_self',
    'foresight',
    'recall',
    'recycle',
    'cancel',
    'discard',
    'silence',
    'reveal',
    'extra_pitch',
    'refresh',
    'tutor',
    'cloak',
    'decloak',
    'veil',
    'shrink_hand',
    'renown',
    'spend_renown',
    'forecast',
    'cull',
];
const COIN = ['gain_energy', 'drain', 'destroy_equipment', 'steal_equipment', 'charge_all', 'deferred_energy', 'bounty', 'dig'];
const texture = computed<'board' | 'mind' | 'coin' | 'strike'>(() => {
    const t = props.card.effect_types;
    const first = t.find((e) => BOARD.includes(e) || MIND.includes(e) || COIN.includes(e));
    if (!first) return 'strike';
    return BOARD.includes(first) ? 'board' : MIND.includes(first) ? 'mind' : 'coin';
});
const tint = computed(() => ({ action: '#22d3ee', reaction: '#e879f9', item: '#34d399' })[props.card.type]);
</script>

<template>
    <img v-if="illustration" :src="illustration" alt="" class="h-12 w-full object-cover" loading="lazy" data-testid="card-illustration" />
    <svg v-else viewBox="0 0 64 40" class="h-12 w-full" aria-hidden="true">
        <defs>
            <pattern :id="`g-${card.id}`" width="8" height="8" patternUnits="userSpaceOnUse">
                <path d="M8,0 H0 V8" fill="none" :stroke="tint" stroke-opacity="0.12" stroke-width="0.5" />
            </pattern>
            <mask v-if="icon" :id="`m-${card.id}`" maskUnits="userSpaceOnUse" x="0" y="0" width="64" height="40">
                <image :href="icon" x="14" y="2" width="36" height="36" />
            </mask>
        </defs>
        <rect width="64" height="40" :fill="`url(#g-${card.id})`" />
        <g :stroke="tint" stroke-opacity="0.2" stroke-width="0.7" fill="none" data-testid="card-texture" :data-texture="texture">
            <template v-if="texture === 'board'"><path d="M6,34 l5,-3 l5,3 v6 M20,30 l5,-3 l5,3 M40,36 l5,-3 l5,3 v6 M52,26 l5,-3 l5,3" /></template>
            <template v-else-if="texture === 'mind'">
                <path d="M-6,40 A26,26 0 0 1 20,14 M-6,40 A36,36 0 0 1 30,4 M58,0 A24,24 0 0 1 66,22 M52,0 A34,34 0 0 1 66,30" />
            </template>
            <template v-else-if="texture === 'coin'">
                <circle cx="54" cy="8" r="10" />
                <circle cx="54" cy="8" r="6" />
                <circle cx="8" cy="34" r="7" />
                <path d="M2,6 H22 M2,12 H14" />
            </template>
            <template v-else><path d="M0,40 L14,0 M10,40 L24,0 M54,40 L68,0 M44,40 L58,0" /></template>
        </g>
        <rect
            v-if="icon"
            width="64"
            height="40"
            :fill="tint"
            :mask="`url(#m-${card.id})`"
            data-testid="card-icon"
            :style="{ filter: `drop-shadow(0 0 1.5px ${tint})` }"
        />
        <path
            v-else
            :d="glyph"
            fill="none"
            :stroke="tint"
            stroke-width="2.2"
            stroke-linecap="round"
            stroke-linejoin="round"
            style="filter: drop-shadow(0 0 3px currentColor)"
            :style="{ color: tint }"
        />
    </svg>
</template>
