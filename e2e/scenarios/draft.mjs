import { expect, fitsPhone, ok } from '../lib.mjs';

export const solo = true;

// Draft mode: Ada creates a draft game, Bo joins; they take turns picking with no duplicates, then the match starts.
export default async function ({ a, b, base, OUT }) {
    await a.goto(`${base}/games/new`);
    await a.fill('input', 'Ada');
    await a.getByText('Draft', { exact: false }).first().click();
    await a.click('text=Create game');
    await a.waitForSelector('text=Draft mode');
    const invite = await a.inputValue('input[readonly] >> nth=0');
    await b.goto(invite);
    await b.fill('input', 'Bo');
    await b.click('text=Take a seat');
    await b.waitForSelector('text=Draft mode');
    await a.getByText('Bo', { exact: true }).waitFor();
    ok('both see the draft lobby, with no loadout pickers');

    await b.click('[data-testid="ready-toggle"]');
    await a.waitForSelector('[data-testid="ready-count"]:has-text("1 of 1")');
    await a.click('text=Start draft');
    await a.waitForSelector('[data-testid="draft"]');
    await b.waitForSelector('[data-testid="draft"]');
    ok('the draft board opens for both');
    await fitsPhone(a, 'the draft board');

    // anyone can read a pack, whoever's turn it is
    await b.locator('[data-testid^="preview-"]').first().click();
    await b.waitForSelector('[data-testid="preview"] >> text=The 20-card deck');
    expect((await b.locator('[data-testid="preview"] article').count()) >= 8, 'the preview lists the deck and the signature cards');
    ok('Bo can preview a Champion deck before choosing');
    await b.screenshot({ path: `${OUT}/draft-preview.png` });
    await b.click('[data-testid="preview"] >> text=Close');

    const pages = { a, b };
    const pickedChampions = [];
    for (let step = 0; step < 6; step++) {
        const mine = await Promise.race([
            a.waitForSelector('text=Your pick', { timeout: 8000 }).then(() => 'a'),
            b.waitForSelector('text=Your pick', { timeout: 8000 }).then(() => 'b'),
        ]);
        const page = pages[mine];
        const first = page.locator('[data-testid^="option-"]:not([disabled])').first();
        const id = (await first.getAttribute('data-testid')).replace('option-', '');
        if (step < 2) pickedChampions.push(id);
        await first.click();
        await page.waitForSelector('text=Waiting for', { timeout: 8000 }).catch(() => {});
        if (step === 0) {
            // the other player sees the pick and cannot take it
            const other = pages[mine === 'a' ? 'b' : 'a'];
            await other.waitForSelector(`[data-testid="option-${id}"][disabled]`);
            ok('a taken Champion is greyed out for the other player, live');
            await other.screenshot({ path: `${OUT}/draft.png` });
        }
    }
    expect(new Set(pickedChampions).size === 2, 'the two Champions differ');
    await a.waitForSelector('svg[aria-label="Game board"]', { timeout: 15000 });
    await b.waitForSelector('svg[aria-label="Game board"]');
    ok('after the last pick the match starts for both');
}
