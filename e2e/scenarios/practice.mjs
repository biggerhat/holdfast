import { expect, ok, text } from '../lib.mjs';

export const solo = true;

export default async function ({ a, base, OUT }) {
    await a.goto(base + '/holdfast');
    await a.click('text=Practice vs a bot');
    await a.waitForSelector('[data-testid="lesson"]');
    ok('a practice match starts in one click, with a lesson beside the board');
    const first = await text(a);
    expect(first.includes('Lesson:'), 'a lesson is shown');
    await a.click('text=Hide lessons');
    expect(!(await text(a)).includes('Lesson:'), 'lessons can be hidden');
    await a.click('text=Show lessons');
    expect((await text(a)).includes('Lesson:'), 'and shown again');
    ok('lessons can be hidden and shown');
    await a.click('text=Full match log');
    await a.waitForSelector('text=Match log');
    ok('the full match log opens');
    await a.screenshot({ path: OUT + '/p1-practice.png' });
}
