// Team Suns HOME view: Emperor Palpatine taking control of a FAR seat's damaged unit, Chromium + Firefox + WebKit.
// Visual spec: SWUSim/Tests/Visual/TwinSuns_HomeView_PalpatineFarSeatSteal.md   (Petranaki P-51)
// Usage: node swusim-palpatine-farseat-xbrowser.mjs [baseURL]   ENGINES=chromium,firefox,webkit  MOBILE=1 for the phone layout
import { chromium, firefox, webkit } from 'playwright';
import fs from 'node:fs';

const BASE = process.argv[2] || 'http://localhost:3400/TCGEngine/';
const MOBILE = !!process.env.MOBILE;
const ALL = { chromium, firefox, webkit };
const ENGINES = Object.entries(ALL).filter(([n]) => !process.env.ENGINES || process.env.ENGINES.split(',').includes(n));
const SCHEMA = fs.readFileSync(new URL('../../SWUSim/Tests/Visual/TwinSuns_HomeView_PalpatineFarSeatSteal.md', import.meta.url), 'utf8');
let allOk = true; const results = [];
const ok = (engine, name, cond, extra = '') => { if (!cond) allOk = false; results.push([engine, name, !!cond, extra]); };
const report = () => { for (const [e, n, pass, extra] of results) console.log(`${pass ? 'PASS' : 'FAIL'}  ${e.padEnd(8)} ${n}${extra ? '  — ' + extra : ''}`); };
setTimeout(() => { console.log('WATCHDOG'); report(); process.exit(9); }, 600000).unref();
async function makeGame() {
  const j = await (await fetch(BASE + 'SWUSim/TestSchemaSetup.php', { method: 'POST', body: new URLSearchParams({ schema: SCHEMA }) })).json();
  if (!j.gameName) throw new Error('TestSchemaSetup failed: ' + JSON.stringify(j));
  for (const step of (j.whenSteps || [])) await fetch(BASE + 'SWUSim/TestSchemaStep.php', { method: 'POST', body: new URLSearchParams({ gameName: String(j.gameName), step: step.raw }) });
  return String(j.gameName);
}
const url = (gn, pid) => `${BASE}NextTurn.php?swuTable=off${MOBILE ? '&swuLayout=mobile' : ''}&folderPath=SWUSim&gameName=${gn}&playerID=${pid}&authKey=testschema`;
const tiles = (page) => page.evaluate(() => { const o = {}; for (const el of document.querySelectorAll('#swuHomeStrips .swu-mb-card[data-mz]')) o[el.getAttribute('data-mz')] = { sel: el.classList.contains('mini-selectable') }; return o; });
const sel = (page) => page.evaluate(() => { const sm = window.SelectionMode || {}; return { active: !!sm.active, all: (sm._twAllSpecs || []).map((s) => s.originalSpec || s.zone), off: (sm._twOffView || []).map((s) => s.originalSpec || s.zone), allowed: (sm.allowedZones || []).map((s) => s.zone + '-' + s.specificIndex) }; });
const groundCount = (page, seatKey) => page.evaluate((k) => document.querySelectorAll(`#swuHomeStrips .swu-mb-card[data-mz^="${k}GroundArena-"]`).length, seatKey);

for (const [engine, launcher] of ENGINES) {
  let browser;
  try {
    browser = await launcher.launch();
    const gn = await makeGame();
    const ctx = await browser.newContext(MOBILE ? { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: engine !== 'firefox' } : { viewport: { width: 1700, height: 1050 } });
    const page = await ctx.newPage();
    const errors = []; page.on('pageerror', (e) => errors.push(String(e)));
    await page.goto(url(gn, '4'), { waitUntil: 'domcontentloaded' });
    await page.waitForSelector(MOBILE ? '#swuHomeStrips .swu-seat-row' : '#swuHomeStrips .swu-home-strip', { timeout: 90000 });
    await page.waitForFunction(() => !!(window.SelectionMode && window.SelectionMode.active), null, { timeout: 60000 }).catch(() => {});
    await page.waitForTimeout(800);
    const s0 = await sel(page);
    ok(engine, 'the Take-control prompt is pending', s0.active === true, JSON.stringify(s0));
    ok(engine, 'it offers the P1 and P3 units, not teammate P2', s0.all.includes('p1GroundArena-0') && s0.all.includes('p3GroundArena-0') && !s0.all.some((x) => /^p2/.test(x)), JSON.stringify(s0.all));
    if (!MOBILE) {
      const t = await tiles(page);
      ok(engine, 'P1 + P3 tiles glow, P2 stays dark', (t['p1GroundArena-0'] || {}).sel === true && (t['p3GroundArena-0'] || {}).sel === true && (t['p2GroundArena-0'] || {}).sel !== true, JSON.stringify(t));
      await page.click('#swuHomeStrips .swu-mb-card[data-mz="p3GroundArena-0"]');
    } else {
      // Phone: the far seats are summary rows. Zoom into seat 3's board and tap the unit there.
      await page.tap('.swu-seat-row[data-seat="3"] .swu-sr-zoom');
      await page.waitForTimeout(1500);
      const s1 = await sel(page);
      ok(engine, 'after Zoom In on P3 the unit is selectable on the board', s1.allowed.includes('theirGroundArena-0') || s1.allowed.includes('myGroundArena-0'), JSON.stringify(s1));
      await page.tap('.selectable-card');
    }
    await page.waitForTimeout(1800);
    const s2 = await sel(page);
    ok(engine, 'the decision resolved (no prompt left)', s2.active === false, JSON.stringify(s2));
    const flash = await page.evaluate(() => (document.body.innerText.match(/Invalid selection\.?/) || [null])[0]);
    ok(engine, 'no "Invalid selection."', flash === null, String(flash));
    ok(engine, 'no uncaught page errors', errors.length === 0, errors.slice(0, 2).join(' | '));
    await ctx.close();
  } catch (e) { ok(engine, 'harness completed', false, String(e && e.message ? e.message : e)); }
  finally { if (browser) await browser.close(); }
}
report(); process.exit(allOk ? 0 : 1);
