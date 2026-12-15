import { execFileSync } from 'node:child_process';
import { chromium } from 'playwright-core';

export const ok = (message) => console.log(`    ✓ ${message}`);

export async function launch() {
    return chromium.launch({
        executablePath: process.env.CHROME || undefined,
        args: ['--no-sandbox', '--disable-features=LocalNetworkAccessChecks,PrivateNetworkAccessChecks,BlockInsecurePrivateNetworkRequests'],
    }); // newer Chromium blocks pages on localhost from opening a websocket to another localhost port
}

/** Two players in separate browser contexts (so separate cookies), with page errors and failed requests reported. */
export async function twoPlayers(browser, base) {
    const open = async () => {
        const context = await browser.newContext({ viewport: { width: 1280, height: 860 } });
        await context.addInitScript(() => localStorage.setItem('holdfast.openSeats', '[1,2,3]')); // player panels open, so tests can read them
        const page = await context.newPage();
        page.on('pageerror', (e) => console.log('    PAGEERROR', e.message));
        page.on('response', (r) => {
            if (r.status() >= 400) console.log('    HTTP', r.status(), r.url().replace(base, ''));
        });

        return page;
    };

    return [await open(), await open()];
}

/** Ada creates a game and Bo joins by the link, so both are in the lobby. Returns the game's uuid. */
export async function joinLobby(a, b, base) {
    await a.goto(`${base}/games/new`);
    await a.fill('input', 'Ada');
    await a.click('text=Create game');
    await a.waitForSelector('text=Waiting for players');
    const invite = await a.inputValue('input[readonly] >> nth=0');
    await b.goto(invite);
    await b.fill('input', 'Bo');
    await b.click('text=Take a seat');
    await b.waitForSelector('text=Waiting for players');
    // exact: a substring match would hit the hidden "Saboteur" option first
    await a.getByText('Bo', { exact: true }).waitFor();

    return invite.split('/games/')[1].split('/')[0];
}

/** The lobby, then Ada starts the match and both see the board. */
export async function startMatch(a, b, base) {
    const uuid = await joinLobby(a, b, base);
    await a.click('text=Start match');
    await a.waitForSelector('svg[aria-label="Game board"]');
    await b.waitForSelector('svg[aria-label="Game board"]');

    return uuid;
}

/** Put the game in a known position (see e2e/seed.php) and reload both pages. */
export async function seed(a, b, uuid, scenario) {
    execFileSync('php', ['e2e/seed.php', uuid, scenario], { env: process.env, stdio: ['ignore', 'ignore', 'inherit'] });
    await Promise.all([a.reload(), b.reload()]);
    await Promise.all([a.waitForSelector('section[aria-label="Your hand"]'), b.waitForSelector('section[aria-label="Your hand"]')]);
}

export const card = (page, name) => page.locator('section[aria-label="Your hand"] button', { hasText: name }).first();
/** Fails if the page scrolls sideways at a phone's width (390px), then puts the window back. */
export async function fitsPhone(page, label) {
    const before = page.viewportSize();
    await page.setViewportSize({ width: 390, height: 844 });
    await page.waitForTimeout(300);
    // a slow machine may not have laid the page out at the new width yet: give it a moment to settle before judging
    await page.waitForFunction(() => document.documentElement.scrollWidth <= window.innerWidth + 1, null, { timeout: 3000 }).catch(() => {});
    const [sw, iw] = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
    await page.setViewportSize(before ?? { width: 1280, height: 860 });
    expect(sw <= iw + 1, `${label} scrolls sideways on a phone (${sw} vs ${iw})`);
    ok(`${label} fits a phone screen`);
}
export const text = (page) => page.evaluate(() => document.body.innerText);
export const hp = async (page, seat) =>
    (
        await page
            .locator('article')
            .nth(seat - 1)
            .innerText()
    ).match(/❤\s*(\d+)\/14/)[1];
export const titles = (page) => page.evaluate(() => [...document.querySelectorAll('svg title')].map((t) => t.textContent));

export function expect(condition, message) {
    if (!condition) throw new Error(message);
}
