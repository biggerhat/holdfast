import { execFileSync } from 'node:child_process';
import { expect, ok } from '../lib.mjs';

export const solo = true;

// A whole first round of the Gauntlet: pick a team, buy, place, fight, carry on. Then the run page on a phone.
export default async function ({ a, base, OUT }) {
    // the page ignores clicks while an action is on its way: wait for it to settle before the next one
    const idle = () => a.waitForSelector('[aria-busy="false"]');
    const closeShop = async () => {
        await a.click('[data-testid="shop-done"]', { timeout: 5000 }).catch(() => {});
        await a.waitForFunction(() => !document.querySelector('[data-testid="shop-dialog"]'));
    };
    await a.goto(`${base}/gauntlet`);
    await a.waitForSelector('[data-testid="start-bar"]');
    expect((await a.locator('[data-testid="start-bar"]').count()) === 1, 'the start bar is on the page');
    expect((await a.locator('[data-testid="team-summary"]').textContent()).includes('·'), 'the chosen team is summarised');
    await a.click('[data-testid="shuffle"]');
    await a.click('[data-testid="start-run"]');
    await a.waitForSelector('[data-testid="hud"]');
    ok('a run starts from the start page');

    expect((await a.locator('[data-testid="guide"]').count()) === 1, 'the first-round guide is shown');
    // the shop opens in a dialog on its own, and the standings of the eight-player table are beside the board
    await a.waitForSelector('[data-testid="shop-dialog"]');
    expect((await a.locator('[data-testid="standings"] li').count()) === 8, 'eight players sit at the table');
    // every card in the shop is the same size, and the "i" opens the whole card
    const heights = await a
        .locator('[data-testid="shop"] [data-unit-card]')
        .evaluateAll((els) => els.map((e) => Math.round(e.getBoundingClientRect().height)));
    expect(heights.length > 0 && Math.max(...heights) - Math.min(...heights) <= 1, `the shop cards share one height (${heights.join(', ')})`);
    await a.click('[data-info="0"]');
    await a.waitForSelector('[data-testid="unit-dialog"]');
    expect((await a.locator('[data-testid="unit-dialog"] [data-testid="star-perks"]').count()) === 1, 'the dialog shows the whole card');
    await a.keyboard.press('Escape');
    await a.waitForFunction(() => !document.querySelector('[data-testid="unit-dialog"]'));
    ok('shop cards are uniform and the info button opens the whole card');
    const gold = async () => Number((await a.textContent('[data-testid="gold"]')).trim());
    const before = await gold();
    await a.click('[data-shop="0"]');
    await a.waitForFunction((g) => Number(document.querySelector('[data-testid="gold"]').textContent.trim()) < g, before);
    await idle();
    ok('buying from the shop spends gold');
    expect(/Level \d+ · \d+ \/ \d+ XP/.test(await a.textContent('[data-testid="xp-progress"]')), 'the shop shows experience towards the next level');
    expect((await a.textContent('[data-testid="modifier"]')).length > 10, 'the run shows its modifier');
    await a.click('[data-testid="lock-shop"]');
    await a.waitForFunction(() => document.querySelector('[data-testid="lock-shop"]')?.getAttribute('aria-pressed') === 'true');
    ok('the run shows its modifier and the shop can be locked');
    await a.click('[data-testid="lock-shop"]');
    await a.waitForFunction(() => document.querySelector('[data-testid="lock-shop"]')?.getAttribute('aria-pressed') === 'false');
    // gear: the shop sells no items (they drop from bosses and knockouts), so one is put in the stash; pick it up, put it on the
    // unit just bought, and see it worn
    expect((await a.locator('[data-testid="armory"]').count()) === 0, 'the shop has no armory');
    await a.click('[data-testid="shop-done"]');
    await a.waitForFunction(() => !document.querySelector('[data-testid="shop-dialog"]'));
    execFileSync('php', ['e2e/seed.php', a.url().split('/').pop().split('?')[0], 'gauntlet-stash'], {
        env: process.env,
        stdio: ['ignore', 'ignore', 'inherit'],
    });
    await a.reload();
    await a.waitForSelector('[data-stash="0"]');
    if (!(await a.locator('[data-testid="shop-dialog"]').count())) await a.keyboard.press('b');
    await a.waitForSelector('[data-testid="shop-spoils"] [data-spoil]');
    expect(/ironhide/i.test(await a.locator('[data-testid="shop-spoils"]').innerText()), 'the shop names what dropped the spoils');
    ok('the shop shows the items a fight dropped');
    await a.click('[data-testid="shop-done"]');
    await a.waitForFunction(() => !document.querySelector('[data-testid="shop-dialog"]'));
    await a.click('[data-stash="0"]');
    await a.click('[data-bench="0"]');
    await idle();
    await a.click('[data-bench="0"]');
    await a.waitForSelector('[data-testid="worn"] [data-unequip]');
    expect((await a.locator('[data-testid="stash"] li').count()) === 0, 'the item left the stash when it was put on');
    ok('an item in the stash can be put on a unit and shows as worn');
    await a.keyboard.press('Escape');
    await a.click('[data-testid="open-shop"]');
    await a.waitForSelector('[data-testid="shop-dialog"]');
    await a.click('[data-shop="1"]');
    await idle();
    await a.click('[data-testid="shop-done"]');
    await a.waitForFunction(() => !document.querySelector('[data-testid="shop-dialog"]'));
    ok('the shop closes with Done and the Shop button brings it back');

    // drag the first bench unit onto a tile of ours with the mouse
    // the shop is taller now, so buying scrolls the page down: put the board at the top so the board and the bench share the screen
    await a.locator('[data-testid="arena"]').evaluate((el) => el.scrollIntoView({ block: 'start' }));
    const unit = await a.locator('[data-bench="0"]').boundingBox();
    expect(unit.y + unit.height <= 860, `the bench is on screen while dragging (bottom at ${Math.round(unit.y + unit.height)})`);
    const tile = await a.locator('[data-testid="arena"] [data-hex$=",2"]').first().boundingBox();
    await a.mouse.move(unit.x + unit.width / 2, unit.y + unit.height / 2);
    await a.mouse.down();
    await a.mouse.move(tile.x + tile.width / 2, tile.y + tile.height / 2, { steps: 8 });
    await a.mouse.up();
    await a.waitForFunction(() => document.querySelectorAll('[data-testid="arena"] [data-unit]').length >= 1);
    await idle();
    ok('dragging a bench unit onto a tile puts it on the board');
    expect(
        (await a.locator('[data-testid="arena"] [data-testid="unit-sprite"]').count()) >= 1,
        'a unit on the board is drawn as its rendered sprite',
    );
    // a unit stands turned the way it faces (render.py --turn): side A looks up the board
    expect(
        /^idle-(u|ur)$/.test((await a.locator('[data-testid="arena"] [data-testid="unit-sprite"] svg').first().getAttribute('data-action')) ?? ''),
        'a unit on the board stands turned towards the enemy',
    );
    ok('units stand on the board as rendered sprites, turned towards the enemy');
    // a trait tracker under the board: a chip per trait with its count, and a tap shows what it gives
    await a.click('[data-trait-chip]');
    await a.waitForSelector('[data-testid="trait-detail"]');
    expect(/\d\/\d/.test(await a.locator('[data-trait-chip]').first().innerText()), 'a trait chip shows its count against the next step');
    expect((await a.locator('[data-testid="arena"] [data-testid="unit-stars"]').count()) >= 1, 'a unit on the board shows its stars');
    ok('the traits are tracked under the board and units show their stars');

    // and a double-click does it in one go
    // (a Gravimetrist merges two copies of the same unit into one, so there may be nothing left on the bench)
    await idle();
    const left = (await a.locator('[data-bench]:not(:empty)').count()) > 0;
    if (left) {
        await idle();
        await a.dblclick('[data-bench]:not(:empty) >> nth=0');
        await a.waitForFunction(() => document.querySelectorAll('[data-testid="arena"] [data-unit]').length >= 2);
        await idle();
        ok('double-clicking a bench unit puts it on the board');
    } else {
        ok('two copies merged into one unit, so there is nothing to double-click');
    }

    await a.click('[data-testid="ready"]');
    await a.waitForSelector('[data-testid="fight"]');
    await a.screenshot({ path: `${OUT}/gauntlet-fight.png` });
    expect((await a.locator('[data-testid="fight-tally"]').count()) === 1, 'the fight shows who is left standing');
    // the fight plays on the board, and nothing says who won until it has ended
    expect((await a.locator('[data-testid="fight-result"]').count()) === 0, 'no verdict while the fight plays');
    expect((await a.locator('[data-testid="standings"]').count()) === 0, 'the table is hidden while the fight plays');
    // the stats can be opened during the fight too, and say nothing of it yet
    await a.click('[data-testid="fight-stats"]');
    await a.waitForSelector('[data-testid="stats-dialog"]');
    await a.keyboard.press('Escape');
    await a.waitForFunction(() => !document.querySelector('[data-testid="stats-dialog"]'));
    expect((await a.locator('[data-testid="fight-result"]').count()) === 0, 'opening the stats mid-fight shows no verdict');
    await a.click('[data-testid="skip-fight"]');
    await a.waitForSelector('[data-testid="fight-result"]');
    await a.waitForFunction(() => !document.querySelector('[data-testid="continue"]').disabled);
    await a.click('[data-testid="continue"]');
    // round 2 opens with a choice of augments, taken before the shop opens
    await a.waitForSelector('[data-testid="relic-dialog"]');
    expect((await a.textContent('#relic-title')).includes('augment'), 'round 2 offers augments');
    await a.click('[data-relic="0"]');
    await a.waitForSelector('[data-testid="shop-dialog"]');
    expect((await a.textContent('[data-testid="round"]')).trim().startsWith('2'), 'the next round has begun');
    await a.click('[data-testid="shop-done"]');
    ok('a fight plays on the board, shows its winner at the end, then the shop opens for the next round');

    // what each unit did is kept, and a dialog shows it
    await a.click('[data-testid="open-stats"]');
    await a.waitForSelector('[data-testid="stats-dialog"]');
    expect((await a.locator('[data-testid="stats-table"] tbody tr').count()) >= 1, 'the stats dialog lists the units that fought');
    await a.click('[data-testid="stats-last"]');
    await a.keyboard.press('Escape');
    await a.waitForFunction(() => !document.querySelector('[data-testid="stats-dialog"]'));
    ok('the unit stats dialog opens after a fight and closes with Esc');

    // lose on purpose with an empty board until the run is over, then start again with the same team
    let metVisitor = false;
    for (let i = 0; i < 60 && !(await a.locator('[data-testid="run-over"]').count()); i++) {
        await idle();
        // answer whatever is open (augment or relic offer, camp visitor, shop) until the board is free
        for (let guard = 0; guard < 10; guard++) {
            if (await a.locator('[data-testid="run-over"]').count()) break;
            if (await a.locator('[data-testid="relic-dialog"]').count()) {
                await a.click('[data-testid="skip-relic"]');
                await a.waitForSelector('[data-testid="relic-dialog"]', { state: 'detached' });
            } else if (await a.locator('[data-testid="event-dialog"]').count()) {
                expect((await a.locator('[data-testid="ready"]').isDisabled()) === true, 'no fight before the visitor is answered');
                await a.click('[data-event-choice]:not([disabled]) >> nth=0');
                await a.waitForSelector('[data-testid="event-dialog"]', { state: 'detached' });
                metVisitor = true;
            } else if (await a.locator('[data-testid="shop-done"]').count()) {
                // the shop can close on its own between the count and the click (a round's update arriving): then there is nothing to do
                await closeShop();
            } else {
                await a.waitForTimeout(250);
                if (!(await a.locator('[data-testid="relic-dialog"], [data-testid="event-dialog"], [data-testid="shop-done"]').count())) break;
            }
        }
        if (await a.locator('[data-testid="run-over"]').count()) break;
        await a.click('[data-testid="ready"]');
        await a.waitForSelector('[data-testid="fight"]');
        await a.click('[data-testid="skip-fight"]');
        await a.waitForFunction(
            () => document.querySelector('[data-testid="continue"]') && !document.querySelector('[data-testid="continue"]').disabled,
        );
        await a.click('[data-testid="continue"]');
        await a.waitForFunction(() => !document.querySelector('[data-testid="fight"]'));
        if (await a.locator('[data-testid="shop-done"]').count()) await closeShop();
    }
    expect(metVisitor, 'a visitor came to the camp before the run ended');
    ok('a visitor at the camp is answered before the shop opens and a fight can start');
    await a.waitForSelector('[data-testid="run-over"]');
    expect((await a.locator('[data-testid="new-run"]').getAttribute('href')).endsWith('/gauntlet'), 'New run goes to the team picker');
    await a.click('[data-testid="same-team"]');
    await a.waitForSelector('[data-testid="run-over"]', { state: 'detached' });
    await a.waitForSelector('[data-testid="hud"]');
    expect((await a.textContent('[data-testid="round"]')).trim().startsWith('1'), 'the same team starts a fresh run at round 1');
    ok('a lost run offers a new team or the same team, and the same team starts a new run');

    const phone = await a
        .context()
        .browser()
        .newContext({ viewport: { width: 390, height: 800 } });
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
