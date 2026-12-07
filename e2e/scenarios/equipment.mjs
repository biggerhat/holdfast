import { card, ok, seed } from '../lib.mjs';

export default async function ({ a, b, uuid, OUT }) {
    await seed(a, b, uuid, 'equipment');
    const mine = (pg, seat) =>
        pg
            .locator('article')
            .nth(seat - 1)
            .locator('[data-testid="equipment"]');

    // Bo's public equipment is visible to both players
    for (const [who, pg] of [
        ['Ada', a],
        ['Bo', b],
    ]) {
        const t = await mine(pg, 2).allInnerTexts();
        if (!t.some((x) => x.includes('Command Uplink')) || !t.some((x) => x.includes('Ablative Plating')))
            throw new Error(`${who} should see Bo's two items: ${t.join(' | ')}`);
    }
    ok("both players see Bo's equipment");

    // play Servo Boots: it appears in Ada's panel and Speed goes up
    const speed = async () => Number((await a.locator('article').nth(0).innerText()).match(/Speed (\d+)/)[1]);
    const before = await speed();
    await card(a, 'Servo Boots').click();
    await a.click('button:has-text("Play card")');
    await mine(a, 1).first().waitFor();
    if ((await speed()) !== before + 1) throw new Error(`speed should rise by 1 from ${before}, got ${await speed()}`);
    ok('Servo Boots in play, +1 Speed');
    await a.screenshot({ path: OUT + '/e1-boots.png' });
    await b
        .waitForFunction(() => document.body.innerText.includes('put Servo Boots into play'), null, { timeout: 8000 })
        .catch(() => {
            throw new Error('log should say so for Bo');
        });
    ok('log tells Bo');

    // charge it; cash in is disabled until there is enough
    const row = mine(a, 1).first();
    await row.locator('button:has-text("Charge +1")').click();
    await a.waitForFunction(() => /⚡\s*1\/3/.test(document.body.innerText));
    if (!(await row.locator('button:has-text("Cash in")').isDisabled())) throw new Error('cash in should wait for 3 charge');
    ok('charged to 1/3, cash in locked');
    for (let i = 0; i < 2; i++) {
        await row.locator('button:has-text("Charge +1")').click();
        await a.waitForFunction((n) => new RegExp(`⚡\\s*${n}/3`).test(document.body.innerText), i + 2);
    }
    await row
        .locator('button:has-text("Cash in"):not([disabled])')
        .waitFor({ timeout: 4000 })
        .catch(() => {
            throw new Error('cash in should be ready at 3');
        });
    ok('cash in unlocks at 3/3');
    if (await mine(b, 1).first().locator('button:has-text("Charge")').count()) throw new Error("Bo has charge controls on Ada's item");
    ok("Bo can't touch Ada's equipment");

    // pitch a card for Energy: once a turn, only on my turn
    const energy = async () => Number((await a.locator('article').nth(0).innerText()).match(/⚡\s*(\d+)\//)[1]);
    const e0 = await energy();
    if ((await b.locator('[data-testid="pitch"]:not([disabled])').count()) !== 0) throw new Error('Bo can pitch out of turn');
    await a.locator('section[aria-label="Your hand"] [data-testid="pitch"]:not([disabled])').last().click(); // Battery Pack, not Sabotage
    await a.waitForFunction(() => /pitched .* for \d Energy/.test(document.body.innerText));
    if ((await energy()) <= e0) throw new Error(`energy should rise from ${e0}, got ${await energy()}`);
    if ((await a.locator('section[aria-label="Your hand"] [data-testid="pitch"]:not([disabled])').count()) !== 0)
        throw new Error('a second pitch should be locked');
    ok("pitched a card for Energy; a second pitch is locked, and Bo cannot pitch on Ada's turn");

    await a.waitForTimeout(800); // let the live refresh that follows an action settle before selecting a card

    // destroy one of Bo's items by choice
    await card(a, 'Sabotage').click();
    await a.waitForSelector('text=Choose which of their equipment to destroy');
    await mine(a, 2).filter({ hasText: 'Command Uplink' }).locator('button:has-text("Destroy this")').click();
    await a.waitForFunction(() => !document.body.innerText.includes('Command Uplink') || /was destroyed/.test(document.body.innerText), null, {
        timeout: 8000,
    });
    await a.waitForFunction(() => /Command Uplink was destroyed/.test(document.body.innerText), null, { timeout: 8000 });
    const left = await mine(a, 2).allInnerTexts();
    if (left.length !== 1 || !left[0].includes('Ablative Plating')) throw new Error('only the plating should be left: ' + left.join('|'));
    ok('Sabotage destroyed the chosen item, the other stays');
    await a.screenshot({ path: OUT + '/e2-destroyed.png' });
}
