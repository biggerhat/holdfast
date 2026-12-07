import { card, hp, ok, seed, text } from '../lib.mjs';

export default async function ({ a, b, uuid, OUT }) {
    await seed(a, b, uuid, 'struggle');
    const en = async (pg, seat) =>
        (
            await pg
                .locator('article')
                .nth(seat - 1)
                .innerText()
        ).match(/⚡\s*(\d+)/)?.[1];
    const panel = (pg) => pg.locator('section[aria-label="Power Struggle"]');
    // hand display
    const t = await text(a);
    if (!/3\/5 in hand/.test(t) && !/0\/5 in hand/.test(t)) throw new Error('no n/5 hand display: ' + t.slice(0, 400));
    ok('hand shown as n/max');
    await a.screenshot({ path: OUT + '/s0-start.png' });

    // 1. High Stakes
    await card(a, 'Siege Cannon').click();
    await a.click('[data-champion="2"]');
    // Bo's hand is empty but his signature Reaction (Emergency Plating) is always there, so nothing auto-passes for him
    await b.waitForSelector('text=Pick a Reaction to answer with', { timeout: 6000 });
    await b.click('button:has-text("Pass")');
    await b.waitForSelector('section[aria-label="Power Struggle"]', { timeout: 8000 });
    ok('Bo passed, and the card went to a Power Struggle');
    await a.waitForSelector('section[aria-label="Power Struggle"]');
    ok('Ada sees the struggle too');
    await b.screenshot({ path: OUT + '/s1-bo-bids.png' });
    await a.screenshot({ path: OUT + '/s1-ada-waits.png' });
    if (!(await text(a)).includes('Waiting for Bo to bid')) throw new Error('attacker panel should say waiting for Bo');
    ok('Ada told to wait for Bo');
    if (await panel(a).locator('button:has-text("Give up")').count()) throw new Error('Ada has bid buttons out of turn');
    ok('no bid controls out of turn');
    await b.click('button:has-text("Bid 1")');
    await a.waitForSelector('button:has-text("Bid 2")', { timeout: 6000 });
    ok("Ada's stepper starts at the minimum raise (2)");
    await a.click('button:has-text("Bid 2")');
    await b.waitForSelector('button:has-text("Bid 3")', { timeout: 6000 });
    await b.screenshot({ path: OUT + '/s2-bo-raised.png' });
    await b.setViewportSize({ width: 390, height: 800 });
    await b.waitForTimeout(400);
    await b.screenshot({ path: OUT + '/s2-phone.png', fullPage: true });
    const overflow = await b.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
    if (overflow) throw new Error('horizontal overflow on phone');
    ok('no horizontal overflow at 390px');
    await b.setViewportSize({ width: 1280, height: 860 });
    await b.click('button:has-text("Give up")');
    await a.waitForSelector('text=won the struggle', { timeout: 6000 });
    ok('struggle resolved, log shows winner');
    await a.waitForFunction(() => !document.querySelector('section[aria-label="Power Struggle"]'));
    if ((await hp(a, 2)) !== '6') throw new Error('expected 6 hp (5+3), got ' + (await hp(a, 2)));
    ok('Bo at 6 hp: damage 5 + 3 prize');
    await a.screenshot({ path: OUT + '/s3-after.png' });
    // Ada: 8 - 3 for the card - 2 for her winning bid. Bo: 8 - the 1 he bid.
    const [eA, eB] = [await en(a, 1), await en(a, 2)];
    if (eA !== '3' || eB !== '7') throw new Error(`expected energy 3 and 7, got ${eA} and ${eB}`);
    ok('both paid what they bid: Ada 3 left, Bo 7 left');

    // 2. Contest a Contestable card
    await card(a, 'Energy Strike').click();
    await a.click('[data-champion="2"]');
    await b.waitForSelector('text=Contest this card?', { timeout: 6000 });
    ok('Bo offered a contest, not auto-passed');
    await b.screenshot({ path: OUT + '/s4-contest-offer.png' });
    await new Promise((r) => setTimeout(r, 2000));
    if (!(await b.locator('text=Contest this card?').count())) throw new Error('contest offer vanished (auto-pass fired)');
    ok('offer survives the auto-pass timer');
    await b.click('button:has-text("Contest with 1")');
    await a.waitForSelector('button:has-text("Give up")', { timeout: 6000 });
    ok('Ada is asked to answer the contest');
    await a.click('button:has-text("Give up")');
    await a.waitForFunction(
        () => !document.querySelector('section[aria-label="Power Struggle"]') && /❤\s*4\/14/.test(document.body.innerText),
        null,
        { timeout: 6000 },
    );
    await a.screenshot({ path: OUT + '/s5-contest-done.png' });
    if ((await hp(a, 2)) !== '4') throw new Error('expected 4 hp (3-1 prize), got ' + (await hp(a, 2)));
    ok('Bo won the contest: took 2, now at 4');
}
