// The fanned full-card hand (gameboard redesign, owner 2026-12-23/24: "change the hand cards to be the full cards ... move them down and fan them similar to MTG Arena").
// Covers the three layouts: 2P desktop (GameLayout.php #swuHandFanCss), table 3P/4P/2v2 (GameLayoutMobile.php #swuTableFanCss), phone (#swuPhoneFanCss).
// Fixtures: SWUSim/Tests/Visual/Hand_Fan_*Cards_2P.md, Hand_Fan_Table_*.md, ExtremeBoard_2P.md (a fresh game each run: TestSchemaSetup names it).
//   node DevTools/ui-harness/swusim-hand-fan-xbrowser.mjs        (ENGINES=chromium,firefox,webkit or ONLY=... to run a subset)
import fs from 'fs';
import { chromium, firefox, webkit } from 'playwright';
import { finish } from './lib/result.mjs';

const BASE = process.env.BASE_URL || 'http://localhost:3400/TCGEngine/';
const ONLY = (process.env.ONLY || process.env.ENGINES || '').split(',').map((s) => s.trim()).filter(Boolean);
const V = new URL('../../SWUSim/Tests/Visual/', import.meta.url);
const seed = async (fx) => {
  const r = await fetch(BASE + 'SWUSim/TestSchemaSetup.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ schema: fs.readFileSync(new URL(fx + '.md', V), 'utf8') }).toString() });
  const j = JSON.parse(await r.text()); if (j.error) throw new Error(`TestSchemaSetup refused ${fx}: ${j.error}`);
  return String(j.gameName);
};
const url = (g, extra = '') => `${BASE}NextTurn.php?folderPath=SWUSim&gameName=${g}&playerID=1&authKey=testschema${extra}`;
let pass = 0, fail = 0;
const check = (tag, name, ok, detail = '') => { if (ok) { pass++; console.log(`ok   ${tag} ${name}`); } else { fail++; console.log(`FAIL ${tag} ${name} :: ${String(detail).slice(0, 600)}`); } };

// shared in-page helpers (injected as a string so every probe uses the same definitions)
// ⚠ EASY TO ADJUST: the phone's player line lives in #swuMyWholine (inside the pinned footer, between the hand and the pile row, 2026-12-24): #swuMyWho = name + Initiative chip,
// #swuMyResBadge = the resources text. No "YOU" label is asserted (it no longer renders). If the layout moves them again, change ONLY these selectors.
const CLUSTER_HIT = `window.__clusterHit = () => [...document.querySelectorAll('#swuBlastBtn, #swuPlanBtn, #swuPassBtn, #swuFourthBtn, [onclick*="swuTakeInitiative"]')].filter((e) => e.getClientRects().length && getComputedStyle(e).display !== 'none').map((e) => { const r = e.getBoundingClientRect(), t = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2); return { id: e.id || e.textContent.trim(), hit: !!t && e.contains(t) }; });`;
const MY_LINES = `window.__myLines = () => ['swuMyWho', 'swuMyResBadge'].map((id) => document.getElementById(id)).filter((e) => e && e.getClientRects().length).map((e) => e.getBoundingClientRect());`;
const LIB = `
  window.__cards = () => [...document.querySelectorAll('#myHand > span[id]')];
  window.__leaves = (ids) => { const out = []; ids.forEach((id) => { const root = document.getElementById(id); if (!root) return;
    root.querySelectorAll('*').forEach((e) => { const cs = getComputedStyle(e); if (cs.display === 'none' || cs.visibility === 'hidden') return; const r = e.getBoundingClientRect(); if (r.width < 2 || r.height < 2) return;
      const leaf = !e.children.length || [...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim()); if (leaf) out.push({ e, r }); }); }); return out; };
  window.__isHandCard = (el) => !!(el && el.closest && el.closest('#myHand > span[id]'));
`;
const load = async (p, g, extra) => {
  await p.goto(url(g, extra), { waitUntil: 'domcontentloaded' });
  await p.waitForFunction(() => document.querySelectorAll('#myHand > span img').length >= 1, null, { timeout: 90000 }).catch(() => {});
  await p.waitForTimeout(2500); await p.evaluate(LIB); await p.evaluate(MY_LINES);
};

for (const [engine, launcher] of [['chromium', chromium], ['firefox', firefox], ['webkit', webkit]]) {
  if (ONLY.length && !ONLY.includes(engine)) continue;
  let b; try { b = await launcher.launch(); } catch (e) { check(engine, 'launch', false, e.message); continue; }

  // ── 2P DESKTOP ─────────────────────────────────────────────────────────────────────────────────────────────────────────────
  for (const n of [5, 8, 11]) {
    const tag = `${engine}/2P-desktop/${n}cards@1366x768`;
    const p = await b.newPage({ viewport: { width: 1366, height: 768 } }); await load(p, await seed(`Hand_Fan_${n}Cards_2P`));
    const m = await p.evaluate(() => {
      const cs = __cards(), rs = cs.map((c) => c.getBoundingClientRect()), img = cs[0] && cs[0].querySelector('img');
      const pitch = rs.slice(1).map((r, i) => r.left - rs[i].left), w = Math.min(...rs.map((r) => r.width));
      const arrow = (id) => { const a = document.getElementById(id); return !!a && a.classList.contains('is-on'); };
      return { n: cs.length, frac: pitch.length ? Math.min(...pitch) / w : 1, arrowL: arrow('swuHScrollMyL'), arrowR: arrow('swuHScrollMyR'), flag: window.SWU_HAND_FULLCARDS === true,
        src: img ? img.getAttribute('src') : '', cls: document.documentElement.classList.contains('swu-hand-fan'), top: Math.min(...rs.map((r) => r.top)), ih: innerHeight, bot: Math.max(...rs.map((r) => r.bottom)) };
    });
    check(tag, `the hand has ${n} cards, SWU_HAND_FULLCARDS is on, art is the FULL card (WebpImages, not a concat crop), the fan class is set`, m.n === n && m.flag && /WebpImages/.test(m.src) && !/concat/.test(m.src) && m.cls, JSON.stringify(m));
    check(tag, 'the fan fits with NO scroll arrows and each card shows >= 28% of its width', !m.arrowL && !m.arrowR && m.frac >= 0.28, JSON.stringify([m.arrowL, m.arrowR, m.frac]));
    check(tag, 'the fan is tucked: the cards run past the window edge, tops are on screen', m.bot > m.ih && m.top >= 0, JSON.stringify([m.top, m.bot, m.ih]));
    await p.close();
  }
  { // 16 cards on a small window: the arrow fallback
    const tag = `${engine}/2P-desktop/20cards@900x600`;  // 16 cards sits on the threshold at 900x600 (Chromium overflows by 3px, Firefox/WebKit fit at ~25%): 20 overflows in every engine
    const p = await b.newPage({ viewport: { width: 900, height: 600 } }); await load(p, await seed('Hand_Fan_20Cards_2P'));
    const m = await p.evaluate(() => { const a = document.getElementById('swuHScrollMyR'), w = document.getElementById('myHandWrapper');
      return { n: __cards().length, arrowR: !!a && a.classList.contains('is-on'), overflow: w.scrollWidth - w.clientWidth }; });
    check(tag, 'too many cards to keep 28% each: the row overflows and the RIGHT scroll arrow shows (fallback)', m.n === 20 && m.arrowR && m.overflow > 0, JSON.stringify(m));
    await p.close();
  }
  for (const [fx, w, h] of [['Hand_Fan_8Cards_2P', 1366, 768], ['ExtremeBoard_2P', 1366, 768], ['ExtremeBoard_2P', 900, 600], ['Hand_Fan_11Cards_2P', 1920, 1080]]) {
    const tag = `${engine}/2P-desktop/${fx}@${w}x${h}`;
    const p = await b.newPage({ viewport: { width: w, height: h } }); await load(p, await seed(fx));
    const m = await p.evaluate(() => {
      // 6px clearance: sample a grid over every visible cluster leaf's rect grown by 6px; no sample may land on a hand card (the slot is click-through, so only cards answer)
      const bad = [], leaves = __leaves(['swuMyControlBand', 'myPileRow']); let samples = 0;
      leaves.forEach(({ r, e }) => { for (let i = 0; i <= 6; i++) for (let j = 0; j <= 3; j++) { const x = r.left - 6 + (r.width + 12) * i / 6, y = r.top - 6 + (r.height + 12) * j / 3; samples++;
        if (__isHandCard(document.elementFromPoint(x, y))) bad.push((e.className.toString().slice(0, 24) || e.tagName) + '@' + Math.round(x) + ',' + Math.round(y)); } });
      return { leaves: leaves.length, samples, bad: bad.slice(0, 6), nbad: bad.length };
    });
    check(tag, 'resting fan cards clear every band/pile leaf by >= 6px', m.leaves > 5 && m.nbad === 0, JSON.stringify(m));
    await p.close();
  }
  { // hover card 1: it covers the band text instead of sliding behind it
    const tag = `${engine}/2P-desktop/hover@1366x768`;
    const p = await b.newPage({ viewport: { width: 1366, height: 768 } }); await load(p, await seed('Hand_Fan_8Cards_2P'));
    await p.hover('#myHand > span[id]:nth-child(1)', { position: { x: 30, y: 25 } }); await p.waitForTimeout(900);
    const m = await p.evaluate(() => {
      const c = __cards()[0], cr = c.getBoundingClientRect(), hit = [];
      __leaves(['swuMyControlBand', 'myPileRow']).forEach(({ r }) => { const x0 = Math.max(r.left, cr.left), x1 = Math.min(r.right, cr.right), y0 = Math.max(r.top, cr.top), y1 = Math.min(r.bottom, cr.bottom);
        if (x1 - x0 > 2 && y1 - y0 > 2) hit.push(document.elementFromPoint((x0 + x1) / 2, (y0 + y1) / 2)); });
      return { overlaps: hit.length, onTop: hit.filter((e) => c.contains(e)).length, slotZ: getComputedStyle(document.getElementById('myHandSlot')).zIndex };
    });
    check(tag, 'the hovered card overlaps band text and is ABOVE it everywhere it overlaps (never behind)', m.overlaps >= 1 && m.onTop === m.overlaps, JSON.stringify(m));
    await p.close();
  }

  // ── TABLE (4P) ─────────────────────────────────────────────────────────────────────────────────────────────────────────────
  {
    const tag = `${engine}/table-4P/8cards@1366x768`;
    const p = await b.newPage({ viewport: { width: 1366, height: 768 } }); await load(p, await seed('Hand_Fan_Table_4P_8Cards'));
    const m = await p.evaluate(() => { const cs = __cards(), img = cs[0] && cs[0].querySelector('img'), rs = cs.map((c) => c.getBoundingClientRect());
      const pitch = rs.slice(1).map((r, i) => r.left - rs[i].left);
      return { n: cs.length, flag: window.SWU_HAND_FULLCARDS === true, src: img ? img.getAttribute('src') : '', css: !!document.getElementById('swuTableFanCss'), frac: Math.min(...pitch) / Math.min(...rs.map((r) => r.width)),
        rot: cs.some((c) => /rotate\(\s*-?[1-9]/.test(getComputedStyle(c).transform) || (getComputedStyle(c).transform !== 'none' && !/matrix\(1, 0, 0, 1/.test(getComputedStyle(c).transform))) }; });
    check(tag, 'the table hand is the fan: full art, flag on, table fan css present, fanned (rotated), >= 28% of each card shows', m.n === 8 && m.flag && /WebpImages/.test(m.src) && m.css && m.rot && m.frac >= 0.28, JSON.stringify(m));
    await p.hover('#myHand > span[id]:nth-child(1)', { position: { x: 30, y: 25 } }); await p.waitForTimeout(900);
    const h = await p.evaluate(() => { const c = __cards()[0], cr = c.getBoundingClientRect(), hit = [];
      // any visible text leaf OUTSIDE the hand under the lifted card (band / pile text / name line)
      [...document.querySelectorAll('body *')].forEach((e) => { if (e.closest('#myHand, #myHandSlot, #theirHandSlot') || e.children.length) return; if (!(e.textContent || '').trim()) return;
        const cs = getComputedStyle(e); if (cs.display === 'none' || cs.visibility === 'hidden') return; const r = e.getBoundingClientRect(); if (r.width < 2 || r.height < 2) return;
        const x0 = Math.max(r.left, cr.left), x1 = Math.min(r.right, cr.right), y0 = Math.max(r.top, cr.top), y1 = Math.min(r.bottom, cr.bottom);
        if (x1 - x0 > 2 && y1 - y0 > 2) hit.push(document.elementFromPoint((x0 + x1) / 2, (y0 + y1) / 2)); });
      return { overlaps: hit.length, onTop: hit.filter((e) => c.contains(e)).length }; });
    check(tag, 'the hovered table card covers the text it overlaps (never behind it)', h.overlaps >= 1 && h.onTop === h.overlaps, JSON.stringify(h));
    // P-77/P-78: the full-width hand section (z 40) swallowed every click on the Initiative / Blast / Plan / Pass cluster under it
    await p.evaluate(CLUSTER_HIT); const ch = await p.evaluate(() => __clusterHit());
    check(tag, 'the Initiative / Blast / Plan / Pass buttons are REACHABLE: a click at each one\'s centre lands on it, not on the hand section', ch.length >= 2 && ch.every((x) => x.hit), JSON.stringify(ch));
    const bb = await (await p.$('#myHand > span[id]:nth-child(1)')).boundingBox();
    await p.mouse.click(bb.x + bb.width / 2, bb.y + bb.height / 2); await p.waitForTimeout(2500);
    const after = await p.evaluate(() => __cards().length);
    check(tag, 'a click on the fanned card plays it (the hand shrinks 8 -> 7)', after === 7, `hand now ${after}`);
    await p.close();
  }

  // ── TABLE 3P / 2v2: the same cluster must be reachable under the hand section ──────────────────────────────────────────
  for (const [fx, vp] of [['Hand_Fan_Table_3P_8Cards', { width: 1600, height: 1000 }], ['Hand_Fan_Table_Team2v2_8Cards', { width: 1366, height: 768 }], ['Hand_Fan_Table_4P_14Cards', { width: 1600, height: 1000 }]]) {
    const tag = `${engine}/table-cluster/${fx}@${vp.width}x${vp.height}`;
    const p = await b.newPage({ viewport: vp }); await load(p, await seed(fx));
    await p.evaluate(CLUSTER_HIT); const ch = await p.evaluate(() => __clusterHit());
    check(tag, 'the Initiative / Blast / Plan / Pass buttons are REACHABLE (a click at each centre lands on it)', ch.length >= 2 && ch.every((x) => x.hit), JSON.stringify(ch));
    await p.close();
  }

  // ── PHONE ──────────────────────────────────────────────────────────────────────────────────────────────────────────────────
  const phoneCtx = (w, h) => b.newContext({ viewport: { width: w, height: h }, hasTouch: true, isMobile: engine !== 'firefox', deviceScaleFactor: 2,
    userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1' });
  const lifted = (p) => p.evaluate(() => document.querySelectorAll('#myHand > span.swu-fan-lift').length);
  const cardBox = async (p, i) => (await (await p.$$('#myHand > span[id]'))[i].boundingBox());
  {
    const tag = `${engine}/phone-2P/8cards@390x844`;
    const ctx = await phoneCtx(390, 844); const p = await ctx.newPage(); await load(p, await seed('Hand_Fan_8Cards_2P'), '&swuLayout=mobile');
    const m = await p.evaluate(() => { const cs = __cards(), img = cs[0] && cs[0].querySelector('img'); return { n: cs.length, flag: window.SWU_HAND_FULLCARDS === true, src: img ? img.getAttribute('src') : '', css: !!document.getElementById('swuPhoneFanCss') }; });
    check(tag, 'the phone hand is the fan: full art (WebpImages), flag on, phone fan css present', m.n === 8 && m.flag && /WebpImages/.test(m.src) && m.css, JSON.stringify(m));
    // the P1 name / Initiative chip / resources line are not covered by a resting card (4px margin), at the top of the page and scrolled to the bottom
    for (const where of ['top', 'bottom']) {
      await p.evaluate((w) => { const r = document.getElementById('swuMobileRoot'); r.scrollTop = w === 'top' ? 0 : 99999; }, where); await p.waitForTimeout(400);
      const o = await p.evaluate(() => { const lines = __myLines();
        // a resting card's VISIBLE part = its box clipped to the hand wrapper (the tucked foot is hidden behind the band below), with a 4px margin around each line
        const clip = document.getElementById('myHandWrapper').getBoundingClientRect(), bad = [];
        __cards().forEach((c, i) => { const q = c.querySelector('img').getBoundingClientRect(), t = Math.max(q.top, clip.top), bt = Math.min(q.bottom, clip.bottom), l0 = Math.max(q.left, clip.left), r0 = Math.min(q.right, clip.right);
          lines.forEach((l, k) => { if (l0 < l.right + 4 && r0 > l.left - 4 && t < l.bottom + 4 && bt > l.top - 4) bad.push([i, k]); }); });
        return { lines: lines.length, bad }; });
      check(tag, `the player's name/Initiative line and resources line (located by role) are not covered by any resting card (scroll ${where})`, o.lines === 2 && o.bad.length === 0, JSON.stringify(o));
    }
    await p.evaluate(() => { document.getElementById('swuMobileRoot').scrollTop = 0; }); await p.waitForTimeout(300);
    let r = await cardBox(p, 3); await p.touchscreen.tap(r.x + r.width / 2, r.y + r.height * 0.3); await p.waitForTimeout(600);
    check(tag, 'the FIRST tap lifts a card and does NOT play it', (await lifted(p)) === 1 && (await p.evaluate(() => __cards().length)) === 8, `lift ${await lifted(p)}`);
    await p.touchscreen.tap(200, 300); await p.waitForTimeout(500);
    check(tag, 'a tap elsewhere (the arena) lowers it again', (await lifted(p)) === 0);
    r = await cardBox(p, 3); await p.touchscreen.tap(r.x + r.width / 2, r.y + r.height * 0.3); await p.waitForTimeout(500);
    r = await cardBox(p, 6); await p.touchscreen.tap(r.x + r.width / 2, r.y + r.height * 0.3); await p.waitForTimeout(500);
    const which = await p.evaluate(() => [...document.querySelectorAll('#myHand > span')].map((s, i) => (s.classList.contains('swu-fan-lift') ? i : -1)).filter((i) => i >= 0));
    check(tag, 'a tap on ANOTHER card moves the lift away from the first card (exactly one lifted)', which.length === 1 && which[0] !== 3, JSON.stringify(which));
    const l = await p.$('#myHand > span.swu-fan-lift'); if (!l) { check(tag, 'a lifted card exists for the second tap', false, 'none lifted'); await ctx.close(); await b.close(); continue; }
    const lb = await l.boundingBox();
    await p.touchscreen.tap(lb.x + lb.width / 2, lb.y + lb.height / 2); await p.waitForTimeout(2500);
    check(tag, 'the SECOND tap on the lifted card plays it (the hand shrinks 8 -> 7)', (await p.evaluate(() => __cards().length)) === 7, `hand ${await p.evaluate(() => __cards().length)}`);
    await ctx.close();
  }
  if (engine === 'chromium') { // a real touch swipe needs CDP; Firefox/WebKit have no equivalent in Playwright
    const tag = `${engine}/phone-2P/16cards@390x844`;
    const ctx = await phoneCtx(390, 844); const p = await ctx.newPage(); await load(p, await seed('Hand_Fan_16Cards_2P'), '&swuLayout=mobile');
    const sc = () => p.evaluate(() => document.getElementById('myHandWrapper').scrollLeft);
    const before = await sc(); const bb = await cardBox(p, 5); const cdp = await ctx.newCDPSession(p);
    await cdp.send('Input.synthesizeScrollGesture', { x: bb.x + bb.width / 2, y: bb.y + bb.height * 0.5, xDistance: -160, yDistance: 0, gestureSourceType: 'touch' }); await p.waitForTimeout(700);
    const after = await sc();
    check(tag, 'a swipe scrolls the long hand and does NOT lift or play a card', after > before && (await lifted(p)) === 0 && (await p.evaluate(() => __cards().length)) === 16, JSON.stringify([before, after, await lifted(p)]));
    await ctx.close();
  }
  await b.close();
}
console.log(fail ? `${fail} FAILED of ${pass + fail}` : `PASS (${pass} checks)`);
process.exit(finish(pass, fail));
