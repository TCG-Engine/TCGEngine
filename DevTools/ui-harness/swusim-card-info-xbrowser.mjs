// SWUSim card-info panel on a REAL board, in Chromium, Firefox AND WebKit — desktop hover + phone long-press.
// Visual spec: SWUSim/Tests/Visual/CardInfo_UnitPanel.md. Plan: docs/superpowers/plans/2026-12-18-swusim-card-info-preview.md (Task 7).
// Usage: node swusim-card-info-xbrowser.mjs [baseURL]     ENGINES=chromium,firefox,webkit (default all)
//        SHOTS=<dir> writes one screenshot per engine/context — LOOK at them (geometry cannot see a screenshot).
import { chromium, firefox, webkit } from 'playwright';
import fs from 'node:fs';

const BASE = process.argv[2] || 'http://localhost:3400/TCGEngine/';
const ALL = { chromium, firefox, webkit };
const ENGINES = Object.entries(ALL).filter(([n]) => !process.env.ENGINES || process.env.ENGINES.split(',').includes(n));
const SCHEMA = fs.readFileSync(new URL('../../SWUSim/Tests/Visual/CardInfo_UnitPanel.md', import.meta.url), 'utf8');
const SHOTS = process.env.SHOTS || '';
if (SHOTS) fs.mkdirSync(SHOTS, { recursive: true });

let allOk = true;
const results = [];
const ok = (engine, name, cond, extra = '') => { if (!cond) allOk = false; results.push([engine, name, !!cond, extra]); };
const report = () => { for (const [e, n, pass, extra] of results) console.log(`${pass ? 'PASS' : 'FAIL'}  ${e.padEnd(8)} ${n}${extra ? '  — ' + extra : ''}`); };
setTimeout(() => { console.log('WATCHDOG: timed out after 600s'); report(); process.exit(9); }, 600000).unref();
const wait = (ms) => new Promise((r) => setTimeout(r, ms));

async function makeGame() {
  const res = await fetch(BASE + 'SWUSim/TestSchemaSetup.php', { method: 'POST', body: new URLSearchParams({ schema: SCHEMA }) });
  const j = await res.json();
  if (!j.gameName) throw new Error('TestSchemaSetup failed: ' + JSON.stringify(j));
  return String(j.gameName);
}
const url = (gn) => `${BASE}NextTurn.php?swuTable=off&folderPath=SWUSim&gameName=${gn}&playerID=1&authKey=testschema`;

// The element the player actually hovers: the card <a> inside the unit's [data-mzid] host.
const cardBox = (page, mz) => page.evaluate((mz) => {
  const host = document.querySelector(`[data-mzid="${mz}"]`);
  const a = host && (host.querySelector('a') || host);
  if (!a) return null;
  const r = a.getBoundingClientRect();
  return { left: r.left, top: r.top, right: r.right, bottom: r.bottom, cx: r.left + r.width / 2, cy: r.top + r.height / 2 };
}, mz);
const panel = (page) => page.evaluate(() => {
  const el = document.getElementById('swuCardInfo');
  if (!el || getComputedStyle(el).display === 'none') return null;
  const r = el.getBoundingClientRect();
  return {
    box: { left: r.left, top: r.top, right: r.right, bottom: r.bottom },
    text: el.innerText,
    names: Array.from(el.querySelectorAll('.swuci-name')).map((n) => n.textContent.trim()),
    heads: Array.from(el.querySelectorAll('.swuci-h')).map((n) => n.textContent.trim()),
    mode: el.getAttribute('data-mode'),
  };
});
const waitPanelBody = (page) => page.waitForFunction(() => { const el = document.getElementById('swuCardInfo'); return el && getComputedStyle(el).display !== 'none' && el.querySelector('.swuci-body') && el.querySelector('.swuci-body').textContent.length > 0; }, null, { timeout: 8000 }).catch(() => {});

