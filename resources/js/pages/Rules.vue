<script setup lang="ts">
import TerrainGlyph from '@/components/game/TerrainGlyph.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { GLOSSARY } from '@/lib/glossary';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    rules: {
        startingHand: number;
        maxHandSize: number;
        startingEnergy: number;
        lateSeatTiles: number;
        energyPerTurn: number;
        energyCap: number;
        victoryPercent: number;
        roundLimit: number;
        overloadFrom: number;
        respawnPercent: number;
        reactorEnergy: number;
        wellEnergy: number;
        commsRadius: number;
        mineDamage: number;
        equipmentSlots: number;
        collisionDamage: number;
        tilesLostPerDeath: number;
        boards: { players: number; hexes: number }[];
    };
}>();

const sections = [
    ['start', 'Start here'],
    ['goal', 'The goal'],
    ['build', 'Building your deck'],
    ['modes', 'Game modes & boards'],
    ['turn', 'Your turn'],
    ['energy', 'Energy'],
    ['cards', 'Cards'],
    ['reactions', 'Reactions & Power Struggles'],
    ['board', 'The board'],
    ['traps', 'Traps & equipment'],
    ['forced', 'Pulling and pushing'],
    ['special', 'Special mechanics'],
    ['defeat', 'Being defeated'],
    ['glossary', 'Glossary'],
];
const terrain = [
    { t: 'plain', name: 'Open ground', text: 'Costs 1 to enter. Claim it by stepping on it.' },
    { t: 'forest', name: 'Forest', text: 'Costs 2 to enter, unless you have Light Step. Still claimable.' },
    { t: 'mountain', name: 'Mountain', text: 'Impassable and blocks line of sight. It cannot be claimed.' },
    { t: 'reactor_core', name: 'Reactor Core', text: 'Hold it and you gain extra Energy at the start of every turn.' },
    { t: 'energy_well', name: 'Energy Well', text: 'The first Champion to step here gains extra Energy, once.' },
    { t: 'comms_array', name: 'Communications Array', text: 'Its owner sees hidden enemy traps close to it.' },
] as const;
</script>

