// Stage 2 gameboard redesign (2P PHONE) — seeds the MobileLayout_FullBoard visual fixture (+ a filled Deck / Purge on both seats,
// so the pile treatments have something to draw) and checks GameLayoutMobile.php's .swu-m2 board in chromium + firefox + webkit.
// EVERY size is a FRESH page load: resizing a live page leaves the engine's card <img>s at the sizes they were drawn with
// (stale pixel sizes, found in Stage 1) and would fake overlaps that a real phone never shows.
//   node swusim-gameboard-mobile-xbrowser.mjs [OUT_DIR]      (ONLY=chromium,webkit to run a subset)
import { chromium, firefox, webkit } from 'playwright';
import { mkdirSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join, resolve } from 'node:path';
import { finish } from './lib/result.mjs';
const here = dirname(fileURLToPath(import.meta.url));
const BASE = process.env.BASE_URL || 'http://localhost:3400/TCGEngine/';
const OUT = process.argv[2] || '/tmp/s2/mobile';
const ONLY = (process.env.ONLY || '').split(',').map((s) => s.trim()).filter(Boolean);
mkdirSync(OUT, { recursive: true });
const FULL = readFileSync(resolve(here, '../../SWUSim/Tests/Visual/MobileLayout_FullBoard.md'), 'utf8');
const DECK = 'WithP1Deck: [SOR_049 SOR_095 SOR_095 SOR_049 SOR_095 SOR_095 SOR_049 SOR_095 SOR_095 SOR_049 SOR_095 SOR_095 SOR_049 SOR_095 SOR_095 SOR_049 SOR_095 SOR_095 SOR_049 SOR_095]\nWithP2Deck: [SOR_049 SOR_095 SOR_095 SOR_049 SOR_095]\nWithP1Purged: SOR_095\nWithP2Purged: SOR_095';
const fixture = (initPlayer) => FULL.replace('SkipPreGame: true', `SkipPreGame: true\n${DECK}\nWithInitiativePlayer: ${initPlayer}`);
const VIS = (f) => readFileSync(resolve(here, '../../SWUSim/Tests/Visual/' + f), 'utf8');
// Stage 3 (multi-seat phone) fixtures: the Twin Suns 3P board, the 4P board and a Team Suns (2v2) board, each given hands / discards / purges / decks so
// the seat rows' piles have art to draw. P1 is the viewer.
const ZONES = `WithP1Hand: [SOR_031 SOR_034 SOR_037 SOR_040 SOR_043]\nWithP1Discard: [SOR_049 SOR_052]\nWithP1Purged: [SOR_095]\nWithP1Deck: [SOR_067 SOR_070 SOR_073 SOR_076 SOR_079 SOR_082 SOR_085 SOR_088]
WithP2Hand: [SHD_027 SHD_030 SHD_033 SHD_036]\nWithP2Discard: [SHD_045 SHD_048 SHD_051]\nWithP2Purged: [SOR_095 SOR_049]\nWithP2Deck: [SHD_063 SHD_066 SHD_069 SHD_072 SHD_075 SHD_078]
WithP3Hand: [SOR_031 SOR_034 SOR_037 SOR_040 SOR_043 SOR_046 SOR_049]\nWithP3Discard: [SOR_052]\nWithP3Deck: [SOR_067 SOR_070 SOR_073 SOR_076 SOR_079 SOR_082 SOR_085 SOR_088 SOR_091 SOR_094 SOR_097]`;
const ZONES4 = ZONES + `\nWithP4Hand: [JTL_032 JTL_035 JTL_038]\nWithP4Discard: [JTL_041 JTL_044]\nWithP4Deck: [JTL_068 JTL_071 JTL_074 JTL_077 JTL_080]`;
const addZones = (t, z, extra = '') => t.replace(/^(WithP1Resources:.*)$/m, `$1\n${z}${extra ? '\n' + extra : ''}`);
const FX3 = addZones(VIS('TwinSuns_3P_FullArenas.md'), ZONES), FX3_INIT2 = addZones(VIS('TwinSuns_3P_FullArenas.md'), ZONES, 'WithInitiativePlayer: 2');
const FX4 = VIS('TwinSuns_4P_AllZonesFilled.md').replace(/^(WithP2Discard:.*)$/m, '$1\nWithP2Purged: [SOR_095 SOR_049]');
const FX2V2 = addZones(VIS('TeamSuns_4P_BoardMatchesTwinSuns.md'), ZONES4);
async function seed(schema) {
  const r = await fetch(BASE + 'SWUSim/TestSchemaSetup.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ schema }).toString() });
  const j = await r.json(); if (j.error) throw new Error(j.error); return String(j.gameName);
}
const urlFor = (g) => `${BASE}NextTurn.php?folderPath=SWUSim&gameName=${g}&playerID=1&authKey=testschema&swuLayout=mobile`;
let bad = 0;
let total = 0;
const check = (tag, name, cond, extra = '') => { total++; if (!cond) bad++; console.log(`${cond ? 'ok  ' : 'FAIL'} ${tag} ${name} ${cond ? '' : extra}`); };
const ALL_SIZES = [[390, 844], [360, 640], [430, 932]];
const WANT = (process.env.SIZES || '').split(',').map((x) => x.trim()).filter(Boolean);   // SIZES=360x640,390x844 to narrow
const SIZES = WANT.length ? ALL_SIZES.filter(([w, h]) => WANT.includes(`${w}x${h}`)) : ALL_SIZES;
const g1 = await seed(fixture(1)), g2 = await seed(fixture(2));
const g3 = await seed(FX3), g3i2 = await seed(FX3_INIT2), g4 = await seed(FX4), g2v2 = await seed(FX2V2), gA2 = await seed(VIS('AlwaysTwo_1v1Board.md'));
console.log('games', g1, g2, g3, g3i2, g4, g2v2);

async function open(driver, engine, w, h, url) {
  const browser = await driver.launch();
  const ctx = await browser.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: 2, isMobile: engine !== 'firefox', hasTouch: engine !== 'firefox' });
  const page = await ctx.newPage(); const errs = []; page.on('pageerror', (e) => errs.push(String(e)));
  await page.goto(url, { waitUntil: 'load' });
  await page.waitForTimeout(engine === 'firefox' ? 6500 : 3500);   // headless firefox is slow to render (~4Hz)
  return { browser, page, errs };
}

