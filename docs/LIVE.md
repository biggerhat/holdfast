# Live play (a spike)

A real-time hex arena to find out what live play would take on this stack. It is hidden (`/live`, not linked) and small on purpose:
up to four players in one room, moving a tile at a time and striking each other, first to five downs wins. Nothing is persisted.

## Pieces

- `App\Game\Live\LiveRoom`: the room as a **pure simulation** (no sockets, no clock). Time is in ticks (100 ms). Clients send intents
  (`move`, `attack`, `stop`); `step()` applies them; `snapshot()` is what changed. Tests and the simulator step it by hand.
- `App\Game\Live\LiveServer`: a websocket server on the ReactPHP loop (`ratchet/rfc6455` and `react/socket`, both already installed
  for Reverb). Rooms live in memory, a fixed-step clock (it catches up a late timer, never more than 3 ticks) steps them, and each
  room's snapshot is encoded and framed once and written to its connections, only when something changed (plus a heartbeat every
  5 ticks). It checks size, rate (30 messages a second) and shape before a room sees anything.
- `App\Game\Live\LiveToken`: the web app signs a short-lived claim (room, session id, name) with the app key (`POST /live/join`); the
  game server verifies it with no database. The session id is how a dropped connection gets its seat back (kept `GRACE_TICKS`).
- `php artisan live:serve` (`config/live.php`, `LIVE_PORT` 8090, `LIVE_URL` for a proxied `wss://`), `live:simulate` (bots in the room
  code, no network: measures the simulation), `live:load` (bots over real websockets against a running server).
- Page: `Live/Play.vue`, `composables/useLiveRoom.ts`, `types/live.ts`. The board glides figures between snapshots; the cooldown bar
  counts from `ready_at` with an estimated room clock, so idle ticks need no message.
- Tests: `tests/Unit/Game/LiveRoomTest.php`, `tests/Feature/LiveTest.php`, e2e `live` (two browsers on the real server; `e2e/run.mjs`
  starts `live:serve` on `LIVE_PORT`, default 8090).

## What it measured (a dev machine under WSL2, load client on the same box)

|                                                   | result                                                                                                   |
| ------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| Simulation alone (`live:simulate`, 4 bots a room) | about 36 microseconds a room a tick including JSON encoding: 300 rooms (1200 players) about 11 ms a tick |
| Real sockets (`live:load`), 200 players           | server tick 9-11 ms of a 100 ms budget, round trip about 10 ms (p99 about 45)                            |
| Real sockets, 600 players                         | server tick 35-45 ms, round trip about 40 ms (p99 about 60-80)                                           |
| Cost per outbound write                           | about 55-70 microseconds: the socket writes, not the game, set the limit                                 |
| Match length (bots, 4 a room)                     | median about 28 s to five downs                                                                          |

So one core carries roughly **700-1000 concurrent players** at half the tick budget, which is hundreds of rooms.

Limits found:

- **`stream_select` caps a process at about 1,000 sockets** ("recompile PHP with a larger FD_SETSIZE": it also stopped the 1200-bot load
  run). Past that: `ext-ev`, `ext-event` or `ext-uv` (ReactPHP picks them up), or several `live:serve` processes behind a router.
- Rooms with players who left linger for the 30 s grace (they keep being stepped).
- A respawn lands on the spawn tile even if someone stands there.
- No persistence: a restart ends every room. No matchmaking, ratings, spectators or room-to-room moves.

## Next, if it is worth it

1. Decide the game (arena, dungeon, objective) and give it its own rules in JSON like the others.
2. A room registry in Redis and several workers (sticky by room), snapshots of rooms for restarts, results into `games`
   (`game_type`; every seat query must filter it).
3. Deltas instead of whole snapshots, and the event extension for the loop.
4. Hosting: see `docs/DEPLOY-FORGE.md` ("Live game server").

## Delve (dungeon prototype)

The same server hosts a second game, `Delve`: `/delve` joins room `delve:<code>`. The simulation is `App\Game\Delve\Delve` (a `LiveSim`, like `LiveRoom`), rules in `resources/game/delve.json`. Bots (`DelveBot`) play it with `php artisan delve:simulate`; a tick with two bots costs about 0.2 ms, so the per-room cost is in line with the arena.
