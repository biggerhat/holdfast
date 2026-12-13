# A third game: a hex RTS (plan)

Status: **proposal, nothing built.** This is a plan for a real-time-with-pause strategy game on the same hex board, with the same eight Champions as heroes. It follows how the Gauntlet was added: a new `GameType`, a new engine behind the same contract, shared data and art, its own pages. Numbers here are starting points to be measured with a simulator, not decisions.

## 1. What it is

A short, readable RTS for two to four players (and bots) on the hex maps the site already makes. Each side has a **Champion as its hero**, a **base**, and an economy that feeds a small army. A match lasts 10 to 20 minutes live, or runs **asynchronously in turns of simulated time** (the same way Holdfast's Daily and Relaxed pace works), so it fits a site whose games are played by link, with no accounts needed.

Design goals, in order:

1. **Readable on a phone.** Hex tiles, few unit types, no micro that needs a mouse. One thumb can play it.
2. **Deterministic.** Integer maths and a seeded source, like `Battle`: the same orders replay to the same match. This is what makes async play, replays, spectating and bot simulation possible.
3. **Reuse.** Hex maths, maps and walls, Champion identities, unit art and icons, the bot-and-simulator workflow, and the `GameEngine` contract.
4. **Its own thing.** Not the Gauntlet with a mouse. The decisions are about _where_ and _when_: expansion, scouting, timing and positioning.

## 2. What is reused

| Part                                                                                                   | Reused as                                                                      |
| ------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------ |
| `Hex`, `HexGrid` (distance, rings, `reachable`, `hasLineOfSight`)                                      | Movement, vision, range, area effects. Pathfinding extends `reachable`.        |
| `HexMap`, `MapGenerator`, `Maps::walkable`, walls on edges, `pierce`                                   | Maps with lanes, chokepoints and walls. Resource nodes are a new tile feature. |
| `GameEngine`, `GameType`, `BotDriver`, `GameService`, async clock, Reverb `GameUpdated` (version only) | The whole server side: actions, saved state, pace, notifications, spectators.  |
| `Battle`'s tick loop and `Combatant`                                                                   | The seed of the combat step (see 4), already integer-only and tested.          |
| Champions (`components.json`), Gauntlet units (`units.json`), traits                                   | Heroes and the unit roster, re-costed for an economy.                          |
| `UnitCard`/`UnitIcon`, art lookup, `ReplayBoard`, `useReplay`                                          | Drawing units, and watching a match back.                                      |
| Rating, stats, player pages, claim/share of guest results                                              | As the Gauntlet's did: a per-game record, `game_type` filtered.                |

`CLAUDE.md` already says every Holdfast query over seats or games must filter `game_type`; a third type extends that rule and the `GameTypes` registry, nothing more.

## 3. The three parts of a team, again

The existing principle carries over, with the RTS's own meaning for each:

- **Champion = the board.** The hero is the one unit that is not bought. Its signature action is a map-shaping ability (a Juggernaut breaches or builds a wall edge, a Shade moves unseen, a Graviton pulls, an Aeronaut flies over walls, a Rootwarden spreads vision and income along forest, a Swarmkeeper fields cheap numbers). Its passive changes how the army moves or fights.
- **Coach = decisions.** How orders work: queue length, a pause budget, rally and formation orders, how much the opponent sees, how far ahead you can plan. Information and tempo, not damage.
- **Sponsor = resources.** Income shape and what the enemy can spend: supply, trade, salvage, tariffs, a bounty on kills.
- Health, damage and defence belong to everyone (`Axes` classifies them, and a test like `DesignAxesTest` keeps it honest).

Picks are made before the match (draft or direct), as in the Gauntlet's team card.

## 4. Core rules (first draft)

**Time.** The match runs in fixed ticks (10 per simulated second). Live play streams ticks; async play advances N simulated seconds per turn and stops when a player's orders are due. Everything inside a tick is a pure function of state and the orders given.

**Map.** The existing arena grid, scaled up (radius 8 to 12), point-symmetric for two players, with:

- **Bases** at the edges (the start-tile logic of `Deployment` and `StartPositions` already picks fair edge tiles).
- **Resource nodes** on tiles (one kind to start: _Ore_), placed in symmetric pairs by `MapGenerator`. Holding a node means a worker or an outpost stands on it.
- **Walls and mountains** as now; `pierce` becomes a per-unit trait for ranged units.
- **Fog of war**: vision radius per unit (`hasLineOfSight` already handles walls and mountains).

**Economy.** One resource at first (Ore), mined by **Workers** at nodes, delivered to the base. Supply cap raised by buildings. Gold-and-interest from the Gauntlet is _not_ reused: income here is territory-based, so the map matters. Sponsors bend this curve.

**Production.** Buildings (Barracks, Workshop, Tower, Depot, reusing the Holdfast structure names where they fit) train units from the Gauntlet roster by tier: tier 1 from the start, higher tiers behind an **Armoury** tech step. Cost, build time and supply per unit are derived from the existing `tier` and stats, then tuned.

**Orders.** Move, attack-move, hold, rally, build, train, use ability. The unit of control is a **group** (a squad), not a single unit: this is what keeps it phone-playable and keeps the action list small and validatable.

**Combat.** The Gauntlet `Battle` rules, extended: units already have hp, attack, range, `attack_interval`, `move_interval`, armor, energy and an ability. What is new in an RTS: they move along orders instead of an auto-target AI, take cover behind walls, and are fed by production. `Battle::tick` becomes the combat part of a larger `Sim::tick`.

**Heroes.** One per side, strong, revived at the base for a cost and a delay (the Holdfast `respawn` idea: a fall costs tempo, tiles or income).

**Victory.** Destroy the enemy base core; or, at a time limit, hold more nodes then more base health (the same tiebreak spirit as `roundLimit`). A comeback rule (overload, as in Holdfast) stops stalls: from a set time, the side holding fewest nodes loses supply.

## 5. Architecture

New code, mirroring the Gauntlet's layout:

```
app/Game/Rts/
  RtsEngine.php        implements GameEngine (state, act(), tick advance, toArray/fromArray)
  Rules.php            every number (never copied into pages)
  Sim/                 Tick, Orders, Pathing, Vision, Economy, Production, Combat (from Battle)
  Map/                 resource nodes, bases (extends HexMap)
  Bot/                 RtsBot, RtsBotDriver (BotDriver)
app/Game/Types/RtsType.php           GameType (key 'rts')
resources/game/rts/                   units, buildings, resources, maps (JSON, validated on load)
resources/js/pages/Rts/              Home, Rules, Match, Units
resources/js/components/rts/         MatchBoard, OrderBar, ProductionPanel, MiniMap, FogLayer
```

Rules that carry over from the Gauntlet's hard-won conventions:

- **State is plain arrays**, saved as JSON, with a default for every new field so older matches load.
- **Private information is computed server-side per viewer.** Fog of war is the point: a client must never receive units it cannot see. `RtsView::for($engine, $seat)` filters state to what that seat sees, so a bug in the page cannot leak it. This is the biggest difference from the Gauntlet, where the opponent was public.
- **Reverb sends only a version**, as now; a client then fetches its own view. Live play uses a short poll or the same version signal at tick boundaries, not state in the event.
- **Async play** reuses `turn_deadline`: a match is a sequence of order windows, and `holdfast:async-tick` plays on for anyone who runs out of time using the easy bot (orders: keep producing, defend, attack-move when ahead).
- **Replays** are the order log plus the seed; `useReplay` plays the match back, and a spectator `watch` page follows the same rule (no hidden info for live spectators beyond a delay).
- `GauntletType` shows the shape of a `GameType`; `GameTypes` registers it; the front door (`Welcome.vue`) and `SiteLayout` get a third game and a nav by route (`rts.*`).

## 6. Bots and measurement

The reason the Gauntlet balances well is `gauntlet:simulate`. Build its equivalent first, before any UI:

- `rts:simulate --runs --bot=easy|basic|rush|econ --map=...` plays whole matches headless and reports win rates by Champion, by opening, by map, match length and economy curves.
- Bots are scripted build orders with a few rules (expand, defend, push when ahead, retreat when behind): a **rush** bot, an **economy** bot, a **defensive** bot, so rock-paper-scissors balance can be measured (rush beats greedy economy, defence beats rush, economy beats turtling).
- Targets, as for the other games: Champion win rates inside about 46 to 55%, first-player edge near zero (a measured start-tile or supply compensation, as `lateSeatTiles` is), median length in the 10 to 20 minute band.

## 7. Phases

1. **Spec and numbers.** `Rules`, unit and building JSON, map features, with validators (units, costs and Champions checked on load like `units.json` and `relics.json`). Output: loads, tests green, no gameplay.
2. **Headless engine.** `RtsEngine` with tick, orders, pathing, economy, production, combat, vision; deterministic; property tests (same seed and orders, same match; no state mutation outside a tick). Output: a match plays to a win from a script.
3. **Bots and simulator.** `rts:simulate` and three bots. First balance pass on units and the economy curve. Output: win-rate tables in this document.
4. **Champions as heroes.** The eight signatures as abilities, tuned by the simulator against the 46 to 55% band. `DesignAxesTest`-style test for the three-parts rule.
5. **Server and async.** `RtsType`, `GameService` wiring, per-viewer views with fog, actions endpoint with a Form Request, Reverb version signal, async clock, notification mail. Output: a match playable by `curl` and by bots over the real routes.
6. **UI.** Board with fog, group selection, order bar, production panel, minimap, phone layout first (390 px, no sideways scroll), the `a11y` e2e scan, and an e2e scenario that plays a first minutes. Keyboard and touch parity.
7. **Polish and release.** Practice vs bots with lessons (like Holdfast `practice`), replay and spectate, rating and player page record, updates entry, credits for any new art, `/rts/rules` page reading numbers from `Rules`.

Each phase is one PR, merged only with `composer check` green, a `/pr-review` pass, and for UI the browser suite.

## 8. Risks and open questions

- **Scope.** An RTS is much larger than the Gauntlet. The mitigations are small unit counts, group orders, one resource, one map family and no tech tree at first. If phase 3 numbers are not fun on paper, stop before any UI.
- **Pathfinding cost and determinism.** Many units on a hex grid with walls on edges: A* per group, not per unit, with integer costs and a fixed tie-break order. Performance must be measured at 100 units over a 20-minute match, since the server replays ticks.
- **Real time versus async.** Live and async feel different. The plan treats async (turns of simulated time) as the primary mode, since it matches the site, and live as the same engine at a faster cadence; if live play proves laggy over Reverb, ship async only.
- **Fog and cheating.** Per-viewer state filtering must be tested like a security boundary (a test that a seat's view never contains a hidden unit).
- **Do the Champions make sense as heroes?** Each Champion's Holdfast kit (cards, energy, movement) is about turns. Some map well (Aeronaut flight, Graviton pulls, Rootwarden's network), some need an RTS reinterpretation. Phase 4 is where this is decided; the fallback is new hero names on the same eight identities.
- **Gauntlet units in an economy.** Units balanced for auto-battle fights (placement-free, no production time) will not balance as bought-and-built units. Expect a re-cost pass, and a smaller roster than 32 units at first.
- **Overlap with the other two games.** If the Gauntlet's shared pool, bots and events are what players like, the RTS should lean on the same authored charm (traits, relics as map events) rather than only on mechanics.

## 9. First small step

Before committing to phases 1 to 6: build only the headless engine's tick, vision, economy and a worker-and-barracks loop in a throwaway branch, run 200 scripted mirror matches, and see whether the curve of army size over time looks like a game. That is a day of work, uses nothing from the UI, and answers the main question (is there a game here) cheaply.
