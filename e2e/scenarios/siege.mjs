import { expect, fitsPhone, ok } from '../lib.mjs';

export const solo = true;

// Siege: pick a Champion, set it down, build a Tower, send the first wave, watch it come in and read the report.
export default async function ({ a, base, OUT }) {
    await a.goto(base + '/');
    await a.click('[data-testid="game-siege"] a');
    await a.waitForSelector('[data-testid="siege-begin"]');
    await fitsPhone(a, 'the Siege start page');
    expect((await a.locator('[data-testid="siege-endless"]').count()) === 1, 'the start page offers an endless siege');
    expect((await a.locator('[data-testid="siege-weekly"]').count()) === 1, "this week's siege is offered on the start page");
    expect((await a.locator('[data-testid="siege-daily"]').count()) === 1, "today's siege is offered on the start page");
    await a.click('[data-testid="siege-champion-marksman"]');
    await a.click('[data-testid="siege-begin"]');
    await a.waitForSelector('[data-testid="siege-board"]');
    expect((await a.locator('[data-testid="siege-path"]').count()) >= 1, 'the way the next wave will walk is drawn');
    expect((await a.locator('[data-testid="siege-scout"]').count()) === 1, 'the scout report is on the next-wave panel');
    ok('a siege starts from the front door, with the next wave and its way in shown');

    const gold = async () => Number(await a.locator('[data-testid="siege-gold"]').innerText());
    await a.click('[data-hex="1,0"]');
    await a.click('[data-testid="siege-place"]');
    await a.waitForSelector('[data-testid="siege-champion"]');
    const before = await gold();
    await a.click('[data-hex="2,0"]');
    await a.click('[data-testid="siege-build-tower"]');
    await a.waitForSelector('[data-structure="tower"]');
    expect((await gold()) === before - 8, 'a Tower costs 8 gold');
    ok('the Champion is set down and a Tower built, for its price');

    // a Barricade stands on an edge between two tiles, not on a tile
    await a.click('[data-hex="3,0"]');
    await a.click('[data-testid="siege-wall-pick"]');
    await a.click('[data-edge="3,0|4,-1"]');
    const wallGold = await gold();
    await a.click('[data-testid="siege-wall-build"]');
    await a.waitForSelector('[data-barricade="3,0|4,-1"]');
    expect((await gold()) === wallGold - 3, 'a Barricade costs 3 gold');
    expect((await a.locator('[data-structure="barricade"]').count()) === 0, 'a Barricade takes no tile');
    await a.click('[data-barricade="3,0|4,-1"]');
    await a.click('[data-testid="siege-wall-sell"]');
    await a.waitForFunction(() => !document.querySelector('[data-barricade="3,0|4,-1"]'));
    ok('a Barricade goes on an edge between tiles and can be sold');
    await a.keyboard.press('Escape');
    await a.keyboard.press('Escape');

    await a.click('[data-hex="2,-1"]');
    await a.click('[data-testid="siege-build-frost"]');
    await a.waitForSelector('[data-structure="frost"]');
    ok('the specialist towers can be built too');
    await a.click('[data-testid="siege-aim-strongest"]');
    await a.waitForSelector('[data-testid="siege-aim-strongest"][aria-pressed="true"]');
    ok('a tower can be told to aim at the toughest');
    await a.click('[data-hex="2,1"]');
    expect((await a.locator('[data-testid="siege-build-post"]').count()) === 1, "the Champion's Post is on the build list");
    ok("a Champion's Post is offered");
    await a.waitForSelector('[data-testid="siege-build-post"] img');
    await a.click('[data-hex="1,1"]');
    await a.click('[data-testid="siege-build-mine"]');
    await a.waitForSelector('[data-structure="mine"] image');
    await a.click('[data-hex="3,0"]');
    await a.click('[data-testid="siege-wall-pick"]');
    await a.click('[data-edge="3,0|4,-1"]');
    await a.click('[data-testid="siege-wall-build"]');
    await a.waitForSelector('[data-barricade="3,0|4,-1"] image');
    await a.screenshot({ path: OUT + '/siege-art.png' });
    ok('the build buttons show pictures, and a Mine and a Barricade are drawn with their art');
    await a.keyboard.press('Escape');
    await a.keyboard.press('Escape');
    await a.click('[data-hex="0,0"]');
    expect((await a.locator('text=Nothing can stand there.').count()) === 1, 'the core cannot be built on');
    await a.keyboard.press('Escape');

    await a.click('[data-testid="siege-arm"]');
    await a.waitForSelector('[data-testid="siege-arm"][aria-pressed="true"]');
    ok('the Champion ability can be armed before a wave');
    await a.click('[data-testid="siege-start"]');
    await a.waitForSelector('[data-testid="siege-replay"]');
    await a.waitForSelector('[data-testid="siege-enemy"]', { timeout: 8000 });
    expect((await a.locator('[data-testid="siege-report"]').count()) === 0, 'no report before the wave has walked in');
    await a.screenshot({ path: OUT + '/s1-wave.png' });
    ok('the wave walks in on the board, with nothing told before it ends');
    await a.click('[data-testid="siege-skip"]');
    await a.waitForSelector('[data-testid="siege-report"]');
    expect((await a.locator('[data-testid="siege-wave"]').innerText()) === '2', 'on to wave 2');
    await a.screenshot({ path: OUT + '/s2-report.png' });
    await fitsPhone(a, 'the Siege board');
    ok('skipping shows the report and the next wave');
}
