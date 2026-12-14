import { expect, fitsPhone, ok } from '../lib.mjs';

export const solo = true;

// Skirmish against the bot: pick three, walk one Champion, end the turn, and the bot answers at once.
export default async function ({ a, base, OUT }) {
    await a.goto(base + '/holdfast');
    await a.click('[data-testid="home-skirmish"]');
    await a.waitForSelector('[data-testid="skirmish-start"]');
    expect(await a.locator('[data-testid="skirmish-start"]').isDisabled(), 'cannot begin without three Champions');
    for (const id of ['warden', 'marksman', 'aeronaut']) await a.click(`[data-testid="skirmish-pick-${id}"]`);
    await fitsPhone(a, 'the Skirmish page');
    await a.click('[data-testid="skirmish-start"]');
    await a.waitForSelector('[data-testid="skirmish-board"]');
    await a.waitForSelector('[data-testid="skirmish-status"]:has-text("Your turn")');
    ok('three Champions picked, the skirmish begins on your turn');

    await a.click('[data-piece="0"]');
    await a.waitForSelector('[data-reach="1"]');
    const reach = await a.locator('[data-reach="1"]').count();
    expect(reach > 0, 'the Juggernaut has somewhere to walk');
    await a.locator('[data-reach="1"]').first().click({ force: true });
    await a.waitForSelector('[data-testid="skirmish-status"]:has-text("attack, use its ability")');
    ok(`the Juggernaut walks (${reach} tiles lit up to choose from)`);
    await a.screenshot({ path: OUT + '/k1-moved.png' });

    await a.click('[data-testid="skirmish-end"]');
    await a.waitForSelector('[data-testid="skirmish-status"]:has-text("pick one of your Champions")', { timeout: 15000 });
    expect((await a.locator('[data-testid="skirmish-log"] li').count()) >= 2, "the log shows your walk and the bot's answer");
    expect((await a.locator('[data-testid="skirmish-round"]').innerText()) === '2', 'round 2');
    await a.click('[data-piece="0"]');
    expect((await a.locator('[data-reach="1"]').count()) === 0, 'the Juggernaut cannot act two turns running');
    ok('the bot answered at once, and the Champion used last turn has to rest');
    await a.screenshot({ path: OUT + '/k2-round2.png' });
    await fitsPhone(a, 'the Skirmish board');
}
