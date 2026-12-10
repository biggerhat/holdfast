import { expect, ok, text } from '../lib.mjs';

export const solo = true;

export default async function ({ a, b, base }) {
    await a.goto(base + '/holdfast');
    await a.click('text=Practice vs a bot');
    await a.waitForSelector('[data-testid="scoreboard"]');
    const url = a.url();
    const watch = await a.evaluate(() => document.querySelector('[data-testid="spectating"]') === null);
    expect(watch, 'a player is not shown as watching');

    // someone with no seat opens the watch link and sees the table but no hand
    await b.goto(url.replace(/\/games\/([^/?#]+).*/, '/games/$1/watch'));
    await b.waitForSelector('[data-testid="spectating"]');
    await b.waitForSelector('[data-testid="scoreboard"]');
    expect((await b.locator('section[aria-label="Your hand"]').count()) === 0, 'a spectator has no hand');
    expect((await b.locator('[data-testid="actions"]').count()) === 0, 'a spectator has no controls');
    ok('a stranger can watch with the scoreboard but no hand or controls');

    // card words explain themselves
    await a.goto('about:blank');
    await a.goto(url);
    await a.waitForSelector('[data-testid="scoreboard"]');
    const t = await text(a);
    expect(!/undefined|\[object/.test(t), 'no broken text');
    ok('the board still reads cleanly with keyword hints');
}
