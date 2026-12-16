# Siege: the attacker AI

Why: the player could surround five of the Reactor Core's six sides with towers and walls and force every attacker down one kill aisle, and the enemy walked into it blindly. The fix is that walls and towers cost the enemy _time to path through_ instead of blocking it. Numbers live in `resources/game/siege.json` (`pathing`, `structures`, `extras`); the code is `App\Game\Siege\Pathing`, `WaveSim` and `SiegeEngine`.

## How it works

- Every wall (barricade edge) and structure tile has Health (`hp` per level). To a walker it costs `(Health / its damage a tick) / its move time * wallWeight` steps.
- A tile under fire costs `dangerWeight` times the share of the walker's Health the towers would take crossing it (times `danger_scale`). Early waves read none of it (`danger_from_wave`), later ones all of it (`danger_ramp_waves`).
- One Dijkstra flow field per archetype, from the core outward: rams (`wall` 0.5, `danger` 0), infantry (1.5, 1), skirmishers (3.5, 0.4). Fliers ignore structures. Fields are rebuilt only when the map changes.
- A walker whose next tile or edge holds something stops and attacks it, and stays on it unless the way round is cheaper by `hysteresis` steps. A worn wall is cheaper, so the others join the breach.
- Tuning dial: `wall` weight against `danger` weight (and the Health of walls). Measure it with `php artisan holdfast:siege --layouts --only=<champion> --runs=10`.

## The notes, item by item

| Note                                                    | Status                                                                                                                                                            |
| ------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Costed walls and towers; attack-when-blocked            | Built (`Pathing::field`, `WaveSim`)                                                                                                                               |
| Danger cost                                             | Built, ramped in by wave                                                                                                                                          |
| Per-archetype weights                                   | Built (ram, infantry, fast; flyer ignores)                                                                                                                        |
| Damaged-wall discount                                   | Built (cost follows current Health)                                                                                                                               |
| Recompute only when the map changes                     | Built (invalidated on a fall, a Health quarter, a bridge)                                                                                                         |
| Hysteresis                                              | Built (`hysteresis`)                                                                                                                                              |
| Towers that shoot a unit can become its target          | Built for rams only (`aggro_kinds`); every kind killed towers and the bot fell from wave 19 to 7                                                                  |
| Breach warnings                                         | Built: red `!` before the wave (`SiegeEngine::forecast`), a horn on the first strike in the replay                                                                |
| Wall repair (not while under attack)                    | Built: `repair`, `repair_all`, between waves only                                                                                                                 |
| Reinforced walls                                        | Built: three barricade levels (`upgrade_wall`)                                                                                                                    |
| Boiling oil / murder holes; moat                        | Built: Oil Cauldron (only hits walkers that are breaking something), Moat (slows, blocks nothing)                                                                 |
| Rubble                                                  | Built: a fallen wall or tower blocks building for `rubble_waves` and slows the tile                                                                               |
| Debug overlay                                           | Built: "Enemy plans" shows routes per kind and a cost map                                                                                                         |
| Difficulty scaling                                      | Danger awareness ramps with the wave. "Coordinated breaches" comes from the shared field, hysteresis and the damaged-wall discount rather than a separate planner |
| Balance sim                                             | Built: `holdfast:siege --layouts`                                                                                                                                 |
| Death heatmap                                           | Built: `$deaths`, fading, a cost on those tiles                                                                                                                   |
| Crowding cost                                           | Built: a walker prices stepping onto a crowded tile                                                                                                               |
| Frustration                                             | Built: a lane whose cost per straight-line tile is high makes `frustrated` enemies                                                                                |
| Siege towers (bridge a wall)                            | Built: Siege Tower                                                                                                                                                |
| Tunnelers with a warning                                | Built: Tunneler, told where it surfaces before the wave                                                                                                           |
| Enemy artillery on tower clusters                       | Built: Catapult                                                                                                                                                   |
| Wall upkeep; no-build zones near spawns                 | Built: `upkeep_every`, `no_build_radius`                                                                                                                          |
| Spawn side picked and announced early                   | Already there (the next wave's corners are lit, and the wave after)                                                                                               |
| Waves split into columns aimed at different gates       | Not built as a separate rule: waves already split across up to four lanes, and each column follows its own flow field                                             |
| Gates for friendly units                                | Not built: the Champion is placed, not walked, and there are no friendly mobile units for a gate to let through                                                   |
| Varied goals, outer objectives that give reinforcements | Not built: they need a second win/lose condition and new board content, which is a design of its own                                                              |
| Ladders/bodies piling into ramps                        | Crowding covers the piling; there are no ramps on the board                                                                                                       |

## Still to do

- Retune with more runs: `holdfast:siege --runs=96` per Champion, and the layouts, before changing `hit_pct`, wall Health or the archetype weights.
