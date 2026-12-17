/* mock.js — the live mocks' interactions. ⚠ MOCKUP, NOT SHIPPED UI.
 *
 * Six mocks on one page (Desktop / Mobile × 2P / 3P / 4P), one switcher. Each `.mockwrap` is wired
 * on its own: popups for any seat's discard / deck / resources / hand, a full-size card view, the
 * HUD's Undo menu and settings, the chat tray (open / close / filter / send / dock on desktop), the
 * Home tiles toggle + Zoom in (3P / 4P), and the two TEMPORARY board events — an opponent's "played"
 * flyout beside THAT opponent's board, and the chat toast — fired on first show and by Simulate.
 *
 * Data that is not in the markup comes from window.MOCK (build.py's mock_data()).
 * Plain DOM, no dependencies, no build step.
 */
(() => {
  'use strict';
  const M = window.MOCK;
  if (!M) return;

  const FLYOUT_MS = 2600;   // keep in step with depth.css @keyframes flyout-life
  const TOAST_MS = 4200;    // keep in step with depth.css @keyframes toast-life
  const STILL = /[?&]still\b/.test(location.search);

  const esc = (t) => String(t).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const portrait = (id) => `${M.img}/${id}.webp`;
  const square = (id) => `${M.sq}/${id}.webp`;
  const backOf = (seat) => `${M.backs}/${M.seats[seat].cardback}.webp`;
  const nameOf = (seat) => (seat === 'me' ? 'Your' : M.seats[seat].name + '’s');
  const visible = (el) => !!el && el.getClientRects().length > 0;

  // ── hand overlap, solved from the REAL track width ──
  // Each card after the first slides left by just enough for the row to fit its track, never less
  // than 12px. Hidden hands (another mock, the other layout) are skipped and solved when shown.
  function solveHands(root) {
    root.querySelectorAll('.hand, .rhand').forEach((h) => {
      if (!visible(h) || h.clientWidth === 0) return;
      const cards = [...h.querySelectorAll(':scope > .h')].filter(visible);   // a stacked hand shows one
      const n = cards.length;
      if (n < 2) return;
      const hw = cards[0].getBoundingClientRect().width;
      const gap = parseFloat(getComputedStyle(h).columnGap) || 0;
      const label = h.querySelector(':scope > .rhand__n');
      const room = h.clientWidth - (label ? label.getBoundingClientRect().width + gap : 0);
      const ov = Math.max(12, Math.ceil((n * hw - room) / (n - 1) + gap));
      h.style.setProperty('--ov', ov + 'px');
    });
  }
  window.mockSolveHands = solveHands;

  // ── the switcher: one mock on screen at a time, addressable by #hash ──
  const wraps = [...document.querySelectorAll('.mockwrap')];
  const tabs = [...document.querySelectorAll('.mocknav [data-show]')];
  const wired = new Map();
  function show(key) {
    const target = wraps.find((w) => w.id === key) || wraps[0];
    wraps.forEach((w) => w.classList.toggle('is-active', w === target));
    tabs.forEach((t) => { const on = t.dataset.show === target.id; t.setAttribute('aria-selected', String(on)); t.tabIndex = on ? 0 : -1; });
    if (location.hash.slice(1) !== target.id) history.replaceState(null, '', '#' + target.id);
    solveHands(target);
    const api = wired.get(target);
    if (api) { api.placeTurn(); api.firstShow(); }
  }
  tabs.forEach((t) => t.addEventListener('click', () => show(t.dataset.show)));
  addEventListener('hashchange', () => show(location.hash.slice(1)));
  addEventListener('resize', () => { solveHands(document); wraps.forEach((w) => wired.get(w) && wired.get(w).placeTurn()); });

  wraps.forEach((w) => wired.set(w, wire(w)));
  show(location.hash.slice(1));
  document.fonts && document.fonts.ready.then(() => { solveHands(document); wraps.forEach((w) => wired.get(w).placeTurn()); });

  function wire(wrap) {
    const board = wrap.querySelector('.board--tray');
    const phone = wrap.dataset.device === 'phone';
    const mode = wrap.dataset.mode;
    const opps = wrap.dataset.opps.split(',');
    const tray = board.querySelector('.tray');
    const log = tray.querySelector('.tray__log');
    const input = tray.querySelector('.chatbar input');
    const chatbtn = board.querySelector('.chatbtn');
    const badge = board.querySelector('.badge');
    const toast = board.querySelector('.toast');
    const flyout = board.querySelector('.flyout');
    const homev = board.querySelector('.homev');
    let unread = 0, playIdx = 0, chatIdx = 0, toastTimer = 0, flyTimer = 0, shown = false;
    const order = ['me', ...opps];             // clockwise from you
    let turnSeat = 'me';

    // ── the TURN POINTER (owner, v16) ──
    // A glowing triangle in the active player's base colour, on the centre-line side of their base
    // (the side its health bar is on), pointing at the base. It lives INSIDE the seat's area so it
    // scrolls with the board on a phone; it hides when that seat's base is not on screen (a zoomed
    // matchup with someone else).
    const ind = document.createElement('span');
    ind.className = 'turnind';
    ind.setAttribute('aria-hidden', 'true');
    function placeTurn() {
      const area = [...board.querySelectorAll(`[data-area="${turnSeat}"]`)].find(visible);
      const base = area && area.querySelector('.lbbase');
      if (!base || !visible(base)) { ind.classList.remove('is-on'); return; }
      if (ind.parentElement !== area) area.appendChild(ind);
      const ar = area.getBoundingClientRect(), card = base.querySelector('.lbcard').getBoundingClientRect();
      const bar = base.querySelector('.hb'), br = bar.getBoundingClientRect();
      const up = br.top > card.top;               // bar below the card → a board above the line → point up
      const w = Math.round(Math.max(64, card.width * 0.62)), h = Math.round(w * 0.24);
      ind.style.width = w + 'px'; ind.style.height = h + 'px';
      ind.style.left = Math.round((card.left + card.right) / 2 - ar.left - w / 2) + 'px';
      ind.style.top = Math.round(up ? br.bottom - ar.top + 6 : br.top - ar.top - h - 6) + 'px';
      ind.style.setProperty('--tc', M.seats[turnSeat].color);
      ind.classList.toggle('turnind--up', up);
      ind.classList.toggle('turnind--down', !up);
      ind.dataset.seat = turnSeat;
      ind.classList.add('is-on');
    }
    function setTurn(seat) {
      turnSeat = seat;
      wrap.querySelectorAll('[data-turn]').forEach((r) => { r.checked = r.dataset.turn === seat; });
      // your Initiative / Pass only work on your turn
      board.querySelectorAll('[data-act="pass"], [data-act="takeinit"]').forEach((b) => {
        b.classList.toggle('is-waiting', seat !== 'me');
        b.setAttribute('aria-disabled', String(seat !== 'me'));
      });
      placeTurn();
    }

    // One floating layer per kind, created once, positioned inside the board (the phone frame on a
    // phone). Every surface is the HOMEPAGE's own: popups are .swu2-panel, the Undo menu is the
    // listbox popup, settings are .seg toggles.
    const pop = layer('mpop swu2-panel ch gl', 'dialog');
    const menu = layer('mmenu', 'menu');
    const zoom = layer('mzoom', 'dialog');
    function layer(cls, role) {
      const el = document.createElement('div');
      el.className = cls; el.setAttribute('role', role); el.hidden = true;
      board.appendChild(el);
      return el;
    }

    // ── placement ──
    // A zone in a band or tile opens OFF that band / tile, never over it, so the next zone stays
    // one click away. Direction follows where the zone sits: lower half → up, upper half → down.
    // On a phone, popups are bottom sheets (depth.css overrides the position).
    function place(el, anchor, dirHint) {
      el.hidden = false;
      el.style.visibility = 'hidden';
      el.style.left = '0px'; el.style.top = '0px';
      const b = board.getBoundingClientRect(), a = anchor.getBoundingClientRect();
      const zone = anchor.closest('.band, .tile');
      const dir = dirHint || ((a.top + a.bottom) / 2 - b.top > b.height / 2 ? 'up' : 'down');
      const w = el.offsetWidth, h = el.offsetHeight, pad = 12;
      const c = zone ? zone.getBoundingClientRect() : a;
      let left = a.right - b.left - w;
      let top = dir === 'up' ? c.top - b.top - h - 8 : c.bottom - b.top + 8;
      left = Math.max(pad, Math.min(left, b.width - w - pad));
      top = Math.max(pad, Math.min(top, b.height - h - pad));
      el.style.left = left + 'px'; el.style.top = top + 'px';
      el.style.visibility = '';
    }

    function closeFloating() {
      pop.hidden = true; menu.hidden = true; zoom.hidden = true;
      board.querySelectorAll('[aria-expanded="true"]:not(.chatbtn)').forEach((x) => x.setAttribute('aria-expanded', 'false'));
    }

    // ── popups ──
    const head = (title, sub) =>
      `<div class="panel__head"><span class="mpop__t"><span class="lbl">${esc(sub)}</span>` +
      `<h3 class="panel__title">${esc(title)}</h3></span>` +
      `<button class="swu2-btn swu2-btn--chip ch hud__icon" type="button" data-act="closepop" aria-label="Close">` +
      `<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M5.5 5.5l9 9M14.5 5.5l-9 9"/></svg></button></div>`;

    // Discard and Purged: the same face-up pile, top first.
    function openDiscard(seat, anchor, purge) {
      const s = M.seats[seat], list = purge ? s.purged : s.discard, n = list.length;
      const cards = list.map((id, i) =>
        `<span class="mcard" role="button" tabindex="0" data-card="${id}">${i === 0 ? '<span class="mcard__tag">Top</span>' : ''}` +
        `<img src="${portrait(id)}" alt=""></span>`).join('');
      pop.innerHTML = head(`${nameOf(seat)} ${purge ? 'purged cards' : 'discard'}`, n ? `${n} card${n === 1 ? '' : 's'} · top first` : 'Empty') +
        `<div class="mpop__grid mpop__grid--discard">${cards || `<p class="mpop__empty">Nothing ${purge ? 'purged' : 'in the discard'} yet.</p>`}</div>`;
      place(pop, anchor);
    }

    function openDeck(seat, anchor) {
      const s = M.seats[seat];
      pop.innerHTML = head(`${nameOf(seat)} deck`, 'Hidden') +
        `<div class="mpop__note"><span class="mpop__back"><img src="${backOf(seat)}" alt=""></span>` +
        `<span><b>${s.deck}</b> cards. Its order and contents stay hidden; a search effect opens it.</span></div>`;
      place(pop, anchor);
    }

    function openTheirHand(seat, anchor) {
      const s = M.seats[seat];
      pop.innerHTML = head(`${nameOf(seat)} hand`, 'Hidden') +
        `<div class="mpop__note"><span class="mpop__back"><img src="${backOf(seat)}" alt=""></span>` +
        `<span><b>${s.hand}</b> cards. You see how many, never which.</span></div>`;
      place(pop, anchor);
    }

    function openResources(seat, anchor) {
      const s = M.seats[seat], mine = seat === 'me';
      const ready = (i) => i < s.res_avail;
      // No state labels (owner, v7): exhausted = dimmed + tilted like a unit; a Credit is its art.
      const res = Array.from({ length: s.res_total }, (_, i) => {
        const id = mine ? s.resources[i] : null;
        const st = ready(i) ? 'Ready' : 'Exhausted';
        return `<span class="rcard${ready(i) ? '' : ' is-exhausted'}" title="${st}" aria-label="${st}"` +
          `${mine ? ` role="button" tabindex="0" data-card="${id}"` : ''}>` +
          `<img src="${mine ? square(id) : backOf(seat)}" alt=""></span>`;
      }).join('');
      const cred = Array.from({ length: s.credits }, () =>
        `<span class="rcard rcard--credit" role="button" tabindex="0" title="Credit" data-card="${M.credit}">` +
        `<img src="${square(M.credit)}" alt="Credit"></span>`).join('');
      pop.innerHTML = head(mine ? 'Your resources' : `${s.name}’s resources`,
          `${s.res_avail} of ${s.res_total} ready${mine ? '' : ' · face down'}`) +
        `<div class="mpop__grid mpop__grid--res">${res}</div>` +
        (s.credits ? `<span class="lbl mpop__sub">${s.credits} Credit${s.credits === 1 ? '' : 's'}</span>` +
          `<div class="mpop__grid mpop__grid--res">${cred}</div>` : '');
      place(pop, anchor);
    }

    function openZoom(id, land) {
      zoom.innerHTML = `<span class="mzoom__card${land ? ' is-land' : ''}"><img src="${portrait(id)}" alt=""></span>` +
        `<span class="mzoom__hint">${phone ? 'Tap' : 'Click'} anywhere or press Esc to close</span>`;
      zoom.hidden = false;
    }

    function openUndoMenu(anchor) {
      const opt = (t) => `<div class="lb__opt ch" role="menuitem" tabindex="0" data-act="note" data-note="${t}"><span>${t}</span></div>`;
      menu.className = 'mmenu lb__pop ch';
      menu.innerHTML = `<div class="lb__opts">${opt('Undo Phase')}${opt('Bookmark Gamestate')}</div>`;
      place(menu, anchor, 'down');
      anchor.setAttribute('aria-expanded', 'true');
    }

    function openSettings(anchor) {
      // Each setting is the homepage's options toggle (.seg > .seg__in.u-vh + .seg__opt.ch), On / Off.
      const uid = Math.random().toString(36).slice(2, 7);
      const row = (label, on, key) => {
        const n = `set-${key}-${uid}`;
        const opt = (v, txt, chk) => `<input class="seg__in u-vh" type="radio" name="${n}" id="${n}-${v}" ` +
          `data-set="${key}" value="${v}"${chk ? ' checked' : ''}><label class="seg__opt ch" for="${n}-${v}">${txt}</label>`;
        return `<div class="mset"><span>${label}</span><div class="seg">${opt('on', 'On', on)}${opt('off', 'Off', !on)}</div></div>`;
      };
      menu.className = 'mmenu mmenu--settings swu2-panel ch gl';
      menu.innerHTML = '<div class="panel__head"><h3 class="panel__title">Settings</h3></div>' +
        row('Show playmats', !board.classList.contains('no-mats'), 'mats') + row('Mute sounds', false, 'mute') +
        row('Card motion', true, 'motion') + row('Health bars', !board.classList.contains('no-hb'), 'hb') +
        (mode !== '2p' ? row('Home Panels Layout', board.classList.contains('is-home'), 'home') : '') +
        (phone ? '' : row('Dock log &amp; chat', board.classList.contains('is-docked'), 'dock')) +
        '<div class="mset"><span>Card language</span><b>English</b></div>';
      place(menu, anchor, 'down');
      anchor.setAttribute('aria-expanded', 'true');
    }

    // ── Home tiles (3P / 4P) ──
    function setHome(on) {
      if (!homev) return;
      board.classList.toggle('is-home', on);
      setZoom(null);
      wrap.querySelectorAll('[data-home]').forEach((r) => { r.checked = (r.dataset.home === 'on') === on; });
      closeFloating();
      solveHands(board);
      placeTurn();
    }
    function setZoom(seat) {
      if (!homev) return;
      homev.classList.toggle('is-zoomed', !!seat);
      homev.querySelectorAll('.zoomv').forEach((z) => { z.hidden = z.dataset.zoom !== seat; });
      closeFloating();
      solveHands(board);
      placeTurn();
    }

    // ── the tray ──
    const trayOpen = () => tray.classList.contains('is-open') || board.classList.contains('is-docked');
    function setUnread(n) {
      unread = n;
      badge.textContent = String(n);
      badge.hidden = n === 0;
      chatbtn.setAttribute('aria-label', 'Game log and chat' + (n ? `, ${n} unread` : ''));
    }
    function showTray(open, focus) {
      tray.classList.toggle('is-open', open);
      chatbtn.classList.toggle('is-on', open);
      chatbtn.setAttribute('aria-expanded', String(open));
      if (open) { setUnread(0); hideToast(); log.scrollTop = log.scrollHeight; if (focus) input.focus(); }
    }
    function setDocked(on) {
      if (phone) return;
      board.classList.toggle('is-docked', on);
      solveHands(board);                        // docking narrows the hand track
      placeTurn();
      const b = tray.querySelector('[data-act="dock"] span');
      if (b) b.textContent = on ? 'Float' : 'Dock';
      if (on) { setUnread(0); hideToast(); }
      showTray(!!on);
      closeFloating();
    }
    function appendLog(html, kind) {
      const p = document.createElement('p');
      if (kind) p.className = kind;
      p.innerHTML = html;
      log.appendChild(p);
      log.scrollTop = log.scrollHeight;
    }

    // ── the two temporary events ──
    function restart(el, cls) { el.classList.remove(cls); void el.offsetWidth; el.classList.add(cls); }
    function hideToast() { clearTimeout(toastTimer); toast.classList.remove('is-showing'); }

    // The flyout appears beside the board of the seat that PLAYED: over the top of its arenas (on
    // the Home tiles, its tile). On a phone it is centred under the top bar.
    function placeFlyout(seat) {
      const b = board.getBoundingClientRect();
      flyout.style.visibility = 'hidden';
      const fw = flyout.offsetWidth || 170, fh = flyout.offsetHeight || 260;
      let left = (b.width - fw) / 2, top = 70;
      if (!phone) {
        const area = [...board.querySelectorAll(`[data-area="${seat}"]`)].find(visible);
        if (area) {
          const r = (area.querySelector('.arenas, .row, .tile__arenas') || area).getBoundingClientRect();
          left = r.left - b.left + 12; top = r.top - b.top + 8;
        }
      }
      flyout.style.left = Math.max(12, Math.min(left, b.width - fw - 12)) + 'px';
      flyout.style.top = Math.max(12, Math.min(top, b.height - fh - 12)) + 'px';
      flyout.style.visibility = '';
    }

    function simPlay() {
      const seat = opps[playIdx % opps.length];
      const [id, name] = M.plays[playIdx++ % M.plays.length];
      const s = M.seats[seat];
      const who = flyout.querySelector('.flyout__k b');
      who.textContent = s.name; who.className = s.cls;
      flyout.querySelector('img').src = portrait(id);
      flyout.querySelector('img').alt = name;
      flyout.dataset.card = id;
      restart(flyout, 'is-showing');
      placeFlyout(seat);
      clearTimeout(flyTimer);
      flyTimer = setTimeout(() => flyout.classList.remove('is-showing'), FLYOUT_MS);
      // The lasting record is the tray's Last Played row and a log line — never the board.
      const lp = tray.querySelector('.lastp');
      lp.dataset.card = id;
      lp.querySelector('img').src = square(id);
      lp.querySelector('b').textContent = name;
      const by = lp.querySelector('.lastp__by i');
      by.textContent = s.name; by.className = s.cls;
      appendLog(`<b class="${s.cls}">${esc(s.name)}</b> plays <em>${esc(name)}</em>`);
    }

    function simChat(text, who) {
      const seat = who === 'me' ? 'me' : opps[chatIdx % opps.length];
      const msg = text || M.chats[chatIdx++ % M.chats.length];
      const s = M.seats[seat];
      appendLog(`<b class="${s.cls}">${esc(s.name)}</b><span>${esc(msg)}</span>`, 'say');
      if (seat === 'me' || trayOpen()) return;   // your own lines, or a tray you are reading: no toast
      setUnread(unread + 1);
      toast.querySelector('.toast__m').innerHTML = `<b class="${s.cls}">${esc(s.name)}</b> ${esc(msg)}`;
      restart(toast, 'is-showing');
      clearTimeout(toastTimer);
      toastTimer = setTimeout(hideToast, TOAST_MS);
    }
    // Hovering the toast holds it (the CSS pauses its countdown); leaving restarts the remainder.
    toast.addEventListener('mouseenter', () => clearTimeout(toastTimer));
    toast.addEventListener('mouseleave', () => {
      if (!toast.classList.contains('is-showing')) return;
      const a = toast.getAnimations()[0];
      const left = a ? Math.max(300, TOAST_MS - (a.currentTime || 0)) : 1200;
      toastTimer = setTimeout(hideToast, left);
    });

    // ── clicks ──
    wrap.addEventListener('click', (ev) => {
      const t = ev.target;
      const sim = t.closest('[data-sim]');
      if (sim) { sim.dataset.sim === 'play' ? simPlay() : simChat(); return; }

      if (!zoom.hidden) { zoom.hidden = true; return; }

      const act = t.closest('[data-act]');
      if (act && board.contains(act)) {
        const a = act.dataset.act;
        if (a === 'tray') { closeFloating(); if (!board.classList.contains('is-docked')) showTray(!tray.classList.contains('is-open'), !phone); return; }
        if (a === 'closetray') { showTray(false); return; }
        if (a === 'dock') { setDocked(!board.classList.contains('is-docked')); return; }
        if (a === 'closepop') { closeFloating(); return; }
        if (a === 'zoom') { setZoom(act.dataset.seat); return; }
        if (a === 'home') { setZoom(null); return; }
        if (a === 'undomenu') { const was = !menu.hidden && menu.classList.contains('lb__pop'); closeFloating(); if (!was) openUndoMenu(act); return; }
        if (a === 'settings') { const was = !menu.hidden && menu.classList.contains('mmenu--settings'); closeFloating(); if (!was) openSettings(act); return; }
        if (a === 'pass' || a === 'takeinit') {
          if (turnSeat !== 'me') return;          // not your turn: the buttons are dimmed and inert
          closeFloating();
          if (a === 'pass') {
            appendLog(`${esc(M.seats.me.name)} passes the action`, 'sys');
            setTurn(order[(order.indexOf('me') + 1) % order.length]);
          } else appendLog(`<em>Take the initiative</em> (mock: does nothing)`, 'sys');
          return;
        }
        if (a === 'undo' || a === 'note') { closeFloating(); appendLog(`<em>${esc(a === 'undo' ? 'Undo' : act.dataset.note)}</em> (mock: does nothing)`, 'sys'); return; }
      }

      const filt = t.closest('.swu2-tab[data-filter]');
      if (filt) {
        tray.querySelectorAll('.swu2-tab[data-filter]').forEach((x) => {
          const on = x === filt; x.setAttribute('aria-selected', String(on)); x.tabIndex = on ? 0 : -1;
        });
        log.dataset.filter = filt.dataset.filter;
        return;
      }

      const popper = t.closest('[data-pop]');
      if (popper && board.contains(popper) && !pop.contains(popper)) {
        const same = !pop.hidden && pop.dataset.from === popper.dataset.pop + popper.dataset.seat;
        closeFloating();
        if (same) return;                       // a second click on the same zone closes it
        const { pop: kind, seat } = popper.dataset;
        if (kind === 'discard') openDiscard(seat, popper);
        else if (kind === 'purge') openDiscard(seat, popper, true);
        else if (kind === 'deck') openDeck(seat, popper);
        else if (kind === 'resources') openResources(seat, popper);
        else if (kind === 'theirhand') openTheirHand(seat, popper);
        pop.dataset.from = kind + seat;
        return;
      }

      const card = t.closest('[data-card]');
      if (card && board.contains(card)) { openZoom(card.dataset.card, card.dataset.land === '1'); return; }

      if (!pop.contains(t) && !menu.contains(t)) closeFloating();
    });

    // The Turn switch above the board (demo).
    wrap.querySelectorAll('[data-turn]').forEach((r) => r.addEventListener('change', () => setTurn(r.dataset.turn)));

    // The Plan / Blast availability switch (demo): they are contextual, their slot always reserved.
    wrap.querySelectorAll('[data-plan]').forEach((r) => r.addEventListener('change', () => board.classList.toggle('plan-on', r.dataset.plan === 'on')));

    // The Home tiles toggle above the board.
    wrap.querySelectorAll('[data-home]').forEach((r) => r.addEventListener('change', () => setHome(r.dataset.home === 'on')));

    // Keyboard: Enter / Space on a focused zone acts like a click; Enter opens chat; Esc closes the top layer.
    wrap.addEventListener('keydown', (ev) => {
      const z = ev.target.closest && ev.target.closest('[data-pop][tabindex], [data-card][tabindex]');
      if (z && (ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); z.click(); }
    });
    document.addEventListener('keydown', (ev) => {
      if (!wrap.classList.contains('is-active')) return;
      if (!board.matches(':hover') && !board.contains(document.activeElement)) return;
      if (ev.key === 'Escape') {
        if (!zoom.hidden || !pop.hidden || !menu.hidden) closeFloating();
        else if (tray.classList.contains('is-open')) { showTray(false); chatbtn.focus(); }
        return;
      }
      if (ev.key === 'Enter' && !trayOpen() && !/INPUT|TEXTAREA|BUTTON/.test(document.activeElement.tagName) &&
          !(document.activeElement.closest && document.activeElement.closest('[data-pop]'))) {
        ev.preventDefault(); showTray(true, true);
      }
    });

    menu.addEventListener('change', (ev) => {
      const k = ev.target.dataset.set, on = ev.target.value === 'on';
      if (k === 'mats') board.classList.toggle('no-mats', !on);
      if (k === 'hb') board.classList.toggle('no-hb', !on);
      if (k === 'dock') setDocked(on);
      if (k === 'home') setHome(on);
    });
    menu.addEventListener('keydown', (ev) => {
      const o = ev.target.closest('.lb__opt');
      if (o && (ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); o.click(); }
    });

    tray.querySelector('.chatbar').addEventListener('submit', (ev) => {
      ev.preventDefault();
      const v = input.value.trim();
      if (!v) return;
      simChat(v, 'me');
      input.value = '';
    });

    // Test hooks for capture-live.mjs — no product meaning.
    board.mock = { simPlay, simChat, showTray, setDocked, closeFloating, setHome, setZoom, setTurn };
    setTurn('me');

    return {
      placeTurn,
      // The first time a mock is shown, it plays one of each event so they can be seen come and go.
      firstShow() {
        if (shown || STILL) return;
        shown = true;
        setTimeout(simPlay, 900);
        setTimeout(() => simChat(), 2600);
      },
    };
  }
})();
