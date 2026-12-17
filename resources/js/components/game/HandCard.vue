<script setup lang="ts">
import type { CardDef, CardOptions } from '@/types/game';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { computed, ref } from 'vue';
import CardFace from './CardFace.vue';

const props = defineProps<{ card: CardDef; options: CardOptions; selected: boolean; canPitch?: boolean; signature?: boolean; hotkey?: number }>();
defineEmits<{ pick: []; pitch: [] }>();

/** Unplayable only because of when it is (not your phase, a Reaction, someone else's turn): the card stays readable. */
const soft = computed(() => !props.options.playable && /phase|Reaction is played|turn|Waiting|struggle|answer/i.test(props.options.reason ?? ''));
/** a Reaction in your hand when nothing is asking for one: greyed out, so it does not look like something to play now */
const idleReaction = computed(() => props.card.type === 'reaction' && !props.options.playable);

/** The full-size card, opened by the eye (never by tapping the card, which plays it). */
const viewing = ref(false);
</script>

<template>
    <div
        class="relative flex w-40 shrink-0 snap-start flex-col gap-1 lg:w-[clamp(8.5rem,17vh,11rem)]"
        :title="options.playable ? undefined : (options.reason ?? '')"
    >
        <button
            type="button"
            :disabled="!options.playable"
            :aria-keyshortcuts="hotkey ? String(hotkey) : undefined"
            class="relative block w-full rounded-[3.5cqw] text-left transition disabled:pointer-events-none"
            :class="[
                options.playable
                    ? 'hover:z-20 hover:-translate-y-2 hover:scale-110'
                    : idleReaction
                      ? 'opacity-50 grayscale'
                      : soft
                        ? 'opacity-85'
                        : 'opacity-50',
                selected ? '-translate-y-2 ring-2 ring-cyan-300' : '',
            ]"
            @click="$emit('pick')"
        >
            <span
                v-if="hotkey"
                class="hud-num absolute -left-1.5 -top-2 z-10 rounded-sm bg-slate-700 px-1.5 text-[11px] text-slate-200"
                aria-hidden="true"
                >{{ hotkey }}</span
            >
            <CardFace :card="card" as="div" />
            <span
                v-if="!options.playable && !soft && options.reason"
                class="absolute inset-x-1 bottom-8 rounded-sm bg-slate-950/90 px-1 py-0.5 text-[10px] italic leading-tight text-rose-300"
                >{{ options.reason }}</span
            >
        </button>
        <button
            type="button"
            class="absolute right-1 top-1 z-10 flex h-6 w-6 items-center justify-center rounded-full bg-slate-950/80 text-slate-200 ring-1 ring-slate-500 hover:bg-slate-800"
            :aria-label="`View ${card.name} full size`"
            data-testid="view-card"
            @click.stop="viewing = true"
        >
            <svg
                viewBox="0 0 24 24"
                class="h-4 w-4"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                <circle cx="12" cy="12" r="3" />
            </svg>
        </button>
        <Dialog v-model:open="viewing">
            <DialogContent class="w-[26rem] max-w-[92vw] border-slate-700 bg-slate-950 p-6 pt-8 text-slate-100">
                <DialogTitle class="sr-only">{{ card.name }}</DialogTitle>
                <DialogDescription class="sr-only">Card details</DialogDescription>
                <div data-testid="card-dialog"><CardFace :card="card" /></div>
            </DialogContent>
        </Dialog>
        <button
            v-if="card.pitch > 0"
            type="button"
            data-testid="pitch"
            :disabled="!canPitch"
            :title="
                canPitch ? `Discard this card to gain ${card.pitch} Energy` : 'Pitch one card on your turn, and one more when asked to answer a card'
            "
            class="rounded border border-fuchsia-400/60 bg-fuchsia-950 px-2 py-1 text-xs font-semibold text-fuchsia-50 enabled:hover:bg-fuchsia-900 disabled:opacity-40"
            @click="$emit('pitch')"
        >
            Pitch +{{ card.pitch }}⚡
        </button>
        <span v-else-if="signature" class="px-2 py-0.5 text-[11px] font-semibold text-amber-300">★ Signature</span>
        <span v-else class="px-2 py-0.5 text-[11px] text-slate-400">can't be pitched</span>
    </div>
</template>
