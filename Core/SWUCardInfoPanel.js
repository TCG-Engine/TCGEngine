// SWUSim card-info panel: hover (desktop) / long-press (mobile) shows a card's art, rules text, the unit's
// effective keywords with what they mean, and its lasting effects.
// Plan: docs/superpowers/plans/2026-12-18-swusim-card-info-preview.md · Spec: docs/superpowers/specs/2026-12-18-swusim-card-info-preview-design.md
//
// Opt-in: Core/jsInclude.js routes to this ONLY when folderPath == "SWUSim"; every other app keeps the cursor-following
// preview. Three sections, in order: (1) pure layout math (no DOM — unit-tested in node), (2) DOM + render + desktop
// lifecycle, (3) the mobile modal.
(function (root) {
  'use strict';

  var INSET = 16;                 // px from the viewport edge
  var DESKTOP_MAX_W = 420;
  var DESKTOP_W_FRAC = 0.34;
  // A leader's TWO faces sit side by side, so that panel is wider. 40vw (not more) keeps it clear of the card it
  // docked away from: a card in the right half starts no further left than ~vw/2 - 63.
  var DUAL_MAX_W = 560;
  var DUAL_W_FRAC = 0.40;
  var STACK_BELOW = 900;          // viewport width under which art stacks above the text
  var MOBILE_MAX_W = 480;

  // ── 1. Layout math ───────────────────────────────────────────────────────────────────────────────────────

  // Which edge the panel docks to: the half of the screen OPPOSITE the hovered card, so it never covers it.
  // A card centred exactly docks RIGHT (the board's own left-to-right reading order puts the action on the left).
  function dockSide(cardRect, vw) {
    var centre = (cardRect.left + cardRect.right) / 2;
    return centre > vw / 2 ? 'left' : 'right';
  }

  // Fixed placement, independent of the cursor: width min(420, 34vw), 16px inset, full height minus the insets.
  function desktopBox(vw, vh, side, dual) {
    var width = dual ? Math.min(DUAL_MAX_W, DUAL_W_FRAC * vw) : Math.min(DESKTOP_MAX_W, DESKTOP_W_FRAC * vw);
    return {
      left: side === 'left' ? INSET : vw - width - INSET,
      top: INSET,
      width: width,
      maxHeight: vh - 2 * INSET,
      stacked: vw < STACK_BELOW
    };
  }

  // Phone / touch: centred, never wider than the screen minus the insets.
  function mobileBox(vw, vh) {
    var width = Math.min(vw - 2 * INSET, MOBILE_MAX_W);
    return {
      left: Math.round((vw - width) / 2),
      top: INSET,
      width: width,
      maxHeight: vh - 2 * INSET
    };
  }

  // ── 2a. Body HTML (pure) ───────────────────────────────────────────────────────────────────────────────────

  var ICON_FILES = { AMBUSH: 'ambush', BOUNTY: 'bounty', GRIT: 'grit', HIDDEN: 'hidden', OVERWHELM: 'overwhelm',
                     RAID: 'raid', RESTORE: 'restore', SABOTEUR: 'saboteur', SENTINEL: 'sentinel' };

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  // info = the CardInfo.php answer (or {} / null for a static surface). opts.titleOf(cardID) names a granting card.
  // Sections with nothing to show are omitted entirely; a hidden / empty answer renders nothing.
  function renderSections(info, opts) {
    if (!info || info.hidden) return '';
    opts = opts || {};
    var titleOf = typeof opts.titleOf === 'function' ? opts.titleOf : function (id) { return id; };
    var h = '';
    // The art is already blown up and readable: the title and printed rules text are NOT repeated. The panel adds
    // only what the art cannot say — what each keyword means, and what is on the unit right now.
    var kws = info.keywords || [];
    if (kws.length) {
      h += '<h3 class="swuci-h">Keywords</h3><ul class="swuci-list">';
      kws.forEach(function (k) {
        var icon = ICON_FILES[k.key]
          ? '<img class="swuci-ico" alt="" src="' + esc((typeof window !== 'undefined' && window.location ? window.location.origin : '') + '/TCGEngine/Assets/Icons/' + ICON_FILES[k.key] + '.webp') + '" onerror="this.style.display=\'none\'">'
          : '';
        h += '<li class="swuci-row">' + icon + '<div><span class="swuci-name">' + esc(k.name || k.key) + (k.value ? ' ' + esc(k.value) : '') + '</span>'
          + (k.source || k.duration ? ' <span class="swuci-src">' + [k.source ? 'from ' + esc(titleOf(k.source)) : '', k.duration ? esc(k.duration) : ''].filter(Boolean).join(' · ') + '</span>' : '')
          + '<div class="swuci-mean">' + esc(k.meaning) + '</div></div></li>';
      });
      h += '</ul>';
    }
    var fx = info.effects || [];
    if (fx.length) {
      h += '<h3 class="swuci-h">Lasting effects</h3><ul class="swuci-list">';
      fx.forEach(function (e) {
        h += '<li class="swuci-row"><div><span class="swuci-name">' + esc(e.label || e.id) + '</span>'
          + (e.source || e.duration ? ' <span class="swuci-src">' + [e.source ? 'from ' + esc(titleOf(e.source)) : '', e.duration ? esc(e.duration) : ''].filter(Boolean).join(' · ') + '</span>' : '') + '</div></li>';
      });
      h += '</ul>';
    }
    return h;
  }

  // ── 2b. DOM + desktop lifecycle ──────────────────────────────────────────────────────────────────────────────

  var CSS = [
    '#swuCardInfo{position:fixed;z-index:100040;display:none;box-sizing:border-box;overflow:auto;overscroll-behavior:contain;',
    'background:rgba(14,16,22,.97);color:#e8eaf0;border:1px solid rgba(255,255,255,.16);border-radius:12px;padding:14px;',
    'box-shadow:0 12px 40px rgba(0,0,0,.6);font:14px/1.45 system-ui,-apple-system,"Segoe UI",sans-serif;pointer-events:none;',
    'opacity:0;transition:opacity .12s ease}',
    '#swuCardInfo[data-open="1"]{opacity:1}',
    '@media (prefers-reduced-motion:reduce){#swuCardInfo{transition:none}}',
    '#swuCardInfo[data-mode="modal"]{pointer-events:auto}',
    '#swuCardInfo .swuci-art{display:block;width:100%;max-width:300px;max-height:45vh;object-fit:contain;margin:0 auto 12px;border-radius:8px}',
    '#swuCardInfo[data-stacked="1"] .swuci-art{max-width:220px}',
    '#swuCardInfo .swuci-faces{display:flex;flex-direction:row;align-items:flex-start;justify-content:center;gap:8px;margin:0 0 12px}',
    '#swuCardInfo .swuci-faces .swuci-art{flex:none;width:auto;height:160px;max-width:none;max-height:none;margin:0}',
    '#swuCardInfo .swuci-h{margin:14px 0 6px;font-size:11px;letter-spacing:.09em;text-transform:uppercase;color:#9aa3b8;font-weight:600}',
    '#swuCardInfo .swuci-list{list-style:none;margin:0;padding:0}',
    '#swuCardInfo .swuci-row{display:flex;gap:10px;align-items:flex-start;margin:0 0 8px}',
    '#swuCardInfo .swuci-ico{width:22px;height:22px;flex:none;margin-top:1px}',
    '#swuCardInfo .swuci-name{font-weight:600}',
    '#swuCardInfo .swuci-src{color:#9aa3b8;font-size:12px}',
    '#swuCardInfo .swuci-mean{color:#c3c9d8;font-size:13px}',
    '#swuCardInfoScrim{position:fixed;inset:0;z-index:100039;display:none;background:rgba(0,0,0,.55)}',
    '#swuCardInfo .swuci-bar{position:sticky;top:-14px;z-index:2;display:flex;justify-content:flex-end;gap:8px;margin:-14px -14px 0;padding:8px 8px 0;pointer-events:none}',
    '#swuCardInfo .swuci-btn{pointer-events:auto;min-width:44px;height:44px;border-radius:22px;border:1px solid rgba(255,255,255,.25);',
    'background:rgba(40,44,56,.96);color:#fff;font:600 16px/1 system-ui,sans-serif;padding:0 14px;cursor:pointer;touch-action:manipulation}',
    '#swuCardInfo .swuci-btn:focus-visible{outline:2px solid #7fb2ff;outline-offset:2px}'
  ].join('');

  var el = null, scrim = null, styleEl = null;
  var mode = null;                 // null | 'hover' | 'modal'
  var token = 0;                   // bumped on every open/close: a stale fetch answer is ignored
  var closeTimer = null;
  var openedAt = 0;
  var lastOpts = null;
  var prevFocus = null, prevHtmlOverflow = '', prevBodyOverflow = '';
  var historyPushed = false, ignorePop = false;
  var CLOSE_GRACE_MS = 200;        // crossing the gap between two cards must not flicker
  var OPEN_GUARD_MS = 350;         // the finger-lift of the long-press that opened the modal must not close it

  function ensureDom() {
    if (el && document.body.contains(el)) return;
    if (!styleEl) { styleEl = document.createElement('style'); styleEl.textContent = CSS; document.head.appendChild(styleEl); }
    el = document.createElement('div'); el.id = 'swuCardInfo'; document.body.appendChild(el);
    scrim = document.createElement('div'); scrim.id = 'swuCardInfoScrim'; document.body.appendChild(scrim);
    scrim.addEventListener('click', onScrimClick);
  }

  function fieldVal(id) { var n = document.getElementById(id); return n ? n.value : ''; }
  function titleOf(id) { return typeof root.Cardtitle === 'function' ? (root.Cardtitle(id) || id) : id; }

  // What a surface can say with NO server round trip: the printed name + rules text from the card dictionary.
  function staticInfo(cardID) {
    if (!cardID) return {};
    var title = typeof root.Cardtitle === 'function' ? root.Cardtitle(cardID) : '';
    var text = typeof root.Cardtext === 'function' ? root.Cardtext(cardID) : '';
    return { cardID: cardID, title: title || '', text: text || '', keywords: [], effects: [] };
  }

  function fill(opts, info) {
    var faces = opts.faces && opts.faces.length > 1 ? opts.faces : null;
    var art = '';
    if (faces) {
      // A leader / leader unit shows BOTH faces at once (the old preview did), side by side on desktop and
      // stacked on a phone — never a flip the player has to discover.
      art = '<div class="swuci-faces">' + faces.map(function (f) { return '<img class="swuci-art" alt="" src="' + esc(f) + '">'; }).join('') + '</div>';
    } else if (opts.artSrc || (opts.faces && opts.faces[0])) {
      art = '<img class="swuci-art" alt="" src="' + esc((opts.faces && opts.faces[0]) || opts.artSrc) + '">';
    }
    var bar = mode === 'modal'
      ? '<div class="swuci-bar"><button type="button" class="swuci-btn" data-swuci-close aria-label="Close card preview">&#10005;</button></div>' : '';
    el.innerHTML = bar + art + '<div class="swuci-body">' + renderSections(info, { titleOf: titleOf }) + '</div>';
    Array.prototype.forEach.call(el.querySelectorAll('.swuci-faces img.swuci-art'), function (im) { im.addEventListener('load', sizeFaces); });
    if (mode === 'modal') {
      var c = el.querySelector('[data-swuci-close]'); if (c) c.addEventListener('click', function (e) { e.stopPropagation(); close(); });
    }
  }

  // A leader's two faces sit SIDE BY SIDE at the SAME HEIGHT (the leader is landscape, the leader unit portrait):
  // the largest height at which the pair fills the panel's width, capped to the panel's height. Runs again as each
  // image reports its real size and whenever the panel is re-placed.
  function sizeFaces() {
    var box = el && el.querySelector('.swuci-faces');
    if (!box) return;
    var imgs = Array.prototype.slice.call(box.querySelectorAll('img.swuci-art'));
    var sum = 0;
    for (var i = 0; i < imgs.length; i++) {
      if (!imgs[i].naturalWidth || !imgs[i].naturalHeight) return;   // not loaded yet — its load event calls back
      sum += imgs[i].naturalWidth / imgs[i].naturalHeight;
    }
    var h = Math.min((box.clientWidth - (imgs.length - 1) * 8) / sum, parseFloat(el.style.maxHeight) - 2 * 14);
    if (!(h > 0)) return;
    imgs.forEach(function (im) { im.style.height = Math.floor(h) + 'px'; });
  }

  function place() {
    if (!el || !mode) return;
    var vw = root.innerWidth, vh = root.innerHeight, b;
    var dual = !!(lastOpts && lastOpts.faces && lastOpts.faces.length > 1);
    if (mode === 'modal') b = mobileBox(vw, vh);
    else {
      var r = lastOpts && lastOpts.cardEl && lastOpts.cardEl.getBoundingClientRect ? lastOpts.cardEl.getBoundingClientRect() : { left: vw / 2, right: vw / 2 };
      b = desktopBox(vw, vh, dockSide(r, vw), dual);
    }
    el.style.left = b.left + 'px'; el.style.top = b.top + 'px'; el.style.width = b.width + 'px'; el.style.maxHeight = b.maxHeight + 'px';
    el.setAttribute('data-stacked', b.stacked ? '1' : '0');
    sizeFaces();
  }

  // Ask the server for what is true NOW (effective keywords, lasting effects). A refusal / failure leaves the static
  // content standing — the panel never goes blank because the network or the visibility rule said no.
  function fetchInfo(opts, myToken) {
    if (!opts.mzID || typeof root.fetch !== 'function') return;
    var q = 'gameName=' + encodeURIComponent(fieldVal('gameName')) + '&playerID=' + encodeURIComponent(fieldVal('playerID'))
      + '&viewerPerspective=' + encodeURIComponent(fieldVal('viewerPerspective')) + '&authKey=' + encodeURIComponent(fieldVal('authKey'))
      + '&mzID=' + encodeURIComponent(opts.mzID);
    root.fetch(root.location.origin + '/TCGEngine/SWUSim/CardInfo.php?' + q, { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (info) {
        if (myToken !== token || !info || info.hidden || !info.cardID) return;
        // Only the body: replacing the whole panel would drop the ✕'s focus and reset the scroll position.
        var body = el && el.querySelector('.swuci-body');
        if (body) body.innerHTML = renderSections(info, { titleOf: titleOf });
        place();
      })
      .catch(function () { /* static content stays */ });
  }

  function show(opts, asMode) {
    ensureDom();
    clearTimeout(closeTimer);
    var wasOpen = mode !== null;
    mode = asMode; token++; lastOpts = opts; openedAt = Date.now();
    el.setAttribute('data-mode', mode);
    fill(opts, staticInfo(opts.cardID));
    place();
    el.style.display = 'block';
    void el.offsetWidth;   // commit display:block so the opacity transition runs
    el.setAttribute('data-open', '1');
    if (!wasOpen) { document.addEventListener('keydown', onKey, true); root.addEventListener('resize', place); }
    fetchInfo(opts, token);
  }

  // Desktop hover. Reopening on another card swaps the content in place — no close/reopen flash.
  function open(opts) {
    if (mode === 'modal') return;
    el && el.removeAttribute('role'); el && el.removeAttribute('aria-modal');
    show(opts || {}, 'hover');
  }

  // Close after a short grace so the pointer can cross the gap between two cards without a flicker.
  function closeSoon() {
    if (mode !== 'hover') return;
    clearTimeout(closeTimer);
    closeTimer = setTimeout(close, CLOSE_GRACE_MS);
  }

  function close() {
    clearTimeout(closeTimer);
    token++;
    if (!el) return;
    var wasModal = mode === 'modal';
    mode = null;
    el.removeAttribute('data-open'); el.style.display = 'none'; el.innerHTML = '';
    el.removeAttribute('role'); el.removeAttribute('aria-modal'); el.removeAttribute('aria-label');
    if (scrim) scrim.style.display = 'none';
    document.removeEventListener('keydown', onKey, true);
    root.removeEventListener('resize', place);
    if (wasModal) unlock();
  }

  function isOpen() { return mode !== null; }
  function currentMode() { return mode; }

  function onKey(e) {
    if (e.key === 'Escape' || e.key === 'Esc') { close(); }
  }

  // ── 3. Mobile modal ───────────────────────────────────────────────────────────────────────────────────────────

  function lock() {
    prevHtmlOverflow = document.documentElement.style.overflow; prevBodyOverflow = document.body.style.overflow;
    document.documentElement.style.overflow = 'hidden'; document.body.style.overflow = 'hidden';
  }
  function unlock() {
    document.documentElement.style.overflow = prevHtmlOverflow; document.body.style.overflow = prevBodyOverflow;
    if (prevFocus && typeof prevFocus.focus === 'function' && document.contains(prevFocus)) { try { prevFocus.focus({ preventScroll: true }); } catch (e) { /* gone */ } }
    prevFocus = null;
    if (historyPushed) { historyPushed = false; if (root.history && root.history.state && root.history.state.swuci) { ignorePop = true; root.history.back(); } }
  }

  // Long-press (touch): centred modal with a dim scrim. Closes by ✕, a tap outside, Escape, or Back.
  function openModal(opts) {
    opts = opts || {};
    if (mode === 'modal') { close(); }
    prevFocus = document.activeElement;
    show(opts, 'modal');
    el.setAttribute('role', 'dialog'); el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-label', (staticInfo(opts.cardID).title) || 'Card details');
    scrim.style.display = 'block';
    lock();
    var c = el.querySelector('[data-swuci-close]'); if (c) { try { c.focus({ preventScroll: true }); } catch (e) { c.focus(); } }
    try { if (root.history && !(root.history.state && root.history.state.swuci)) { root.history.pushState({ swuci: 1 }, ''); historyPushed = true; } } catch (e) { /* sandboxed */ }
  }

  function onScrimClick(e) {
    if (mode !== 'modal') return;
    e.preventDefault(); e.stopPropagation();           // the closing tap never reaches the board
    if (Date.now() - openedAt < OPEN_GUARD_MS) return;  // …and the long-press's own finger-lift never closes it
    close();
  }

  if (typeof root.addEventListener === 'function') {
    root.addEventListener('popstate', function () {
      if (ignorePop) { ignorePop = false; return; }
      if (mode === 'modal') { historyPushed = false; close(); }
    });
  }

  var api = root.SWUCardInfoPanel = root.SWUCardInfoPanel || {};
  api.dockSide = dockSide;
  api.desktopBox = desktopBox;
  api.mobileBox = mobileBox;
  api.renderSections = renderSections;
  api._esc = esc;
  api.open = open;
  api.openModal = openModal;
  api.closeSoon = closeSoon;
  api.close = close;
  api.isOpen = isOpen;
  api.mode = currentMode;
})(typeof window !== 'undefined' ? window : this);
