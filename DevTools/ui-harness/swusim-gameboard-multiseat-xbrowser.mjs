// Stage 3 gameboard redesign (DESKTOP multiplayer TABLE: Twin Suns 3P / 4P, Team Suns 2v2) — checks GameLayoutMobile.php's .swu-t2 table in
// chromium + firefox + webkit. EVERY size is a FRESH page load (resizing a live page leaves the engine's card <img>s at stale pixel sizes).
//   node swusim-gameboard-multiseat-xbrowser.mjs [OUT_DIR]     (ONLY=chromium,webkit to run a subset; SIZES=1700x1000 to narrow)
import { chromium, firefox, webkit } from 'playwright';
import { mkdirSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join, resolve } from 'node:path';
import { finish } from './lib/result.mjs';
const here = dirname(fileURLToPath(import.meta.url));
const BASE = process.env.BASE_URL || 'http://localhost:3400/TCGEngine/';
const OUT = process.argv[2] || '/tmp/s3/multiseat';
const ONLY = (process.env.ONLY || '').split(',').map((s) => s.trim()).filter(Boolean);
mkdirSync(OUT, { recursive: true });
const VIS = (f) => readFileSync(resolve(here, '../../SWUSim/Tests/Visual/' + f), 'utf8');
// The seats get decks / discards / purges so every pile has art to draw (same zone set the phone harness uses).
const ZONES = `WithP1Hand: [SOR_031 SOR_034 SOR_037 SOR_040 SOR_043]\nWithP1Discard: [SOR_049 SOR_052]\nWithP1Purged: [SOR_095]\nWithP1Deck: [SOR_067 SOR_070 SOR_073 SOR_076 SOR_079 SOR_082 SOR_085 SOR_088]
WithP2Hand: [SHD_027 SHD_030 SHD_033 SHD_036]\nWithP2Discard: [SHD_045 SHD_048 SHD_051]\nWithP2Purged: [SOR_095 SOR_049]\nWithP2Deck: [SHD_063 SHD_066 SHD_069 SHD_072 SHD_075 SHD_078]
WithP3Hand: [SOR_031 SOR_034 SOR_037 SOR_040 SOR_043 SOR_046 SOR_049]\nWithP3Discard: [SOR_052]\nWithP3Deck: [SOR_067 SOR_070 SOR_073 SOR_076 SOR_079 SOR_082 SOR_085 SOR_088 SOR_091 SOR_094 SOR_097]`;
const ZONES4 = ZONES + `\nWithP4Hand: [JTL_032 JTL_035 JTL_038]\nWithP4Discard: [JTL_041 JTL_044]\nWithP4Deck: [JTL_068 JTL_071 JTL_074 JTL_077 JTL_080]`;
const addZones = (t, z) => t.replace(/^(WithP1Resources:.*)$/m, `$1\n${z}`);
const FX3 = addZones(VIS('TwinSuns_3P_FullArenas.md'), ZONES);
const FX4 = addZones(VIS('TwinSuns_4P_FullArenas.md'), ZONES4);
const FX2V2 = addZones(VIS('TeamSuns_4P_BoardMatchesTwinSuns.md'), ZONES4);
async function seed(schema) {
  const r = await fetch(BASE + 'SWUSim/TestSchemaSetup.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ schema }).toString() });
  const j = await r.json(); if (j.error) throw new Error(j.error); return String(j.gameName);
}
const urlFor = (g) => `${BASE}NextTurn.php?folderPath=SWUSim&gameName=${g}&playerID=1&authKey=testschema`;
let bad = 0;
let total = 0;
const check = (tag, name, cond, extra = '') => { total++; if (!cond) bad++; console.log(`${cond ? 'ok  ' : 'FAIL'} ${tag} ${name} ${cond ? '' : extra}`); };
const ALL_SIZES = [[1700, 1000], [1366, 768], [1280, 720]];
const WANT = (process.env.SIZES || '').split(',').map((x) => x.trim()).filter(Boolean);
const SIZES = WANT.length ? ALL_SIZES.filter(([w, h]) => WANT.includes(`${w}x${h}`)) : ALL_SIZES;
const games = { fx3: await seed(FX3), fx4: await seed(FX4), fx2v2: await seed(FX2V2) };
console.log('games', JSON.stringify(games));

async function open(driver, engine, w, h, url) {
  const browser = await driver.launch();
  const page = await (await browser.newContext({ viewport: { width: w, height: h } })).newPage();
  const errs = []; page.on('pageerror', (e) => errs.push(String(e)));
  await page.goto(url, { waitUntil: 'load' });
  await page.waitForTimeout(engine === 'firefox' ? 6500 : 3500);   // headless firefox is slow to render (~4Hz)
  return { browser, page, errs };
}

// Everything the checks read, in one evaluate.
const MEASURE = () => {
  const R = (el) => { if (!el) return null; const b = el.getBoundingClientRect(); return { x: b.x, y: b.y, w: b.width, h: b.height, r: b.right, b: b.bottom }; };
  const id = (i) => document.getElementById(i);
  const vis = (el) => !!el && getComputedStyle(el).display !== 'none' && getComputedStyle(el).visibility !== 'hidden' && el.getBoundingClientRect().width > 0;
  const root = id('swuMobileRoot');
  const sb = id('swuSidebar'), tray = id('swuTray');
  const pileRows = [...document.querySelectorAll('.swu-t2-piles')].map((row) => {
    const piles = [...row.querySelectorAll(':scope > .swu-m-pile')];
    const rects = piles.map((p) => R(p));
    const third = piles[2];
    const aft = third ? getComputedStyle(third, '::after') : null;
    const bef = third ? getComputedStyle(third, '::before') : null;
    const img3 = third ? third.querySelector('img:not(.counter-image-icon)') : null;
    const label = piles.map((p) => { const l = p.querySelector('.swu-m-pile-label'); return !l || getComputedStyle(l).display === 'none'; });
    const layers = [...row.querySelectorAll('.tcg-single-zone-stack > span[aria-hidden="true"]')].filter((e) => getComputedStyle(e).display !== 'none').length;
    const pads = [...row.querySelectorAll('.tcg-single-zone-stack')].map((e) => getComputedStyle(e).paddingRight);
    return { n: piles.length, x: rects.map((r) => r && r.x), unlabelled: label.every(Boolean), layers, pads,
      line: aft ? { w: aft.width, bg: aft.backgroundColor, content: aft.content } : null,
      glow: third ? getComputedStyle(third).boxShadow : '', hasImg: !!img3, dim: img3 ? getComputedStyle(img3).filter : '',
      mist: bef ? bef.backgroundImage : '', seat: row.closest('[data-seat]') ? row.closest('[data-seat]').getAttribute('data-seat') : (row.closest('#swuMyControlBand') ? 'me' : '') };
  });
  const rim = (sel) => [...document.querySelectorAll(sel)].map((e) => getComputedStyle(e).boxShadow);
  const handRows = [...document.querySelectorAll('#swuTableRight .swu-tbl-hand')].map((row) => {
    const h = row.querySelector('[id$="Hand"]');
    const kids = h ? [...h.children] : [];
    const seat = row.getAttribute('data-seat'), cnt = document.getElementById('swuTblHand' + seat);
    return { mate: row.classList.contains('is-mate'), rowDisp: getComputedStyle(row).display, barCount: cnt ? cnt.textContent.trim() : null, kids: kids.length, shown: kids.filter((k) => getComputedStyle(k).display !== 'none').length, n: h ? h.getAttribute('data-n') : null,
      after: h ? getComputedStyle(h, '::after').content : '' };
  });
  const sec = document.querySelector('#swuTableLeft > [data-trow="hand"]');
  const pc = id('swuPassControl');
  const handCards = sec ? [...sec.querySelectorAll('[id="myHandSlot"] [data-mzid], #myHandSlot img')].map((e) => R(e)).filter((r) => r && r.w > 0) : [];
  const foot = (col) => { const f = document.querySelector('#' + col + ' > .swu-m-footer-stack'); return R(f); };
  const handRow = {
    sec: R(sec), secPos: sec ? getComputedStyle(sec).position : '', pc: R(pc), pcPos: pc ? getComputedStyle(pc).position : '',
    cards: handCards.length, cardsMinX: handCards.length ? Math.min(...handCards.map((r) => r.x)) : null, cardsMaxR: handCards.length ? Math.max(...handCards.map((r) => r.r)) : null,
    cardsMaxB: handCards.length ? Math.max(...handCards.map((r) => r.b)) : null, cardsMinY: handCards.length ? Math.min(...handCards.map((r) => r.y)) : null,
    take: R(id('swuMobileTakeInit')), pass: R(id('swuPassBtn')), blast: R(id('swuBlastBtn')), plan: R(id('swuPlanBtn')),
    rootB: R(root).b, colsB: [...document.querySelectorAll('.swu-tcol')].map((e) => e.getBoundingClientRect().bottom),
    arenasB: [...document.querySelectorAll('#swuMobileRoot .swu-tcol .swu-m-arena-row')].map((e) => e.getBoundingClientRect().bottom),
    footL: foot('swuTableLeft'), footR: foot('swuTableRight'),
    trows: ['band', 'arena-top', 'centers', 'arena-bot', 'footer'].map((k) => { const l = document.querySelector('#swuTableLeft [data-trow="' + k + '"]'), r = document.querySelector('#swuTableRight [data-trow="' + k + '"]'); return { k, l: l ? R(l) : null, r: r ? R(r) : null }; }),
    hit: sec ? (() => { const b = sec.getBoundingClientRect(); const e = document.elementFromPoint(b.left + 10, b.top + 10); return !!e && (sec.contains(e) || e === sec); })() : false,
  };
  // The seat bands (one line per board): [ROLE over NAME][initiative chip] ·· [hand][piles] ·· [Resources / Credits pips] (+ the 3P cluster at the far end of YOUR band)
  const bands = [...document.querySelectorAll('#swuMyControlBand, #swuTheirControlBand, #swuTableRight .swu-tbar')].map((bd) => {
    const nm = bd.querySelector('.swu-tbl-name'), ch = bd.querySelector('.swu-init-control'), hp = bd.querySelector('.swu-m-hand-pile'), pl = bd.querySelector('.swu-t2-piles'), mt = bd.querySelector('.swu-band-meters');
    const hex = ch && ch.querySelector('.swu-init-hex');
    return {
      id: bd.id || 'bar', seat: bd.getAttribute('data-seat'), r: R(bd),
      nm: nm ? { r: R(nm), role: nm.getAttribute('data-role'), shown: getComputedStyle(nm, '::before').content, txt: nm.textContent.trim(), disp: getComputedStyle(nm).display } : null,
      chip: ch ? { r: R(ch), hexH: hex ? R(hex).h : 0, bg: hex ? getComputedStyle(hex).backgroundColor : '' } : null,
      hand: hp && hp.getBoundingClientRect().width > 0 ? R(hp) : null, piles: R(pl),
      meters: mt ? { r: R(mt), txt: mt.textContent.replace(/\s+/g, ' ').trim(), pips: mt.querySelectorAll('.swu-band-pipsrow i').length } : null,
      cluster: bd.querySelector('#swuPassControl') && getComputedStyle(bd.querySelector('#swuPassControl')).position !== 'fixed' ? R(bd.querySelector('#swuPassControl')) : null,
      kids: [...bd.children].filter((c) => c.getBoundingClientRect().width > 0 && getComputedStyle(c).position !== 'fixed' && getComputedStyle(c).display !== 'none').map((c) => R(c)),
    };
  });
  const goldTok = (() => { const e = document.createElement('i'); e.style.background = 'var(--swu-gold, #c8971e)'; root.appendChild(e); const c = getComputedStyle(e).backgroundColor; e.remove(); return c; })();
  const ctrl = [...document.querySelectorAll('#swuInitControl')];
  return {
    bands, goldTok,
    cls: root.className, w: innerWidth, h: innerHeight,
    hscroll: document.documentElement.scrollWidth > innerWidth + 1,
    sbw: getComputedStyle(document.documentElement).getPropertyValue('--swu-sidebar-w').trim(),
    sb: R(sb), sbPos: sb && getComputedStyle(sb).position, chat: R(id('swuChatBtn')), round: vis(id('swuRoundNumber')), undo: vis(id('swuUndoBtn')), gear: vis(id('swuGearBtn')),
    trayParent: tray && tray.parentNode.id, trayOpen: tray && tray.classList.contains('is-open'), trayVis: vis(tray),
    logInTray: !!(id('swuLogPanel') && tray && tray.contains(id('swuLogPanel'))), chatInTray: !!(id('swuChatMount') && tray && tray.contains(id('swuChatMount'))),
    rows: (() => { const rs = [...document.querySelectorAll('.swu-tcol [data-trow]')].map((e) => e.getBoundingClientRect()).filter((b) => b.width > 0); return rs.length ? { maxR: Math.max(...rs.map((b) => b.right)), minT: Math.min(...rs.map((b) => b.top)) } : null; })(),
    handRow, pileRows, handRows, rimMine: rim('#swuMobileRoot .swu-tcol > .swu-m-arena-row.is-mine'), rimTheirs: rim('#swuMobileRoot .swu-tcol > .swu-m-arena-row.is-theirs'),
    initCount: ctrl.length, initBand: ctrl[0] && ctrl[0].parentNode ? (ctrl[0].parentNode.id || ctrl[0].parentNode.className) : '',
    takeLabel: [...document.querySelectorAll('.swu-take-init span')].map((s) => s.textContent.trim()),
    passRect: R(id('swuPassBtn')), takeRect: R(id('swuMobileTakeInit')),
    blast: (() => { const b = id('swuBlastBtn'); return b ? { hidden: b.hidden, disp: getComputedStyle(b).display, visb: getComputedStyle(b).visibility, r: R(b) } : null; })(),
    plan: (() => { const b = id('swuPlanBtn'); return b ? { hidden: b.hidden, disp: getComputedStyle(b).display, visb: getComputedStyle(b).visibility, r: R(b) } : null; })(),
  };
};

for (const [engine, driver] of Object.entries({ chromium, firefox, webkit })) {
  if (ONLY.length && !ONLY.includes(engine)) continue;
  for (const [w, h] of SIZES) {
    for (const [key, label] of [['fx4', '4P'], ['fx3', '3P'], ['fx2v2', '2v2']]) {
      const tag = `${engine} ${w}x${h} ${label}`;
      const { browser, page, errs } = await open(driver, engine, w, h, urlFor(games[key]));
      await page.screenshot({ path: join(OUT, `${engine}-${w}x${h}-${label}.png`) });
      const m = await page.evaluate(MEASURE);
      check(tag, 'no page errors', errs.length === 0, errs.join(' | '));
      check(tag, 'no sideways scroll', !m.hscroll);
      check(tag, 'the redesigned table: .swu-t2 on the root', /\bswu-t2\b/.test(m.cls), m.cls);
      // ── HUD bar + tray (no log/chat column) ────────────────────────────────────────────────────────────────
      check(tag, 'HUD is a top BAR across the whole width', m.sb && m.sbPos === 'fixed' && m.sb.y <= 1 && m.sb.w >= m.w - 2 && m.sb.h >= 30 && m.sb.h <= 60, JSON.stringify(m.sb));
      check(tag, 'HUD carries Round, Undo, settings and the chat button', m.round && m.undo && m.gear && m.chat && m.chat.w > 0);
      check(tag, 'the column is gone (--swu-sidebar-w 0)', m.sbw === '0px', m.sbw);
      check(tag, 'log + chat live in the tray, closed at load', m.logInTray && m.chatInTray && m.trayParent === 'swuMobileRoot' && !m.trayOpen && !m.trayVis, JSON.stringify([m.trayParent, m.trayOpen, m.trayVis]));
      check(tag, 'the boards take the whole width (the rows reach the right edge)', m.rows && m.rows.maxR >= m.w - 2 && m.rows.maxR <= m.w + 1, JSON.stringify(m.rows));
      check(tag, 'the boards start under the HUD bar', m.rows && m.sb && m.rows.minT >= m.sb.b - 1, JSON.stringify([m.rows, m.sb && m.sb.b]));
      // ── piles ───────────────────────────────────────────────────────────────────────────────────────────────
      check(tag, 'every seat has a pile row of three', m.pileRows.length === (label === '3P' ? 3 : 4) && m.pileRows.every((p) => p.n === 3), JSON.stringify(m.pileRows.map((p) => p.n)));
      check(tag, 'piles read Purge | Discard | Deck left to right', m.pileRows.every((p) => p.x[2] < p.x[1] && p.x[1] < p.x[0]), JSON.stringify(m.pileRows.map((p) => p.x)));
      check(tag, 'piles carry no labels', m.pileRows.every((p) => p.unlabelled));
      check(tag, 'a solid WHITE 2px line after Purge', m.pileRows.every((p) => p.line && p.line.w === '2px' && /255, 255, 255/.test(p.line.bg) && p.line.content !== 'none'), JSON.stringify(m.pileRows.map((p) => p.line)));
      check(tag, 'the Deck is flat: no stack layers, no stack padding', m.pileRows.every((p) => p.layers === 0 && p.pads.every((x) => x === '0px')), JSON.stringify(m.pileRows.map((p) => [p.layers, p.pads])));
      check(tag, 'Purge glows (subtle)', m.pileRows.every((p) => p.glow && p.glow !== 'none'), JSON.stringify(m.pileRows.map((p) => p.glow)));
      const occ = m.pileRows.filter((p) => p.hasImg);
      check(tag, 'an occupied Purge is dimmed behind the Hidden-status mist', occ.length > 0 && occ.every((p) => /brightness\(0\.55\)/.test(p.dim) && /smoke-overlay/.test(p.mist)), JSON.stringify(occ.map((p) => [p.dim, p.mist])));
      // ── the SEAT BAND: one line per board, [ROLE over NAME][chip] ·· [hand][piles] ·· [Resources / Credits pips] ──────────────────────
      const bs = m.bands, nBands = label === '3P' ? 3 : 4;
      const roleOf = (b) => (b.nm ? b.nm.role : '');
      check(tag, `every board has its band (${nBands})`, bs.length === nBands, String(bs.length));
      check(tag, 'every band is inside the viewport and none is wider than the screen', bs.every((b) => b.r.x >= -1 && b.r.r <= m.w + 1 && b.r.y >= 0 && b.r.b <= m.h + 1), JSON.stringify(bs.map((b) => b.r)));
      check(tag, 'nothing in a band spills out of it (every child sits inside the band)', bs.every((b) => b.kids.every((k) => k.x >= b.r.x - 1 && k.r <= b.r.r + 1 && k.y >= b.r.y - 1 && k.b <= b.r.b + 1)), JSON.stringify(bs.map((b) => [b.r, b.kids])));
      check(tag, 'every band names its board: a ROLE over the NAME (the role is the small-caps line above the name)', bs.every((b) => b.nm && b.nm.txt.length > 0 && b.nm.disp === 'block' && b.nm.role && (b.nm.shown === `"${b.nm.role}"` || b.nm.shown === 'attr(data-role)') && b.nm.r.h >= 26), JSON.stringify(bs.map((b) => b.nm)));   // Firefox reports the ::before content unresolved ("attr(data-role)"); the block being two lines tall (>= 26px) proves it rendered
      check(tag, 'roles: exactly one You (your own band), Teammate only in 2v2, everyone else Opponent', bs.filter((b) => roleOf(b) === 'You').length === 1 && bs.find((b) => b.id === 'swuMyControlBand') && roleOf(bs.find((b) => b.id === 'swuMyControlBand')) === 'You'
        && bs.filter((b) => roleOf(b) === 'Teammate').length === (label === '2v2' ? 1 : 0) && bs.every((b) => ['You', 'Teammate', 'Opponent'].includes(roleOf(b))), JSON.stringify(bs.map((b) => [b.seat, roleOf(b)])));
      check(tag, 'left to right: the name, then the hand, then the piles, then the meters', bs.every((b) => b.piles.x >= b.nm.r.r - 1 && (!b.hand || (b.hand.x >= b.nm.r.r - 1 && b.hand.r <= b.piles.x + 1)) && b.meters && b.meters.r.x >= b.piles.r - 1), JSON.stringify(bs.map((b) => [b.nm.r, b.hand, b.piles, b.meters && b.meters.r])));
      check(tag, 'the meters read "N/N Resources" with one pip per resource', bs.every((b) => b.meters && /^\d+\/\d+ Resources/.test(b.meters.txt) && b.meters.pips >= +b.meters.txt.split('/')[1].split(' ')[0]), JSON.stringify(bs.map((b) => b.meters)));
      const chipBand = bs.find((b) => b.chip);
      check(tag, 'the initiative chip is the band\'s gold chip beside the NAME, on the holder\'s band only', bs.filter((b) => b.chip).length === 1 && chipBand && chipBand.chip.hexH === 22 && chipBand.chip.bg === m.goldTok && chipBand.chip.r.x >= chipBand.nm.r.r - 1 && chipBand.chip.r.r <= chipBand.piles.x + 1, JSON.stringify(chipBand && [chipBand.chip, chipBand.nm.r]));
      if (label === '3P') {
        const mine = bs.find((b) => b.id === 'swuMyControlBand');
        check(tag, '3P: the actions stay in YOUR band, at its far end, after the meters', mine && mine.cluster && mine.meters && mine.cluster.x >= mine.meters.r.r - 1 && mine.cluster.r <= mine.r.r + 1, JSON.stringify(mine && [mine.cluster, mine.meters && mine.meters.r, mine.r]));
      }
      // ── initiative + counters ───────────────────────────────────────────────────────────────────────────────
      check(tag, 'ONE initiative chip on the table (holder-only)', m.initCount === 1, String(m.initCount));
      check(tag, 'the button says "Initiative", never Take / Keep', m.takeLabel.length > 0 && m.takeLabel.every((t) => t === 'Initiative'), JSON.stringify(m.takeLabel));
      // ── Plan / Blast: contextual, slot reserved ────────────────────────────────────────────────────────────
      const hidden = await page.evaluate(() => {
        const rr = (i) => { const e = document.getElementById(i); if (!e) return null; const b = e.getBoundingClientRect(); return { x: Math.round(b.x), y: Math.round(b.y), w: Math.round(b.width), h: Math.round(b.height) }; };
        const before = { take: rr('swuMobileTakeInit'), pass: rr('swuPassBtn'), blast: rr('swuBlastBtn'), plan: rr('swuPlanBtn') };
        const b = document.getElementById('swuBlastBtn'), p = document.getElementById('swuPlanBtn');
        const was = [b.hidden, p.hidden]; b.hidden = true; p.hidden = true;
        const after = { take: rr('swuMobileTakeInit'), pass: rr('swuPassBtn'), blast: rr('swuBlastBtn'), plan: rr('swuPlanBtn'),
          visB: getComputedStyle(b).visibility, visP: getComputedStyle(p).visibility, ptr: getComputedStyle(b).pointerEvents };
        b.hidden = was[0]; p.hidden = was[1];
        return { before, after };
      });
      const same = (a, b) => a && b && a.x === b.x && a.y === b.y && a.w === b.w && a.h === b.h;
      check(tag, 'hiding Plan / Blast keeps their slot: nothing shifts', same(hidden.before.pass, hidden.after.pass) && same(hidden.before.take, hidden.after.take) && same(hidden.before.blast, hidden.after.blast) && same(hidden.before.plan, hidden.after.plan), JSON.stringify(hidden));
      check(tag, 'a hidden Plan / Blast is invisible and inert', hidden.after.visB === 'hidden' && hidden.after.visP === 'hidden' && hidden.after.ptr === 'none' && hidden.after.blast.w > 0, JSON.stringify(hidden.after));
      // ── YOUR hand + actions: their OWN full-width bottom row (4P / 2v2; the 3-player table already has one) ─────────────────
      const hr = m.handRow, sec = hr.sec, pc = hr.pc;
      const inside = (a, b, e = 1) => a && b && a.x >= b.x - e && a.r <= b.r + e && a.y >= b.y - e && a.b <= b.b + e;
      check(tag, 'your hand row is FULL WIDTH (edge to edge)', sec && sec.x <= 1 && sec.r >= m.w - 1, JSON.stringify(sec));
      check(tag, 'your hand row is inside the viewport', sec && sec.y >= 0 && sec.b <= m.h + 1 && sec.h > 40, JSON.stringify([sec, m.h]));
      if (label !== '3P') {
        check(tag, 'the hand row + the cluster are lifted out of the column (fixed)', hr.secPos === 'fixed' && hr.pcPos === 'fixed', JSON.stringify([hr.secPos, hr.pcPos]));
        check(tag, 'the table (root, columns) stops ABOVE the hand row: nothing overlaps it', hr.rootB <= sec.y + 1 && hr.colsB.every((b) => b <= sec.y + 1), JSON.stringify([hr.rootB, hr.colsB, sec.y]));
        check(tag, 'no mat runs under the hand: every arena (mat) ends above it', hr.arenasB.length > 0 && hr.arenasB.every((b) => b <= sec.y + 1), JSON.stringify([hr.arenasB, sec.y]));
        check(tag, 'the hand row is hit-testable (nothing sits over its left end)', hr.hit);
      }
      check(tag, 'your cards are inside the hand row, left of the cluster', hr.cards > 0 && hr.cardsMinX >= sec.x && hr.cardsMaxR <= (label === '3P' ? sec.r : pc.x + 1) && hr.cardsMinY >= sec.y - 1 && hr.cardsMaxB <= sec.b + 1, JSON.stringify([hr.cards, hr.cardsMinX, hr.cardsMaxR, hr.cardsMinY, hr.cardsMaxB, sec, pc]));
      if (label !== '3P') {
        check(tag, 'Initiative / Pass / Blast / Plan are INSIDE the hand row', inside(pc, sec) && [hr.take, hr.pass, hr.blast, hr.plan].filter((r) => r && r.w > 0).every((r) => inside(r, pc)), JSON.stringify([pc, hr.take, hr.pass, hr.blast, hr.plan]));
        check(tag, 'the cluster is a 2 x 2: Initiative | Pass over Blast | Plan', hr.blast && hr.plan && hr.take && hr.blast.y > hr.take.y + 10 && hr.plan.x > hr.blast.x + 10 && hr.plan.y === hr.blast.y && hr.take.x === hr.blast.x, JSON.stringify([hr.take, hr.blast, hr.plan]));
        check(tag, 'every aligned row (band, arenas, leader/base lines, footer) still lines up across the two columns', hr.trows.filter((x) => x.l && x.r).length >= 4 && hr.trows.filter((x) => x.l && x.r).every((x) => Math.abs(x.l.y - x.r.y) <= 1.5 && Math.abs(x.l.h - x.r.h) <= 1.5), JSON.stringify(hr.trows));
        check(tag, 'the footer bands of the two columns still line up', hr.footL && hr.footR && Math.abs(hr.footL.y - hr.footR.y) <= 1 && Math.abs(hr.footL.b - hr.footR.b) <= 1, JSON.stringify([hr.footL, hr.footR]));
      }
      if (label !== '3P') {
        // every button on offer at once (Initiative, Pass, Blast, Plan AND the house-rule 4th counter): all stay inside the row, none overlaps another, the first two rows do not move
        const all = await page.evaluate(() => {
          const ids = ['swuMobileTakeInit', 'swuPassBtn', 'swuBlastBtn', 'swuPlanBtn', 'swuFourthBtn'];
          const rr = (i) => { const b = document.getElementById(i).getBoundingClientRect(); return { x: b.x, y: b.y, r: b.right, b: b.bottom, w: b.width, h: b.height }; };
          const before = ids.slice(0, 4).map(rr);
          const was = ids.map((i) => document.getElementById(i).hidden); ids.forEach((i) => { document.getElementById(i).hidden = false; });
          const after = ids.map(rr), pc = rr('swuPassControl'), sec = (() => { const b = document.querySelector('#swuTableLeft > [data-trow="hand"]').getBoundingClientRect(); return { x: b.x, y: b.y, r: b.right, b: b.bottom }; })();
          ids.forEach((i, k) => { document.getElementById(i).hidden = was[k]; });
          return { before, after, pc, sec };
        });
        const ov = (a, b) => a.x < b.r - 0.5 && b.x < a.r - 0.5 && a.y < b.b - 0.5 && b.y < a.b - 0.5;
        const pairs = []; for (let i = 0; i < 5; i++) for (let j = i + 1; j < 5; j++) pairs.push(ov(all.after[i], all.after[j]));
        check(tag, 'with ALL five buttons on offer: all inside the hand row, none overlapping', all.after.every((r) => r.w > 0 && r.x >= all.sec.x && r.r <= all.sec.r + 0.5 && r.y >= all.sec.y && r.b <= all.sec.b + 0.5) && !pairs.some(Boolean), JSON.stringify(all));
        check(tag, 'the first two rows do not move when the 4th counter comes', all.before.some((r) => r.w > 0) && all.before.every((r, k) => r.w === 0 || (Math.abs(r.y - all.after[k].y) < 1 && Math.abs(r.x - all.after[k].x) < 1)), JSON.stringify([all.before, all.after.slice(0, 4)]));
      }
      // ── opponents' hands in the right column ────────────────────────────────────────────────────────────────
      if (label === '4P') {
        const opp = m.handRows.filter((r) => !r.mate);
        check(tag, "an opponent's hand row is gone: ONE count in its bar instead", opp.length > 0 && opp.every((r) => r.rowDisp === 'none' && /^\d+$/.test(r.barCount || '') && r.barCount === String(r.kids)), JSON.stringify(opp));
      }
      // ── teams ────────────────────────────────────────────────────────────────────────────────────────────────
      const blue = (s) => /90, 169, 230/.test(s), rose = (s) => /217, 115, 122/.test(s);
      if (label === '2v2') {
        check(tag, "2v2: your teammate's hand row is left whole (only OPPONENTS collapse to one back + a count)", m.handRows.some((r) => r.mate && r.shown === r.kids && r.after === 'none'), JSON.stringify(m.handRows));
        check(tag, '2v2: .swu-team on the root', /\bswu-team\b/.test(m.cls), m.cls);
        check(tag, '2v2: your side wears blue, the other pair rose', m.rimMine.length > 0 && m.rimMine.every(blue) && m.rimTheirs.length > 0 && m.rimTheirs.every(rose), JSON.stringify([m.rimMine, m.rimTheirs]));
      } else {
        check(tag, 'free-for-all: no team rim', !/\bswu-team\b/.test(m.cls) && !m.rimMine.some(blue) && !m.rimTheirs.some(rose), JSON.stringify([m.rimMine, m.rimTheirs]));
      }
      // ── the tray opens / closes / filters, and the badge is chat-only ─────────────────────────────────────────
      if (label === '4P') {
        await page.click('#swuChatBtn');
        await page.waitForTimeout(400);
        const o = await page.evaluate(() => { const t = document.getElementById('swuTray'); const b = t.getBoundingClientRect(); const lp = document.getElementById('swuLogPanel');
          const hit = (() => { const e = document.elementFromPoint(b.left + 20, b.top + 20); return !!e && t.contains(e); })();
          return { open: t.classList.contains('is-open'), disp: getComputedStyle(t).display, r: { x: b.x, y: b.y, w: b.width, h: b.height }, hit, exp: document.getElementById('swuChatBtn').getAttribute('aria-expanded'), vw: innerWidth }; });
        check(tag, 'the chat button opens the tray (a right-hand panel under the bar, on top)', o.open && o.disp !== 'none' && o.exp === 'true' && o.hit && o.r.x + o.r.w <= o.vw && o.r.x > o.vw / 2 && o.r.y >= 40, JSON.stringify(o));
        await page.click('#swuTrayTabs [data-filter="chat"]');
        const f = await page.evaluate(() => document.getElementById('swuLogPanel').getAttribute('data-filter'));
        check(tag, 'the Chat tab filters the log', f === 'chat', String(f));
        await page.keyboard.press('Escape'); await page.waitForTimeout(250);
        const c = await page.evaluate(() => ({ open: document.getElementById('swuTray').classList.contains('is-open'), exp: document.getElementById('swuChatBtn').getAttribute('aria-expanded') }));
        check(tag, 'Escape closes the tray', !c.open && c.exp === 'false', JSON.stringify(c));
        // unread badge: counts OTHER seats' chat rows that land while the tray is shut; log lines never bump it
        await page.waitForTimeout(3200);
        const bd = await page.evaluate(() => {
          const lp = document.getElementById('swuLogPanel'), b = document.getElementById('swuChatBadge');
          const mk = (cls) => { const d = document.createElement('div'); d.className = 'swu-log-entry ' + cls; d.textContent = 'x'; lp.appendChild(d); };
          mk('swu-log-LOG'); const afterLog = b.hidden;
          mk('swu-log-CHAT chatMsg-p2'); return new Promise((res) => setTimeout(() => res({ afterLogHidden: afterLog, txt: b.textContent, hidden: b.hidden }), 200));
        });
        check(tag, 'unread badge counts chat only (a log line does not bump it)', bd.afterLogHidden === true && bd.hidden === false && bd.txt === '1', JSON.stringify(bd));
        await page.click('#swuChatBtn'); await page.waitForTimeout(250);
        const cl = await page.evaluate(() => document.getElementById('swuChatBadge').hidden);
        check(tag, 'opening the tray clears the badge', cl === true);
      }
      await browser.close();
    }
  }
}
console.log(bad ? `\n${bad} FAILED -> ${OUT}` : `\nall checks passed -> ${OUT}`);
process.exit(finish(total - bad, bad));
