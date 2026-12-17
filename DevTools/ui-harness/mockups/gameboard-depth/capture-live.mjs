/* capture-live.mjs — drive the interactive Tray boards with REAL clicks in each engine, assert each
 * interaction did what it should, and screenshot every state.
 *   node capture-live.mjs [OUT_DIR] [chromium,firefox,webkit]      (run from DevTools/ui-harness/)
 * Prints PASS/FAIL per check; exits 1 if any check failed.
 */
import { chromium, firefox, webkit } from 'playwright';
import { mkdirSync } from 'node:fs';
import path from 'node:path';

const OUT = process.argv[2] || '/tmp/gbtray';
const ENGINES = (process.argv[3] || 'chromium,firefox,webkit').split(',');
const URL = 'http://localhost:3400/TCGEngine/DevTools/ui-harness/mockups/gameboard-depth/index.html?still';
const LAUNCHERS = { chromium, firefox, webkit };
mkdirSync(OUT, { recursive: true });
let failed = 0;

for (const name of ENGINES) {
  const browser = await LAUNCHERS[name].launch();
  const page = await browser.newPage({ viewport: { width: 1700, height: 1200 }, deviceScaleFactor: 1 });
  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
  await page.goto(URL, { waitUntil: 'networkidle' });
  await page.evaluate(() => document.fonts.ready);
  await page.evaluate(async () => {
    document.querySelectorAll('img[loading="lazy"]').forEach((i) => i.setAttribute('loading', 'eager'));
    await Promise.all([...document.images].filter((i) => !i.complete).map((i) => new Promise((r) => { i.onload = i.onerror = r; })));
  });

  // v15 (owner): everything sits INSIDE its seat's playmat. For every visible mat, every visible card,
  // pile, label line and button in the same seat area must lie within the mat's box (3px slack for
  // the 2.5° tilt of an exhausted unit).
  await page.evaluate(() => {
    // v16: the turn pointer for `seat` — in that seat's visible area, in its base colour, on the
    // centre-line side of its base (the bar's side), pointing at it, centred on it.
    window.__turnCheck = (root, seat) => {
      const ind = root.querySelector('.turnind.is-on');
      if (!ind) return { ok: false, why: 'no pointer' };
      const area = ind.parentElement, base = area.querySelector('.lbbase');
      const card = base.querySelector('.lbcard').getBoundingClientRect(), bar = base.querySelector('.hb').getBoundingClientRect(), r = ind.getBoundingClientRect();
      const barBelow = bar.top > card.top, up = ind.classList.contains('turnind--up');
      const want = window.MOCK.seats[seat].color.toLowerCase(), got = getComputedStyle(ind).getPropertyValue('--tc').trim().toLowerCase();
      const res = { seatOk: area.dataset.area === seat, colourOk: got === want, dirOk: up === barBelow,
        sideOk: up ? r.top >= bar.bottom - 1 : r.bottom <= bar.top + 1, centred: Math.abs((r.left + r.right) / 2 - (card.left + card.right) / 2) < 2 };
      res.ok = Object.values(res).every(Boolean);
      return res;
    };
    window.__matContainment = (root) => {
      const vis = (el) => el.getClientRects().length > 0, out = [];
      root.querySelectorAll('.mat').forEach((m) => {
        if (!vis(m)) return;
        const r = m.getBoundingClientRect(), area = m.parentElement;
        area.querySelectorAll('.cardw, .lbcard, .pile__img, .band__who, .band__line, .swu2-btn, .hb, .hand > .h, .rhand > .h').forEach((el) => {
          if (!vis(el)) return;
          const q = el.getBoundingClientRect();
          if (q.left < r.left - 3 || q.right > r.right + 3 || q.top < r.top - 3 || q.bottom > r.bottom + 3)
            out.push(`${area.dataset.area || area.className}: ${el.className}`);
        });
      });
      return out;
    };
  });
  const check = (label, ok, detail = '') => {
    if (!ok) failed++;
    console.log(`${name} ${ok ? 'PASS' : 'FAIL'}  ${label}${detail ? '  — ' + detail : ''}`);
  };
  const B = (i) => page.locator('.board--tray').nth(i);
  const shot = async (i, label) => {
    const el = B(i); await el.scrollIntoViewIfNeeded(); await page.waitForTimeout(120);
    await el.screenshot({ path: path.join(OUT, `${name}-${label}.png`) });
  };
  const freezeAt = (ms) => page.evaluate((t) => document.getAnimations().forEach((a) => { a.pause(); a.currentTime = t; }), ms);
  const vis = (sel, i = 0) => B(i).locator(sel).first().isVisible();
  const reset = (i = 0) => page.evaluate((k) => { const b = document.querySelectorAll('.board--tray')[k]; b.mock.closeFloating(); b.mock.showTray(false); }, i);

  // 1. idle
  await shot(0, 'live-idle');
  // The homepage's `.mark { opacity: 0 }` once hid every unit marker; the Shield must show.
  check('Grogu\'s Shield marker is visible', await B(0).locator('.umark--shield').first().evaluate((m) => getComputedStyle(m).opacity === '1' && m.getBoundingClientRect().width > 10));
  // Every control is the homepage's own: probe the pattern tell (chamfer clip, radius 0, no border).
  const tell = await B(0).evaluate((b) => [...b.querySelectorAll('.swu2-btn, .swu2-tab, .inwrap')].map((el) => {
    const c = getComputedStyle(el); return c.clipPath.startsWith('polygon') && c.borderRadius === '0px' && parseFloat(c.borderTopWidth) === 0; }));
  check('every board control has the homepage tell (chamfer, radius 0, no border)', tell.length > 8 && tell.every(Boolean), `${tell.filter(Boolean).length}/${tell.length}`);
  check('idle: no toast / flyout / tray / badge', !(await vis('.toast')) && !(await vis('.flyout')) && !(await vis('.tray')) && !(await vis('.badge')));

  // The seat band (v10): deck + discard on the hand's line, the hand fitting its track without
  // running into the piles, the actions labelled plainly, Plan / Blast in your band.
  const bandGeo = (i) => B(i).evaluate((b) => [...b.querySelectorAll('.band')].map((band) => {
    const r = (s) => band.querySelector(s).getBoundingClientRect();
    const hand = band.querySelector('.hand, .rhand'), cards = [...hand.querySelectorAll(':scope > .h')];
    const hr = { top: Math.min(...cards.map((c) => c.getBoundingClientRect().top)), bottom: Math.max(...cards.map((c) => c.getBoundingClientRect().bottom)) };
    const lastRight = Math.max(...cards.map((c) => c.getBoundingClientRect().right));
    const piles = r('.piles'), mid = (piles.top + piles.bottom) / 2;
    // direction-free since v13 (the piles moved LEFT of the hand): no card overlaps the piles' box
    const hit = cards.some((c) => { const q = c.getBoundingClientRect(); return q.left < piles.right - 1 && q.right > piles.left + 1 && q.top < piles.bottom && q.bottom > piles.top; });
    return { side: band.className, pilesOnHandLine: mid > hr.top && mid < hr.bottom, handClearsPiles: !hit };
  }));
  const g0 = await bandGeo(0);
  check('both bands: deck + discard on the hand\'s line, hand clears the piles', g0.length === 2 && g0.every((g) => g.pilesOnHandLine && g.handClearsPiles), JSON.stringify(g0));
  // v11: piles carry no label; each count badge sits ON its card, centred, 4–8px off the bottom.
  const badges = await B(0).evaluate((b) => [...b.querySelectorAll('.pile')].map((p) => {
    const img = p.querySelector('.pile__img').getBoundingClientRect(), n = p.querySelector('.pile__n').getBoundingClientRect();
    return { gap: Math.round(img.bottom - n.bottom), off: Math.abs((img.left + img.right) / 2 - (n.left + n.right) / 2), inside: n.top >= img.top && n.left >= img.left && n.right <= img.right, label: !!p.querySelector('.pile__k') };
  }));
  const t0 = await B(0).evaluate((b) => window.__turnCheck(b, 'me'));
  check('turn pointer: yours by default — your base colour, above your bar, pointing down at your base', t0.ok, JSON.stringify(t0));
  await B(0).locator('[data-act="pass"]').click();
  const t1 = await B(0).evaluate((b) => window.__turnCheck(b, 'them'));
  const waiting = await B(0).evaluate((b) => [...b.querySelectorAll('[data-act="pass"], [data-act="takeinit"]')].every((x) => x.classList.contains('is-waiting')));
  check('Pass hands the turn on: their base colour, below their bar, pointing up; your buttons dim', t1.ok && waiting, JSON.stringify(t1));
  await B(0).locator('[data-act="pass"]').click({ force: true });   // aria-disabled: Playwright won't click it unforced
  check('Pass does nothing when it is not your turn', (await B(0).evaluate((b) => window.__turnCheck(b, 'them'))).ok);
  await page.locator('#desk-2p label[for="turn-desk-2p-me"]').click();
  check('the Turn switch gives it back to you', (await B(0).evaluate((b) => window.__turnCheck(b, 'me'))).ok);
  const out2p = await B(0).evaluate((b) => window.__matContainment(b));
  check('desk-2p: every card, pile and control sits inside its seat\'s playmat', out2p.length === 0, out2p.slice(0, 4).join(' | '));
  const nBands = await B(0).locator('.band').count();
  check('piles: no labels; count badge on the card, centred, 4–8px off its bottom', badges.length === nBands * 3
    && badges.every((x) => !x.label && x.inside && x.gap >= 4 && x.gap <= 8 && x.off < 1), JSON.stringify(badges));
  // v11/v12: Initiative + Pass sit on the hand's line; 2P Premier has NO Plan / Blast (3+ seats only).
  const actGeo = await B(0).evaluate((b) => {
    const band = b.querySelector('.band--me'), r = (t) => [...band.querySelectorAll('.swu2-btn')].find((x) => x.textContent.trim() === t).getBoundingClientRect();
    const cards = [...band.querySelectorAll('.hand > .h')].map((c) => c.getBoundingClientRect());
    const top = Math.min(...cards.map((c) => c.top)), bottom = Math.max(...cards.map((c) => c.bottom));
    const I = r('Initiative'), P = r('Pass');
    return { onHandLine: I.top >= top - 1 && I.bottom <= bottom + 1, oneRow: Math.abs(I.top - P.top) < 1 };
  });
  check('2P: Initiative + Pass on the hand\'s line, side by side', Object.values(actGeo).every(Boolean), JSON.stringify(actGeo));
  const labels = await B(0).locator('.band--me .swu2-btn').allTextContents();
  check('2P: your actions read Initiative / Pass only (no Plan / Blast, no Keep / Take)', JSON.stringify(labels.map((t) => t.trim())) === JSON.stringify(['Initiative', 'Pass']), labels.join(','));
  // v13: your band is three lines — You / Resources / Credits; name + initiative; Purge · Discard · Deck —
  // with the hand to the right of the piles across the lower two, and theirs is the vertical mirror.
  const v13 = await B(0).evaluate((b) => {
    const R = (el) => el.getBoundingClientRect(), mid = (r) => (r.top + r.bottom) / 2;
    const one = (band) => {
      const line = R(band.querySelector('.band__line')), ind = R(band.querySelector('.band__ind'));
      const [res, cred] = [...band.querySelectorAll('.band__line .pips')].map(R);
      const who = R(band.querySelector('.band__who')), pl = [...band.querySelectorAll('.piles > .pile')];
      const order = pl.map((p) => p.dataset.pop).join(',');
      const cards = [...band.querySelectorAll('.hand > .h, .rhand > .h')].map(R);
      const handLeft = Math.min(...cards.map((c) => c.left)), pilesRight = Math.max(...pl.map((p) => R(p).right));
      return { lineLR: ind.right <= res.left && res.right <= cred.left && Math.abs(mid(ind) - mid(res)) < 6,
        order, handRightOfPiles: handLeft >= pilesRight, line: mid(line), who: mid(who), piles: mid(R(pl[0])) };
    };
    const me = one(b.querySelector('.band--me')), them = one(b.querySelector('.band--them'));
    const I = R([...b.querySelectorAll('.band--me .swu2-btn')].find((x) => x.textContent.trim() === 'Initiative'));
    return { me, them, meStack: me.line < me.who && me.who < me.piles, themMirror: them.piles < them.who && them.who < them.line,
      initLevelWithName: Math.abs(mid(I) - me.who) < 24 };
  });
  check('v13: You · Resources · Credits read left to right on one line (both bands)', v13.me.lineLR && v13.them.lineLR, JSON.stringify([v13.me.lineLR, v13.them.lineLR]));
  check('v13: piles read Purge · Discard · Deck', v13.me.order === 'purge,discard,deck' && v13.them.order === 'purge,discard,deck', v13.me.order);
  check('v13: your band stacks line → name → piles; theirs mirrors it', v13.meStack && v13.themMirror, JSON.stringify(v13));
  check('v13: the hand sits right of the piles; Initiative level with your name', v13.me.handRightOfPiles && v13.them.handRightOfPiles && v13.initLevelWithName);
  // v14: a solid white line between Purge and Discard, in the gap, as tall as the pile — every board.
  const sep = await B(0).evaluate((b) => [...b.querySelectorAll('.piles')].map((ps) => {
    const pu = ps.querySelector('.pile--purge'), di = ps.querySelector('.pile--discard'), a = getComputedStyle(pu, '::after');
    const r = pu.getBoundingClientRect(), d = di.getBoundingClientRect(), w = parseFloat(a.width), x = r.right - parseFloat(a.right) - w / 2;
    return a.content !== 'none' && a.backgroundColor === 'rgb(255, 255, 255)' && w >= 1 && x > r.right && x < d.left && Math.abs(parseFloat(a.height) - r.height) < 1;
  }));
  check('v14: a solid white line separates Purge from Discard on every board', sep.length > 0 && sep.every(Boolean), JSON.stringify(sep));
  await B(0).locator('.near [data-pop="purge"]').click();
  check('Purge opens: your 1 purged card', (await B(0).locator('.mpop .panel__title').textContent()).includes('purged') && (await B(0).locator('.mpop .mcard').count()) === 1);
  await B(0).locator('.far [data-pop="purge"]').click();
  check('their empty Purge opens and says so', (await B(0).locator('.mpop').textContent()).includes('Nothing purged') && (await B(0).locator('.mpop .mcard').count()) === 0);
  await page.keyboard.press('Escape');

  // 2. the temporary events, frozen mid-life for the picture
  await B(0).scrollIntoViewIfNeeded();
  await page.click('.mockwrap >> nth=0 >> [data-sim="play"]');
  await page.click('.mockwrap >> nth=0 >> [data-sim="chat"]');
  await freezeAt(1100);
  await shot(0, 'live-events');
  check('events: flyout + toast showing, badge = 1', (await vis('.flyout')) && (await vis('.toast')) && (await B(0).locator('.badge').textContent()) === '1');
  // and they really go away on their own
  await page.evaluate(() => document.getAnimations().forEach((a) => a.play()));
  await page.mouse.move(5, 5);
  await page.waitForTimeout(4700);
  check('events: flyout and toast gone after their lifetimes, badge stays', !(await vis('.flyout')) && !(await vis('.toast')) && (await vis('.badge')));

  // 3. discard popups
  await B(0).locator('.far [data-pop="discard"]').click();
  check('their discard opens with 3 cards, top first', (await vis('.mpop')) && (await B(0).locator('.mpop .mcard').count()) === 3
    && (await B(0).locator('.mpop .mcard').first().getAttribute('data-card')) === 'JTL_175');
  await shot(0, 'live-discard-them');
  await B(0).locator('.far [data-pop="discard"]').click();
  check('second click on the same pile closes it', !(await vis('.mpop')));
  await B(0).locator('.near [data-pop="discard"]').click();
  check('your discard opens with 2 cards', (await B(0).locator('.mpop .mcard').count()) === 2);
  await shot(0, 'live-discard-me');

  // 4. resources
  await B(0).locator('.near [data-pop="resources"]').click();
  check('your resources: 5 face-up + 3 credits', (await B(0).locator('.mpop .rcard:not(.rcard--credit)').count()) === 5
    && (await B(0).locator('.mpop .rcard--credit').count()) === 3);
  check('your resources: 2 exhausted, shown by dim + tilt, and no state labels or .btn frames',
    (await B(0).locator('.mpop .rcard.is-exhausted').count()) === 2
    && (await B(0).locator('.mpop .rstate, .mpop .btn').count()) === 0
    && (await B(0).locator('.mpop .rcard.is-exhausted').first().evaluate((el) => getComputedStyle(el).transform !== 'none')));
  await shot(0, 'live-res-me');
  await B(0).locator('.far [data-pop="resources"]').click();
  const theirRes = await B(0).locator('.mpop .rcard:not(.rcard--credit) img').evaluateAll((imgs) => imgs.map((i) => i.src));
  check('their resources: 5 face DOWN + 1 credit', theirRes.length === 5 && theirRes.every((s) => s.includes('CardBacks'))
    && (await B(0).locator('.mpop .rcard--credit').count()) === 1);
  await shot(0, 'live-res-them');

  // 5. zoom from inside a popup, then close
  await B(0).locator('.mpop .rcard--credit').first().click();
  check('card in a popup zooms', await vis('.mzoom'));
  await shot(0, 'live-zoom');
  await B(0).locator('.mzoom').click();
  check('click closes the zoom', !(await vis('.mzoom')));
  await page.keyboard.press('Escape');
  check('Esc closes the popup', !(await vis('.mpop')));
  await B(0).locator('.lbcard').first().click();
  check('leader zooms landscape', await B(0).locator('.mzoom__card.is-land').isVisible());
  await page.keyboard.press('Escape');

  // 6. deck + their hand
  await B(0).locator('.far .rhand').click();
  check('their hand popup says 5, hidden', (await B(0).locator('.mpop').textContent()).includes('5'));
  await B(0).locator('.near [data-pop="deck"]').click();
  check('deck popup shows 38', (await B(0).locator('.mpop').textContent()).includes('38'));
  await page.keyboard.press('Escape');

  // 7. HUD menus
  await B(0).locator('[data-act="undomenu"]').click();
  check('undo menu opens', (await vis('.mmenu')) && (await B(0).locator('.mmenu').textContent()).includes('Undo Phase'));
  await shot(0, 'live-undomenu');
  await B(0).locator('[data-act="settings"]').click();
  check('settings opens (and replaces the undo menu)', (await B(0).locator('.mmenu--settings').isVisible()));
  await shot(0, 'live-settings');
  await B(0).locator('.mset:has([data-set="hb"]) label[for$="-off"]').click();
  check('settings: health bars toggle off (.seg Off)', !(await vis('.hb')));
  await B(0).locator('.mset:has([data-set="hb"]) label[for$="-on"]').click();
  check('settings: health bars back on', await vis('.hb'));
  await page.keyboard.press('Escape');

  // 8. tray: open clears the badge; filter; send
  await B(0).locator('.chatbtn').click();
  check('tray opens and clears the badge', (await vis('.tray')) && !(await vis('.badge')));
  await B(0).locator('.tray__log').evaluate((l) => { l.scrollTop = l.scrollHeight; });
  await shot(0, 'live-tray');
  await B(0).locator('.swu2-tab[data-filter="chat"]').click();
  check('Chat tab is the selected tab', (await B(0).locator('.swu2-tab[data-filter="chat"]').getAttribute('aria-selected')) === 'true');
  const shown = await B(0).locator('.tray__log > p').evaluateAll((ps) => ps.filter((p) => getComputedStyle(p).display !== 'none').map((p) => p.className));
  check('Chat filter shows only chat lines', shown.length > 0 && shown.every((c) => c.includes('say')), `${shown.length} shown`);
  await B(0).locator('.swu2-tab[data-filter="all"]').click();
  await B(0).locator('.chatbar input').fill('gl hf, again');
  await B(0).locator('.chatbar button').click();
  check('Send posts your line', (await B(0).locator('.tray__log > p.say').last().textContent()).includes('gl hf, again'));
  await page.click('.mockwrap >> nth=0 >> [data-sim="chat"]');
  check('chat while tray open: no toast, no badge', !(await vis('.toast')) && !(await vis('.badge')));

  // 9. dock on the same board
  await B(0).locator('[data-act="dock"]').click();
  await page.waitForTimeout(150);
  const fit = await B(0).evaluate((b) => {
    const rail = b.querySelector('.near > .band').getBoundingClientRect();
    const units = [...b.querySelectorAll('.near .u')].map((u) => u.getBoundingClientRect().bottom);
    const tray = b.querySelector('.tray').getBoundingClientRect(), board = b.getBoundingClientRect();
    return { lowest: Math.max(...units), railTop: rail.top, trayLeft: tray.left - board.left, trayH: tray.height };
  });
  check('docked: units clear the band, tray is the right column', fit.lowest <= fit.railTop + 1 && fit.trayLeft > 1280 && fit.trayH > 900,
    JSON.stringify(fit));
  const gd = await bandGeo(0);
  check('docked: hand re-solved, still clears the piles', gd.every((g) => g.pilesOnHandLine && g.handClearsPiles), JSON.stringify(gd));
  await shot(0, 'live-docked');
  await B(0).locator('[data-act="dock"]').click();
  check('Float returns to the tray layout', !(await B(0).evaluate((b) => b.classList.contains('is-docked'))));
  await reset(0);

  // 10. Enter opens chat with the cursor in the box
  await B(0).hover({ position: { x: 600, y: 470 } });
  await page.evaluate(() => document.activeElement && document.activeElement.blur());
  await page.keyboard.press('Enter');
  check('Enter opens the tray focused on the message box', (await vis('.tray')) && (await page.evaluate(() => document.activeElement.matches('.chatbar input'))));
  await page.keyboard.press('Escape'); await page.keyboard.press('Escape');
  check('Esc closes the tray', !(await vis('.tray')));

  // 11. THE OTHER FIVE MOCKS (v12): switch to each, then the checks every mock must pass, plus
  // the multiplayer ones (Home tiles on / off, Zoom in / Home) and the phone ones (frame, sheets).
  const MOCKS = [['desk-3p', 'desk', ['them', 'p3']], ['desk-4p', 'desk', ['them', 'p3', 'p4']],
    ['mob-2p', 'phone', ['them']], ['mob-3p', 'phone', ['them', 'p3']], ['mob-4p', 'phone', ['them', 'p3', 'p4']],
    ['desk-2v2', 'desk', ['them', 'p3', 'p4']], ['mob-2v2', 'phone', ['them', 'p3', 'p4']]];
  for (const [key, dev, opps] of MOCKS) {
    const W = `#${key}`, BD = `${W} .board--tray`;
    const multi = opps.length > 1, phone = dev === 'phone';
    await page.click(`[data-show="${key}"]`);
    await page.waitForTimeout(200);
    const bd = page.locator(BD);
    await bd.scrollIntoViewIfNeeded();
    const tshot = async (label) => { await page.waitForTimeout(120); await bd.screenshot({ path: path.join(OUT, `${name}-${key}-${label}.png`) }); };
    const setHome = (on) => page.evaluate(([s, o]) => document.querySelector(s).mock.setHome(o), [BD, on]);
    const views = multi ? [false, true] : [false];      // table, then Home tiles
    for (const home of views) {
      if (multi) await setHome(home);
      const tag = home ? 'home' : 'table';
      await tshot(tag);
      // geometry every view must hold
      const geo = await page.evaluate((s) => {
        const b = document.querySelector(s), vis = (el) => el.getClientRects().length > 0;
        const scroller = b.querySelector('.ph-scroll') || b;
        const hOverflow = scroller.scrollWidth - scroller.clientWidth;
        const bands = [...b.querySelectorAll('.band')].filter(vis).map((band) => {
          const hand = band.querySelector('.hand, .rhand'), piles = band.querySelector('.piles');
          if (!hand || !piles) return true;
          const p = piles.getBoundingClientRect();
          return ![...hand.querySelectorAll(':scope > .h')].some((c) => { const q = c.getBoundingClientRect();
            return q.left < p.right - 1 && q.right > p.left + 1 && q.top < p.bottom && q.bottom > p.top; });
        });
        const clipped = [...b.querySelectorAll('.tbl .arenas > .field')].filter(vis).filter((f) => f.scrollHeight > f.clientHeight + 1).length;
        const me = [...b.querySelectorAll('.band--me, .band--pme, .handrow4')].find(vis);
        const acts = me ? [...me.querySelectorAll('.swu2-btn')].filter((x) => getComputedStyle(x).visibility !== 'hidden').map((x) => x.textContent.trim()) : [];
        // rulings 2026-12-17: only the HOLDER shows an initiative chip; a 4P opponent's hand is ONE back + badge
        const chips = [...b.querySelectorAll('.tbl .init, .tbl .init--ghost')].filter(vis).filter((x) => getComputedStyle(x).display !== 'none');
        const oneBack = [...b.querySelectorAll('.tbl .band--compact .rhand')].filter(vis).map((r) => [...r.querySelectorAll('.h')].filter(vis).length === 1 && !!r.querySelector('.pile__n'));
        const matUnderHandrow = (() => { const hr = b.querySelector('.handrow4'); if (!hr || !vis(hr)) return null; const q = hr.getBoundingClientRect();
          return [...b.querySelectorAll('.tbl .mat')].filter(vis).some((m) => { const r = m.getBoundingClientRect(); return r.bottom > q.top + 2 && r.top < q.bottom - 2; }); })();
        return { hOverflow, handsClear: bands.every(Boolean), clipped, acts, chips: chips.length, oneBack, matUnderHandrow };
      }, BD);
      check(`${key} ${tag}: no sideways overflow`, geo.hOverflow <= 1, `${geo.hOverflow}px`);
      for (const seat of ['me', ...opps]) {
        await page.locator(`${W} label[for="turn-${key}-${seat}"]`).click();
        const t = await page.evaluate(([s, st]) => window.__turnCheck(document.querySelector(s), st), [BD, seat]);
        check(`${key} ${tag}: turn pointer for ${seat} — its base colour, its bar's side, pointing at its base`, t.ok, JSON.stringify(t));
      }
      await page.locator(`${W} label[for="turn-${key}-me"]`).click();
      const outside = await page.evaluate((s) => window.__matContainment(document.querySelector(s)), BD);
      check(`${key} ${tag}: every card, pile and control sits inside its seat's playmat`, outside.length === 0, outside.slice(0, 4).join(' | '));
      check(`${key} ${tag}: every hand clears its piles`, geo.handsClear);
      if (!phone && !home) check(`${key} table: no unit cut off in any arena`, geo.clipped === 0, `${geo.clipped} clipped`);
      check(`${key} ${tag}: actions are Initiative / Pass, Plan / Blast hidden until available`, JSON.stringify(geo.acts) === JSON.stringify(['Initiative', 'Pass']), geo.acts.join(','));
      if (multi && !phone && !home) {
        const slot = async () => page.evaluate((s) => { const b = [...document.querySelectorAll(`${s} .band--me .plan-btn, ${s} .handrow4 .plan-btn`)].filter((x) => x.getClientRects().length).map((x) => { const r = x.getBoundingClientRect(); return [Math.round(r.left), Math.round(r.top), Math.round(r.width), Math.round(r.height)]; }); return JSON.stringify(b); }, BD);
        const before = await slot();
        await page.locator(`${W} label[for="plan-${key}-on"]`).click();
        const shown = await page.evaluate((s) => [...document.querySelectorAll(`${s} .plan-btn`)].filter((x) => x.getClientRects().length && getComputedStyle(x).visibility === 'visible').map((x) => x.textContent.trim()), BD);
        check(`${key}: Plan / Blast switch lights Plan + Blast, in the slot reserved for them (nothing shifts)`, shown.join() === 'Plan,Blast' && before === (await slot()) && before !== '[]', `${shown} ${before}`);
        await page.locator(`${W} label[for="plan-${key}-off"]`).click();
      }
      if (multi && !home) {
        check(`${key} ${tag}: only the initiative holder shows the chip`, geo.chips === 1, `${geo.chips} chips`);
        if (opps.length === 3) check(`${key} ${tag}: every 4P opponent hand is ONE back with a count badge`, geo.oneBack.length === 3 && geo.oneBack.every(Boolean), JSON.stringify(geo.oneBack));
        if (opps.length === 3 && !phone) check(`${key} table: your hand has its own row — no mat runs under it`, geo.matUnderHandrow === false, String(geo.matUnderHandrow));
      }
      if (key === 'desk-2v2' && !home) {
        const labels = await page.evaluate((s) => [...document.querySelectorAll(`${s} .band--compact .band__ind`)].filter((x) => x.getClientRects().length).map((x) => x.textContent.trim()).join(','), BD);
        check(`${key}: bands read You / Teammate / Opponent×2 (teammate beside you)`, ['Teammate'].every((t) => labels.includes(t)) && (labels.match(/Opponent/g) || []).length === 2, labels);
      }
      // every opponent's discard opens, from THIS view, and says whose it is
      for (const o of opps) {
        const pileSel = `${BD} [data-pop="discard"][data-seat="${o}"]`;
        const pl = page.locator(pileSel).filter({ visible: true }).first();
        if (!(await pl.count())) { check(`${key} ${tag}: ${o} discard reachable`, false, 'no visible pile'); continue; }
        await pl.click();
        const title = await page.locator(`${BD} .mpop .panel__title`).textContent().catch(() => '');
        const want = await page.evaluate((o) => window.MOCK.seats[o].name, o);
        check(`${key} ${tag}: ${o}'s discard opens as ${want}'s`, (await page.locator(`${BD} .mpop`).isVisible()) && title.includes(want), title);
        if (phone) {
          const sheet = await page.evaluate((s) => { const b = document.querySelector(s).getBoundingClientRect(), r = document.querySelector(`${s} .mpop`).getBoundingClientRect();
            return r.left >= b.left && r.right <= b.right + 1 && Math.abs(b.bottom - 8 - r.bottom) < 2; }, BD);
          check(`${key} ${tag}: the popup is a bottom sheet inside the phone`, sheet);
        }
        await page.keyboard.press('Escape');
      }
    }
    if (multi) {
      // Home tiles: the toggle above the board, then Zoom in on the last opponent, then Home.
      await page.locator(`${W} label[for="home-${key}-on"]`).click();
      const tiles = await page.locator(`${BD} .tile`).filter({ visible: true }).count();
      check(`${key}: Home tiles toggle on shows ${opps.length} tiles, hides the table`, tiles === opps.length && !(await page.locator(`${BD} .tbl`).isVisible()), `${tiles} tiles`);
      const last = opps[opps.length - 1];
      await page.locator(`${BD} [data-act="zoom"][data-seat="${last}"]`).click();
      const z = await page.evaluate(([s, o]) => { const b = document.querySelector(s), vis = (el) => el && el.getClientRects().length > 0;
        return { zoom: vis(b.querySelector(`.zoomv[data-zoom="${o}"]`)), strip: vis(b.querySelector('.strip, .pstrip')), back: vis(b.querySelector('.zoomback')) }; }, [BD, last]);
      check(`${key}: Zoom in shows ${last}'s board and a Home button, hides the tiles`, z.zoom && !z.strip && z.back, JSON.stringify(z));
      await tshot('zoom');
      await page.locator(`${BD} [data-act="home"]`).click();
      check(`${key}: Home returns to the tiles`, (await page.locator(`${BD} .tile`).filter({ visible: true }).count()) === opps.length);
      // the same switch lives in Settings as "Home Panels Layout"
      await page.locator(`${BD} [data-act="settings"]`).click();
      check(`${key}: Settings has "Home Panels Layout"`, (await page.locator(`${BD} .mmenu--settings`).textContent()).includes('Home Panels Layout'));
      await page.locator(`${BD} .mset:has([data-set="home"]) label[for$="-off"]`).click();
      check(`${key}: Settings → Home Panels Layout Off shows the table`, (await page.locator(`${BD} .tbl`).isVisible()) && !(await page.locator(`${BD} .homev`).isVisible()));
      check(`${key}: …and the toggle above the board follows it`, await page.locator(`#home-${key}-off`).isChecked());
      await page.keyboard.press('Escape');
      await setHome(phone);                          // leave each mock in its default
    } else {
      await page.locator(`${BD} [data-act="settings"]`).click();
      check(`${key}: 2P Settings has no Home Panels Layout`, !(await page.locator(`${BD} .mmenu--settings`).textContent()).includes('Home Panels'));
      await page.keyboard.press('Escape');
    }
    // the flyout appears for an opponent OF THIS MOCK, inside the board, and the toast fires
    await page.click(`${W} [data-sim="play"]`);
    await page.click(`${W} [data-sim="chat"]`);
    await freezeAt(1100);
    const fly = await page.evaluate(([s, ops]) => { const b = document.querySelector(s), f = b.querySelector('.flyout'), r = f.getBoundingClientRect(), br = b.getBoundingClientRect();
      const who = f.querySelector('.flyout__k b').textContent, names = ops.map((o) => window.MOCK.seats[o].name);
      return { inside: r.left >= br.left && r.right <= br.right + 1 && r.top >= br.top && r.bottom <= br.bottom + 1, who, ok: names.includes(who), toast: b.querySelector('.toast').getClientRects().length > 0 }; }, [BD, opps]);
    check(`${key}: flyout names one of this mock's opponents and sits inside the board; toast shows`, fly.inside && fly.ok && fly.toast, JSON.stringify(fly));
    await tshot('events');
    await page.evaluate(() => document.getAnimations().forEach((a) => a.play()));
    if (phone) {
      await page.locator(`${BD} .chatbtn`).click();
      await page.waitForTimeout(300);            // the tray slides in from 14px over 180ms
      const tr = await page.evaluate((s) => { const b = document.querySelector(s).getBoundingClientRect(), r = document.querySelector(`${s} .tray`).getBoundingClientRect();
        return r.left >= b.left && r.right <= b.right + 1 && r.bottom <= b.bottom + 1 && !document.querySelector(`${s} [data-act="dock"]`); }, BD);
      check(`${key}: the tray is a sheet inside the phone, with no Dock`, tr);
      await tshot('tray');
      await page.evaluate((s) => document.querySelector(s).mock.showTray(false), BD);
    }
  }

  check('no page errors', errors.length === 0, errors.slice(0, 3).join(' | '));
  await browser.close();
}
console.log(failed ? `\n${failed} FAILED` : '\nall checks passed', '->', OUT);
process.exit(failed ? 1 : 0);
