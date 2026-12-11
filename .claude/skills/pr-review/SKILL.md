---
name: pr-review
description: Review a Holdfast branch or PR against this project's practices (Laravel, Inertia, Reverb, visual design, game rules) before it merges. Use when asked to review, check or "look over" a branch, PR or diff in this repo.
---

# Holdfast PR review

Review the diff (`git diff main...HEAD`, or the PR given) for what the automated checks cannot judge. Run the gates first, then read the change against the checklist, and report findings ranked by how much they matter, each with `file:line`, what goes wrong, and the fix. Say plainly when something was not checked (for example the browser suite).

## 1. Run the gates (they are cheap; do not review what they would catch)

- `composer check` runs every fast gate CI runs: Pint, PHPStan (Larastan; new code must be clean, and `phpstan-baseline.neon` holds only old findings, so a PR must not add to it without saying why), Prettier, ESLint, `vue-tsc` and the PHP suite (which includes `ProjectRulesTest`: pages exist, partial reloads, contrast, broadcast payload).
- Browser suite for UI changes: `npm run build` then `npm run e2e` (see `e2e/README.md`; `e2e -- a11y` is the axe scan and phone/desktop layout check)

## 2. Laravel

- Validation in Form Requests (`app/Http/Requests`), not inline in controllers; authorization in the request or a policy, never trusting a client-supplied seat, user or game.
- Controllers stay thin: rules live in `App\Game` and `App\Services`, not in controllers or Vue.
- Multi-step writes (a move plus a version bump plus a broadcast) happen in a transaction or a single place that owns ordering; look for a broadcast sent before the commit.
- Queries: no N+1 in lists (`with()`), every Holdfast query over seats or games filters `game_type` (`Game::isHoldfast()`), counts and aggregates done in SQL, not collected in PHP.
- New numbers belong in `RuleSet` (Holdfast) or `Gauntlet\Run\Rules` (Gauntlet) and are read from there; never copied into a page or a second class.
- Saved state (`toArray`/`fromArray`) stays backwards compatible: a new field has a default so runs and games saved before the change still load, and there is a test.
- Random or time-dependent code is seeded or injected so tests and replays are deterministic.

## 3. Inertia (v3)

- Pages receive only what they render. Heavy or late data uses `Inertia::optional` / deferred props, and reloads name their props (`router.reload({ only: [...] })`, `ProjectRulesTest` enforces it).
- Shared props (`HandleInertiaRequests::share`) stay small and never carry per-game or private data.
- Private information (a hand, a hidden trap, an unrevealed fight result) is computed server-side per viewer. A prop that hides something with CSS or a client-side `v-if` is a leak.
- Forms and actions go through `router`/`useForm` with errors shown from the validation bag, not ad-hoc `fetch`.
- A new page: the Vue file exists under `resources/js/pages`, the title/head is set, and the route has the right middleware and layout (`SiteLayout` picks the nav by route).

## 4. Reverb and real time

- Broadcast events say only that something changed (`GameUpdated` carries a version, nothing else); clients then fetch their own view. A new event must not put game state, hands or user data in its payload.
- Channels are named by an unguessable id (the game uuid) or authorised in `routes/channels.php`; a private channel needs an auth callback.
- Clients tolerate a missed or duplicated event: they refresh by version, they do not apply deltas from the event.
- `useGameSync` is the one place that subscribes (Holdfast matches only: the Gauntlet is solo and uses no sockets, so a Gauntlet change that adds one needs a reason); components do not open their own channels or leave them open on unmount.
- Async-play paths (`turn_deadline`, `holdfast:async-tick`) do not depend on a socket being connected.

## 5. Visual design

- Gauntlet's accent is fuchsia, Holdfast's is cyan; tier colours come from `lib/gauntlet.ts`, not literals.
- No `text-slate-500` or darker for text that carries information (contrast; `ProjectRulesTest` counts them). Secondary text is `text-slate-300`/`400`.
- Every screen works at 390px with no sideways scroll (a table or row that must scroll does so inside its own container), touch targets are at least about 40px, and a dialog or panel is reachable by keyboard (Esc closes, focus lands inside, the focus ring is visible).
- State is never carried by colour alone (a status also has text or an icon).
- Cards and unit cards keep their fixed shape (5:7 card faces, `UnitCard` sections) at every width; long names and numbers truncate or wrap instead of widening the layout.
- Motion respects what the screen is doing: replays and glides can be skipped, and nothing important appears only in an animation.
- Compare the screenshots the e2e run leaves in `e2e/results` for the pages the PR touches.

## 6. Game rules and the rest of the repo conventions

- `CLAUDE.md` is updated for any rule or convention the change adds, and `resources/game/updates.json` has a player-facing entry for anything that changes how the game plays or looks.
- Holdfast: new cards pass `DesignAxesTest`; Champions/Coaches/Sponsors stay in their roles (board / decisions / resources).
- Gauntlet: numbers from `Rules`, no result shown before a fight replay ends (the server's `collect` happens after the replay), units and relics validated at load.
- Tests cover the new behaviour and the way it can fail (a refusal, a saved game from before), not only the happy path. A UI change has or extends an e2e scenario.

## Output

A short verdict first (ready, ready after small fixes, or not ready), then the findings, most important first. Keep nits separate and brief. Do not restate what passed.
