// Mock builder — Read image, confidence marks and Save (zzPreviewTool.php) in Chromium + Firefox + WebKit, against a STUB helper.
// Spec: docs/superpowers/specs/2026-12-17-swusim-mock-builder-image-reader-design.md. Plan Task 10.
//
//   • Read image posts the FRAMED canvas (and a leader's back) to the helper and fills the form; fields the reader was unsure of carry a
//     confidence mark (amber < 0.8, red < 0.5); editing a marked field clears its mark; the reader's notes are shown;
//   • the footer's set/number is only a SUGGESTION — the owner's chosen set + number never change;
//   • the word PILOTING makes the reader suggest "Pilot unit"; one click switches the kind;
//   • helper not running → a clear message, and the form still works by hand;
//   • Save = upload (front [+ back], the framing numbers) THEN create (imageSource upload, no imageUrl, the framing kept). The tool's own
//     endpoints are intercepted here, so no real card is written.
// Saves screenshots.   Usage: node swusim-mockbuilder-read-xbrowser.mjs [BASE]   ENGINES=chromium,firefox,webkit   OUT=/tmp
import { chromium, firefox, webkit } from 'playwright';
import http from 'node:http'; import fs from 'node:fs'; import os from 'node:os'; import path from 'node:path';

const BASE = process.argv[2] || 'http://localhost:3400/TCGEngine/';
const TOOL = BASE + 'zzPreviewTool.php?rootName=SWUSim';
const OUT = process.env.OUT || '/tmp';
const ALL = { chromium, firefox, webkit };
const ENGINES = Object.entries(ALL).filter(([n]) => !process.env.ENGINES || process.env.ENGINES.split(',').includes(n));
let allOk = true; const results = [];
const ok = (name, cond, extra = '') => { if (!cond) allOk = false; results.push([name, !!cond, extra]); };

// ── the stub helper ───────────────────────────────────────────────────────────────────────────────
const blank = { title: '', subtitle: '', type: '', arena: '', cost: null, power: null, hp: null, upgradePower: null, upgradeHp: null, aspect: [], trait: [], text: '', epicAction: '', deployText: '', unique: false, rarity: '', set: '', number: '' };
const REPLIES = {
  unit: { fields: { ...blank, title: 'Stub Marine', type: 'Unit', arena: 'Ground', cost: 2, power: 3, hp: 3, trait: ['Rebel', 'Trooper'], text: 'Ambush', set: 'SOR', number: '095' },
          conf: { title: 0.95, type: 0.9, arena: 0.9, cost: 1, power: 1, hp: 1, trait: 0.4, text: 0.6, set: 0.8, number: 0.55 }, layout: 'unit', suggestedKind: 'unit_pilot', notes: ['this is a pilot unit (the word PILOTING) — read with the pilot layout'] },
  unit_pilot: { fields: { ...blank, title: 'Stub Pilot', type: 'Unit', arena: 'Ground', cost: 3, power: 2, hp: 3, upgradePower: 2, upgradeHp: 3, trait: ['Imperial', 'Pilot'], text: 'Grit', epicAction: 'Piloting [3 resources ?] (You may play this as an upgrade.)', set: 'JTL', number: '034' },
                conf: { title: 0.95, type: 0.9, cost: 1, power: 1, hp: 1, upgradePower: 0.9, upgradeHp: 0.9, trait: 0.4, text: 0.7, epicAction: 0.4 }, layout: 'unit_pilot', suggestedKind: null, notes: ['the Piloting cost / aspect icons cannot be read'] },
  event: { fields: { ...blank, title: 'Stub Event', type: 'Event', cost: 3, trait: ['Innate'], text: 'Draw a card.', set: 'SKY', number: '777' },
           conf: { title: 0.7, type: 0.9, cost: 1, trait: 0.95, text: 0.3, set: 0.8, number: 0.55 }, layout: 'event', suggestedKind: null, notes: ['the rules text has a stray single letter'] },
  leader_front: { fields: { ...blank, title: 'Stub Leader', subtitle: 'Of Testing', type: 'Leader', arena: 'Ground', cost: 6, power: 3, hp: 7, trait: ['Force'], text: 'Action: test.', epicAction: 'Epic Action: If you control 6 or more resources, deploy this leader.', deployText: 'On Attack: test.', unique: true, set: 'MOB1', number: '001' },
                  conf: { title: 0.95, cost: 0.9, power: 0.9, hp: 0.9, text: 0.5, epicAction: 0.65, deployText: 0.5 }, layout: 'leader_front_sky', suggestedKind: null, notes: [] },
};
const seen = [];
const stub = http.createServer((req, res) => {
  const cors = { 'Access-Control-Allow-Origin': req.headers.origin || '*', 'Access-Control-Allow-Methods': 'POST, GET, OPTIONS', 'Access-Control-Allow-Headers': 'content-type', 'Content-Type': 'application/json' };
  if (req.method === 'OPTIONS') { res.writeHead(204, cors); return res.end(); }
  if (req.url === '/health') { res.writeHead(200, cors); return res.end('{"ok":true,"vision":true}'); }
  let body = ''; req.on('data', (c) => body += c); req.on('end', () => {
    const p = JSON.parse(body || '{}'); seen.push({ kind: p.kind, front: (p.frontPng || '').length, back: (p.backPng || '').length });
    const r = REPLIES[p.kind]; if (!r) { res.writeHead(400, cors); return res.end('{"error":"unknown kind"}'); }
    res.writeHead(200, cors); res.end(JSON.stringify(r));
  });
});
await new Promise((r) => stub.listen(0, '127.0.0.1', r));
const STUB = `http://127.0.0.1:${stub.address().port}`;

