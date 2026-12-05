// SWUSim Purged pile (SKY) — Chromium + Firefox + WebKit, desktop AND phone (2026-12-05).
//
// Why this exists: the schema suite never renders the page. This builds two boards from Visual schemas through the Test Schema
// Editor's own endpoints (mod login, claudebot1) and measures:
//   · 2-seat board  (Purged_Pile.md):  #myPurgedSlot / #theirPurgedSlot hold a card, sit RIGHT of the Discard slot on the same
//     row, stay inside the viewport, and clicking one opens the Purged popup with every purged card;
//   · Twin Suns     (Purged_TwinSuns.md): each opponent's home tile has a Purged chip beside its Discard chip with the right
//     count, it opens the seat's popup — AND the tile's Res / Deck / unit numbers still read right (the client reads each
//     seat's payload block by fixed position; adding a per-seat zone moved every later position — stride 31 → 32).
// A passing geometry check does not prove the pile LOOKS right: screenshots go to SHOTS for a human look.
//
// Usage: node swusim-purged-pile-xbrowser.mjs [BASE] [SHOTS_DIR]
import { chromium, firefox, webkit } from 'playwright';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const BASE  = process.argv[2] || 'http://localhost:3400/TCGEngine/';
const SHOTS = process.argv[3] || '/tmp';
const here  = dirname(fileURLToPath(import.meta.url));
const load  = (n) => readFileSync(resolve(here, '../../SWUSim/Tests/Visual/' + n), 'utf8');
const PILE = load('Purged_Pile.md'), TWIN = load('Purged_TwinSuns.md');

let allOk = true;
const results = [];
const ok = (name, cond, extra = '') => { if (!cond) allOk = false; results.push([name, !!cond, extra]); };

async function login(page) {
  await page.goto(BASE + 'SharedUI/LoginPage.php', { waitUntil: 'domcontentloaded' });
  await page.fill('input[name="userID"]', 'claudebot1');
  await page.fill('input[name="password"]', 'pass');
  await Promise.all([page.waitForNavigation({ waitUntil: 'load' }).catch(() => {}), page.click('button[type="submit"]')]);
}
async function buildGame(page, schema) {
  const setup = await (await page.request.post(BASE + 'SWUSim/TestSchemaSetup.php', { multipart: { schema } })).json();
  if (setup.error) throw new Error('setup: ' + setup.error);
  for (const step of setup.whenSteps) {
    const r = await (await page.request.post(BASE + 'SWUSim/TestSchemaStep.php', { multipart: { gameName: String(setup.gameName), step: step.raw } })).json();
    if (r.error) throw new Error(`step "${step.raw}": ${r.error}`);
  }
  return setup.gameName;
}
const url = (g, layout) => BASE + `NextTurn.php?folderPath=SWUSim&gameName=${g}&playerID=1&authKey=testschema&viewerPerspective=1&opponentID=2`
  + (layout === 'mobile' ? '&swuLayout=mobile' : '');
const rect = (page, sel) => page.evaluate((s) => { const e = document.querySelector(s); if (!e) return null; const r = e.getBoundingClientRect(); return { l: r.left, r: r.right, t: r.top, b: r.bottom, w: r.width, h: r.height, img: !!e.querySelector('img') }; }, sel);