<template>
    <Head title="Rules" />
    <SiteLayout>
        <div class="mx-auto flex max-w-6xl gap-10 px-4 py-10">
            <aside class="sticky top-20 hidden h-fit w-52 shrink-0 lg:block">
                <p class="mb-3 text-xs uppercase tracking-widest text-slate-400">On this page</p>
                <ul class="space-y-1 border-l border-slate-800">
                    <li v-for="[id, label] in sections" :key="id">
                        <a
                            :href="`#${id}`"
                            class="-ml-px block border-l border-transparent py-1 pl-3 text-sm text-slate-400 hover:border-cyan-400 hover:text-cyan-300"
                            >{{ label }}</a
                        >
                    </li>
                </ul>
            </aside>

            <article class="min-w-0 max-w-3xl flex-1 space-y-12 [&_h2]:scroll-mt-24 [&_p]:leading-relaxed [&_p]:text-slate-300">
                <header>
                    <h1 class="text-4xl font-bold uppercase tracking-wider">How to play</h1>
                    <p class="mt-3 text-lg">
                        Holdfast is a duel for territory. Walk to claim hexes, play cards to hurt your rivals and protect your ground, and be the
                        first to hold
                        {{ rules.victoryPercent }}% of the board.
                    </p>
                </header>

                <section id="start" class="space-y-3" data-testid="start-here">
                    <h2 class="text-2xl font-bold text-cyan-300">Start here: your first match</h2>
                    <ol class="list-decimal space-y-1.5 pl-6">
                        <li>Press <strong>Practice against a bot</strong> on your dashboard. It teaches as you play.</li>
                        <li>Walk toward the middle: every tile you step on becomes yours.</li>
                        <li>Play a card or two with your Energy, then press <strong>End turn</strong>.</li>
                        <li>When the bot hits you, you get a chance to answer. Pass if you are unsure.</li>
                        <li>Press <strong>Rules</strong> inside a match any time for a one-screen reminder.</li>
                    </ol>
                </section>

                <section id="goal" class="space-y-3">
                    <h2 class="text-2xl font-bold text-cyan-300">The goal</h2>
                    <p>
                        Every tile you step on becomes yours. At the end of any turn, if you own at least
                        <strong>{{ rules.victoryPercent }}%</strong> of the claimable tiles, you win. If every rival is eliminated first, you win by
                        default.
                    </p>
                    <p>
                        <strong>Time and the Overload.</strong> From round {{ rules.overloadFrom }}, whoever holds the fewest tiles at the start of
                        their turn takes 1 damage (2 from ten rounds later), so sitting back stops paying. After round {{ rules.roundLimit }} the
                        match ends: the most tiles wins, then the most Health.
                    </p>
                    <p>Owning a tile and standing on it are different things. Enemies can walk across your ground, and cards can flip tiles back.</p>
                </section>

                <section id="build" class="space-y-3">
                    <h2 class="text-2xl font-bold text-cyan-300">Building your deck</h2>
                    <p>
                        Before the game each player picks three things: a
                        <Link :href="route('characters')" class="text-cyan-300 underline">Champion, a Coach and a Sponsor</Link>. Each contributes 20
                        cards, for a deck of 60.
                    </p>
                    <ul class="list-disc space-y-1 pl-6 text-slate-300">
                        <li>
                            <strong>Champion</strong>: how you interact with the <em>board</em>. Sets your Health, Speed and attack Range, gives you a
                            passive ability and two signature cards, and changes movement, range, tiles, traps and forced movement.
                        </li>
                        <li>
                            <strong>Coach</strong>: how you approach <em>decisions</em>. Card flow, hidden information, tempo, and what your opponent
                            is allowed to answer with.
                        </li>
                        <li><strong>Sponsor</strong>: how you manage <em>resources</em>. Energy, equipment and supplies: yours and your enemy's.</li>
                    </ul>
                    <p>
                        You start with {{ rules.startingHand }} cards. Your two signature cards sit beside your hand and are always available, and
                        cannot be pitched.
                    </p>
                </section>

                <section id="modes" class="space-y-3">
                    <h2 class="text-2xl font-bold text-cyan-300">Game modes &amp; boards</h2>
                    <p>
                        <strong>Teams</strong>: with four players you can play 2 against 2 (seats 1 and 3 against 2 and 4). Teammates add their tiles
                        together towards the win, take turns in turn with the other team, and cannot target, hurt or trigger each other's traps. The
                        match ends when a team reaches the tile goal or the other team is out. Team games are not rated.
                    </p>
                    <p>
                        <strong>Pace</strong>: a game can be Live, Daily (24 hours a decision) or Relaxed (3 days). Signed-in players are emailed when
                        it is their move, and a bot plays on for anyone who runs out of time.
                    </p>
                    <p>
                        <strong>Standard</strong>: everyone picks any Champion, Coach and Sponsor they like, and duplicates are allowed.
                        <strong>Draft</strong>: players take turns in a random order choosing a Champion. The last to pick a Champion picks a Coach
                        first, going back through the order, and the last Coach picker chooses a Sponsor first. Nothing can be picked twice, and every
                        pick is public, so you can counter-pick. There is no timer: groups settle their own pace.
                    </p>
                    <p>
                        <strong>Choose deployment spots</strong> (optional): instead of fixed corners, players take turns, in a random order, picking
                        a start tile on the edge of the board, at least 3 tiles from every other Champion. Picks are public. Once everyone has chosen,
                        the turn order is drawn at random, so choosing first or last does not decide who moves first.
                    </p>
                    <p>
                        Two-player games can be played on a <strong>classic</strong> hexagon, a <strong>corridor</strong>, a <strong>ring</strong>,
                        <strong>ruins</strong>, a walled <strong>fortress</strong> or a <strong>random</strong> board. Each shape changes how the
                        fight flows around terrain.
                    </p>
                </section>

                <section id="turn" class="space-y-4">
                    <h2 class="text-2xl font-bold text-cyan-300">Your turn</h2>
                    <ol class="space-y-3">
                        <li class="rounded-sm border border-slate-800 bg-slate-900/60 p-4">
                            <h3 class="font-bold text-slate-100"><span class="hud-num mr-2 text-cyan-300">1</span>Refresh</h3>
                            <p>
                                Draw back up to {{ rules.maxHandSize }} cards and gain {{ rules.energyPerTurn }} Energy (up to a bank of
                                {{ rules.energyCap }}).
                            </p>
                        </li>
                        <li class="rounded-sm border border-slate-800 bg-slate-900/60 p-4">
                            <h3 class="font-bold text-slate-100"><span class="hud-num mr-2 text-cyan-300">2</span>Move and play</h3>
                            <p>
                                Your Speed is a pool of movement you can spend whenever you like during your turn: walk, play a card, walk again.
                                Forest costs 2 (1 for the Rootwarden), mountains block you, and every tile you enter is claimed.
                            </p>
                            <p class="mt-2">
                                Play Actions and Items by paying their Energy cost. There is no limit on how many, only on what you can afford.
                                Opponents may answer with Reactions.
                            </p>
                        </li>
                        <li class="rounded-sm border border-slate-800 bg-slate-900/60 p-4">
                            <h3 class="font-bold text-slate-100"><span class="hud-num mr-2 text-cyan-300">3</span>End</h3>
                            <p>End your turn. Victory is checked, then the next player's turn begins.</p>
                        </li>
                    </ol>
                </section>

                <section id="energy" class="space-y-3">
                    <h2 class="text-2xl font-bold text-cyan-300">Energy</h2>
                    <p>
                        Energy pays for everything: cards, Reactions and Power Struggle bids. You start with {{ rules.startingEnergy }}, gain
                        {{ rules.energyPerTurn }} each turn, and can hold at most {{ rules.energyCap }}. Unspent Energy carries over, so saving up is
                        allowed, but anything above the cap is lost.
                    </p>
                    <p v-if="rules.lateSeatTiles > 0">
                        <strong>Moving later.</strong> Whoever moves first has a small edge, so each seat after the first starts with
                        {{ rules.lateSeatTiles }} extra tiles beside its start.
                    </p>
                    <p>
                        <strong>Pitching.</strong> Once on your turn you may discard a card from your hand for the Energy printed in its Pitch box.
                        You also get one pitch while an opponent's card is waiting for your answer, so you can afford a Reaction. Signature cards
                        cannot be pitched.
                    </p>
                </section>

                <section id="cards" class="space-y-3">
                    <h2 class="text-2xl font-bold text-cyan-300">Cards</h2>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="rounded-sm border border-cyan-400/50 p-3">
                            <h3 class="font-bold text-cyan-300">Action</h3>
                            <p class="text-sm">Played on your turn. Attacks, extra movement, claiming and pushing.</p>
                        </div>
                        <div class="rounded-sm border border-fuchsia-400/50 p-3">
                            <h3 class="font-bold text-fuchsia-300">Reaction</h3>
                            <p class="text-sm">Played in answer to another card. Block, cancel, retreat, anchor.</p>
                        </div>
                        <div class="rounded-sm border border-emerald-400/50 p-3">
                            <h3 class="font-bold text-emerald-300">Item</h3>
                            <p class="text-sm">Tools: consumables, traps, and equipment that stays in play.</p>
                        </div>
                    </div>
                    <p>
                        Cards that target an enemy have a <strong>Range</strong>, counted in hexes in a straight line of sight (mountains block it).
                        Browse them all in the <Link :href="route('cards')" class="text-cyan-300 underline">card library</Link>.
                    </p>
                </section>

                <section id="reactions" class="space-y-3">
                    <h2 class="text-2xl font-bold text-cyan-300">Reactions &amp; Power Struggles</h2>
                    <p>
                        When a card targets you, play pauses and you get a chance to answer. You can play a Reaction that matches (for example, one
                        that reduces damage), or pass. Nobody can answer an answer: reaction chains do not nest. You get one answer per card: a
                        Reaction, or a Power Struggle, not both.
                    </p>
                    <p>
                        <strong>Contestable</strong> cards also let the target start a <strong>Power Struggle</strong>. You and the attacker take
                        turns raising a bid of Energy. Each bid has to beat the last, and whoever stops loses.
                        <strong>All bids are spent, including the loser's.</strong> The card still happens, but the winner gets a bonus printed on it
                        (often extra damage, or less damage taken).
                    </p>
                    <p><strong>High Stakes</strong> cards start a struggle automatically and offer bigger rewards.</p>
                    <p>
                        <strong>Pitch cards into your bid.</strong> If Energy runs short, discard up to two cards from your hand: each adds its pitch
                        value to your bid. Those cards are gone win or lose. Cards that show a ★ also pay out for you if your bid wins: draw a card,
                        gain 1 Energy or heal 1. Cards you pitch are public, so your opponent can read your hand from them.
                    </p>
                    <p class="rounded-sm border-l-4 border-amber-400 bg-amber-400/5 p-3 text-sm">
                        Tip: bidding can be worth more than the card itself. Hold some Energy back on your opponent's turn.
                    </p>
                </section>

                <section id="board" class="space-y-4">
                    <h2 class="text-2xl font-bold text-cyan-300">The board</h2>
                    <p>The board is a hexagon, and grows with the number of players:</p>
                    <ul class="flex flex-wrap gap-2">
                        <li v-for="b in rules.boards" :key="b.players" class="hud-num rounded-sm border border-slate-700 px-3 py-1 text-sm">
                            {{ b.players }} players · {{ b.hexes }} hexes
                        </li>
                    </ul>
                    <p>Different tiles do different things:</p>
                    <ul class="grid gap-3 sm:grid-cols-2">
                        <li v-for="x in terrain" :key="x.t" class="flex items-center gap-3 rounded-sm border border-slate-800 bg-slate-900/60 p-3">
                            <TerrainGlyph :terrain="x.t" :size="52" class="shrink-0" />
                            <div>
                                <h3 class="font-bold">{{ x.name }}</h3>
                                <p class="text-sm">{{ x.text }}</p>
                            </div>
                        </li>
                    </ul>
                    <p>
                        <strong>Walls</strong> stand on the edge between two tiles, not on a tile. Nobody can walk, be pushed or pulled, ram, or aim a
                        card across a wall (drones fly over them), and a Champion on the far side is not "adjacent" for cards that hit everyone next
                        to you. Jumps, teleports and drones ignore walls, and so does a flying Champion's walking (for 1 extra movement per wall
                        crossed). Cards marked <em>Pierces walls</em> can be aimed across them. Mountains still block sight even for those.
                    </p>
                    <p class="text-sm text-slate-400">
                        Reactor Core: +{{ rules.reactorEnergy }} Energy a turn · Energy Well: +{{ rules.wellEnergy }} Energy once · Communications
                        Array: reveals traps within {{ rules.commsRadius }} hexes.
                    </p>
                    <p>
                        <strong>Structures.</strong> Once a turn you may spend Energy to build on a tile you own. A <strong>Tower</strong> (2) gives
                        +1 Range while your Champion is within 2 tiles of it. A <strong>Depot</strong> (2) pays 1 Energy at the start of your turn. A
                        <strong>Barricade</strong> (1) is a permanent wall on one edge of the tile. Towers and Depots stop working if you lose the
                        tile. Whoever holds that tile can pay what the building cost to <strong>capture</strong> it or <strong>dismantle</strong> it,
                        which uses their build for the turn. You can keep 3 of them standing at once.
                    </p>
                </section>

                <section id="traps" class="space-y-3">
                    <h2 class="text-2xl font-bold text-cyan-300">Traps &amp; equipment</h2>
                    <p>
                        <strong>Traps</strong> are hidden. A <em>Snare</em> stops whoever steps on it, ending their movement for the turn, and a
                        <em>Static Mine</em> deals {{ rules.mineDamage }} damage to whoever steps there. Either one goes off once, then is gone. You
                        can see your own traps. Enemies can only see them with a Communications Array.
                    </p>
                    <p>
                        <strong>Equipment</strong> stays in play (up to {{ rules.equipmentSlots }} items) and gives your Champion a permanent bonus.
                        Some can be charged with Energy, or charges itself each turn, and cashed in later for a larger effect. Some pays Energy every
                        turn, raises how much Energy you can hold, adds item slots, or pays out when you land a big hit or win a Power Struggle.
                        Everyone can see your equipment. Cards like <em>Sabotage</em> destroy it, and <em>Repossession</em> takes it for the thief.
                        <strong>Drones</strong> share the same item slots as equipment.
                    </p>
                </section>

                <section id="forced" class="space-y-3">
                    <h2 class="text-2xl font-bold text-cyan-300">Pulling and pushing</h2>
                    <p>
                        Some cards move other Champions in a straight line. A <strong>pull</strong> drags the target toward the caster and stops
                        beside them. A <strong>push</strong> sends them away, and if they hit a mountain, the edge of the board or another Champion
                        they stop and take <strong>{{ rules.collisionDamage }} damage</strong>. Forced movement does not claim tiles, but does set off
                        traps. <em>Anchor</em> and <em>Phase Shift</em> stop it.
                    </p>
                </section>

                <section id="special" class="space-y-3">
                    <h2 class="text-2xl font-bold text-cyan-300">Special mechanics</h2>
                    <p>
                        Some Champions, Coaches and Sponsors add their own rules. They are public, and the Characters page lists exactly which cards
                        use them.
                    </p>
                    <ul class="list-disc space-y-2 pl-6 text-slate-300">
                        <li>
                            <strong>Drones</strong> (Swarmkeeper): spend movement to launch a drone next to your Champion or another drone, or to move
                            one. A drone blocks its tile for everyone, takes an item slot, and dies to any damaging card with no answer. Some cards
                            measure range from any of your drones.
                        </li>
                        <li>
                            <strong>Immovable and Dug in</strong> (Juggernaut): cannot be pushed, pulled or swapped. If it has not moved, it takes 1
                            less damage, and has +1 Range on its own turn.
                        </li>
                        <li>
                            <strong>Roots and Forest</strong> (Rootwarden): reach along connected owned tiles. Forest on your ground costs you 1 and
                            costs enemies 1 more.
                        </li>
                        <li>
                            <strong>Cloaked and Veiled</strong> (Ghost Operator): a cloaked Champion can only be targeted from next to it. A veiled
                            one hides its hand size and discard pile. Cards played <em>face down</em> show that a card was played, not which.
                        </li>
                        <li>
                            <strong>Renown</strong> (Celebrity General): builds up to 6 and is spent for damage or draws. Challenges are Contestable,
                            and cut the enemy's next draw.
                        </li>
                        <li>
                            <strong>Forecasts</strong> (Machine Oracle): name what the enemy will do on their next turn. If it comes true, you are
                            paid.
                        </li>
                        <li>
                            <strong>Bounties and payouts</strong> (Galaxy Entertainment): Energy on an enemy's head, paid to whoever hurts them next.
                            <strong>Incoming Energy</strong> (Frontier Extraction): Energy that arrives on a later turn.
                        </li>
                    </ul>
                </section>

                <section id="defeat" class="space-y-3">
                    <h2 class="text-2xl font-bold text-cyan-300">Being defeated</h2>
                    <p>
                        At 0 Health your Champion falls. If you can pay the tiles it costs and still keep one, you return at an owned tile with
                        {{ rules.respawnPercent }}% Health. You skip movement that turn and give up {{ rules.tilesLostPerDeath }} tile the first time,
                        and one more for each further fall. If you cannot pay that and keep a tile, you are out of the match.
                    </p>
                </section>

                <section id="glossary" class="space-y-3">
                    <h2 class="text-2xl font-bold text-cyan-300">Glossary</h2>
                    <dl class="grid gap-x-6 gap-y-2 sm:grid-cols-[10rem_1fr]">
                        <template v-for="[term, def] in GLOSSARY" :key="term">
                            <dt class="font-bold text-slate-100">{{ term }}</dt>
                            <dd class="text-slate-300">{{ def }}</dd>
                        </template>
                    </dl>
                </section>

                <div class="flex gap-3 border-t border-slate-800 pt-8">
                    <Link
                        :href="route('games.create')"
                        class="rounded-sm border border-cyan-400 bg-cyan-400/10 px-4 py-2 font-semibold uppercase tracking-wide text-cyan-200 hover:bg-cyan-400/20"
                    >
                        Start a game
                    </Link>
                    <Link
                        :href="route('characters')"
                        class="rounded-sm border border-slate-700 px-4 py-2 uppercase tracking-wide text-slate-300 hover:bg-slate-800"
                        >Meet the characters</Link
                    >
                </div>
            </article>
        </div>
    </SiteLayout>
</template>
