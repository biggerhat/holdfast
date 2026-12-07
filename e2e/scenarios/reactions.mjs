import { card, hp, ok, seed } from '../lib.mjs';

export default async function ({ a, b, uuid, OUT }) {
    await seed(a, b, uuid, 'reactions');
    // 1. Brace
    await card(a, 'Energy Strike').click();
    await a.click('[data-champion="2"]');
    await b.waitForSelector('text=and it affects you', { timeout: 6000 });
    ok('defender sees the window live');
    await b.screenshot({ path: OUT + '/r1-window.png' });
    await a.waitForSelector('text=Waiting for Bo', { timeout: 6000 });
    ok('attacker sees it is waiting');
    const strikeA = await a.locator('section[aria-label="Your hand"] button', { hasText: 'Energy Strike' }).first().isDisabled();
    if (!strikeA) throw new Error('attacker could still play cards during the window');
    ok('attacker cannot act during the window');
    await card(b, 'Brace Servos').click();
    await b.click('button:has-text("Play card")');
    await a.waitForSelector('text=Bo answered with Brace Servos', { timeout: 6000 });
    ok('reaction shown to attacker');
    await a.waitForSelector('text=2 damage to Bo was prevented');
    ok('log says 2 prevented');
    if ((await hp(a, 2)) !== '13') throw new Error('expected 13 hp, got ' + (await hp(a, 2)));
    ok('Bo took 1 damage (3 - 2)');

    // 2. Fall Back
    await card(a, 'Energy Strike').click();
    await a.click('[data-champion="2"]');
    await b.waitForSelector('text=and it affects you', { timeout: 6000 });
    await card(b, 'Fall Back').click();
    await b.waitForSelector('text=Pick a highlighted hex');
    await b.screenshot({ path: OUT + '/r2-retreat.png' });
    await b.click('[data-hex="1,0"]');
    await a.waitForSelector('text=fizzled', { timeout: 6000 });
    ok('retreat made the strike fizzle');
    if ((await hp(a, 2)) !== '13') throw new Error('hp changed on fizzle');
    ok('no damage taken');

    // 3. nothing to answer with: auto-pass, no clicks from Bo
    await seed(a, b, uuid, 'reactions-empty');
    const t0 = Date.now();
    await card(a, 'Energy Strike').click();
    await a.click('[data-champion="2"]');
    // Energy Strike is Contestable, so even an empty-handed Bo is asked (and is not auto-passed)
    await b.waitForSelector('text=Contest this card?');
    await b.click('button:has-text("Pass")');
    await a.waitForFunction(() => document.body.innerText.includes('took 3 damage'), null, { timeout: 8000 });
    ok(`Bo passed; strike landed after ${((Date.now() - t0) / 1000).toFixed(1)}s`);
    if ((await hp(a, 2)) !== '10') throw new Error('expected 10 hp');
    ok('Bo at 10 hp');
    await a.screenshot({ path: OUT + '/r3-after.png' });
}
