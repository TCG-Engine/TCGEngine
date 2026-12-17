// The framing maths (framing.js) — ONE rule shared with the server (AppCore/SWU/MockArt.php SWUMockFrame):
//   scale = zoom × cover;  image is centred on the canvas, then shifted by (offsetX, offsetY) canvas pixels.  zoom 1 = fills the canvas.
//   node --test DevTools/mock-reader/tests/framing.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
const F = createRequire(import.meta.url)('../framing.js');

const near = (a, b, eps = 1e-6) => assert.ok(Math.abs(a - b) <= eps, `${a} !~ ${b}`);

test('canvas sizes per kind match the official canvases', () => {
  assert.deepEqual(F.CANVASES.Unit, [450, 628]);
  assert.deepEqual(F.CANVASES.PilotUnit, [450, 628]);
  assert.deepEqual(F.CANVASES.Leader, [628, 450]);
  assert.deepEqual(F.CANVASES.Base, [628, 450]);
  assert.deepEqual(F.CANVASES.LeaderBack, [450, 628]);
});

test('fill (zoom 1) covers the canvas and is centred', () => {
  const p = F.placement({ zoom: 1, offsetX: 0, offsetY: 0 }, 300, 200, 450, 628);
  near(p.scale, 628 / 200);
  near(p.w, 942); near(p.h, 628);
  near(p.x, (450 - 942) / 2); near(p.y, 0);
});

test('zoom and offsets move the image', () => {
  const p = F.placement({ zoom: 2, offsetX: 10, offsetY: -5 }, 300, 200, 450, 628);
  near(p.scale, 2 * 628 / 200);
  near(p.x, (450 - 300 * p.scale) / 2 + 10);
  near(p.y, (628 - 200 * p.scale) / 2 - 5);
});

test('zoom is clamped to 0.25 .. 4', () => {
  assert.equal(F.clampZoom(9), 4);
  assert.equal(F.clampZoom(0.01), 0.25);
  assert.equal(F.clampZoom(1.7), 1.7);
  assert.equal(F.clampZoom(NaN), 1);
});

test('fit shows the whole image inside the canvas', () => {
  const s = F.fit(300, 200, 450, 628);
  const p = F.placement(s, 300, 200, 450, 628);
  near(p.w, 450);                                   // limited by width
  assert.ok(p.h <= 628 + 1e-9);
  near(p.x, 0);
  assert.equal(s.offsetX, 0); assert.equal(s.offsetY, 0);
  assert.ok(s.zoom < 1);
});

test('fit on a canvas the image already matches is zoom 1', () => {
  near(F.fit(450, 628, 450, 628).zoom, 1);
});

test('fill resets to zoom 1, no offset', () => {
  assert.deepEqual(F.fill(), { zoom: 1, offsetX: 0, offsetY: 0 });
});

test('zooming about a point keeps the image point under it fixed', () => {
  const s0 = { zoom: 1.3, offsetX: 17, offsetY: -22 };
  const [iw, ih, cw, ch, px, py] = [300, 200, 450, 628, 130, 240];
  const p0 = F.placement(s0, iw, ih, cw, ch);
  const u0 = (px - p0.x) / p0.scale, v0 = (py - p0.y) / p0.scale;
  const s1 = F.zoomAbout(s0, 2.4, px, py, iw, ih, cw, ch);
  const p1 = F.placement(s1, iw, ih, cw, ch);
  near(s1.zoom, 2.4);
  near((px - p1.x) / p1.scale, u0, 1e-6); near((py - p1.y) / p1.scale, v0, 1e-6);
});

test('zooming about a point still anchors when the zoom is clamped', () => {
  const s0 = { zoom: 3.5, offsetX: 0, offsetY: 0 };
  const [iw, ih, cw, ch, px, py] = [300, 200, 450, 628, 300, 100];
  const p0 = F.placement(s0, iw, ih, cw, ch);
  const u0 = (px - p0.x) / p0.scale;
  const s1 = F.zoomAbout(s0, 99, px, py, iw, ih, cw, ch);
  near(s1.zoom, 4);
  const p1 = F.placement(s1, iw, ih, cw, ch);
  near((px - p1.x) / p1.scale, u0, 1e-6);
});

test('drag adds the canvas-pixel delta to the offsets', () => {
  assert.deepEqual(F.dragBy({ zoom: 1.5, offsetX: 10, offsetY: 20 }, 4, -6), { zoom: 1.5, offsetX: 14, offsetY: 14 });
});

test('nudge moves 1 px, and 10 px with shift', () => {
  assert.deepEqual(F.nudge({ zoom: 1, offsetX: 0, offsetY: 0 }, 'ArrowLeft', false), { zoom: 1, offsetX: -1, offsetY: 0 });
  assert.deepEqual(F.nudge({ zoom: 1, offsetX: 0, offsetY: 0 }, 'ArrowDown', true), { zoom: 1, offsetX: 0, offsetY: 10 });
  assert.equal(F.nudge({ zoom: 1, offsetX: 0, offsetY: 0 }, 'a', false), null);
});

test('values are rounded to one decimal for the number boxes and for the server', () => {
  assert.equal(F.round1(12.3456), 12.3);
  assert.equal(F.round1(-0.04), 0);
});

test('the guide kind for a card kind (leader front has two layouts)', () => {
  assert.equal(F.guideKind('Unit'), 'unit');
  assert.equal(F.guideKind('PilotUnit'), 'unit_pilot');
  assert.equal(F.guideKind('Token'), 'token_unit');
  assert.equal(F.guideKind('LeaderBack'), 'leader_back');
  assert.equal(F.guideKind('Leader', 'old'), 'leader_front_old');
  assert.equal(F.guideKind('Leader', 'sky'), 'leader_front_sky');
  assert.equal(F.guideKind('Leader'), 'leader_front_old');
});
