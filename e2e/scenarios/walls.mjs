import { expect, ok, text } from '../lib.mjs';

export const solo = true;

export default async function ({ a, base, OUT }) {
    await a.goto(`${base}/games/new`);
    await a.fill('input', 'Ada');
    await a.selectOption('select >> nth=-1', 'fortress').catch(async () => {
        await a.locator('select', { hasText: 'Fortress' }).selectOption('fortress');
    });
    await a.click('text=Create game');
    await a.waitForSelector('text=Waiting for players');
    await a.click('[data-testid="add-bot"]');
    await a.waitForSelector('[data-testid="bot-badge"]');
    await a.click('text=Start match');
    await a.waitForSelector('svg[aria-label="Game board"]');

    const walls = await a.locator('[data-testid="walls"] [data-wall]').count();
    // the keep is 14 segments (a ring of 18 edges round the middle, less 4 gates); the seed adds 0 or more random walls
    expect(walls >= 14, `the fortress draws its walls (found ${walls} line segments)`);
    ok(`the board shows walls (${walls / 2} of them)`);
    expect((await text(a)).includes('Wall'), 'the map key explains walls');
    ok('the map key explains walls');
    await a.screenshot({ path: OUT + '/w1-fortress.png' });
}