async function hoverCase(name, page, mz, vw, vh) {
  const c = await cardBox(page, mz);
  if (!c) { ok(name, `desktop ${mz}: card is on the board`, false); return null; }
  await page.mouse.move(2, 2); await wait(300);                    // leave everything first
  await page.mouse.move(c.cx, c.cy, { steps: 4 });
  await wait(450);                                                  // 150ms dwell + fetch
  await waitPanelBody(page);
  const p = await panel(page);
  ok(name, `desktop ${mz}: the panel opens`, !!p);
  if (!p) return null;
  const cardMid = (c.left + c.right) / 2;
  const wantLeft = cardMid > vw / 2;
  const panelMid = (p.box.left + p.box.right) / 2;
  ok(name, `desktop ${mz}: docks on the half OPPOSITE the card`, wantLeft ? panelMid < vw / 2 : panelMid > vw / 2, JSON.stringify({ card: [c.left, c.right], panel: [p.box.left, p.box.right] }));
  ok(name, `desktop ${mz}: fully inside the viewport`, p.box.left >= 0 && p.box.top >= 0 && p.box.right <= vw && p.box.bottom <= vh, JSON.stringify(p.box));
  ok(name, `desktop ${mz}: never covers the hovered card`, p.box.right <= c.left || p.box.left >= c.right || p.box.bottom <= c.top || p.box.top >= c.bottom);
  // moving the cursor WITHIN the card must not move the panel (it is fixed, not cursor-following)
  await page.mouse.move(c.cx + 6, c.cy + 6, { steps: 3 }); await wait(120);
  const p2 = await panel(page);
  ok(name, `desktop ${mz}: the panel does not follow the cursor`, !!p2 && Math.abs(p2.box.left - p.box.left) < 1 && Math.abs(p2.box.top - p.box.top) < 1);
  return p;
}

async function desktop(name, browser, gameName) {
  const vw = 1280, vh = 720;
  const ctx = await browser.newContext({ viewport: { width: vw, height: vh } });
  const page = await ctx.newPage();
  const errors = []; page.on('pageerror', (e) => errors.push(String(e)));
  await page.goto(url(gameName), { waitUntil: 'load' });
  await page.waitForSelector('[data-mzid="p1GroundArena-0"]', { timeout: 20000 }).catch(() => {});
  await wait(1500);
  ok(name, 'desktop: the panel script is loaded on the real board', await page.evaluate(() => !!(window.SWUCardInfoPanel && window.SWUCardInfoPanel.open)));

  const p0 = await hoverCase(name, page, 'myGroundArena-0', vw, vh);
  if (p0) {
    ok(name, 'desktop: Sentinel is listed with its meaning', p0.names.some((n) => /^Sentinel/.test(n)) && /non-Sentinel units/.test(p0.text), p0.names.join(','));
    ok(name, 'desktop: the title and rules text are NOT repeated beside the art', !/Chewbacca|Play a unit that costs/.test(p0.text), p0.text.slice(0, 120));
    ok(name, 'desktop: Grit is listed', p0.names.some((n) => /^Grit/.test(n)), p0.names.join(','));
    // myGroundArena-0 is a DEPLOYED LEADER (SOR_003): like the old preview, show leader AND unit face together.
    ok(name, 'desktop: a deployed leader unit shows BOTH faces', (await page.$$('#swuCardInfo img.swuci-art')).length === 2);
    if (SHOTS) await page.screenshot({ path: `${SHOTS}/${name}-desktop-sentinel.png` });
  }
  const p1 = await hoverCase(name, page, 'myGroundArena-1', vw, vh);
  if (p1) ok(name, 'desktop: Raid shows its value', p1.names.some((n) => /^Raid\s*1/.test(n)), p1.names.join(','));
  const p2 = await hoverCase(name, page, 'myGroundArena-2', vw, vh);
  if (p2) ok(name, 'desktop: a GRANTED keyword names the card that granted it', p2.names.some((n) => /^Sentinel/.test(n)) && /from\s+\S/.test(p2.text) && /Until end of phase/.test(p2.text), p2.text.slice(0, 160));
  const p3 = await hoverCase(name, page, 'myGroundArena-3', vw, vh);
  if (p3) {
    ok(name, 'desktop: a SUPPRESSED keyword is NOT listed', !p3.names.some((n) => /^Sentinel/.test(n)) && p3.names.some((n) => /^Grit/.test(n)), p3.names.join(','));
    ok(name, 'desktop: the suppressing effect is explained under Lasting effects', p3.heads.includes('Lasting effects') && /Loses Sentinel/.test(p3.text), p3.text.slice(-140));
  }
  const p4 = await hoverCase(name, page, 'myGroundArena-4', vw, vh);
  if (p4) ok(name, 'desktop: a vanilla unit has no Keywords section', !p4.heads.includes('Keywords'), p4.heads.join(','));
  const p5 = await hoverCase(name, page, 'myGroundArena-5', vw, vh);
  if (p5) ok(name, 'desktop: an attached Shield is NOT listed as a lasting effect (it is visible on the board)', !p5.heads.includes('Lasting effects') && !/Shield/i.test(p5.text), p5.text.slice(-120));
  const p6 = await hoverCase(name, page, 'myGroundArena-6', vw, vh);
  if (p6) ok(name, 'desktop: a stat buff is explained — amount, source card, duration', p6.heads.includes('Lasting effects') && /\+2\/\+2/.test(p6.text) && /from Overwhelming Barrage/.test(p6.text) && /Until end of phase/.test(p6.text), p6.text.slice(-160));
  const po = await hoverCase(name, page, 'theirGroundArena-0', vw, vh);
  if (po && SHOTS) await page.screenshot({ path: `${SHOTS}/${name}-desktop-opponent.png` });

  // leaving the card closes the panel (after the grace)
  await page.mouse.move(2, 2); await wait(700);
  ok(name, 'desktop: moving off the card closes the panel', (await panel(page)) === null);
  ok(name, 'desktop: no page errors', errors.length === 0, errors.join(' | '));
  await ctx.close();
}

