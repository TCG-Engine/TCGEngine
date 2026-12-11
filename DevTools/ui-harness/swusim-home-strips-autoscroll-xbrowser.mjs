// Twin Suns HOME view: a target prompt scrolls the strip row to the FIRST legal target tile, once per decision.
// Visual spec: SWUSim/Tests/Visual/TwinSuns_HomeStrips_AutoScrollToTarget.md   (follow-up to Petranaki P-55 / P-56)
// Usage: node swusim-home-strips-autoscroll-xbrowser.mjs [baseURL]   ENGINES=chromium,firefox,webkit
import { chromium, firefox, webkit } from 'playwright';
import fs from 'node:fs';

const BASE = process.argv[2] || 'http://localhost:3400/TCGEngine/';
const ALL = { chromium, firefox, webkit };
const ENGINES = Object.entries(ALL).filter(([n]) => !process.env.ENGINES || process.env.ENGINES.split(',').includes(n));
const SCHEMA = fs.readFileSync(new URL('../../SWUSim/Tests/Visual/TwinSuns_HomeStrips_AutoScrollToTarget.md', import.meta.url), 'utf8');
// Variant B: the only tokens are on P3 — the MIDDLE strip — so the first glowing tile is already fully in view at 1100px
// but its strip is NOT flush with the edge: a scroll that aligned the strip anyway would visibly move the row.
const SCHEMA_FIRST_STRIP = SCHEMA.replace('WithP4GroundArenaUpgrade: [0:SOR_T01 0:SOR_T01]\n', '')
  .replace('WithP3GroundArena: [SOR_050:1:0]', 'WithP3GroundArena: [SOR_050:1:0]\nWithP3GroundArenaUpgrade: [0:SOR_T01]')
  .replace('P4GROUNDARENAUNIT:0:UPGRADECOUNT:2', 'P3GROUNDARENAUNIT:0:UPGRADECOUNT:1');
let allOk = true; const results = [];
const ok = (engine, name, cond, extra = '') => { if (!cond) allOk = false; results.push([engine, name, !!cond, extra]); };
const report = () => { for (const [e, n, pass, extra] of results) console.log(`${pass ? 'PASS' : 'FAIL'}  ${e.padEnd(8)} ${n}${extra ? '  — ' + extra : ''}`); };
setTimeout(() => { console.log('WATCHDOG'); report(); process.exit(9); }, 600000).unref();
async function makeGame(schema) {
  const j = await (await fetch(BASE + 'SWUSim/TestSchemaSetup.php', { method: 'POST', body: new URLSearchParams({ schema }) })).json();
  if (!j.gameName) throw new Error('TestSchemaSetup failed: ' + JSON.stringify(j));
  for (const step of (j.whenSteps || [])) await fetch(BASE + 'SWUSim/TestSchemaStep.php', { method: 'POST', body: new URLSearchParams({ gameName: String(j.gameName), step: step.raw }) });
  return String(j.gameName);
}
const url = (gn, pid) => `${BASE}NextTurn.php?swuTable=off&folderPath=SWUSim&gameName=${gn}&playerID=${pid}&authKey=testschema`;
async function open(browser, schema, width) {
  const gn = await makeGame(schema);
  const ctx = await browser.newContext({ viewport: { width, height: 900 } });
  const page = await ctx.newPage();
  await page.goto(url(gn, '1'), { waitUntil: 'domcontentloaded' });
  await page.waitForSelector('#swuHomeStrips .swu-home-strip', { timeout: 90000 });
  await page.waitForFunction(() => !!(window.SelectionMode && window.SelectionMode.active) && !!document.querySelector('#swuHomeStrips .mini-selectable'), null, { timeout: 60000 });
  return { ctx, page };
}
// scrollLeft + whether the FIRST glowing tile is fully inside the row's visible box.
const state = (page) => page.evaluate(() => {
  const c = document.getElementById('swuHomeStrips'); const t = c.querySelector('.swu-mb-card.mini-selectable');
  const cb = c.getBoundingClientRect(), tb = t ? t.getBoundingClientRect() : null;
  return { sl: Math.round(c.scrollLeft), scrollable: c.scrollWidth > c.clientWidth + 1, mz: t && t.getAttribute('data-mz'),
    inView: !!tb && tb.left >= cb.left - 0.5 && tb.right <= cb.right + 0.5, tl: tb && Math.round(tb.left), tr: tb && Math.round(tb.right), cl: Math.round(cb.left), cr: Math.round(cb.right) };
});
const settle = (page, ms = 1800) => page.waitForTimeout(ms);   // smooth scroll + a poll

for (const [engine, launcher] of ENGINES) {
  let browser;
  try {
    browser = await launcher.launch();

    // ── A: target in the LAST strip, narrow window ──
    { const { ctx, page } = await open(browser, SCHEMA, 1100); await settle(page);
      const s = await state(page);
      ok(engine, '1100px: the row auto-scrolled to the first target', s.sl > 0, JSON.stringify(s));
      ok(engine, '1100px: the first glowing tile (P4) is fully inside the row', s.mz === 'p4GroundArena-0' && s.inView, JSON.stringify(s));
      // Persistence + once-per-decision: a re-render and later polls must neither reset nor re-apply the scroll.
      await page.evaluate(() => { document.getElementById('swuHomeStrips').scrollLeft = 0; });
      await page.evaluate(() => window.swuRenderHomeStrips()); await settle(page, 2500);
      const back = await state(page);
      ok(engine, '1100px: a manual scroll back is NOT undone by re-renders/polls (once per decision)', back.sl === 0, JSON.stringify(back));
      await page.evaluate(() => { document.getElementById('swuHomeStrips').scrollLeft = 120; });
      await page.evaluate(() => window.swuRenderHomeStrips()); await page.waitForTimeout(300);
      ok(engine, '1100px: a re-render preserves the row\'s scroll position', (await state(page)).sl === 120);
      // Next decision (the destination unit) scrolls again.
      await page.evaluate(() => { document.getElementById('swuHomeStrips').scrollLeft = document.getElementById('swuHomeStrips').scrollWidth; });
      await page.click('#swuHomeStrips .swu-mb-card[data-mz="p4GroundArena-0"]'); await page.waitForTimeout(400);
      await page.click('#ga-lineage-popup .ga-lineage-popup-card[data-mzid="p4GroundArena-0.u1"]'); await settle(page, 2500);
      const d = await state(page);
      ok(engine, '1100px: the NEXT prompt scrolls to ITS first target (P2 tile, back in the first strip)', d.mz === 'p2GroundArena-0' && d.inView, JSON.stringify(d));
      await ctx.close(); }

    // ── B: first target already in view → the row must not move ──
    { const { ctx, page } = await open(browser, SCHEMA_FIRST_STRIP, 1100); await settle(page);
      const s = await state(page);
      ok(engine, '1100px: first target (middle strip) already in view → row does not move', s.mz === 'p3GroundArena-0' && s.inView && s.sl === 0, JSON.stringify(s));
      await ctx.close(); }

    // ── C: wide window — everything fits, nothing scrolls ──
    { const { ctx, page } = await open(browser, SCHEMA, 1700); await settle(page);
      const s = await state(page);
      ok(engine, '1700px: fits → no scrollbar, no scroll', s.scrollable === false && s.sl === 0 && s.inView, JSON.stringify(s));
      await ctx.close(); }
  } catch (e) { ok(engine, 'harness completed', false, String(e && e.message ? e.message : e)); }
  finally { if (browser) await browser.close(); }
}
report(); process.exit(allOk ? 0 : 1);
