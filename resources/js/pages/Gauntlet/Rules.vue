<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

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
    };
}>();
</script>

<template>
    <Head title="Gauntlet rules" />
    <SiteLayout>
        <div class="mx-auto max-w-3xl space-y-8 px-4 py-10" data-testid="gauntlet-rules">
            <header>
                <h1 class="text-4xl font-bold uppercase tracking-wider">How the Gauntlet works</h1>
                <p class="mt-3 text-lg text-slate-300">
                    A solo auto-battler. You build a team between fights; the fights play themselves. Lose a fight and you lose health. Survive
                    {{ rules.rounds }} rounds and you win the run.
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
                        A <strong>Coach</strong> changes how you decide: free rerolls, scouting the next opponent, test fights, extra board slots, or
                        weakening what you fight.
                    </li>
                    <li>
                        A <strong>Sponsor</strong> changes your money (starting gold, interest, win bonuses, discounts) and sometimes gears up your
                        whole team.
                    </li>
                </ul>
            </section>

            <section class="space-y-2">
                <h2 class="text-2xl font-bold uppercase tracking-wide">A round</h2>
                <ol class="list-decimal space-y-1 pl-5 text-slate-300">
                    <li>
                        <strong>Shop.</strong> {{ rules.shopSize }} units are on offer. Buy one for its tier in gold, or pay {{ rules.rerollCost }} to
                        reroll the shop. Bought units wait on a bench of {{ rules.bench }}.
                    </li>
                    <li>
                        <strong>Level up.</strong> Pay {{ rules.xpCost }} gold for {{ rules.xpBought }} experience; every round also gives experience
                        by itself. A higher level means a bigger board and better units in the shop (level {{ rules.startLevel }} to
                        {{ rules.maxLevel }}).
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
                    <li>
                        <strong>Place.</strong> Put units on your half of the hex board, and from round 3 build barricade walls on tile edges.
                        Placement decides a lot of fights.
                    </li>
                    <li>
                        <strong>Fight.</strong> Both boards fight automatically against a bot team or a saved ghost of someone's earlier team. You
                        lose health for each enemy unit left standing.
                    </li>
                    <li>
                        <strong>Earn.</strong> {{ rules.income }} gold a round, plus 1 gold of interest for every {{ rules.interestPer }} you hold (up
                        to {{ rules.maxInterest }}), plus bonus gold for winning or losing several fights in a row.
                    </li>
                </ol>
                <p class="text-slate-300">
                    You start with {{ rules.startHp }} health and {{ rules.startGold }} gold. Selling a unit gives back everything it cost.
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
