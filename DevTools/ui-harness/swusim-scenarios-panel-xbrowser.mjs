// Scenario objective panel (in-game) — Chromium + Firefox + WebKit, desktop (1440x900) and phone (390x844, forced mobile layout).
// Spec: docs/superpowers/specs/2026-12-15-swusim-scenarios-design.md. Plan Task 7.
//
// Games are created through the REAL JoinQueue API (a scenario game, and an ordinary Arenabot game as the control), then opened:
//   • the scenario game shows a "Scenario" panel: its title and one line per rule ("Defeat your opponent's base.");
//   • the ordinary game shows NO panel and its sidebar is unchanged;
//   • the panel sits inside the viewport, its text is not clipped, and the game log / chat composer stay visible below it;
//   • collapsing it (a native <details>) hides the rule lines and keeps the title;
//   • a SPECTATOR sees it too.
// Saves screenshots — geometry cannot see a screenshot. Created game names are printed so they can be cleaned up.
// Usage: node swusim-scenarios-panel-xbrowser.mjs [BASE]   ENGINES=chromium,firefox,webkit   OUT=/tmp
import { chromium, firefox, webkit } from 'playwright';

const BASE = process.argv[2] || 'http://localhost:3400/TCGEngine/';
const OUT  = process.env.OUT || '/tmp';
const ALL = { chromium, firefox, webkit };
const ENGINES = Object.entries(ALL).filter(([n]) => !process.env.ENGINES || process.env.ENGINES.split(',').includes(n));
const LAYOUTS = [['desktop', { width: 1440, height: 900 }, false], ['phone', { width: 390, height: 844 }, true]];
const ID = 'ep3-anakin-vs-dooku';
const TITLE = 'Episode 3: Anakin vs Dooku';
const CONTROL_DECK = `Leader
1 SOR_009
Base
1 SOR_022
Deck
${['095', '098', '240', '239', '243', '116', '113', '108', '124', '123', '127', '103', '120', '121', '237', '225', '228'].map((n) => '3 SOR_' + n).join('\n')}`;

let allOk = true;
const results = [];
const created = [];
const ok = (name, cond, extra = '') => { if (!cond) allOk = false; results.push([name, !!cond, extra]); };

async function createGame(request, extra) {
  const r = await request.post(BASE + 'APIs/Lobbies/JoinQueue.php', { form: { rootName: 'SWUSim', format: 'botpractice', queueType: 'bo1', ...extra } });
  const g = await r.json();
  if (g.gameName) created.push(g.gameName);
  return g;
}
async function openGame(ctx, g, seat, mobile) {
  if (g.authKey) await ctx.addCookies([{ name: 'lastAuthKey', value: g.authKey, url: BASE }]);
  const page = await ctx.newPage();
  await page.goto(`${BASE}NextTurn.php?gameName=${g.gameName}&playerID=${seat}&folderPath=SWUSim${mobile ? '&swuLayout=mobile' : ''}`, { waitUntil: 'domcontentloaded' });
  await page.waitForFunction(() => typeof window.SubmitInput === 'function', null, { timeout: 30000 });
  await page.waitForTimeout(1500);
  return page;
}
const box = (page, sel) => page.evaluate((s) => {
  const el = document.querySelector(s);
  if (!el) return null;
  const r = el.getBoundingClientRect();
  const cs = getComputedStyle(el);
  return { x: r.x, y: r.y, w: r.width, h: r.height, right: r.right, bottom: r.bottom, shown: cs.display !== 'none' && cs.visibility !== 'hidden' && r.width > 0 && r.height > 0,
           clipped: el.scrollWidth > el.clientWidth + 1 };
}, sel);

