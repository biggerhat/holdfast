<script setup lang="ts">
import ItemIcon from '@/components/gauntlet/ItemIcon.vue';
import ShopPanel from '@/components/gauntlet/ShopPanel.vue';
import type { RunState, TraitInfo, UnitInfo } from '@/types/gauntlet';
import { onMounted, ref } from 'vue';

/**
 * The shop. On a wide screen it docks at the bottom of the screen above the action bar (as autobattlers keep theirs), with
 * the board still in view and in reach: buy, place, buy again. On a phone it is a dialog sheet. It opens after every round
 * and from the Shop button; Done, Esc and (as a dialog) the backdrop close it.
 */
const props = defineProps<{
    run: RunState;
    units: Record<string, UnitInfo>;
    traitInfo: Record<string, TraitInfo>;
    over: boolean;
    docked?: boolean;
}>();
const SLOT_LABEL = { weapon: 'Weapon', armor: 'Armor', accessory: 'Accessory' } as const;
/** what the last fight dropped (a boss beaten, a rival knocked out), shown first: it is the round's reward */
const spoils = () => props.run.loot.filter((l) => l.items.length || l.sold.length);
const emit = defineEmits<{ close: []; buy: [slot: number]; reroll: []; lock: []; xp: []; inspect: [unit: string] }>();
const dialog = ref<HTMLDialogElement | null>(null);
onMounted(() => {
    if (!props.docked) dialog.value?.showModal();
});
/** a click on the backdrop (the dialog element itself, outside its box) closes it */
const onClick = (e: MouseEvent) => {
    if (e.target === dialog.value) emit('close');
};
</script>

<template>
    <component
        :is="docked ? 'section' : 'dialog'"
        ref="dialog"
        :class="
            docked
                ? 'border-b border-slate-700 pb-2 text-slate-100'
                : 'mb-0 mt-auto max-h-[88vh] w-full max-w-none overflow-y-auto rounded-t-xl border border-fuchsia-400/50 bg-slate-950 p-3 text-slate-100 backdrop:bg-black/70 sm:m-auto sm:w-[min(70rem,calc(100vw-1rem))] sm:rounded-lg sm:p-4'
        "
        aria-label="Shop"
        data-testid="shop-dialog"
        :data-sell-zone="docked ? '' : undefined"
        @close="emit('close')"
        @click="onClick"
    >
        <div v-if="!docked" class="flex items-center justify-between gap-3">
            <h2 class="text-lg font-bold uppercase tracking-wide text-fuchsia-300">Round {{ run.round }} shop</h2>
            <span class="hud-num text-xl text-amber-300" aria-label="Gold" data-testid="shop-gold">{{ run.gold }}g</span>
        </div>
        <section
            v-if="spoils().length"
            class="mt-2 rounded-md border border-amber-300/60 bg-amber-950/30 p-2"
            aria-label="Spoils"
            data-testid="shop-spoils"
        >
            <div v-for="(l, i) in spoils()" :key="i" :class="{ 'mt-2': i > 0 }">
                <h3 class="text-xs font-bold uppercase tracking-wider text-amber-300">Spoils from {{ l.from }}</h3>
                <ul class="mt-1 flex flex-wrap gap-1.5">
                    <li
                        v-for="(id, j) in l.items"
                        :key="`${id}-${j}`"
                        class="max-w-xs rounded-sm border border-amber-300/40 bg-slate-900 px-2 py-1 text-xs"
                        :data-spoil="id"
                    >
                        <ItemIcon :id="id" :size="16" class="mr-1 text-amber-200" />
                        <span class="font-bold text-slate-100">{{ run.itemInfo[id].name }}</span>
                        <span class="ml-1 text-slate-300">{{ SLOT_LABEL[run.itemInfo[id].slot] }}</span>
                        <span class="block text-slate-300">{{ run.itemInfo[id].text }}</span>
                    </li>
                </ul>
                <p v-if="l.items.length" class="mt-1 text-xs text-amber-100">In your stash: put them on from the Items tray beside the board.</p>
                <p v-if="l.sold.length" class="mt-1 text-xs text-amber-100">
                    Your stash was full, so {{ l.sold.map((id) => run.itemInfo[id].name).join(', ') }} sold for {{ run.itemRules.sell }} gold each.
                </p>
            </div>
        </section>
        <ShopPanel
            compact
            :class="docked ? '' : 'mt-2'"
            :run="run"
            :units="units"
            :trait-info="traitInfo"
            :over="over"
            @buy="(slot) => emit('buy', slot)"
            @reroll="emit('reroll')"
            @lock="emit('lock')"
            @xp="emit('xp')"
            @inspect="(unit) => emit('inspect', unit)"
        >
            <template v-if="docked" #actions>
                <button
                    type="button"
                    class="rounded-sm border border-slate-600 px-3 py-1 text-xs uppercase hover:bg-slate-800"
                    data-testid="shop-done"
                    @click="emit('close')"
                >
                    Hide shop
                </button>
            </template>
        </ShopPanel>
        <div v-if="!docked" class="mt-2 flex items-center justify-between gap-3 border-t border-slate-700 pt-2">
            <span class="hidden text-xs text-slate-300 sm:inline">1-5 buy · R reroll · K lock the shop · L level up · B reopens this</span>
            <button
                type="button"
                class="ml-auto rounded-sm bg-fuchsia-400 px-5 py-2 text-sm font-bold uppercase text-slate-950 hover:bg-fuchsia-300"
                data-testid="shop-done"
                autofocus
                @click="emit('close')"
            >
                Done
            </button>
        </div>
    </component>
</template>
