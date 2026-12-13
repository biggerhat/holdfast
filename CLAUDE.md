
## Design principle: the three parts of a team

- **Champion = the board.** It changes how you interact with the board: movement, range, tiles, traps, forced movement.
- **Coach = decisions.** It changes how you approach decisions: card flow, information, tempo, and what the opponent may answer with.
- **Sponsor = resources.** It changes how you manage resources: Energy, equipment and supplies, yours and the enemy's.
- Damage, Health and defence (damage, heal, ward, reduce_damage, retaliate) belong to everyone.
- `App\Game\Cards\Axes` classifies each effect; `tests/Unit/Game/DesignAxesTest.php` fails if a card that only one pack plays sits on another kind's axis. New cards must pass it.

## Walls and `pierce`

- **Walls stand on tile edges** (`Board::addWall`, keyed `Board::edgeKey`), not on tiles. They block walking, forced movement (a push into one does collision damage), Ram, "each adjacent enemy" effects, retreats, and any aimed card (`GameMatch::canSee`). Mountains are separate: impassable tiles that also block sight, now used sparingly.
- **Cards opt out with `"pierce": true`** in `cards.json` (and say "Pierces walls." in their text). It only skips walls: mountains still block sight. This is the main per-card balance lever for walls.
- **Movement that is not walking ignores walls by default:** jumps (blink), drones (launch and move), and the Rootwarden's root network does not grow through them. Flight (the Aeronaut's `flight` perk) is movement-only: it walks past walls for 1 extra movement per wall crossed, while targeting across walls stays a `pierce` decision per card.
- The classic map has no bare rock: each of the six lanes to the core is walled on both sides (`MapGenerator`). Generated maps put walls in point-symmetric pairs and `Maps::walkable` guarantees every open tile can still be reached.

## Time limits

- `RuleSet::roundLimit` (35) ends a match on tiles, then Health. `overloadFromRound` (15): from then on whoever holds strictly the fewest tiles takes 1 damage at the start of their turn (2 from ten rounds later). Overload damage must not end the turn (`dealDamage(..., endsTurn: false)`).
- Practice matches (`games.practice`) show lessons beside the board (`MatchPanel.vue` `lesson`).

## Deployment choice (optional rule)

- `games.deploy_choice` (set at creation) adds a `deploying` status between the lobby/draft and the match: the board is laid out from a fixed seed (`GameMatch::layoutBoard`), seats choose start tiles one at a time in a random order (public picks, `Engine\Deployment::legal`: edge tiles only, standable, at least 3 tiles from every other pick), bots choose with `Deployment::botChoice`, and when the last pick is in the **turn order is shuffled** (`GameMatch::start(..., $deployed)` then logs `turn_order`).
- Bot duels measure it: `holdfast:duel --deploy` also reports `first_won / games` (first mover wins about 53–58% either way, so the shuffle makes that edge a coin flip rather than removing it).
- Moving second is compensated: `RuleSet::lateSeatTiles` (2) gives every seat after the first extra starting tiles beside its start. Measured with `holdfast:duel --rules='{"lateSeatTiles":N}'` over 1000 games: 0 → 53.5% first-mover wins, 1 → 51.8%, 2 → 49.9%. Taking Energy from the first seat instead (tried as `firstSeatEnergyPenalty`, since removed) also did nothing measurable: with the tile bonus 0/1/2 gives 50.4/49.8/50.0% first-seat wins, without it 52.7/54.2/54.8% (noise is about ±1.6). Extra starting Energy (`lateSeatEnergy`, default 0) barely moves it (even +5 gives 51.7%), because the edge is board tempo, not Energy.
- Every game draws its turn order before turn 1 (`GameService::launch`, logged as `turn_order`), so the creator and join order give nothing. `HOLDFAST_SHUFFLE_TURN_ORDER=false` turns it off; phpunit and e2e do, because they assume seat 1 goes first.
- Walks are replayed one tile at a time on the board (`HexBoard` `moves` prop, `STEP_MS`), for every player.
- Spectators: `games.watch` shows a started match with no seat (no hands, no controls).
- Hosting notes: `docs/DEPLOY-FORGE.md`.

## Artwork

