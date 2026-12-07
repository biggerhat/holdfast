import { card, hp, ok, seed, text } from '../lib.mjs';

export default async function ({ a, b, uuid, OUT }) {
    await seed(a, b, uuid, 'reactions'); // Ada and Bo are both Wardens, side by side; Bo holds Brace and Fall Back

    for (const [who, pg] of [
        ['Ada', a],
        ['Bo', b],
    ]) {
        const t = await text(pg);
        if (!t.includes('Siege Frame.') || (!t.includes('Seismic Slam') && who === 'Ada'))
            throw new Error(`${who} should see the Warden passive and signature cards`);
    }
    ok('both see the Warden passive; Ada has her signature cards on the sheet');

    // Ada's signature Action: no hand card needed, and it is the one thing Bo can answer with his signature Reaction
    await card(a, 'Seismic Slam').click();
    await a.click('button:has-text("Play card")');
    await b.waitForSelector('text=Pick a Reaction to answer with', { timeout: 6000 });
    ok('Bo is asked to answer Seismic Slam');
    await b.screenshot({ path: OUT + '/g1-bo-answers.png' });
    await card(b, 'Emergency Plating').click();
    await b.click('button:has-text("Play card")');
    await a.waitForFunction(
        () => /Bo played Emergency Plating|Emergency Plating/.test(document.body.innerText) && !/Waiting for Bo/.test(document.body.innerText),
        null,
        { timeout: 8000 },
    );
    if ((await hp(a, 2)) !== '14') throw new Error('Emergency Plating (-4) should cancel out Seismic Slam (4); Bo at ' + (await hp(a, 2)));
    ok('Emergency Plating soaked the whole Seismic Slam: Bo still on 14');

    // once a turn
    await a.waitForTimeout(800);
    if (!(await card(a, 'Seismic Slam').isDisabled())) throw new Error('Seismic Slam should be spent for this turn');
    ok('Seismic Slam is locked after use');
    await a.screenshot({ path: OUT + '/g2-after.png' });
}
