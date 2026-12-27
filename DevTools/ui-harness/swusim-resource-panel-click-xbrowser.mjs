// Clicking your own resources opens the RESOURCES panel and it stays open (Petranaki P-86; same complaint in P-85).
// The bug: opening the panel makes the counter repaint; once the pips wrap onto a second line the repaint replaces the clicked pip, and the "click outside closes the
// panel" listener then saw a detached target and closed it in the same click. Only a REAL mouse click shows it — calling swuToggleMyResources() never did.
// Fixtures: SWUSim/Tests/Visual/ResourcePanel_OpensWithWrappedPips.md (2P desktop + phone), Hand_Fan_Table_4P_8Cards.md (the 3-4 seat table).
//   node DevTools/ui-harness/swusim-resource-panel-click-xbrowser.mjs        (ENGINES=chromium,firefox,webkit to run a subset)
import fs from 'fs';
import { chromium, firefox, webkit } from 'playwright';
import { finish } from './lib/result.mjs';

const BASE = process.env.BASE_URL || 'http://localhost:3400/TCGEngine/';
const ONLY = (process.env.ENGINES || '').split(',').map((s) => s.trim()).filter(Boolean);
const V = new URL('../../SWUSim/Tests/Visual/', import.meta.url);
const seed = async (fx) => {
  const r = await fetch(BASE + 'SWUSim/TestSchemaSetup.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ schema: fs.readFileSync(new URL(fx + '.md', V), 'utf8') }).toString() });
  const j = JSON.parse(await r.text()); if (j.error) throw new Error(`TestSchemaSetup refused ${fx}: ${j.error}`);
  return String(j.gameName);
};
let pass = 0, fail = 0;
const check = (tag, name, ok, detail = '') => { if (ok) { pass++; console.log(`ok   ${tag} ${name}`); } else { fail++; console.log(`FAIL ${tag} ${name} :: ${String(detail).slice(0, 400)}`); } };

const two = await seed('ResourcePanel_OpensWithWrappedPips'), table = await seed('Hand_Fan_Table_4P_8Cards');
const CASES = [['2P-desktop', two, 1366, 768, '', 10, true], ['2P-desktop', two, 1920, 1080, '', 10, true], ['2P-phone', two, 390, 844, '&swuLayout=mobile', 10, false], ['table-4P', table, 1366, 768, '', 8, false]];

await Promise.all([['chromium', chromium], ['firefox', firefox], ['webkit', webkit]].filter(([n]) => !ONLY.length || ONLY.includes(n)).map(async ([engine, launcher]) => {
  const b = await launcher.launch();
  for (const [layout, game, w, h, extra, total, wraps] of CASES) {
    const tag = `${engine}/${layout}@${w}x${h}`, p = await b.newPage({ viewport: { width: w, height: h } });
    await p.goto(`${BASE}NextTurn.php?folderPath=SWUSim&gameName=${game}&playerID=1&authKey=testschema${extra}`, { waitUntil: 'domcontentloaded' });
    await p.waitForFunction((n) => new RegExp('/' + n).test((document.getElementById('swuMyResCount') || {}).textContent || '') && document.querySelector('#swuMyResBadge .swu-band-pipsn b'), total, { timeout: 45000 }).catch(() => {});
    await p.waitForTimeout(1200);
    const state = () => p.evaluate(() => { const q = document.getElementById('myResourcesSlot'); const cs = [...q.querySelectorAll('[data-mzid^="myResources-"]')];
      return { open: q.classList.contains('is-open'), cards: cs.length, reachable: cs.filter((c) => { const r = c.getBoundingClientRect(); return q.contains(document.elementFromPoint(r.left + r.width / 2, r.top + Math.min(20, r.height / 2))); }).length }; });
    const click = async (sel) => { const l = p.locator('#swuMyResBadge ' + sel).first(); await l.scrollIntoViewIfNeeded(); const x = await l.boundingBox(); await p.mouse.click(x.x + x.width / 2, x.y + x.height / 2); await p.waitForTimeout(200); };
    try {
      if (wraps) check(tag, 'fixture: the pips wrapped onto the second line', await p.evaluate(() => document.querySelectorAll('#swuMyResBadge .swu-band-res2 i').length) > 0);
      const targets = ['.swu-band-pipsn b']; if (await p.locator('#swuMyResBadge .swu-band-pipsrow i').count()) targets.push('.swu-band-pipsrow i');
      for (const sel of targets) {
        await click(sel); const a = await state();
        check(tag, `click ${sel}: the panel is open and shows ${total} resources`, a.open && a.cards === total && a.reachable > 0, JSON.stringify(a));
        // the phone panel is a bottom sheet over the badge: there the second click belongs to the sheet
        if (layout === '2P-desktop') { await click(sel); check(tag, `second click ${sel}: closed`, !(await state()).open); }
        await p.evaluate(() => document.getElementById('myResourcesSlot').classList.remove('is-open'));
      }
      await click(targets[0]); await p.mouse.click(Math.round(w * 0.3), 20); await p.waitForTimeout(200);
      check(tag, 'a click outside still closes it', !(await state()).open);
    } catch (e) { check(tag, 'ran', false, e.message); }
    await p.close();
  }
  await b.close();
}));
finish(pass, fail);
