// Mock builder — the "From image" framing editor (zzPreviewTool.php + DevTools/mock-reader/framing.js) in Chromium + Firefox + WebKit.
// Spec: docs/superpowers/specs/2026-12-17-swusim-mock-builder-image-reader-design.md (Positioning the image). Plan Task 9.
//
//   • upload an image → Fill (zoom 100, X 0, Y 0), black-free canvas of the official size;
//   • DRAG moves it; the slider and the number box stay in sync both ways; the wheel zooms about the pointer; arrow keys nudge 1 px (shift 10);
//   • Fill / Fit / Reset; dragging fully off the canvas still yields a valid (black) framed canvas;
//   • switching to a landscape kind (Leader front) re-frames, says so, and shows the leader layout toggle;
//   • the zone GUIDES drawn over the canvas are exactly zones.json's rectangles for the kind; the Guides checkbox hides them;
//   • the framed canvas the BROWSER draws agrees with what the SERVER saves from the same parameters (uploaded, read back, deleted).
// Saves screenshots — geometry cannot see a screenshot.   Usage: node swusim-mockbuilder-framing-xbrowser.mjs [BASE]   ENGINES=chromium,firefox,webkit   OUT=/tmp
import { chromium, firefox, webkit } from 'playwright';
import fs from 'node:fs'; import os from 'node:os'; import path from 'node:path';

const BASE = process.argv[2] || 'http://localhost:3400/TCGEngine/';
const TOOL = BASE + 'zzPreviewTool.php?rootName=SWUSim';
const OUT = process.env.OUT || '/tmp';
const ALL = { chromium, firefox, webkit };
const ENGINES = Object.entries(ALL).filter(([n]) => !process.env.ENGINES || process.env.ENGINES.split(',').includes(n));

let allOk = true;
const results = [];
const ok = (name, cond, extra = '') => { if (!cond) allOk = false; results.push([name, !!cond, extra]); };
const near = (a, b, eps) => Math.abs(a - b) <= eps;

const fe = (page, id) => page.locator(`#feMount [data-fe="${id}"]`);   // the main editor (the leader-back editor has the same data-fe ids)
const num = async (page, id) => Number(await fe(page, id).inputValue());
const state = (page) => page.evaluate(() => window.mockFE.getState());
const pixel = (page, x, y) => page.evaluate(([x, y]) => {
  const img = new Image(); img.src = window.mockFE.getFramedPng(1);
  return new Promise((res) => { img.onload = () => { const c = document.createElement('canvas'); c.width = img.width; c.height = img.height; const g = c.getContext('2d'); g.drawImage(img, 0, 0); res(Array.from(g.getImageData(x, y, 1, 1).data)); }; });
}, [x, y]);

// a 300x200 test image: left half red, right half green, bottom-left blue, bottom-right yellow
async function makeTestPng(page) {
  const dataUrl = await page.evaluate(() => {
    const c = document.createElement('canvas'); c.width = 300; c.height = 200; const g = c.getContext('2d');
    g.fillStyle = '#c83030'; g.fillRect(0, 0, 150, 100); g.fillStyle = '#30c830'; g.fillRect(150, 0, 150, 100);
    g.fillStyle = '#3030c8'; g.fillRect(0, 100, 150, 100); g.fillStyle = '#c8c830'; g.fillRect(150, 100, 150, 100);
    return c.toDataURL('image/png');
  });
  const p = path.join(os.tmpdir(), `fe_test_${process.pid}.png`);
  fs.writeFileSync(p, Buffer.from(dataUrl.split(',')[1], 'base64'));
  return p;
}

