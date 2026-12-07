import { expect, ok, text } from '../lib.mjs';

// No seeding: a real game from the lobby on. Ada's page and Bo's are separate browsers.
export default async function ({ a, b, OUT }) {
    // both already created, joined and started by the runner
    await a.click('[data-hex="2,0"]');
    await a.click('[data-hex="3,-1"]');
    await a.screenshot({ path: `${OUT}/lobby-path.png` });
    await a.click('text=Confirm move');
    await b.waitForSelector('text=Ada moved 2 hexes', { timeout: 6000 });
    ok("Bo saw Ada's move live over Reverb");

    await a.click('text=Done moving');
    await a.click('text=End turn');
    await b.waitForSelector('text=Your turn', { timeout: 6000 });
    ok('Bo got the turn live');

    const hand = await b
        .locator('section[aria-label="Your hand"] button')
        .evaluateAll((bs) => bs.filter((x) => !x.hasAttribute('data-testid') && !x.parentElement.textContent.includes('★ Signature')).length);
    expect(hand === 5, `Bo should hold 5 cards, has ${hand}`);
    ok('Bo holds a full 5-card hand');

    // the hand he sees is his own: Ada's cards are only a count
    const page = await text(b);
    expect(/Ada[\s\S]*5\/5 in hand/.test(page), 'Ada should show as 5/5 in hand');
    ok("Ada's hand shows only as a count");
}