for (const [engineName, engine] of ENGINES) {
  const browser = await engine.launch();
  try {
    for (const [layout, viewport, mobile] of LAYOUTS) {
      const tag = `${engineName}/${layout}`;
      const ctx = await browser.newContext({ viewport });
      const sc = await createGame(ctx.request, { scenarioId: ID });
      ok(`${tag}: created a scenario game`, !!sc.success && !!sc.gameName, JSON.stringify(sc.message || ''));
      if (!sc.gameName) { await ctx.close(); continue; }
      const page = await openGame(ctx, sc, 1, mobile);

      // The game must actually START: Anakin's leader art is on the board and the opening hand was drawn. (2026-12-16: a fatal in the state
      // endpoint left every game page an EMPTY board while this harness's panel checks still passed.)
      await page.waitForFunction(() => /opening hand of 6 cards|go first/i.test(document.body.innerText), null, { timeout: 15000 }).catch(() => {});
      const started = await page.evaluate(() => ({ leader: !!document.querySelector('img[src*="TWI_012"]'), log: /opening hand of 6 cards|go first/i.test(document.body.innerText) }));   // the roll is random: the bot won it (hand drawn) or the human chooses (Go first / Go second)
      ok(`${tag}: the game started (Anakin on the board, opening hand drawn)`, started.leader && started.log, JSON.stringify(started));
      // The mulligan prompt is modal and blocks clicks on the board: answer it (NO) before touching the panel.
      for (const label of [/^Go first$/i, /^NO$/i]) {   // initiative choice first (if the human won the roll), then the mulligan
        const btn = page.locator('button, div, span').filter({ hasText: label }).last();
        if (await btn.isVisible().catch(() => false)) { await btn.click({ timeout: 3000 }).catch(() => {}); await page.waitForTimeout(1200); }
      }
      const panel = await box(page, '#swuScenarioPanel');
      ok(`${tag}: the scenario game shows the panel`, !!panel && panel.shown, JSON.stringify(panel));
      // Desktop starts open; a phone starts collapsed (the strip is tight). Either way a click toggles it.
      const startOpen = await page.evaluate(() => { const d = document.getElementById('swuScenarioPanel'); return d ? d.open : null; });
      ok(`${tag}: it starts ${mobile ? 'collapsed' : 'open'}`, startOpen === !mobile, String(startOpen));
      const rule = page.locator('#swuScenarioPanel li').first();
      const chat0 = await box(page, '#swuChatMount');
      ok(`${tag}: the chat composer is shown`, !!chat0 && chat0.shown, JSON.stringify(chat0));
      if (!startOpen) { await page.evaluate(() => document.querySelector('#swuScenarioPanel > summary').click()); await page.waitForTimeout(250); }
      const text = await page.locator('#swuScenarioPanel').innerText({ timeout: 2000 }).catch(() => '');
      ok(`${tag}: it names the scenario`, text.includes(TITLE), text);
      const pcr = await page.evaluate(() => { const t = document.querySelector('#swuScenarioPanel .swu-scn__title'), c = document.querySelector('#swuScenarioPanel .swu-scn__credit');
        if (!c) return null; const lum = (col) => { const cv = document.createElement('canvas'); cv.width = cv.height = 1; const g = cv.getContext('2d', { willReadFrequently: true }); g.fillStyle = '#000'; g.fillStyle = col; g.fillRect(0, 0, 1, 1); const d = g.getImageData(0, 0, 1, 1).data; return (0.2126 * d[0] + 0.7152 * d[1] + 0.0722 * d[2]) * (d[3] / 255); };   // alpha counts: an rgba() ink is dimmer over the dark panel
        return { text: c.textContent.trim(), titleLum: Math.round(lum(getComputedStyle(t).color)), creditLum: Math.round(lum(getComputedStyle(c).color)), titleW: getComputedStyle(t).fontWeight, creditW: getComputedStyle(c).fontWeight }; });
      ok(`${tag}: the panel credits the designer, dimmer than the title`, !!pcr && pcr.text === 'designed by Mobyus1' && pcr.creditLum < pcr.titleLum - 40 && Number(pcr.creditW) < Number(pcr.titleW), JSON.stringify(pcr));
      ok(`${tag}: it states the objective`, text.includes("Defeat your opponent's base."), text);
      ok(`${tag}: the rule line is visible when open`, await rule.isVisible().catch(() => false));
      const open = await box(page, '#swuScenarioPanel');
      if (open) {
        ok(`${tag}: it sits inside the viewport`, open.x >= 0 && open.right <= viewport.width + 1 && open.y >= 0 && open.bottom <= viewport.height, JSON.stringify(open));
        ok(`${tag}: its text is not clipped`, !open.clipped, JSON.stringify(open));
      }
      // The chat composer must stay reachable below it.
      const chat = await box(page, '#swuChatMount');
      ok(`${tag}: the chat composer is still shown with the panel open`, !!chat && chat.shown, JSON.stringify(chat));
      ok(`${tag}: opening the panel does not move the composer`, !!chat && !!chat0 && Math.abs(chat.y - chat0.y) < 1, `${chat0 && chat0.y} -> ${chat && chat.y}`);
      await page.screenshot({ path: `${OUT}/scenarios-${engineName}-${layout}-panel.png` });

      // Collapsing keeps the title and hides the rule lines.
      await page.evaluate(() => document.querySelector('#swuScenarioPanel > summary').click());
      await page.waitForTimeout(250);
      const isOpen = await page.evaluate(() => { const d = document.getElementById('swuScenarioPanel'); return d ? d.open : null; });
      ok(`${tag}: a click collapses it (rule lines hide)`, isOpen === false && !(await rule.isVisible().catch(() => true)), String(isOpen));
      ok(`${tag}: …and the title is still shown`, (await page.locator('#swuScenarioPanel').innerText({ timeout: 2000 }).catch(() => '')).includes(TITLE));
      await page.close();

      // SPECTATOR: no seat, no auth key.
      const specCtx = await browser.newContext({ viewport });
      const spec = await openGame(specCtx, { gameName: sc.gameName }, 3, mobile).catch(() => null);
      if (spec) {
        const sp = await box(spec, '#swuScenarioPanel');
        ok(`${tag}: a spectator sees the panel too`, !!sp && sp.shown, JSON.stringify(sp));
        await spec.close();
      } else ok(`${tag}: a spectator can open the game`, false);
      await specCtx.close();

      // CONTROL: an ordinary Arenabot game has no panel.
      const ctl = await createGame(ctx.request, { deckLink: CONTROL_DECK, deckLink2: CONTROL_DECK });
      ok(`${tag}: created the control game`, !!ctl.success && !!ctl.gameName, JSON.stringify(ctl.message || ''));
      if (ctl.gameName) {
        const cp = await openGame(ctx, ctl, 1, mobile);
        ok(`${tag}: an ordinary Arenabot game has NO scenario panel`, (await cp.locator('#swuScenarioPanel').count()) === 0);
        await cp.close();
      }
      await ctx.close();
    }
  } finally { await browser.close(); }
}

for (const [n, c, x] of results) console.log(`${c ? 'PASS' : 'FAIL'}: ${n}${x && !c ? '  ' + x : ''}`);
console.log('GAMES_CREATED:' + created.join(','));
console.log(allOk ? 'ALL PASS' : 'FAILURES');
process.exit(allOk ? 0 : 1);
