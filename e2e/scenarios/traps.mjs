import { card, ok, seed, text } from '../lib.mjs';

export default async function ({ a, b, uuid, OUT }) {
    await seed(a, b, uuid, 'traps');
    const markers = (pg) => pg.locator('title', { hasText: 'hidden' }).count();
    // Ada sets a snare on 3,-1 (adjacent to her at 3,0)
    await card(a, 'Snare').click();
    await a.screenshot({ path: OUT + '/t1-targeting.png' });
    await a.click('[data-hex="3,-1"]');
    await a.waitForSelector('text=set a trap somewhere', { timeout: 6000 });
    ok('log says a trap was set, not where');
    await a.waitForFunction(
        () =>
            document.querySelectorAll('svg title').length &&
            [...document.querySelectorAll('svg title')].some((t) => t.textContent.includes('hidden')),
        null,
        { timeout: 6000 },
    );
    ok('Ada sees her own trap marker');
    await b.waitForSelector('text=set a trap somewhere', { timeout: 6000 });
    ok('Bo told a trap exists');
    if ((await markers(b)) !== 0) throw new Error('Bo can see a trap marker');
    ok('Bo sees no marker');
    const bt = await text(b);
    if (/snare|static mine/i.test(bt.split('YOUR HAND')[0])) throw new Error('Bo can see which trap in log/board');
    ok('Bo sees no trap kind on board or log');
    await a.screenshot({ path: OUT + '/t2-ada-trap.png' });
    await a.click('text=End turn');

    // Bo walks into it
    await b.waitForSelector('text=Done moving', { timeout: 8000 });
    await b.click('[data-hex="3,-1"]');
    await b.click('[data-hex="3,-2"]');
    await b.click('text=Confirm move');
    await a.waitForSelector("text=caught in Ada's hidden snare", { timeout: 6000 });
    ok('trap revealed to both when it triggers');
    await b.screenshot({ path: OUT + '/t3-bo-caught.png' });
    await a.waitForFunction(() => ![...document.querySelectorAll('svg title')].some((t) => t.textContent.includes('hidden')), null, {
        timeout: 6000,
    });
    ok("Ada's marker is gone (the trap is spent)");
    const pos = await b.locator('[data-champion="2"]').count();
    if (!pos) throw new Error('no champion 2');
    ok('Bo still on the board');
}
