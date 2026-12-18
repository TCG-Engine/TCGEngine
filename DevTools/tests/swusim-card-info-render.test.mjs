// SWUSim card-info panel — what the panel BODY says (pure HTML-string builder, no DOM).
// Plan: docs/superpowers/plans/2026-12-18-swusim-card-info-preview.md (Task 4). The DOM lifecycle
// (open/close/stale/Escape/mobile) is proven in a real browser by DevTools/ui-harness/swusim-card-info-panel-xbrowser.mjs.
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
const body = (info, opts) => P.renderSections(info, opts || {});

const unit = {
  cardID: 'SOR_009', title: 'Some Unit', text: 'Raid 1 (This unit gets +1/+0 while attacking.)\n\nOn Attack: draw.',
  keywords: [
    { key: 'RAID', name: 'Raid', value: 2, meaning: 'This unit gets +X/+0 while attacking.', source: null },
    { key: 'SENTINEL', name: 'Sentinel', value: null, meaning: "Units in this arena can't attack your non-Sentinel units.", source: 'LOF_003' },
  ],
  effects: [{ id: 'CANT_BE_ATTACKED', label: "Can't be attacked", source: null, duration: 'Until end of phase' }],
};

test('the title and printed rules text are NOT repeated (the blown-up art already shows them)', () => {
  const h = body(unit);
  assert.doesNotMatch(h, /On Attack: draw/);
  assert.doesNotMatch(h, /Some Unit/);
  assert.doesNotMatch(h, /swuci-title|swuci-text/);
});
test('a keyword row shows its name, its value, and what it means', () => {
  const h = body(unit);
  assert.match(h, /Raid\s*2/);
  assert.match(h, /gets \+X\/\+0 while attacking/);
});
test('a granted keyword names where it came from (looked up by title when a lookup is supplied)', () => {
  const h = body(unit, { titleOf: (id) => (id === 'LOF_003' ? 'Anakin Skywalker' : id) });
  assert.match(h, /Anakin Skywalker/);
});
test('a lasting-effect row shows its label and its duration', () => {
  const h = body(unit);
  assert.match(h, /Can&#39;t be attacked|Can't be attacked/);
  assert.match(h, /Until end of phase/);
});
test('no keywords → no Keywords heading; no effects → no Effects heading', () => {
  const h = body({ cardID: 'SOR_095', title: 'X', text: 'plain', keywords: [], effects: [] });
  assert.doesNotMatch(h, /Keywords/i);
  assert.doesNotMatch(h, /Effects/i);
  assert.equal(h, '', 'a vanilla card has nothing to add to its art');
});
test('headings appear when their section has rows', () => {
  const h = body(unit);
  assert.match(h, /Keywords/);
  assert.match(h, /Lasting effects/);
});
test('card text and labels are HTML-escaped (a card or effect id must never inject markup)', () => {
  const h = body({ cardID: 'X', title: '<img src=x onerror=alert(1)>', text: '<script>alert(1)</script>',
    keywords: [{ key: 'K', name: '<script>alert(2)</script>', value: null, meaning: '<img src=x onerror=alert(3)>', source: null }],
    effects: [{ id: 'E', label: '<b>bold</b>', source: null, duration: null }] });
  assert.doesNotMatch(h, /<script>/);
  assert.doesNotMatch(h, /<img src=x/);
  assert.doesNotMatch(h, /<b>bold<\/b>/);
});
test('a null/undefined info renders to an empty string, never throws', () => {
  assert.equal(body(null), '');
  assert.equal(body(undefined), '');
  assert.equal(body({}), '');
});
test('the opponent-hidden answer renders nothing', () => {
  assert.equal(body({ hidden: true }), '');
});

test('a granted keyword shows how long it lasts, next to where it came from', () => {
  const h = body({ cardID: 'X', keywords: [{ key: 'RESTORE', name: 'Restore', value: 1, meaning: 'm', source: 'LOF_045', duration: 'Until end of phase' }], effects: [] },
    { titleOf: (id) => (id === 'LOF_045' ? 'Yaddle' : id) });
  assert.match(h, /from Yaddle/);
  assert.match(h, /Until end of phase/);
});
test('a lasting effect names the card that caused it', () => {
  const h = body({ cardID: 'X', keywords: [], effects: [{ id: 'SOR_092', label: '+2/+2', source: 'SOR_092', duration: 'Until end of phase' }] },
    { titleOf: (id) => (id === 'SOR_092' ? 'Overwhelming Barrage' : id) });
  assert.match(h, /\+2\/\+2/);
  assert.match(h, /from Overwhelming Barrage/);
  assert.match(h, /Until end of phase/);
});
