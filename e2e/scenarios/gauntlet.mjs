import { expect, ok } from '../lib.mjs';

export const solo = true;

// A whole first round of the Gauntlet: pick a team, buy, place, fight, carry on. Then the run page on a phone.
export default async function ({ a, base, OUT }) {
    await a.goto(`${base}/gauntlet`);
    expect((await a.locator('[data-testid="start-bar"]').count()) === 1, 'the start bar is on the page');
    expect((await a.locator('[data-testid="team-summary"]').textContent()).includes('·'), 'the chosen team is summarised');
    await a.click('[data-testid="shuffle"]');
    await a.click('[data-testid="start-run"]');
    await a.waitForSelector('[data-testid="hud"]');
    ok('a run starts from the start page');

    expect((await a.locator('[data-testid="guide"]').count()) === 1, 'the first-round guide is shown');
    const gold = async () => Number((await a.textContent('[data-testid="gold"]')).trim());
    const before = await gold();
    await a.click('[data-shop="0"]');
    await a.waitForFunction((g) => Number(document.querySelector('[data-testid="gold"]').textContent.trim()) < g, before);
    ok('buying from the shop spends gold');

    await a.dblclick('[data-bench="0"]');
    await a.waitForFunction(() => document.querySelectorAll('[data-testid="arena"] [data-unit]').length >= 1);
    ok('double-clicking a bench unit puts it on the board');

    await a.click('[data-testid="ready"]');
    await a.waitForSelector('[data-testid="fight"]');
    await a.screenshot({ path: `${OUT}/gauntlet-fight.png` });
    expect((await a.locator('[data-testid="fight-tally"]').count()) === 1, 'the fight shows who is left standing');
    await a.keyboard.press('Escape');
    await a.waitForFunction(() => !document.querySelector('[data-testid="fight"]'));
    expect((await a.textContent('[data-testid="round"]')).trim().startsWith('2'), 'the next round has begun');
    ok('a fight plays, Escape closes it, and the next round begins');

    const phone = await a.context().browser().newContext({ viewport: { width: 390, height: 800 } });
    const p = await phone.newPage();
    p.on('pageerror', (e) => console.log('    PAGEERROR', e.message));
    for (const path of ['/gauntlet', '/gauntlet/units', '/gauntlet/rules', '/gauntlet/leaderboard']) {
        await p.goto(base + path);
        const overflow = await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        expect(overflow <= 0, `${path} must not scroll sideways on a phone (by ${overflow}px)`);
    }
    await phone.close();
    ok('the Gauntlet pages fit a phone');
}