for (const [engineName, engine] of Object.entries({ chromium, firefox, webkit })) {
  const browser = await engine.launch();
  try {
    for (const layout of ['desktop', 'mobile']) {
      const tag = `${engineName}/${layout}`;
      const ctx = await browser.newContext(layout === 'desktop' ? { viewport: { width: 1440, height: 900 } } : { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: engineName !== 'firefox' });
      const page = await ctx.newPage();
      await login(page);
      // ── 2-seat board ─────────────────────────────────────────────────────────────────────────────────────────────────────
      let g; try { g = await buildGame(page, PILE); } catch (e) { ok(`${tag}: pile board built`, false, e.message); await ctx.close(); continue; }
      await page.goto(url(g, layout), { waitUntil: 'load' });
      await page.waitForSelector('#myPurgedSlot', { state: 'attached', timeout: 15000 }).catch(() => {});
      await page.waitForTimeout(2500);
      for (const side of ['my', 'their']) {
        const pu = await rect(page, `#${side}PurgedSlot`), di = await rect(page, `#${side}DiscardSlot`), de = await rect(page, `#${side}DeckSlot`);
        ok(`${tag}: #${side}PurgedSlot exists`, !!pu);
        if (!pu || !di || !de) continue;
        ok(`${tag}: ${side} Purged holds a card`, pu.img);
        ok(`${tag}: ${side} Purged is RIGHT of Discard (${Math.round(pu.l)} >= ${Math.round(di.r) - 2})`, pu.l >= di.r - 2);
        ok(`${tag}: ${side} Discard is right of Deck`, di.l >= de.r - 2 || de.r - di.l < 24 /* stacked-deck layers may overlap the gap */);
        ok(`${tag}: ${side} Purged stays in the viewport`, pu.r <= (layout === 'desktop' ? 1440 : 390) + 1 && pu.l >= 0, `r=${Math.round(pu.r)}`);
        ok(`${tag}: ${side} Purged is the same size as Discard`, Math.abs(pu.w - di.w) <= 2 && Math.abs(pu.h - di.h) <= 2, `${pu.w}x${pu.h} vs ${di.w}x${di.h}`);
      }
      await page.screenshot({ path: `${SHOTS}/purged-pile-${tag.replace('/', '-')}.png` });
      await page.evaluate(() => ShowZonePopup('myPurged'));
      await page.waitForSelector('#myPurgedPopup', { timeout: 8000 }).catch(() => {});
      const nCards = await page.evaluate(() => document.querySelectorAll('#myPurgedPopup img:not(.counter-image-icon)').length);
      ok(`${tag}: Purged popup lists both purged cards`, nCards === 2, `${nCards} imgs`);
      await ctx.close();

      // ── Twin Suns ────────────────────────────────────────────────────────────────────────────────────────────────────────
      const ctx2 = await browser.newContext(layout === 'desktop' ? { viewport: { width: 1700, height: 1100 } } : { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: engineName !== 'firefox' });
      const p2 = await ctx2.newPage();
      await login(p2);
      let g3; try { g3 = await buildGame(p2, TWIN); } catch (e) { ok(`${tag}: Twin Suns board built`, false, e.message); await ctx2.close(); continue; }
      // (a) the HOME TILES — only drawn with the table layout off (the default 3-seat view is the table, checked below).
      await p2.goto(BASE + `NextTurn.php?swuTable=off&folderPath=SWUSim&gameName=${g3}&playerID=1&authKey=testschema` + (layout === 'mobile' ? '&swuLayout=mobile' : ''), { waitUntil: 'load' });
      await p2.waitForSelector('#swuHomeStrips [data-zone]', { state: 'attached', timeout: 15000 }).catch(() => {});
      await p2.waitForTimeout(2500);
      const chips = await p2.evaluate(() => {
        const out = {};
        for (const e of document.querySelectorAll('#swuHomeStrips [data-zone]')) { const z = e.getAttribute('data-zone'); const r = e.getBoundingClientRect(); out[z] = { text: (e.textContent || '').replace(/\s+/g, ' ').trim(), vis: r.width > 0 && r.height > 0, l: r.left, r: r.right, t: r.top }; }
        return out;
      });
      // An EMPTY pile must not show the engine's black placeholder word ("Purged") — the grey pile label is the real label. P1 has
      // no purged cards in this fixture, so #myPurgedSlot is empty here.
      const ghost = await p2.evaluate(() => { const e = document.querySelector('#myPurgedSlot > div > span > span:not([id])'); if (!e) return 'absent'; const r = e.getBoundingClientRect(); return (getComputedStyle(e).display === 'none' || r.width === 0 || r.height === 0) ? 'hidden' : 'VISIBLE:' + e.textContent; });
      ok(`${tag}: empty Purged slot shows no placeholder word`, ghost === 'hidden' || ghost === 'absent', ghost);
      ok(`${tag}: TS p2Purged chip exists`, !!chips.p2Purged); ok(`${tag}: TS p3Purged chip exists`, !!chips.p3Purged);
      ok(`${tag}: TS p3Purged reads 2`, /2\s*$/.test(chips.p3Purged?.text || ''), chips.p3Purged?.text);
      ok(`${tag}: TS p2Purged reads 1`, /1\s*$/.test(chips.p2Purged?.text || ''), chips.p2Purged?.text);
      ok(`${tag}: TS p3Discard reads 3 (positions not shifted)`, /3\s*$/.test(chips.p3Discard?.text || ''), chips.p3Discard?.text);
      ok(`${tag}: TS Purged chip is visible and beside Discard`, !!chips.p3Purged?.vis && !!chips.p3Discard && Math.abs(chips.p3Purged.t - chips.p3Discard.t) < 40, JSON.stringify([chips.p3Purged, chips.p3Discard]));
      // The fixed-position reader must still find each seat's board: P3 has ONE ground unit (SOR_046) and P2 one (SOR_128).
      // Desktop tiles: .swu-home-strip with a ground arena; phone: .swu-seat-row with a "Ground N" stat. Either way each seat's own
      // ground unit (1 each) must still be found — the fixed-position reader is what moved when the zone was added.
      const tiles = await p2.evaluate(() => Array.from(document.querySelectorAll('#swuHomeStrips [data-view]')).map(t => ({
        seat: t.getAttribute('data-view'),
        units: t.querySelectorAll('.swu-mb-arena--ground .swu-mb-card').length || (parseInt(((t.textContent || '').match(/Ground\s*(\d+)/) || [])[1], 10) || 0) })));
      ok(`${tag}: TS tiles still read each seat's ground unit (1 each)`, tiles.length >= 2 && tiles.every(t => t.units === 1), JSON.stringify(tiles));
      if (chips.p3Purged?.vis) {
        await p2.evaluate(() => ShowZonePopup('p3Purged'));
        await p2.waitForSelector('#p3PurgedPopup', { timeout: 8000 }).catch(() => {});
        const n3 = await p2.evaluate(() => document.querySelectorAll('#p3PurgedPopup img:not(.counter-image-icon)').length);
        ok(`${tag}: TS p3 Purged popup lists 2 cards`, n3 === 2, `${n3} imgs`);
      }
      await p2.screenshot({ path: `${SHOTS}/purged-twinsuns-${tag.replace('/', '-')}.png` });
      // (b) the TABLE LAYOUT (the default 3-seat view, DESKTOP only — the phone draws seat rows, checked above). Seat 3 is the far
      // seat the right column draws (`p3*Slot`, from TableRightColumn.php); seat 2 is the `their*` board, checked on the 2-seat board.
      if (layout === 'desktop') {
        await p2.goto(BASE + `NextTurn.php?folderPath=SWUSim&gameName=${g3}&playerID=1&authKey=testschema`, { waitUntil: 'load' });
        await p2.waitForSelector('#swuTableRight', { state: 'attached', timeout: 15000 }).catch(() => {});
        await p2.waitForTimeout(2500);
        ok(`${tag}: table layout is on for the 3-seat board`, !!(await rect(p2, '#swuTableRight')));
        const pu = await rect(p2, '#p3PurgedSlot'), di = await rect(p2, '#p3DiscardSlot');
        ok(`${tag}: table p3PurgedSlot exists`, !!pu);
        if (pu) {
          ok(`${tag}: table p3 Purged holds a card`, pu.img);
          if (di) ok(`${tag}: table p3 Purged is right of its Discard`, pu.l >= di.r - 2, `${Math.round(pu.l)} vs ${Math.round(di.r)}`);
          await p2.evaluate(() => ShowZonePopup('p3Purged'));
          await p2.waitForSelector('#p3PurgedPopup', { timeout: 8000 }).catch(() => {});
          const n = await p2.evaluate(() => document.querySelectorAll('#p3PurgedPopup img:not(.counter-image-icon)').length);
          ok(`${tag}: table p3 Purged popup lists 2`, n === 2, `${n} imgs`);
        }
        await p2.screenshot({ path: `${SHOTS}/purged-table-${tag.replace('/', '-')}.png` });
      }
      await ctx2.close();
    }
  } finally { await browser.close(); }
}
let bad = 0;
for (const [n, p, e] of results) { if (!p) bad++; console.log(`${p ? 'PASS' : 'FAIL'}: ${n}${p || !e ? '' : '  — ' + e}`); }
console.log(`\n${bad === 0 ? 'ALL PASS' : bad + ' FAILED'} (${results.length} checks)`);
process.exit(allOk ? 0 : 1);