// The leader and base sit LEFT of centre, so for them the panel must dock RIGHT — the other branch of the rule
// (every arena unit sits right of centre, so the unit cases above only ever exercise the LEFT dock).
async function leftHalf(name, browser, gameName) {
  const vw = 1280, vh = 720;
  const ctx = await browser.newContext({ viewport: { width: vw, height: vh } });
  const page = await ctx.newPage();
  const errors = []; page.on('pageerror', (e) => errors.push(String(e)));
  await page.goto(url(gameName), { waitUntil: 'load' });
  await page.waitForSelector('[data-mzid="myLeader-0"]', { timeout: 20000 }).catch(() => {});
  await wait(1500);
  for (const mz of ['myLeader-0', 'theirBase-0']) {
    const c = await cardBox(page, mz);
    ok(name, `${mz}: sits in the LEFT half (so the RIGHT-dock branch is exercised)`, !!c && c.cx < vw / 2, JSON.stringify(c));
    const p = await hoverCase(name, page, mz, vw, vh);
    ok(name, `${mz}: the panel docked RIGHT`, !!p && (p.box.left + p.box.right) / 2 > vw / 2, p ? JSON.stringify(p.box) : '');
    if (mz === 'myLeader-0') {
      const hs = await page.$$eval('#swuCardInfo img.swuci-art', (n) => n.map((i) => i.getBoundingClientRect().height));
      const tops = await page.$$eval('#swuCardInfo img.swuci-art', (n) => n.map((i) => i.getBoundingClientRect().top));
      ok(name, 'myLeader-0: the two faces are SIDE BY SIDE', tops.length === 2 && Math.abs(tops[0] - tops[1]) <= 1, JSON.stringify(tops));
      ok(name, 'myLeader-0: a leader shows BOTH faces', hs.length === 2);
      ok(name, 'myLeader-0: the leader face is the SAME HEIGHT as the leader-unit face', hs.length === 2 && Math.abs(hs[0] - hs[1]) <= 1, JSON.stringify(hs));
    }
    if (p && mz === 'myLeader-0' && SHOTS) await page.screenshot({ path: `${SHOTS}/${name}-left-card-right-dock.png` });
  }
  ok(name, 'leader/base: no page errors', errors.length === 0, errors.join(' | '));
  await ctx.close();
}

