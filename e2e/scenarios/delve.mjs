import { expect, ok } from '../lib.mjs';

export const solo = true;

// The dungeon prototype: two browsers join one party on the real game server, walk to the first fight, kill things and spend a skill point.
export default async function ({ a, b, base }) {
    for (const [page, name, champ] of [
        [a, 'Ada', 'warden'],
        [b, 'Bo', 'marksman'],
    ]) {
        await page.goto(`${base}/delve?room=e2e-delve`);
        await page.fill('[data-testid="delve-name"]', name);
        await page.check(`[data-testid="delve-pick-${champ}"]`, { force: true });
        await page.click('[data-testid="delve-join"]');
        await page.waitForSelector('[data-testid="delve-board"]');
    }
    await a.waitForFunction(() => document.querySelectorAll('[data-testid="delve-party"] li').length === 2);
    ok('two Champions join one party and see each other');
    expect((await a.textContent('[data-testid="delve-floor"]')).includes('Floor 1'), 'starts on floor 1');

    // skill tree: one point to spend, a tier-1 node learns, a tier-2 node does not (it needs a point in the branch first)
    await a.keyboard.press('Tab');
    await a.waitForSelector('[data-testid="delve-tree"]');
    expect(await a.isDisabled('[data-testid="delve-node-bulwark"]'), 'tier 2 is locked at first');
    await a.click('[data-testid="delve-node-stand-firm"]');
    await a.waitForFunction(() => document.querySelector('[data-testid="delve-node-stand-firm"]')?.className.includes('emerald'));
    ok('a skill point buys a passive, and it shows as learned');
    await a.keyboard.press('Escape');

    // walk to the first fight room: it wakes, monsters appear and chase
    await a.click('[data-hex="7,0"]');
    await a.waitForSelector('[data-monster]', { timeout: 30000 });
    ok('walking into the next room wakes its monsters');
    await a.waitForTimeout(1500);
    await a.screenshot({ path: 'e2e/results/delve-fight.png' });

    // fight: both Champions walk in, click monsters and cast the base ability until something dies
    await b.dispatchEvent('[data-hex="7,0"]', 'click');
    for (let i = 0; i < 120; i++) {
        for (const page of [a, b]) {
            const m = await page.$('[data-monster]');
            if (m) await m.click({ force: true }).catch(() => {});
            await page.keyboard.press('1');
        }
        if (/slew|room is clear/.test(await a.textContent('[data-testid="delve-feed"]'))) break;
        await a.waitForTimeout(400);
    }
    // the feed keeps only the latest lines, and a weak first room can be cleared between two looks
    expect(/slew|room is clear/.test(await a.textContent('[data-testid="delve-feed"]')), 'a monster was slain');
    ok('clicking a monster and casting kills it, and the feed says so');
}