for (const [engineName, engine] of ENGINES) {
  const browser = await engine.launch();
  const created = [];
  try {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 1000 } });
    const page = await ctx.newPage();
    const tag = engineName;
    await page.goto(TOOL, { waitUntil: 'load' });
    await page.waitForFunction(() => !!window.mockFE, null, { timeout: 15000 }).catch(() => {});
    ok(`${tag}: the From image framing editor is on the page`, await page.evaluate(() => !!window.mockFE));
    if (!(await page.evaluate(() => !!window.mockFE))) { await ctx.close(); await browser.close(); continue; }
    const zones = (await (await page.request.get(BASE + 'DevTools/mock-reader/zones.json')).json()).kinds;
    const png = await makeTestPng(page);

    // layout: the framing editor sits in the right column (beside the form, not stacked above it)
    const lay0 = await page.evaluate(() => { const f = document.querySelector('#form').getBoundingClientRect(), m = document.querySelector('#feMount').getBoundingClientRect(); return { formRight: f.right, mountLeft: m.left }; });
    ok(`${tag}: the framing editor is in the right column (beside the form)`, lay0.mountLeft >= lay0.formRight - 1, JSON.stringify(lay0));

    // ── upload → Fill ─────────────────────────────────────────────────────────────────────────────
    ok(`${tag}: default kind is Unit on a 450x628 canvas`, (await page.evaluate(() => [document.querySelector('#feMount [data-fe="canvas"]').width, document.querySelector('#feMount [data-fe="canvas"]').height])).join('x') === '450x628');
    await fe(page, 'file').setInputFiles(png);
    await page.waitForFunction(() => window.mockFE.hasImage(), null, { timeout: 10000 });
    ok(`${tag}: after upload the framing is Fill (100 / 0 / 0)`, (await num(page, 'zoom-number')) === 100 && (await num(page, 'offset-x')) === 0 && (await num(page, 'offset-y')) === 0);
    const c0 = await pixel(page, 100, 100);
    ok(`${tag}: Fill puts the red quadrant at the top-left`, c0[0] > 150 && c0[1] < 90 && c0[2] < 90, JSON.stringify(c0));
    await page.screenshot({ path: `${OUT}/mockbuilder-${engineName}-fill.png` });

    // ── drag ──────────────────────────────────────────────────────────────────────────────────────
    const box = await fe(page, 'canvas').boundingBox();
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.down(); await page.mouse.move(box.x + box.width / 2 + 40, box.y + box.height / 2 + 25, { steps: 6 }); await page.mouse.up();
    const sd = await state(page);
    const k = 450 / box.width;
    ok(`${tag}: dragging 40,25 CSS px moves the offsets by that × the canvas scale`, near(sd.offsetX, 40 * k, 1.5) && near(sd.offsetY, 25 * k, 1.5), JSON.stringify(sd));
    ok(`${tag}: the X/Y boxes show the drag`, near(await num(page, 'offset-x'), sd.offsetX, 0.11) && near(await num(page, 'offset-y'), sd.offsetY, 0.11));

    // ── slider ⇄ number ──────────────────────────────────────────────────────────────────────────
    await fe(page, 'zoom-slider').fill('150');
    ok(`${tag}: slider 150 → number box 150 and zoom 1.5`, (await num(page, 'zoom-number')) === 150 && near((await state(page)).zoom, 1.5, 0.001));
    await fe(page, 'zoom-number').fill('80');
    ok(`${tag}: number 80 → slider 80 and zoom 0.8`, (await num(page, 'zoom-slider')) === 80 && near((await state(page)).zoom, 0.8, 0.001));
    await fe(page, 'zoom-number').fill('900');
    ok(`${tag}: a number above 400 is clamped to zoom 4`, near((await state(page)).zoom, 4, 0.001));
    await fe(page, 'zoom-number').blur();
    ok(`${tag}: …and the boxes then read 400`, (await num(page, 'zoom-number')) === 400 && (await num(page, 'zoom-slider')) === 400);

    // ── fill / fit / reset ───────────────────────────────────────────────────────────────────────
    await fe(page, 'fill').click();
    ok(`${tag}: Fill → 100 / 0 / 0`, (await num(page, 'zoom-number')) === 100 && (await num(page, 'offset-x')) === 0);
    await fe(page, 'fit').click();
    const sf = await state(page);
    ok(`${tag}: Fit shrinks below 100% so the whole image shows (300x200 on 450x628 → ~47.7%)`, sf.zoom < 0.5 && sf.zoom > 0.4, JSON.stringify(sf));
    const cb = await pixel(page, 225, 5);
    ok(`${tag}: …with black bars above the fitted image`, cb[0] < 25 && cb[1] < 25 && cb[2] < 25, JSON.stringify(cb));
    await fe(page, 'reset').click();
    ok(`${tag}: Reset → Fill`, (await state(page)).zoom === 1);

    // ── wheel + keys ─────────────────────────────────────────────────────────────────────────────
    await page.mouse.move(box.x + box.width * 0.3, box.y + box.height * 0.3);
    const before = (await state(page)).zoom;
    await page.mouse.wheel(0, -300);
    await page.waitForTimeout(150);
    ok(`${tag}: the wheel up zooms in`, (await state(page)).zoom > before + 0.05, String((await state(page)).zoom));
    await fe(page, 'fill').click();
    await fe(page, 'stage').focus();
    await page.keyboard.press('ArrowRight');
    ok(`${tag}: ArrowRight nudges +1 px`, (await state(page)).offsetX === 1);
    await page.keyboard.press('Shift+ArrowDown');
    ok(`${tag}: Shift+ArrowDown nudges +10 px`, (await state(page)).offsetY === 10);
    await fe(page, 'fill').click();

    // ── off the canvas ───────────────────────────────────────────────────────────────────────────
    await fe(page, 'offset-x').fill('5000');
    const off = await pixel(page, 225, 314);
    ok(`${tag}: dragged fully off the canvas, the framed canvas is valid and black`, off[0] < 25 && off[1] < 25 && off[2] < 25 && off[3] === 255, JSON.stringify(off));
    await fe(page, 'fill').click();

    // ── guides: exactly zones.json ───────────────────────────────────────────────────────────────
    const gbox = async () => page.evaluate(() => Array.from(document.querySelectorAll('#feMount [data-fe="guides"] .fe-guide')).map((d) => ({ name: d.dataset.zone, l: parseFloat(d.style.left), t: parseFloat(d.style.top), w: parseFloat(d.style.width), h: parseFloat(d.style.height) })));
    let gs = await gbox();
    const wantUnit = Object.keys(zones.unit.zones);
    ok(`${tag}: Unit guides = zones.json unit zones (${wantUnit.length})`, gs.length === wantUnit.length && wantUnit.every((n) => gs.some((g) => g.name === n)), gs.map((g) => g.name).join(','));
    const t = gs.find((g) => g.name === 'title'), zt = zones.unit.zones.title;
    ok(`${tag}: the title guide has zones.json's exact rectangle`, near(t.l, zt.x * 100, 0.01) && near(t.t, zt.y * 100, 0.01) && near(t.w, zt.w * 100, 0.01) && near(t.h, zt.h * 100, 0.01));
    await fe(page, 'guides-toggle').uncheck();
    ok(`${tag}: the Guides checkbox hides them`, !(await fe(page, 'guides').isVisible()));
    await fe(page, 'guides-toggle').check();
    await page.screenshot({ path: `${OUT}/mockbuilder-${engineName}-unit-guides.png` });

    await fe(page, 'kind').selectOption('PilotUnit');
    gs = await gbox();
    ok(`${tag}: Pilot unit shows the pilot guides (Piloting box, +N boxes)`, ['pilotBox', 'upgradePower', 'upgradeHp'].every((n) => gs.some((g) => g.name === n)));

    // ── kind → landscape re-frames, says so, shows the layout toggle ─────────────────────────────
    await fe(page, 'kind').selectOption('Unit'); await fe(page, 'zoom-number').fill('200');
    await fe(page, 'kind').selectOption('Leader');
    ok(`${tag}: Leader front is a 628x450 canvas`, (await page.evaluate(() => [document.querySelector('#feMount [data-fe="canvas"]').width, document.querySelector('#feMount [data-fe="canvas"]').height])).join('x') === '628x450');
    ok(`${tag}: …the image was re-framed to Fill and a notice says so`, (await num(page, 'zoom-number')) === 100 && /re-framed/i.test(await fe(page, 'notice').innerText()));
    ok(`${tag}: …and the pre-SKY / SKY layout toggle is shown`, await fe(page, 'layout').isVisible());
    gs = await gbox();
    ok(`${tag}: pre-SKY leader guides include the N/M box and no cost badge`, gs.some((g) => g.name === 'powerHp') && !gs.some((g) => g.name === 'costBadge'));
    await fe(page, 'layout').selectOption('sky');
    gs = await gbox();
    ok(`${tag}: SKY leader guides include the cost badge and no N/M box`, gs.some((g) => g.name === 'costBadge') && !gs.some((g) => g.name === 'powerHp'));
    await page.screenshot({ path: `${OUT}/mockbuilder-${engineName}-leader-sky.png` });
    await fe(page, 'kind').selectOption('Unit');
    ok(`${tag}: back to portrait the notice appears again`, /re-framed/i.test(await fe(page, 'notice').innerText()));

    // ── the browser's canvas agrees with the server's framing ───────────────────────────────────
    const nn = await (await page.request.post(TOOL, { form: { rootName: 'SWUSim', action: 'nextnumber', set: 'MOB1' } })).json();
    const id = nn.cardID; created.push(id);
    await fe(page, 'zoom-number').fill('160'); await fe(page, 'offset-x').fill('30'); await fe(page, 'offset-y').fill('-20');
    const diff = await page.evaluate(async ([id, base]) => {
      const st = window.mockFE.getState();
      const clientUrl = window.mockFE.getFramedPng(1);
      const fd = new FormData();
      fd.append('action', 'upload'); fd.append('rootName', 'SWUSim'); fd.append('cardID', id); fd.append('kind', 'Unit');
      fd.append('zoom', st.zoom); fd.append('offsetX', st.offsetX); fd.append('offsetY', st.offsetY); fd.append('front', window.mockFE.getFile());
      const r = await (await fetch(location.pathname + '?rootName=SWUSim', { method: 'POST', body: fd })).json();
      if (!r.ok) return { err: r.error };
      const load = (src) => new Promise((res, rej) => { const i = new Image(); i.onload = () => res(i); i.onerror = rej; i.src = src; });
      const a = await load(clientUrl), b = await load(base + 'AppCore/SWU/Images/WebpImages/mock_' + id + '.webp?cb=' + Date.now());
      const px = (im) => { const c = document.createElement('canvas'); c.width = 450; c.height = 628; const g = c.getContext('2d'); g.drawImage(im, 0, 0, 450, 628); return g.getImageData(0, 0, 450, 628).data; };
      const A = px(a), B = px(b); let sum = 0, n = 0;
      for (let i = 0; i < A.length; i += 4 * 7) { sum += Math.abs(A[i] - B[i]) + Math.abs(A[i + 1] - B[i + 1]) + Math.abs(A[i + 2] - B[i + 2]); n += 3; }
      return { mean: sum / n, size: [b.width, b.height] };
    }, [id, BASE]);
    ok(`${tag}: the server's saved art is the same canvas size`, !diff.err && diff.size.join('x') === '450x628', JSON.stringify(diff));
    ok(`${tag}: the browser's framed canvas agrees with the server's (mean abs diff < 12/255)`, !diff.err && diff.mean < 12, JSON.stringify(diff));
    await ctx.close();
  } catch (e) {
    ok(`${engineName}: harness ran without throwing`, false, String(e).slice(0, 300));
  } finally {
    for (const id of created) { try { await fetch(TOOL, { method: 'POST', body: new URLSearchParams({ rootName: 'SWUSim', action: 'delete', cardID: id }) }); } catch (e) {} }
    await browser.close();
  }
}

for (const [n, c, x] of results) console.log(`${c ? 'PASS' : 'FAIL'}: ${n}${x && !c ? '  ' + x : ''}`);
console.log(allOk ? 'ALL PASS' : 'FAILURES');
process.exit(allOk ? 0 : 1);
