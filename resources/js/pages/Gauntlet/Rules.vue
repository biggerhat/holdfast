<script setup lang="ts">
import { DIFFICULTY_TEXT } from '@/lib/gauntlet';
import type { Difficulty } from '@/types/gauntlet';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

interface Entry {
    name: string;
    text: string;
    flavor?: string | null;
}

defineProps<{
    rules: {
        startHp: number;
        startGold: number;
        startLevel: number;
        maxLevel: number;
        rounds: number;
        shopSize: number;
        bench: number;
        rerollCost: number;
        xpCost: number;
        xpBought: number;
        income: number;
        interestPer: number;
        maxInterest: number;
        odds: Record<string, number[]>;
        upgrades: Record<string, number>;
        bossEvery: number;
        eventFrom: number;
        eventEvery: number;
        relicChoices: number;
        skipGold: number;
        players: number;
        difficulties: Record<Difficulty, { income_penalty: number; stars_pct: number }>;
        augmentRounds: number[];
        bossDrops: number;
        knockoutDrops: number;
        stashSize: number;
        itemSell: number;
    };
    lists: {
        coaches: Entry[];
        sponsors: Entry[];
        modifiers: Entry[];
        augments: Entry[];
        items: { slot: string; list: Entry[] }[];
    };
}>();
const rounds = (list: number[]) => list.join(', ').replace(/, (\d+)$/, ' and $1');
const slotTitle: Record<string, string> = { weapon: 'Weapons', armor: 'Armor', accessory: 'Accessories' };
</script>