- Real art is optional and drop-in: `resources/art/...` by the naming rules in `docs/ART.md`, discovered by `resources/js/lib/art.ts` (`import.meta.glob`). `ChampionPortrait`, `CardArt` and `HexBoard` (tile, token, sprite, structure and drone art) use it when present and draw the SVG otherwise. `npm run art` lists what exists.
- Champion portraits and the board art are Blender renders: `tools/sprites/` (code-built models; `profile.py` writes the portraits, `terrain.py` the terrain tiles, `props.py` the Tower, Depot, wall, traps and drone, `render.py --board` the animated Champion sprites, `champions/<id>/<idle|move|attack|hit>.webp`). Style: people, not robots (faces, hair, matte cloth); see its README.
- Owner colour on board art: a piece with a `-glow` file (drone, structures) is drawn as the image plus a rect in the seat colour through an SVG `<mask>` of the glow (`HexBoard`); walls are one rotated image per edge (`HexCanvas`, each marked `data-wall`). The Gauntlet's `ReplayBoard` uses the same terrain art.
- Champion sprites on the Holdfast board (`HexBoard`, `spriteArt` in `art.ts`) replace the round token when all their sheets exist (idle, move, hit and the five aimed attacks; a Champion attacks turned towards the one it hit): a nested `<svg>` whose `viewBox` picks the frame, the glow row through the same mask trick, flipped to face where the Champion last moved or struck. One board clock (10 fps) drives them; reduced motion shows the first idle frame. The click area stays inside the Champion's own tile. The Gauntlet's `ReplayBoard` does the same for units (`unitSpriteArt`, `resources/art/units/<id>/`, summoned `drone`/`barricade`/`sprout` included), taking attack and hit frames from the replay's strike and hurt-number ages so scrubbing stays in step. A unit's attack is rendered in five directions (`attack-u` … `attack-d`, `AIMS` in `art.ts`): the board picks the one nearest its target, mirrored for the left, and starts the strike line at the muzzle from `aim.json` once the shot fires. The Gauntlet boards keep the arena's own shape (8:9), as wide as the screen allows while the bench still fits beside it.

- Gauntlet units have icons too: `resources/art/unit-icons/<unit id>.svg` (game-icons.net, credited in `resources/game/unit_icon_credits.json`; `CreditsTest` fails for a unit without one). Drawn by `UnitIcon.vue` (shop, bench, units page) and, for a unit without a rendered sprite, the board token in `ReplayBoard.vue`, falling back to the theme emblem.
- Card pictures: each card has a game-icons.net icon (`resources/art/card-icons/<id>.svg`, credited on `/credits`); see `docs/ART.md`. Card faces (`CardFace.vue`) are always 5:7 and laid out in container units, so every card is the same size and style at any width.

## Lore

- The story is in `docs/LORE.md` (the world of Moor, the Anchors, the Silence, the peoples, each Champion, Coach and Sponsor). Players read it from the data: `lore` in `components.json`, `resources/game/lore.json` (the `/lore` page, `Lore.vue`) a `flavor` line on every card (kept out of `CardDefinition::toArray()`, so matches stay small; `cardMap` adds it for the Cards page) and every Gauntlet unit, boss, relic, arena rule, camp visitor and item (`tests/Feature/LoreTest.php` checks they exist), and the Archive (`/archive`, `resources/game/archive.json`, `App\Services\Lore\Archive`: documents unlocked by finished matches and runs; every Champion, Coach and Sponsor needs one, `ArchiveTest`). New characters, units, bosses and relics need lore that fits the document.
- The Shade and the Gravimetrist are Vesh (an alien people) and are "they"; the Shade's model uses `vesh_head` (`tools/sprites/characters.py`).

## Updates page

