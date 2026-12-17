// Stage 1 gameboard redesign (2P desktop) — seeds the MobileLayout_FullBoard visual fixture (the same board the
// gameboard-depth mock shows) and screenshots/measures it in chromium + firefox + webkit.
//   node swusim-gameboard-redesign-xbrowser.mjs [OUT_DIR]     (ONLY=chromium,firefox to run a subset)
import { chromium, firefox, webkit } from 'playwright';
import { mkdirSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join, resolve } from 'node:path';
import { finish } from './lib/result.mjs';
const here = dirname(fileURLToPath(import.meta.url));
const BASE = process.env.BASE_URL || 'http://localhost:3400/TCGEngine/';
const OUT = process.argv[2] || '/tmp/s1/live';
const ONLY = (process.env.ONLY || '').split(',').map((s) => s.trim()).filter(Boolean);
mkdirSync(OUT, { recursive: true });
const fixture = readFileSync(resolve(here, '../../SWUSim/Tests/Visual/MobileLayout_FullBoard.md'), 'utf8');
const r = await fetch(BASE + 'SWUSim/TestSchemaSetup.php', { method: 'POST',
  headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ schema: fixture }).toString() });
const j = await r.json();
if (j.error) throw new Error(j.error);
const game = String(j.gameName);
console.log('game', game);
const url = `${BASE}NextTurn.php?folderPath=SWUSim&gameName=${game}&playerID=1&authKey=testschema`;
let bad = 0;
let total = 0;
const check = (tag, name, cond, extra = '') => { total++; if (!cond) bad++; console.log(`${cond ? 'ok  ' : 'FAIL'} ${tag} ${name} ${cond ? '' : extra}`); };
for (const [engine, driver] of Object.entries({ chromium, firefox, webkit })) {
  if (ONLY.length && !ONLY.includes(engine)) continue;
  const browser = await driver.launch();
  const page = await (await browser.newContext({ viewport: { width: 1700, height: 1000 } })).newPage();
  const errs = []; page.on('pageerror', (e) => errs.push(String(e)));
  await page.goto(url, { waitUntil: 'load' });
  await page.waitForTimeout(3500);
  await page.screenshot({ path: join(OUT, `${engine}-board.png`) });
  const m = await page.evaluate(() => ({
    hscroll: document.documentElement.scrollWidth > innerWidth + 1,
    ids: ['swuSidebar', 'myBaseSlot', 'theirBaseSlot', 'myHandSlot', 'swuChatMount', 'swuLogPanel'].map((i) => [i, !!document.getElementById(i)]),
  }));
  check(engine, 'no sideways scroll', !m.hscroll);
  check(engine, 'no page errors', errs.length === 0, errs.join(' | '));
  console.log(engine, JSON.stringify(m.ids));
  const st = () => page.evaluate(() => {
    const r = (id) => { const e = document.getElementById(id); if (!e) return null; const b = e.getBoundingClientRect(); return { x: b.x, y: b.y, w: b.width, h: b.height, vis: getComputedStyle(e).display !== 'none' && b.width > 0 }; };
    const tray = document.getElementById('swuTray');
    const hit = (id) => { const e = document.getElementById(id); if (!e) return false; const b = e.getBoundingClientRect();
      return [[b.left + 3, b.top + 3], [b.right - 3, b.bottom - 3]].every(([x, y]) => { const t = document.elementFromPoint(x, y); return t && (t === e || e.contains(t)); }); };
    return { hud: r('swuSidebar'), tray: r('swuTray'), trayOpen: tray.classList.contains('is-open'), trayParent: tray.parentNode.id || tray.parentNode.tagName,
      trayMode: document.documentElement.classList.contains('swu-tray-mode'), docked: document.documentElement.classList.contains('swu-docked'),
      badge: (() => { const b = document.getElementById('swuChatBadge'); return b && !b.hidden ? b.textContent : null; })(),
      log: r('swuLogPanel'), chat: r('swuChatMount'), btn: r('swuChatBtn'), sidebarW: getComputedStyle(document.documentElement).getPropertyValue('--swu-sidebar-w').trim(),
      trayHit: hit('swuTray'), hudHit: hit('swuSidebar'), hscroll: document.documentElement.scrollWidth > innerWidth + 1,
      pileClear: (() => { const h = r('swuSidebar'), g = r('theirHandSlot'), m = r('myHandSlot'), tp = r('theirPileRow'), mp = r('myPileRow');
        const hudOver = !document.documentElement.classList.contains('swu-tray-mode') || g.x + g.w <= h.x + 1 || g.y + g.h <= h.y;
        return hudOver && g.x >= tp.x + tp.w - 1 && m.x >= mp.x + mp.w - 1; })() };
  });
  let q = await st();
  check(engine, 'tray mode is the default', q.trayMode && !q.docked && q.trayParent === 'BODY');
  check(engine, 'the column is gone from the board (--swu-sidebar-w 0)', q.sidebarW === '0px', q.sidebarW);
  check(engine, 'tray is closed at load', !q.trayOpen && !q.tray.vis);
  check(engine, 'HUD is compact top-right (not a full-height column)', q.hud.h < 220 && q.hud.x + q.hud.w <= 1700 && q.hud.y < 20, JSON.stringify(q.hud));
  check(engine, "bands: each hand clears its piles, and the opponent's hand clears the HUD", q.pileClear);
  // ── SEAT BANDS ───────────────────────────────────────────────────────────────────────────────────────────────────
  const bands = () => page.evaluate(() => {
    const R = (el) => { if (!el) return null; const b = el.getBoundingClientRect(); return { x: b.x, y: b.y, w: b.width, h: b.height, r: b.right, b: b.bottom }; };
    const id = (i) => document.getElementById(i);
    const vis = (el) => !!el && getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().width > 0;
    const seat = (w) => {
      const pr = id(w + 'PileRow'), piles = [...pr.querySelectorAll(':scope > .swu-pile')].map(R).sort((a, c) => a.x - c.x);
      const labels = [...pr.querySelectorAll('.swu-pile-label')].filter(vis).length;
      const purge = pr.querySelectorAll(':scope > .swu-pile')[2], after = getComputedStyle(purge, '::after');
      const badge = [...pr.querySelectorAll(':scope > .swu-pile')].map((pl) => {
        const e = pl.querySelector('.counter-bubble') || [...pl.querySelectorAll('.swu-pile-count')].find(vis); const pb = pl.getBoundingClientRect();
        if (e) { const b = e.getBoundingClientRect(); return { kind: 'el', dx: (b.x + b.width / 2) - (pb.x + pb.width / 2), off: pb.bottom - b.bottom, w: b.width }; }
        const z = getComputedStyle(pl, '::before'); return { kind: 'zero', content: z.content, bottom: parseFloat(z.bottom), left: z.left, w: parseFloat(z.width) };
      });
      const who = id(w === 'my' ? 'swuMyWho' : 'swuTheirWho'), l1 = id(w === 'my' ? 'swuMyControlBand' : 'swuTheirControlBand');
      return { piles, labels, line: { w: after.width, bg: after.backgroundColor, content: after.content }, badge,
        who: R(who), name: who.querySelector('.swu-band-name').textContent, chip: !!who.querySelector('.swu-init-control'),
        ghost: vis(who.querySelector('.swu-band-noinit')), l1: R(l1), role: l1.querySelector('.swu-band-role').textContent,
        pipOn: l1.querySelectorAll('.swu-band-pipsrow i.on').length, pipAll: l1.querySelectorAll('.swu-band-pipsrow i').length,
        pipText: (l1.querySelector('.swu-band-pipsn') || {}).textContent, hand: R(id(w + 'HandSlot')) };
    };
    const arena = ['theirSpaceArenaSlot', 'mySpaceArenaSlot', 'theirGroundArenaSlot', 'myGroundArenaSlot'].map((i) => R(id(i)));
    const pass = id('swuPassControl'), btns = [...pass.querySelectorAll('.swu-init-pass-btn')].filter(vis).map((b) => ({ t: b.textContent.trim(), r: R(b) }));
    return { my: seat('my'), their: seat('their'), pass: R(pass), btns, arena, hud: R(id('swuSidebar')),
      lane: ['myLeaderSlot', 'myBaseSlot', 'theirLeaderSlot', 'theirBaseSlot'].map((i) => R(id(i))), vw: innerWidth, vh: innerHeight,
      ini: String(window.InitiativeCounterData || ''), viewer: String(window.SWU_VIEWER_SEAT) };
  });
  {
    const k = await bands();
    for (const w of ['my', 'their']) {
      const t = k[w], T = w + ': ';
      check(engine, T + 'piles read Purge, Discard, Deck left to right, in the band corner', t.piles.length === 3 && t.piles[0].x < t.piles[1].x && t.piles[1].x < t.piles[2].x && Math.abs(t.piles[0].x - 76) < 2, JSON.stringify(t.piles.map((p) => Math.round(p.x))));
      check(engine, T + 'the piles carry no labels', t.labels === 0, String(t.labels));
      check(engine, T + 'a solid white 2px line after Purge', t.line.w === '2px' && /rgb\(255, 255, 255\)/.test(t.line.bg) && t.line.content !== 'none', JSON.stringify(t.line));
      check(engine, T + 'every pile wears a count badge ON its card, centred, 4-8px off the bottom', t.badge.every((b) => b.kind === 'el' ? Math.abs(b.dx) < 2 && b.off >= 4 && b.off <= 8 : b.content === '"0"' && b.bottom >= 4 && b.bottom <= 8), JSON.stringify(t.badge));
      check(engine, T + 'name row sits between line 1 and the piles', w === 'my' ? (t.l1.b <= t.who.y + 1 && t.who.b <= t.piles[0].y + 1) : (t.piles[0].b <= t.who.y + 1 && t.who.b <= t.l1.y + 1), JSON.stringify([t.l1, t.who, t.piles[0]]));
      check(engine, T + 'role label', t.role === (w === 'my' ? 'You' : 'Opponent'), t.role);
      check(engine, T + 'name is shown', t.name.length > 0, t.name);
      check(engine, T + 'resource pips: ready count = lit pips, total = all pips', t.pipAll > 0 && t.pipOn <= t.pipAll && new RegExp('^' + t.pipOn + '/' + t.pipAll + ' Resources$', 'i').test(t.pipText), JSON.stringify([t.pipOn, t.pipAll, t.pipText]));
    }
    const holder = /^P(\d)/.exec(k.ini); const me = parseInt(k.viewer, 10) || 1;
    check(engine, 'initiative: the chip is beside the HOLDER\'s name, a ghost chip beside the other', holder && (k.my.chip === (+holder[1] === me)) && (k.their.chip === (+holder[1] !== me)) && k.my.ghost === !k.my.chip && k.their.ghost === !k.their.chip, JSON.stringify([k.ini, k.my.chip, k.their.chip, k.my.ghost, k.their.ghost]));
    check(engine, 'my band: line 1 above name above piles; mirrored for the opponent (piles top, name, line 1 against the arena)', k.my.l1.y < k.my.who.y && k.their.piles[0].y < k.their.who.y && k.their.who.y < k.their.l1.y);
    check(engine, 'arenas stand clear of both bands', k.arena.every((a) => a.y >= k.their.l1.b - 1 && a.b <= k.my.l1.y + 1), JSON.stringify([k.their.l1.b, k.my.l1.y, k.arena.map((a) => [Math.round(a.y), Math.round(a.b)])]));
    check(engine, 'Initiative + Pass sit RIGHT of my hand, beside it (not in the centre lane)', k.btns.length >= 1 && k.btns.every((b) => b.r.x >= k.my.hand.r - 1 && b.r.y >= k.my.hand.y - 30 && b.r.b <= k.vh), JSON.stringify(k.btns));
    check(engine, 'Initiative + Pass clear the leader/base lane', k.btns.every((b) => k.lane.every((l) => b.r.r <= l.x || b.r.x >= l.r || b.r.b <= l.y || b.r.y >= l.b)));
    check(engine, 'my hand clears the pass buttons and the piles', k.my.hand.x >= k.my.piles[2].r - 1 && k.my.hand.r <= k.pass.x + 1, JSON.stringify([k.my.hand, k.pass]));
    check(engine, 'the button reads "Initiative" — never Keep / Take', !k.btns.some((b) => /keep|take/i.test(b.t)) && (!k.btns.some((b) => /initiative/i.test(b.t)) ? true : k.btns.some((b) => /^initiative$/i.test(b.t))), JSON.stringify(k.btns.map((b) => b.t)));
    await page.screenshot({ path: join(OUT, `${engine}-bands.png`) });
  }
  const ptr = () => page.evaluate(() => ['my', 'their'].map((w) => { const p = document.getElementById(w + 'TurnPtr'), b = document.querySelector('#' + w + 'BaseHealth .swu-hb');
    const r = p.getBoundingClientRect(), br = b ? b.getBoundingClientRect() : null;
    return { on: p.classList.contains('is-on') && getComputedStyle(p).display !== 'none', color: p.style.getPropertyValue('--ptr-c').trim(), bar: b ? b.style.getPropertyValue('--hb-c').trim() : null,
      faces: br ? (w === 'my' ? r.bottom <= br.top + 1 && br.top - r.bottom < 12 : r.top >= br.bottom - 1 && r.top - br.bottom < 12) : false, inView: r.width > 0 && r.top >= 0 && r.bottom <= innerHeight }; }));
  let pt = await ptr();
  const turn = await page.evaluate(() => String(window.TurnPlayerData));
  check(engine, 'turn pointer: exactly one seat shows it (turn=' + turn + ')', pt.filter((x) => x.on).length === 1, JSON.stringify(pt));
  const act = pt.find((x) => x.on);
  check(engine, "turn pointer: in the active base's colour, on its centre-line side, in view", act && act.color && act.color === act.bar && act.faces && act.inView, JSON.stringify(act));
  const beforeIdx = pt.findIndex((x) => x.on);
  const flipped = await page.evaluate((t) => { window.TurnPlayerData = t === '1' ? '2' : '1'; return window.TurnPlayerData; }, turn);
  pt = await ptr();
  check(engine, 'turn pointer: moves to the other base when the turn passes', pt.filter((x) => x.on).length === 1 && pt.findIndex((x) => x.on) !== beforeIdx, JSON.stringify(pt.map((x) => x.on)) + ' flipped=' + flipped);
  await page.screenshot({ path: join(OUT, `${engine}-pointer.png`) });
  await page.evaluate((t) => { window.TurnPlayerData = t; }, turn);
  await page.evaluate(() => { const d = document.createElement('div'); d.className = 'swu-log-entry swu-log-CHAT chatMsg chatMsg-p2'; d.setAttribute('data-ts', String(Date.now() / 1000)); d.innerHTML = '<span>Opp</span><span>gl hf</span>'; document.getElementById('swuLogPanel').appendChild(d);
    const l = document.createElement('div'); l.className = 'swu-log-entry swu-log-PLAY'; l.textContent = 'P2 played System Shock'; document.getElementById('swuLogPanel').appendChild(l); });
  await page.waitForTimeout(200);
  q = await st();
  check(engine, 'unread badge counts a chat row, not a log row', q.badge === '1', String(q.badge));
  await page.click('#swuChatBtn');
  await page.waitForTimeout(400);
  q = await st();
  check(engine, 'chat button opens the tray', q.trayOpen && q.tray.vis);
  check(engine, 'opening clears the badge', q.badge === null);
  check(engine, 'tray is on screen, right of the board, below the HUD', q.tray.x + q.tray.w <= 1700 && q.tray.y >= q.hud.y + q.hud.h && q.tray.y + q.tray.h <= 1000, JSON.stringify(q.tray));
  check(engine, 'tray is wholly hit-testable (nothing paints over it)', q.trayHit);
  check(engine, 'log panel + composer slot visible in the tray', q.log.vis && q.log.h > 60 && q.chat.vis, JSON.stringify([q.log, q.chat]));
  await page.screenshot({ path: join(OUT, `${engine}-tray-open.png`) });
  await page.click('#swuTrayTabs [data-filter="chat"]');
  const vis = await page.evaluate(() => [...document.querySelectorAll('#swuLogPanel > .swu-log-entry')].map((e) => [e.className.includes('swu-log-CHAT'), getComputedStyle(e).display !== 'none']));
  check(engine, 'Chat filter hides log rows and shows chat rows', vis.every(([c, v]) => c === v) && vis.some(([c]) => c) && vis.some(([c]) => !c), JSON.stringify(vis));
  await page.click('#swuTrayTabs [data-filter="all"]');
  await page.keyboard.press('Escape');
  await page.waitForTimeout(200);
  check(engine, 'Escape closes the tray', !(await st()).trayOpen);
  await page.click('#swuChatBtn'); await page.waitForTimeout(250);
  await page.click('#swuTrayDock'); await page.waitForTimeout(500);
  q = await st();
  check(engine, 'Dock puts the column back (tray inside the sidebar, board gives up the width)', q.docked && !q.trayMode && q.trayParent === 'swuSidebar' && q.sidebarW !== '0px' && q.hud.h > 600, JSON.stringify([q.docked, q.trayParent, q.sidebarW, q.hud.h]));
  check(engine, 'docked: log + composer are visible in the column', q.log.vis && q.log.h > 100 && q.chat.vis);
  check(engine, 'docked: the HUD no longer floats (flush right, full height)', q.hud.x + q.hud.w >= 1699 && q.hud.y <= 1, JSON.stringify(q.hud));
  await page.screenshot({ path: join(OUT, `${engine}-docked.png`) });
  await page.reload({ waitUntil: 'load' }); await page.waitForTimeout(2500);
  q = await st();
  check(engine, 'the dock choice is remembered across a reload (no flash: set before paint)', q.docked && q.trayParent === 'swuSidebar');
  await page.click('#swuTrayDock'); await page.waitForTimeout(400);
  q = await st();
  check(engine, 'Undock returns to the tray', q.trayMode && !q.docked && q.trayParent === 'BODY' && !q.trayOpen);
  check(engine, 'no sideways scroll after all of it', !q.hscroll);
  // Plan / Blast reserve their slot in a game that has them (class set from SWU_PASS_ROWS > 2): lighting them must not move anything.
  {
    const rects = () => page.evaluate(() => ['swuTakeInitBtn', 'swuPassBtn', 'swuBlastBtn', 'swuPlanBtn'].map((i) => { const e = document.getElementById(i), b = e.getBoundingClientRect(), cs = getComputedStyle(e);
      return [Math.round(b.x), Math.round(b.y), Math.round(b.width), Math.round(b.height), cs.visibility, cs.display]; }));
    await page.evaluate(() => { document.getElementById('swuPassControl').classList.add('has-counters'); ['swuBlastBtn', 'swuPlanBtn'].forEach((i) => { document.getElementById(i).hidden = true; }); });
    const hid = await rects();
    await page.evaluate(() => ['swuBlastBtn', 'swuPlanBtn'].forEach((i) => { document.getElementById(i).hidden = false; }));
    const lit = await rects();
    await page.evaluate(() => { document.getElementById('swuPassControl').classList.remove('has-counters'); ['swuBlastBtn', 'swuPlanBtn'].forEach((i) => { document.getElementById(i).hidden = true; }); });
    check(engine, 'Plan/Blast: contextual — hidden keeps a RESERVED slot (visibility:hidden, same box), and lighting them moves nothing', hid[2][4] === 'hidden' && hid[3][4] === 'hidden' && hid[2][5] !== 'none' && JSON.stringify(hid.map((r) => r.slice(0, 4))) === JSON.stringify(lit.map((r) => r.slice(0, 4))) && lit[2][4] === 'visible', JSON.stringify([hid, lit]));
  }
  // SHORT-VIEWPORT LAYOUT — each size is a FRESH LOAD, never a resize of the 1700x1000 page: card sizes and inline image
  // boxes are written at render time, so a live resize shows stale 125px cards inside an 80px layout (a harness artifact
  // that once read as "clipping"). A real window is loaded at its size.
  for (const [w, h] of [[1280, 720], [1366, 768], [1536, 738], [1700, 1000]]) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h } });
    const pg = await ctx.newPage(); const pe = []; pg.on('pageerror', (e) => pe.push(String(e)));
    await pg.goto(url, { waitUntil: 'load' }); await pg.waitForTimeout(3500);
    const L = await pg.evaluate(() => {
      const R = (e) => { if (!e) return null; const b = e.getBoundingClientRect(); return { l: b.left, t: b.top, r: b.right, b: b.bottom }; };
      const q = (s) => document.querySelector(s), qa = (s) => [...document.querySelectorAll(s)];
      const inside = (a, v, tol = 1.5) => a && a.l >= -tol && a.t >= -tol && a.r <= v.w + tol && a.b <= v.h + tol;
      const v = { w: innerWidth, h: innerHeight };
      const out = { hscroll: document.documentElement.scrollWidth > innerWidth + 1, vscroll: document.documentElement.scrollHeight > innerHeight + 1 };
      const seats = [['my', '.swu-band-who.is-bottom', '.swu-control-band.is-bottom', 1], ['their', '.swu-band-who.is-top', '.swu-control-band.is-top', -1]];
      out.seats = seats.map(([k, whoSel, bandSel, dir]) => {
        const piles = qa('#' + k + 'PileRow .swu-pile').map(R), imgs = qa('#' + k + 'PileRow .swu-pile img').map(R);
        const who = R(q(whoSel)), band = R(q(bandSel)), res = R(q('#' + k + 'ResourcesSlot'));
        const pileTop = Math.min(...piles.map((p) => p.t)), pileBot = Math.max(...piles.map((p) => p.b));
        return { k, pilesInView: piles.every((p) => inside(p, v)), imgsInPile: imgs.every((im) => piles.some((p) => im.l >= p.l - 2 && im.r <= p.r + 2 && im.t >= p.t - 2 && im.b <= p.b + 2)),
          // the name/chip line sits BETWEEN the piles and the resources line, never on either
          whoClearOfPiles: dir > 0 ? who.b <= pileTop + 1 : who.t >= pileBot - 1, whoInView: inside(who, v),
          bandClearOfWho: band ? (dir > 0 ? band.b <= who.t + 1 : band.t >= who.b - 1) : true,
          // pile SIZE: frame and card art widths (the trio is a smaller strip than the hand, ~0.8x of --swu-cardsize)
          frame: piles.map((p) => p.r - p.l), art: imgs.map((im) => im.r - im.l) };
      });
      const hc = q('#myHandSlot img'); out.handW = hc ? hc.getBoundingClientRect().width : 0;
      out.hand = inside(R(q('#myHandSlot')), v); out.btns = ['swuTakeInitBtn', 'swuPassBtn'].every((i) => inside(R(document.getElementById(i)), v));
      // Arena rows: either wholly visible or the slot scrolls INTENTIONALLY (overflow auto/scroll), never clipped by overflow:hidden.
      out.arenas = qa('[id$="ArenaSlot"]').map((e) => { const cs = getComputedStyle(e); return { id: e.id, over: e.scrollHeight > e.clientHeight + 1, ok: !(e.scrollHeight > e.clientHeight + 1) || /auto|scroll/.test(cs.overflowY), oy: cs.overflowY }; });
      out.cs = getComputedStyle(document.documentElement).getPropertyValue('--swu-cardsize');
      return out;
    });
    const tag = `${w}x${h}`;
    check(engine, `${tag}: fresh load, no sideways/vertical page scroll`, !L.hscroll && !L.vscroll, JSON.stringify([L.hscroll, L.vscroll]));
    for (const s of L.seats) {
      check(engine, `${tag}: ${s.k} piles inside the viewport and each pile card inside its frame`, s.pilesInView && s.imgsInPile, JSON.stringify(s));
      check(engine, `${tag}: ${s.k} name/initiative line clear of the piles, resources line clear of the name`, s.whoClearOfPiles && s.whoInView && s.bandClearOfWho, JSON.stringify(s));
      // The pile trio is SMALLER than a hand card: frame = max(56, 0.8 x --swu-cardsize) + the 2px border, every card's art fills its frame
      // (not left at hand size inside a smaller box), all three piles the same size.
      const csN = parseFloat(L.cs), want = Math.max(56, csN * 0.8) + 2;
      check(engine, `${tag}: ${s.k} piles are ~0.8x a card (frame ${want.toFixed(0)}px), all three equal, and smaller than a hand card`,
        s.frame.every((f) => Math.abs(f - want) <= 3) && s.frame.every((f) => Math.abs(f - s.frame[0]) < 1) && (!L.handW || s.frame[0] <= L.handW * 0.9), JSON.stringify([s.frame, L.cs, L.handW]));
      check(engine, `${tag}: ${s.k} every pile card's art is pile-sized (not left at hand size inside the smaller frame)`, s.art.length > 0 && s.art.every((a) => Math.abs(a - s.frame[0]) <= 3), JSON.stringify([s.art, s.frame]));
    }
    check(engine, `${tag}: hand + Initiative/Pass inside the viewport`, L.hand && L.btns, JSON.stringify([L.hand, L.btns]));
    check(engine, `${tag}: any arena taller than its slot scrolls on purpose (overflow auto), never hidden`, L.arenas.every((a) => a.ok), JSON.stringify(L.arenas.filter((a) => !a.ok)));
    check(engine, `${tag}: no page errors`, pe.length === 0, pe.join(' | '));
    await pg.screenshot({ path: join(OUT, `${engine}-fresh-${w}x${h}.png`) });
    if (w === 1280) await pg.screenshot({ path: join(OUT, `${engine}-1280.png`) });
    await ctx.close();
  }
  await page.setViewportSize({ width: 760, height: 720 }); await page.waitForTimeout(500);
  q = await st();
  check(engine, '<=800px: untouched floating-chat mode (HUD hidden, tray inside the hidden sidebar)', q.trayParent === 'swuSidebar' && !q.hud.vis, JSON.stringify([q.trayParent, q.hud]));
  check(engine, "<=800px: the tray's own contents don't leak onto the page", !q.log.vis || q.hud.vis === false);
  await page.waitForTimeout(2500);   // the board polls: the initiative token goes back to its old home once the bands are off
  const narrow = await page.evaluate(() => ({ furniture: ['swuMyWho', 'swuTheirWho'].concat([...document.querySelectorAll('.swu-band-role')].map((e, i) => e)).filter(Boolean).map((x) => (typeof x === 'string' ? document.getElementById(x) : x)).every((e) => getComputedStyle(e).display === 'none'),
    meters: [...document.querySelectorAll('.swu-band-meters')].every((e) => getComputedStyle(e).display === 'none'),
    home: (document.getElementById('swuInitControl').parentNode || {}).id, label: (document.querySelector('#swuTakeInitBtn span') || {}).textContent, takeHidden: document.getElementById('swuTakeInitBtn').hidden,
    pile: getComputedStyle(document.querySelector('#myPileRow .swu-pile-label')).display, passLeft: Math.round(document.getElementById('swuPassControl').getBoundingClientRect().left) }));
  check(engine, '<=800px: band furniture hidden, token back in the control cluster, old labels and piles untouched', narrow.furniture && narrow.meters && /^swu(My|Their)ControlBand$/.test(narrow.home) && narrow.pile !== 'none' && (narrow.takeHidden || /Keep|Take/.test(narrow.label)) && narrow.passLeft > 200, JSON.stringify(narrow));
  await browser.close();
}
console.log(bad ? `${bad} FAILED` : 'all ok', '->', OUT);
finish(total - bad, bad);
