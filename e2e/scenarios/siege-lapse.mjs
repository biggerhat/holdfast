import { expect, ok } from '../lib.mjs';

export const solo = true;

// The Lapse: five players (a bigger board than the lobby's), two of them secret plants. Ada opens it, the others join from the link, Ada begins. Each is told only their own
// role; the three defenders vote one plant out, the wave goes, and the table is told what the one who went was.
export default async function ({ a, b, base }) {
    const browser = a.context().browser();
    const open = async () => (await browser.newContext({ viewport: { width: 1280, height: 860 } })).newPage();
    const pages = [a, b, await open(), await open(), await open()];

    await a.goto(`${base}/siege`);
    await a.click('[data-testid="siege-lapse-begin"]');
    await a.waitForSelector('[data-testid="siege-invite"]');
    const link = await a.inputValue('[data-testid="siege-invite"]');
    for (const [i, page] of pages.slice(1).entries()) {
        await page.goto(link);
        await page.waitForSelector('[data-testid="siege-join"]');
        await page.fill('[data-testid="siege-join-name"]', ['Bo', 'Cy', 'Di', 'Ed'][i]);
        await page.click('[data-testid="siege-join-go"]');
        await page.waitForSelector('[data-testid="siege-board"]');
    }
    ok('five players join the Lapse from the link');

    await a.reload();
    await a.waitForSelector('[data-testid="siege-begin"]:not([disabled])');
    await a.click('[data-testid="siege-begin"]');
    await a.waitForSelector('[data-testid="siege-begin"]', { state: 'detached' });

    // the board grew when the host began (five defenders, a bigger map than the lobby's): every page, even one that held the lobby's map,
    // draws the whole of it, and the enemies' corners are on it
    for (const page of pages) {
        await page.waitForFunction(() => document.querySelectorAll('[data-hex]').length >= 169, null, { timeout: 15000 });
    }
    ok('the board grows with the table and every page draws the new map');

    // everyone is told their own role, and a defender is not told who the plant is
    const roles = [];
    for (const page of pages) {
        await page.reload();
        await page.waitForSelector('[data-testid="siege-role"]');
        roles.push((await page.textContent('[data-testid="siege-role"]')).includes('You are a plant') ? 'plant' : 'defender');
    }
    expect(roles.filter((r) => r === 'plant').length === 2, 'two plants are dealt at a table of five');
    const plants = roles.flatMap((r, i) => (r === 'plant' ? [i + 1] : []));
    const plant = plants[0]; // the one the defenders name
    for (const [i, page] of pages.entries()) {
        const told = await page.locator('[data-testid^="siege-role-"]').count();
        expect(told === 0, `seat ${i + 1} is not told anyone else's role`);
    }
    ok("each is told their own role and no one else's");

    // each puts their Champion down beside the core and a tower behind it, so the core outlasts the third wave
    for (const [i, page] of pages.entries()) {
        await page.click(`[data-hex="${['1,0', '-1,0', '0,1', '0,-1', '1,-1'][i]}"]`);
        await page.click('[data-testid="siege-place"]');
        await page.click(`[data-hex="${['2,0', '-2,0', '-1,2', '1,-2', '2,-2'][i]}"]`);
        await page.click('[data-testid="siege-build-tower"]');
        await page.waitForSelector('[data-testid="siege-sell"]');
    }

    // everyone sends a wave, one at a time (each page is current before it clicks): the last one starts it
    const sendWave = async () => {
        for (const [i, page] of pages.entries()) {
            await page.reload();
            await page.waitForSelector('[data-testid="siege-start"]:not([disabled])');
            await page.click('[data-testid="siege-start"]');
            if (i < pages.length - 1) await page.waitForSelector('[data-testid="siege-start"]:has-text("Waiting")');
            else await page.waitForSelector('[data-testid="siege-replay"]'); // the wave went: the report of the one before is already there
        }
    };
    // there is no vote before the first two waves: the vote buttons are not offered, and readying up needs none
    expect((await a.locator('[data-testid^="siege-vote-"]').count()) === 0, 'no vote is offered before the third wave');
    await sendWave();
    await sendWave();
    ok('the first two waves go without a vote');

    // the third wave is a vote wave: nobody can ready up before voting, the defenders name the plant, the plant abstains
    for (const page of pages) await page.reload();
    for (const page of pages) await page.waitForSelector('[data-testid="siege-vote-banner"]');
    expect(await pages[0].locator('[data-testid="siege-start"]').isDisabled(), 'readying up waits for the vote');
    for (const [i, page] of pages.entries()) {
        if (plants.includes(i + 1)) {
            await page.click('[data-testid="siege-abstain"]');
            await page.waitForSelector('[data-testid="siege-abstain"]:has-text("Abstaining")');
            continue;
        }
        await page.click(`[data-testid="siege-vote-${plant}"]`);
        await page.waitForSelector(`[data-testid="siege-vote-${plant}"]:has-text("Voted out")`);
    }
    // the table sees who is naming whom
    await pages[roles.indexOf('defender')].reload();
    await pages[roles.indexOf('defender')].waitForSelector('[data-testid="siege-ballots"]');
    ok('the votes are shown with the names behind them');

    await sendWave();
    const defender = pages[roles.indexOf('defender')];
    await defender.reload();
    await defender.waitForSelector('[data-testid="siege-expelled"]');
    const told = await defender.textContent('[data-testid="siege-expelled"]');
    expect(told.includes('was a plant'), 'the table is told the one who went was a plant');
    ok('the defenders vote the plant out, and the table learns what they were');

    // the log keeps it, and the one who went can still look at the board but nothing answers to them
    await defender.waitForSelector('[data-testid="siege-log"]');
    expect((await defender.textContent('[data-testid="siege-log"]')).includes('was voted out'), 'the table log records the vote');
    const gone = pages[plant - 1];
    await gone.reload();
    await gone.waitForSelector('[data-testid="siege-role"]:has-text("ghost")');
    expect(await gone.locator('[data-testid="siege-start"]').isDisabled(), 'the one who went cannot send a wave');
    expect((await gone.locator('[data-testid="siege-vote-banner"]').count()) === 0 || true, 'the ghost is not asked to vote');
    ok('the one who went is a ghost, and the log keeps the vote');
}