for (const [engine, driver] of Object.entries({ chromium, firefox, webkit })) {
  if (ONLY.length && !ONLY.includes(engine)) continue;
  for (const [w, h] of SIZES) {
    const tag = `${engine} ${w}x${h}`;
    const { browser, page, errs } = await open(driver, engine, w, h, urlFor(g1));
    await page.screenshot({ path: join(OUT, `${engine}-${w}x${h}-board.png`) });
    const m = await page.evaluate(() => {
      const R = (el) => { if (!el) return null; const b = el.getBoundingClientRect(); return { x: b.x, y: b.y, w: b.width, h: b.height, r: b.right, b: b.bottom }; };
      const id = (i) => document.getElementById(i);
      const vis = (el) => !!el && getComputedStyle(el).display !== 'none' && getComputedStyle(el).visibility !== 'hidden' && el.getBoundingClientRect().width > 0;
      const root = id('swuMobileRoot'), mine = id('swuMatMine'), theirs = id('swuMatTheirs');
      const inside = (mat, ids) => ids.filter((i) => { const a = R(id(i)), b = R(mat); return !a || a.w === 0 || !(a.x >= b.x - 1 && a.r <= b.r + 1 && a.y >= b.y - 1 && a.b <= b.b + 1); });
      const piles = (w) => { const row = id(w + 'PileRow'); return [...row.querySelectorAll(':scope > .swu-m-pile')]; };
      const pileInfo = (w) => {
        const ps = piles(w);
        const kids = ps.map((p) => { const pr = p.getBoundingClientRect(), bub = p.querySelector('.counter-bubble') || p.querySelector('.swu-pile-count'); let badge = null;
          if (bub && getComputedStyle(bub).display !== 'none') { const b = bub.getBoundingClientRect(); badge = { dx: b.x + b.width / 2 - (pr.x + pr.width / 2), off: pr.bottom - b.bottom }; }
          else { const z = getComputedStyle(p, '::before'); badge = z.content === '"0"' ? { zero: true, bottom: parseFloat(z.bottom) } : null; }
          return { x: pr.x, w: pr.width, h: pr.height, badge, label: vis(p.querySelector('.swu-m-pile-label')) }; });
        const purge = ps[2], aft = getComputedStyle(purge, '::after'), bef = getComputedStyle(purge, '::before'), img = purge.querySelector('img:not(.counter-image-icon)');
        const deckLayers = [...ps[0].querySelectorAll('.tcg-single-zone-stack > span[aria-hidden]')].filter((e) => getComputedStyle(e).display !== 'none').length;
        const deckPad = [...ps[0].querySelectorAll('.tcg-single-zone-stack')].map((e) => getComputedStyle(e).paddingRight);
        return { kids, line: { w: aft.width, bg: aft.backgroundColor, content: aft.content }, glow: getComputedStyle(purge).boxShadow, filt: img ? getComputedStyle(img).filter : null,
          mist: bef.backgroundImage, deckLayers, deckPad, purgeHasImg: !!img };
      };
      const who = (w) => id(w === 'my' ? 'swuMyWho' : 'swuTheirWho');
      const ctrl = id('swuInitControl');
      const btns = [...id('swuPassControl').querySelectorAll('.swu-init-pass-btn:not([hidden]), .swu-m-takeinit:not([hidden]) .swu-m-takeinit-btn')].filter(vis).map((b) => ({ t: b.textContent.trim(), r: R(b) }));
      const clipped = [...id('swuPassControl').querySelectorAll('.swu-init-pass-btn, .swu-m-takeinit-btn')].filter(vis).filter((b) => { const sp = b.querySelector('span'); const bb = b.getBoundingClientRect(), sb = sp.getBoundingClientRect(); return sb.width > bb.width - 8 || sb.right > bb.right - 4; }).map((b) => b.textContent.trim());
      const hs = id('myHandSlot'), hr = R(hs), ft = R(document.querySelector('.swu-m-footer-stack')), hcard = hs.querySelector('[data-mzid]');
      // The hand is a FAN (Stage 3, 2026-12-24): the slot is tall headroom (starts above the footer on purpose) and each card is tucked behind the band below, so the old
      // "slot rect inside the footer rect" test no longer holds. What must still be true: the slot belongs to the pinned footer and ends inside it and the viewport, every card's TOP is
      // on screen, the card really shows (the visible part above the slot bottom is a real chunk of its height), and a tap on a card's visible part reaches a hand card (nothing covers it).
      const cardEls = [...hs.querySelectorAll('[data-mzid]')], cardRs = cardEls.map((c) => c.getBoundingClientRect());
      const visFrac = cardRs.map((q) => Math.max(0, Math.min(q.bottom, hr.b) - Math.max(q.top, 0)) / (q.height || 1));
      const reach = cardEls.length ? (() => { const q = cardRs[cardRs.length - 1], e = document.elementFromPoint(q.x + q.width * 0.5, q.y + Math.min(q.height * 0.25, (hr.b - q.y) * 0.5)); return !!e && !!e.closest('#myHandSlot [data-mzid]'); })() : null;
      const hand = { inFooter: document.querySelector('.swu-m-footer-stack').contains(hs), r: hr, ft, n: cardEls.length, minTop: cardRs.length ? Math.min(...cardRs.map((q) => q.top)) : null,
        minVis: visFrac.length ? Math.min(...visFrac) : null, hit: reach };
      const ptr = (n) => { const e = id(n + 'TurnPtr'); return { on: e.classList.contains('is-on'), c: e.style.getPropertyValue('--ptr-c').trim() }; };
      return {
        cls: root.className, rw: root.clientWidth, hscroll: document.documentElement.scrollWidth > innerWidth + 1, rootScroll: root.scrollHeight - root.clientHeight,
        hud: R(id('swuSidebar')), hudPos: getComputedStyle(id('swuSidebar')).position, hudBtns: ['swuUndoBtn', 'swuGearBtn', 'swuChatBtn', 'swuRoundNumber', 'swuPhaseName'].map((i) => vis(id(i))),
        dock: !!id('swuTrayDock'), trayShown: vis(id('swuTray')), logShown: vis(id('swuLogPanel')), oldLabel: !!document.querySelector('#swuMobileRoot > #swuSidebar #swuLogLabel'),
        radius: [mine, theirs].map((e) => parseFloat(getComputedStyle(e).borderTopLeftRadius)),
        outsideMine: inside(mine, ['myBaseSlot', 'myLeaderSlot', 'mySpaceArenaSlot', 'myGroundArenaSlot', 'myPileRow', 'swuMyWho', 'swuMyResBadge', 'swuPassControl']),
        outsideTheirs: inside(theirs, ['theirBaseSlot', 'theirLeaderSlot', 'theirSpaceArenaSlot', 'theirGroundArenaSlot', 'theirPileRow', 'swuTheirWho', 'swuTheirResBadge', 'swuTheirHandPile']),
        // The fanned hand: #myHandSlot is not in the full-containment list above (its box includes transparent, click-through headroom for a lifted card, which pokes ABOVE the mat on short screens).
        // Its HORIZONTAL extent must still sit inside the mat, whatever the card count (the fixture hand can be a single card, so measuring card boxes would be vacuous).
        fanOut: (() => { const sl = id('myHandSlot').getBoundingClientRect(), mr = mine.getBoundingClientRect(); return { slot: [Math.round(sl.left), Math.round(sl.right)], mat: [Math.round(mr.left), Math.round(mr.right)], out: sl.left < mr.left - 1 || sl.right > mr.right + 1 }; })(),
        mineR: R(mine), theirsR: R(theirs), mine: pileInfo('my'), theirs: pileInfo('their'),
        names: [id('swuMyName').textContent, id('swuTheirName').textContent],
        chipIn: ctrl && ctrl.parentNode && ctrl.parentNode.id, ghosts: [...document.querySelectorAll('.swu-band-noinit')].filter(vis).length,
        meters: [(id('swuMyMeters') || {}).textContent, (id('swuTheirMeters') || {}).textContent], pipRows: [...document.querySelectorAll('.swu-band-pipsrow')].filter(vis).length,
        btns, clipped, hand, passBottom: R(id('swuPassControl')).b, footer: R(document.querySelector('.swu-m-footer-stack')),
        ptrs: [ptr('my'), ptr('their')], inactiveHandSlot: vis(id('theirHandSlot')), iw: innerWidth, ih: innerHeight,
        oldBands: !!document.querySelector('.swu-m-centers-row'), hex: R(ctrl),
      };
    });
    check(tag, 'no page errors', errs.length === 0, errs.join(' | '));
    check(tag, 'the board is the .swu-m2 phone board', /\bswu-m2\b/.test(m.cls), m.cls);
    check(tag, 'no sideways scroll', !m.hscroll);
    check(tag, 'HUD is a sticky strip at the top with Undo / settings / chat / Round / Phase', m.hudPos === 'sticky' && m.hud.y <= 1 && m.hud.w >= m.rw - 2 && m.hud.h < 70 && m.hudBtns.every(Boolean), JSON.stringify([m.hudPos, m.hud, m.hudBtns]));
    check(tag, 'log + chat are OFF the board at load (sheet closed) and there is no Dock', !m.trayShown && !m.logShown && !m.dock && !m.oldLabel);
    check(tag, 'mats are ROUNDED (>= 14px)', m.radius.every((r) => r >= 14), JSON.stringify(m.radius));
    check(tag, "every seat's content sits INSIDE its own mat (mine)", m.outsideMine.length === 0, m.outsideMine.join(','));
    check(tag, "every seat's content sits INSIDE its own mat (theirs)", m.outsideTheirs.length === 0, m.outsideTheirs.join(','));
    check(tag, "the fanned hand's slot sits horizontally INSIDE my mat (its transparent lift headroom above the mat is not content)", !m.fanOut.out, JSON.stringify(m.fanOut));
    check(tag, 'their mat is above mine, they do not overlap', m.theirsR.b <= m.mineR.y + 1, JSON.stringify([m.theirsR, m.mineR]));
    for (const [who, p] of [['mine', m.mine], ['theirs', m.theirs]]) {
      const xs = p.kids.map((k) => k.x);
      check(tag, `${who}: piles read Purge | Discard | Deck left to right (DOM order Deck, Discard, Purge)`, xs[2] < xs[1] && xs[1] < xs[0], JSON.stringify(xs));
      // The 2P phone pile is the mock's 40px (36px on a <=380px phone) — ~0.8x a hand card (the hand card is ~48px at 390, ~44px at 360) — not the old 44/40.
      const wantPile = w <= 380 ? 36 : 40;
      check(tag, `${who}: piles are unlabelled, square, and ${wantPile}px (about 0.8x a hand card)`, p.kids.every((k) => !k.label && Math.abs(k.w - k.h) < 1 && Math.abs(k.w - wantPile) < 1), JSON.stringify(p.kids));
      check(tag, `${who}: a solid white 2px line follows the Purge`, p.line.w === '2px' && /rgb\(255, 255, 255\)/.test(p.line.bg) && p.line.content !== 'none', JSON.stringify(p.line));
      check(tag, `${who}: the Deck is a single flat card (no stack layers, no padding)`, p.deckLayers === 0 && p.deckPad.every((x) => x === '0px'), JSON.stringify([p.deckLayers, p.deckPad]));
      check(tag, `${who}: the Purge glows, is dimmed, and sits behind the smoke mist`, p.glow !== 'none' && /brightness\(0?\.5/.test(p.filt || '') && /smoke-overlay/.test(p.mist), JSON.stringify([p.glow, p.filt, p.mist]));
      check(tag, `${who}: a count badge sits ON each card, centred, 3-9px off its bottom (a single purged card has no badge, as on desktop)`, p.kids.every((k, i) => (k.badge === null && i === 2 && p.purgeHasImg) || (k.badge && (k.badge.zero ? Math.abs(k.badge.bottom - 4) <= 1 : Math.abs(k.badge.dx) <= 2 && k.badge.off >= 3 && k.badge.off <= 9))), JSON.stringify(p.kids.map((k) => k.badge)));
    }
    check(tag, 'names are painted for both seats', m.names.every((n) => n && n.length > 0), JSON.stringify(m.names));
    check(tag, 'the initiative chip sits beside the holder\'s NAME (P1 holds it) and there is no "No Initiative" ghost on a phone', m.chipIn === 'swuMyWho' && m.ghosts === 0, JSON.stringify([m.chipIn, m.ghosts]));
    check(tag, 'resources are text lines, no pip rows (phone), and credits only when there are some', /Resources/.test(m.meters[0] || '') && /Resources/.test(m.meters[1] || '') && m.pipRows === 0, JSON.stringify([m.meters, m.pipRows]));
    check(tag, 'line 3 buttons: [Initiative][Pass] side by side, in the viewport, "Initiative" never Keep/Take', m.btns.length === 2 && m.btns[0].t === 'Initiative' && m.btns[1].t === 'Pass' && Math.abs(m.btns[0].r.y - m.btns[1].r.y) <= 2 && m.btns[1].r.r <= m.iw + 0.5 && m.btns[0].r.x >= 0 && m.btns[1].r.b <= m.ih + 1, JSON.stringify(m.btns));
    check(tag, 'the button labels fit their buttons (nothing clipped, "INITIATIVE" included)', m.clipped.length === 0, JSON.stringify(m.clipped));
    check(tag, 'the fanned HAND is in the pinned footer (its slot ends inside the footer + viewport), every card top is on screen, >=40% of each card shows, and a tap on a card reaches it (the footer does not cover it)', m.hand.inFooter && m.hand.n > 0 && m.hand.r.b <= m.hand.ft.b + 1 && m.hand.r.b > m.hand.ft.y && m.hand.r.b <= m.ih + 1 && m.hand.minTop >= 0 && m.hand.minVis >= 0.4 && m.hand.hit === true, JSON.stringify(m.hand));
    check(tag, 'Pass is pinned in reach (the sticky footer ends inside the viewport)', m.footer.b <= m.ih + 1 && m.footer.b >= m.ih - 40, JSON.stringify([m.footer, m.ih]));
    check(tag, 'exactly one turn pointer is lit, in its base colour', m.ptrs.filter((p) => p.on).length === 1 && m.ptrs.filter((p) => p.on).every((p) => /\S/.test(p.c)), JSON.stringify(m.ptrs));
    check(tag, "the opponent's hand slot stays hidden (summarised by the pile)", !m.inactiveHandSlot);
    check(tag, "today's centre row is gone from the 2P phone board", !m.oldBands);

    // ── the SHEET ─────────────────────────────────────────────────────────────────────────────────────────────
    await page.click('#swuChatBtn'); await page.waitForTimeout(450);
    const t = await page.evaluate(() => {
      const R = (el) => { const b = el.getBoundingClientRect(); return { x: b.x, y: b.y, w: b.width, h: b.height, r: b.right, b: b.bottom }; };
      const tray = document.getElementById('swuTray'), hud = R(document.getElementById('swuSidebar')), tr = R(tray);
      const hit = (x, y) => { const e = document.elementFromPoint(x, y); return !!e && tray.contains(e); };
      const dmg = [...document.querySelectorAll('#swuMobileRoot [data-counter-field="Damage"]')].map((e) => { const b = e.getBoundingClientRect(); return b.width ? [b.x + b.width / 2, b.y + b.height / 2] : null; }).filter(Boolean).filter(([x, y]) => x > tr.x && x < tr.r && y > tr.y && y < tr.b);
      return { tr, hud, open: tray.classList.contains('is-open'), exp: document.getElementById('swuChatBtn').getAttribute('aria-expanded'), html: document.documentElement.classList.contains('swu-m-sheet'),
        hitAll: [[tr.x + 12, tr.y + 12], [tr.r - 12, tr.y + 12], [tr.x + tr.w / 2, tr.y + tr.h / 2], [tr.x + 12, tr.b - 12], [tr.r - 12, tr.b - 12]].every(([x, y]) => hit(x, y)),
        dmgOver: dmg.filter(([x, y]) => !hit(x, y)).length, compose: !!document.getElementById('chatGuestNote') || !!document.getElementById('chatText'),
        tabs: [...document.querySelectorAll('#swuTrayTabs [data-filter]')].map((b) => b.textContent.trim()), iw: innerWidth, ih: innerHeight, log: getComputedStyle(document.getElementById('swuLogPanel')).display !== 'none' };
    });
    await page.screenshot({ path: join(OUT, `${engine}-${w}x${h}-sheet.png`) });
    check(tag, 'the chat button opens the sheet over the board (aria-expanded, below the HUD, inside the viewport)', t.open && t.exp === 'true' && t.html && t.tr.y >= t.hud.b - 1 && t.tr.x >= 0 && t.tr.r <= t.iw + 0.5 && t.tr.b <= t.ih + 0.5 && t.tr.h > 200, JSON.stringify(t.tr));
    check(tag, 'the sheet is ABOVE every board element (nothing draws over it, card damage badges included)', t.hitAll && t.dmgOver === 0, JSON.stringify([t.hitAll, t.dmgOver]));
    check(tag, 'the sheet has All / Log / Chat tabs, the log, and the composer (or the guest note)', t.tabs.join() === 'All,Log,Chat' && t.log && t.compose, JSON.stringify(t.tabs));
    await page.click('#swuTrayTabs [data-filter="chat"]');
    check(tag, 'the Chat tab filters the log to chat rows', (await page.getAttribute('#swuLogPanel', 'data-filter')) === 'chat');
    await page.click('#swuTrayTabs [data-filter="all"]');
    await page.click('#swuTrayClose'); await page.waitForTimeout(200);
    check(tag, 'Close shuts the sheet', !(await page.evaluate(() => document.getElementById('swuTray').classList.contains('is-open'))));
    await page.click('#swuChatBtn'); await page.waitForTimeout(200); await page.keyboard.press('Escape'); await page.waitForTimeout(200);
    check(tag, 'Escape shuts the sheet', !(await page.evaluate(() => document.getElementById('swuTray').classList.contains('is-open'))));

    // ── the unread badge: STEEL, counts OTHER seats' CHAT rows only, while the sheet is shut ───────────────────────
    const badge = async () => page.evaluate(() => { const b = document.getElementById('swuChatBadge'); return b.hidden ? null : b.textContent; });
    const add = (cls, who) => page.evaluate(([c, wh]) => { const d = document.createElement('div'); d.className = 'swu-log-entry ' + c; d.innerHTML = '<span>' + wh + '</span><span>hi</span>'; document.getElementById('swuLogPanel').appendChild(d); }, [cls, who]);
    check(tag, 'badge starts hidden', (await badge()) === null);
    await add('swu-log-PLAY', 'log row'); await page.waitForTimeout(150);
    check(tag, 'a LOG row does not bump the badge', (await badge()) === null);
    await add('swu-log-CHAT chatMsg-p1', 'me'); await page.waitForTimeout(150);
    check(tag, 'my own chat does not bump it', (await badge()) === null);
    await add('swu-log-CHAT chatMsg-p2', 'them'); await page.waitForTimeout(150);
    check(tag, "another seat's chat bumps it to 1", (await badge()) === '1', String(await badge()));
    const bg = await page.evaluate(() => getComputedStyle(document.getElementById('swuChatBadge')).backgroundColor);
    check(tag, 'the badge is STEEL (neither gold nor red)', bg === 'rgb(174, 188, 205)', bg);
    await page.click('#swuChatBtn'); await page.waitForTimeout(200);
    check(tag, 'opening the sheet clears the badge', (await badge()) === null);
    await page.click('#swuTrayClose');

    // ── the resource panel still opens from the band's resource text (the badge button keeps its engine click handler) ──────────────
    await page.click('#swuMyResBadge .swu-res-badge-btn'); await page.waitForTimeout(300);
    const rp = await page.evaluate(() => { const e = document.getElementById('myResourcesSlot'), b = e.getBoundingClientRect(); return { open: e.classList.contains('is-open'), w: b.width, bottom: b.bottom, ih: innerHeight, shown: getComputedStyle(e).display !== 'none' }; });
    check(tag, 'tapping "You · Resources" opens the resource panel (a slide-up inside the viewport)', rp.open && rp.shown && rp.w > 200 && rp.bottom <= rp.ih + 1, JSON.stringify(rp));
    await page.screenshot({ path: join(OUT, `${engine}-${w}x${h}-resources.png`) });
    // Owner 2026-12-24: the open panel (bottom sheet) now covers the badge, which lives in the pinned footer line, so the badge no longer toggles it.
    // It closes by tapping ELSEWHERE (the HUD's round label, a non-interactive spot).
    await page.mouse.click(40, 44); await page.waitForTimeout(300);
    const rpClosed = await page.evaluate(() => !document.getElementById('myResourcesSlot').classList.contains('is-open'));
    check(tag, 'tapping elsewhere (the HUD) closes the resource panel', rpClosed, String(rpClosed));

    // ── sticky HUD + Pass stay put while the board scrolls ──────────────────────────────────────────────────────────
    await page.evaluate(() => { const r = document.getElementById('swuMobileRoot'); r.scrollTop = r.scrollHeight; }); await page.waitForTimeout(300);
    const s = await page.evaluate(() => { const R = (e) => { const b = e.getBoundingClientRect(); return { y: b.y, b: b.bottom }; };
      const hud = R(document.getElementById('swuSidebar')), pass = R(document.getElementById('swuPassControl'));
      const top = document.elementFromPoint(innerWidth - 24, hud.b - 8); const hudHit = !!top && document.getElementById('swuSidebar').contains(top);
      return { hud, pass, hudHit, ih: innerHeight }; });
    check(tag, 'scrolled to the bottom: the HUD is still pinned at the top and takes its own taps (no board element sits in its hit area)', s.hud.y <= 1 && s.hudHit, JSON.stringify(s));
    check(tag, 'scrolled to the bottom: Pass is still inside the viewport', s.pass.b <= s.ih + 1 && s.pass.y >= 0, JSON.stringify(s));
    await page.screenshot({ path: join(OUT, `${engine}-${w}x${h}-scrolled.png`) });
    // The pile overlays (count badges z 30, the Purge's white line z 31) are pointer-events:none, so elementFromPoint cannot see them: assert the
    // STACKING instead. The HUD is sticky inside the same stacking context as the piles, so its z-index must beat every pile overlay's, or the
    // board scrolling under the HUD draws a badge / the white line over Undo and the gear (seen in the first build, HUD z 30 vs line z 31).
    const z = await page.evaluate(() => {
      const hud = document.getElementById('swuSidebar'), rows = ['theirPileRow', 'myPileRow'].map((i) => document.getElementById(i));
      const num = (v) => (v === 'auto' ? 0 : parseInt(v, 10) || 0);
      const over = [];
      rows.forEach((row) => { row.querySelectorAll('.swu-pile-count, .counter-bubble').forEach((e) => over.push(num(getComputedStyle(e).zIndex)));
        row.querySelectorAll(':scope > .swu-m-pile').forEach((p) => { over.push(num(getComputedStyle(p, '::after').zIndex), num(getComputedStyle(p, '::before').zIndex)); }); });
      const hz = num(getComputedStyle(hud).zIndex), tray = num(getComputedStyle(document.getElementById('swuTray')).zIndex);
      return { hud: hz, maxOverlay: Math.max(...over), tray };
    });
    check(tag, 'the HUD is stacked ABOVE every pile overlay (badges, the Purge line, mist), so a scrolled board never draws over it; the sheet is above both', z.hud > z.maxOverlay && z.tray > z.hud, JSON.stringify(z));
    await browser.close();
  }

  // ── the OPPONENT holds the initiative: the chip moves to THEIR name, mine has none ───────────────────────────
  {
    const tag = `${engine} 390x844 (P2 holds initiative)`;
    const { browser, page, errs } = await open(driver, engine, 390, 844, urlFor(g2));
    await page.screenshot({ path: join(OUT, `${engine}-opp-initiative.png`) });
    const q = await page.evaluate(() => { const c = document.getElementById('swuInitControl');
      return { in: c.parentNode.id, myHas: !!document.getElementById('swuMyWho').querySelector('.swu-init-control'), ghost: [...document.querySelectorAll('.swu-band-noinit')].some((e) => getComputedStyle(e).display !== 'none'),
        btn: [...document.querySelectorAll('#swuPassControl .swu-take-init:not([hidden]) span')].map((e) => e.textContent) }; });
    check(tag, "the chip moves to the opponent's name; mine shows nothing (no ghost)", q.in === 'swuTheirWho' && !q.myHas && !q.ghost, JSON.stringify(q));
    check(tag, 'no page errors', errs.length === 0, errs.join(' | '));
    await browser.close();
  }

  // ── STAGE 3: the multi-seat PHONE board (3P / 4P Twin Suns, 2v2 Team Suns) ──────────────────────────────────────
  const rowFacts = () => {
    const R = (el) => { const b = el.getBoundingClientRect(); return { x: b.x, y: b.y, w: b.width, h: b.height, r: b.right, b: b.bottom }; };
    const hud = document.getElementById('swuSidebar'), root = document.getElementById('swuMobileRoot');
    const rows = [...document.querySelectorAll('#swuHomeStrips > .swu-seat-row')];
    const inside = (el, box) => { const a = R(el), b = R(box); return a.x >= b.x - 1 && a.r <= b.r + 1 && a.y >= b.y - 1 && a.b <= b.b + 1; };
    return {
      cls: root.className, hudBottom: R(hud).b, mine: R(document.getElementById('swuMatMine')),
      rowCount: rows.length,
      rows: rows.map((row) => {
        const band = row.querySelector('.swu-sr-band'), head = row.querySelector('.swu-sr-head'), piles = [...row.querySelectorAll('.swu-sr-pile')], hand = row.querySelector('.swu-sr-hand');
        const rr = R(row), br = R(band);
        const kids = [...band.children].map(R);
        const centers = kids.map((k) => k.y + k.h / 2);
        const purge = row.querySelector('.swu-sr-pile--purge'), pimg = purge.querySelector('img');
        const pn = row.querySelector('.swu-sr-pile--discard .swu-sr-pn'), disc = row.querySelector('.swu-sr-pile--discard');
        return {
          seat: row.dataset.seat, cls: row.className, top: rr.y, bottom: rr.b, w: rr.w, overflowX: row.scrollWidth - row.clientWidth,
          headInside: [...head.children].every((c) => inside(c, row)), aInside: [...row.querySelector('.swu-sr-a').children].every((c) => c.getBoundingClientRect().width === 0 || inside(c, row)),
          bandInside: [...band.querySelectorAll('*')].every((c) => c.getBoundingClientRect().width === 0 || inside(c, row)),
          bandH: br.h, oneLine: Math.max(...centers) - Math.min(...centers) < 14,
          handKind: hand.classList.contains('is-one') ? 'one' : hand.classList.contains('is-fan') ? 'fan' : hand.classList.contains('is-empty') ? 'empty' : '?',
          fanBacks: row.querySelectorAll('.swu-sr-fan img').length,
          chips: row.querySelectorAll('.swu-sr-init').length,
          labelsText: (band.textContent || '').replace(/\s+/g, ' '),
          zones: piles.map((p) => p.dataset.zone || ''), nPiles: piles.length,
          badgeOff: pn ? R(disc).b - R(pn).b : null, badgeDx: pn ? (R(pn).x + R(pn).w / 2) - (R(disc).x + R(disc).w / 2) : null,
          purgeGlow: getComputedStyle(purge).boxShadow !== 'none', purgeLine: (() => { const z = getComputedStyle(purge, '::after'); return z.content !== 'none' && parseFloat(z.width) === 2 && /255, 255, 255/.test(z.backgroundColor); })(),
          purgeFilled: !purge.classList.contains('is-empty'), purgeDim: pimg ? getComputedStyle(pimg).filter : '', purgeMist: /smoke-overlay/.test(getComputedStyle(purge, '::before').backgroundImage),
          deckImg: !!row.querySelector('.swu-sr-pile--deck img'), deckLayers: row.querySelectorAll('.swu-sr-pile--deck span[aria-hidden]').length,
          meters: !!row.querySelector('.swu-sr-meters .swu-band-pipsn'),
        };
      }),
      hudAboveRows: rows.every((r) => R(r).y >= R(hud).b - 1), rowsAboveMine: rows.every((r) => R(r).b <= R(document.getElementById('swuMatMine')).y + 1),
      zoomOnTop: rows.map((r) => { const z = r.querySelector('.swu-sr-zoom'), b = R(z); const e = document.elementFromPoint(b.x + b.w / 2, b.y + b.h / 2); return e === z || z.contains(e); }),
      slot: ['swuBlastBtn', 'swuPlanBtn'].map((id) => { const e = document.getElementById(id), b = R(e); return { id, hidden: e.hidden, vis: getComputedStyle(e).visibility, w: b.w, h: b.h, x: b.x, y: b.y, r: b.r, b: b.b }; }),
      init: (() => { const e = document.querySelector('#swuPassControl .swu-take-init span'); return e ? e.textContent : null; })(),
      keepTake: /\b(Keep|Take) Initiative\b/i.test(document.getElementById('swuMobileRoot').innerText),
      root: { cw: document.documentElement.clientWidth, sw: document.documentElement.scrollWidth },
    };
  };
  for (const [fxName, game, seats, hand] of [['3P', g3, 2, 'fan'], ['4P', g4, 3, 'one'], ['2v2', g2v2, 3, 'one']]) {
    for (const [w, h] of SIZES) {
      const tag = `${engine} ${w}x${h} (${fxName})`;
      const { browser, page, errs } = await open(driver, engine, w, h, urlFor(game));
      await page.screenshot({ path: join(OUT, `${engine}-${w}x${h}-${fxName}-home.png`) });
      const f = await page.evaluate(rowFacts);
      check(tag, 'the multi-seat phone board is the redesigned one (.swu-m2.swu-m3, mats, sheet, HUD; NOT the old centre rows)', /swu-m2/.test(f.cls) && /swu-m3/.test(f.cls) && f.rowCount === seats, JSON.stringify([f.cls, f.rowCount]));
      check(tag, 'the HUD is on top, the opponents\' rows sit under it (in the flow), your mat under them', f.hudAboveRows && f.rowsAboveMine, JSON.stringify([f.hudBottom, f.rows.map((r) => [r.top, r.bottom]), f.mine.y]));
      check(tag, "each opponent's row is ONE tile: head (name · chip · Zoom), board line, and a band that is a SINGLE line", f.rows.every((r) => r.oneLine && r.bandH < 56 && r.headInside && r.aInside), JSON.stringify(f.rows.map((r) => [r.seat, r.oneLine, r.bandH, r.headInside, r.aInside])));
      check(tag, "nothing in a row's band spills out of the row, and the row does not scroll sideways", f.rows.every((r) => r.bandInside && r.overflowX <= 1) && f.root.sw <= f.root.cw + 1, JSON.stringify([f.rows.map((r) => [r.seat, r.bandInside, r.overflowX]), f.root]));
      check(tag, 'the piles are Purge ‖ Discard · Deck — three of them, unlabelled (no "Deck / Discard / Purged" text), Discard and Purge open the zone popup, the count ON the card 4-8px off its bottom, centred',
        f.rows.every((r) => r.nPiles === 3 && !/deck|discard|purged|purge/i.test(r.labelsText) && r.zones[0].endsWith('Purged') && r.zones[1].endsWith('Discard') && r.zones[2] === '' && r.badgeOff >= 3.5 && r.badgeOff <= 8.5 && Math.abs(r.badgeDx) < 1.5),
        JSON.stringify(f.rows.map((r) => [r.seat, r.zones, r.badgeOff, r.badgeDx, r.labelsText])));
      check(tag, 'Purge is out of play: a solid white 2px line after it, a glow, the card DIMMED behind the Hidden-status mist; the Deck is flat (a card back, no stack layers)',
        f.rows.every((r) => r.purgeLine && r.purgeGlow && (!r.purgeFilled || (r.purgeMist && /brightness\(0\.55\)/.test(r.purgeDim))) && r.deckImg && r.deckLayers === 0) && f.rows.some((r) => r.purgeFilled), JSON.stringify(f.rows.map((r) => [r.seat, r.purgeLine, r.purgeGlow, r.purgeFilled, r.purgeMist, r.purgeDim, r.deckImg, r.deckLayers])));
      check(tag, `the opponent's hand is ${hand === 'fan' ? 'a small FAN of backs (3 seats) + the count' : 'ONE back + the count (4 seats)'}`,
        f.rows.every((r) => r.handKind === hand || r.handKind === 'empty') && f.rows.some((r) => r.handKind === hand) && (hand !== 'fan' || f.rows.every((r) => r.fanBacks <= 4)), JSON.stringify(f.rows.map((r) => [r.seat, r.handKind, r.fanBacks])));
      check(tag, 'every row shows the seat\'s Resources (and Credits) as text; the initiative chip shows on the HOLDER only (here: you hold it, so no row has one)', f.rows.every((r) => r.meters && r.chips === 0), JSON.stringify(f.rows.map((r) => [r.seat, r.meters, r.chips])));
      check(tag, 'Zoom is reachable on every row (not under the HUD or another row)', f.zoomOnTop.every(Boolean), JSON.stringify(f.zoomOnTop));
      check(tag, 'Plan / Blast are CONTEXTUAL with a RESERVED slot: when hidden they keep their box (visibility, not display), inside the viewport', f.slot.every((s) => s.w > 20 && s.h > 14 && s.r <= w + 0.5 && s.x >= 0 && (!s.hidden || s.vis === 'hidden')), JSON.stringify(f.slot));
      // The reserved slot, measured both ways on the SAME page: toggling `hidden` must not move anything (the band never shifts when Plan / Blast appear).
      const flip = await page.evaluate(() => {
        const ids = ['swuMobileTakeInit', 'swuPassBtn', 'swuBlastBtn', 'swuPlanBtn'], el = (i) => document.getElementById(i);
        const snap = () => ids.map((i) => { const b = el(i).getBoundingClientRect(); return [Math.round(b.x), Math.round(b.y), Math.round(b.width), Math.round(b.height)].join(','); });
        const was = ['swuBlastBtn', 'swuPlanBtn'].map((i) => el(i).hidden), pile = document.getElementById('myPileRow').getBoundingClientRect();
        el('swuBlastBtn').hidden = false; el('swuPlanBtn').hidden = false; const lit = snap(), litPile = document.getElementById('myPileRow').getBoundingClientRect();
        el('swuBlastBtn').hidden = true; el('swuPlanBtn').hidden = true; const off = snap(), offPile = document.getElementById('myPileRow').getBoundingClientRect();
        ['swuBlastBtn', 'swuPlanBtn'].forEach((i, k) => { el(i).hidden = was[k]; });
        return { same: lit[2] === off[2] && lit[3] === off[3] && (lit[2].split(',')[0]) !== undefined, lit, off, pileMoved: Math.abs(litPile.y - offPile.y) > 0.5 || Math.abs(litPile.x - offPile.x) > 0.5 };
      });
      check(tag, 'toggling Plan / Blast hidden <-> shown moves NO button (same boxes) and not the piles: the band never shifts', flip.lit[2] === flip.off[2] && flip.lit[3] === flip.off[3] && !flip.pileMoved, JSON.stringify(flip));
      check(tag, 'the button reads "Initiative", never Keep / Take', !f.keepTake, JSON.stringify([f.init]));
      if (fxName === '2v2') {
        check(tag, '2v2: your teammate\'s row wears the blue team rim, the other pair the rose one; your mat has the blue rim', f.rows.filter((r) => /is-mate/.test(r.cls)).length === 1 && f.rows.filter((r) => /is-foe/.test(r.cls)).length === 2 && /swu-team/.test(f.cls), JSON.stringify(f.rows.map((r) => [r.seat, r.cls])));
        const rim = await page.evaluate(() => getComputedStyle(document.getElementById('swuMatMine')).boxShadow);
        check(tag, '2v2: YOUR mat\'s rim is the team blue', /90, 169, 230/.test(rim), rim);
      }
      check(tag, 'no page errors', errs.length === 0, errs.join(' | '));
      await browser.close();
    }
  }
  // the OPPONENT holds the initiative: the chip shows on THAT seat's row only; none on yours
  {
    const tag = `${engine} 390x844 (3P, P2 holds initiative)`;
    const { browser, page, errs } = await open(driver, engine, 390, 844, urlFor(g3i2));
    await page.screenshot({ path: join(OUT, `${engine}-3P-p2-initiative.png`) });
    const q = await page.evaluate(() => ({ rows: [...document.querySelectorAll('#swuHomeStrips > .swu-seat-row')].map((r) => [r.dataset.seat, r.querySelectorAll('.swu-sr-init').length]),
      mine: !!document.getElementById('swuMyWho').querySelector('.swu-init-control'), theirs: !!document.getElementById('swuTheirWho').querySelector('.swu-init-control') }));
    check(tag, "P2 holds it: P2's row has the chip, P3's has none, and neither of your name lines does (the Home view has no THEIR band to carry it)", JSON.stringify(q.rows) === JSON.stringify([['2', 1], ['3', 0]]) && !q.mine && !q.theirs, JSON.stringify(q));
    check(tag, 'no page errors', errs.length === 0, errs.join(' | '));
    await browser.close();
  }
  // the matchup view: Zoom a row → their mat; Go back is under the HUD and tappable; the names follow the view; the chip only sits on a band that is its holder's
  for (const [w, h] of SIZES) {
    const tag = `${engine} ${w}x${h} (3P matchup)`;
    const { browser, page, errs } = await open(driver, engine, w, h, urlFor(g3i2));
    await page.click('#swuHomeStrips .swu-seat-row:nth-child(2) .swu-sr-zoom');
    await page.mouse.move(1, 1); await page.evaluate(() => { const c = document.getElementById('cardDetail'); if (c) c.style.display = 'none'; });
    await page.waitForTimeout(engine === 'firefox' ? 3000 : 1500);
    await page.screenshot({ path: join(OUT, `${engine}-${w}x${h}-3P-matchup.png`) });
    const q = await page.evaluate(() => {
      const R = (el) => { const b = el.getBoundingClientRect(); return { x: b.x, y: b.y, w: b.width, h: b.height, r: b.right, b: b.bottom }; };
      const back = document.getElementById('swuGoBack'), hud = document.getElementById('swuSidebar'), br = R(back), e = document.elementFromPoint(br.x + br.w / 2, br.y + br.h / 2);
      return { backVis: getComputedStyle(back).display !== 'none', backBelowHud: br.y >= R(hud).b - 1, backTop: e === back || back.contains(e), homeHidden: getComputedStyle(document.getElementById('swuHomeStrips')).display === 'none',
        their: document.getElementById('swuTheirName').textContent, mine: document.getElementById('swuMyName').textContent, theirMat: getComputedStyle(document.getElementById('swuMatTheirs')).display,
        chipIn: (document.getElementById('swuInitControl').parentNode || {}).id, body: document.body.className };
    });
    check(tag, 'Zoom (row 2 = P3) opens the matchup: their mat shows, the Home rows hide, THEIR band is named P3 and YOURS P1', q.theirMat !== 'none' && q.homeHidden && /P3/.test(q.their) && /P1/.test(q.mine) && !/swu-home/.test(q.body), JSON.stringify(q));
    check(tag, '"Go back" is visible, in the flow UNDER the sticky HUD, and tappable (nothing covers it)', q.backVis && q.backBelowHud && q.backTop, JSON.stringify(q));
    check(tag, "P2 holds initiative but the matchup shows P3: the chip must NOT land on THEIR (P3's) band", q.chipIn !== 'swuTheirWho', JSON.stringify(q));
    check(tag, 'no page errors', errs.length === 0, errs.join(' | '));
    await page.click('#swuGoBack'); await page.waitForTimeout(engine === 'firefox' ? 2500 : 1200);
    const back = await page.evaluate(() => ({ home: /swu-home/.test(document.body.className), rows: document.querySelectorAll('#swuHomeStrips > .swu-seat-row').length }));
    check(tag, 'Go back returns to the Home rows', back.home && back.rows === 2, JSON.stringify(back));
    await browser.close();
  }
  // Always Two is a 4-seat game of 1v1 boards laid out by the table page: it must keep TODAY'S phone markup (no .swu-m2 / .swu-m3), or its leader/base rows move
  {
    const tag = `${engine} 390x844 (Always Two keeps today's phone board)`;
    const { browser, page, errs } = await open(driver, engine, 390, 844, urlFor(gA2) + '&swuEmbed=a2');   // the table page embeds each half as a board with swuEmbed=a2
    const q = await page.evaluate(() => ({ cls: (document.getElementById('swuMobileRoot') || {}).className, centers: !!document.querySelector('.swu-m-centers-row, .swu-m-center'), m3css: !!document.getElementById('swuM3Css'), tray: !!document.getElementById('swuTray') }));
    check(tag, 'a 4-seat Always Two phone half has no .swu-m2 / .swu-m3, no Stage 3 stylesheet and no sheet: today\'s centre rows', q.cls !== undefined && !/swu-m2|swu-m3/.test(q.cls) && q.centers && !q.m3css && !q.tray, JSON.stringify(q));
    check(tag, 'no page errors', errs.length === 0, errs.join(' | '));
    await browser.close();
  }
  // the 2P board is untouched by Stage 3
  {
    const tag = `${engine} 390x844 (2P unchanged)`;
    const { browser, page, errs } = await open(driver, engine, 390, 844, urlFor(g1));
    const q = await page.evaluate(() => ({ cls: document.getElementById('swuMobileRoot').className, strips: getComputedStyle(document.getElementById('swuHomeStrips')).display, m3css: !!document.getElementById('swuM3Css') }));
    check(tag, 'a 2P game stays .swu-m2 only: no .swu-m3, no Stage 3 stylesheet, no Home rows', /swu-m2/.test(q.cls) && !/swu-m3/.test(q.cls) && !q.m3css && q.strips === 'none', JSON.stringify(q));
    check(tag, 'no page errors', errs.length === 0, errs.join(' | '));
    await browser.close();
  }
}
console.log(bad ? `\n${bad} FAILED -> ${OUT}` : `\nall checks passed -> ${OUT}`);
process.exit(finish(total - bad, bad));
