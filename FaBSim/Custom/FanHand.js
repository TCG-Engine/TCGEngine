(function () {
  'use strict';

  const FAN_REST_HIDDEN_RATIO = 0.54;
  const FAN_MAX_ROTATION_DEG = 12;
  const FAN_MOBILE_MAX_ROTATION_DEG = 3;
  const FAN_HOVER_SCALE = 1.725;
  const FAN_CARD_ART_ASPECT = 450 / 628;
  const FAN_WIDE_HOVER_RATIO = 1 / FAN_CARD_ART_ASPECT ** 2;
  const FAN_MIN_HOVER_HEIGHT_PX = 300;
  const FAN_MAX_HOVER_SCREEN_RATIO = 0.75;
  const FAN_HOVER_HIT_RATIO = 0.7;
  const FAN_HOVER_FALLBACK_RATIO = 0.8;
  const FAN_HOVER_MIN_BAND_RATIO = 0.6;
  const FAN_MOUSE_LINE_DROP_RATIO = 0.07;
  const FAN_POINT_LIFT_RATIO = 0.12;
  const FAN_MIN_STEP_RATIO = 0.2;
  const FAN_STEP_RATIO = 0.9;
  const FAN_MOBILE_STEP_RATIO = 1;
  const FAN_MOBILE_HOVER_LIFT_RATIO = 0.24;
  const FAN_EXPAND_DELAY_MS = 500;
  const FAN_KEYWORD_DELAY_MS = 500;
  const FAN_LANDING_Z_INDEX = 999;
  const FAN_CARD_HEIGHT_RATIO = 0.25;
  const FAN_PORTRAIT_HAND_GAP_PX = 10;
  const FAN_PORTRAIT_EDGE_PX = 3;
  const FAN_PORTRAIT_MAX_GROWTH = 1.15;
  const FAN_DROP_FAST_RATE = 160;
  const FAN_DROP_SLOW_RATE = 21;
  const FAN_DROP_FAST_SHARE = 0.49;
  const FAN_DROP_DURATION_S = 0.25;
  const FAN_RISE_FAST_RATE = 114;
  const FAN_RISE_SLOW_RATE = 26;
  const FAN_RISE_FAST_SHARE = 0.63;
  const FAN_RISE_DURATION_S = 0.16;
  const FAN_UNHOVER_DURATION_S = 0.27;
  const FAN_LAND_DURATION_S = FAN_UNHOVER_DURATION_S;
  const FAN_MOUSE_RISE_DURATION_S = 0.08;
  const FAN_MOUSE_SINK_DURATION_S = 0.35;
  const FAN_MOUSE_SHRINK_DURATION_S = FAN_MOUSE_SINK_DURATION_S * 0.45;
  const FAN_LONG_PRESS_MS = 200;
  const TOUCH_TAP_SLOP_PX = 10;
  const TOUCH_LOOK_CLICK_SWALLOW_MS = 500;
  const TOUCH_TAP_CLICK_WAIT_MS = 300;
  const PHONE_QUERY = '(max-width: 599px)';
  const PHONE_EDGE_PX = 8;
  const MAX_KEYWORDS = 4;

  function twoRateEaseOut(fastRate, slowRate, fastShare, duration) {
    const at = t => fastShare * (1 - Math.exp(-fastRate * t)) + (1 - fastShare) * (1 - Math.exp(-slowRate * t));
    const end = at(duration);
    return progress => at(progress * duration) / end;
  }

  const fanDropEase = twoRateEaseOut(FAN_DROP_FAST_RATE, FAN_DROP_SLOW_RATE, FAN_DROP_FAST_SHARE, FAN_DROP_DURATION_S);
  const fanRiseEase = twoRateEaseOut(FAN_RISE_FAST_RATE, FAN_RISE_SLOW_RATE, FAN_RISE_FAST_SHARE, FAN_RISE_DURATION_S);
  const fanUnhoverEase = progress => 1 - (1 - progress) ** 2;
  const fanMouseSinkEase = progress => 1 - (1 - progress) ** 3;

  function fanHoverScaleFor(raw, cardHeight, screenHeight) {
    const size = Number(raw);
    const scale = Math.max(1, FAN_HOVER_SCALE * (size > 0 ? size : 1));
    if (cardHeight <= 0) return scale;
    const minHeight = Math.min(FAN_MIN_HOVER_HEIGHT_PX, screenHeight * FAN_MAX_HOVER_SCREEN_RATIO);
    return Math.max(scale, minHeight / cardHeight);
  }

  function fanHoverLineY(stageBottom, cardHeight, hoverScale, anchorY, dropRatio = 0) {
    const hoverHeight = cardHeight * hoverScale;
    const highest = stageBottom - hoverHeight * FAN_HOVER_HIT_RATIO;
    const lowest = stageBottom - cardHeight * FAN_HOVER_MIN_BAND_RATIO;
    const target = anchorY ?? stageBottom - cardHeight * FAN_HOVER_FALLBACK_RATIO;
    return Math.min(lowest, Math.max(highest, target) + hoverHeight * dropRatio);
  }

  function fanMinScaleFor(count) {
    if (count <= 8) return 1;
    if (count === 9) return 0.95;
    if (count === 10) return 0.9;
    return 0.85;
  }

  function fanScaleFor(count, g) {
    const minScale = fanMinScaleFor(count);
    if (minScale === 1 || g.cardWidth <= 0) return minScale;
    const fitScale = (g.stageWidth - g.cardWidth * FAN_MIN_STEP_RATIO * (count - 1)) / g.cardWidth;
    return Math.min(1, Math.max(minScale, fitScale));
  }

  function fanSpacing(count, g) {
    if (count <= 1) return 0;
    const scale = fanScaleFor(count, g);
    const stepRatio = g.mobile ? FAN_MOBILE_STEP_RATIO : FAN_STEP_RATIO;
    const spacing = Math.min(g.cardWidth * stepRatio * scale, (g.stageWidth - g.cardWidth * scale) / (count - 1));
    return Math.max(spacing, g.cardWidth * FAN_MIN_STEP_RATIO);
  }

  function computeFanSlots(count, g) {
    const spacing = fanSpacing(count, g);
    const scale = fanScaleFor(count, g);
    const mid = (count - 1) / 2;
    const maxRotation = Math.min(g.mobile ? FAN_MOBILE_MAX_ROTATION_DEG : FAN_MAX_ROTATION_DEG, 2.5 * (count - 1));
    const arcDepth = g.cardHeight * 0.005 * maxRotation;
    const slots = [];
    for (let i = 0; i < count; i++) {
      const t = (i - mid) / Math.max(1, mid);
      slots.push({
        x: (i - mid) * spacing,
        y: g.cardHeight * (g.hiddenRatio ?? FAN_REST_HIDDEN_RATIO) + t * t * arcDepth,
        rotate: t * maxRotation,
        scale,
        zIndex: 200 + (g.mobile ? count - 1 - i : i)
      });
    }
    return slots;
  }

  function fanIndexAt(slots, x, cardWidth) {
    let top = null;
    for (let i = 0; i < slots.length; i++) {
      if (Math.abs(x - slots[i].x) > cardWidth / 2) continue;
      if (top === null || slots[i].zIndex > slots[top].zIndex) top = i;
    }
    return top;
  }

  function fanHoverWidth(g, hoverScale, wide) {
    const width = g.cardWidth * hoverScale;
    if (!wide) return width;
    const wideWidth = width * FAN_WIDE_HOVER_RATIO;
    return g.stageWidth > 0 ? Math.min(wideWidth, g.stageWidth) : wideWidth;
  }

  function fanHoverIndexAt(count, x, g, hoveredIndex, hoverScale = FAN_HOVER_SCALE, expanded = true, wide = false) {
    const slots = computeFanSlots(count, g);
    const index = fanIndexAt(slots, x, g.cardWidth * fanScaleFor(count, g));
    if (index !== null || hoveredIndex === null || !slots[hoveredIndex]) return index;
    if (!expanded) return null;
    const hovered = applyFanHover(slots, hoveredIndex, g, hoverScale, expanded, wide)[hoveredIndex];
    return Math.abs(x - hovered.x) <= fanHoverWidth(g, hoverScale, wide) / 2 ? hoveredIndex : null;
  }

  function applyFanHover(slots, hoveredIndex, g, hoverScale = FAN_HOVER_SCALE, expanded = true, wide = false) {
    if (hoveredIndex === null || !slots[hoveredIndex]) return slots;
    const hoverWidth = fanHoverWidth(g, hoverScale, wide);
    const maxX = Math.max(0, (g.stageWidth - hoverWidth) / 2);
    const artGap = Math.max(0, g.cardHeight - g.cardWidth / FAN_CARD_ART_ASPECT);
    const lift = g.hoverLift ? FAN_MOBILE_HOVER_LIFT_RATIO * hoverScale * g.cardHeight : 0;
    return slots.map((slot, i) => {
      if (i !== hoveredIndex) return slot;
      if (!expanded) return { ...slot, y: slot.y - FAN_POINT_LIFT_RATIO * g.cardHeight, zIndex: 1000 };
      const hovered = {
        x: Math.max(-maxX, Math.min(maxX, slot.x)),
        y: (-(hoverScale - 1) * g.cardHeight) / 2 + hoverScale * artGap - lift,
        rotate: 0,
        scale: hoverScale,
        zIndex: 1000
      };
      if (wide) {
        hovered.width = hoverWidth;
        hovered.height = hoverWidth * FAN_CARD_ART_ASPECT + hoverScale * artGap;
      }
      return hovered;
    });
  }

  function portraitFanFit(screenHeight, boardBottom) {
    const base = screenHeight * FAN_CARD_HEIGHT_RATIO;
    const theta = FAN_MOBILE_MAX_ROTATION_DEG;
    const drop = 0.005 * theta + Math.sin((theta * Math.PI) / 180) / 3;
    const wholeRatio = 1 - 2 / 3 / FAN_CARD_ART_ASPECT - drop;
    const handTop = boardBottom + FAN_PORTRAIT_HAND_GAP_PX;
    const fit = (screenHeight - FAN_PORTRAIT_EDGE_PX - handTop) / (1 - wholeRatio);
    const cardHeight = Math.min(base * FAN_PORTRAIT_MAX_GROWTH, Math.max(base, fit));
    const y = Math.min(
      cardHeight * FAN_REST_HIDDEN_RATIO,
      Math.max(handTop - screenHeight + cardHeight, cardHeight * wholeRatio - FAN_PORTRAIT_EDGE_PX)
    );
    return { cardHeight, hiddenRatio: y / cardHeight };
  }

  function cssLinear(fn, n = 24) {
    const points = [0];
    for (let i = 1; i < n; i++) points.push(Number(fn(i / n).toFixed(4)));
    points.push(1);
    return `linear(${points.join(', ')})`;
  }

  function transitionFor(parts) {
    return parts.map(([props, seconds, ease]) => props.map(prop => `${prop} ${seconds}s ${ease}`).join(', ')).join(', ');
  }

  const ALL_PROPS = ['translate', 'rotate', 'width', 'height', 'margin-left'];
  const RISE_EASE = cssLinear(fanRiseEase);
  const DROP_EASE = cssLinear(fanDropEase);
  const UNHOVER_EASE = cssLinear(fanUnhoverEase);
  const SINK_EASE = cssLinear(fanMouseSinkEase);
  const MOUSE_RISE_TRANSITION = transitionFor([[ALL_PROPS, FAN_MOUSE_RISE_DURATION_S, RISE_EASE]]);
  const RISE_TRANSITION = transitionFor([[ALL_PROPS, FAN_RISE_DURATION_S, RISE_EASE]]);
  const MOUSE_SINK_TRANSITION = transitionFor([
    [['translate'], FAN_MOUSE_SINK_DURATION_S, SINK_EASE],
    [['rotate', 'width', 'height', 'margin-left'], FAN_MOUSE_SHRINK_DURATION_S, SINK_EASE]
  ]);
  const UNHOVER_TRANSITION = transitionFor([[ALL_PROPS, FAN_UNHOVER_DURATION_S, UNHOVER_EASE]]);
  const DROP_TRANSITION = transitionFor([[ALL_PROPS, FAN_DROP_DURATION_S, DROP_EASE]]);

  const MIRRORED_STYLES = ['--highlight-color', 'opacity', 'cursor'];
  const CHEVRON_OPEN = '6 9 12 15 18 9';
  const CHEVRON_COLLAPSED = '6 15 12 9 18 15';

  let stage;
  let collapseButton;
  let items = [];
  const itemByKey = new Map();
  let geometry = { stageWidth: 0, cardWidth: 0, cardHeight: 0 };
  let hoverScale = FAN_HOVER_SCALE;
  let phone = false;
  let active = false;
  let collapsed = false;
  let hoveredId = null;
  let expandedId = null;
  let keywordId = null;
  let lastPitching = false;
  let lastPointer = null;
  let expandTimer;
  let expandRestart = null;
  let keywordTimer;
  const landing = new Map();
  let scheduled = false;
  let touchScrub = null;
  let touchLiftTimer;
  let tapClearTimer;
  let pendingTapClear = false;
  let swallowClickUntil = 0;
  let pendingClickKey = null;
  const stageCache = {};
  const phoneQuery = window.matchMedia(PHONE_QUERY);

  const handSlot = () => document.getElementById('myHandSlot');
  const isFanMouse = () => !phone;
  const isPitching = () => {
    const prompt = document.getElementById('fab-pitch-prompt');
    return !!prompt && !prompt.hidden;
  };
  const isHoverExpanded = () => hoveredId !== null && (!isPitching() || expandedId === hoveredId);
  const round = value => Math.round(value * 100) / 100;

  function setCached(el, cache, prop, value) {
    if (cache[prop] === value) return;
    cache[prop] = value;
    el.style.setProperty(prop, value);
  }

  function schedule() {
    if (scheduled) return;
    scheduled = true;
    requestAnimationFrame(() => {
      scheduled = false;
      sync();
    });
  }

  function keyFor(original, src, used) {
    let key = original.getAttribute('data-uniqueid') || `${original.getAttribute('data-mzid')}|${src}`;
    while (used.has(key)) key += '#';
    used.add(key);
    return key;
  }

  function desiredClassName(original) {
    return [...original.classList].filter(name => name !== 'draggable').concat('fab-fan-card').join(' ');
  }

  function applyMirror(item) {
    const card = item.card;
    const original = item.original;
    const className = desiredClassName(original);
    if (card.className !== className) card.className = className;
    MIRRORED_STYLES.forEach(prop => {
      const want = original.style.getPropertyValue(prop).trim();
      if (card.style.getPropertyValue(prop).trim() === want) return;
      if (want) card.style.setProperty(prop, want);
      else card.style.removeProperty(prop);
    });
  }

  function createItem(key, original, src) {
    const slot = document.createElement('div');
    slot.className = 'fab-fan-slot';
    slot.dataset.key = key;
    const card = document.createElement('div');
    const link = document.createElement('a');
    const img = document.createElement('img');
    img.alt = 'Card';
    img.draggable = false;
    link.appendChild(img);
    card.appendChild(link);
    slot.appendChild(card);
    stage.appendChild(slot);
    return { key, original, slot, card, img, src: '', cardID: '', fullSrc: '', cache: {}, entering: true };
  }

  function updateItemSource(item, src) {
    if (item.src === src) return;
    item.src = src;
    item.fullSrc = src.replace('/concat/', '/WebpImages/');
    item.cardID = decodeURIComponent((src.split('/').pop() || '').replace(/\.[^.]*$/, ''));
    item.img.src = item.fullSrc;
    item.slot.querySelector('.fab-fan-keywords')?.remove();
  }

  function readOriginals() {
    const slot = handSlot();
    const hand = document.getElementById('myHand');
    if (!slot || !hand || slot.getClientRects().length === 0) return null;
    return [...hand.children].filter(el => el.hasAttribute('data-mzid'));
  }

  function measure() {
    phone = phoneQuery.matches;
    const slot = handSlot();
    const vh = window.innerHeight;
    let left = PHONE_EDGE_PX;
    let right = PHONE_EDGE_PX;
    let cardHeight = vh * FAN_CARD_HEIGHT_RATIO;
    let hiddenRatio;
    if (slot) {
      const rect = slot.getBoundingClientRect();
      if (phone) {
        const fit = portraitFanFit(vh, rect.top);
        cardHeight = fit.cardHeight;
        hiddenRatio = fit.hiddenRatio;
      } else {
        left = rect.left;
        right = window.innerWidth - rect.right;
      }
    }
    setCached(stage, stageCache, 'left', `${round(left)}px`);
    setCached(stage, stageCache, 'right', `${round(right)}px`);
    geometry = {
      stageWidth: Math.max(0, window.innerWidth - left - right),
      cardHeight,
      cardWidth: (cardHeight * 2) / 3,
      mobile: phone,
      hoverLift: phone,
      hiddenRatio
    };
    hoverScale = fanHoverScaleFor(undefined, cardHeight, vh);
    if (!phone && collapsed) setCollapsed(false);
  }

  function sync() {
    const originals = readOriginals();
    const nextActive = !!originals && originals.length > 0;
    if (nextActive !== active) {
      active = nextActive;
      document.body.classList.toggle('fab-fan-hand', active);
    }
    const used = new Set();
    const next = [];
    (originals || []).forEach(original => {
      const img = original.querySelector('img');
      const src = img ? img.getAttribute('src') || '' : '';
      const key = keyFor(original, src, used);
      let item = itemByKey.get(key);
      if (!item) {
        item = createItem(key, original, src);
        itemByKey.set(key, item);
      }
      item.original = original;
      updateItemSource(item, src);
      applyMirror(item);
      next.push(item);
    });
    let clickedRemoved = false;
    itemByKey.forEach((item, key) => {
      if (used.has(key)) return;
      if (key === pendingClickKey) clickedRemoved = true;
      item.slot.remove();
      itemByKey.delete(key);
      clearTimeout(landing.get(key));
      landing.delete(key);
      if (hoveredId === key) hoveredId = null;
      if (expandedId === key) expandedId = null;
      if (keywordId === key) keywordId = null;
    });
    items = next;
    measure();
    if (clickedRemoved) {
      pendingClickKey = null;
      const target = lastPointer ? hoverTargetAt(lastPointer.x, lastPointer.y, items, null) : null;
      if (target !== null) setHover(target);
    }
    render();
    if (items.some(item => item.entering)) {
      requestAnimationFrame(() => {
        items.forEach(item => {
          if (!item.entering) return;
          item.entering = false;
          void item.slot.offsetWidth;
        });
        render();
      });
    }
  }

  function startLanding(key) {
    clearTimeout(landing.get(key));
    landing.set(key, setTimeout(() => {
      landing.delete(key);
      render();
    }, (isFanMouse() ? FAN_MOUSE_SINK_DURATION_S : FAN_LAND_DURATION_S) * 1000));
  }

  function refreshExpand() {
    clearTimeout(expandTimer);
    expandRestart = null;
    expandedId = null;
    if (hoveredId === null || !isPitching()) return;
    const target = hoveredId;
    if (lastPointer?.type === 'touch') {
      expandedId = target;
      return;
    }
    expandRestart = () => {
      expandRestart = null;
      expandedId = target;
      render();
    };
    expandTimer = setTimeout(expandRestart, FAN_EXPAND_DELAY_MS);
  }

  function refreshKeywords() {
    clearTimeout(keywordTimer);
    keywordId = null;
    if (hoveredId === null) return;
    if (lastPointer?.type === 'touch') {
      keywordId = hoveredId;
      return;
    }
    const target = hoveredId;
    keywordTimer = setTimeout(() => {
      keywordId = target;
      render();
    }, FAN_KEYWORD_DELAY_MS);
  }

  function setHover(next) {
    if (next === hoveredId) return;
    pendingClickKey = null;
    const previous = hoveredId;
    hoveredId = next;
    if (previous !== null) startLanding(previous);
    refreshExpand();
    refreshKeywords();
    render();
  }

  function hoverTargetAt(x, y, list, hoveredKey, touch = false) {
    if (!stage || list.length === 0) return null;
    const rect = stage.getBoundingClientRect();
    if (y < fanHoverLineY(rect.bottom, geometry.cardHeight, hoverScale, null, touch ? 0 : FAN_MOUSE_LINE_DROP_RATIO)) return null;
    const hoveredIndex = hoveredKey === null ? -1 : list.findIndex(item => item.key === hoveredKey);
    const index = fanHoverIndexAt(
      list.length,
      x - (rect.left + rect.width / 2),
      geometry,
      hoveredIndex === -1 ? null : hoveredIndex,
      hoverScale,
      isHoverExpanded(),
      false
    );
    return index === null ? null : list[index].key;
  }

  function slotStyle(slot) {
    const h = geometry.cardHeight;
    const width = slot.width ?? ((h * 2) / 3) * slot.scale;
    const height = slot.height ?? h * slot.scale;
    return {
      width,
      height,
      translate: `${round(slot.x)}px ${round(slot.y + ((slot.scale - 1) * h) / 2)}px`,
      rotate: `${round(slot.rotate)}deg`
    };
  }

  function renderKeywords(item, show, slot, width) {
    const entries = show && typeof window.FaBKeywordEntries === 'function' ? window.FaBKeywordEntries(item.cardID) : [];
    let box = item.slot.querySelector('.fab-fan-keywords');
    if (!entries.length) {
      if (box) box.remove();
      return;
    }
    if (!box) {
      box = document.createElement('div');
      box.className = 'fab-fan-keywords';
      const strip = document.createElement('div');
      strip.className = 'fab-keyword-strip';
      strip.setAttribute('aria-label', 'Card keywords');
      entries.slice(0, MAX_KEYWORDS).forEach(entry => {
        const line = document.createElement('div');
        line.className = 'fab-keyword-line';
        const pill = document.createElement('span');
        pill.className = 'fab-keyword-pill';
        pill.textContent = entry.name;
        const description = document.createElement('span');
        description.className = 'fab-keyword-description';
        description.textContent = entry.short;
        line.append(pill, description);
        strip.appendChild(line);
      });
      if (entries.length > MAX_KEYWORDS) {
        const more = document.createElement('div');
        more.className = 'fab-keyword-more';
        more.textContent = `+${entries.length - MAX_KEYWORDS} more`;
        strip.appendChild(more);
      }
      box.appendChild(strip);
      item.slot.appendChild(box);
    }
    const left = slot.x > 0;
    const rect = stage.getBoundingClientRect();
    const centre = rect.left + rect.width / 2 + slot.x;
    const room = left ? centre - width / 2 - 4 : window.innerWidth - centre - width / 2 - 4;
    box.classList.toggle('is-left', left);
    box.style.setProperty('--fan-keyword-room', `${Math.max(0, Math.round(room))}px`);
  }

  function renderCollapseButton() {
    const show = active && phone && items.length > 0;
    collapseButton.hidden = !show;
    if (!show) return;
    const label = collapsed ? 'Show hand' : 'Hide hand';
    collapseButton.setAttribute('aria-expanded', String(!collapsed));
    collapseButton.setAttribute('aria-label', label);
    collapseButton.title = label;
    collapseButton.classList.toggle('is-collapsed', collapsed);
    collapseButton.querySelector('polyline').setAttribute('points', collapsed ? CHEVRON_COLLAPSED : CHEVRON_OPEN);
    const count = collapseButton.querySelector('.fab-fan-collapse-count');
    count.hidden = !collapsed;
    count.textContent = collapsed ? String(items.length) : '';
    const visible = geometry.cardHeight * (1 - (geometry.hiddenRatio ?? FAN_REST_HIDDEN_RATIO));
    collapseButton.style.right = `${PHONE_EDGE_PX}px`;
    collapseButton.style.bottom = `${Math.round(visible + 4)}px`;
  }

  function render() {
    if (!stage) return;
    const pitching = isPitching();
    if (pitching !== lastPitching) {
      lastPitching = pitching;
      refreshExpand();
    }
    if (hoveredId !== null && !itemByKey.has(hoveredId)) hoveredId = null;
    const expanded = isHoverExpanded();
    const hoveredIndex = hoveredId === null ? null : items.findIndex(item => item.key === hoveredId);
    const slots = applyFanHover(computeFanSlots(items.length, geometry), hoveredIndex, geometry, hoverScale, expanded, false);
    const mouse = isFanMouse();
    const showKeywords = expanded && keywordId === hoveredId;
    items.forEach((item, index) => {
      const slot = slots[index];
      const isHovered = hoveredId === item.key;
      const isLanding = landing.has(item.key) && !isHovered;
      const style = slotStyle(slot);
      item.slot.classList.toggle('is-landing', isLanding);
      item.slot.classList.toggle('is-touch-landing', isLanding && !mouse);
      if (item.entering) {
        const h = geometry.cardHeight;
        setCached(item.slot, item.cache, 'transition', 'none');
        setCached(item.slot, item.cache, 'width', `${round(style.width)}px`);
        setCached(item.slot, item.cache, 'height', `${round(style.height)}px`);
        setCached(item.slot, item.cache, 'margin-left', `${round(-style.width / 2)}px`);
        setCached(item.slot, item.cache, 'translate', `${round(slot.x)}px ${round(slot.y + ((slot.scale - 1) * h) / 2 + h)}px`);
        setCached(item.slot, item.cache, 'rotate', style.rotate);
        setCached(item.slot, item.cache, 'z-index', String(slot.zIndex));
        renderKeywords(item, false, slot, style.width);
        return;
      }
      const transition = isHovered
        ? (mouse ? MOUSE_RISE_TRANSITION : RISE_TRANSITION)
        : isLanding
          ? (mouse ? MOUSE_SINK_TRANSITION : UNHOVER_TRANSITION)
          : DROP_TRANSITION;
      setCached(item.slot, item.cache, 'transition', transition);
      setCached(item.slot, item.cache, 'width', `${round(style.width)}px`);
      setCached(item.slot, item.cache, 'height', `${round(style.height)}px`);
      setCached(item.slot, item.cache, 'margin-left', `${round(-style.width / 2)}px`);
      setCached(item.slot, item.cache, 'translate', style.translate);
      setCached(item.slot, item.cache, 'rotate', style.rotate);
      setCached(item.slot, item.cache, 'z-index', String(isLanding && !mouse ? FAN_LANDING_Z_INDEX : slot.zIndex));
      renderKeywords(item, isHovered && showKeywords, slot, style.width);
    });
    stage.classList.toggle('is-collapsed', collapsed);
    stage.setAttribute('aria-hidden', String(collapsed));
    renderCollapseButton();
  }

  function setCollapsed(next) {
    collapsed = next;
    if (collapsed) setHover(null);
    render();
  }

  function itemForEvent(event) {
    const card = event.target instanceof Element ? event.target.closest('.fab-fan-card') : null;
    const slot = card ? card.closest('.fab-fan-slot') : null;
    return slot ? itemByKey.get(slot.dataset.key) || null : null;
  }

  function pointerTypeOf(event) {
    return event.pointerType || lastPointer?.type || 'mouse';
  }

  function forwardClick(item) {
    let original = item.original;
    if (!original || !original.isConnected) {
      original = (readOriginals() || []).find(el => el.getAttribute('data-uniqueid') === item.key) || null;
    }
    if (!original) return false;
    const target = original.querySelector('a[onclick]') || original;
    const clickable = !!(target.onclick || target.getAttribute('onclick'));
    target.click();
    return clickable;
  }

  function onCardClick(event) {
    const item = itemForEvent(event);
    if (!item) return;
    event.preventDefault();
    const type = pointerTypeOf(event);
    const mouse = type !== 'touch';
    if (mouse && hoveredId !== null && hoveredId !== item.key) return;
    const played = forwardClick(item);
    if (!mouse) {
      clearTimeout(tapClearTimer);
      pendingTapClear = false;
      setHover(null);
      return;
    }
    if (played && hoveredId === item.key) pendingClickKey = item.key;
  }

  function onContextMenu(event) {
    const item = itemForEvent(event);
    if (!item) return;
    event.preventDefault();
    if (pointerTypeOf(event) === 'touch') return;
    if (typeof cardDetailPinned !== 'undefined' && cardDetailPinned) {
      if (typeof HideCardDetail === 'function') HideCardDetail(true);
      return;
    }
    if (typeof ShowDetail !== 'function') return;
    ShowDetail(event, item.fullSrc, item.card);
    cardDetailPinned = true;
  }

  function onStagePointer(event) {
    if (event.pointerType === 'touch' || hoveredId !== null || collapsed) return;
    if (!itemForEvent(event)) return;
    const target = hoverTargetAt(event.clientX, event.clientY, items, null);
    if (target !== null) setHover(target);
  }

  function onWindowPointerMove(event) {
    if (event.pointerType === 'touch') return;
    if (expandRestart) {
      clearTimeout(expandTimer);
      expandTimer = setTimeout(expandRestart, FAN_EXPAND_DELAY_MS);
    }
    if (hoveredId === null) return;
    const target = hoverTargetAt(event.clientX, event.clientY, items, hoveredId);
    if (target === null) setHover(null);
    else if (target !== hoveredId) setHover(target);
  }

  function onRootPointerLeave(event) {
    if (event.pointerType !== 'touch' && hoveredId !== null) setHover(null);
  }

  function trackPointer(event) {
    if (pendingClickKey !== null && (!lastPointer || lastPointer.x !== event.clientX || lastPointer.y !== event.clientY)) pendingClickKey = null;
    lastPointer = { x: event.clientX, y: event.clientY, type: event.pointerType };
  }

  function onWindowPointerDown(event) {
    trackPointer(event);
    pendingTapClear = false;
    swallowClickUntil = 0;
    clearTimeout(tapClearTimer);
    if (event.pointerType !== 'touch' || hoveredId === null) return;
    const hovered = itemByKey.get(hoveredId);
    if (hovered && event.target instanceof Node && hovered.card.contains(event.target)) return;
    setHover(null);
  }

  function onSwallowClick(event) {
    if (performance.now() >= swallowClickUntil) return;
    swallowClickUntil = 0;
    event.preventDefault();
    event.stopPropagation();
  }

  function onTouchStart(event) {
    if (event.pointerType !== 'touch' || !event.isPrimary || collapsed) return;
    const item = itemForEvent(event);
    if (!item) return;
    removeScrubListeners();
    clearTimeout(touchLiftTimer);
    const scrub = {
      pointerId: event.pointerId,
      startX: event.clientX,
      startY: event.clientY,
      startTime: performance.now(),
      moved: false,
      key: item.key
    };
    touchScrub = scrub;
    touchLiftTimer = setTimeout(() => {
      if (touchScrub === scrub && !scrub.moved && itemByKey.has(scrub.key)) setHover(scrub.key);
    }, FAN_LONG_PRESS_MS);
    window.addEventListener('pointermove', onScrubMove, { passive: true });
    window.addEventListener('pointerup', onScrubEnd);
    window.addEventListener('pointercancel', onScrubEnd);
  }

  function removeScrubListeners() {
    window.removeEventListener('pointermove', onScrubMove);
    window.removeEventListener('pointerup', onScrubEnd);
    window.removeEventListener('pointercancel', onScrubEnd);
  }

  function onScrubMove(event) {
    const scrub = touchScrub;
    if (!scrub || event.pointerId !== scrub.pointerId) return;
    if (!scrub.moved) {
      if (Math.hypot(event.clientX - scrub.startX, event.clientY - scrub.startY) < TOUCH_TAP_SLOP_PX) return;
      scrub.moved = true;
      clearTimeout(touchLiftTimer);
    }
    const lineY = fanHoverLineY(stage.getBoundingClientRect().bottom, geometry.cardHeight, hoverScale, null);
    if (event.clientY < lineY) return;
    const target = hoverTargetAt(event.clientX, event.clientY, items, hoveredId, true);
    if (target === hoveredId) return;
    setHover(target);
  }

  function onScrubEnd(event) {
    const scrub = touchScrub;
    if (!scrub || event.pointerId !== scrub.pointerId) return;
    clearTimeout(touchLiftTimer);
    removeScrubListeners();
    touchScrub = null;
    const isTap = !scrub.moved && event.type !== 'pointercancel' && performance.now() - scrub.startTime < FAN_LONG_PRESS_MS;
    if (isTap) {
      pendingTapClear = true;
      clearTimeout(tapClearTimer);
      tapClearTimer = setTimeout(() => {
        if (!pendingTapClear) return;
        pendingTapClear = false;
        setHover(null);
      }, TOUCH_TAP_CLICK_WAIT_MS);
      return;
    }
    swallowClickUntil = performance.now() + TOUCH_LOOK_CLICK_SWALLOW_MS;
    setHover(null);
  }

  function buildCollapseButton() {
    const button = document.createElement('button');
    button.type = 'button';
    button.id = 'fab-fan-collapse';
    button.hidden = true;
    button.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="' + CHEVRON_OPEN + '"/></svg><span class="fab-fan-collapse-count" hidden></span>';
    button.addEventListener('click', () => setCollapsed(!collapsed));
    return button;
  }

  function initialize() {
    const slot = handSlot();
    if (!slot || document.getElementById('fab-fan-stage')) return;
    stage = document.createElement('div');
    stage.id = 'fab-fan-stage';
    const host = document.getElementById('fab-table') || document.body;
    host.appendChild(stage);
    collapseButton = buildCollapseButton();
    host.appendChild(collapseButton);

    stage.addEventListener('pointerover', onStagePointer);
    stage.addEventListener('pointermove', onStagePointer);
    stage.addEventListener('pointerdown', onTouchStart);
    stage.addEventListener('click', onCardClick);
    stage.addEventListener('contextmenu', onContextMenu);
    stage.addEventListener('dragstart', event => event.preventDefault());
    window.addEventListener('pointermove', trackPointer, { passive: true });
    window.addEventListener('pointermove', onWindowPointerMove, { passive: true });
    window.addEventListener('pointerdown', onWindowPointerDown, true);
    window.addEventListener('click', onSwallowClick, true);
    document.documentElement.addEventListener('pointerleave', onRootPointerLeave);
    window.addEventListener('resize', schedule);
    new MutationObserver(records => {
      const changed = records.some(record => {
        const before = new Set((record.oldValue || '').split(/\s+/).filter(Boolean));
        const after = new Set(document.body.classList);
        before.delete('fab-fan-hand');
        after.delete('fab-fan-hand');
        return before.size !== after.size || [...after].some(name => !before.has(name));
      });
      if (changed) schedule();
    }).observe(document.body, { attributes: true, attributeFilter: ['class'], attributeOldValue: true });
    phoneQuery.addEventListener('change', schedule);

    new MutationObserver(schedule).observe(slot, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'style'] });
    new MutationObserver(records => {
      records.forEach(record => {
        const card = record.target;
        if (!(card instanceof Element) || !card.classList.contains('fab-fan-card')) return;
        const key = card.closest('.fab-fan-slot')?.dataset.key;
        const item = key ? itemByKey.get(key) : null;
        if (item && item.card === card) applyMirror(item);
      });
    }).observe(stage, { subtree: true, attributes: true, attributeFilter: ['class', 'style'] });
    if (window.ResizeObserver) new ResizeObserver(schedule).observe(slot);
    const prompt = document.getElementById('fab-pitch-prompt');
    if (prompt) new MutationObserver(() => render()).observe(prompt, { attributes: true, attributeFilter: ['hidden'] });
    sync();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
  else initialize();
})();