async function phone(name, browser, gameName) {
  const vw = 390, vh = 844;
  const ctx = await browser.newContext({ viewport: { width: vw, height: vh }, hasTouch: true, isMobile: name !== 'firefox' });
  const page = await ctx.newPage();
  const errors = []; page.on('pageerror', (e) => errors.push(String(e)));
  await page.goto(url(gameName), { waitUntil: 'load' });
  await page.waitForSelector('[data-mzid="p1GroundArena-0"]', { timeout: 20000 }).catch(() => {});
  await wait(1500);
  // The long-press GESTURE detector is existing code and untouched; drive what it calls.
  const longPress = (mz) => page.evaluate((mz) => {
    const host = document.querySelector(`[data-mzid="${mz}"]`); const a = host && (host.querySelector('a') || host);
    const r = a.getBoundingClientRect();
    ShowCardDetail({ type: 'touchlongpress', target: a, clientX: r.left + r.width / 2, clientY: r.top + r.height / 2 }, a, { allowTouch: true, skipDelay: true });
  }, mz);
  await longPress('myGroundArena-0'); await wait(900); await waitPanelBody(page);
  let p = await panel(page);
  ok(name, 'phone: a long-press opens the panel as a modal', !!p && p.mode === 'modal');
  if (p) {
    ok(name, 'phone: centred and inside the viewport', Math.abs((p.box.left + p.box.right) / 2 - vw / 2) <= 2 && p.box.left >= 0 && p.box.right <= vw && p.box.top >= 0 && p.box.bottom <= vh, JSON.stringify(p.box));
    ok(name, 'phone: shows the live keyword meaning', /non-Sentinel units/.test(p.text));
    if (SHOTS) await page.screenshot({ path: `${SHOTS}/${name}-phone-modal.png` });
    // a tap INSIDE (on the text) neither closes it nor opens another
    await page.touchscreen.tap((p.box.left + p.box.right) / 2, p.box.top + 120); await wait(250);
    ok(name, 'phone: a tap inside the panel keeps it open', !!(await panel(page)));
    // ✕ closes
    const x = await page.evaluate(() => { const r = document.querySelector('[data-swuci-close]').getBoundingClientRect(); return { cx: r.left + r.width / 2, cy: r.top + r.height / 2, w: r.width, h: r.height }; });
    ok(name, 'phone: ✕ is a 44px target', x.w >= 44 && x.h >= 44);
    await page.touchscreen.tap(x.cx, x.cy); await wait(300);
    ok(name, 'phone: ✕ closes it', (await panel(page)) === null);
  }
  // tap outside closes
  await longPress('myGroundArena-1'); await wait(900);
  p = await panel(page);
  if (p) {
    const outside = p.box.bottom + 20 < vh ? p.box.bottom + 20 : (p.box.top > 30 ? 6 : vh - 4);
    await page.touchscreen.tap(vw / 2, outside > 0 ? outside : 4); await wait(350);
    ok(name, 'phone: a tap outside the panel closes it', (await panel(page)) === null);
  } else ok(name, 'phone: second long-press opens', false);
  // the panel did not leave the page scroll-locked
  ok(name, 'phone: scroll lock is released after close', await page.evaluate(() => getComputedStyle(document.documentElement).overflow !== 'hidden'));
  ok(name, 'phone: no page errors', errors.length === 0, errors.join(' | '));
  await ctx.close();
}

for (const [name, type] of ENGINES) {
  let browser;
  try { browser = await type.launch(); } catch (e) { ok(name, 'engine launches', false, String(e).split('\n')[0]); continue; }
  try {
    const g = await makeGame();
    await desktop(name, browser, g);
    await leftHalf(name, browser, await makeGame());
    await phone(name, browser, await makeGame());
  } catch (e) { ok(name, 'harness ran to the end', false, String(e).split('\n')[0]); }
  await browser.close();
}
report();
process.exit(allOk ? 0 : 1);
