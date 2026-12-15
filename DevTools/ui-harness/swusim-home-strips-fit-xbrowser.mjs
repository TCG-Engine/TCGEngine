// Twin Suns HOME view: the opponent strips must never be pushed off the LEFT edge (unreachable), on any window width.
// Visual spec: SWUSim/Tests/Visual/TwinSuns_HomeStrips_NarrowViewport.md   (Petranaki P-55 / P-56)
// Usage: node swusim-home-strips-fit-xbrowser.mjs [baseURL]   ENGINES=chromium,firefox,webkit  WIDTHS=1024,1194,...
import { chromium, firefox, webkit } from 'playwright';
import fs from 'node:fs';

const BASE = process.argv[2] || 'http://localhost:3400/TCGEngine/';
const ALL = { chromium, firefox, webkit };
const ENGINES = Object.entries(ALL).filter(([n]) => !process.env.ENGINES || process.env.ENGINES.split(',').includes(n));
const WIDTHS = (process.env.WIDTHS || '1024,1100,1194,1280,1366,1440,1600,1700,1920').split(',').map(Number);
const SCHEMA = fs.readFileSync(new URL('../../SWUSim/Tests/Visual/TwinSuns_HomeStrips_NarrowViewport.md', import.meta.url), 'utf8');
let allOk = true; const results = [];
const ok = (engine, name, cond, extra = '') => { if (!cond) allOk = false; results.push([engine, name, !!cond, extra]); };
const report = () => { for (const [e, n, pass, extra] of results) console.log(`${pass ? 'PASS' : 'FAIL'}  ${e.padEnd(8)} ${n}${extra ? '  — ' + extra : ''}`); };
setTimeout(() => { console.log('WATCHDOG'); report(); process.exit(9); }, 900000).unref();
async function makeGame() {
  const j = await (await fetch(BASE + 'SWUSim/TestSchemaSetup.php', { method: 'POST', body: new URLSearchParams({ schema: SCHEMA }) })).json();
  if (!j.gameName) throw new Error('TestSchemaSetup failed: ' + JSON.stringify(j));
  return String(j.gameName);
}
const url = (gn, pid) => `${BASE}NextTurn.php?swuTable=off&folderPath=SWUSim&gameName=${gn}&playerID=${pid}&authKey=testschema`;

// Everything is measured in the page, in CSS px, relative to the container's visible box.
const measure = (page) => page.evaluate(() => {
  const c = document.getElementById('swuHomeStrips');
  const cr = () => c.getBoundingClientRect();
  const strips = () => [...c.querySelectorAll('.swu-home-strip')];
  const first = strips()[0], last = strips()[strips().length - 1];
  const r = (e) => { const b = e.getBoundingClientRect(); return { l: b.left, r: b.right }; };
  const cs = getComputedStyle(c);
  c.scrollLeft = 0;
  const atZero = { firstL: r(first).l, cL: cr().left, tiles: [...first.querySelectorAll('.swu-mb-card[data-mz]')].map((e) => { const b = e.getBoundingClientRect(); const cx = b.left + b.width / 2, cy = b.top + b.height / 2; const hit = document.elementFromPoint(cx, cy); return { mz: e.getAttribute('data-mz'), l: b.left, hit: !!hit && (hit === e || e.contains(hit)) }; }) };
  const gapL = r(first).l - cr().left, gapR = cr().right - r(last).r;
  const scrollable = c.scrollWidth > c.clientWidth + 1;
  c.scrollLeft = c.scrollWidth;
  const zoom = last.querySelector('.swu-mb-zoom');
  const atMax = { lastR: r(last).r, cR: cr().right, zoomR: zoom ? zoom.getBoundingClientRect().right : null, zoomL: zoom ? zoom.getBoundingClientRect().left : null };
  c.scrollLeft = 0;
  return { innerW: innerWidth, ox: cs.overflowX, scrollable, gapL, gapR, atZero, atMax, vOver: c.scrollHeight - c.clientHeight };
});

for (const [engine, launcher] of ENGINES) {
  let browser;
  try {
    browser = await launcher.launch();
    const gn = await makeGame();
    for (const w of WIDTHS) {
      const ctx = await browser.newContext({ viewport: { width: w, height: 900 } });
      const page = await ctx.newPage();
      await page.goto(url(gn, '1'), { waitUntil: 'domcontentloaded' });
      await page.waitForSelector('#swuHomeStrips .swu-home-strip', { timeout: 90000 });
      await page.waitForTimeout(1200);
      const m = await measure(page);
      const tag = `${w}px`;
      ok(engine, `${tag}: first strip starts inside the board (no negative overflow)`, m.atZero.firstL >= m.atZero.cL - 0.5, `strip.left=${m.atZero.firstL.toFixed(0)} board.left=${m.atZero.cL.toFixed(0)}`);
      const offTiles = m.atZero.tiles.filter((t) => t.l < 0);
      ok(engine, `${tag}: no first-strip tile is left of the screen`, offTiles.length === 0, offTiles.map((t) => `${t.mz}@${t.l.toFixed(0)}`).join(' '));
      const unhit = m.atZero.tiles.filter((t) => !t.hit);
      ok(engine, `${tag}: every first-strip tile receives the click at its centre`, unhit.length === 0, unhit.map((t) => t.mz).join(' '));
      if (m.scrollable) {
        ok(engine, `${tag}: overflowing row is scrollable, not clipped`, /auto|scroll/.test(m.ox), `overflow-x=${m.ox}`);
        ok(engine, `${tag}: scrolled right, the last strip and its Zoom In are inside the board`, m.atMax.lastR <= m.atMax.cR + 0.5 && (m.atMax.zoomR === null || m.atMax.zoomR <= m.atMax.cR + 0.5), `lastR=${m.atMax.lastR.toFixed(0)} boardR=${m.atMax.cR.toFixed(0)} zoomR=${m.atMax.zoomR && m.atMax.zoomR.toFixed(0)}`);
        // A REAL wheel/trackpad gesture over a strip (the container itself is pointer-events:none, so this proves the
        // scroll chains up from the strip) must move the row.
        const box = await page.evaluate(() => { const s = document.querySelector('#swuHomeStrips .swu-home-strip:nth-child(2)'); const b = s.getBoundingClientRect(); return { x: Math.max(1, b.left) + 20, y: b.top + 20 }; });
        await page.mouse.move(box.x, box.y);
        await page.mouse.wheel(300, 0);
        await page.waitForTimeout(400);
        const sl = await page.evaluate(() => document.getElementById('swuHomeStrips').scrollLeft);
        ok(engine, `${tag}: a horizontal wheel/trackpad gesture over a strip scrolls the row`, sl > 0, `scrollLeft=${sl}`);
      } else {
        ok(engine, `${tag}: fits — strips stay centred as before`, Math.abs(m.gapL - m.gapR) <= 1.5, `gapL=${m.gapL.toFixed(1)} gapR=${m.gapR.toFixed(1)}`);
      }
      ok(engine, `${tag}: no vertical scrollbar appears on the strip row`, m.vOver <= 1, `scrollHeight-clientHeight=${m.vOver}`);
      await ctx.close();
    }
  } catch (e) { ok(engine, 'harness completed', false, String(e && e.message ? e.message : e)); }
  finally { if (browser) await browser.close(); }
}
report(); process.exit(allOk ? 0 : 1);
