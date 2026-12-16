// A contact sheet of the card illustrations, to look at: node tools/card-art/preview.mjs OUT.png [--only a,b] [--dir resources/art/cards]
// Needs Playwright's Chromium (the one the e2e suite uses): set CHROME to its path if it is not found.
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { chromium } from 'playwright-core';

const args = process.argv.slice(2);
const out = args[0];
const opt = (name, fallback) => (args.includes(name) ? args[args.indexOf(name) + 1] : fallback);
const dir = opt('--dir', 'resources/art/cards');
const only = opt('--only', '').split(',').filter(Boolean);
const files = readdirSync(dir).filter((f) => f.endsWith('.svg') && (!only.length || only.includes(f.replace('.svg', ''))));

const cells = files
    .map(
        (f) =>
            `<figure style="margin:0"><img src="data:image/svg+xml;base64,${readFileSync(join(dir, f)).toString('base64')}" style="width:100%;display:block;border-radius:6px"><figcaption style="color:#9fb3cc;font:12px sans-serif;padding:2px">${f.replace('.svg', '')}</figcaption></figure>`,
    )
    .join('');
const browser = await chromium.launch({ executablePath: process.env.CHROME });
const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
await page.setContent(
    `<body style="margin:0;background:#050a12;padding:10px"><div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px">${cells}</div></body>`,
);
await page.screenshot({ path: out, fullPage: true });
await browser.close();
