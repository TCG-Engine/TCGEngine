/* capture.mjs — screenshot each of the six live mocks per engine (idle, events off), and flag any
 * element whose content overflows a visible box. capture-live.mjs drives the interactions.
 *   node capture.mjs [OUT_DIR] [chromium,firefox,webkit]      (run from DevTools/ui-harness/)
 * Inline elements are skipped: Firefox reports them with clientHeight 0, which used to show up as
 * "B clips 18px" there and nowhere else.
 */
import { chromium, firefox, webkit } from 'playwright';
import { mkdirSync } from 'node:fs';
import path from 'node:path';

const OUT = process.argv[2] || '/tmp/gbdepth';
const ENGINES = (process.argv[3] || 'chromium,firefox,webkit').split(',');
const URL = 'http://localhost:3400/TCGEngine/DevTools/ui-harness/mockups/gameboard-depth/index.html?still';
const LAUNCHERS = { chromium, firefox, webkit };
const KEYS = ['desk-2p', 'desk-3p', 'desk-4p', 'mob-2p', 'mob-3p', 'mob-4p', 'desk-2v2', 'mob-2v2'];

mkdirSync(OUT, { recursive: true });

for (const name of ENGINES) {
  const browser = await LAUNCHERS[name].launch();
  const page = await browser.newPage({ viewport: { width: 1700, height: 1250 }, deviceScaleFactor: 1 });
  await page.goto(URL, { waitUntil: 'networkidle' });
  await page.evaluate(() => document.fonts.ready);
  await page.evaluate(async () => {
    document.querySelectorAll('img[loading="lazy"]').forEach((i) => i.setAttribute('loading', 'eager'));
    await Promise.all([...document.images].filter((i) => !i.complete)
      .map((i) => new Promise((r) => { i.onload = i.onerror = r; })));
  });
  for (const key of KEYS) {
    await page.click(`[data-show="${key}"]`);
    await page.waitForTimeout(250);
    const el = page.locator(`#${key} .board--tray`);
    await el.scrollIntoViewIfNeeded();
    const file = path.join(OUT, `${name}-${key}.png`);
    await el.screenshot({ path: file });
    const bad = await page.evaluate((k) =>
      [...document.querySelectorAll(`#${k} .board--tray *`)]
        .filter((el) => el.getClientRects().length && getComputedStyle(el).display !== 'inline')
        .filter((el) => el.scrollHeight - el.clientHeight > 2 && getComputedStyle(el).overflowY === 'visible')
        .slice(0, 6)
        .map((el) => `${el.className || el.tagName} clips ${el.scrollHeight - el.clientHeight}px`), key);
    console.log(`${name} ${key}  ${bad.length ? 'OVERFLOW: ' + bad.join('; ') : 'overflow: none'}`);
  }
  await browser.close();
}
console.log('done ->', OUT);
