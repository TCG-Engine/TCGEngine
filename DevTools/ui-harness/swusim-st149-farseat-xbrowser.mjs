// Twin Suns HOME view: Shuttle ST-149 taking a token upgrade off a FAR seat's unit, Chromium + Firefox + WebKit.
// Visual spec: SWUSim/Tests/Visual/TwinSuns_HomeView_ShuttleST149_FarSeatToken.md   (Petranaki P-55 / P-56)
// Usage: node swusim-st149-farseat-xbrowser.mjs [baseURL]   ENGINES=chromium,firefox,webkit (default all)
import { chromium, firefox, webkit } from 'playwright';
import fs from 'node:fs';

const BASE = process.argv[2] || 'http://localhost:3400/TCGEngine/';
const ALL = { chromium, firefox, webkit };
const ENGINES = Object.entries(ALL).filter(([n]) => !process.env.ENGINES || process.env.ENGINES.split(',').includes(n));
const SCHEMA = fs.readFileSync(
  new URL('../../SWUSim/Tests/Visual/TwinSuns_HomeView_ShuttleST149_FarSeatToken.md', import.meta.url), 'utf8');

let allOk = true;
const results = [];
const ok = (engine, name, cond, extra = '') => { if (!cond) allOk = false; results.push([engine, name, !!cond, extra]); };
const report = () => { for (const [e, n, pass, extra] of results) console.log(`${pass ? 'PASS' : 'FAIL'}  ${e.padEnd(8)} ${n}${extra ? '  — ' + extra : ''}`); };
setTimeout(() => { console.log('WATCHDOG: timed out after 600s'); report(); process.exit(9); }, 600000).unref();

async function makeGame() {
  const res = await fetch(BASE + 'SWUSim/TestSchemaSetup.php', { method: 'POST', body: new URLSearchParams({ schema: SCHEMA }) });
  const j = await res.json();
  if (!j.gameName) throw new Error('TestSchemaSetup failed: ' + JSON.stringify(j));
  for (const step of (j.whenSteps || [])) {
    await fetch(BASE + 'SWUSim/TestSchemaStep.php', {
      method: 'POST', body: new URLSearchParams({ gameName: String(j.gameName), step: step.raw }),
    });
  }
  return String(j.gameName);
}
const url = (gn, pid) => `${BASE}NextTurn.php?swuTable=off&folderPath=SWUSim&gameName=${gn}&playerID=${pid}&authKey=testschema`;

const readTiles = (page) => page.evaluate(() => {
  const out = {};
  for (const el of document.querySelectorAll('#swuHomeStrips .swu-mb-card[data-mz]')) {
    const mz = el.getAttribute('data-mz');
    const upg = el.querySelector('.swu-mb-upgcount');
    out[mz] = { selectable: el.classList.contains('mini-selectable'), subcardHost: el.classList.contains('mini-subcard-host'), upg: upg ? upg.textContent.trim() : null };
  }
  return out;
});
const panelState = (page) => page.evaluate(() => {
  const p = document.getElementById('ga-lineage-popup');
  if (!p || !p.classList.contains('visible')) return { open: false };
  return {
    open: true,
    title: (p.querySelector('.ga-lineage-popup-title') || {}).textContent || '',
    entries: [...p.querySelectorAll('.ga-lineage-popup-card')].map((c) => ({
      mzid: c.getAttribute('data-mzid'), pickable: c.classList.contains('ga-lineage-popup-pickable'), cursor: getComputedStyle(c).cursor })),
  };
});
const selState = (page) => page.evaluate(() => {
  const sm = window.SelectionMode || {};
  return { active: !!sm.active, mayPass: !!sm.mayPass,
    all: (sm._twAllSpecs || []).map((s) => s.originalSpec || s.zone), off: (sm._twOffView || []).map((s) => s.originalSpec || s.zone) };
});

