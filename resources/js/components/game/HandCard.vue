<script setup lang="ts">
import type { CardDef, CardOptions } from '@/types/game';
import { computed, ref } from 'vue';
import CardArt from './CardArt.vue';
import CardFace from './CardFace.vue';
import KeywordText from './KeywordText.vue';

const props = defineProps<{ card: CardDef; options: CardOptions; selected: boolean; canPitch?: boolean; signature?: boolean; hotkey?: number }>();
defineEmits<{ pick: []; pitch: [] }>();

const accent = computed(() => ({ action: 'border-cyan-400/80', reaction: 'border-fuchsia-400/80', item: 'border-emerald-400/70' })[props.card.type]);
const target = computed(() => ({ none: '', self: 'Self', enemy: 'Enemy', tile: 'Tile' })[props.card.target]);
/** Unplayable only because of when it is (not your phase, a Reaction, someone else's turn): the card stays readable. */
const soft = computed(() => !props.options.playable && /phase|Reaction is played|turn|Waiting|struggle|answer/i.test(props.options.reason ?? ''));

// the full card, enlarged beside the hand (which scrolls, so it is drawn on the page rather than inside it)
const el = ref<HTMLElement | null>(null);
const zoom = ref<{ left: number; top?: number; bottom?: number } | null>(null);
function showZoom() {
    const r = el.value?.getBoundingClientRect();
    if (!r) return;
    const left = Math.max(8, Math.min(window.innerWidth - 264, r.left + r.width / 2 - 128));
    zoom.value = r.top > 340 ? { left, bottom: window.innerHeight - r.top + 8 } : { left, top: r.bottom + 8 };
}
const hideZoom = () => (zoom.value = null);
</script>

<template>
    <div
        class="flex w-36 shrink-0 flex-col gap-1"
        :title="options.playable ? undefined : (options.reason ?? '')"
        @mouseenter="showZoom"
        @mouseleave="hideZoom"
    >
        <button
            ref="el"
            type="button"
            :disabled="!options.playable"
            :aria-keyshortcuts="hotkey ? String(hotkey) : undefined"
            class="relative flex h-[13rem] w-36 flex-col gap-1 rounded-sm border-2 bg-slate-900 p-2 text-left text-slate-100 transition disabled:pointer-events-none"
            :class="[
                accent,
                options.playable ? 'hover:-translate-y-1 hover:bg-slate-800' : soft ? 'opacity-85' : 'opacity-50',
                selected ? '-translate-y-2 ring-2 ring-cyan-300' : '',
            ]"
            @click="$emit('pick')"
            @focus="showZoom"
            @blur="hideZoom"
        >
            <span
                class="absolute -right-2 -top-2 flex h-7 w-7 items-center justify-center rounded-full bg-cyan-400 text-sm font-bold text-slate-950"
                >{{ card.cost }}</span
            >
            <span
                v-if="hotkey"
                class="hud-num absolute -left-1.5 -top-2 rounded-sm bg-slate-700 px-1.5 text-[11px] text-slate-200"
                aria-hidden="true"
                >{{ hotkey }}</span
            >
            <CardArt :card="card" class="-mx-0.5 mt-0.5 rounded-sm bg-slate-950/60" />
            <span class="pr-4 text-base font-bold leading-tight tracking-wide">{{ card.name }}</span>
            <span class="text-[11px] uppercase tracking-wide text-slate-400">
                {{ card.type }}<template v-if="target"> · {{ target }}</template
                ><template v-if="card.range"> · range {{ card.range }}</template>
            </span>
            <span class="line-clamp-4 text-xs leading-snug text-slate-300"><KeywordText :text="card.text" /></span>
            <span v-if="!options.playable && options.reason" class="mt-auto text-[11px] italic text-rose-300">{{ options.reason }}</span>
        </button>
        <Teleport to="body">
            <div
                v-if="zoom"
                class="pointer-events-none fixed z-50 w-64"
                :style="{
                    left: zoom.left + 'px',
                    top: zoom.top !== undefined ? zoom.top + 'px' : undefined,
                    bottom: zoom.bottom !== undefined ? zoom.bottom + 'px' : undefined,
                }"
                data-testid="card-zoom"
            >
                <CardFace :card="card" as="div" class="shadow-[0_0_30px_rgba(0,0,0,0.6)]" />
            </div>
        </Teleport>
        <button
            v-if="card.pitch > 0"
            type="button"
            data-testid="pitch"
            :disabled="!canPitch"
            :title="
                canPitch ? `Discard this card to gain ${card.pitch} Energy` : 'Pitch one card on your turn, and one more when asked to answer a card'
            "
            class="rounded border border-fuchsia-400/60 bg-fuchsia-950 px-2 py-0.5 text-[11px] font-semibold text-fuchsia-100 enabled:hover:bg-fuchsia-900 disabled:opacity-40"
            @click="$emit('pitch')"
        >
            Pitch +{{ card.pitch }}⚡
        </button>
        <span v-else-if="signature" class="px-2 py-0.5 text-[11px] font-semibold text-amber-300">★ Signature</span>
        <span v-else class="px-2 py-0.5 text-[11px] text-slate-400">can't be pitched</span>
    </div>
</template>
