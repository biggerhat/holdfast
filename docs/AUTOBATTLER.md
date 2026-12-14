# Gauntlet: an auto-battler on the Holdfast engine (working title)

A solo-run, Auto Chess / TFT-style auto-battler that shares Holdfast's world, hex engine and server shell. This is the design; the phase list at the end says what exists.

## Decisions

| Decision | Choice                                                                                                                                                                                                                                                         |
| -------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Format   | Solo runs against **ghosts** (saved boards of other players' runs), with deterministic **bot boards** as fallback. The human is the only live actor, so the single-`awaitedSeat` `GameEngine` contract fits unchanged. Real-time 8-human lobbies are deferred. |
| Units    | A new roster. The 8 Champions are **Commanders**: they never fight.                                                                                                                                                                                            |
| Items    | Not in version 1.                                                                                                                                                                                                                                              |

## The run

Rounds of **shop phase → automatic fight against a ghost → damage to the loser**. Standard auto-battler pieces: gold per round, interest on savings, win and loss streaks, a 5-offer shop with rerolls, paid level-ups (level sets board size), a bench, a health pool, 3 copies merge to ★2 and three ★2 to ★3, and synergy traits at 2/4/6 distinct units. A run ends at zero health; the score is rounds survived.

- **Ghosts:** at the end of each shop phase the board is saved with its round, Commander, Coach, Sponsor and rating. Other runs fight the closest snapshot for the same round. With no snapshot, the server builds a deterministic bot board for that round.
- **Pool:** a per-run pool sized as for a pod of 8. The boards you face have their units deducted from it, so contested units stay scarce.

## What is Holdfast about it

- **Edge walls** (`HexMap::addWall`): nothing walks or shoots across a wall. Players no longer place them (removed: they were a chore and a weak lever); bosses bring their own (`bosses.json` `walls`), and a future unit may build one. A run saved with walls still loads them.
- **Terrain objectives** (`Terrain`): the Reactor Core charges the ability of whoever stands on it, Forests slow movement, Mountains block movement and sight.
- **Sudden death:** a long fight escalates damage to everything on the board. (Later: the Overload rule, where the side holding fewer tiles takes the damage.)

## Commander, Coach, Sponsor

- **Commander** (8, from `components.json` champions): a board-wide passive adapted from the Champion's signature, plus a **theme** that skews shop odds toward one family of units and grants a starting unit. Commanders upgrade partway through a run, like the `veteran` block. Start permissive (any comp works); tighten later if runs feel samey.
- **Coach** (6): decisions and information (see the next opponent, a free reroll, an extra bench slot).
- **Sponsor** (6): economy (starting gold, interest rules, a tier discount).

## Data

Files live in `resources/game/gauntlet/`.

**`units.json`**: a list of

```json
{
    "id": "ram-frame",
    "name": "Ram Frame",
    "theme": "warden",
    "tier": 1,
    "traits": ["siege", "frontline"],
    "stats": { "hp": 700, "attack": 55, "range": 1, "attack_interval": 10, "move_interval": 6 },
    "energy": { "max": 60, "start": 0, "per_attack": 10, "per_hit": 5, "per_second": 4 },
    "ability": { "name": "Shoulder Charge", "text": "...", "effects": [{ "type": "damage", "to": "target", "amount": 160 }] }
}
```

- `theme` is a Commander id. `tier` 1-5 is the gold cost.
- Time is in **ticks** of 0.1 s: `attack_interval` 10 is one attack a second, `move_interval` 6 is a tile every 0.6 s.
- `energy` and `ability` are optional (a unit with neither only auto-attacks).
- ★2 multiplies hp, attack and ability amounts by 1.8; ★3 by 3.2 (integer percent maths, no floats).
- Ability effects: `damage`, `heal`, `ward` (a shield), `push`, `pull`. `to` is `target`, `self`, `ally_lowest`, `all_allies` or `enemies_near_target` (with `radius`).

**`traits.json`**: a list of

```json
{
    "id": "frontline",
    "name": "Frontline",
    "kind": "role",
    "tiers": [
        { "count": 2, "buffs": { "hp_pct": 20 } },
        { "count": 4, "buffs": { "hp_pct": 50 } }
    ]
}
```

`kind` is `theme` (from a Commander's line) or `role` (shared across themes). A trait counts **distinct unit ids** on the board and its best reached tier buffs the units that carry the trait. Buff keys: `hp_pct`, `attack_pct`, `attack_speed_pct` (percentages) and `armor`, `crit_pct`, `crit_dmg_pct` (flat).

## The fight (`App\Game\Gauntlet\Battle`)

A pure function of the two boards and the map: **no randomness**, so the same input always gives the same fight. Integer maths only.

**Fair to both sides by construction.** Each tick, every unit that may act _decides_ from the board as it stood at the start of the tick, then the decisions are carried out (casts, attacks, then moves), so nobody reacts to a move made in the same tick. Ties (which of two equally near enemies, which of two equally good steps) are broken by position _relative to the unit's own side_, never by id or absolute position, so a fight and its mirror image play out as mirror images. Two units after the same tile are settled by tick parity (lower id on even ticks, higher on odd). Measured: 399 of 400 random boards give the same result when mirrored and the sides swapped, and side A and side B each win half the fights.

- Arena: `HexGrid::hexagon(3)`. Side A deploys on `r >= 1`, side B on `r <= -1` (the point reflection of A); the middle row is open ground with the Reactor Core at the centre.
- Targeting: the nearest living enemy by hex distance, kept until it dies.
- Attack needs distance <= range, no wall on the line, and no Mountain in the way.
- Movement: one tile per `move_interval` (doubled entering a Forest) toward the target along the shortest walkable path; units block each other.
- Energy: +`per_attack` on each attack, +`per_hit` each time the unit takes damage and survives (optional) and +`per_second` every second (optional; units that rarely attack still reach their ultimate); at full Energy the unit casts its **ultimate** instead of attacking, and Energy drops to 0.
- **Rules** are small named whole numbers that change how a unit fights. They come from three places and are summed per unit: the tier a **trait** has reached (`tiers[].rules`, next to its `buffs`), the unit's own **passive** (`passive: {name, text, rules}`, every unit above tier 1) and its **star perks** (`star_perks: {"2": {rules, effects?}, "3": {...}}`; `effects` are added to the ultimate). The names are `UnitRegistry::RULES`: `revive_pct`, `leap` (dash to the enemy back line at the start), `swarm_pct` (attack speed per other living ally), `cast_stun` (ticks), `melee_guard`, `regen_pm` (per mille of max health each second), `thorns_pct`, `opening_ward_pct`, `splash_pct` (enemies beside the target), `pierce_pct` (enemies behind it), `wounded_bonus_pct` (target under half health), `wound_on_hit` (ticks, halves healing), `kill_attack_pct`, `ramp_pct` (attack per second, up to double), `lifesteal_pct`, `low_ward_pct` (once, below half health), `aura_guard_pct` (adjacent allies), `opening_energy`, `evade_pct` (seeded miss chance), `opening_haste` (pct, first 5 seconds), `aura_energy` (Energy a second to adjacent allies), `opening_crit`, `cast_refund` (Energy kept after casting), `slow_aura_pct` (enemies within 2 tiles attack slower). Their wording for players is `ruleText` in `resources/js/lib/gauntlet.ts`: add a line there with every new rule.
- Every unit has a **role** (tank, bruiser, assassin, marksman, caster, support), shown on its card; star perks are shared per role.
- Counter effects for ultimates: `wound` (halves healing, `ticks`) and `sunder` (`pct` more damage taken, `ticks`).
- **Stats beyond the basics:** `armor` (damage taken is `100 / (100 + armor)`; damage over time, thorns and sudden death ignore it; it grows with the unit's tier), `crit_pct` and `crit_dmg_pct` (default 150) for basic attacks. A crit is **rolled from the fight's seed**: `crc32(seed | unit, star and starting place relative to its side | attacks made) % 100`, so it is the same every time the fight is played (rehearsals use the run's seed and round, `RunEngine::rehearse`) and a board and its mirror image roll alike. Traits, Commanders and later equipment add to these through the same `buffs` (`armor`, `crit_pct`, `crit_dmg_pct` are flat additions).
- **Basic attack kinds** (`attack: {kind, ..., text}`, none = `normal`; `UnitRegistry::ATTACKS`): `heavy` (every Nth attack for `pct`), `chain` (jumps to nearby enemies, `falloff_pct` less each jump, only within 2 tiles of the last), `volley` (hits up to `shots` enemies in range for `pct` each), `heal_ally`, `ward_ally`, `charge_ally` (instead of attacking, helps an ally in range; attacks normally when nobody needs it), `mark` (a normal hit plus a `sunder` or `wound` status). Splash and pierce rules apply to normal, heavy and mark attacks only.
- Ultimate effects (`type`): `damage` (optional `execute: {below, amount}` = bigger amount when the victim is under that % health), `heal`, `ward`, `push`/`pull` (tiles), `dash` (leap beside the target), `stun` (`ticks`), `slow`/`haste` (`pct`, `ticks`), `taunt`, `immune`, `vamp` (heal `pct` of damage dealt), `buff` (`pct` attack), `dot` (`amount` each second for `ticks`), `energy` (give or take). `to`: `target`, `self`, `ally_lowest`, `all_allies`, `enemies_near_target` (`radius`), `enemies_chain` (`jumps`). `damage`/`heal`/`ward`/`dot` amounts scale with stars; durations do not. Statuses begin to matter from the next tick, so neither side's cast order can cancel the other's action.
- Damage is applied at once but deaths are processed at the end of the tick, so two units that kill each other in the same tick both land their hit.
- Sudden death from tick 300; hard stop at tick 600 (winner by remaining health, else a draw).
- Output: the starting units plus an **event log** (`move`, `attack`, `cast`, `damage`, `heal`, `ward`, `displace`, `status`, `energy`, `death`, `end`) that the client replays; the server never animates. `resources/js/lib/replay.ts` rebuilds the state at any tick from them, which is what makes scrubbing cheap.

## Architecture

- A new `GameType` (`gauntlet`) with a `RunEngine` implementing `GameEngine`, plus `Shop`, `Pool` and the registries. Runs get their own small start flow; `GameService` lobby/draft setup stays Holdfast's.
- Verification as with the engine refactor: `gauntlet:battle` and `gauntlet:simulate` commands whose seeded output can be compared byte for byte before and after any change.

## Phases

| #   | Phase                                                                                                  | Status                                                                                                       |
| --- | ------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------ |
| 1   | **Battle core**: schema, deterministic sim, CLI (`gauntlet:battle`), 10 units, tests                   | done                                                                                                         |
| 2   | **Replay UI**: watch a recorded fight on `HexCanvas` with speed and scrub (`/gauntlet`)                | done                                                                                                         |
| 3   | **Run engine**: shop, pool, economy, merging, bot boards, `GameType`, `gauntlet:simulate`              | done                                                                                                         |
| 4   | **Run UI**: shop, bench, board, wall placement, Commander/Coach/Sponsor picker                         | done                                                                                                         |
| 5   | **Ghosts**: snapshots, matching by round and rating, leaderboard, watch your ghost's fights            | snapshots, matching by power and the leaderboard done; rating matching and watching a ghost's fights are not |
| 6   | **Content and balance**: about 32 units (4 per Commander), balance with the simulator, tune Commanders | 32 units and a first balance pass done; Commander upgrades, per-unit tuning against better players are not   |

## Risks

- **Balance** is the main cost: the simulator comes before content.
- **Readability** of hex pathing, targeting and walls: phase 2 exists to catch it early.
- **Ghost cold start:** with no other players everything is a bot board, so the bot builder has to be a real opponent.

## The run engine (phase 3)

`App\Game\Gauntlet\Run`: `RunEngine` (the `GameEngine`), `Rules` (every number of the economy in one place), `Pool`, `Rand`, `BotBoard` (the made-up opponent for a round), `RunBot` and `RunBotDriver` (a plain shop player).

- **Randomness is not a stream.** The nth draw is a pure function of the run's seed and n (`Rand::draw`), and a run stores only the count, so a saved run reloads and carries on exactly as it would have. This is also what will make ghosts replayable.
- **Actions:** `buy`, `sell`, `move` (bench and board, swapping when the tile is taken), `reroll`, `buy_xp`, `ready`. `ready` fights the round's opponent and logs the whole fight (setup and events) as a `fight` event, so any past fight can be watched again on the replay page.
- **Copies are conserved.** Units in the shop, on the bench or board, and with this round's opponent are all out of the pool; selling and unsold shop offers put copies back (checked by a test every round).
- **Numbers (first guesses):** 40 health, 5 starting gold, start at level 2, +2 experience a round, 4 gold buys 4 experience, rerolls cost 2, interest 1 per 10 gold up to 5, streak bonus up to 3, a lost fight costs `2 + round/3 + the tiers of the winner's survivors`, 30 rounds to win.
- **`GameType` `gauntlet`** loads a run, and the generic `GameService` plays a stored run (act, log, save, finish) with no Holdfast code. Covered by `GauntletRunTest`.
- **`php artisan gauntlet:simulate --runs=N --seed=S`** plays N runs with the shop bot and prints how far it got and each unit's and trait's win rate. It is deterministic for a seed.

### Known gaps

- **Slow-paced (Daily/Relaxed) runs: done after phase 6, see below.** (Was: they did not work.) The clock and the stand-in bot decide a "turn" by whose move it is, and in a solo run that never changes. The contract needs a turn counter before runs can be paced. Runs started in phase 4 will be unpaced.
- **Balance cliff at round 15 (fixed in phase 6, see below).** First simulation (100 runs, seed 1): 41 runs lasted all 30 rounds, the median ended in round 17, and 10% were out by round 15. Round 15 is where opponents first get a three-star unit. The curve wants smoothing before content grows (phase 6).
- Opponents are made-up boards only; ghosts of real runs are phase 5.

## The run screen (phase 4, first part)

- **Routes:** `/gauntlet` (landing, start a run), `POST /gauntlet/runs`, `/gauntlet/runs/{uuid}` (the run) and `POST .../actions`; the fight test bench moved to `/gauntlet/replay`. A run is held by the same seat cookie as a Holdfast game, plus a `gauntlet_run` cookie for "Continue your last run".
- **Page:** `Gauntlet/Run.vue` shows health, gold, level and the results so far, the board (click a unit, then a tile or bench slot), bench, shop, trait counts and a unit card. The fight plays in a dialog (`useReplay`, shared with the replay page) and the last fight can be watched again.
- `RunView` builds what the page sees; the last fight is an optional Inertia prop, sent only after "Fight" or "Watch last fight".
- **Not yet:** a browser test (e2e cannot run in this environment, so the page is covered by feature tests, `vue-tsc` and a production build only).

### Commander, Coach and Sponsor (as built)

`resources/game/gauntlet/picks.json` holds the 8 Commanders, 6 Coaches and 6 Sponsors; `Run\Picks` validates and reads it, and `RunEngine::start($seed, $registry, $picks)` applies a run's three picks, which are saved with the run. A run started with no picks plays exactly as before.

- **Commander** (id = the Champion id = the unit theme): the cheapest unit of its theme starts on the bench, that theme turns up twice as often in the shop (weights, not extra draws), and in a fight its units get a buff (`theme`) and every unit a smaller one (`all`). A Commander's `theme` and `all` may hold any buff (`UnitRegistry::BUFFS`) or any rule (`UnitRegistry::RULES`: `evade_pct`, `opening_haste`, `opening_energy`, `regen_pm`, `low_ward_pct`, `swarm_pct`...). They are passed to the battle as a per-unit `bonus`; `Battle::setup` adds the stats to the unit's own and the rules to the ones it already has. Veteran ranks (below) scale every number, rules included.
- **Coach** (`free_reroll`, `reroll_discount`, `xp_round`, `scout`, `extra_slot`): decisions. `scout` shows the units (and roles) of the opponent you face. A Coach or Sponsor may also carry a **`bonus`** block (buffs or rules for every unit of yours in a fight, such as `opening_energy`, `armor`, `regen_pm`, `crit_pct`; not scaled by the Commander's veteran rank) and an **`enemy`** block (buffs, usually negative, for every unit you fight: Saboteur's `-4` health and attack and `-6` armor). Enemy armor is clamped at 0. `Picks` validates both blocks.
- **Sponsor** (`income`, `tier_discount`, `max_interest`, `win_bonus`, `start_gold`, `streak_bonus`): money. There is deliberately no sell bonus: buying a 1-gold unit and selling it for 2 would loop.
- `gauntlet:simulate --picks` cycles every pick through the runs and reports an average round and win rate for each.

First numbers (240 runs, seed 500): with picks the bot won 75% of runs (41% without), so the picks together are strong or the opponents too weak. By Commander the win rate ran from 37% (Graviton) to 97% (Warden) and by Coach from 63% (Saboteur) to 90% (Celebrity General). The sponsor cycle in the simulator is uneven (26 to 54 runs each), so those figures are rougher. All of it goes to phase 6.

## Ghosts and the leaderboard (phase 5)

- **Saving:** when a player says ready, the engine emits a `snapshot` event (round, power, units, walls, picks, seed). It is addressed to `RunEngine::SERVICE` (seat 0), so it reaches no player and stays out of the game log. `GameService::save` hands every event to `GhostBook::observe`, which keeps the board in `gauntlet_ghosts` (one row per game and round, an empty board is not kept, the newest 60 per round are). It also writes the result of a finished run to `gauntlet_results`.
- **Meeting one:** a run asks its `OpponentSource` (the `GhostBook`) when a round begins. It takes the saved boards of that round from other runs (never its own seed), the three closest in power to the board the player holds then (power = the tier of every copy), and one of them by the seed, so a run that is saved and loaded gets the same opponent. A ghost holding a unit that no longer exists is skipped. With nothing saved it falls back to `BotBoard`, so a new install, and tests, work with no history. Ghost boards are saved from side A and point-mirrored (`GhostBook::mirror`) to fight as side B.
- **Scope:** every player's boards are in one pool of ghosts, signed in or not, which is fine for personal use. A ghost is named by the player (a guest is "A guest") and the Commander.
- **Leaderboard:** `/gauntlet/leaderboard`, the top 25 finished runs: a won run first, then rounds, then health left.
- **Not done:** ghosts are not matched on a rating (power only), there is no pruning of old games, and a ghost's upgrades do not follow later changes to the rules (an old board of units still in the game is used as saved).
- **Migration:** `2026_12_13_000001_create_gauntlet_ghosts_and_results` (run `php artisan migrate`).

## Content and balance (phase 6)

- **Roster:** 32 units, four for every Commander (tiers 1-5: 8, 8, 8, 6 and 2 of them). Each theme trait now has a 4-unit tier (a real reason to field a whole theme), and so do Skirmisher and Support. `UnitRegistryTest` pins the shape: four per Commander, the tier counts, and one theme trait per unit of a theme.
- **What the first simulation found** (150 plain bot runs, seed 1000): with 32 units the old curve ended the median run in round 7 and no run won. The bot cannot pair up copies as easily with more units, and the made-up opponents were far ahead of it. Changes, each measured with `gauntlet:simulate`:
    - Opponents only field a tier a shop shows at least 15% of the time (a 2% tier-4 chance was giving them a two-star tier-4 unit by round 5): median 7 → 8.
    - Opponent two-star units start in round 7 and then come one for every 8 rounds (was one per 5 from round 5), a three-star one at round 24 (was 15): median 8 → 10.
    - An opponent gains a level every 3 rounds (was 2) and stops at level 8: median 10 → 16.
    - A lost fight costs the tier of each surviving unit once (a three-star unit counted three times over, so one loss at round 15 cost 41 health): median 16 → 17.
    - The bot now builds around a theme (its Commander, or the theme it holds most of), buys a new single unit only if it has a place or beats the weakest on the board, and so on: 17 → 18, p90 24, with one run in 150 winning.
- **With picks** (480 runs, seed 2000): the bot's median is round 24 and 20% of runs win (`--picks` cycles every pick). By Coach, Celebrity General (an extra board slot, 32% won) and Gravimetrist (36%) are well ahead of Commander (10%), Ghost Operator (8%, scouting is no use to a bot) and Saboteur (11%). The Commanders run from 8% (Graviton) to 35% (Aeronaut), but at 60 runs each anything under about 10 points is noise. The bot is a weak player, so all these figures say "what helps a player who never makes a two-star", not "what is balanced".
- **Smarter shop bot** (`RunBot`; 1024 runs with picks, `average_round_reached` from `gauntlet:simulate`): placement and unit choice mattered, shopping policy did not.
    - Baseline: average round 23.7, 43.9% of runs won.
    - Rating units by stats (square root of health times damage a second) on top of tier: 25.4, 53.5% won. Weighting it double changed nothing.
    - A compact formation before every fight (`arrange`: sturdy melee up front, long-ranged and supports behind them in the next places of the same block): 28.0, 79% won.
    - Spreading by row instead (melee in one row, ranged in the back row): 25.7. Compact wins, because the back row is out of reach of its own side's fight.
    - No effect within noise: reserve of 0, 10 or 20 gold or starting it earlier or later, a heavier weight on completing merges. Three rerolls and no spare gold was worse (27.4).
    - Opponent boards from `BotBoard` still put the ranged units in the back row, so the bot now beats them far more often than before; the balance numbers above are for the old bot.
- **Traits with rules, passives, star perks** (same 1024 runs, with the smarter shop bot): average round 28.0 and 79% won before; 24.9 and 53% after. Ablations: all rules off 26.5; trait rules off 23.0 (the stat buffs were lowered to pay for them); passives off 27.3 (opponent boards are made of higher tiers, so they carry more passives than a player's board); star perks off 24.8 (the bot barely notices them). The first Shade trait (a leap to the back line at two units) cost the Shade Commander five rounds, because the bot's compact block is not where leapers land; the leap now comes at four units, with lifesteal at both steps.
- **Fight AI** (400 random fights, `ai.php`-style measure of how often each unit casts): units used to cast in 13% (Backstabber) to 94% of fights; glass cannons rarely lived to cast. Now every unit has `energy.per_second` (3 for tanks up to 9 for Long Rifle) and assassins and marksmen start with part of their Energy, which lifts the worst to about 50% (Backstabber 55%, Long Rifle 67%). Assassins and marksmen now pick the weakest enemy among those at most one tile farther than the nearest (others still the nearest); area and execute ultimates aim at the enemy where they catch the most (or finish one). With all of it the shop bot went from 24.9 rounds (53% won) to 22.0 (25%), so the opponent slope came down to 2.35: 25.3 rounds, 53%. Without the targeting rule it was 23.9; without trickle Energy 23.0 (before re-tuning the slope).
- **Armor, crits and attack kinds** (14 units have a special basic attack; armor by role and tier, crits on marksmen, assassins and bruisers): the shop bot fell from 25.3 rounds (53% won) to 22.7 (37%) because chains and volleys punish its compact block (the opponents' boards are spread out), and fights ran long (sudden death in 11% of random fights, from 6%). Lowering armor changed little (23.1). The opponent slope came down again, to 2.05 a round (24.9 rounds, 54%). Sustain Commanders trailed (Revenant 21.9, Rootwarden 22.9 against Bounty Hunter 28.4), so Revenant and Rootwarden got more, Bounty Hunter and Aeronaut a little less: the spread is 23.3 to 28.3.
- **Trait and unit pass** (`tour.php`-style measure: 48,000 fights between random boards of equal tier power, formed up like the bot's; win rate of boards with a unit or trait). First numbers: Flight and Undying were about 12 points above their inactive rate, Swarm and Roots 10, while Control (below its inactive rate) and Support (no effect) did nothing; Ace 69 and The Returned 71 against Gravity Tech 39 and Singularity Engine 40. Changes: Control and Support stronger, Flight, Undying, Swarm, Roots, Frontline, Shade, Skirmisher and Ranged a little weaker, Ace and The Returned cut, the weakest tier 2 and 3 units gained stats. Now: unit rates 44 to 66 (tier 4 and 5 sit higher, as their power is spread over fewer units), roles 52 to 55, Commanders 22.2 to 26.1 rounds, bot 24 to 26 rounds depending on the slope.
- **Unique passives:** five pairs of units shared a passive mechanic and four ultimate shapes repeated. Six new rules replace the repeats: Wraith evades, Ace opens with haste, Hive Node charges adjacent allies, Long Rifle opens with a crit, Singularity Engine keeps Energy after casting, Event Horizon slows what is near it; Glider, Long Rifle, Drone Handler and Singularity Engine got new ultimates.
- **Commanders with the new stats and rules:** each Commander now has one theme-fitting stat or rule next to its percentages: Juggernaut +8 armor, Bounty Hunter +10% crit, Shade 10% dodge, Graviton starts with 20 Energy, Revenant heals 1% a second, Rootwarden shields once when low, Swarmkeeper +1% speed per living ally, Aeronaut opens 8% faster. Plain percentages were lowered to pay for them. First try had Aeronaut at 29.0 rounds (88% won, opening haste 25) and Swarmkeeper at 24.0 (46%); after trimming and adding the per-ally speed they sit at 27.4 (70%) and 24.7 (54%); the Commanders run 24.2 to 27.4 rounds (128 runs each, so a few points of noise). The shop bot now averages 25.7 rounds and wins 61% (it was 25.5 and 56%): the Commanders are stronger overall; the slope was left at 2.35. Coaches and Sponsors were measured but not changed (by Coach: Ghost Operator 71% won, Commander 55-57%; by Sponsor: Helix 70%, Ironclad 56%); the bot cannot use a Coach's information, so these say little.
- **Coaches and Sponsors with the new stats:** Commander (Coach) adds 10 starting Energy to its free reroll, Saboteur swaps its flat 7% for 4% and 6 less enemy armor, Ghost Operator also shows the opponent's roles, Ironclad gives 5 armor, Frontier Extraction heals 0.5% a second, Prometheus gives 5% crit. Before: Commander 55-57% won, Ironclad 56%, Frontier and Prometheus 57%; after, with the new Commanders in: every Coach and Sponsor between 48% and 63% (128 runs each). The picks together made the bot too strong (26.3 rounds, 66% won at slope 2.35), so the slope went to 2.5: 24.9 rounds, 53% won. Spreads now: Coaches 24.2 to 25.9 rounds (Ghost Operator on top, as it should be for any player who uses its tests), Sponsors 23.7 to 25.3, Commanders 23.6 to 26.5.
- **Left for later:** per-unit tuning (a unit's win rate in these runs mostly shows how early it is bought, not how strong it is); Commander upgrades partway through a run; and any balance check against a player who aims for two- and three-star units, which needs a better bot.

### Bot training (after phase 6)

- **The opponent is built to a target power** (`BotBoard::target`, 2 + 2.9 per round, in the `Rules::power` measure: the tier of every copy). A full board of the cheapest units is raised, weakest first, a tier or a star at a time until it is met, so there are no steps. The old rules ("two stars from round 7", "tier 4 from round 15") doubled the opponent's power at each step and ended the bot's runs there; the by-round table in `gauntlet:simulate` (`rounds`: win rate, bot power, opponent power, starred units) shows it. Difficulty is now one number, `POWER_PER_ROUND_PCT`.
- **Calibration:** every real run has picks, so the slope is set for them. At 2.0 per round the basic bot with picks won 77% (480 runs, seed 2000) and without picks 32%; at 2.4 it wins 50% with picks (240 runs) and 5% without (150 runs, median round 17); at 2.8, 22% with picks. The bot is a mediocre player, so a good one should win more. The by-pick spread at 2.0 (480 runs) was Commanders 47% (Graviton) to 93% (Aeronaut), Coaches 68% (Commander, Saboteur) to 91% (Celebrity General), Sponsors 68% (Ironclad) to 87% (Galaxy): Graviton and Celebrity General are the outliers to look at first.
- **`--bot=oracle`** plays the same shop but, before it fights, rehearses the fight against the real opponent (`RunEngine::rehearse`) and tries every wall, swap and move of a unit, three changes at most, until it wins. It won 30 of 30 runs (about 10 seconds a run). Splitting it up (12 runs each): placement alone won 11, walls alone 3, the basic bot 3. **Where units stand decides fights far more than which units they are**, and a wall is a modest edge. Two things follow: a Coach that shows the opponent (Ghost Operator) is worth a lot to someone who can use it, and a fair strong bot needs a real placement rule, not more shopping.
- **Tried and dropped:** saving for interest (a reserve of 10 to 40 gold) made the bot worse (27-30 wins in 100 against 36): in this economy tempo beats interest, so the interest curve may be too weak; a "middle of the board first" placement rule lost far more fights (17 wins in 150 against 48), because the plain zone-order fill mirrors how opponents are laid out and the fight between equal boards comes out even.
- Noise: about 5 points at 100 runs.

### Paced runs

A run can be started Live, Daily (24 hours a round) or Relaxed (72). The clock and stand-in bot are the ones Holdfast uses: `GameEngine::turnNumber()` (new; 0 for Holdfast, the round for a run) lets the generic service tell that a new turn began in a game that always awaits the same seat. The clock restarts each round (`deadline_actor` = round x 4 + seat x 2 + answering), `holdfast:async-tick` plays one round with the shop bot for an absent player and stops, and a signed-in player gets the `YourTurn` email (worded for the Gauntlet, linking to the run). The run page says when the clock runs out.

### Commander upgrades and the ghost record

- **Commander veterans:** a Commander's buffs are 150% of the card from round 10 and 200% from round 20 (`Rules::COMMANDER_UPGRADES`), announced with a `commander_rank` event and shown on the team card ("veteran ★ · buffs at 150%").
- **Ghost record:** a fight event carries the id of the ghost it was against; `GhostBook::observe` counts every meeting (`gauntlet_ghosts.fights`, and `wins` when the ghost beat the run) (the run page's list of these was removed in December, when saved runs stopped taking seats at the table). Migration `2026_12_13_000002_add_record_to_gauntlet_ghosts`.
- **Decided against:** matching ghosts by player rating. A solo run is not rated, so there is no rating to match on; board power is what decides a fight and is what ghosts are matched on.
- **Test fights (decided):** placement decides fights (see bot training), so a free "test fight" would be the strongest thing in the game. It is a Coach perk instead: Ghost Operator and Machine Oracle (removed later, see "Ambush and Foresight"). The action `rehearse` plays the coming fight, logs it as a `rehearsal` event (the same data as a fight, flagged), and costs one of the round's tests; the run page shows it in the fight dialog as a test.

### Balancing the picks

- **How:** `gauntlet:simulate --picks --only=kind:id` gives every run one pick and cycles the other two kinds, on the same seeds, so picks are compared like with like (96 runs each, all 20 in parallel, about 4 minutes; the table is average round reached, since win rate saturates). Each change was checked on a different set of seeds so as not to fit the noise.
- **Findings that changed the design:**
    - The bot never rerolled, placed walls or scouted, so four Coaches (Commander, Ghost Operator, Machine Oracle, Saboteur) scored the same as each other and as "no perk". Giving the bot free rerolls took the Commander Coach from 44% to 66% won: a reroll is worth a lot, a 1-gold discount very little.
    - A fixed wall on any edge changes nothing for the bot (59-62 wins of 96 against 60 without any), and a wall on its own side of the line hurts (as low as 41). Walls are a weak lever unless placed against a known opponent.
    - So: Saboteur (denial) now makes enemy units fight 7% weaker; Ghost Operator and Machine Oracle get test fights; Ironclad's discount is for tier 4 and up; Black Ledger pays 1 per win, not 2; Frontier Extraction gets 3 starting gold; the Control trait is stronger; Commanders were re-tuned (Graviton, Revenant, Rootwarden up; Warden, Swarmkeeper, Aeronaut down).
- **Result** (last sweep, seeds 6000, 96 runs per pick): every one of the 20 picks averages between round 23.2 and 25.5 (mean 24.6, SD 0.67), with about 49% of runs won, for the basic shop bot. At the start of this pass the same measure ranged from round 18 to 30 with Graviton winning 22% and Celebrity General 75%.
- **Opponent slope** is now 2.9 a round (2.05 after armor, crits and attack kinds, 2.35 after the trait and unit pass, 2.5 once Commanders, Coaches and Sponsors use the new stats, 2.4 with boss rounds and relics, 2.9 once a lost fight cost less) (it was 2.7, then 2.5; the picks, test fights, passives, trickle Energy and smarter targeting changed the bot's win rate, and this puts it back at about half of runs won).
- **Still true:** these are the numbers for a mediocre bot. The test-fight Coaches in particular are only tested with random changes to a layout; a person can do better, so Ghost Operator and Machine Oracle are probably stronger than their figures.

### Boss rounds and relics

- **Every fifth round is a boss** (`Rules::BOSS_EVERY`, rounds 5 to 30). `RunEngine::beginRound` builds the round's normal made-up board (`BotBoard`, never a ghost) and puts the boss's `bonus` block on every unit (`resources/game/gauntlet/bosses.json`, six bosses; a run meets them in its own seeded order, each once before any repeats: `Relics::bossFor`). The bonus grows 12% for every boss round after the first (`Rules::bossBonus`), so round 5 is a gentle first boss and round 30 a real final one. The opponent's label is "Boss: name" and the run view shows `boss` for a banner.
- **Beating a boss offers three relics** (`resources/game/gauntlet/relics.json`, 15 of them, never one the run holds: `Relics::offer`, from the seed and round). The player takes one (action `relic` with an `index`) or gold instead (`skip_relic`, `Rules::RELIC_SKIP_GOLD`). A pending offer (`RunEngine::$offer`) blocks `ready` and the test fight until it is answered; the bot takes the offered relic with the highest `score` in the file. Losing to a boss pays nothing.
- **A relic is a `bonus` block** (buffs and rules for every unit you field, the same as a Coach's) **and/or an `enemy` block** (buffs, usually negative, for every unit you fight). They are added in `RunEngine::pickBlock` with the Coach's and Sponsor's. Relics are not part of the saved ghost boards, so ghosts (and made-up boards) do not have them: relics tilt a run in the player's favour, and the opponent slope pays for it.
- **Measured** (bot, 1024 runs with picks, slope 2.4, before the loss damage change below): average round 24.7, 53% won. Win rate by round dips at each boss round (about 95 at round 5, 82 at 10, 65 at 15, 75 at 20, 80 at 25, 92 at 30 against 92 to 99 in the rounds around them); without the growth of the bonus the later bosses barely registered (round 30 won 97%). Bosses without relics are not measured separately, and nothing was tuned per boss or relic yet.
- **Relic and boss tournament** (`rt.php`-style: random boards of equal power, 4000 fights per relic, the side with the relic against one without, control 51.5%): first numbers ran from +14 (Opening Salvo, 20% haste for five seconds) to +0.6 (Thorn Mesh). After lowering the strong ones (Opening Salvo, Capacitor, Overclock Coil, Safeguard Field) and raising the weak ones (Thorn Mesh, Siphon, Targeting Lens, Regen Lattice, Jammer, Siege Charges, Weapons Cache, Plated Core) the spread was +2 to +10; a last nudge of five relics was not re-measured. Bosses won 67 to 96% against a matched board (Phantom Regent and Swarm Mother were far out in front); after trimming them the six sit at 67 to 72% at the first boss round and 74 to 81% at the last, with a boss's growth cut to 8% per boss round.
- **Loss damage** (a player lost 31 health in one fight): a lost fight now costs 2 + one per five rounds + the winner's surviving tiers, with that last part capped at 10 (`Rules::MAX_SURVIVOR_DAMAGE`), so the worst loss is 18; and a hit that would end a run that still has health leaves 1 instead (`Rules::healthAfter`), so a run always ends on a second loss. Together these made runs much easier (the basic bot won 85% at the old slope), so the opponent slope went from 2.4 to 2.9; 3.0 made round 1 too hard (a first loss at 38% won).
- **A fair strong bot** (`--bot=smart`, `RunBot::samples`): after shopping it rehearses its board against two made-up opponents of the round (`BotBoard`, other seeds; a boss is known in advance so it is the real one) and makes up to two swaps of its own units that win more of those fights. It never sees the real opponent, unlike the oracle. At slope 2.9 (256 runs, with picks) it reached round 28.9 and won 85% of runs against 26.0 and 56% for the basic bot (1024 runs): placement testing alone is worth about 30 points of win rate. It is slow (about 12 seconds a run, against under one for the basic bot), so it is for measuring, not for the paced runs.
- **Unit pass** (tournament of 48,000 fights): Gravity Tech, Drone Handler, Grave Walker, Singularity Engine, Rootbinder, Wraith, Gunship and Siege Crawler gained health and attack; Ace, The Returned, Event Horizon, Swarm Queen and Elder Warden lost some. Tier 2 lows went from 43 to 46 (Gravity Tech) and 44 to 47 (Drone Handler), the highs from 64 to 61 (Ace) and 65 to 64 (The Returned); tier 4 and 5 stay above 50 because their power is spread over fewer units. Roles run 52 to 55%.
- **Would ranged units like a bigger board?** Tried (not kept): a radius-4 arena with the deployment rows moved back, which widens the open ground between the armies from two tiles to four, helped marksmen (52.9 to 55.1%) and casters (52.1 to 54.7%) and the Ranged trait (2 units 52.3 to 54.6, 4 units 62.7 to 66.3), and hurt assassins (53.6 to 50.0) and tanks (55.0 to 51.4). A bigger board with the same gap (radius 4, rows from 1) changed nothing. So it is the distance to cross that matters, not the size. It would need every number retuned and a new replay layout; a cheaper lever for ranged units is their own stats or the Ranged trait.
- **Commanders again** (with relics and the lower loss damage): Revenant and Rootwarden ran away (78% won) and Swarmkeeper fell behind, so Revenant and Rootwarden lost some health and attack, Swarmkeeper got 2% speed per living ally and Shade 15% speed. Now Commanders run 24.5 to 28.0 rounds, Coaches 25.8 to 27.9 and Sponsors 25.8 to 27.1; the basic bot averages 26.6 rounds and wins 61%.
- **Left for later:** per-relic balance beyond this first pass (a relic's value depends on the board), bosses that bring their own units or tricks (a boss is a stat package on an ordinary board today), putting relics on saved ghosts, shop events between rounds, and equipment on single units.

### Names

A unit's `theme` is a Commander's **id**, and two ids are not what players see: `warden` is the **Juggernaut** and `marksman` is the **Bounty Hunter** (`components.json` has the names; `picks.json` carries them too). Everything a player reads uses the name: Commander cards and descriptions, the unit card, and the made-up opponent's label ("Juggernaut squad"). Docs and tests that say "Warden" or "Marksman" mean those ids.

### The table (lobby)

- A run seats the player with seven rivals (`Run/Lobby.php`): saved runs from `GhostBook::rivals()` first (one per game, never the player's own), `BotBoard` bots for the rest. They are kept for the whole run; a saved run whose boards stop (`GhostBook::rival()` returns null) is out from that round.
- Each round `Lobby::pairs` pairs everyone still in (boss rounds pair only the rivals; the player faces the boss). An odd one out gets a bye. Rivals fight each other by simulation (`fightOthers`); damage between rivals is scaled by `Rules::RIVAL_DAMAGE_PCT` (55) so the table lasts.
- A fight is two steps: `fight` plays it and stores `pending` (nothing else may be done meanwhile), `collect` applies health, streak, the table, income and the next round. `ready` does both; bots and the simulator use it. The page plays the replay on the deployment board and calls `collect` only when it ends.
- Runs saved before this have no rivals and play one opponent at a time as before. `gauntlet:simulate --solo` keeps that mode; the default reports `average_placement` and `first_place`.
- Rivals are bot boards at 100–130% of the normal curve. Measured: basic bot (1024 runs) 21.4 rounds, first place 51%; smart bot (256 runs) first place 74%, average placement 1.8.

### Identity pass: passives, trait steps, summons and "counts as"

- Every unit has a passive (tier 1 too, from the existing rule vocabulary). Theme traits run 2 / 4 / 6: the 4 step adds a rule, the 6 step is a capstone only reachable with six distinct units of the trait or with a relic.
- A `bonus` key `counts_<trait>` (relics `*-totem`, `UnitRegistry::COUNTS`) makes a trait count as that many more units, but only if a unit of the trait is on the board (`Battle::reachedTiers`, `RunView::traits`).
- Ultimates may `summon` (`UnitRegistry::PARAMS['summon']`): units called onto the free tiles nearest the caster (`Battle::summon`, event `spawn`, picture `unit-icons/<kind>.svg`). Health and attack grow with the caster's stars. `attack` 0 never attacks and `move_interval` 0 never moves (a barricade or turret), `lifetime` ticks (0 = until it falls). Summons never count as the board: a side loses when its own units are gone, and they are not survivors or part of the tally.
- New units: Plague Drone, Storm Lancer, Nightwatch (three traits each); Drone Carrier, Sapper, Briar Sower (summoners). Tournament win rates sit at 46-63% per unit; the table bench (basic bot) went from 51% to about 42% first place because opponents got stronger too.
- New traits (kind `class`, plus the `caster` role): Engineer (`summon_pct`, `summon_extra`: its summons are stronger and more), Caster, Machine and Organic (broad cross-theme traits with steps at 3/5/7) and Veteran, which no unit carries: every unit of two stars or more has it and it counts those units one by one (`UnitRegistry::VETERAN`, `Battle::traitsOf`). Tournament (1500 fights x 16): unit win rates 47-65%; basic bot first place 47%.

## Crowded boards, unit stats and experience in the shop

- **Over-populating**: between fights up to `Rules::BOARD_OVERFLOW` (3) units more than `boardSize()` may stand on the board (`boardRoom()`, `RunView.boardRoom`). `fight`, `ready` and `rehearse` refuse with "bench N first" (`assertFightable`) while over the limit, so a fight only ever sees a legal board. Traits count everything on the board. The bot never goes over (it swaps at the limit), so the simulations are unchanged.
- **Unit stats** (`Run\UnitLedger`): read from the fight's log after each fight, for the player's side, per unit and star level (`unit:star`, so a 1-star and a 2-star Sapper are two rows; a copy that merges starts a new row): fights (one per copy on the board), damage, damage taken, healing, shields, kills, ultimates cast, falls. A summon's damage, healing and kills go to the unit that called it in (the `spawn` event's `from`, followed through summons of summons); what is done to a summon is not counted. `heal` and `ward` events carry `from` when an ally did it, a `death` carries `by` (the last unit to hurt it). Stored as `stats` (run) and `last_stats` in the saved run, added in `collect` so nothing shows before the replay ends. Shown by `UnitStatsDialog.vue` (Stats button, `T`, and the run-over screen).
- **Experience**: the shop's Experience button sits beside the level, experience and next-level figure (`ShopPanel.vue`).

### Camp visitors (shop events)

`Run\Events` reads `resources/game/gauntlet/events.json`: six events, each with two answers. An answer may give or take `gold`, `xp` and `hp` (health stays between 1 and the starting health), give free `rerolls` for the round, give a random `unit_tier` unit still in the pool (onto the bench, merging if it completes three), or `gamble` gold (`pct` to win, rolled from the seed and round). In rounds 3, 8, 13... (`Rules::EVENT_FROM`/`EVENT_EVERY`) `beginRound` sets `RunEngine::$event`; `event` (index) answers it, and a fight or rehearsal is refused until then (`assertAnswered`, the same gate as a relic offer). An answer that cannot be taken (too little gold, a full bench for a unit) is shown disabled with the reason (`RunView.event.choices[].problem`). The bot takes the answer worth most (`RunBot`). The e2e Gauntlet scenario answers the visitor before its fights.
Measured (300 runs with picks, basic bot, answers picked by value): 167 won against 149 (56% against 50%), the tenth-percentile run ends at round 14 instead of 12, round 1 to 8 win rates within noise. That is a little above the 53% the economy aimed for; trim the gold in `events.json` first if it is too generous (each point of gold across six events is worth about a point of win rate).

### Bosses with their own units and walls

A boss in `bosses.json` may have `adds` (up to `Relics::MAX_ADDS` unit ids) and `walls` (up to `Relics::MAX_BOSS_WALLS`). The adds take the places of the round board's weakest units (lowest tier, then star; one each, never one of the boss's own) and stand where those stood; the walls are different edges between the boss's own tiles (`BotBoard::bossWalls`, the same for a seed and round). Measured, 300 runs with picks, basic bot: adding the units on top of the board made the bosses too hard (round 5 won 44% against 71%, the whole run 35% against 50%), replacing the weakest units kept the run at 52% won with the bosses at rounds 10 and 15 about 8 points under their neighbours (74 and 78% against 82 and 80%) and round 5 level with round 4 (84%).

### Balance measured after the identity pass (300 runs with picks, basic bot, seed 1)

`gauntlet:simulate` now reports `unit_stats` (per unit and star: damage, damage taken, healing, shield soaked, kills, casts, falls, per appearance) from `UnitLedger`, and `--bot=stars` plays for merges (copies already held count three times, more rerolls while it holds a pair). Compared with `8b4cc78` (the table, before the identity pass):

- Overall about the same: 149 of 300 won against 152, average placement 2.99 against 2.77. The new traits are inside the band of the old ones (Engineer 82.5%, Caster 82.9%, Machine 81.6%, Organic 81.9%, every trait 80 to 84%); every unit's win rate is 79 to 88%, the new ones included (Plague Drone 78.6% lowest, Briar Sower 87.7% highest). Nothing needed tuning.
- The early game got harder: rounds 2 to 5 won 69.7, 84.7, 84.7, 71.3% against 77.7, 89, 94.7, 77.7%, and the tenth-percentile run ends at round 12 against 15. A test with `POWER_BASE` 1 (weaker early opponents) won 68.7% of round 1 and restored round 3 and 4, but lifted the whole win rate to 178 of 300 (59%), so it was not kept: how hard the first rounds should be is a design choice.
- Three-star units are almost out of reach: of about 39,000 unit appearances, 97 (basic bot) or 135 (`stars` bot) were three stars. The `stars` bot wins more (173 of 300) mostly through two-star units (28,600 two-star appearances against 25,600).
- Shields count for the damage they soaked up (not what was handed out), credited to whoever last shielded that unit: handed-out shields made support units look like the best units by an order of magnitude.

### Rivals with runs of their own, one shared pool

- Every made-up rival at the table is a headless `RunEngine` (`headless`): it has a Commander, Coach and Sponsor drawn from its seed (`picksFor`; the Commander is the one shown beside its name), a shop, gold, level, bench and board. It never fights an opponent of its own, only at the table.
- It plays inside the player's run: `beginRound` has each rival still in shop with `RunBot` (`stars` skill for a rival with scale 120 or more, `basic` otherwise), the table fights use its board (flipped to side B, with its Commander's buffs), and at the end of the round `closeRivalRounds` pays each rival (`payRound`: income less `Rules::RIVAL_INCOME_PENALTY`, experience, a new shop). A rival that is out calls `release`: everything it held goes back in the pool.
- **One pool**: rivals draw from the player's `Pool` (shared, passed to `RunEngine::fromArray`), so what they hold is not in your shop. A rival's board is not taken from the pool again when you fight it (`owned`). Each rival's run is saved inside the rival (`rivals[].engine`, without a pool of its own); a run saved before this keeps the old made-up boards (`BotBoard`).
- **Measured** (300 runs, `gauntlet:simulate --picks --bot=basic`, the basic bot as the player): made-up boards 175 wins; rivals with the same income as a player 22-25% of runs won (an equal player is about one in eight at an eight-player table, so rivals have to be weaker than the player); income penalty 1, 2, 3: about 39, 56, 73%. Two is the rule. Scaling the rivals' buffs down, or ramping them in, did worse than the income penalty (the late game is where they decide it).
- **December: bots only, and pairings fixed.** Saved runs no longer take seats at the table (`RunEngine::start` passes no source to `Lobby::create`): they did not share the pool, and on the hosted site every seat was one, often the player's own old runs. A run saved with them still plays (`Lobby::board`, `kind: ghost`). Seeded orders (pairings, ghost picks, events, bosses, relics) were sorted by `crc32`, which is linear: keys that differ only at the end keep their order whatever comes before, so a run met one rival for rounds 1 to 9 and most seeds shared one boss order. They now sort by `Rand::key` (xxh3), and `Lobby::pairs(..., avoid:)` keeps the player from meeting last round's opponent twice running. Measured after (300 runs with picks, basic bot, seed 1): 68.3% won, average placement 2.0, tenth-percentile run to round 15 (before: 62.6%, 2.44, round 11).

### Ghosts by rating, and watching a fight against your board

- **Rating**: `GauntletResult::rating(user)` is the average rounds reached over the player's last `RATING_RUNS` (10) finished runs, in tenths (12.5 rounds is 125); null for a guest or a player with no run. It is saved on each ghost board (`gauntlet_ghosts.rating`) when the board is kept, and on the run (`RunEngine::$rating`, set when it starts). `OpponentSource::ghost` and `rivals` take it and put boards and runs of players with a rating near it first (a board with none counts as `GhostBook::AVERAGE_RATING`, 12 rounds), then by power (`ghost`) or by how far the run got (`rivals`). Guests are matched on power as before.
- **Watching**: when a run meets a ghost board, `GhostBook::observe` keeps that fight compressed on the ghost row (`last_fight`: the latest only). The run page's "Your boards against other runs" list and its replay dialog were removed in December: with only bots at the table nothing meets a saved board, so it only showed old fights.
- Not done: matching the Gauntlet rating to Holdfast's Elo (they measure different things), and keeping more than the latest fight per board.

### Coaches and Sponsors: a style each (revamp)

- **Goal:** a Coach or Sponsor should change _how_ you play, with one clear upside and a price, so players choose a style and not the strongest numbers. Coaches stay decisions (rerolls, board and bench, information, test fights, enemy weakness); Sponsors stay resources (gold, interest, discounts).
- **Changes:** Celebrity General trades 3 bench places (`bench_cut`) for its extra board slot; Commander's opening Energy 10 → 5; Gravimetrist 1 → 2 experience a round; Saboteur −8% enemy health and attack and −8 armor, and a further −12% against bosses (`boss_weaken`); Machine Oracle keeps 3 test fights; Prometheus Initiative 6 → 3 start gold; Ironclad Industries discounts from tier 3 (`discount_from`) with 8 armor; Black Ledger 1 → 2 gold a win; Galaxy Entertainment streak bonus 1 → 2. New effect keys are in `Picks::EFFECTS`.
- **Measured** with three bot styles (`gauntlet:simulate --picks --bot=basic|stars|economy`, 300 runs each; `economy` is new and keeps a large reserve and buys experience early, and is a weak player overall, so it is read for the relative order of picks only). Share of runs won by pick, averaged over the three styles: Coaches ranged 36–61% before and 47–58% after; Sponsors 35–56% before and 46–58% after. With about 48 runs per pick per style, a single cell is good to about ±7 points: compare the average, not one cell.
- **Not done:** the 36 Coach-and-Sponsor pairings have not been measured (`--only=coach:x,sponsor:y` now takes several picks for it), and the bot cannot use scouting or placement, so Ghost Operator and Machine Oracle are probably stronger in a person's hands than here.

### Ambush and Foresight (no player walls)

- **Walls:** players cannot place walls any more (`place_wall`, `remove_wall`, `Rules::wallsAllowed`, `extra_wall` and the made-up boards' walls are gone). Boss walls stay.
- **Ghost Operator** keeps scouting and adds **Ambush**: its `enemy` block gives every unit you fight `opening_stun: 6` (stunned for 0.6 s before the first tick, a rule `Picks` allows only on the enemy block via `UnitRegistry::ENEMY_RULES`), and its `bonus` gives your units `opening_haste: 8`.
- **Machine Oracle** keeps cheaper rerolls and adds **Foresight**: `evade_pct: 18` for your units.
- **Test fights removed:** the `rehearse` action, `rehearsals` effect, Test fight button and `rehearsal` events are gone, so Ghost Operator is scouting plus Ambush and Machine Oracle is cheaper rerolls plus Foresight. `RunEngine::rehearse` stays as a method for the simulator's `oracle` and `smart` bots (a placement ceiling, not a player feature).
- **Fusion, Scavenger, Underdog Fund:** Gravimetrist's `fusion: 3` makes two copies of a tier 1-3 unit a 2-star, taking the third copy from the pool (`mergeAll`); Machine Oracle's `salvage: 1` makes units that fallen rivals gave back cost 1 less (`RunEngine::$salvage`, counted when a rival is released and used up as they are bought); Helix's `underdog_hp: 4` gives units 4% health per loss in a row, up to three. Measured (150 runs a cell, basic / stars bot, win %): Fusion on every unit with 1 exp 84 / 83 (far too strong), tier 2 and below with 1 exp 66 / 70, **tier 3 and below with no exp 60 / 61 (shipped)**; Machine Oracle 18% evade 49 / 56, **25% evade 53 / 57 (shipped)**; Helix with Underdog Fund 51 / 61. Re-measured after beasts, item drops and the table of eight (300 runs with Gravimetrist on every run against 300 with Commander, same seeds, two seed sets; basic bot, win %): Fusion up to tier 3 72 vs Commander 60, and across all picks 73.5 / 77 (basic / stars bot) against 56-72 for the other Coaches; one fusion a round changed nothing (73.7: a run rarely fuses twice in a round); **up to tier 2 62.8 against Commander's 61.3 (shipped, `fusion: 2`)**; tier 1 only 55.

### Augments, run modifiers and the shop lock

- **Augments:** `relics.json` entries with `"augment": true`; offered three at a time at the start of rounds 2, 7, 12 and 17 (`Relics::augmentOffer`, a pure function of seed and round; boss relic offers never contain them). They may have `effects` like a Coach, `bonus` and `enemy`. Answered with `relic` or `skip_relic` (gold instead).
- **Run modifiers:** `modifiers.json`, one per run drawn from the seed (`Modifiers::idFor`), shown in the HUD. The `bonus` reaches every unit that fights on either side; `effects` (reroll discount, experience) hold for the player and the rival engines.
- **Shop lock:** action `lock_shop` (button or K) keeps what is left of the shop for the next round, once.

### Items and positioning

- **Items:** 18 in `items.json`, six each of weapon, armor and accessory, every one a `bonus` for the unit that wears it (plain buffs, existing rules, or the positional rules below). Items are not sold: they drop (`RunEngine::dropItems`, drawn by `Items::draw` from the seed, round and a counter). Beating a boss drops `Rules::BOSS_DROPS` (2), and a rival going out on a fight against you drops `Rules::KNOCKOUT_DROPS` (1); an item that finds the stash full is sold on the spot for `Rules::ITEM_SELL`. What dropped at the last collect is `RunEngine::$loot`, shown above the item tray until the next fight. Rival engines get the same: a rival that beats its boss-round opponent or knocks another rival out gets its drops. A unit wears one of each slot. Made-up boards carry about as many items as drops would have given by then: `BOSS_DROPS` per boss round passed, plus a knockout every six rounds after round 8 (`BotBoard::equip`, scaled like the board).
- **Positioning:** a unit's row is read from where it starts (row 1 is nearest the enemy, row 3 the back): `front_armor` and `front_hp_pct` pay only in front, `back_attack_pct` and `back_haste_pct` only behind; `opening_push` moves the nearest enemy back N tiles before tick 1 (`Battle::displace`). Placement already decided fights (see bot training), and these make the choice of row worth more than "melee in front".
- **Saving:** `stash`, `loot` and `item_draws` are saved with a default, so runs from before items load; a saved `armory` (the shop's items, removed) is ignored.

### Beasts: the bosses' headliners

- Each boss names a `beast` (`resources/game/gauntlet/beasts.json`): a unit in every way (`UnitRegistry` checks it like one and `unit()` finds it) that is never in `units()`, so never in the pool, a shop or a made-up board (`UnitRegistry::beasts()`). The run's catalogue includes them (marked `beast`) so the fight can name and draw them; the Units page shows them apart.
- On a boss board the beast and the boss's `adds` take the places of the round board's weakest units. The beast is one star until `Rules::BEAST_TWO_STARS` (30) and carries `Rules::BEAST_BONUS_PCT` (45) more health and attack on top of the boss's own `bonus` (`Rules::bossBonus(..., beast: true)`).
- **Measured** (300 runs, basic bot, seed 1; boss-round win rate with no beast / with it): round 5 68 / 73%, 10 47 / 41%, 15 49 / 44%. Tried and dropped: the beast as an extra unit on top of the board (round 5 23%, even at 55% strength 35%: board size decides the first boss), the escort joining small boards (20%), a two- and three-star beast from rounds 15 and 25 (every boss under 15% against a matched board), and a plain replacing beast with no bonus (round 5 87%, a pushover).
- Nine bosses for six boss rounds: each run meets them in its own order (`Relics::bossFor`), so a run sees six of the nine. Hollowhorn (taunt and shield), the Ashwing (burn and armor crack from the air) and the Coilback (pull, stun, wound) joined the first six. Tuned against a made-up board two rounds ahead (80 fights a round; win % at rounds 10/15/20/25): the first six average about 48/27/26/55; Hollowhorn 33/26/33/47, the Ashwing 42/36/37/71, the Coilback 47/31/36/68.
- They are drawn larger: `tools/sprites/beasts.py` builds them (`frame(r, k)` grows the model and the camera by `board_scale`), `render.py --beasts` writes the sheets on a canvas that much larger and puts `scale` in `aim.json`, and `ReplayBoard` draws the sprite box (and its shadow, badges and muzzle) that much larger.

### Trait balance (December)

- Fight win % of boards with each trait active (800 runs, basic bot, seed 1) spread 42.5 (Shade) to 51.8 (Roots), standard deviation 2.8. Changing only the special rules (Roots regeneration, Caster opening Energy, Shade lifesteal, Swarm per-ally speed, Skirmisher per-kill attack) moved almost nothing (Swarm +1.7, the rest under 1). With the stat buffs as well (Roots health 15/30/45 → 10/22/35%, Caster attack 10/20/35 → 8/16/28%, Shade attack speed 10/25/40 → 15/30/45%, Skirmisher 10/20 → 15/25%, Machine armor 8/16/26 → 10/20/30): spread 43.2 to 49.7, standard deviation 2.0. Coach check alongside: Ghost Operator 63.3% won against Commander's 61.3% over 600 runs on the same seeds, left as it is.

### Units that stood still

- A unit kept its target until it died and only stepped to a free tile strictly nearer by a walk that ignored units, so a melee unit whose target was hemmed in by its own allies waited tick after tick (11k of 39k decisions in 400 fights were a unit idle with another enemy in reach). Now (`Battle::decide`): a unit that cannot hit its target hits an enemy in reach instead (assassins and marksmen keep diving while there is a way), the way to a target goes around units (`walkingDistances(..., $mover)`), and a unit with no way at all goes for the nearest enemy it can reach. Units idle for 30+ ticks went from 7.6% to 1.0% (`BattleTest` "keeps units busy").
- Made-up boards field different units, like a player's (a copy only when a tier has run out): 69% of them had three or more of one unit, often a whole row of it.

### Difficulty (December)

- A run starts at a table of the player's choosing (`Rules::DIFFICULTIES`, `difficulty` on the start request, `RunEngine::$difficulty`, default `normal`): each rival earns `income_penalty` gold less a round than the player (negative earns more; kept on each rival's own engine as `income_penalty`), and the `stars_pct` share of rivals with the highest scale play for merges (`stars`), the rest shop plainly. Runs saved before keep the old table (penalty 2, the scale deciding).
- Why: with the pairings fixed, the old table was too easy for a person (a hosted run went 23-0, its board 1.5 to 2 times the rivals' power from round 11).
- Measured (200 runs each, picks, the `stars` bot as the player, seed 11), table as penalty/share → runs won, placement: 2/30 72.5%, 1.77; 2/100 70.5%; 1/60 55%; 1/100 61%; 0/60 39%, 3.31; 0/100 37%; -1/100 28%, 4.2. Income decides it; merging hardly does. Easy is 2/30 (the old table), normal 0/60, hard -1/100.
- `gauntlet:simulate --difficulty=easy|normal|hard`, or `--table='{"income_penalty":0,"stars_pct":60}'` to try one.
- Results keep the table (`gauntlet_results.difficulty`, migration `2026_12_14_000002`); the leaderboard ranks wins on a harder table first and shows the table. The run-over panel copies the run's report link (`GET /gauntlet/runs/{uuid}/report`).
- **Commander pass at the normal table** (1200 runs, picks, `stars` bot as the player, seeds 1000-6000; won %): Shade 57.3, Rootwarden 48.7, Swarmkeeper 44.0, Juggernaut 41.3, Revenant 38.7, Aeronaut 30.7, Bounty Hunter 30.7, Graviton 26.7 (±8); Coaches 34-46% and Sponsors 36-46%, inside the noise, left alone. Changed (240 runs each, seed 7000): Shade theme speed 15 → 10%, evade 10 → 6% (41.2%); Graviton theme 30 → 50% health and attack (42.1%); Bounty Hunter theme 10% attack / 10% crit → 28% attack, 15% crit, 22% health (46.7%; four theme units, like Graviton, so it needs the bigger numbers); Aeronaut theme 6% attack / 3% speed → 10% / 7% (41.7%).

### Daily run, scouting, shop odds and sound

- **Daily run** (`Run/Daily.php`, `POST /gauntlet/daily`, `gauntlet.daily`): the UTC date gives one seed (`Daily::seed`), and from it one team (`Daily::picks`), the run's modifier, the table's names and every shop. The table is `Daily::DIFFICULTY` (Normal) and ignores the player's rating, so it is the same for everyone; what differs is only what each player does. `RunEngine::$daily` holds the day and `gauntlet_results.daily` records it. A signed-in player has one try a day (`Game::dailyRunOf` sends them back to it); guests may play it but the day's board (`/gauntlet/leaderboard?board=today`) lists signed-in players only.
- **Scouting**: before rivals shop for a round, `RunEngine::noteRivalBoards` keeps the board each fought with (`rivals[i].seen`); `RunView` sends them as `scout` (flipped to the far side, with active traits counted by `UnitRegistry::countKey`). Only last round's boards: this round's board is what the Ghost Operator's `scout` buys. The standings' names open `ScoutDialog.vue`.
- **Shop odds**: `rules.odds`/`rules.nextOdds` from `Rules::SHOP_ODDS`, shown by the experience bar.
- **Sound**: `resources/js/lib/sound.ts`, Web Audio tones (no files): buy, sell, merge, reroll, level, place, relic, the fight's hits, crits and falls, and the verdict. One switch (`gauntlet-sound` in localStorage, the speaker button or M).

## Tables: Gauntlet with friends

A table is up to eight entrants in one game: the people who joined (at least one) and bots for the rest. Design choices:

- **Pacing:** ready-up plus an optional shop timer set by the host (none, 90 s, 3 min, 5 min). The round fights when every person in is ready or the timer ends; a bot (`RunBot`) finishes the shop of anyone who is not ready. Fights nobody watches are collected for them after 90 seconds.
- **Who fights whom:** people meet each other in the ordinary rounds (`Lobby::pairs`), at full damage. Boss rounds are fought by everyone against the boss. Bots fight people and each other by simulation, and damage to a bot is scaled by `RIVAL_DAMAGE_PCT` (55%).
- **Economy:** one shared pool of unit copies for all eight, as in a solo run's table; income and the shop are per person.
- **Unrated:** tables do not touch ratings, the leaderboard or the solo record.
- **Implementation:** `Table/TableEngine.php` wraps one `RunEngine` per entrant (people are `RunEngine::seated`), see `CLAUDE.md` for the flow. The run page is the solo page plus a table bar (clock, who is ready) and a Ready button in place of Fight.

### Table balance (`gauntlet:table-simulate`)

Whole tables played with the shop bot in every person seat (teams drawn at random from the table's seed), Normal made-up players, fair share 12.5% wins per seat:

| People at the table | Tables | Each person: wins / mean place                                        | Each made-up player: wins / mean place |
| ------------------- | ------ | --------------------------------------------------------------------- | -------------------------------------- |
| 1                   | 300    | 27.7% / 4.41                                                          | 10.3% / 4.51                           |
| 4                   | 300    | 18.0% / 4.68                                                          | 7.0% / 4.32                            |
| 8                   | 300    | 13.3, 9.7, 10.7, 10.7, 13.0, 14.0, 14.0, 14.7% by seat / 4.29 to 4.62 | none                                   |

- **No seat is favoured:** at eight people every seat sits within noise of 12.5% (about plus or minus 2 points) and of a mean place of 4.5. (A first run that gave each seat a fixed Commander made seats 1 and 7 look about a place worse; that was the Commander, not the seat, and the command now draws teams at random.)
- **People against made-up players:** the shop bot wins about twice its fair share against Normal made-up players (27.7% alone), so a real player should find Normal easy and may want Hard. With four people the people win more often than the made-up players (18% against 7%) yet place worse on average (4.68 against 4.32): they hit each other at full damage while the made-up players take `RIVAL_DAMAGE_PCT` from them, so people finish first or fall early. That is left as it is; if tables prove lopsided in play, the lever is `RIVAL_DAMAGE_PCT` or a stronger default table.
- A table runs about 20 to 25 rounds (median), at most round 31 counting the closing round.
