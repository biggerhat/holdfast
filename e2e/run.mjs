#!/usr/bin/env node
// Browser end-to-end tests: two real Chromium browsers playing each other through the real app and Reverb.
//
//   npm run build            (the tests run against the built assets)
//   npm run e2e              all scenarios
//   npm run e2e -- traps     only scenarios whose file name contains "traps"
//
// It starts its own web server and Reverb and uses a throwaway SQLite database, so it never touches your dev data.
// It does need the dev ports free: APP port (E2E_PORT, default 8000) and REVERB_PORT from .env (default 8080).
// Browser: set CHROME to a Chromium executable, or install one for Playwright.
import { execFileSync, spawn } from 'node:child_process';
import fs from 'node:fs';
import net from 'node:net';
import os from 'node:os';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { joinLobby, launch, startMatch, twoPlayers } from './lib.mjs';

const root = path.resolve(import.meta.dirname, '..');
process.chdir(root);
const port = Number(process.env.E2E_PORT || 8000);
const base = `http://127.0.0.1:${port}`;
const env = fs.existsSync('.env') ? fs.readFileSync('.env', 'utf8') : '';
const reverbPort = Number(process.env.REVERB_PORT || /^REVERB_PORT=(\d+)/m.exec(env)?.[1] || 8080);
// the built front end has the Reverb port from .env baked in (VITE_REVERB_PORT): run Reverb anywhere else and the browsers
// never hear about each other's moves, so every two-player scenario fails on its first live update
const builtPort = Number(/^REVERB_PORT=(\d+)/m.exec(env)?.[1] || 8080);
if (reverbPort !== builtPort) {
    console.warn(
        `REVERB_PORT ${reverbPort} differs from the ${builtPort} the build connects to: live updates will not arrive. ` +
            `Leave REVERB_PORT unset, or rebuild with VITE_REVERB_PORT=${reverbPort}.`,
    );
}
const livePort = Number(process.env.LIVE_PORT || 8090);
const filter = process.argv[2] ?? '';
const results = path.join(root, 'e2e', 'results');

const portFree = (p) =>
    new Promise((resolve) => {
        const s = net
            .createServer()
            .once('error', () => resolve(false))
            .once('listening', () => s.close(() => resolve(true)));
        s.listen(p, '127.0.0.1');
    });

async function waitFor(check, what, seconds = 20) {
    for (let i = 0; i < seconds * 10; i++) {
        if (await check().catch(() => false)) return;
        await new Promise((r) => setTimeout(r, 100));
    }
    throw new Error(`Timed out waiting for ${what}`);
}

if (!fs.existsSync('public/build/manifest.json')) {
    console.error('No built assets: run `npm run build` first.');
    process.exit(2);
}
for (const p of [port, reverbPort, livePort]) {
    if (!(await portFree(p))) {
        console.error(`Port ${p} is in use. Stop the dev server first, or set E2E_PORT / REVERB_PORT / LIVE_PORT.`);
        process.exit(2);
    }
}

const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'holdfast-e2e-'));
const childEnv = {
    ...process.env,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: path.join(tmp, 'e2e.sqlite'),
    APP_ENV: 'local',
    PHP_CLI_SERVER_WORKERS: '4',
    REVERB_PORT: String(reverbPort),
    REVERB_SERVER_PORT: String(reverbPort),
    LIVE_PORT: String(livePort),
    HOLDFAST_SHUFFLE_TURN_ORDER: 'false',
    HOLDFAST_BOT_DELAY_MS: process.env.HOLDFAST_BOT_DELAY_MS ?? '250',
};
fs.writeFileSync(childEnv.DB_DATABASE, '');
process.env.DB_DATABASE = childEnv.DB_DATABASE; // seed.php runs with this too
process.env.DB_CONNECTION = 'sqlite';

// A running `npm run dev` leaves public/hot, which makes pages load assets (and the websocket settings) from the dev server: move it aside, the tests use the built assets.
const hot = path.join(root, 'public', 'hot');
const hotAside = hot + '.e2e';
if (fs.existsSync(hot)) fs.renameSync(hot, hotAside);
const children = [];
const stop = () => {
    if (fs.existsSync(hotAside)) fs.renameSync(hotAside, hot);
    children.forEach((c) => c.kill());
    fs.rmSync(tmp, { recursive: true, force: true });
};
process.on('SIGINT', () => (stop(), process.exit(130)));

let failed = 0;
let ran = 0;
try {
    execFileSync('php', ['artisan', 'migrate', '--force', '--quiet'], { env: childEnv, stdio: 'inherit' });
    children.push(
        spawn('php', ['-S', `127.0.0.1:${port}`, path.join(root, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], {
            env: childEnv,
            cwd: 'public',
            stdio: 'ignore',
        }),
    );
    children.push(spawn('php', ['artisan', 'reverb:start', '--no-interaction'], { env: childEnv, stdio: 'ignore' }));
    // the real-time game server (the live spike)
    children.push(spawn('php', ['artisan', 'live:serve', `--port=${livePort}`], { env: childEnv, stdio: 'ignore' }));
    await waitFor(async () => (await fetch(`${base}/games/new`)).ok, 'the web server');
    await waitFor(async () => !(await portFree(reverbPort)), 'Reverb');
    await waitFor(async () => !(await portFree(livePort)), 'the live game server');

    fs.rmSync(results, { recursive: true, force: true });
    fs.mkdirSync(results, { recursive: true });
    const browser = await launch();
    const files = fs
        .readdirSync(path.join(root, 'e2e', 'scenarios'))
        .filter((f) => f.endsWith('.mjs') && f.includes(filter))
        .sort();

    for (const file of files) {
        const name = file.replace('.mjs', '');
        console.log(`\n● ${name}`);
        const [a, b] = await twoPlayers(browser, base);
        const started = Date.now();
        ran++;
        try {
            const module = await import(pathToFileURL(path.join(root, 'e2e', 'scenarios', file)).href);
            // a scenario that exports `lobby = true` starts from the lobby and starts the match itself
            // `solo = true`: the scenario sets everything up itself with one browser (Ada)
            const uuid = module.solo ? null : await (module.lobby ? joinLobby : startMatch)(a, b, base);
            await module.default({ a, b, uuid, OUT: results, base });
            console.log(`  passed in ${((Date.now() - started) / 1000).toFixed(1)}s`);
        } catch (e) {
            failed++;
            // the first line, then Playwright's call log (which element it waited for, and why)
            console.log(`  FAILED: ${e.message.split('\n').slice(0, 12).join('\n          ')}`);
            if (process.env.E2E_STACK) console.log(e.stack);
            await a.screenshot({ path: `${results}/FAIL-${name}-ada.png` }).catch(() => {});
            await b.screenshot({ path: `${results}/FAIL-${name}-bo.png` }).catch(() => {});
        }
        await a.context().close();
        await b.context().close();
    }
    await browser.close();
} catch (e) {
    console.error(e);
    failed++;
} finally {
    stop();
}

console.log(`\n${ran - failed}/${ran} scenarios passed${failed ? ` (screenshots of failures in e2e/results)` : ''}`);
process.exit(failed ? 1 : 0);
