// Photographs every card as a finished 750 x 1050 PNG (5:7, the size of a printed card at 300 dpi for 2.5 x 3.5 in).
//
//   npm run build && php artisan serve        # or any running copy of the app
//   npm run cards:images                      # -> storage/app/card-images/<card id>.png
//   npm run cards:images -- --base=http://127.0.0.1:8000 --out=some/dir --only=shockwave,garrison
//
// Set CHROME to a Chromium executable if Playwright has no browser installed (as for the e2e tests).
import fs from 'node:fs';
import path from 'node:path';
import { chromium } from 'playwright-core';

const arg = (name, fallback) => process.argv.find((a) => a.startsWith(`--${name}=`))?.slice(name.length + 3) ?? fallback;
const base = arg('base', 'http://127.0.0.1:8000');
const out = path.resolve(arg('out', 'storage/app/card-images'));
const only = arg('only', '').split(',').filter(Boolean);
const ids = JSON.parse(fs.readFileSync('resources/game/cards.json', 'utf8'))
    .map((c) => c.id)
    .filter((id) => only.length === 0 || only.includes(id));

fs.mkdirSync(out, { recursive: true });
const browser = await chromium.launch({ executablePath: process.env.CHROME || undefined, args: ['--no-sandbox'] });
const page = await browser.newPage({ viewport: { width: 420, height: 560 }, deviceScaleFactor: 2.5 });
let done = 0;
for (const id of ids) {
    await page.goto(`${base}/cards/${id}/print`, { waitUntil: 'networkidle' });
    const card = page.locator('[data-card-print]');
    await card.waitFor();
    await card.screenshot({ path: path.join(out, `${id}.png`), omitBackground: true });
    done++;
}
await browser.close();
console.log(`${done} card images written to ${out}`);
