import { expect, ok } from '../lib.mjs';

export const solo = true;

// The Lapse: four players, one of them a secret plant. Ada opens it, the others join from the link, Ada begins. Each is told only their own
// role; the three defenders vote the plant out, the wave goes, and the table is told what the one who went was.
export default async function ({ a, b, base }) {
    const browser = a.context().browser();
    const open = async () => (await browser.newContext({ viewport: { width: 1280, height: 860 } })).newPage();
    const pages = [a, b, await open(), await open()];

    await a.goto(`${base}/siege`);
    await a.click('[data-testid="siege-lapse-begin"]');
    await a.waitForSelector('[data-testid="siege-invite"]');
    const link = await a.inputValue('[data-testid="siege-invite"]');
    for (const [i, page] of pages.slice(1).entries()) {
        await page.goto(link);
        await page.waitForSelector('[data-testid="siege-join"]');
        await page.fill('input[maxlength="30"]', ['Bo', 'Cy', 'Di'][i]);
        await page.click('[data-testid="siege-join-go"]');
        await page.waitForSelector('[data-testid="siege-board"]');
    }
    ok('four players join the Lapse from the link');

    await a.reload();
    await a.waitForSelector('[data-testid="siege-begin"]:not([disabled])');
    await a.click('[data-testid="siege-begin"]');
    await a.waitForSelector('[data-testid="siege-begin"]', { state: 'detached' });

    // everyone is told their own role, and a defender is not told who the plant is
    const roles = [];
    for (const page of pages) {
        await page.reload();
        await page.waitForSelector('[data-testid="siege-role"]');
        roles.push((await page.textContent('[data-testid="siege-role"]')).includes('You are a plant') ? 'plant' : 'defender');
    }
    expect(roles.filter((r) => r === 'plant').length === 1, 'exactly one plant is dealt');
    const plant = roles.indexOf('plant') + 1;
    for (const [i, page] of pages.entries()) {
        const told = await page.locator('[data-testid^="siege-role-"]').count();
        expect(told === 0, `seat ${i + 1} is not told anyone else's role`);
    }
    ok("each is told their own role and no one else's");

    // the three defenders name the plant
    for (const [i, page] of pages.entries()) {
        if (i + 1 === plant) continue;
        await page.click(`[data-testid="siege-vote-${plant}"]`);
        await page.waitForSelector(`[data-testid="siege-vote-${plant}"]:has-text("Voted out")`);
    }
    // the table sees who is naming whom
    await pages[roles.indexOf('defender')].reload();
    await pages[roles.indexOf('defender')].waitForSelector('[data-testid="siege-ballots"]');
    ok('the votes are shown with the names behind them');

    // everyone sends the wave, one at a time (each page is current before it clicks): the last one starts it
    for (const [i, page] of pages.entries()) {
        await page.reload();
        await page.waitForSelector('[data-testid="siege-start"]:not([disabled])');
        await page.click('[data-testid="siege-start"]');
        if (i < pages.length - 1) await page.waitForSelector('[data-testid="siege-start"]:has-text("Waiting")');
        else await page.waitForSelector('[data-testid="siege-replay"], [data-testid="siege-report"]');
    }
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
    await gone.waitForSelector('[data-testid="siege-tile"][disabled]');
    expect((await gone.locator('[data-testid="siege-start"]').isDisabled()) === true, 'the one who went cannot send a wave');
    ok('the one who went watches, and the log keeps the vote');
}
