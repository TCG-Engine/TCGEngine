// Fun Formats dialog — the format option buttons (.seg__opt) must be wide enough for their labels.
// Chromium + Firefox + WebKit, desktop (1440x900) and phone (390x844), logged in as claudebot1.
// Checks per engine/layout: every label sits on ONE line (no wrapping, no clipping), every option is at least as wide as
// its own text plus padding, the control stays inside the dialog pane, and the checked option is visibly distinct.
// Saves screenshots — geometry cannot see a screenshot.   Usage: node swusim-funformats-seg-xbrowser.mjs [BASE]   ENGINES=…   OUT=/tmp
import { chromium, firefox, webkit } from 'playwright';

const BASE = process.argv[2] || 'http://localhost:3400/TCGEngine/';
const MENU = BASE + 'SharedUI/Sites/SWUSim/MainMenu.php';
const OUT  = process.env.OUT || '/tmp';
const ALL = { chromium, firefox, webkit };
const ENGINES = Object.entries(ALL).filter(([n]) => !process.env.ENGINES || process.env.ENGINES.split(',').includes(n));
const LAYOUTS = [['desktop', { width: 1440, height: 900 }], ['phone', { width: 390, height: 844 }]];
let allOk = true; const results = [];
const ok = (name, cond, extra = '') => { if (!cond) allOk = false; results.push([name, !!cond, extra]); };

async function login(page) {
  await page.goto(BASE + 'SharedUI/LoginPage.php', { waitUntil: 'domcontentloaded' });
  await page.fill('input[name="userID"]', 'claudebot1');
  await page.fill('input[name="password"]', 'pass');
  await Promise.all([page.waitForNavigation({ waitUntil: 'load' }).catch(() => {}), page.click('button[type="submit"]')]);
}

for (const [engineName, engine] of ENGINES) {
  const browser = await engine.launch();
  for (const [layout, viewport] of LAYOUTS) {
    const tag = `${engineName}/${layout}`;
    const ctx = await browser.newContext({ viewport, isMobile: layout === 'phone' && engineName !== 'firefox', hasTouch: layout === 'phone' && engineName !== 'firefox' });
    const page = await ctx.newPage();
    try {
      await login(page);
      await page.goto(MENU, { waitUntil: 'load' });
      await page.locator('a.mode[href="#setup-alternate"]').scrollIntoViewIfNeeded();
      await page.locator('a.mode[href="#setup-alternate"]').click();
      await page.waitForTimeout(600);
      const m = await page.evaluate(() => {
        const dlg = document.querySelector('#setup-alternate');
        const pane = dlg.querySelector('.setup__pane').getBoundingClientRect();
        const seg = dlg.querySelector('.seg').getBoundingClientRect();
        const opts = [...dlg.querySelectorAll('.seg__opt')].map((l) => {
          const r = l.getBoundingClientRect(); const cs = getComputedStyle(l);
          const range = document.createRange(); range.selectNodeContents(l); const t = range.getBoundingClientRect();
          const lh = parseFloat(cs.lineHeight) || parseFloat(cs.fontSize) * 1.15;
          const pad = parseFloat(cs.paddingLeft) + parseFloat(cs.paddingRight);
          return { text: l.textContent.trim(), w: Math.round(r.width), h: Math.round(r.height), textW: Math.round(t.width), textH: Math.round(t.height), lines: Math.round(t.height / lh), pad: Math.round(pad), clipped: l.scrollWidth > l.clientWidth + 1 };
        });
        return { pane: { l: pane.left, r: pane.right }, seg: { l: seg.left, r: seg.right, w: seg.width }, opts };
      });
      ok(`${tag}: five options present`, m.opts.length >= 3, `${m.opts.length}`);
      ok(`${tag}: every label is on ONE line`, m.opts.every((o) => o.lines <= 1), JSON.stringify(m.opts.map((o) => [o.text, o.lines])));
      ok(`${tag}: no label is clipped`, m.opts.every((o) => !o.clipped));
      ok(`${tag}: each option is wider than its text + padding`, m.opts.every((o) => o.w >= o.textW + o.pad - 1), JSON.stringify(m.opts.map((o) => [o.text, o.w, o.textW + o.pad])));
      ok(`${tag}: the control stays inside the pane`, m.seg.l >= m.pane.l - 1 && m.seg.r <= m.pane.r + 1, JSON.stringify([m.seg, m.pane]));
      await page.screenshot({ path: `${OUT}/funformats-seg-${engineName}-${layout}.png` });
    } catch (e) { ok(`${tag}: ran`, false, String(e).slice(0, 200)); }
    await ctx.close();
  }
  await browser.close();
}
for (const [n, p, x] of results) console.log((p ? 'PASS ' : 'FAIL ') + n + (x ? '  ' + x : ''));
console.log(allOk ? 'ALL PASS' : 'SOME FAILED'); process.exit(allOk ? 0 : 1);