async function makePng(page, name) {
  const url = await page.evaluate(() => { const c = document.createElement('canvas'); c.width = 300; c.height = 200; const g = c.getContext('2d'); g.fillStyle = '#7a3'; g.fillRect(0, 0, 300, 200); g.fillStyle = '#37a'; g.fillRect(100, 50, 100, 100); return c.toDataURL('image/png'); });
  const p = path.join(os.tmpdir(), `${name}_${process.pid}.png`); fs.writeFileSync(p, Buffer.from(url.split(',')[1], 'base64')); return p;
}
const F = (page, key) => page.locator(`#editor [data-key="${key}"]`);
const conf = (page, key) => F(page, key).getAttribute('data-conf');

for (const [engineName, engine] of ENGINES) {
  const browser = await engine.launch();
  try {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 1100 } });
    const page = await ctx.newPage();
    const tag = engineName;
    const posts = [];
    // intercept the tool's own write endpoints (upload/create/nextnumber); everything else passes through
    await page.route('**/zzPreviewTool.php*', async (route) => {
      const req = route.request();
      if (req.method() !== 'POST') return route.continue();
      const data = req.postData() || '';
      const action = (/name="action"\r\n\r\n([^\r]*)/.exec(data) || /(?:^|&)action=([^&]*)/.exec(data) || [])[1];
      if (action === 'import') {
        return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ ok: true, cardID: 'SKY_021', kind: 'new', canonical: null, canonicalKnown: false, name: 'Imported Base',
          mock: { title: 'Imported Base', subtitle: '', type: 'Base', arena: '', rarity: 'Rare', set: 'SKY', hp: 28, aspect: ['Vigilance'], trait: [], text: 'Imported text.', epicAction: '', deployText: '', unique: false,
                  imageUrl: 'https://example.invalid/SKY/021.png', imageUrlBack: '' }, alreadyMocked: false, alreadyOverridden: false, alreadyOfficial: false }) });
      }
      if (action === 'upload' || action === 'create') {
        posts.push({ action, data });
        return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(action === 'upload' ? { ok: true, files: ['mock_x.webp'] } : { ok: true, message: 'written' }) });
      }
      return route.continue();
    });
    await page.addInitScript((u) => { try { localStorage.setItem('mockReaderUrl', u); } catch (e) {} }, STUB);
    await page.goto(TOOL, { waitUntil: 'load' });
    await page.waitForFunction(() => !!window.mockFE, null, { timeout: 15000 });
    const png = await makePng(page, 'rd');
    const fe = (id) => page.locator(`#feMount [data-fe="${id}"]`);

    // ── where does the form's mock come from? (owner report 2026-12-17: an import and an upload looked the same) ─────────────────
    ok(`${tag}: before anything is loaded the upload panel says nothing feeds the form`, /nothing loaded/i.test(await page.locator('#fiState').innerText()), await page.locator('#fiState').innerText());
    await page.fill('#link', 'SKY/021'); await page.click('button:has-text("Import")');
    await page.waitForSelector('#editor [data-key="title"]', { timeout: 10000 });
    ok(`${tag}: an import is badged "From SWUDB import"`, /from swudb import/i.test(await page.locator('#srcBadge').innerText()), await page.locator('#srcBadge').innerText());
    ok(`${tag}: …and the line says the data AND art come from the link and the upload is not used`, /swudb/i.test(await page.locator('#srcLine').innerText()) && /not used/i.test(await page.locator('#srcLine').innerText()), await page.locator('#srcLine').innerText());
    ok(`${tag}: …and the upload panel says the form is an import, so Create Mock will not use the upload`, /import/i.test(await page.locator('#fiState').innerText()) && /not use/i.test(await page.locator('#fiState').innerText()), await page.locator('#fiState').innerText());
    ok(`${tag}: …and the art preview is labelled as SWUDB art`, /swudb/i.test(await page.locator('#art .artlabel').innerText()));
    // importing a card that ALREADY has a saved mock is still an import, and warns that Create Mock overwrites
    await page.route('**/zzPreviewTool.php*', async (route) => {
      const req = route.request(); const data = req.method() === 'POST' ? (req.postData() || '') : '';
      if (/name="action"\r\n\r\nimport/.test(data) || /(?:^|&)action=import/.test(data)) {
        return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ ok: true, cardID: 'SKY_003', kind: 'new', canonical: null, canonicalKnown: false, name: 'Kylo Ren',
          mock: { title: 'Kylo Ren', type: 'Leader', set: 'SKY', imageUrl: '', imageUrlBack: '' }, alreadyMocked: true, alreadyOverridden: false, alreadyOfficial: false }) });
      }
      return route.fallback();
    });
    await page.fill('#link', 'SKY/003'); await page.click('button:has-text("Import")');
    await page.waitForFunction(() => /SKY_003/.test(document.getElementById('editor').innerText));
    ok(`${tag}: importing an already-mocked card is still badged an import, and says Create Mock overwrites`, /from swudb import/i.test(await page.locator('#srcBadge').innerText()) && /overwrites/i.test(await page.locator('#srcLine').innerText()), await page.locator('#srcBadge').innerText() + ' / ' + await page.locator('#srcLine').innerText());
    // layout (owner, 2026-12-17): the framing editor lives in the RIGHT column, under the import preview
    const lay = await page.evaluate(() => { const r = (sel) => { const e = document.querySelector(sel); if (!e) return null; const b = e.getBoundingClientRect(); return { l: b.left, r: b.right, t: b.top, b: b.bottom }; };
      return { form: r('#form'), art: r('#art'), stage: r('#feMount [data-fe="stage"]'), mount: r('#feMount') }; });
    ok(`${tag}: the framing editor is to the RIGHT of the form column`, !!lay.mount && !!lay.form && lay.mount.l >= lay.form.r - 1, JSON.stringify(lay));
    ok(`${tag}: …and BELOW the import preview, in the same column`, !!lay.art && lay.mount.t >= lay.art.b - 1 && Math.abs(lay.mount.l - lay.art.l) < 4, JSON.stringify(lay));
    await page.screenshot({ path: `${OUT}/mockbuilder-${engineName}-source-import.png` });

    // ── Event: low-confidence marks, notes, the footer is only a suggestion ─────────────────────────
    await page.fill('#fiSet', 'MOB1'); await page.fill('#fiNum', '042');
    await fe('kind').selectOption('Event'); await fe('file').setInputFiles(png);
    await page.waitForFunction(() => window.mockFE.hasImage());
    await page.click('#readImage');
    await page.waitForFunction(() => /from your image/i.test((document.getElementById('srcBadge') || {}).textContent || ''), null, { timeout: 15000 });   // the form was an import a moment ago: wait for the read to replace it
    ok(`${tag}: after Read image the badge says "From your image" (not the import)`, /from your image/i.test(await page.locator('#srcBadge').innerText()), await page.locator('#srcBadge').innerText());
    ok(`${tag}: …the line says the art is the upload and what was read`, /upload/i.test(await page.locator('#srcLine').innerText()) && /read/i.test(await page.locator('#srcLine').innerText()), await page.locator('#srcLine').innerText());
    ok(`${tag}: …the upload panel says the form below is from it`, /form below is from this/i.test(await page.locator('#fiState').innerText()), await page.locator('#fiState').innerText());
    ok(`${tag}: …and the art preview is the framed upload`, /your upload/i.test(await page.locator('#art .artlabel').innerText()) && (await page.locator('#art img').count()) === 1);
    ok(`${tag}: Read image filled the form (title, cost, traits, text)`, (await F(page, 'title').inputValue()) === 'Stub Event' && (await F(page, 'cost').inputValue()) === '3' && (await F(page, 'trait').inputValue()) === 'Innate' && (await F(page, 'text').inputValue()) === 'Draw a card.');
    ok(`${tag}: a confident field has no mark (cost 1.0)`, (await conf(page, 'cost')) === 'ok');
    ok(`${tag}: a field under 0.8 is marked amber (title 0.7)`, (await conf(page, 'title')) === 'low');
    ok(`${tag}: a field under 0.5 is marked red (text 0.3)`, (await conf(page, 'text')) === 'bad');
    ok(`${tag}: the reader's notes are shown`, /stray single letter/.test(await page.locator('#readNotes').innerText()));
    ok(`${tag}: the footer number is only a suggestion — the chosen set/number are untouched`, (await page.inputValue('#fiSet')) === 'MOB1' && (await page.inputValue('#fiNum')) === '042' && /SKY_777/.test(await page.locator('#readNotes').innerText()));
    ok(`${tag}: the helper got the FRAMED canvas (a PNG), not a path`, seen.length > 0 && seen[seen.length - 1].kind === 'event' && seen[seen.length - 1].front > 1000, JSON.stringify(seen.slice(-1)));
    await F(page, 'text').fill('Draw a card, then discard one.');
    ok(`${tag}: editing a marked field clears its mark`, (await conf(page, 'text')) === 'ok');
    await page.screenshot({ path: `${OUT}/mockbuilder-${engineName}-read-event.png` });

    // ── Save = upload THEN create, with the framing numbers ──────────────────────────────────────
    await fe('zoom-number').fill('140'); await fe('offset-x').fill('12');
    posts.length = 0;
    await page.click('#editor button:has-text("Create Mock")');
    await page.waitForFunction(() => /written|Saved|saved/i.test(document.getElementById('status').textContent), null, { timeout: 10000 });
    ok(`${tag}: Save posts upload and then create`, posts.map((p) => p.action).join(',') === 'upload,create', posts.map((p) => p.action).join(','));
    const up = posts[0]?.data || '', cr = posts[1]?.data || '';
    ok(`${tag}: the upload carries kind, card id and the framing numbers`, /name="kind"\r\n\r\nEvent/.test(up) && /MOB1_042/.test(up) && /name="zoom"\r\n\r\n1\.4/.test(up) && /name="offsetX"\r\n\r\n12/.test(up), up.slice(0, 200));
    ok(`${tag}: the create entry is an upload card (imageSource upload, no imageUrl, frame kept)`, /"imageSource":"upload"/.test(cr) && /"imageUrl":""/.test(cr) && /"frame":\{"zoom":1\.4/.test(cr), cr.slice(0, 400));

    // ── blank form is labelled as typed-by-hand, still for the upload ──────────────────────────────
    await page.click('#blankCard');
    ok(`${tag}: a blank form is badged "Blank — your upload"`, /blank/i.test(await page.locator('#srcBadge').innerText()), await page.locator('#srcBadge').innerText());

    // ── Unit: PILOTING → suggest Pilot unit, one click ───────────────────────────────────────────
    await fe('kind').selectOption('Unit');
    await page.click('#readImage');
    await page.waitForSelector('#suggestPilot', { timeout: 10000 });
    ok(`${tag}: a pilot suggestion appears`, await page.locator('#suggestPilot').isVisible());
    await page.click('#suggestPilot');
    ok(`${tag}: one click switches the kind to Pilot unit`, (await fe('kind').inputValue()) === 'PilotUnit');
    await page.waitForSelector('#suggestPilot', { state: 'detached', timeout: 10000 });   // the re-read with the pilot layout has finished
    ok(`${tag}: traits at 0.4 are red-marked`, (await conf(page, 'trait')) === 'bad');
    await page.screenshot({ path: `${OUT}/mockbuilder-${engineName}-read-unit.png` });

    // ── Leader: front + back go to the helper; deploy text comes back ───────────────────────────
    const back = await makePng(page, 'bk');
    await fe('kind').selectOption('Leader');
    await page.locator('#feBackMount [data-fe="file"]').setInputFiles(back);
    await page.waitForFunction(() => window.mockFEBack.hasImage());
    await page.click('#readImage');
    await page.waitForFunction(() => document.querySelector('#editor [data-key="deployText"]')?.value.includes('On Attack'), null, { timeout: 10000 });
    ok(`${tag}: a leader read sent the back too and filled the deploy text`, seen[seen.length - 1].kind === 'leader_front' && seen[seen.length - 1].back > 1000);
    ok(`${tag}: …and cost, power, HP`, (await F(page, 'cost').inputValue()) === '6' && (await F(page, 'power').inputValue()) === '3' && (await F(page, 'hp').inputValue()) === '7');
    await page.screenshot({ path: `${OUT}/mockbuilder-${engineName}-read-leader.png` });

    // ── the helper is not running ───────────────────────────────────────────────────────────────
    await page.fill('#readerUrl', 'http://127.0.0.1:9');      // nothing listens there
    await fe('kind').selectOption('Unit');
    await page.click('#readImage');
    await page.waitForFunction(() => /helper is not running/i.test(document.getElementById('status').textContent), null, { timeout: 15000 });
    ok(`${tag}: an unreachable helper says how to start it`, /serve\.py/.test(await page.locator('#status').innerText()));
    ok(`${tag}: …and the form is still there to fill by hand`, await page.locator('#editor [data-key="title"]').count() === 1);
    await F(page, 'title').fill('Typed By Hand');
    ok(`${tag}: …and typing works`, (await F(page, 'title').inputValue()) === 'Typed By Hand');
    await ctx.close();
  } catch (e) {
    ok(`${engineName}: harness ran without throwing`, false, String(e).slice(0, 300));
  } finally { await browser.close(); }
}
stub.close();
for (const [n, c, x] of results) console.log(`${c ? 'PASS' : 'FAIL'}: ${n}${x && !c ? '  ' + x : ''}`);
console.log(allOk ? 'ALL PASS' : 'FAILURES');
process.exit(allOk ? 0 : 1);
