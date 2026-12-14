<script setup lang="ts">
import ItemIcon from '@/components/gauntlet/ItemIcon.vue';
import type { Held, ItemSlot, RunState } from '@/types/gauntlet';

/**
 * Items you hold but nobody wears (pick one, then a unit to put it on), and the three slots of the unit you have picked up
 * (pick a worn item to take it off again).
 */
const props = defineProps<{ run: RunState; selectedItem: number | null; unit: Held | null; unitName: string | null; disabled: boolean }>();
const emit = defineEmits<{ pick: [index: number]; sell: [index: number]; unequip: [slot: ItemSlot] }>();
const SLOTS: ItemSlot[] = ['weapon', 'armor', 'accessory'];
const info = (id: string) => props.run.itemInfo[id];
const SLOT_LABEL: Record<ItemSlot, string> = { weapon: 'Weapon', armor: 'Armor', accessory: 'Accessory' };
</script>

<template>
    <div data-testid="item-tray">
        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">
            Items
            <span class="ml-2 normal-case tracking-normal text-slate-300">{{ run.stash.length }} / {{ run.itemRules.stash }} unworn</span>
        </h2>
        <p
            v-for="(l, i) in run.loot"
            :key="`loot-${i}`"
            class="mt-1 rounded-sm border border-amber-300/60 bg-amber-950/40 px-2 py-1 text-xs text-amber-100"
            data-testid="loot"
        >
            <strong class="text-amber-300">Spoils from {{ l.from }}:</strong>
            {{ [...l.items, ...l.sold].map((id) => info(id).name).join(', ')
            }}<template v-if="l.sold.length"> ({{ l.sold.length }} sold for {{ run.itemRules.sell }} gold each: the stash was full)</template>
        </p>
        <p v-if="run.stash.length === 0 && !unit" class="mt-1 text-xs text-slate-300">
            Items are not sold in the shop: beating a boss drops {{ run.itemRules.bossDrops }}, and knocking a rival out of the run drops
            {{ run.itemRules.knockoutDrops }}. Pick one, then a unit, to put it on: a unit wears a weapon, an armor and an accessory.
        </p>
        <ul v-if="run.stash.length" class="mt-1 flex flex-wrap gap-1.5" data-testid="stash">
            <li v-for="(id, i) in run.stash" :key="`${id}-${i}`">
                <button
                    type="button"
                    class="flex items-center gap-2 rounded-md border px-2 py-1 text-left text-xs hover:bg-slate-800 disabled:opacity-40"
                    :class="selectedItem === i ? 'border-white bg-slate-800' : 'border-slate-600 bg-slate-900'"
                    :disabled="disabled"
                    :aria-pressed="selectedItem === i"
                    :data-stash="i"
                    @click="emit('pick', i)"
                >
                    <ItemIcon :id="id" :size="22" class="text-amber-200" />
                    <span>
                        <span class="block font-bold text-slate-100">{{ info(id).name }}</span>
                        <span class="block text-[11px] text-slate-300">{{ SLOT_LABEL[info(id).slot] }}</span>
                    </span>
                </button>
            </li>
        </ul>
        <p v-if="selectedItem !== null && run.stash[selectedItem]" class="mt-1 text-xs text-slate-200" data-testid="item-hint">
            {{ info(run.stash[selectedItem]).text }} Pick a unit to put it on,
            <button type="button" class="underline hover:text-white" :disabled="disabled" data-testid="sell-item" @click="emit('sell', selectedItem)">
                or sell it for {{ run.itemRules.sell }} gold</button
            >.
        </p>
        <div v-if="unit" class="mt-2 rounded-md border border-slate-700 bg-slate-900 p-2" data-testid="worn">
            <p class="text-xs font-bold text-slate-100">{{ unitName }} wears</p>
            <ul class="mt-1 grid gap-1 sm:grid-cols-3">
                <li v-for="slot in SLOTS" :key="slot" class="text-xs">
                    <button
                        v-if="unit.items?.[slot]"
                        type="button"
                        class="w-full rounded-sm border border-slate-600 px-2 py-1 text-left hover:bg-slate-800 disabled:opacity-40"
                        :disabled="disabled || run.stash.length >= run.itemRules.stash"
                        :data-unequip="slot"
                        :title="`${info(unit.items[slot]!).text} Click to take it off.`"
                        @click="emit('unequip', slot)"
                    >
                        <span class="block text-[11px] uppercase text-slate-300">{{ SLOT_LABEL[slot] }}</span>
                        <span class="flex items-center gap-1.5 font-bold text-slate-100"
                            ><ItemIcon :id="unit.items[slot]!" :size="16" class="text-amber-200" />{{ info(unit.items[slot]!).name }}</span
                        >
                    </button>
                    <span v-else class="block rounded-sm border border-dashed border-slate-700 px-2 py-1 text-slate-300">
                        <span class="block text-[11px] uppercase">{{ SLOT_LABEL[slot] }}</span>
                        <span class="block">empty</span>
                    </span>
                </li>
            </ul>
        </div>
    </div>
</template>
