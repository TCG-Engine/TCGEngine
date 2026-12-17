/* Framing editor for the mock-card builder (zzPreviewTool.php): place an uploaded render on the OFFICIAL canvas — drag, zoom (slider + number),
 * fine offsets — with the reader's zone guides drawn over it. Spec: docs/superpowers/specs/2026-12-17-swusim-mock-builder-image-reader-design.md.
 *
 * ONE framing rule, shared with the server (AppCore/SWU/MockArt.php SWUMockFrame):
 *     scale = zoom × cover      (cover = the scale at which the image just fills the canvas; zoom 1 = "fills")
 *     the image is centred on the canvas, then shifted by (offsetX, offsetY) canvas pixels; anything uncovered is black.
 * The parameters {zoom, offsetX, offsetY} are the single source of truth: the preview is drawn from them, and on Save the server re-applies them
 * to the ORIGINAL upload (so the saved art is never cut from this preview).
 *
 * Pure functions first (unit-tested in Node), then the DOM component. No dependencies.
 */
(function (root) {
  'use strict';

  var ZOOM_MIN = 0.25, ZOOM_MAX = 4;
  var CANVASES = { Leader: [628, 450], Base: [628, 450], Unit: [450, 628], PilotUnit: [450, 628], Event: [450, 628], Upgrade: [450, 628], Token: [450, 628], LeaderBack: [450, 628] };
  var GUIDE_KIND = { Unit: 'unit', PilotUnit: 'unit_pilot', Event: 'event', Upgrade: 'upgrade', Token: 'token_unit', Base: 'base', LeaderBack: 'leader_back' };

  function clampZoom(z) { z = Number(z); if (!isFinite(z)) return 1; return Math.max(ZOOM_MIN, Math.min(ZOOM_MAX, z)); }
  function round1(n) { var r = Math.round(Number(n) * 10) / 10; return r === 0 ? 0 : r; }   // never -0
  function cover(iw, ih, cw, ch) { return Math.max(cw / iw, ch / ih); }
  function fill() { return { zoom: 1, offsetX: 0, offsetY: 0 }; }
  function fit(iw, ih, cw, ch) { return { zoom: clampZoom(Math.min(cw / iw, ch / ih) / cover(iw, ih, cw, ch)), offsetX: 0, offsetY: 0 }; }

  // Where the image lies on the canvas, in canvas pixels.
  function placement(s, iw, ih, cw, ch) {
    var scale = clampZoom(s.zoom) * cover(iw, ih, cw, ch);
    var w = iw * scale, h = ih * scale;
    return { scale: scale, w: w, h: h, x: (cw - w) / 2 + s.offsetX, y: (ch - h) / 2 + s.offsetY };
  }

  // A new zoom that keeps the image point under canvas point (px, py) where it is (wheel zoom about the pointer).
  function zoomAbout(s, newZoom, px, py, iw, ih, cw, ch) {
    var p0 = placement(s, iw, ih, cw, ch);
    var u = (px - p0.x) / p0.scale, v = (py - p0.y) / p0.scale;
    var z = clampZoom(newZoom), s2 = z * cover(iw, ih, cw, ch);
    return { zoom: z, offsetX: (px - u * s2) - (cw - iw * s2) / 2, offsetY: (py - v * s2) - (ch - ih * s2) / 2 };
  }

  function dragBy(s, dx, dy) { return { zoom: s.zoom, offsetX: s.offsetX + dx, offsetY: s.offsetY + dy }; }

  var KEYS = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
  function nudge(s, key, shift) {
    var d = KEYS[key]; if (!d) return null;
    var n = shift ? 10 : 1;
    return { zoom: s.zoom, offsetX: s.offsetX + d[0] * n, offsetY: s.offsetY + d[1] * n };
  }

  function guideKind(kind, layout) {
    if (kind === 'Leader') return layout === 'sky' ? 'leader_front_sky' : 'leader_front_old';
    return GUIDE_KIND[kind] || null;
  }

  var api = { ZOOM_MIN: ZOOM_MIN, ZOOM_MAX: ZOOM_MAX, CANVASES: CANVASES, clampZoom: clampZoom, round1: round1, cover: cover, fill: fill, fit: fit,
              placement: placement, zoomAbout: zoomAbout, dragBy: dragBy, nudge: nudge, guideKind: guideKind };

  // ── the DOM component ─────────────────────────────────────────────────────────────────────────────────────────────────
  var CSS = '.fe{display:grid;gap:10px;max-width:760px}.fe label{display:inline-block;margin:0 6px 0 0;font-size:12px;color:#9cdcfe}'
    + '.fe-row{display:flex;flex-wrap:wrap;gap:8px;align-items:center}'
    + '.fe-stage{position:relative;width:100%;max-width:420px;margin:0 auto;outline:none;touch-action:none;cursor:grab;user-select:none;border:1px solid #555;background:#000}'
    + '.fe-stage:focus-visible{box-shadow:0 0 0 2px #0e639c}.fe-stage.dragging{cursor:grabbing}'
    + '.fe-canvas{display:block;width:100%;height:auto}'
    + '.fe-guides{position:absolute;inset:0;pointer-events:none}'
    + '.fe-guide{position:absolute;box-sizing:border-box;border:1px solid rgba(255,0,90,.9);background:rgba(255,0,90,.08);color:#ff0;font:10px/1 system-ui,sans-serif;overflow:hidden}'
    + '.fe-guide>span{background:rgba(0,0,0,.55);padding:0 2px}'
    + '.fe select{padding:4px;background:#333;color:#eee;border:1px solid #555;border-radius:4px;font:inherit}'
    + '.fe input[type=number]{width:60px;padding:4px;background:#333;color:#eee;border:1px solid #555;border-radius:4px}'
    + '.fe input[type=range]{width:110px}.fe button{padding:5px 10px;font-size:13px}'
    + '.fe-notice{min-height:1.2em;font-size:12px;color:#e8c36a}';

  function el(tag, attrs, kids) {
    var e = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { if (k === 'text') e.textContent = attrs[k]; else e.setAttribute(k, attrs[k]); });
    (kids || []).forEach(function (c) { e.appendChild(c); });
    return e;
  }

  function FramingEditor(mount, zonesJson, opts) {
    this.opts = opts || {};
    if (!document.getElementById('fe-css')) { var st = el('style', { id: 'fe-css' }); st.textContent = CSS; document.head.appendChild(st); }
    this.zones = (zonesJson && zonesJson.kinds) || {};
    this.kind = this.opts.lockKind || 'Unit'; this.layout = 'old';
    this.img = null; this.file = null; this.state = fill();
    this.mount = mount;
    this._build();
    this._setCanvasSize();
    this._draw(); this._syncControls(); this._drawGuides();
  }

  FramingEditor.prototype._build = function () {
    var self = this;
    var kindLabel = el('label', { text: 'Card kind' });
    var kindSel = el('select', { 'data-fe': 'kind' });
    [['Unit', 'Unit'], ['PilotUnit', 'Pilot unit'], ['Event', 'Event'], ['Upgrade', 'Upgrade'], ['Token', 'Token unit'], ['Base', 'Base'], ['Leader', 'Leader front'], ['LeaderBack', 'Leader back']]
      .forEach(function (o) { kindSel.appendChild(el('option', { value: o[0], text: o[1] })); });
    var file = el('input', { type: 'file', accept: 'image/*', 'data-fe': 'file' });
    var layoutSel = el('select', { 'data-fe': 'layout', title: 'Leader front layout the guides show' });
    layoutSel.appendChild(el('option', { value: 'old', text: 'pre-SKY layout' })); layoutSel.appendChild(el('option', { value: 'sky', text: 'SKY layout' }));
    var canvas = el('canvas', { 'class': 'fe-canvas', 'data-fe': 'canvas' });
    var guides = el('div', { 'class': 'fe-guides', 'data-fe': 'guides' });
    var stage = el('div', { 'class': 'fe-stage', tabindex: '0', 'data-fe': 'stage', 'aria-label': 'Card frame: drag to move, wheel to zoom, arrow keys to nudge' }, [canvas, guides]);
    var slider = el('input', { type: 'range', min: String(ZOOM_MIN * 100), max: String(ZOOM_MAX * 100), step: '1', value: '100', 'data-fe': 'zoom-slider', 'aria-label': 'Zoom' });
    var zoomNum = el('input', { type: 'number', min: String(ZOOM_MIN * 100), max: String(ZOOM_MAX * 100), step: '1', value: '100', 'data-fe': 'zoom-number', 'aria-label': 'Zoom percent' });
    var xNum = el('input', { type: 'number', step: '1', value: '0', 'data-fe': 'offset-x', 'aria-label': 'Offset X' });
    var yNum = el('input', { type: 'number', step: '1', value: '0', 'data-fe': 'offset-y', 'aria-label': 'Offset Y' });
    var bFill = el('button', { type: 'button', 'data-fe': 'fill', text: 'Fill' }), bFit = el('button', { type: 'button', 'data-fe': 'fit', text: 'Fit' }), bReset = el('button', { type: 'button', 'data-fe': 'reset', text: 'Reset' });
    var gChk = el('input', { type: 'checkbox', checked: 'checked', 'data-fe': 'guides-toggle' });
    var notice = el('div', { 'class': 'fe-notice', role: 'status', 'data-fe': 'notice' });
    this.dom = { kind: kindSel, file: file, layout: layoutSel, canvas: canvas, guides: guides, stage: stage, slider: slider, zoomNum: zoomNum, xNum: xNum, yNum: yNum, notice: notice, gChk: gChk, layoutWrap: null };
    var layoutWrap = el('span', { 'data-fe': 'layout-wrap', style: 'display:none' }, [layoutSel]);
    this.dom.layoutWrap = layoutWrap;
    var root = el('div', { 'class': 'fe' }, [
      el('div', { 'class': 'fe-row' }, [kindLabel, kindSel, file]),
      stage,
      el('div', { 'class': 'fe-row' }, [el('label', { text: 'Zoom %' }), slider, zoomNum, el('label', { text: 'X' }), xNum, el('label', { text: 'Y' }), yNum]),
      el('div', { 'class': 'fe-row' }, [bFill, bFit, bReset, el('label', { text: 'Guides' }), gChk, layoutWrap]),
      notice]);
    this.mount.appendChild(root);
    if (this.opts.lockKind) { kindSel.value = this.opts.lockKind; kindLabel.style.display = 'none'; kindSel.style.display = 'none'; }   // the back of a leader is always LeaderBack

    kindSel.addEventListener('change', function () { self.setKind(kindSel.value); });
    layoutSel.addEventListener('change', function () { self.layout = layoutSel.value; self._drawGuides(); });
    file.addEventListener('change', function () { if (file.files && file.files[0]) self.setFile(file.files[0]); });
    gChk.addEventListener('change', function () { guides.style.display = gChk.checked ? '' : 'none'; });
    bFill.addEventListener('click', function () { self._set(fill()); });
    bFit.addEventListener('click', function () { if (self.img) self._set(fit(self.img.naturalWidth, self.img.naturalHeight, self.cw, self.ch)); });
    bReset.addEventListener('click', function () { self._set(fill()); self._notice(''); });
    slider.addEventListener('input', function () { self._set({ zoom: clampZoom(Number(slider.value) / 100), offsetX: self.state.offsetX, offsetY: self.state.offsetY }); });
    zoomNum.addEventListener('input', function () { if (zoomNum.value !== '') self._set({ zoom: clampZoom(Number(zoomNum.value) / 100), offsetX: self.state.offsetX, offsetY: self.state.offsetY }, true); });
    zoomNum.addEventListener('change', function () { self._syncControls(); });
    [xNum, yNum].forEach(function (n) { n.addEventListener('input', function () {
      if (n.value === '' || !isFinite(Number(n.value))) return;
      self._set({ zoom: self.state.zoom, offsetX: Number(xNum.value), offsetY: Number(yNum.value) }, true); }); });

    // drag (pointer events: mouse, touch and pen)
    var drag = null;
    stage.addEventListener('pointerdown', function (e) { if (!self.img) return; stage.focus(); drag = { id: e.pointerId, x: e.clientX, y: e.clientY }; stage.classList.add('dragging'); try { stage.setPointerCapture(e.pointerId); } catch (_) {} });
    stage.addEventListener('pointermove', function (e) {
      if (!drag || e.pointerId !== drag.id) return;
      var k = canvas.width / canvas.getBoundingClientRect().width;     // CSS px → canvas px
      self._set(dragBy(self.state, (e.clientX - drag.x) * k, (e.clientY - drag.y) * k));
      drag.x = e.clientX; drag.y = e.clientY;
    });
    function end(e) { if (drag && e.pointerId === drag.id) { drag = null; stage.classList.remove('dragging'); } }
    stage.addEventListener('pointerup', end); stage.addEventListener('pointercancel', end);
    // wheel: zoom about the pointer
    stage.addEventListener('wheel', function (e) {
      if (!self.img) return;
      e.preventDefault();
      var r = canvas.getBoundingClientRect(), k = canvas.width / r.width;
      var z = self.state.zoom * Math.exp(-e.deltaY * 0.0015);
      self._set(zoomAbout(self.state, z, (e.clientX - r.left) * k, (e.clientY - r.top) * k, self.img.naturalWidth, self.img.naturalHeight, self.cw, self.ch));
    }, { passive: false });
    // keys
    stage.addEventListener('keydown', function (e) {
      if (!self.img) return;
      var s = nudge(self.state, e.key, e.shiftKey);
      if (s) { e.preventDefault(); self._set(s); }
    });
  };

  FramingEditor.prototype._notice = function (msg) { this.dom.notice.textContent = msg || ''; };

  FramingEditor.prototype._setCanvasSize = function () {
    var wh = CANVASES[this.kind]; this.cw = wh[0]; this.ch = wh[1];
    this.dom.canvas.width = this.cw; this.dom.canvas.height = this.ch;
  };

  FramingEditor.prototype._set = function (s, keepBoxes) {
    this.state = { zoom: clampZoom(s.zoom), offsetX: s.offsetX, offsetY: s.offsetY };
    this._draw();
    this._syncControls(keepBoxes);      // while typing in a number box, leave THAT box alone but keep the slider in step
    this.mount.dispatchEvent(new CustomEvent('framing', { detail: this.getState() }));
  };

  FramingEditor.prototype._syncControls = function (keepNumbers) {
    this.dom.slider.value = String(Math.round(this.state.zoom * 100));
    if (keepNumbers) return;
    this.dom.zoomNum.value = String(round1(this.state.zoom * 100));
    this.dom.xNum.value = String(round1(this.state.offsetX));
    this.dom.yNum.value = String(round1(this.state.offsetY));
  };

  FramingEditor.prototype._paint = function (ctx, scale) {
    ctx.save(); ctx.fillStyle = '#000'; ctx.fillRect(0, 0, this.cw * scale, this.ch * scale);
    if (this.img) {
      var p = placement(this.state, this.img.naturalWidth, this.img.naturalHeight, this.cw, this.ch);
      ctx.imageSmoothingEnabled = true; ctx.imageSmoothingQuality = 'high';
      ctx.drawImage(this.img, p.x * scale, p.y * scale, p.w * scale, p.h * scale);
    }
    ctx.restore();
  };
  FramingEditor.prototype._draw = function () { this._paint(this.dom.canvas.getContext('2d'), 1); };

  FramingEditor.prototype._drawGuides = function () {
    var g = this.dom.guides; g.innerHTML = '';
    var kind = guideKind(this.kind, this.layout), spec = kind && this.zones[kind];
    this.dom.layoutWrap.style.display = this.kind === 'Leader' ? '' : 'none';
    if (!spec) return;
    Object.keys(spec.zones).forEach(function (name) {
      var z = spec.zones[name];
      var d = el('div', { 'class': 'fe-guide', 'data-zone': name, style: 'left:' + z.x * 100 + '%;top:' + z.y * 100 + '%;width:' + z.w * 100 + '%;height:' + z.h * 100 + '%' }, [el('span', { text: z.label || name })]);
      g.appendChild(d);
    });
  };

  FramingEditor.prototype.setKind = function (kind) {
    if (!CANVASES[kind]) return;
    var oldWH = CANVASES[this.kind], newWH = CANVASES[kind];
    this.kind = kind; this.dom.kind.value = kind;
    var flipped = (oldWH[0] > oldWH[1]) !== (newWH[0] > newWH[1]);
    this._setCanvasSize();
    if (flipped) {
      this.state = fill();
      this._notice('Changed to a ' + (newWH[0] > newWH[1] ? 'landscape' : 'portrait') + ' card: the image was re-framed (Fill).');
    } else { this._notice(''); }
    this._draw(); this._syncControls(); this._drawGuides();
    this.mount.dispatchEvent(new CustomEvent('framing', { detail: this.getState() }));
  };

  FramingEditor.prototype.setFile = function (file) {
    var self = this, url = URL.createObjectURL(file), img = new Image();
    return new Promise(function (resolve, reject) {
      img.onload = function () { self.img = img; self.file = file; self.state = fill(); self._notice(''); self._draw(); self._syncControls(); self.mount.dispatchEvent(new CustomEvent('framing', { detail: self.getState() })); resolve(); };
      img.onerror = function () { self._notice('That file could not be read as an image.'); reject(new Error('bad image')); };
      img.src = url;
    });
  };

  FramingEditor.prototype.setState = function (s) { this._set(s); };
  FramingEditor.prototype.getState = function () { return { zoom: round1(this.state.zoom * 1000) / 1000, offsetX: round1(this.state.offsetX), offsetY: round1(this.state.offsetY), kind: this.kind, canvas: [this.cw, this.ch] }; };
  FramingEditor.prototype.hasImage = function () { return !!this.img; };
  FramingEditor.prototype.getFile = function () { return this.file; };
  FramingEditor.prototype.getImageSize = function () { return this.img ? [this.img.naturalWidth, this.img.naturalHeight] : null; };
  // The framed canvas (no guides) as a PNG data URL at `scale`× the official size — what the reader reads.
  FramingEditor.prototype.getFramedPng = function (scale) {
    scale = scale || 2;
    var c = document.createElement('canvas'); c.width = this.cw * scale; c.height = this.ch * scale;
    this._paint(c.getContext('2d'), scale);
    return c.toDataURL('image/png');
  };

  api.FramingEditor = FramingEditor;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  root.MockFraming = api;
})(typeof window !== 'undefined' ? window : globalThis);