<template>
    <Head title="Gauntlet rules" />
    <SiteLayout>
        <div class="mx-auto max-w-3xl space-y-8 px-4 py-10" data-testid="gauntlet-rules">
            <header>
                <h1 class="text-4xl font-bold uppercase tracking-wider">How the Gauntlet works</h1>
                <p class="mt-3 text-lg text-slate-300">
                    An auto-battler for one player at a table of {{ rules.players }}. You build a team between fights; the fights play themselves.
                    Lose a fight and you lose health. Be the last one standing, or survive {{ rules.rounds }} rounds, and you win the run.
                </p>
            </header>

            <section class="space-y-2">
                <h2 class="text-2xl font-bold uppercase tracking-wide">Your team</h2>
                <ul class="list-disc space-y-1 pl-5 text-slate-300">
                    <li>
                        A <strong>Commander</strong> is one of the eight Champions. It does not fight: it sets your theme (its units turn up more in
                        your shop, and you start with its cheapest) and buffs your team: more health, attack or speed, and sometimes armor, crits or a
                        trick such as dodging or opening with Energy. From round 10 its buffs are {{ rules.upgrades[10] }}% of what its card says, and
                        from round 20 {{ rules.upgrades[20] }}%.
                    </li>
                    <li>
                        A <strong>Coach</strong> changes how you decide: card flow and tempo (rerolls, experience, board slots), what you know about
                        the next opponent, and how your fights open.
                    </li>
                    <li>
                        A <strong>Sponsor</strong> changes your money (starting gold, interest, win bonuses, discounts) and sometimes gears up your
                        whole team.
                    </li>
                </ul>
                <p class="text-slate-300">Each Coach and Sponsor has one upside and a price, so you choose a style rather than a best pick:</p>
                <div class="grid gap-3 sm:grid-cols-2" data-testid="picks-list">
                    <div>
                        <h3 class="text-sm font-bold uppercase tracking-wider text-fuchsia-300">Coaches</h3>
                        <ul class="mt-1 space-y-1 text-sm text-slate-300">
                            <li v-for="c in lists.coaches" :key="c.name">
                                <strong class="text-slate-100">{{ c.name }}.</strong> {{ c.text }}
                            </li>
                        </ul>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold uppercase tracking-wider text-fuchsia-300">Sponsors</h3>
                        <ul class="mt-1 space-y-1 text-sm text-slate-300">
                            <li v-for="c in lists.sponsors" :key="c.name">
                                <strong class="text-slate-100">{{ c.name }}.</strong> {{ c.text }}
                            </li>
                        </ul>
                    </div>
                </div>
            </section>

            <section class="space-y-2">
                <h2 class="text-2xl font-bold uppercase tracking-wide">A round</h2>
                <ol class="list-decimal space-y-1 pl-5 text-slate-300">
                    <li>
                        <strong>Shop.</strong> {{ rules.shopSize }} units are on offer. Buy one for its tier in gold, or pay {{ rules.rerollCost }} to
                        reroll the shop. Bought units wait on a bench of {{ rules.bench }}. <strong>Lock</strong> the shop (the Lock button, or K) to
                        keep what is left of it for next round; it works once, and a locked unit stays out of everyone else's shop.
                    </li>
                    <li>
                        <strong>Items are not for sale.</strong> Beating a boss drops {{ rules.bossDrops }}, and knocking a rival out of the run drops
                        {{ rules.knockoutDrops }}. See Items below.
                    </li>
                    <li>
                        <strong>Level up.</strong> Pay {{ rules.xpCost }} gold for {{ rules.xpBought }} experience; every round also gives experience
                        by itself. A higher level means a bigger board and better units in the shop (level {{ rules.startLevel }} to
                        {{ rules.maxLevel }}).
                    </li>
                    <li>
                        <strong>Augments.</strong> The rounds that open with a choice of {{ rules.relicChoices }} augments are
                        {{ rounds(rules.augmentRounds) }}. Take one, or {{ rules.skipGold }} gold instead; an augment stays for the run.
                    </li>
                    <li>
                        <strong>Bosses.</strong> Every {{ rules.bossEvery }}th round the opponent is a boss: a strong board with its own strengths,
                        shown above your board. Beat it and pick one of {{ rules.relicChoices }} relics (a bonus for your whole team that lasts the
                        run), or take {{ rules.skipGold }} gold instead.
                    </li>
                    <li>
                        <strong>Camp visitors.</strong> From round {{ rules.eventFrom }}, and every {{ rules.eventEvery }}th round after, someone
                        comes to the camp before the shop opens: pick one of two answers (gold, experience, health, free rerolls or a free unit). The
                        fight waits until you answer.
                    </li>
                    <li><strong>Merge.</strong> Three copies of a unit become one ★ unit, three of those a ★★: much stronger.</li>
                    <li><strong>Place.</strong> Put units on your half of the hex board. The row a unit starts in matters: see Positioning below.</li>
                    <li>
                        <strong>Fight.</strong> Both boards fight automatically against the player the table pairs you with, or a boss. You lose
                        health for each enemy unit left standing. You can open the unit stats at any time, during a fight too.
                    </li>
                    <li>
                        <strong>Earn.</strong> {{ rules.income }} gold a round, plus 1 gold of interest for every {{ rules.interestPer }} you hold (up
                        to {{ rules.maxInterest }}), plus bonus gold for winning or losing several fights in a row.
                    </li>
                </ol>
                <p class="text-slate-300">
                    You start with {{ rules.startHp }} health and {{ rules.startGold }} gold. Selling a unit gives back everything it cost, and any
                    gear it wore.
                </p>
            </section>

            <section class="space-y-2" data-testid="rules-table">
                <h2 class="text-2xl font-bold uppercase tracking-wide">The table</h2>
                <ul class="list-disc space-y-1 pl-5 text-slate-300">
                    <li>
                        {{ rules.players }} players sit at the table: you and {{ rules.players - 1 }} rival companies who each play a real run of
                        their own (they shop, level up and merge like you).
                        <Link :href="route('lore')" class="text-fuchsia-300 underline">The world</Link>
                    </li>
                    <li data-testid="rules-difficulty">
                        <strong>Choose the table when you start.</strong>
                        <span v-for="(d, key) in rules.difficulties" :key="key" class="block">
                            <span class="capitalize" :class="DIFFICULTY_TEXT[key]">{{ key }}</span>: the others earn
                            {{
                                d.income_penalty > 0
                                    ? `${d.income_penalty} gold less than you`
                                    : d.income_penalty < 0
                                      ? `${-d.income_penalty} gold more than you`
                                      : 'what you do'
                            }}
                            a round, and {{ d.stars_pct >= 100 ? 'all' : `about ${d.stars_pct}% of them` }} play for merges.
                        </span>
                    </li>
                    <li>
                        <strong>Everyone draws from one pool.</strong> Each unit has a limited number of copies. A copy in someone's shop or on their
                        board is not in yours, and a player who goes out gives theirs back.
                    </li>
                    <li>
                        Each round the table pairs players off. Lose and you lose health; reach zero and you are out. Everyone's health and record is
                        in the standings.
                    </li>
                    <li>Be the last player standing and the run is won at once. Otherwise survive all {{ rules.rounds }} rounds.</li>
                </ul>
            </section>

            <section class="space-y-2" data-testid="rules-modifier">
                <h2 class="text-2xl font-bold uppercase tracking-wide">The run's rule</h2>
                <p class="text-slate-300">
                    Every run draws one rule that holds for you and everyone you fight, shown at the top of the run page. One of:
                </p>
                <ul class="grid gap-x-4 gap-y-1 text-sm text-slate-300 sm:grid-cols-2">
                    <li v-for="m in lists.modifiers" :key="m.name">
                        <strong class="text-slate-100">{{ m.name }}.</strong> {{ m.text }}
                        <span v-if="m.flavor" class="block text-xs italic text-slate-400">{{ m.flavor }}</span>
                    </li>
                </ul>
            </section>

            <section class="space-y-2" data-testid="rules-augments">
                <h2 class="text-2xl font-bold uppercase tracking-wide">Augments</h2>
                <p class="text-slate-300">Each one changes your economy or your whole team, and many cost you something:</p>
                <ul class="grid gap-x-4 gap-y-1 text-sm text-slate-300 sm:grid-cols-2">
                    <li v-for="a in lists.augments" :key="a.name">
                        <strong class="text-slate-100">{{ a.name }}.</strong> {{ a.text }}
                    </li>
                </ul>
            </section>

            <section class="space-y-2" data-testid="rules-items">
                <h2 class="text-2xl font-bold uppercase tracking-wide">Items</h2>
                <p class="text-slate-300">
                    A unit wears up to three items: one weapon, one armor and one accessory. Items drop: {{ rules.bossDrops }} for beating a boss and
                    {{ rules.knockoutDrops }} for knocking a rival out of the run (an item that finds the stash full is sold). Pick one up in the
                    Items tray under the bench and then the unit to put it on. Putting on a second item of the same slot sends the first back to your
                    stash (it holds {{ rules.stashSize }}). Take an item off to reuse it, or sell it for {{ rules.itemSell }} gold. A merged unit
                    keeps the gear of the copies it came from.
                </p>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div v-for="group in lists.items" :key="group.slot">
                        <h3 class="text-sm font-bold uppercase tracking-wider text-fuchsia-300">{{ slotTitle[group.slot] }}</h3>
                        <ul class="mt-1 space-y-1 text-sm text-slate-300">
                            <li v-for="i in group.list" :key="i.name">
                                <strong class="text-slate-100">{{ i.name }}.</strong> {{ i.text }}
                                <span v-if="i.flavor" class="block text-xs italic text-slate-400">{{ i.flavor }}</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </section>

            <section class="space-y-2" data-testid="rules-positioning">
                <h2 class="text-2xl font-bold uppercase tracking-wide">Positioning</h2>
                <p class="text-slate-300">
                    Your half of the board has three rows. Row 1, nearest the enemy, is the <strong>front</strong>; row 3 is the
                    <strong>back</strong>. A unit's starting row decides the front-row and back-row effects on items: tough gear pays only in front,
                    damage gear only behind. Melee units want to be in front and ranged units behind, but your gear may say otherwise. Some effects
                    shove the nearest enemy back at the start of the fight.
                </p>
            </section>

            <section class="space-y-2">
                <h2 class="text-2xl font-bold uppercase tracking-wide">Traits</h2>
                <p class="text-slate-300">
                    Every unit has two traits: a <strong>role</strong> (Frontline, Ranged, Skirmisher, Support) and a <strong>theme</strong> shared
                    with a Champion. Field two or four <em>different</em> units with a trait and every unit that has it gets stronger. See them all on
                    the <Link :href="route('gauntlet.units')" class="text-cyan-300 underline">units page</Link>.
                </p>
            </section>

            <section class="space-y-2">
                <h2 class="text-2xl font-bold uppercase tracking-wide">What shows in the shop</h2>
                <p class="text-slate-300">The chance of each tier in a shop slot, by level:</p>
                <table class="w-full text-left text-sm" data-testid="odds">
                    <thead class="text-xs uppercase tracking-wide text-slate-400">
                        <tr>
                            <th class="py-1">Level</th>
                            <th v-for="t in 5" :key="t">Tier {{ t }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, level) in rules.odds" :key="level" class="border-t border-slate-800">
                            <td class="hud-num py-1">{{ level }}</td>
                            <td v-for="(p, i) in row" :key="i" class="hud-num" :class="p ? 'text-slate-200' : 'text-slate-500'">{{ p }}%</td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <p class="text-sm text-slate-400">
                <Link :href="route('gauntlet.index')" class="underline hover:text-fuchsia-300">Start a run</Link>
                ·
                <Link :href="route('gauntlet.units')" class="underline hover:text-fuchsia-300">Units and traits</Link>
            </p>
        </div>
    </SiteLayout>
</template>
