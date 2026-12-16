import { expect, fitsPhone, ok } from '../lib.mjs';

export const solo = true;

// Gauntlet with a friend: Ada opens a table, Bo joins from the link, Ada starts it; both ready up, the round is fought for
// both of them (and the made-up six), each watches their own fight, and round 2 opens.
export default async function ({ a, b, base, OUT }) {
    await a.goto(`${base}/gauntlet`);
    await a.click('[data-testid="tables-link"]');
    await a.waitForSelector('[data-testid="open-table"]');
    await a.fill('[data-testid="table-name"]', 'Ada');
    await a.selectOption('[data-testid="table-timer"]', '0');
    await fitsPhone(a, 'the tables page');
    await a.click('[data-testid="open-table"]');
    await a.waitForSelector('[data-testid="seats"]');
    const link = await a.inputValue('[data-testid="table-link"]');
    expect(link.includes('/gauntlet/tables/'), 'the lobby shows a link to share');
    expect((await a.locator('[data-testid="start-table"]').count()) === 1, 'the host can start at once');
    ok('a table opens with its share link');

    await b.goto(link);
    await b.waitForSelector('[data-testid="join-table"]');
    expect((await b.locator('[data-testid="start-table"]').count()) === 0, 'a guest cannot start it');
    await b.fill('[data-testid="join-name"]', 'Bo');
    await fitsPhone(b, 'the join page');
    await b.click('[data-testid="join-table"]');
    await b.waitForSelector('[data-testid="waiting-host"]');
    await a.waitForFunction(() => document.querySelectorAll('[data-testid="seats"] li')[1]?.textContent.includes('Bo'));
    ok('Bo joins from the link and Ada sees them arrive at once');
    await a.screenshot({ path: `${OUT}/gauntlet-table-lobby.png` });

    await a.click('[data-testid="start-table"]');
    await Promise.all([a.waitForSelector('[data-testid="table-bar"]'), b.waitForSelector('[data-testid="table-bar"]')]);
    expect((await a.locator('[data-testid="standings"] li').count()) === 8, 'eight players sit at the table');
    for (const p of [a, b]) {
        await p.click('[data-testid="shop-done"]', { timeout: 5000 }).catch(() => {});
        await p.waitForFunction(() => !document.querySelector('[data-testid="shop-dialog"]'));
    }
    ok('the table starts and both people are in the same game');

    await a.click('[data-testid="ready"]');
    await a.waitForSelector('[data-testid="table-waiting"]');
    expect((await a.textContent('[data-testid="table-waiting"]')).includes('Bo'), 'Ada is told they are waiting for Bo');
    await b.waitForFunction(() => document.querySelector('[data-testid="table-bar"]')?.textContent.includes('ready'));
    expect((await b.locator('[data-testid="fight"]').count()) === 0, 'no fight while Bo has not readied');
    // taking it back reopens the shop. The page ignores a click while its last action is still in flight (aria-busy), and
    // "waiting" shows a moment before that ends, so wait for it or the click is dropped.
    await a.waitForSelector('[aria-busy="false"]');
    await a.click('[data-testid="unready"]');
    await a.waitForFunction(() => !document.querySelector('[data-testid="table-waiting"]'));
    await a.waitForSelector('[aria-busy="false"]');
    await a.click('[data-testid="ready"]');
    await a.waitForSelector('[data-testid="table-waiting"]');
    ok('ready can be taken back, and the others see who is waiting');

    await b.click('[data-testid="ready"]');
    // each page is checked the moment its own fight opens: Ada's can open (and, on a slow runner, end) before Bo's does
    await Promise.all(
        [a, b].map(async (p) => {
            // look for the verdict in the same browser-side step that first sees the fight, so a fast replay cannot end between two calls
            await p.waitForFunction(() => {
                if (!document.querySelector('[data-testid="fight"]')) return false;
                window.__verdictAtOpen = !!document.querySelector('[data-testid="fight-result"]');
                return true;
            });
            expect((await p.evaluate(() => window.__verdictAtOpen)) === false, 'no verdict while the fight plays');
        }),
    );
    await a.screenshot({ path: `${OUT}/gauntlet-table-fight.png` });
    for (const p of [a, b]) {
        await p.click('[data-testid="skip-fight"]');
        await p.waitForSelector('[data-testid="fight-result"]');
        await p.waitForFunction(() => !document.querySelector('[data-testid="continue"]').disabled);
        await p.click('[data-testid="continue"]');
    }
    for (const p of [a, b]) {
        await p.waitForSelector('[data-testid="relic-dialog"]'); // round 2 opens with augments
        await p.click('[data-relic="0"]');
        await p.waitForSelector('[data-testid="shop-dialog"]');
        expect((await p.textContent('[data-testid="table-bar"]')).includes('round 2'), 'round 2 has begun at the table');
    }
    ok('each person watched their own fight and round 2 opened for both');
    await a.screenshot({ path: `${OUT}/gauntlet-table-round2.png` });
    await fitsPhone(a, 'the table run page');

    // someone with only the link watches: standings, no shop
    const watcher = await (await a.context().browser().newContext()).newPage();
    await watcher.goto(link);
    await watcher.waitForSelector('[data-testid="watch-status"]');
    expect((await watcher.textContent('[data-testid="watch-status"]')).includes('Round 2'), 'a watcher sees which round it is');
    expect((await watcher.locator('[data-testid="standings"] li').count()) === 8, 'a watcher sees all eight players');
    expect((await watcher.locator('[data-testid="shop-dialog"], [data-testid="ready"]').count()) === 0, 'a watcher has no shop and no Ready button');
    await fitsPhone(watcher, 'the watch page');
    await watcher.context().close();
    ok('a visitor with no seat watches the standings only');
}