- `/updates` lists player-facing changes from `resources/game/updates.json` (newest date first; each entry has `date`, `title`, `summary` and `items` of `{tag, text}`). Add an entry (or items to today's) with each PR that changes how the game plays or looks. Tags used: Rules, Cards, Champions, Balance, Screen, Art.

## Power Struggle pitching

- A bid is paid from cards first, then Energy: each side may pitch up to `RuleSet::struggleCards` (2) cards into its bids (`GameMatch::bid/contest`, `pitchIntoBid`, `bidCeiling`); pitched cards are lost win or lose, and a player who cannot beat the standing bid even with their cards concedes automatically.
- Cards with `struggle_win` in `cards.json` (all pitch-2 cards: draw / gain_energy / heal 1, by pack kind) pay the winner when pitched into the winning bid.
- Bots pitch in `Bot::struggleMove`, weighing the struggle's swing against the cost of the cards (easy bots never pitch).
- Log card names are clickable (`GameLog.vue` opens the card in a dialog); only cards named in that entry's data are linked.

## Free movement

- There is no Move phase (the old one, and its `freeMovement` flag, `endMovePhase` and `moveLater`, are gone). A turn starts in Play and Speed is one pool spent any time, between cards. Phases are just `Respawn` and `Play`; saved games from the old phase load as Play.
- Measured with `holdfast:simulate` (3000 mixed-map games): it made Rootwarden (forest discount splits well) the clear outlier, so Rootwarden Health is 9 and Bounty Hunter Health 11; Champion win rates now sit at 48-53%. Bots walk up before their cards, spend leftover movement after, and `Bot::kite` steps ranged Champions back out of reach when they are behind on Health (kiting while ahead cost the Bounty Hunter tempo).

## Long games and respawning

- `RuleSet::respawnNeedsTiles` (default true): a fallen Champion that cannot pay the respawn tile cost (`deaths * tilesLostPerDeath`) and keep one tile is out. Also available, off by default: `maxDeaths` (the Nth fall is final) and `respawnDecay` (each respawn returns with that fraction of the last one's Health).
- `holdfast:simulate` now reports game length (median, p90, % past round 25) and falls per game. 3000 mixed-map games, seed 2000: baseline median 17 rounds, 27.5% run past round 25, 6.0 falls per game. `respawnNeedsTiles` alone: median 14, 12.8% past 25, 4.1 falls. With `tilesLostPerDeath` 2: median 12, 7.1%, 3.0 falls. `maxDeaths` 3/4/5: median 11/13/15, 7.5/9.3/12.3% past 25. `respawnDecay` 0.6: 10.3%. `overloadFromRound` 10: 22.0%. `respawnHealthFraction` 0.3: 17.7%. `tilesLostPerDeath` 2 alone: 25.8%. `roundLimit` 25 only moves the cap.
- Card text uses two keywords, defined once in `resources/js/lib/glossary.ts` (underlined with a tooltip on cards and listed on the Rules page): **Spoils: Reward.** (capital after the colon) (the `struggle_win` clause, paid when the card is pitched into a winning bid) and **Closer.** (the `ends_turn` flag). Write the keyword, not the long sentence, in new cards.
- Cards with `ends_turn` (Shockwave, Shield Bash, Garrison, Take Back, Private Physician) end the turn when they resolve; the bot walks first and plays them last.

## Structures, teams, veterans, pace and ratings

- **Structures** (`Engine\Structures` trait, `Board::build/structureAt/structureStanding`): once a turn a player buys a Tower, Depot (or a Barricade wall) on a tile they own (`buildStructure`, action `build`). A structure only works while its builder holds the tile (`Board::structures()` filters); the new owner pays the build cost to `takeStructure` it ('capture' or 'dismantle', action `take_structure`). Costs and the cap are `RuleSet::towerCost/depotCost/barricadeCost/maxStructures`. Bots build in `Bot::build`.
- **Veterans**: `RuleSet::veteranFromRound` (8); each Champion has a `veteran` block in `components.json` (stats and heal) applied at the start of its next turn. Tune with `holdfast:simulate` (Champion win rates should stay inside 46-55%).
- **Teams** (`RuleSet::teams`, `games.team_mode`, 4 players): seats 1 and 3 against 2 and 4, turn order interleaved at launch. `GameMatch::areAllies/teamTiles`; allies cannot be targeted, pulled, hit by adjacent effects or trigger each other's traps; tiles and the win are shared. Team games are not rated. Bot-only team tests live in `TeamsTest`.
- **Pace** (`games.turn_hours`, `turn_deadline`, `deadline_actor`): Daily/Relaxed games get a clock per decision, an email (`YourTurn`) and `holdfast:async-tick` (scheduled every 5 minutes) plays on for anyone who runs out of time via an easy bot. `GET /health` reports an overdue game or a silent scheduler.
- **Ratings and stats**: `RatingService` (Elo, K 24) moves signed-in players' ratings once per finished non-practice, non-team match against another signed-in human. `/stats` aggregates real matches; finished guest matches can be claimed (`games.claim`) and shared (`games.result`).
- **E2E**: run the full browser suite before merging UI changes; after a Laravel or Inertia upgrade run `php artisan view:clear` first (stale compiled views break the page boot). Inertia 3 does not call `onFinish` for a visit another visit cancelled (a live refresh does), so a flag set before a visit (`busy`) is cleared in `onCancel` too.
- **Player pages**: `/players/{user}` (`PlayerController`, `Player.vue`) is public: name, rating, rank, record per Champion and recent finished non-practice matches (links to `games.result`); no email and no unfinished games. The leaderboard links to it.
- **Checks**: `npm run types` (vue-tsc, clean; it runs in CI) and the `e2e` workflow (`.github/workflows/e2e.yml`, installs Chromium and runs `npm run e2e`). `mine.owned` in the match view lists the tiles the viewer holds all game (building and respawning both pick from it).

## Two games on one site

- `/` is the front door (`Welcome.vue`: both games, plus each Champion's two roles); the card duel's landing is `/holdfast` (`Holdfast/Home.vue`, `holdfast.index`); the Gauntlet's is `/gauntlet`. `SiteLayout` picks the nav by route (`gauntlet.*` vs the Holdfast pages; neither on the front door, dashboard and shared pages) and has a game switch.
- Gauntlet runs are `games` rows with a seat too, so **every Holdfast query over seats or games must filter `game_type`** (dashboard, player page, `/stats` do; `Game::isHoldfast()`). Gauntlet has its own record: `GauntletResult::summary`.
- Gauntlet reference: `/gauntlet/rules` (numbers come from `Gauntlet\Run\Rules`, never copy them into the page) and `/gauntlet/units`. The Characters page shows each Champion's Commander role (`commanderRoles`).
- A Commander's id is the Champion's id (`warden` is the Juggernaut, `marksman` the Bounty Hunter): players see names, never ids.
- Gauntlet UI conventions: tier colours come from `lib/gauntlet.ts` (`TIER_BORDER`/`TIER_TEXT`, used by the shop, bench, run-over list and start page); Gauntlet's accent is fuchsia (cyan stays Holdfast's); the run page is `Run.vue` (board, actions, keys: a fight needs Shift+F, mouse drag and drop in `onPointer*`) with `RunHud`, `RunOver`, `BenchStrip`, `StandingsTable` and `RunSidebar` beside it, the shop in `ShopDialog.vue` (`ShopPanel.vue`; scrolls sideways on phones; opens after each fight, with the Shop button or B), a phone bar (`mobile-bar`) and a first-round guide; the HUD's opponent read is `RunView::matchup` (unit tiers only, a hint); the fight is `FightStage.vue`, played on the board itself: the server's `fight` holds the result and the page sends `collect` only when the replay ends, so no verdict, gold or standings show before then (Esc skips, then leaves). Do not use `text-slate-500` or darker for text that carries information (contrast). `e2e/scenarios/gauntlet.mjs` plays a first round.
- Every unit is drawn by `UnitCard.vue` (shop, sidebar, Units page, `UnitDialog.vue`): the same sections in the same order (header, traits (never the role: it is not a trait), a fixed six-cell stat grid, Attack / Passive / Ultimate, star perks, footer slot), `brief` for the shop (names only; the `i` button opens the whole card), `roomy` plus `perks` elsewhere. A new unit field shows up in that one component. Rows a unit lacks still show ("None"), so cards never change shape; the e2e scenario checks that the shop cards share one height.
- Boss rounds and relics (`Run/Relics.php`, `resources/game/gauntlet/relics.json` and `bosses.json`): every 5th round is a boss (a beast leading a normal made-up board, the boss's `bonus` on every unit, never a ghost); beating it offers three relics (`relic`/`skip_relic` actions, `RunEngine::$offer` blocks `ready` until answered). A relic is a Coach-style `bonus` and/or `enemy` block. `RelicDialog.vue` shows the offer after the fight is left, before the shop opens. Details and numbers: `docs/AUTOBATTLER.md`.

- The Gauntlet table: eight players (you, saved-run rivals, bots), health and placement, `Run/Lobby.php`; see `docs/AUTOBATTLER.md` ("The table").

## Review and checks

- **PR review**: `.claude/skills/pr-review/SKILL.md` is the checklist (Laravel, Inertia, Reverb, visual design, game rules); ask for "a PR review" and it is used. It starts by running the gates below.
- **Run `composer check`** before a PR: it runs every fast gate below (Pint, PHPStan, Prettier, ESLint, vue-tsc, Pest). Then `/pr-review`; UI changes also need `npm run build && npm run e2e`.
- **Gates**: Larastan (`phpstan.neon`, level 5; `phpstan-baseline.neon` holds old findings only, so new code must be clean; raise the level a step at a time), `tests/Feature/ProjectRulesTest.php` (every Inertia page exists, `router.reload` always names `only`, no `text-slate-500`+ text beyond the allowlist, the Reverb payload is the version only) and the `a11y` e2e scenario (axe WCAG A/AA on the public pages at 390 and 1280 px, no sideways scroll, screenshots in `e2e/results`; its `KNOWN` list may only shrink).

- **Augments, run modifiers and the shop lock** (`Relics.php`, `Modifiers.php`, `augments` are relics with `"augment": true` in `relics.json`, `modifiers.json`): rounds `Rules::AUGMENT_ROUNDS` (2, 7, 12, 17: never a boss or camp round) open with three augments to pick (`relic`/`skip_relic` actions, same dialog as boss relics). Augments may carry `effects` (Coach-style) as well as `bonus`/`enemy`. `RunEngine::$modifier` is drawn from the seed at `start`, shared by rival engines, adds its `effects` to `effect()` and its `bonus` to every unit that fights (opponents that are not rival engines get it in `rehearse`); runs saved before have none. `lock_shop` keeps the shop for the next `beginRound` once.

- **Items and positioning** (`Run/Items.php`, `resources/game/gauntlet/items.json`): a held unit is `{unit, star, items?: {weapon|armor|accessory: id}}`. Items are not sold: they drop into `$stash` (`Rules::STASH_SIZE`; one that finds it full is sold), `Rules::BOSS_DROPS` for a boss beaten and `KNOCKOUT_DROPS` for a rival knocked out (`RunEngine::dropItems`, `$loot` shows the last ones; rival engines get theirs too). They and are put on with `equip`, taken off with `unequip`, sold with `sell_item`. Selling a unit returns its gear and a merge keeps one of each slot (`mergeThree`). `Battle` adds a unit's `items` to its `bonus`, so any board that names `items` (the player's, saved ghosts, `BotBoard::equip` from round 4, rival engines) fights with them. Positional rules (`front_armor`, `front_hp_pct`, `back_attack_pct`, `back_haste_pct`) read the unit's start row (1 front, 3 back) when the fight is built; `opening_push` shoves the nearest enemy back at tick 0. `RunBot` equips what drops; runs saved before items load with an empty stash (an old `armory` is ignored). UI: `ItemTray.vue` (the stash and the spoils).
- **Beasts** (`resources/game/gauntlet/beasts.json`): every boss is led by an alien beast (`bosses.json` `beast`), a unit `UnitRegistry::unit()` finds but `units()` never lists (no pool, shop or made-up board). It takes the weakest unit's place, with `Rules::BEAST_BONUS_PCT`; models in `tools/sprites/beasts.py`, drawn larger (aim.json `scale`). Unit idle and walk sheets are also turned five ways (`render.py --turn`, `idle-<dir>`/`move-<dir>`), picked by the unit's `heading` in `ReplayBoard`. Numbers: `docs/AUTOBATTLER.md`.
- **Unit pictures and trait icons**: `resources/art/units/<id>/portrait.webp` (`tools/sprites/profile.py --units`, `UnitPortrait.vue`, on every `UnitCard`) and `resources/art/trait-icons/<trait>.svg` (game-icons.net, `trait_icon_credits.json`, `TraitIcon.vue`; `CreditsTest` fails for a trait without one). The Units page filters by any trait.
- **Fights**: a unit that cannot reach its target hits what is in reach or picks another (`Battle::decide`); `BattleTest` fails if units stand idle again.
