// SWUSim card-info panel — the DOM behaviour, in Chromium, Firefox AND WebKit (no game needed: the page is a
// stub served from a fake origin, and CardInfo.php is answered by page.route so latency / failure are controllable).
// Plan: docs/superpowers/plans/2026-12-18-swusim-card-info-preview.md (Tasks 4-5).
// Usage: node swusim-card-info-panel-xbrowser.mjs     ENGINES=chromium,firefox,webkit (default all)
import { chromium, firefox, webkit } from 'playwright';
import fs from 'node:fs';

const PANEL_JS = fs.readFileSync(new URL('../../Core/SWUCardInfoPanel.js', import.meta.url), 'utf8');
const ALL = { chromium, firefox, webkit };
const ENGINES = Object.entries(ALL).filter(([n]) => !process.env.ENGINES || process.env.ENGINES.split(',').includes(n));
const ORIGIN = 'http://swuci.test';

let allOk = true;
const results = [];
const ok = (engine, name, cond, extra = '') => { if (!cond) allOk = false; results.push([engine, name, !!cond, extra]); };
const report = () => { for (const [e, n, pass, extra] of results) console.log(`${pass ? 'PASS' : 'FAIL'}  ${e.padEnd(8)} ${n}${extra ? '  — ' + extra : ''}`); };
setTimeout(() => { console.log('WATCHDOG: timed out after 300s'); report(); process.exit(9); }, 300000).unref();

const ART = 'data:image/svg+xml;utf8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="375" height="523"><rect width="375" height="523" fill="#345"/></svg>');
const LAND = 'data:image/svg+xml;utf8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="628" height="450"><rect width="628" height="450" fill="#543"/></svg>');
const INFO = {
  A: { cardID: 'SOR_003', title: 'Unit A', text: 'Sentinel (blocks)\n\nGrit', keywords: [{ key: 'SENTINEL', name: 'Sentinel', value: null, meaning: 'MEANING-A', source: null }], effects: [] },
  B: { cardID: 'SOR_009', title: 'Unit B', text: 'Raid 2', keywords: [{ key: 'RAID', name: 'Raid', value: 2, meaning: 'MEANING-B', source: null }], effects: [{ id: 'X', label: 'EFFECT-B', source: null, duration: 'Until end of phase' }] },
};
const PAGE = `<!doctype html><meta name=viewport content="width=device-width,initial-scale=1"><body style="margin:0;height:1400px;background:#111">
<input type=hidden id=gameName value=g1><input type=hidden id=playerID value=1><input type=hidden id=viewerPerspective value=1>
<input type=hidden id=authKey value=k1><input type=hidden id=folderPath value=SWUSim>
<div id=cardBR style="position:fixed;left:1150px;top:560px;width:110px;height:150px;background:#a33"><img src="${ART}" width=110 height=150></div>
<div id=cardTL style="position:fixed;left:20px;top:20px;width:110px;height:150px;background:#3a3"><img src="${ART}" width=110 height=150></div>
<button id=under style="position:fixed;left:600px;top:400px;width:200px;height:80px" onclick="window.__underClicks=(window.__underClicks||0)+1">board action</button>`;

async function newPage(browser, ctxOpts, behaviour = {}) {
  const ctx = await browser.newContext(ctxOpts);
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  const requests = [];
  await page.route('**/*', async (route) => {
    const url = new URL(route.request().url());
    if (url.pathname === '/') return route.fulfill({ contentType: 'text/html', body: PAGE });
    if (url.pathname.endsWith('/SWUSim/CardInfo.php')) {
      const mz = url.searchParams.get('mzID');
      requests.push(url.search);
      const delay = (behaviour.delay || {})[mz] || 0;
      if (delay) await new Promise((r) => setTimeout(r, delay));
      if (behaviour.fail) return route.abort();
      const body = mz === 'p1GroundArena-0' ? INFO.A : mz === 'p1GroundArena-1' ? INFO.B : { hidden: true };
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify(body) });
    }
    return route.fulfill({ status: 404, body: '' });
  });
  await page.goto(ORIGIN + '/');
  await page.addScriptTag({ content: 'window.Cardtext=function(id){return "PRINTED-"+id}; window.Cardtitle=function(id){return "TITLE-"+id};' });
  await page.addScriptTag({ content: PANEL_JS });
  return { ctx, page, errors, requests };
}
const rectOf = (page, sel) => page.evaluate((s) => { const r = document.querySelector(s).getBoundingClientRect(); return { left: r.left, top: r.top, right: r.right, bottom: r.bottom, width: r.width, height: r.height }; }, sel);
const panelOpts = (sel, mz, card) => ({ sel, mz, card });
const openFrom = (page, cardSel, mz, cardID) => page.evaluate(({ cardSel, mz, cardID }) => {
  window.SWUCardInfoPanel.open({ cardEl: document.querySelector(cardSel), cardID, mzID: mz, artSrc: document.querySelector(cardSel + ' img').src });
}, { cardSel, mz, cardID });
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const visible = (page) => page.evaluate(() => { const el = document.getElementById('swuCardInfo'); return !!el && getComputedStyle(el).display !== 'none' && getComputedStyle(el).visibility !== 'hidden'; });

