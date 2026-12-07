import { ok, seed, titles } from '../lib.mjs';

export default async function ({ a, b, uuid, OUT }) {
    await seed(a, b, uuid, 'comms');
    const ta = await titles(a),
        tb = await titles(b);
    if (!ta.some((x) => x.includes('spotted by your Communications Array')))
        throw new Error('Ada should see the spotted mine: ' + ta.filter((x) => /trap|mine|spotted/i.test(x)).join('|'));
    ok('Ada (owns the array) sees the enemy mine');
    if (ta.some((x) => x.includes('Your hidden'))) throw new Error('Ada has no traps of her own');
    ok('and it is not shown as hers');
    if (tb.some((x) => x.includes('spotted'))) throw new Error('Bo should not see spotted marks');
    ok('Bo sees no spotted mark');
    if (!tb.some((x) => x.includes('Your hidden mine'))) throw new Error('Bo should see his own mine');
    ok('Bo sees only his own mine');
    await a.screenshot({ path: OUT + '/c1-ada.png' });
}
