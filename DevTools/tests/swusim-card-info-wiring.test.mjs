// SWUSim card-info panel — the routing in Core/jsInclude.js (SWUSim opts in; every other app is untouched).
// Plan: docs/superpowers/plans/2026-12-18-swusim-card-info-preview.md (Task 6). Node `vm` slices, no browser.
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const js = fs.readFileSync(new URL('../../Core/jsInclude.js', import.meta.url), 'utf8');
const slice = (from, to) => {
  const a = js.indexOf(from), b = js.indexOf(to, a + 1);
  assert.ok(a !== -1, `slice start not found: ${from}`); assert.ok(b > a, `slice end not found: ${to}`);
  return js.slice(a, b);
};
const helpers = slice('function UseSWUCardInfoPanel()', 'function ShowDetail(');
const hide = slice('function HideCardDetail(force) {', '// The click that ends a pinned preview');
const showDetailHead = slice('function ShowDetail(', 'var el = document.getElementById("cardDetail");');

function env({ folder = 'SWUSim', panel = true, panelOpen = false, panelMode = null } = {}) {
  const calls = [];
  const els = { folderPath: folder === null ? null : { value: folder }, cardDetail: { style: {}, querySelectorAll: () => [] } };
  const win = {};
  if (panel) win.SWUCardInfoPanel = {
    open: (o) => calls.push(['open', o]), openModal: (o) => calls.push(['openModal', o]), close: () => calls.push(['close']),
    closeSoon: () => calls.push(['closeSoon']), isOpen: () => panelOpen, mode: () => panelMode,
  };
  const ctx = {
    window: win, calls, console, document: { getElementById: (id) => els[id] || null },
    freezeCardDetailUntilMouseMove: false, cardDetailPersistent: false, cardDetailPinned: false, cardDetailRequestToken: 0,
    showDetailTimeout: null, clearTimeout() {}, HideCardDetailScrim() {},
    IsTouchPreviewEvent: (e) => !!(e && e.type === 'touchlongpress'),
  };
  ctx.globalThis = ctx; vm.createContext(ctx);
  vm.runInContext(helpers + '\n' + hide, ctx);
  return ctx;
}
const node = (attrs = {}, matches = {}) => ({ closest: (sel) => { for (const k of Object.keys(matches)) if (sel.includes(k)) return matches[k]; return null; }, getAttribute: (n) => attrs[n] ?? null });

test('SWUSim with the panel loaded opts in; any other app does not', () => {
  assert.equal(env().UseSWUCardInfoPanel(), true);
  assert.equal(env({ folder: 'SWUDeck' }).UseSWUCardInfoPanel(), false);
  assert.equal(env({ folder: 'AzukiSim' }).UseSWUCardInfoPanel(), false);
  assert.equal(env({ folder: null }).UseSWUCardInfoPanel(), false);
});
test('SWUSim WITHOUT the panel script loaded falls back to the old preview (never a dead hover)', () => {
  assert.equal(env({ panel: false }).UseSWUCardInfoPanel(), false);
});
test('ShowDetail delegates to the panel BEFORE it builds the legacy <img> (source order)', () => {
  assert.match(showDetailHead, /UseSWUCardInfoPanel\(\)[^\n]*ShowSWUCardInfo\(/);
  assert.ok(showDetailHead.indexOf('ShowSWUCardInfo(') < showDetailHead.length, 'delegate sits in the head of ShowDetail');
});
test('CardID is recovered from art paths, faces and mock prefixes stripped', () => {
  const c = env();
  assert.equal(c.SWUCardIDFromArtSrc('/TCGEngine/AppCore/SWU/Images/WebpImages/SOR_009.webp'), 'SOR_009');
  assert.equal(c.SWUCardIDFromArtSrc('http://x/WebpImages/mock_HMW_002_back.webp?v=3'), 'HMW_002');
  assert.equal(c.SWUCardIDFromArtSrc('/i18n/fr/WebpImages/SOR_T02.webp'), 'SOR_T02');
  assert.equal(c.SWUCardIDFromArtSrc(''), '');
});
test('a hover opens the docked panel with the host unit\'s mzID', () => {
  const c = env(); const host = node({ 'data-mzid': 'p1GroundArena-3' });
  const t = node({}, { 'data-mzid': host, a: { id: 'the-a' } });
  c.ShowSWUCardInfo({ type: 'mouseover', target: t }, '/x/WebpImages/SOR_009.webp', null);
  assert.equal(c.calls[0][0], 'open');
  assert.equal(c.calls[0][1].mzID, 'p1GroundArena-3');
  assert.equal(c.calls[0][1].cardID, 'SOR_009');
});
test('a long-press (touchlongpress) opens the MODAL, not the hover panel', () => {
  const c = env(); const t = node({}, { 'data-mzid': node({ 'data-mzid': 'p2GroundArena-0' }) });
  c.ShowSWUCardInfo({ type: 'touchlongpress', target: t }, '/x/WebpImages/SOR_009.webp', null);
  assert.equal(c.calls[0][0], 'openModal');
});
test('a sub-card (upgrade sliver) is never asked about by its HOST unit\'s mzID', () => {
  const c = env(); const t = node({}, { 'data-mzid': node({ 'data-mzid': 'p1GroundArena-0' }) });
  c.ShowSWUCardInfo({ type: 'mouseover', target: t }, '/x/WebpImages/SOR_T02.webp', null, { noMz: true });
  assert.equal(c.calls[0][1].mzID, '');
  assert.equal(c.calls[0][1].cardID, 'SOR_T02');
});
test('two-faced leaders pass both faces through', () => {
  const c = env(); c.ShowSWUCardInfo({ type: 'mouseover', target: node() }, '/x/SOR_005.webp', ['/x/SOR_005.webp', '/x/SOR_005_back.webp']);
  assert.deepEqual(Array.from(c.calls[0][1].faces), ['/x/SOR_005.webp', '/x/SOR_005_back.webp']);
});
test('HideCardDetail(): hover panel closes SOON; forced hide closes NOW', () => {
  let c = env({ panelOpen: true, panelMode: 'hover' }); c.HideCardDetail(); assert.deepEqual(c.calls.map(x => x[0]), ['closeSoon']);
  c = env({ panelOpen: true, panelMode: 'hover' }); c.HideCardDetail(true); assert.deepEqual(c.calls.map(x => x[0]), ['close']);
});
test('HideCardDetail(): a stray non-forced hide (phone synthetic mouseout) never closes the modal', () => {
  const c = env({ panelOpen: true, panelMode: 'modal' }); c.HideCardDetail();
  assert.deepEqual(c.calls, []);
});
test('HideCardDetail(): a forced hide DOES close the modal', () => {
  const c = env({ panelOpen: true, panelMode: 'modal' }); c.HideCardDetail(true);
  assert.deepEqual(c.calls.map(x => x[0]), ['close']);
});
test('apps without the panel: HideCardDetail never touches it', () => {
  const c = env({ folder: 'SWUDeck', panel: false }); c.HideCardDetail(true);
  assert.deepEqual(c.calls, []);
});
test('the click-pinned deck peek keeps the legacy pinned preview', () => {
  assert.match(slice('function PinTopCardPeek(', '// Twin Suns mini-board thumbnails'), /_swuLegacyCardPreview = true/);
});
test('the long-press end does not hide a modal that the long-press itself just opened', () => {
  assert.match(slice('function EndCardDetailLongPress(', 'document.addEventListener("touchstart"'), /!cardDetailPersistent && !IsSWUCardInfoModalOpen\(\)/);
});