async function desktop(name, browser) {
  const { ctx, page, errors, requests } = await newPage(browser, { viewport: { width: 1280, height: 720 } }, { delay: { 'p1GroundArena-0': 500 } });
  // 1. corner card → docked LEFT, on screen, off the card
  await openFrom(page, '#cardBR', 'p1GroundArena-1', 'SOR_009');
  await page.waitForFunction(() => document.querySelector('#swuCardInfo .swuci-mean'), null, { timeout: 5000 }).catch(() => {});
  ok(name, 'desktop: the panel opens', await visible(page));
  const box = await rectOf(page, '#swuCardInfo'), card = await rectOf(page, '#cardBR');
  ok(name, 'desktop: bottom-right card → panel docks on the LEFT half', box.right <= 1280 / 2 + 1, JSON.stringify(box));
  ok(name, 'desktop: panel fully inside the viewport', box.left >= 0 && box.top >= 0 && box.right <= 1280 && box.bottom <= 720, JSON.stringify(box));
  ok(name, 'desktop: panel does not overlap the hovered card', box.right <= card.left || box.left >= card.right);
  ok(name, 'desktop: shows the live keyword meaning + effect', (await page.textContent('#swuCardInfo')).includes('MEANING-B') && (await page.textContent('#swuCardInfo')).includes('EFFECT-B'));
  ok(name, 'desktop: shows the art', await page.evaluate(() => !!document.querySelector('#swuCardInfo img.swuci-art')));
  ok(name, 'desktop: the panel never takes pointer events (cannot steal hover)', await page.evaluate(() => getComputedStyle(document.getElementById('swuCardInfo')).pointerEvents === 'none'));
  ok(name, 'desktop: fetch carried game + seat + mz', requests.some((q) => q.includes('gameName=g1') && q.includes('playerID=1') && q.includes('mzID=p1GroundArena-1')), requests.join(' '));
  // 2. top-left card → docked RIGHT; still ONE element, content swapped
  await openFrom(page, '#cardTL', 'p1GroundArena-1', 'SOR_009');
  const box2 = await rectOf(page, '#swuCardInfo');
  ok(name, 'desktop: top-left card → panel docks on the RIGHT half', box2.left >= 1280 / 2 - 1, JSON.stringify(box2));
  ok(name, 'desktop: reopening reuses ONE panel element', (await page.$$eval('#swuCardInfo', (n) => n.length)) === 1);
  // 3. stale response: A is slow (500ms), B is fast — B must win
  await openFrom(page, '#cardTL', 'p1GroundArena-0', 'SOR_003');
  await openFrom(page, '#cardBR', 'p1GroundArena-1', 'SOR_009');
  await wait(900);
  const txt = await page.textContent('#swuCardInfo');
  ok(name, 'desktop: a slow stale answer never overwrites the card now shown', txt.includes('MEANING-B') && !txt.includes('MEANING-A'));
  // 4. Escape + close
  await page.keyboard.press('Escape');
  ok(name, 'desktop: Escape closes', !(await visible(page)));
  await openFrom(page, '#cardBR', 'p1GroundArena-1', 'SOR_009');
  await page.evaluate(() => window.SWUCardInfoPanel.close());
  ok(name, 'desktop: close() hides it', !(await visible(page)) && !(await page.evaluate(() => window.SWUCardInfoPanel.isOpen())));
  // 5. hidden answer → art + printed text only, nothing from the server
  await openFrom(page, '#cardTL', 'p2Hand-0', 'SOR_095');
  await wait(300);
  const hid = await page.textContent('#swuCardInfo');
  ok(name, 'desktop: a hidden answer still shows the art', await page.evaluate(() => !!document.querySelector('#swuCardInfo img.swuci-art')));
  ok(name, 'desktop: the printed text / title are NOT repeated next to the art', !hid.includes('PRINTED-') && !hid.includes('TITLE-'));
  ok(name, 'desktop: a hidden answer shows no server keywords', !hid.includes('MEANING-'));
  // 5b. a two-faced leader shows BOTH faces at once (no flip needed), inside the panel
  await page.evaluate(([art, land]) => window.SWUCardInfoPanel.open({ cardEl: document.querySelector('#cardBR'), cardID: 'SOR_005', mzID: '', artSrc: art, faces: [land, art] }), [ART, LAND]);
  await wait(400);
  const arts = await page.$$eval('#swuCardInfo img.swuci-art', (n) => n.map((i) => { const r = i.getBoundingClientRect(); return { l: r.left, t: r.top, r: r.right, b: r.bottom, w: r.width, h: r.height }; }));
  const pb = await rectOf(page, '#swuCardInfo');
  ok(name, 'desktop: a two-faced leader shows BOTH faces at once', arts.length === 2 && arts.every((a) => a.w > 60), JSON.stringify(arts));
  ok(name, 'desktop: both faces sit inside the panel', arts.length === 2 && arts.every((a) => a.l >= pb.left - 0.5 && a.r <= pb.right + 0.5), JSON.stringify({ arts, pb }));
  ok(name, 'desktop: the two faces sit SIDE BY SIDE (same row, no overlap)', arts.length === 2 && arts[0].r <= arts[1].l + 0.5 && Math.abs(arts[0].t - arts[1].t) <= 1, JSON.stringify(arts));
  ok(name, 'desktop: the leader face is the SAME HEIGHT as the leader-unit face', arts.length === 2 && Math.abs(arts[0].h - arts[1].h) <= 1, JSON.stringify(arts.map((a) => a.h)));
  ok(name, 'desktop: both faces fit without scrolling the panel', await page.evaluate(() => { const el = document.getElementById('swuCardInfo'); return el.scrollHeight <= el.clientHeight + 1; }));
  ok(name, 'desktop: no Flip button when both faces are shown', (await page.$$('[data-swuci-flip]')).length === 0);
  await page.evaluate(() => window.SWUCardInfoPanel.close());
  ok(name, 'desktop: no page errors', errors.length === 0, errors.join(' | '));
  await ctx.close();

  // 6. fetch failure degrades to art + printed text, no unhandled error
  const f = await newPage(browser, { viewport: { width: 1280, height: 720 } }, { fail: true });
  await openFrom(f.page, '#cardBR', 'p1GroundArena-1', 'SOR_009');
  await wait(400);
  ok(name, 'desktop: fetch failure still shows the art', await f.page.evaluate(() => !!document.querySelector('#swuCardInfo img.swuci-art')));
  ok(name, 'desktop: fetch failure raises no page error', f.errors.length === 0, f.errors.join(' | '));
  await f.ctx.close();
}

