import { expect, fitsPhone, ok } from '../lib.mjs';

export const solo = true;

// An Expedition: pick a Champion, set out, take the first road into a fight, walk and end the turn while the enemy answers.
export default async function ({ a, base, OUT }) {
    await a.goto(base + '/');
    await a.click('[data-testid="game-expedition"] a');
    await a.waitForSelector('[data-testid="exp-start"]');
    expect(await a.locator('[data-testid="exp-start"]').isDisabled(), 'cannot set out without a Champion');
    await a.click('[data-testid="exp-pick-warden"]');
    await fitsPhone(a, 'the Expedition page');
    await a.click('[data-testid="exp-start"]');
    await a.waitForSelector('[data-testid="exp-map"]');
    const roads = await a.locator('[data-next="1"]').count();
    expect(roads >= 3, `at least three roads to begin with (${roads})`);
    expect((await a.locator('[data-testid="exp-party"] li').count()) === 3, 'the Champion and two recruits');
    ok(`the map opens with ${roads} roads, and the party is three`);
    await a.screenshot({ path: OUT + '/x1-map.png' });
    await fitsPhone(a, 'the Expedition map');

    await a.locator('[data-next="1"]').first().click();
    await a.waitForSelector('[data-testid="exp-fight"]');
    await a.waitForSelector('[data-testid="exp-status"]:has-text("Pick one of your party")');
    expect((await a.locator('[data-testid="exp-floor"]').innerText()) === '1', 'floor 1');
    ok('the first road leads into a fight');

    expect((await a.locator('[data-testid="sprite-figure"]').count()) >= 3, 'the party and the enemy are drawn as sprites');
    await a.click('[data-piece="0"]');
    await a.waitForSelector('[data-reach="1"]');
    await a.locator('[data-reach="1"]').first().click({ force: true });
    await a.waitForSelector('[data-testid="exp-status"]:has-text("Attack, use its ability")');
    await a.click('[data-testid="exp-end"]');
    await a.waitForSelector('[data-testid="exp-status"]:has-text("Pick one of your party")', { timeout: 15000 });
    expect((await a.locator('[data-testid="exp-round"]').innerText()) === '2', 'round 2');
    expect((await a.locator('[data-testid="exp-log"] li').count()) >= 2, 'the log shows your walk and their answer');
    ok('the Juggernaut walks, the enemy answers at once');
    await a.screenshot({ path: OUT + '/x2-fight.png' });
    await fitsPhone(a, 'an Expedition fight');
}
