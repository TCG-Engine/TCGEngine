// Scenarios picker (Fun Formats → Scenarios) — Chromium + Firefox + WebKit, desktop (1440x900) and phone (390x844).
// Spec: docs/superpowers/specs/2026-12-15-swusim-scenarios-design.md. Plan Task 3.
//
// Checks, logged in as claudebot1:
//   • Fun Formats offers a "Scenarios" choice, with its note shown only once picked;
//   • Continue opens the Scenarios setup, listing "Episode 3: Anakin vs Dooku" with its blurb and leader art;
//   • Start is refused until a scenario is picked;
//   • Start posts format=botpractice, scenarioId=<id>, cardPool=open and NO deck links (the server supplies the decks);
//   • (JoinQueue is intercepted and answered with a refusal, so no game is created by this run.)
// Saves screenshots — geometry cannot see a screenshot.
// Usage: node swusim-scenarios-picker-xbrowser.mjs [BASE]   ENGINES=chromium,firefox,webkit   OUT=/tmp
import { chromium, firefox, webkit } from 'playwright';

const BASE = process.argv[2] || 'http://localhost:3400/TCGEngine/';
const MENU = BASE + 'SharedUI/Sites/SWUSim/MainMenu.php';
const OUT  = process.env.OUT || '/tmp';
const ALL = { chromium, firefox, webkit };
const ENGINES = Object.entries(ALL).filter(([n]) => !process.env.ENGINES || process.env.ENGINES.split(',').includes(n));
const LAYOUTS = [['desktop', { width: 1440, height: 900 }], ['phone', { width: 390, height: 844 }]];
const ID = 'ep3-anakin-vs-dooku';

let allOk = true;
const results = [];
const ok = (name, cond, extra = '') => { if (!cond) allOk = false; results.push([name, !!cond, extra]); };

async function login(page) {
  await page.goto(BASE + 'SharedUI/LoginPage.php', { waitUntil: 'domcontentloaded' });
  await page.fill('input[name="userID"]', 'claudebot1');
  await page.fill('input[name="password"]', 'pass');
  await Promise.all([page.waitForNavigation({ waitUntil: 'load' }).catch(() => {}), page.click('button[type="submit"]')]);
}
const shown = (page, sel) => page.evaluate((s) => {
  const el = document.querySelector(s);
  return !!el && !el.hidden && getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().width > 0;
}, sel);
const openDialog = (page) => page.evaluate(() => { const d = document.querySelector('dialog.setup[open]'); return d ? d.id : null; });

for (const [engineName, engine] of ENGINES) {
  const browser = await engine.launch();
  try {
    for (const [layout, viewport] of LAYOUTS) {
      const ctx = await browser.newContext({ viewport });
      const page = await ctx.newPage();
      const tag = `${engineName}/${layout}`;
      const posts = [];
      await page.route('**/APIs/Lobbies/JoinQueue.php', async (route) => {
        posts.push(route.request().postData() || '');
        await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: false, message: 'harness: not creating a game' }) });
      });
      await login(page);
      await page.goto(MENU, { waitUntil: 'load' });
      await page.waitForTimeout(800);

      await page.locator('a.mode[href="#setup-alternate"]').scrollIntoViewIfNeeded();
      await page.locator('a.mode[href="#setup-alternate"]').click();
      await page.waitForTimeout(400);
      const choices = await page.locator('#setup-alternate .seg__opt').allTextContents();
      ok(`${tag}: Fun Formats offers Scenarios`, choices.includes('Scenarios'), choices.join('|'));
      ok(`${tag}: no Scenarios note until picked`, !(await shown(page, '#setup-alternate [data-alt-note="setup-scenarios"]')));
      await page.locator('#setup-alternate .seg__opt', { hasText: 'Scenarios' }).click();
      await page.waitForTimeout(200);
      ok(`${tag}: the Scenarios note shows once picked`, await shown(page, '#setup-alternate [data-alt-note="setup-scenarios"]'));
      await page.screenshot({ path: `${OUT}/scenarios-${engineName}-${layout}-funformats.png` });
      await page.locator('dialog.setup[open] button[data-act="alternate"]').click();
      await page.waitForTimeout(400);
      ok(`${tag}: Continue opens the Scenarios setup`, (await openDialog(page)) === 'setup-scenarios', String(await openDialog(page)));
      const rows = await page.locator('#setup-scenarios .pc__name').allTextContents();
      ok(`${tag}: it lists Episode 3: Anakin vs Dooku`, rows.some((r) => r.includes('Episode 3: Anakin vs Dooku')), rows.join('|'));
      ok(`${tag}: …with its blurb`, /two decks, the normal win/i.test(await page.locator('#setup-scenarios').innerText()));
      ok(`${tag}: …and leader art for both sides`, (await page.locator('#setup-scenarios .pc img').count()) >= 2);
      await page.screenshot({ path: `${OUT}/scenarios-${engineName}-${layout}-picker.png` });

      // Start with nothing picked: nothing is posted.
      await page.locator('#setup-scenarios button[data-act="scenario"]').click();
      await page.waitForTimeout(500);
      ok(`${tag}: Start with no pick posts nothing`, posts.length === 0, String(posts.length));
      ok(`${tag}: …and keeps the picker open`, (await openDialog(page)) === 'setup-scenarios');
      // Dismiss the "pick one" alert if one is showing.
      await page.keyboard.press('Escape').catch(() => {});
      await page.evaluate(() => document.querySelectorAll('.styled-alert, [data-styled-alert]').forEach((e) => e.remove()));

      await page.locator('#setup-scenarios .pc__row', { hasText: 'Episode 3' }).first().click();
      await page.waitForTimeout(200);
      await page.locator('#setup-scenarios button[data-act="scenario"]').click();
      await page.waitForTimeout(800);
      const body = posts[0] || '';
      const p = new URLSearchParams(body);
      ok(`${tag}: Start posts the scenario id`, p.get('scenarioId') === ID, body.slice(0, 200));
      ok(`${tag}: …as an Arenabot game on the open pool`, p.get('format') === 'botpractice' && p.get('cardPool') === 'open', body.slice(0, 200));
      ok(`${tag}: …with no deck links (the server supplies them)`, !p.get('deckLink') && !p.get('deckLink2'), body.slice(0, 200));
      await ctx.close();
    }
  } finally { await browser.close(); }
}

for (const [n, c, x] of results) console.log(`${c ? 'PASS' : 'FAIL'}: ${n}${x && !c ? '  ' + x : ''}`);
console.log(allOk ? 'ALL PASS' : 'FAILURES');
process.exit(allOk ? 0 : 1);
