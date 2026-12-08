# Browser end-to-end tests

Two real Chromium browsers play each other through the real app and Reverb. Each scenario in `scenarios/` starts a fresh game (Ada creates it, Bo joins by the link), optionally puts it in a known position with `seed.php`, then plays and asserts on what each player's screen shows.

```
npm run build        # the tests use the built assets
npm run e2e          # every scenario
npm run e2e -- traps # only scenarios whose file name contains "traps"
```

- It starts its own web server and Reverb with a throwaway SQLite database, so your dev data is never touched.
- The dev ports must be free: `E2E_PORT` (default 8000) and `REVERB_PORT` (from `.env`, default 8080).
- Set `CHROME` to a Chromium executable if Playwright has no browser installed. On a machine missing system libraries, also point `LD_LIBRARY_PATH` at them.
- Failures leave screenshots of both players in `e2e/results/` (git-ignored); passing scenarios leave a few too, which is handy for looking at the UI.

## Adding a scenario

Add `scenarios/<name>.mjs` exporting `default async ({ a, b, uuid, OUT }) => {}`, where `a` is Ada's page and `b` is Bo's. Use `seed(a, b, uuid, '<name>')` after adding a position to `seed.php`. Throw (or use `expect`) to fail; call `ok('...')` for each thing verified.

## Running here (sandbox notes)

- `npm run e2e` moves `public/hot` aside while it runs (a leftover one from `npm run dev` makes pages load the dev server's assets and websocket settings), and puts it back afterwards.
- Chromium launches with the Local Network Access checks off: newer builds otherwise block a page on `localhost` from opening a websocket to another `localhost` port, so nothing live ever arrived.
- When the default ports are taken, build for the ports you will test on, then run: `VITE_REVERB_HOST=127.0.0.1 VITE_REVERB_PORT=8412 npm run build` then `REVERB_HOST=127.0.0.1 E2E_PORT=8411 REVERB_PORT=8412 npm run e2e`.
