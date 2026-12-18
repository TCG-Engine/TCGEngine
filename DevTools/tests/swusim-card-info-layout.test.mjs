// SWUSim card-info panel — docking + sizing math (pure functions, no DOM).
// Plan: docs/superpowers/plans/2026-12-18-swusim-card-info-preview.md (Task 3).
// The reported failure this prevents: a unit in the bottom-right corner getting its info chopped off.
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const src = fs.readFileSync(new URL('../../Core/SWUCardInfoPanel.js', import.meta.url), 'utf8');
const sandbox = { window: {}, document: undefined };
sandbox.globalThis = sandbox;
vm.createContext(sandbox);
vm.runInContext(src, sandbox);
const P = sandbox.window.SWUCardInfoPanel;

const rect = (l, t, w, h) => ({ left: l, top: t, right: l + w, bottom: t + h, width: w, height: h });
const inside = (b, vw, vh) => b.left >= 0 && b.top >= 0 && b.left + b.width <= vw && b.top + b.maxHeight <= vh;
const overlaps = (a, c) => a.left < c.right && a.left + a.width > c.left && a.top < c.bottom && a.top + a.maxHeight > c.top;

test('dockSide: a card in the right half docks the panel LEFT', () => {
  assert.equal(P.dockSide(rect(1000, 300, 100, 140), 1280), 'left');
});
test('dockSide: a card in the left half docks the panel RIGHT', () => {
  assert.equal(P.dockSide(rect(100, 300, 100, 140), 1280), 'right');
});
test('dockSide: a card exactly centred docks RIGHT', () => {
  assert.equal(P.dockSide(rect(590, 300, 100, 140), 1280), 'right');
});

test('desktopBox: bottom-right corner card — panel is fully on screen and never covers the card', () => {
  const vw = 1280, vh = 720, card = rect(1150, 560, 110, 150);
  const side = P.dockSide(card, vw);
  const b = P.desktopBox(vw, vh, side);
  assert.ok(inside(b, vw, vh), JSON.stringify(b));
  assert.ok(!overlaps(b, card), 'panel must not overlap the hovered card');
});
test('desktopBox: every corner and edge card keeps the panel on screen and off the card', () => {
  const vw = 1280, vh = 720;
  for (const [l, t] of [[10, 10], [1160, 10], [10, 560], [1160, 560], [585, 10], [585, 560], [10, 285], [1160, 285]]) {
    const card = rect(l, t, 110, 150), b = P.desktopBox(vw, vh, P.dockSide(card, vw));
    assert.ok(inside(b, vw, vh), `(${l},${t}) ${JSON.stringify(b)}`);
    assert.ok(!overlaps(b, card), `(${l},${t}) overlaps the card`);
  }
});
test('desktopBox: width is min(420, 34vw), inset 16, centred vertically, maxHeight = vh - 32', () => {
  const b = P.desktopBox(1280, 720, 'right');
  assert.equal(b.width, Math.min(420, 0.34 * 1280));
  assert.equal(b.left, 1280 - b.width - 16);
  assert.equal(P.desktopBox(1280, 720, 'left').left, 16);
  assert.equal(b.maxHeight, 720 - 32);
  assert.equal(b.top, 16);
  const small = P.desktopBox(1600, 500, 'left');
  assert.equal(small.width, 420);
  assert.equal(small.maxHeight, 500 - 32);
});
test('desktopBox: stacked flips exactly at 900px wide', () => {
  assert.equal(P.desktopBox(899, 700, 'right').stacked, true);
  assert.equal(P.desktopBox(900, 700, 'right').stacked, false);
});

test('mobileBox: a 360x640 phone gets a centred panel fully on screen', () => {
  const b = P.mobileBox(360, 640);
  assert.ok(inside(b, 360, 640), JSON.stringify(b));
  assert.equal(b.width, Math.min(360 - 32, 480));
  assert.equal(b.left, Math.round((360 - b.width) / 2));
  assert.equal(b.maxHeight, 640 - 32);
});
test('mobileBox: a tablet is capped at 480 wide and still centred', () => {
  const b = P.mobileBox(820, 1180);
  assert.equal(b.width, 480);
  assert.equal(b.left, (820 - 480) / 2);
});

test('desktopBox(dual): a two-faced leader gets a wider panel — min(560, 40vw) — still inset, centred, on screen', () => {
  const b = P.desktopBox(1280, 720, 'left', true);
  assert.equal(b.width, Math.min(560, 0.40 * 1280));
  assert.equal(b.left, 16);
  assert.equal(P.desktopBox(1280, 720, 'right', true).left, 1280 - b.width - 16);
  assert.equal(P.desktopBox(1280, 720, 'right').width, 420, 'a single card keeps the 420 panel');
  assert.equal(P.desktopBox(1600, 900, 'left', true).width, 560, 'capped at 560 on a big screen');
});
test('desktopBox(dual): never covers a card that docked it away — even on a 1024-wide screen', () => {
  for (const vw of [1024, 1280, 1440, 1920]) {
    const vh = 720;
    for (const left of [vw / 2 - 63, vw / 2 + 5, vw * 0.8, vw - 130, 20, vw * 0.3]) {
      const card = rect(left, 300, 127, 90);
      const b = P.desktopBox(vw, vh, P.dockSide(card, vw), true);
      assert.ok(inside(b, vw, vh), `${vw}/${left} ${JSON.stringify(b)}`);
      assert.ok(!overlaps(b, card), `${vw}/${left} overlaps the card`);
    }
  }
});