for (const [engine, launcher] of ENGINES) {
  let browser;
  try {
    browser = await launcher.launch();
    const gn = await makeGame();
    const ctx = await browser.newContext({ viewport: { width: 1700, height: 1050 } });
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(String(e)));
    await page.goto(url(gn, '1'), { waitUntil: 'domcontentloaded' });
    await page.waitForSelector('#swuHomeStrips .swu-home-strip', { timeout: 90000 });
    await page.waitForFunction(() => !!(window.SelectionMode && window.SelectionMode.active), null, { timeout: 60000 }).catch(() => {});
    await page.waitForTimeout(800);

    const sel0 = await selState(page);
    ok(engine, 'the token offer is pending (SelectionMode active)', sel0.active === true, JSON.stringify(sel0));
    ok(engine, 'the offer names the far seats (p3/p4 subcards)',
      sel0.all.some((s) => /^p4GroundArena-0\.u0/.test(s)) && sel0.all.some((s) => /^p4GroundArena-0\.u1/.test(s)) && sel0.all.some((s) => /^p3GroundArena-0\.u0/.test(s)), JSON.stringify(sel0));

    const tiles = await readTiles(page);
    const p2 = tiles['p2GroundArena-0'] || {}, p3 = tiles['p3GroundArena-0'] || {}, p4 = tiles['p4GroundArena-0'] || {};
    ok(engine, 'P4 tile (2 Experience) is a subcard host', p4.selectable === true && p4.subcardHost === true, JSON.stringify(p4));
    ok(engine, 'P4 pill reads 2', p4.upg === '2', 'upg=' + p4.upg);
    ok(engine, 'P3 tile (Shield) is a subcard host', p3.selectable === true && p3.subcardHost === true, JSON.stringify(p3));
    ok(engine, 'P2 (bare) stays dark', p2.selectable === false && p2.subcardHost === false, JSON.stringify(p2));

    // ── click the FAR seat's tile → panel with both tokens pickable ──
    await page.click('#swuHomeStrips .swu-mb-card[data-mz="p4GroundArena-0"]');
    await page.waitForTimeout(300);
    const panel = await panelState(page);
    ok(engine, 'P4 tile click opens the panel', panel.open === true, JSON.stringify(panel).slice(0, 300));
    const u0 = (panel.entries || []).find((e) => e.mzid === 'p4GroundArena-0.u0');
    const u1 = (panel.entries || []).find((e) => e.mzid === 'p4GroundArena-0.u1');
    ok(engine, 'both Experience tokens are listed + pickable', !!u0 && !!u1 && u0.pickable && u1.pickable, JSON.stringify(panel.entries));

    // ── pick the SECOND token (u1) ──
    await page.click('#ga-lineage-popup .ga-lineage-popup-card[data-mzid="p4GroundArena-0.u1"]');
    await page.waitForTimeout(1200);
    const sel1 = await selState(page);
    ok(engine, 'a destination prompt is pending', sel1.active === true, JSON.stringify(sel1));
    const tilesB = await readTiles(page);
    const lit = Object.entries(tilesB).filter(([, v]) => v.selectable).map(([k]) => k);
    ok(engine, 'destination: P2 and P3 tiles are offered (far-seat unit targets)', lit.includes('p2GroundArena-0') && lit.includes('p3GroundArena-0'), 'lit=' + lit.join(','));
    ok(engine, 'destination: the source host (P4) is NOT offered', !lit.includes('p4GroundArena-0'), 'lit=' + lit.join(','));

    // ── pick P2's bare unit as destination, by its tile ──
    await page.click('#swuHomeStrips .swu-mb-card[data-mz="p2GroundArena-0"]');
    await page.waitForTimeout(1500);
    const after = await readTiles(page);
    ok(engine, 'token LEFT P4 (pill 2 → 1)', (after['p4GroundArena-0'] || {}).upg === '1', JSON.stringify(after['p4GroundArena-0']));
    ok(engine, 'token ARRIVED on P2 (pill 1)', (after['p2GroundArena-0'] || {}).upg === '1', JSON.stringify(after['p2GroundArena-0']));
    const flash = await page.evaluate(() => (document.body.innerText.match(/Invalid selection\.?/) || [null])[0]);
    ok(engine, 'no "Invalid selection."', flash === null, String(flash));
    ok(engine, 'no uncaught page errors', errors.length === 0, errors.slice(0, 2).join(' | '));
    await ctx.close();
  } catch (e) {
    ok(engine, 'harness completed', false, String(e && e.message ? e.message : e));
  } finally {
    if (browser) await browser.close();
  }
}
report();
process.exit(allOk ? 0 : 1);