async function mobile(name, browser) {
  const { ctx, page, errors } = await newPage(browser, { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });
  await page.evaluate(() => { document.getElementById('under').style.left = '95px'; document.getElementById('under').style.top = '700px'; document.getElementById('under').style.width = '200px'; });
  const open = () => page.evaluate(() => {
    window.__before = document.activeElement;
    window.SWUCardInfoPanel.openModal({ cardEl: document.querySelector('#cardTL'), cardID: 'SOR_003', mzID: 'p1GroundArena-0', artSrc: document.querySelector('#cardTL img').src });
  });
  await open();
  await wait(500);   // past the guard window that ignores the finger-lift of the long-press itself
  const dlg = await page.evaluate(() => { const el = document.getElementById('swuCardInfo'); return el && { role: el.getAttribute('role'), modal: el.getAttribute('aria-modal') }; });
  ok(name, 'mobile: opens as a modal dialog', dlg && dlg.role === 'dialog' && dlg.modal === 'true', JSON.stringify(dlg));
  const box = await rectOf(page, '#swuCardInfo');
  ok(name, 'mobile: centred horizontally and inside the viewport', Math.abs((box.left + box.right) / 2 - 195) <= 2 && box.left >= 0 && box.right <= 390 && box.top >= 0 && box.bottom <= 844, JSON.stringify(box));
  const x = await rectOf(page, '[data-swuci-close]');
  ok(name, 'mobile: ✕ is at least 44x44', x.width >= 44 && x.height >= 44, JSON.stringify(x));
  ok(name, 'mobile: ✕ sits INSIDE the panel', x.left >= box.left - 0.5 && x.right <= box.right + 0.5 && x.top >= box.top - 0.5 && x.bottom <= box.bottom + 0.5, JSON.stringify({ x, box }));
  ok(name, 'mobile: scroll is locked while open', await page.evaluate(() => getComputedStyle(document.documentElement).overflow === 'hidden' || getComputedStyle(document.body).overflow === 'hidden'));
  ok(name, 'mobile: focus moves to the ✕', await page.evaluate(() => document.activeElement && document.activeElement.hasAttribute('data-swuci-close')));
  // tap INSIDE the panel does not close it
  await page.touchscreen.tap(box.left + box.width / 2, box.top + 60);
  await wait(150);
  ok(name, 'mobile: a tap inside the panel does NOT close it', await visible(page));
  // tap OUTSIDE, on top of a board button: closes, and the board button must not fire
  await page.touchscreen.tap(195, 760);
  await wait(250);
  ok(name, 'mobile: tapping outside closes', !(await visible(page)));
  ok(name, 'mobile: the closing tap did not reach the board', (await page.evaluate(() => window.__underClicks || 0)) === 0);
  ok(name, 'mobile: scroll lock is released', await page.evaluate(() => getComputedStyle(document.documentElement).overflow !== 'hidden' && getComputedStyle(document.body).overflow !== 'hidden'));
  // a SECOND open works, ✕ closes
  await open(); await wait(500);
  const x2 = await rectOf(page, '[data-swuci-close]');
  await page.touchscreen.tap(x2.left + x2.width / 2, x2.top + x2.height / 2);
  await wait(250);
  ok(name, 'mobile: a second long-press opens again, and ✕ closes it', !(await visible(page)));
  // Escape closes
  await open(); await wait(500);
  await page.keyboard.press('Escape');
  ok(name, 'mobile: Escape closes', !(await visible(page)));
  // the finger-lift of the long-press itself (inside the guard window) must not close it
  await open();
  await page.touchscreen.tap(195, 760);
  await wait(100);
  ok(name, 'mobile: a tap inside the open-guard window is ignored (the long-press lift)', await visible(page));
  await page.evaluate(() => window.SWUCardInfoPanel.close());
  // a two-faced leader on a phone: both faces, stacked, each inside the panel
  await page.evaluate(([art, land]) => window.SWUCardInfoPanel.openModal({ cardEl: document.querySelector('#cardTL'), cardID: 'SOR_005', mzID: '', artSrc: art, faces: [land, art] }), [ART, LAND]);
  await wait(500);
  const marts = await page.$$eval('#swuCardInfo img.swuci-art', (n) => n.map((i) => { const r = i.getBoundingClientRect(); return { l: r.left, t: r.top, r: r.right, w: r.width, h: r.height }; }));
  const mp = await rectOf(page, '#swuCardInfo');
  ok(name, 'mobile: a two-faced leader shows both faces, inside the panel', marts.length === 2 && marts.every((a) => a.w > 60 && a.l >= mp.left - 0.5 && a.r <= mp.right + 0.5), JSON.stringify({ marts, mp }));
  ok(name, 'mobile: the two faces sit SIDE BY SIDE', marts.length === 2 && marts[0].r <= marts[1].l + 0.5 && Math.abs(marts[0].t - marts[1].t) <= 1, JSON.stringify(marts));
  ok(name, 'mobile: the leader face is the SAME HEIGHT as the leader-unit face', marts.length === 2 && Math.abs(marts[0].h - marts[1].h) <= 1, JSON.stringify(marts.map((a) => a.h)));
  await page.evaluate(() => window.SWUCardInfoPanel.close());
  // rotation keeps it centred
  await open(); await wait(500);
  await page.setViewportSize({ width: 844, height: 390 });
  await wait(300);
  const r = await rectOf(page, '#swuCardInfo');
  ok(name, 'mobile: rotating keeps the panel centred and on screen', Math.abs((r.left + r.right) / 2 - 422) <= 2 && r.bottom <= 390 && r.right <= 844, JSON.stringify(r));
  ok(name, 'mobile: no page errors', errors.length === 0, errors.join(' | '));
  await ctx.close();
}

for (const [name, type] of ENGINES) {
  let browser;
  try { browser = await type.launch(); } catch (e) { ok(name, 'engine launches', false, String(e).split('\n')[0]); continue; }
  try { await desktop(name, browser); await mobile(name, browser); }
  catch (e) { ok(name, 'harness ran to the end', false, String(e).split('\n')[0]); }
  await browser.close();
}
report();
process.exit(allOk ? 0 : 1);
