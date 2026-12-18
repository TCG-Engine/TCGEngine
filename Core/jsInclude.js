var _openPopup = null;

function OnLoadCallback(lastUpdate) {
  var log = document.getElementById("gamelog");
  if (log !== null) log.scrollTop = log.scrollHeight;
  reload();
}

var showDetailTimeout;
var freezeCardDetailUntilMouseMove = false;
var freezeCardDetailMouseX = null;
var freezeCardDetailMouseY = null;
var lastCardDetailMouseX = null;
var lastCardDetailMouseY = null;
var cardDetailLongPressTimeout = null;
var cardDetailLongPressTarget = null;
var cardDetailLongPressStartX = null;
var cardDetailLongPressStartY = null;
var cardDetailLongPressPreviewShown = false;
var suppressMouseCardDetailUntil = 0;
var suppressNextCardDetailClickUntil = 0;
var cardDetailRequestToken = 0;
var CARD_DETAIL_LONG_PRESS_MS = 430;
var CARD_DETAIL_TOUCH_MOVE_TOLERANCE = 12;
var SWUDECK_CARD_DETAIL_HOVER_MS = 240;
var AZUKISIM_CARD_DETAIL_HOVER_MS = 400;
// Fraction of the viewport a full-size preview may occupy.
var CARD_DETAIL_VIEWPORT_W = 0.92;
var CARD_DETAIL_VIEWPORT_H = 0.90;
var cardDetailPersistent = false;
// A DESKTOP preview opened by a click (the deck top-card eye, PinTopCardPeek). cardDetailPersistent is the
// touch twin and is dismissed by touchstart, which a mouse never fires, so a click needs its own flag:
// while pinned, hovers cannot replace the preview and mouseout cannot close it; the next click does.
var cardDetailPinned = false;

function TrackCardDetailMouse(e) {
  if (!e || typeof e.clientX !== "number" || typeof e.clientY !== "number") return;
  lastCardDetailMouseX = e.clientX;
  lastCardDetailMouseY = e.clientY;
}

function IsCardDetailSuppressed() {
  return !!window._suppressCardDetail || freezeCardDetailUntilMouseMove || cardDetailPinned;
}

function IsCardDetailOpen() {
  var el = document.getElementById("cardDetail");
  return !!(el && el.style.display !== "none");
}

function FreezeCardDetailUntilMouseMove() {
  if (!IsCardDetailOpen()) return false;
  freezeCardDetailUntilMouseMove = true;
  freezeCardDetailMouseX = lastCardDetailMouseX;
  freezeCardDetailMouseY = lastCardDetailMouseY;
  return true;
}

function IsTouchCardDetailEvent(e) {
  return !!(e && typeof e.type === "string" && e.type.indexOf("touch") === 0);
}

function IsMouseCardDetailEvent(e) {
  return !!(e && typeof e.type === "string" && e.type.indexOf("mouse") === 0);
}

function ShouldIgnoreCardDetailEvent(e, options) {
  if (options && options.allowTouch) return false;
  if (IsTouchCardDetailEvent(e)) return true;
  return IsMouseCardDetailEvent(e) && Date.now() < suppressMouseCardDetailUntil;
}

// The per-app hover dwell before a card preview opens. Extracted so every preview path shares ONE
// value — a second path with its own timing reads as a different feature, not a consistent board.
function CardDetailHoverDelay(options) {
  options = options || {};
  if (options.skipDelay) return 0;
  var el = document.getElementById("folderPath");
  var folderPath = el ? el.value : "";
  if (folderPath == "SWUDeck" || folderPath == "AzukiDeck") return SWUDECK_CARD_DETAIL_HOVER_MS;
  if (folderPath == "SWUSim") return SWUSIM_CARD_PREVIEW_HOVER_MS;   // Core/SWUSimCardPreviewDelay.js
  if (folderPath == "AzukiSim" || folderPath == "FaBSim") return AZUKISIM_CARD_DETAIL_HOVER_MS;
  if (folderPath == "GudnakSim" || folderPath == "GrandArchiveSim") return 100;
  return 1;
}

// Text-rendered prototypes can use the same hover lifecycle and viewport placement as card art.
function ShowHTMLCardDetail(e, html, avoidEl, options) {
  options = options || {};
  if (ShouldIgnoreCardDetailEvent(e, options) || IsCardDetailSuppressed()) return;
  var requestToken = ++cardDetailRequestToken;
  TrackCardDetailMouse(e);
  clearTimeout(showDetailTimeout);
  showDetailTimeout = setTimeout(function() {
    if (requestToken !== cardDetailRequestToken || IsCardDetailSuppressed()) return;
    var el = document.getElementById('cardDetail');
    if (!el) return;
    el.innerHTML = html;
    el.style.display = 'block';
    el.style.opacity = 1;
    el.style.zIndex = 100000;
    PositionCardDetail(el, e.clientX, e.clientY, el.offsetWidth, el.offsetHeight, avoidEl);
    if (options.pin) { cardDetailPinned = true; el.style.pointerEvents = 'auto'; }
  }, CardDetailHoverDelay(options));
}

function ShowCardDetail(e, that, options) {
  options = options || {};
  if (ShouldIgnoreCardDetailEvent(e, options)) return;
  if (IsCardDetailSuppressed()) return;
  var requestToken = ++cardDetailRequestToken;
  TrackCardDetailMouse(e);
  clearTimeout(showDetailTimeout);//In case there was another card waiting to show detail
  var folderPath = document.getElementById("folderPath").value;
  var timeOut = CardDetailHoverDelay(options);
  showDetailTimeout = setTimeout(function() {
    if (requestToken !== cardDetailRequestToken) return;
    if (IsCardDetailSuppressed()) return;
    if (e.target.hasAttribute("data-subcard-id")) {
      var subCardID = e.target.getAttribute("data-subcard-id");
      var assetFolder = (typeof AssetReflectionPath === 'function' && AssetReflectionPath()) ? AssetReflectionPath() : folderPath;
      ShowDetail(e, `${window.location.origin}/TCGEngine/${assetFolder}/${subCardID}.png`, folderPath == "SWUDeck" || folderPath == "AzukiDeck" ? that : null, requestToken);
    } else {
      var image = that.querySelector("img");
      if (!image) return;
      var avoid = folderPath == "SWUDeck" || folderPath == "AzukiDeck" || that.hasAttribute("data-card-detail-preview");
      ShowDetail(e, image.src, avoid ? that : null, requestToken);
    }
  }, timeOut); //(hover delay)
}

// Place the card-detail preview beside the cursor on desktop, but always keep it fully
// on-screen. On narrow viewports (phones) the preview is wider than half the screen, so
// beside-the-tap placement pushes it off an edge (the old `clientX - 400` bug) — center
// it horizontally there instead. cx/cy = pointer position; w/h = preview dimensions.
function PositionCardDetail(el, cx, cy, w, h, avoidEl) {
  var vw = window.innerWidth, vh = window.innerHeight;
  var left;
  if (w > vw * 0.6) {
    left = Math.max(5, Math.round((vw - w) / 2));
  } else if (avoidEl && typeof avoidEl.getBoundingClientRect === "function") {
    var avoidRect = avoidEl.getBoundingClientRect();
    var detailGap = 12;
    var roomRight = vw - avoidRect.right - detailGap;
    var roomLeft = avoidRect.left - detailGap;
    left = (roomRight >= w || roomRight >= roomLeft)
      ? avoidRect.right + detailGap
      : avoidRect.left - w - detailGap;
    left = Math.max(5, Math.min(left, vw - w - 5));
  } else {
    left = (cx < vw / 2) ? cx + 30 : cx - w - 10;
    left = Math.max(5, Math.min(left, vw - w - 5));
  }
  var top = (cy > vh / 2) ? cy - h - 20 : cy + 30;
  top = Math.max(5, Math.min(top, vh - h - 5));
  el.style.left = left + 'px';
  el.style.top = top + 'px';
}

// A touch preview is requested by the long-press path, which synthesizes an event of this type
// (see BeginCardDetailLongPress). Detecting it here keeps ShowDetail/ShowSubcardDetail's public
// signatures unchanged, so every existing caller — and the whole desktop hover path — is untouched.
function IsTouchPreviewEvent(e) {
  return !!(e && e.type === "touchlongpress");
}

// Desktop keeps the historical fixed 400px box. Touch fits the card to the viewport instead:
// on a 390px-wide phone the 400px ceiling renders a clipped, unreadable card. Never upscale past
// natural size — a 449x628 asset blown up reads blurry, and there is no detail to gain.
function ComputeCardDetailSize(naturalW, naturalH, fitViewport) {
  if (!fitViewport) {
    var maxWidth = 400;
    var maxHeight = 400;
    var width = naturalW;
    var height = naturalH;
    if (width > height) {
      if (width > maxWidth) {
        height *= maxWidth / width;
        width = maxWidth;
      }
    } else {
      if (height > maxHeight) {
        width *= maxHeight / height;
        height = maxHeight;
      }
    }
    return { width: width, height: height };
  }

  var availW = window.innerWidth * CARD_DETAIL_VIEWPORT_W;
  var availH = window.innerHeight * CARD_DETAIL_VIEWPORT_H;
  var scale = Math.min(availW / naturalW, availH / naturalH, 1);
  return { width: Math.round(naturalW * scale), height: Math.round(naturalH * scale) };
}

function PlaceCardDetail(el, cx, cy, w, h, avoidEl, touch) {
  if (!touch) {
    PositionCardDetail(el, cx, cy, w, h, avoidEl);
    return;
  }
  // Centered, not finger-anchored: PositionCardDetail's geometry exists to dodge the cursor,
  // which is meaningless for a touch that has already lifted.
  el.style.left = Math.max(0, Math.round((window.innerWidth - w) / 2)) + 'px';
  el.style.top = Math.max(0, Math.round((window.innerHeight - h) / 2)) + 'px';
}

// Purely visual dim behind a persistent touch preview — it signals "tap to close" and lifts the
// card off a busy board. Deliberately pointer-events:none: dismissal is handled at the document
// level in BeginCardDetailLongPress, which sidesteps the `#cardDetail { pointer-events: none
// !important }` rules in SWUDeck/AzukiDeck GameLayout.php that a clickable scrim would fight.
function EnsureCardDetailScrim() {
  var scrim = document.getElementById("cardDetailScrim");
  if (scrim) return scrim;
  scrim = document.createElement("div");
  scrim.id = "cardDetailScrim";
  scrim.style.cssText = "position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:99999; " +
    "display:none; pointer-events:none; opacity:0; transition:opacity 0.2s;";
  document.body.appendChild(scrim);
  return scrim;
}

function ShowCardDetailScrim() {
  var scrim = EnsureCardDetailScrim();
  scrim.style.display = "block";
  // next frame, so the opacity transition actually runs
  window.requestAnimationFrame(function() { scrim.style.opacity = 1; });
}

function HideCardDetailScrim() {
  var scrim = document.getElementById("cardDetailScrim");
  if (!scrim) return;
  scrim.style.opacity = 0;
  scrim.style.display = "none";
}

// Mock (preview) cards store their art as mock_<CardID>.webp — the CardID itself is never
// prefixed, so anywhere a filename is built from a CardID must resolve it through here.
// window.MockCardImageIDs is emitted by zzCardCodeGenerator into the client card dictionary;
// absent (real cards, or other games) means the CardID is returned unchanged.
// CardID -> art filename stem. Mirrors SWUCardImageID() in AppCore/SWU/CardImagePath.php.
//
// The shared corpus (AppCore/SWU/Images/) is SET_NNN-named, so a STORED FFG UID — deck files and
// stats rows keep theirs until the identity migration — must be normalised toward SET_NNN first.
// SWUNormalizeDictionaryKey is emitted for SWUDeck only; SWUSim's ids are already SET_NNN, so the
// guard makes this a no-op there.
function resolveCardImageID(cardID) {
  if (!cardID) return cardID;

  // A deployed leader renders its UNIT side as "<CardID>_back" (SWUArenaDisplayCardID), so the id
  // reaching here is not always a bare CardID. Split the suffix off before any lookup, then put it
  // back: "2579145458_back" -> "SOR_005_back", "HMW_004_back" -> "mock_HMW_004_back".
  var suffix = '';
  var id = String(cardID);
  var m = /^(.*)(_back)$/.exec(id);
  if (m) { id = m[1]; suffix = m[2]; }

  if (typeof SWUNormalizeDictionaryKey === 'function') id = SWUNormalizeDictionaryKey(id);

  var mocks = (typeof window !== 'undefined' && window.MockCardImageIDs) || null;
  if (mocks && mocks[id]) return 'mock_' + id + suffix;
  return id + suffix;
}

// ── Persistent touch-preview controls: close button + double-sided card flip ─────────────────
//
// Two gaps this closes on touch. (1) The preview is dismissed by "tap anywhere"
// (BeginCardDetailLongPress) — effective but undiscoverable, so give it an explicit X.
// (2) SWU leaders are DOUBLE-SIDED: the deployed Leader Unit side ships in the shared art corpus
// as "<CardID>_back" (160 of them), and on a phone there is otherwise no way to look at it.
//
// Face detection is by ASSET PROBE, not by a leader list: we ask for the opposite face and only
// offer the flip if it actually loads. That keeps this working for both apps without shipping a
// client-side leader table, and it flips in BOTH directions — SWUSim renders a deployed leader's
// tile as "_back" already, so there the button offers the leader side instead.
var cardDetailFaceProbeCache = {};

function CardDetailOppositeFace(src) {
  if (!src) return null;
  return /_back(\.[a-z0-9]+)(\?|$)/i.test(src)
    ? src.replace(/_back(\.[a-z0-9]+)/i, '$1')
    : src.replace(/(\.[a-z0-9]+)(\?|$)/i, '_back$1$2');
}

function ProbeCardDetailFace(src, cb) {
  if (Object.prototype.hasOwnProperty.call(cardDetailFaceProbeCache, src)) return cb(cardDetailFaceProbeCache[src]);
  var probe = new Image();
  probe.onload = function() { cardDetailFaceProbeCache[src] = true; cb(true); };
  probe.onerror = function() { cardDetailFaceProbeCache[src] = false; cb(false); };
  probe.src = src;
}

function CardDetailControlStyle(extra) {
  // pointer-events:auto is load-bearing: ShowDetail sets #cardDetail to pointer-events:none for
  // touch previews, so a control inherits "untappable" unless it opts back in.
  return "pointer-events:auto; -webkit-tap-highlight-color:transparent; cursor:pointer; " +
    "font-family:inherit; border:1px solid rgba(255,255,255,0.55); color:#fff; " +
    "background:rgba(0,0,0,0.72); box-shadow:0 2px 8px rgba(0,0,0,0.5); " + (extra || "");
}

// `place` re-centres the preview after a flip, since the two faces can differ in aspect ratio.
// `token` is the caller's cardDetailRequestToken: the asset probe is async, so without it a slow
// probe could append a flip button onto a preview the user has since replaced with another card.
function AddCardDetailControls(el, imgSource, place, token, closeOnly) {
  var current = function() { return token === cardDetailRequestToken && cardDetailPersistent; };
  var close = document.createElement("button");
  close.type = "button";
  close.setAttribute("data-card-detail-control", "close");
  close.setAttribute("aria-label", "Close card preview");
  close.textContent = "✕";
  close.style.cssText = CardDetailControlStyle(
    "position:absolute; top:-14px; right:-14px; width:34px; height:34px; border-radius:50%; " +
    "font-size:16px; line-height:1; display:flex; align-items:center; justify-content:center; z-index:2;");
  close.addEventListener("click", function(ev) { ev.stopPropagation(); HideCardDetail(true); });
  el.appendChild(close);
  if (closeOnly) return;   // a two-faced leader preview already shows both sides: nothing to flip

  var opposite = CardDetailOppositeFace(imgSource);
  // opposite is built by toggling "_back" on imgSource as a plain string, so if imgSource was already
  // localized (i18n/<lang>/...) that prefix carries over unchecked — including onto a face the
  // localized manifest never listed. Re-run it through SWUCardI18n so a localized front with no
  // localized back correctly falls back to the (existing) English back instead of 404ing the probe.
  if (opposite && window.SWUCardI18n && typeof window.SWUCardI18n.currentUrl === "function") {
    opposite = window.SWUCardI18n.currentUrl(opposite);
  }
  if (!opposite || opposite === imgSource) return;

  ProbeCardDetailFace(opposite, function(exists) {
    // The preview may already have been dismissed while the probe was in flight.
    if (!exists || !current()) return;
    var showingBack = /_back\.[a-z0-9]+(\?|$)/i.test(imgSource);
    var faces = showingBack ? [imgSource, opposite] : [opposite, imgSource];  // [back, front]
    var onBack = showingBack;

    var flip = document.createElement("button");
    flip.type = "button";
    flip.setAttribute("data-card-detail-control", "flip");
    flip.style.cssText = CardDetailControlStyle(
      "position:absolute; left:50%; transform:translateX(-50%); bottom:-46px; white-space:nowrap; " +
      "padding:9px 16px; border-radius:999px; font-size:14px; font-weight:600; z-index:2;");
    var label = function() { flip.textContent = onBack ? "See Leader side" : "See Leader Unit side"; };
    label();

    flip.addEventListener("click", function(ev) {
      ev.stopPropagation();
      onBack = !onBack;
      label();
      var next = onBack ? faces[0] : faces[1];
      var img = el.querySelector("img");
      if (!img) return;
      // Size from the NEW face's natural dimensions — the two sides are not always the same shape.
      var loader = new Image();
      loader.onload = function() {
        if (!current()) return;
        var size = ComputeCardDetailSize(loader.width, loader.height, true);
        img.style.height = size.height + "px";
        img.style.width = size.width + "px";
        img.src = next;
        if (typeof place === "function") place(size.width, size.height);
      };
      loader.src = next;
    });
    el.appendChild(flip);
  });
}

// ── SWUSim + SWUDeck: a LEADER previews as BOTH faces, side by side ───────────────────────────
// Owner, 2026-10-01: hovering any leader — in a Leader zone, a deployed Leader unit, a leader attached
// as a PILOT (ShowSubcardDetail), or SWUDeck's card panel and identity banner — shows the leader side
// AND the Leader Unit side at once (the approach SWUniversity's CardPreview.tsx takes).
// The leader is identified from the card dictionary (Cardtype), never by probing: a probe would be a
// 404 on every non-leader hover. A deployed leader's tile is "<CardID>_back", so either face hovered
// resolves to the same pair, front first.
// Orientation is read from the LOADED images, not from a table: the front is landscape, the back is
// portrait when it is a unit side — but a double-sided leader's back is another landscape leader face
// (TWI_017 Palpatine -> Darth Sidious). Both faces share their SHORT EDGE so they read at one card
// scale: the landscape front's height equals the portrait back's width.
// SWUSim and SWUDeck only — the two apps on the shared SWU art corpus (other apps' leaders are not
// two-faced like this). SWUDeck's Cardtype normalises a stored FFG UID itself; SWUSim's ids are SET_NNN.
var CARD_DETAIL_PAIR_MAX_FACE = 400;   // desktop: each face keeps the single-card preview's 400px ceiling
var CARD_DETAIL_PAIR_GAP = 8;

function CardDetailLeaderFaces(src) {
  var fp = document.getElementById("folderPath");
  if (!fp || (fp.value !== "SWUSim" && fp.value !== "SWUDeck") || typeof Cardtype !== "function") return null;
  var m = /\/([^\/?#]+?)(_back)?\.(webp|png|jpg)(\?|#|$)/i.exec(src || "");
  if (!m) return null;
  var id = m[1].replace(/^mock_/, "");
  if (String(Cardtype(id) || "").indexOf("Leader") === -1) return null;
  var front = m[2] ? src.replace(/_back(\.[a-z0-9]+)/i, "$1") : src;
  var back = CardDetailOppositeFace(front);
  // A localized front may have no localized back: let the i18n layer pick the URL that exists.
  if (window.SWUCardI18n && typeof window.SWUCardI18n.currentUrl === "function") back = window.SWUCardI18n.currentUrl(back);
  return back && back !== front ? [front, back] : null;
}

// Each face's size at a shared short edge `s` (natural sizes in, display sizes out). `exact` skips the
// pixel rounding — the layout measures sizes PER PIXEL of short edge (s = 1), where rounding 628/450 to 1
// made every face read as square and the fit came out ~40% too big.
function CardDetailPairFaceSizes(imgs, s, exact) {
  var r = exact ? function(x) { return x; } : Math.round;
  return imgs.map(function(im) {
    var landscape = im.width > im.height;
    return landscape ? { width: r(s * im.width / im.height), height: s }
                     : { width: s, height: r(s * im.height / im.width) };
  });
}

// Lay the pair out side by side — or stacked, on a touch screen that is taller than wide — at the
// largest shared short edge that fits (desktop: the one that puts the LONGEST face side at exactly the single-card
// 400px ceiling — ~286.6px for SWU's 628x450 art — shrunk only for a narrow window).
function CardDetailPairLayout(imgs, touch) {
  var stack = touch && window.innerHeight > window.innerWidth;
  var availW = touch ? window.innerWidth * CARD_DETAIL_VIEWPORT_W : window.innerWidth - 10;
  var availH = touch ? window.innerHeight * CARD_DETAIL_VIEWPORT_H : window.innerHeight - 10;
  var unit = CardDetailPairFaceSizes(imgs, 1, true);   // sizes per 1px of short edge, unrounded
  var w1 = stack ? Math.max(unit[0].width, unit[1].width) : unit[0].width + unit[1].width;
  var h1 = stack ? unit[0].height + unit[1].height : Math.max(unit[0].height, unit[1].height);
  var s = Math.min((availW - CARD_DETAIL_PAIR_GAP) / w1, (availH - CARD_DETAIL_PAIR_GAP) / h1);
  if (!touch) {
    // Derived, not a fixed 286: a whole-pixel short edge put a portrait back at 399px, not 400.
    var longRatio = Math.max.apply(null, imgs.map(function(im) { return Math.max(im.width, im.height) / Math.min(im.width, im.height); }));
    s = Math.min(s, CARD_DETAIL_PAIR_MAX_FACE / longRatio);
  }
  // never upscale past either face's natural short edge — blown-up art reads blurry
  s = Math.min(s, Math.min(imgs[0].width, imgs[0].height), Math.min(imgs[1].width, imgs[1].height));
  s = Math.round(s * 100) / 100;   // a fractional short edge; each face's long side is rounded to a whole pixel
  var sizes = CardDetailPairFaceSizes(imgs, s);
  var gap = CARD_DETAIL_PAIR_GAP;
  return { stack: stack, sizes: sizes,
           width: stack ? Math.max(sizes[0].width, sizes[1].width) : sizes[0].width + gap + sizes[1].width,
           height: stack ? sizes[0].height + gap + sizes[1].height : Math.max(sizes[0].height, sizes[1].height) };
}

function ShowLeaderFacesDetail(e, faces, fallbackSource, avoidEl, requestToken) {
  var el = document.getElementById("cardDetail");
  var cx = e.clientX, cy = e.clientY;
  var touch = IsTouchPreviewEvent(e);
  if (touch) cardDetailPersistent = true;   // claimed now, as in ShowDetail (see there)
  el.style.display = "none";
  el.style.zIndex = 100000;
  var imgs = [new Image(), new Image()], loaded = 0, failed = false, finished = false;
  var done = function() {
    if (finished || requestToken !== cardDetailRequestToken) return;
    // A face with no art (a leader whose back was never scanned): fall back to the ordinary one-card
    // preview of what was hovered — once, however many of the two loads report in after.
    if (failed) { finished = true; ShowDetail(e, fallbackSource, avoidEl, requestToken, true); return; }
    if (++loaded < 2) return;
    finished = true;
    var L = CardDetailPairLayout(imgs, touch);
    el.innerHTML = "<div data-card-detail-pair style='display:flex; flex-direction:" + (L.stack ? "column" : "row") +
      "; gap:" + CARD_DETAIL_PAIR_GAP + "px; align-items:" + (L.stack ? "center" : "flex-start") + ";'>" +
      faces.map(function(src, i) {
        return "<img data-card-face='" + (i ? "back" : "front") + "' style='height:" + L.sizes[i].height + "px; width:" +
          L.sizes[i].width + "px;' src='" + src + "' />";
      }).join("") + "</div>";
    PlaceCardDetail(el, cx, cy, L.width, L.height, avoidEl, touch);
    if (touch) {
      el.style.pointerEvents = "none";
      ShowCardDetailScrim();
      AddCardDetailControls(el, faces[0], null, requestToken, true);   // a close X; no flip — both faces show
    }
    el.style.display = "inline";
    el.style.opacity = 0;
    showDetailTimeout = setTimeout(function() {
      if (requestToken !== cardDetailRequestToken) return;
      el.style.transition = "opacity 0.5s";
      el.style.opacity = 1;
    }, 100);
  };
  imgs.forEach(function(im, i) {
    im.onload = done;
    im.onerror = function() { failed = true; done(); };
    im.src = faces[i];
  });
}

// ── SWUSim card-info panel (Core/SWUCardInfoPanel.js) ─────────────────────────────────────────────────────────
// SWUSim previews open a DOCKED info panel (art + rules text + keyword meanings + lasting effects) instead of the
// cursor-following image. Opt-in by app: every other folderPath keeps the preview below byte-for-byte.
function UseSWUCardInfoPanel() {
  var f = document.getElementById("folderPath");
  return !!(f && f.value === "SWUSim" && window.SWUCardInfoPanel && typeof window.SWUCardInfoPanel.open === "function");
}

function IsSWUCardInfoModalOpen() {
  return !!(window.SWUCardInfoPanel && typeof window.SWUCardInfoPanel.mode === "function" && window.SWUCardInfoPanel.mode() === "modal");
}

// "…/WebpImages/mock_SOR_009_back.webp" -> "SOR_009". The panel's printed-text fallback and the leader/token
// lookups want the bare CardID, never a face or art-variant suffix.
function SWUCardIDFromArtSrc(src) {
  var m = /\/([^\/?#]+?)\.(webp|png|jpg)(\?|#|$)/i.exec(src || "");
  if (!m) return "";
  return m[1].replace(/^mock_/, "").replace(/_(back|cropped|concat)$/i, "");
}

// opts.noMz: a sub-card (upgrade sliver) sits INSIDE a unit's data-mzid — asking the server about the host would
// describe the unit, not the upgrade, so a sub-card is shown with art + printed text only.
function ShowSWUCardInfo(e, artSrc, faces, opts) {
  opts = opts || {};
  var t = e && e.target;
  var has = t && typeof t.closest === "function";
  var host = (has && !opts.noMz) ? t.closest("[data-mzid], [data-mz]") : null;
  var mz = host ? (host.getAttribute("data-mzid") || host.getAttribute("data-mz") || "") : "";
  var cardEl = (has && t.closest("a, [data-card-detail-preview], [data-subcard-id], [data-mzid], [data-mz]")) || t;
  var o = { cardEl: cardEl, cardID: opts.cardID || SWUCardIDFromArtSrc(artSrc), mzID: mz, artSrc: artSrc, faces: faces || null };
  if (IsTouchPreviewEvent(e)) window.SWUCardInfoPanel.openModal(o);
  else window.SWUCardInfoPanel.open(o);
}

function ShowDetail(e, imgSource, avoidEl, requestToken, singleFace) {
  if (IsCardDetailSuppressed()) return;
  if (typeof requestToken !== "number") requestToken = ++cardDetailRequestToken;
  TrackCardDetailMouse(e);
  var originalSource = imgSource;   // tile art, kept as the onerror fallback
  imgSource = imgSource.replace("_cropped", "");
  imgSource = imgSource.replace("/crops/", "/WebpImages/");
  imgSource = imgSource.replace("_concat", "");
  imgSource = imgSource.replace("/concat/", "/WebpImages/");
  imgSource = imgSource.replace(".png", ".webp");
  var leaderFaces = singleFace ? null : CardDetailLeaderFaces(imgSource);
  if (UseSWUCardInfoPanel() && !window._swuLegacyCardPreview) { ShowSWUCardInfo(e, imgSource, leaderFaces); return; }
  if (leaderFaces) { ShowLeaderFacesDetail(e, leaderFaces, originalSource, avoidEl, requestToken); return; }
  var el = document.getElementById("cardDetail");
  var cx = e.clientX, cy = e.clientY; // capture: pointer may move before the image loads
  var touch = IsTouchPreviewEvent(e);
  // Claim persistence NOW, not in img.onload. EndCardDetailLongPress runs when the finger lifts and
  // hides any preview that is not yet persistent — so an image still in flight at that moment was
  // killed the instant it arrived. That is the normal case in the CARDS library, whose tiles are
  // /concat/ art while the preview loads a different /WebpImages/ file: uncached, the load lands
  // after touchend and the long-press appears to do nothing. (The Leaders pane hid this bug — it
  // already renders WebpImages, so the preview art was always cached and onload was synchronous.)
  if (touch) cardDetailPersistent = true;
  el.style.display = "none";
  el.style.zIndex = 100000;
  var img = new Image();
  img.onload = function() {
    // Ignore an image load that completed after another card was entered or the pointer left.
    if (requestToken !== cardDetailRequestToken) return;
    //Original dimension: height:523px; width:375px;
    var size = ComputeCardDetailSize(img.width, img.height, touch || el.hasAttribute("data-fit-viewport"));
    var width = size.width;
    var height = size.height;

    el.innerHTML = "<img style='height:" + height + "px; width:" + width + "px;' src='" + imgSource + "' />";
    PlaceCardDetail(el, cx, cy, width, height, avoidEl, touch);
    if (touch) {
      cardDetailPersistent = true;
      // #cardDetail computes pointer-events:auto on the mobile layout — the
      // `pointer-events:none !important` rule in SWUDeck/Custom/GameLayout.php:663 does not reach
      // GameLayoutMobile.php. Left interactive, the centered preview sits under the pointer and
      // ping-pongs: it covers the card (mouseout -> hide), which uncovers the card (mouseover ->
      // show), forever. Set it here rather than in CSS so only the touch preview is affected.
      el.style.pointerEvents = "none";
      ShowCardDetailScrim();
      AddCardDetailControls(el, imgSource, function(w, h) {
        PlaceCardDetail(el, cx, cy, w, h, avoidEl, true);
      }, requestToken);
    }
    el.style.display = "inline";
    el.style.opacity = 0;
    showDetailTimeout = setTimeout(function() {
      if (requestToken !== cardDetailRequestToken) return;
      el.style.transition = "opacity 0.5s";
      el.style.opacity = 1;
    }, 100);
  };
  // The /concat/ -> /WebpImages/ rewrite above is string-based and never checks the asset exists.
  // Fall back to the tile art rather than showing an empty frame when a full card is missing.
  img.onerror = function() {
    if (requestToken !== cardDetailRequestToken) return;
    if (img.src === originalSource) return;   // already the fallback; give up
    imgSource = originalSource;
    img.src = originalSource;
  };
  img.src = imgSource;
}

function ShowSubcardDetail(e, imgEl, options) {
  options = options || {};
  if (ShouldIgnoreCardDetailEvent(e, options)) return;
  if (IsCardDetailSuppressed()) return;
  var requestToken = ++cardDetailRequestToken;
  TrackCardDetailMouse(e);
  clearTimeout(showDetailTimeout);
  showDetailTimeout = setTimeout(function() {
    if (requestToken !== cardDetailRequestToken) return;
    if (IsCardDetailSuppressed()) return;
    var src = imgEl.getAttribute('src') || '';
    // Transform concat URL to WebpImages for the popup
    src = src.replace('/concat/', '/WebpImages/');
    src = src.replace('.webp', '.webp'); // Keep as webp
    // A leader attached as a PILOT renders its "_back" (Leader Unit) face here; preview both faces like
    // any other leader (owner 2026-10-01). Hover and long-press both come through this function.
    var pilotFaces = CardDetailLeaderFaces(src);
    if (UseSWUCardInfoPanel()) { ShowSWUCardInfo(e, src, pilotFaces, { noMz: true }); return; }
    if (pilotFaces) { ShowLeaderFacesDetail(e, pilotFaces, src, null, requestToken); return; }
    var el = document.getElementById('cardDetail');
    // Subcards have no natural dimensions to hand ComputeCardDetailSize (the image is not
    // preloaded here), so feed it the standard SWU portrait ratio: 0.71 wide per 1 tall.
    var touch = IsTouchPreviewEvent(e);
    var size = ComputeCardDetailSize(Math.round(400 * 0.71), 400, touch);
    var displayWidth = size.width;
    var displayHeight = size.height;
    el.innerHTML = "<img style='height:" + displayHeight + "px; width:" + displayWidth + "px;' src='" + src + "' />";
    if (touch) {
      cardDetailPersistent = true;
      ShowCardDetailScrim();
    }
    el.style.display = 'inline';
    el.style.opacity = 0;
    showDetailTimeout = setTimeout(function() {
      if (requestToken !== cardDetailRequestToken) return;
      el.style.transition = 'opacity 0.5s';
      el.style.opacity = 1;
    }, 100);
    PlaceCardDetail(el, e.clientX, e.clientY, displayWidth, displayHeight, null, touch);
    el.style.zIndex = 100000;
  }, options.skipDelay ? 0 : 1);
}

// "You may look at the top card of your deck at any time" (LAW_094 Hondo Ohnaka, HMW_205 Intelligence
// Agency). The element carries the top card's CardID in data-topcard-peek — only the entitled seat is
// ever sent one, so nothing here needs its own permission check. Reuses ShowSubcardDetail by handing it
// a src-only stand-in: that function reads exactly one property off the element it is given
// (getAttribute('src')), so a literal element is unnecessary and building one would add a DOM node whose
// only purpose is to hold a URL. ⚠ The art base must come from window.assetImageFolder — the shared SWU
// corpus is NOT under <rootPath>/concat, and hand-building that path 404s locally while prod masks it.
function SwuCardArtSrc(cardID) {
  if (!cardID) return '';
  var base = window.assetImageFolder || ((window.rootPath || '.') + '/concat');
  return String(base).replace(/\/$/, '') + '/' + resolveCardImageID(cardID) + '.webp';   // mock_ prefix for preview cards
}

// Blow up a card preview from a CardID alone, for anything drawn as a CSS background-image rather than
// an <img> (the Twin Suns mini-board thumbnails, the deck top-card peek).
// ⚠ Goes through ShowDetail, NOT ShowSubcardDetail. ShowSubcardDetail hardcodes the SWU PORTRAIT ratio
// (400 * 0.71) because a subcard sliver has no natural dimensions to measure, and it then sets BOTH
// width and height on the <img> — so a LANDSCAPE card (every leader and every base, 628x450) was
// squashed into a portrait frame. ShowDetail preloads the image and sizes from img.width/img.height,
// so each card keeps its own shape. It also gives this path the same per-app hover dwell as the board.
function ShowCardDetailByCardID(e, cardID, options) {
  options = options || {};
  if (ShouldIgnoreCardDetailEvent(e, options)) return;
  if (IsCardDetailSuppressed()) return;
  var src = SwuCardArtSrc(cardID);
  if (!src) return;
  var requestToken = ++cardDetailRequestToken;
  TrackCardDetailMouse(e);
  clearTimeout(showDetailTimeout);
  showDetailTimeout = setTimeout(function () {
    if (requestToken !== cardDetailRequestToken) return;
    if (IsCardDetailSuppressed()) return;
    ShowDetail(e, src, null, requestToken);
  }, CardDetailHoverDelay(options));
}

// "You may look at the top card of your deck at any time" (LAW_094, HMW_205). Only the entitled seat is
// ever sent a data-topcard-peek, so nothing here needs its own permission check.
function ShowTopCardPeek(e, el, options) {
  if (!el || typeof el.getAttribute !== 'function') return;
  ShowCardDetailByCardID(e, el.getAttribute('data-topcard-peek') || '', options);
}

// CLICK on the eye badge: open the top card NOW and keep it up until the next click (owner ruling, game
// 1459263). The badge's click used to call ShowTopCardPeek — the hover path, a 400ms dwell then a preview
// that closes on mouseout — so once a hover had opened it, a click visibly did nothing. A second click on
// the badge closes it. A TAP (a click right after a touchstart) goes through the existing touch preview
// instead: phone sizing + scrim, dismissed by the next tap in BeginCardDetailLongPress.
function PinTopCardPeek(e, el) {
  if (!el || typeof el.getAttribute !== 'function') return;
  if (cardDetailPinned) { HideCardDetail(true); return; }
  var src = SwuCardArtSrc(el.getAttribute('data-topcard-peek') || '');
  if (!src) return;
  clearTimeout(showDetailTimeout);   // drop the focus/hover dwell this same click started
  if (Date.now() < suppressMouseCardDetailUntil) {
    window._swuLegacyCardPreview = true;
    try { ShowDetail({ type: "touchlongpress", target: el, clientX: e.clientX, clientY: e.clientY }, src, null); } finally { window._swuLegacyCardPreview = false; }
    return;
  }
  window._swuLegacyCardPreview = true;   // a CLICK-pinned peek is not a hover/long-press: it keeps the pinned image preview
  try { ShowDetail(e, src, el); } finally { window._swuLegacyCardPreview = false; }
  cardDetailPinned = true;   // AFTER ShowDetail — it refuses to open while pinned (IsCardDetailSuppressed)
}

// Twin Suns mini-board thumbnails (leaders / base / units in the home preview tiles). They are
// background-image spans, so they get the same blow-up-on-hover the full board gives its cards.
function ShowMiniCardDetail(e, el, options) {
  if (!el || typeof el.getAttribute !== 'function') return;
  ShowCardDetailByCardID(e, el.getAttribute('data-card-id') || '', options);
}

function HideCardDetail(force) {
  if (!force && freezeCardDetailUntilMouseMove) return;
  // SWUSim info panel: a long-press MODAL is dismissed only by its own ✕ / outside tap / Escape / Back (or a forced
  // hide) — the stray synthetic mouseout a phone fires must not close it. A desktop hover panel closes after a short
  // grace, so crossing the gap between two cards doesn't flicker.
  if (window.SWUCardInfoPanel && window.SWUCardInfoPanel.isOpen()) {
    if (force) window.SWUCardInfoPanel.close();
    else if (window.SWUCardInfoPanel.mode() === "modal") return;
    else window.SWUCardInfoPanel.closeSoon();
  }
  // A persistent touch preview is dismissed only by an explicit force call — the tap handled in
  // BeginCardDetailLongPress, or a rotation. Every card carries an inline onmouseout=
  // 'HideCardDetail()' (UILibraries:297), and touch platforms fire a SYNTHETIC mouseout when the
  // finger moves between cards; without this guard that stray event closes a preview the user
  // just opened, so the second and later long-presses flash and vanish. ShowCardDetail already
  // guards the mirror case via suppressMouseCardDetailUntil.
  if (!force && (cardDetailPersistent || cardDetailPinned)) return;
  cardDetailRequestToken++;
  clearTimeout(showDetailTimeout);
  var el = document.getElementById("cardDetail");
  el.style.display = "none";
  el.style.pointerEvents = "";   // release the touch-preview override; desktop keeps its own rules
  // Drop the touch controls rather than leaving them parked in a hidden #cardDetail. ShowDetail
  // rebuilds innerHTML and would clear them anyway, but any path that reveals the preview WITHOUT
  // rebuilding (a subcard preview, a re-show of the same card) would otherwise surface the previous
  // card's buttons — including a leader flip on a card that has no second face.
  var stale = el.querySelectorAll ? el.querySelectorAll("[data-card-detail-control]") : [];
  for (var i = 0; i < stale.length; i++) {
    if (stale[i].parentNode) stale[i].parentNode.removeChild(stale[i]);
  }
  cardDetailPersistent = false;
  cardDetailPinned = false;
  HideCardDetailScrim();
}

// The click that ends a pinned preview. Capture phase, so a target that stops propagation (most board
// cards do) still dismisses it; the click itself is NOT consumed and goes on to do whatever it does. The
// badge is exempt — its own onclick toggles the pin, and closing here first would reopen it there.
document.addEventListener("click", function(e) {
  if (!cardDetailPinned) return;
  if (e && e.target && typeof e.target.closest === "function" &&
      e.target.closest(".topcard-peek-badge, [data-card-detail-control]")) return;
  HideCardDetail(true);
}, true);

document.addEventListener("mousemove", function(e) {
  if (!freezeCardDetailUntilMouseMove) {
    TrackCardDetailMouse(e);
    return;
  }

  var moved = freezeCardDetailMouseX === null || freezeCardDetailMouseY === null ||
    e.clientX !== freezeCardDetailMouseX || e.clientY !== freezeCardDetailMouseY;
  TrackCardDetailMouse(e);
  if (!moved) return;

  freezeCardDetailUntilMouseMove = false;
  freezeCardDetailMouseX = null;
  freezeCardDetailMouseY = null;
  HideCardDetail(true);
}, true);

function FirstChangedTouch(e) {
  if (e && e.changedTouches && e.changedTouches.length > 0) return e.changedTouches[0];
  if (e && e.touches && e.touches.length > 0) return e.touches[0];
  return null;
}

function FindLongPressCardDetailTarget(e) {
  var target = e && e.target;
  if (!target || typeof target.closest !== "function") return null;

  var subcardEl = target.closest("[onmouseover*='ShowSubcardDetail'], [data-subcard-id]");
  if (subcardEl) {
    return { type: "subcard", element: subcardEl };
  }

  var cardEl = target.closest("a[onmouseover*='ShowCardDetail'], [data-card-detail-preview]");
  if (cardEl) {
    return { type: "card", element: cardEl };
  }

  return null;
}

function ClearCardDetailLongPress() {
  clearTimeout(cardDetailLongPressTimeout);
  cardDetailLongPressTimeout = null;
  cardDetailLongPressTarget = null;
  cardDetailLongPressStartX = null;
  cardDetailLongPressStartY = null;
  cardDetailLongPressPreviewShown = false;
}

function BeginCardDetailLongPress(e) {
  // Arm the synthetic-mouse suppression FIRST, before any early return. Touch platforms emit
  // mousemove/mouseover after a tap, and #cardDetail is pointer-events:none, so those land on the
  // card *underneath* the preview and re-fire its inline onmouseover='ShowCardDetail'. That
  // rebuilds #cardDetail's innerHTML — silently destroying the controls we just added. (Measured:
  // tapping flip bumped cardDetailRequestToken 9 -> 10 and left #cardDetail with only its <img>.)
  suppressMouseCardDetailUntil = Date.now() + 900;

  // Touches on the SWUSim info panel / its scrim belong to the panel (scroll, ✕, tap-outside) — never a new long-press.
  if (e && e.target && typeof e.target.closest === "function" && e.target.closest("#swuCardInfo, #swuCardInfoScrim")) return;

  // The preview's own controls (X, leader flip) must be allowed to handle their tap. This handler
  // is registered at document level in CAPTURE phase, so without this exemption it would dismiss
  // the preview before the flip button's own click listener ever ran — the button would look dead.
  if (e && e.target && typeof e.target.closest === "function" &&
      e.target.closest("[data-card-detail-control]")) return;

  // A persistent touch preview is open: this tap dismisses it and does nothing else. Returning
  // early (rather than arming another long press) means the dismissing tap cannot immediately
  // reopen a preview on whatever card sits under the finger. The click suppression stops that
  // same tap from also adding or removing a card.
  if (cardDetailPersistent) {
    ClearCardDetailLongPress();
    HideCardDetail(true);
    suppressNextCardDetailClickUntil = Date.now() + 1200;
    return;
  }

  if (IsCardDetailOpen()) HideCardDetail(true);
  ClearCardDetailLongPress();

  var touch = FirstChangedTouch(e);
  var detailTarget = FindLongPressCardDetailTarget(e);
  if (!touch || !detailTarget) return;

  cardDetailLongPressTarget = detailTarget;
  cardDetailLongPressStartX = touch.clientX;
  cardDetailLongPressStartY = touch.clientY;
  var previewEvent = {
    type: "touchlongpress",
    target: e.target,
    clientX: touch.clientX,
    clientY: touch.clientY
  };

  cardDetailLongPressTimeout = setTimeout(function() {
    if (!cardDetailLongPressTarget) return;
    cardDetailLongPressPreviewShown = true;
    suppressNextCardDetailClickUntil = Date.now() + 1200;
    if (cardDetailLongPressTarget.type === "subcard") {
      ShowSubcardDetail(previewEvent, cardDetailLongPressTarget.element, { allowTouch: true, skipDelay: true });
    } else {
      ShowCardDetail(previewEvent, cardDetailLongPressTarget.element, { allowTouch: true, skipDelay: true });
    }
  }, CARD_DETAIL_LONG_PRESS_MS);
}

function MoveCardDetailLongPress(e) {
  if (!cardDetailLongPressTarget) return;
  var touch = FirstChangedTouch(e);
  if (!touch) return;
  var dx = Math.abs(touch.clientX - cardDetailLongPressStartX);
  var dy = Math.abs(touch.clientY - cardDetailLongPressStartY);
  if (dx > CARD_DETAIL_TOUCH_MOVE_TOLERANCE || dy > CARD_DETAIL_TOUCH_MOVE_TOLERANCE) {
    ClearCardDetailLongPress();
  }
}

function EndCardDetailLongPress(e) {
  var previewWasShown = cardDetailLongPressPreviewShown;
  ClearCardDetailLongPress();
  if (!previewWasShown) return;

  suppressNextCardDetailClickUntil = Date.now() + 700;
  // A touch preview stays up after the finger lifts so the card can actually be read; it is
  // dismissed by the next tap (see BeginCardDetailLongPress). Desktop and any non-persistent
  // preview still hide here.
  if (!cardDetailPersistent && !IsSWUCardInfoModalOpen()) HideCardDetail(true);
  if (e && typeof e.preventDefault === "function" && e.cancelable) e.preventDefault();
  if (e && typeof e.stopPropagation === "function") e.stopPropagation();
}

// Touch uses long-press for card inspection. Normal taps should remain available for
// board actions and zone opening, so suppress the synthetic mouseover that follows touch.
document.addEventListener("touchstart", BeginCardDetailLongPress, { passive: true, capture: true });
document.addEventListener("touchmove", MoveCardDetailLongPress, { passive: true, capture: true });
document.addEventListener("touchend", EndCardDetailLongPress, { passive: false, capture: true });
document.addEventListener("touchcancel", EndCardDetailLongPress, { passive: false, capture: true });
document.addEventListener("click", function(e) {
  // The preview's own controls are exempt. This suppressor runs for up to 700ms after a long-press
  // (EndCardDetailLongPress), which is exactly when the player reaches for the X or the leader
  // flip — without this the button would be rendered, tappable, and silently dead on a real phone.
  if (e && e.target && typeof e.target.closest === "function" &&
      e.target.closest("[data-card-detail-control], #swuCardInfo, #swuCardInfoScrim")) return;
  if (Date.now() >= suppressNextCardDetailClickUntil) return;
  suppressNextCardDetailClickUntil = 0;
  if (e && typeof e.preventDefault === "function") e.preventDefault();
  if (e && typeof e.stopPropagation === "function") e.stopPropagation();
}, true);

// Long-press on a card belongs to our preview, not to the browser's image menu. iOS Safari is
// handled in CSS (-webkit-touch-callout, SharedUI/css/card-touch.css); Android Chrome ignores
// that property and opens its own "Open image in new tab / Download image" menu on long-press,
// so cancel contextmenu for cards here. Only cards: long-press on ordinary page text or links
// keeps native behavior, and desktop right-click on a card is suppressed as a harmless side
// effect (there is no card context menu in any app).
document.addEventListener("contextmenu", function(e) {
  if (!FindLongPressCardDetailTarget(e)) return;
  if (typeof e.preventDefault === "function") e.preventDefault();
}, true);

// Cards are marked draggable='true' for desktop drag-and-drop, and iOS starts an HTML5 drag from
// a long-press — the very gesture that is supposed to open a preview. Before the callout was
// suppressed this never surfaced, because the native image menu consumed the gesture first; now
// it fires dragStart() and paints the yellow dashed .droppable targets instead.
//
// CSS (-webkit-user-drag, SharedUI/css/card-touch.css) is only a hint that WebKit may ignore when
// draggable='true' is set explicitly, so enforce it here. Gated on the same coarse-pointer /
// no-hover query so mouse drag-and-drop on desktop is untouched.
function IsCoarsePointerDevice() {
  return !!(window.matchMedia && window.matchMedia("(hover: none) and (pointer: coarse)").matches);
}

document.addEventListener("dragstart", function(e) {
  if (!IsCoarsePointerDevice()) return;
  if (!FindLongPressCardDetailTarget(e)) return;
  if (typeof e.preventDefault === "function") e.preventDefault();
}, true);

// A persistent preview is sized and centered against the viewport it opened in, so a rotation
// leaves it mispositioned. Dismiss rather than resize: rotating mid-inspect is rare, and losing
// the preview is a cheaper outcome than a half-resized frame.
window.addEventListener("orientationchange", function() {
  if (cardDetailPersistent) HideCardDetail(true);
});
window.addEventListener("resize", function() {
  if (cardDetailPersistent) HideCardDetail(true);
});

function ChatKey(event) {
  if (event.keyCode === 13) {
    event.preventDefault();
    SubmitChat();
  }
  event.stopPropagation();
}

function IsSpectatorClient() {
  var playerInput = document.getElementById("playerID");
  if (!playerInput) return false;
  return String(playerInput.value || '').toUpperCase() === 'S';
}

function SubmitChat() {
  var chatBox = document.getElementById("chatText");
  var text = chatBox.value.trim();
  if (text === "") return;
  chatBox.value = "";
  var xmlhttp = new XMLHttpRequest();
  var ajaxLink = "SubmitChat.php?gameName=" + encodeURIComponent(document.getElementById("gameName").value);
  ajaxLink += "&playerID=" + encodeURIComponent(document.getElementById("playerID").value);
  ajaxLink += "&authKey="  + encodeURIComponent(document.getElementById("authKey").value);
  ajaxLink += "&folderPath=" + encodeURIComponent(document.getElementById("folderPath").value);
  ajaxLink += "&chatText="  + encodeURIComponent(text);
  // Optional host hook (SWUSim whisper checkboxes). No hook / no targets = today's public request.
  var whisperTargets = (typeof window.TCGChatWhisperTargets === "function") ? window.TCGChatWhisperTargets() : null;
  var isWhisper = Array.isArray(whisperTargets) && whisperTargets.length > 0;
  if (isWhisper) {
    ajaxLink += "&whisperTo=" + encodeURIComponent(whisperTargets.join(","));
    // A refused whisper must not silently eat the message: put the text back if the box is still empty.
    xmlhttp.onload = function() {
      if (String(xmlhttp.responseText || "").trim() !== "OK" && chatBox.value === "") {
        chatBox.value = text;
        chatBox.title = String(xmlhttp.responseText || "").trim();
      }
    };
  }
  xmlhttp.open("GET", ajaxLink, true);
  xmlhttp.send();
}

var _lastChatID = 0;
var _lastChatVersion = 0;
var _chatSeenIds = {};
var _chatToastBaselineID = 0;

function InitializeChatNotifications(baselineID) {
  var parsedBaseline = parseInt(baselineID || 0, 10);
  _chatToastBaselineID = Number.isNaN(parsedBaseline) ? 0 : parsedBaseline;
}

function StartChatPoll() {
  return;
}

function ApplyChatPayload(payload) {
  if (!payload || typeof payload !== "object") return false;
  var version = parseInt(payload.version || 0, 10);
  if (Number.isNaN(version)) version = 0;
  var msgs = Array.isArray(payload.messages) ? payload.messages : [];
  for (var i = 0; i < msgs.length; ++i) {
    var m = msgs[i];
    if (!_chatSeenIds[m.id]) {
      _chatSeenIds[m.id] = true;
      var messageID = parseInt(m.id || 0, 10);
      var isNewSincePageLoad = !Number.isNaN(messageID) && messageID > _chatToastBaselineID;
      _AppendChatMessage(m, isNewSincePageLoad);
    }
    if (m.id > _lastChatID) _lastChatID = m.id;
  }
  if (version > _lastChatVersion) _lastChatVersion = version;
  // Neutral "chat disabled" state (e.g. a player was blocked). Never reveals why.
  var ci = document.getElementById("chatText");
  if (ci) {
    var sendButton = document.getElementById("chatSendBtn");
    if (payload.chatDisabled) {
      if (!ci.disabled) { ci.dataset.ph = ci.placeholder || ""; ci.placeholder = "Chat disabled"; }
      ci.disabled = true;
      if (sendButton) sendButton.disabled = true;
    } else if (ci.disabled) {
      ci.disabled = false;
      if (sendButton) sendButton.disabled = false;
      if (ci.dataset.ph !== undefined) ci.placeholder = ci.dataset.ph;
    }
  }
  // Optional host sink for the inactivity clock / kick vote (SWUSim). It rides the chat payload because
  // that piece is already parsed on BOTH poll branches (see ParseChatPayload in NextTurn.php).
  if (typeof window.TCGPresenceSink === "function"
      && Object.prototype.hasOwnProperty.call(payload, "presence")) {
    try { window.TCGPresenceSink(payload.presence); } catch (e) {}
  }
  return msgs.length > 0 || version > 0;
}

// Echoed back to the poll as lastPresenceVersion, so a vote opening or changing wakes the long poll.
// Set by the host sink; 0 when no sim uses the clock.
var _lastPresenceVersion = 0;
function ChatPresenceVersionParam() {
  return "&lastPresenceVersion=" + encodeURIComponent(_lastPresenceVersion);
}
function NotePresenceVersion(v) {
  var parsed = parseInt(v || 0, 10);
  if (!Number.isNaN(parsed) && parsed > _lastPresenceVersion) _lastPresenceVersion = parsed;
}

function _ChatPlayerLabel(msg) {
  // ANY numeric seat, not just 1|2 — Twin Suns runs four, and the old 1|2 test left seats 3/4
  // reading as "P3"/"P4" even when those players were logged in.
  // A MISSING entry means "that seat is not logged in": the host only publishes real usernames.
  var seat = String(msg.playerID == null ? "" : msg.playerID);
  var seatName = (window.SWU_SEAT_USERNAMES && /^[0-9]+$/.test(seat))
    ? window.SWU_SEAT_USERNAMES[seat] : null;
  if (!seatName) return msg.playerLabel ? msg.playerLabel : ("P" + msg.playerID);
  // A host that sets CHAT_SEAT_SUFFIX (SWUSim, at 3+ seats) gets "alice (P3)", so a multiplayer table can
  // match a name to a seat. Unset, the label is the bare username, as before.
  return window.CHAT_SEAT_SUFFIX === true ? seatName + " (P" + seat + ")" : seatName;
}

function _ChatViewerSeat() {
  var el = document.getElementById("playerID");
  var seat = el ? parseInt(el.value, 10) : NaN;
  return Number.isNaN(seat) ? 0 : seat;
}

function _ChatSeatLabel(seat) {
  return _ChatPlayerLabel({ playerID: seat, playerLabel: "P" + seat });
}

// "A" · "A and B" · "A, B and C"
function _ChatJoinNames(names) {
  if (names.length <= 1) return names.join("");
  return names.slice(0, -1).join(", ") + " and " + names[names.length - 1];
}

// Label for a readable row. Public: "Alice:". Whisper (sender/recipient): "Alice → you, Dana:".
// A chat message's send time ('ts' / legacy 'time', Unix seconds) as the VIEWER's local clock: short for
// the row ("2:32 PM" / "14:32", following their locale), full for the hover title. null when unusable.
function _ChatTimeLabel(ts) {
  var n = parseFloat(ts);
  if (!isFinite(n) || n <= 0) return null;
  var d = new Date(n * 1000);
  try {
    return { short: d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }), full: d.toLocaleString() };
  } catch (e) { return null; }
}

function _ChatMessageLabel(msg) {
  if (!Array.isArray(msg.to) || msg.to.length === 0) return _ChatPlayerLabel(msg) + ":";
  var viewer = _ChatViewerSeat();
  var names = msg.to.map(function(s) { return parseInt(s, 10) === viewer ? "you" : _ChatSeatLabel(s); });
  return _ChatPlayerLabel(msg) + " → " + names.join(", ") + ":";
}

// The only thing a non-party ever renders for a whisper. No text exists client-side to show.
function _ChatWhisperStubText(msg) {
  return _ChatPlayerLabel(msg) + " whispered something to " + _ChatJoinNames(msg.to.map(_ChatSeatLabel));
}

function _ChatHistoryIsOpen() {
  var expanded = document.getElementById("chatExpanded");
  return !!expanded && expanded.style.display === "flex";
}

function _ClearChatToasts() {
  var host = document.getElementById("chatToastHost");
  if (host) host.replaceChildren();
}

function _PositionChatToastHost(host) {
  var controls = document.getElementById("chatWidgetControls");
  if (!controls || controls.getClientRects().length === 0) return false;
  var rect = controls.getBoundingClientRect();
  var gap = 8;
  var edge = 8;
  var width = Math.min(300, Math.max(220, rect.width), window.innerWidth - edge * 2);
  host.style.width = width + "px";
  host.style.left = Math.max(edge, Math.min(rect.left, window.innerWidth - width - edge)) + "px";
  if (rect.top < window.innerHeight / 2) {
    host.style.top = (rect.bottom + gap) + "px";
    host.style.bottom = "auto";
  } else {
    host.style.top = "auto";
    host.style.bottom = (window.innerHeight - rect.top + gap) + "px";
  }
  return true;
}

function _ShowChatToast(msg) {
  if (_ChatHistoryIsOpen()) return;
  var host = document.getElementById("chatToastHost");
  if (!host || !_PositionChatToastHost(host)) return;

  var toast = document.createElement("div");
  toast.className = "chatToast";
  toast.setAttribute("role", "status");
  toast.title = "Open chat history";
  var label = document.createElement("span");
  label.className = "chatToastLabel";
  label.textContent = _ChatMessageLabel(msg);
  var body = document.createElement("span");
  body.textContent = msg.text;
  toast.appendChild(label);
  toast.appendChild(body);
  toast.addEventListener("click", function() {
    if (!_ChatHistoryIsOpen() && typeof _ToggleChat === "function") _ToggleChat();
  });
  host.appendChild(toast);

  while (host.children.length > 3) host.removeChild(host.firstElementChild);
  window.setTimeout(function() {
    if (!toast.isConnected) return;
    toast.classList.add("is-leaving");
    window.setTimeout(function() { if (toast.isConnected) toast.remove(); }, 200);
  }, 5000);
}

function _AppendChatMessage(msg, notify) {
  var div = document.createElement("div");
  div.className = "chatMsg chatMsg-p" + msg.playerID;
  // The sink is handed the ELEMENT, not the message, so the send time rides along on it. A host
  // that merges chat into a timestamped game log needs this to order the two streams; anything
  // else simply ignores the attribute. ADDITIVE -- nothing else about the element changes.
  var _cts = (msg.ts !== undefined && msg.ts !== null) ? msg.ts : msg.time;
  if (_cts !== undefined && _cts !== null && !isNaN(parseFloat(_cts))) div.setAttribute('data-ts', _cts);
  // Send time for display (owner request 2026-10-09). An ATTRIBUTE, drawn by a CSS ::before, never a
  // child element: the per-seat name colour rules match `> span:first-child`, so a leading time span
  // would steal the name's colour. Hosts that don't style [data-time] show nothing new.
  var _ctl = _ChatTimeLabel(_cts);
  if (_ctl) { div.setAttribute('data-time', _ctl.short); div.title = _ctl.full; }
  div.style.cssText = "padding:2px 4px; word-break:break-word; font-size:13px;";
  var isWhisper = Array.isArray(msg.to) && msg.to.length > 0;
  if (isWhisper && msg.redacted) {
    // Non-party: "Alice whispered something to Bob and Dana" — one span, no body, never toasts.
    div.className += " chatMsg-whisper chatMsg-whisperStub";
    var stub = document.createElement("span");
    stub.textContent = _ChatWhisperStubText(msg);
    div.appendChild(stub);
  } else {
    if (isWhisper) div.className += " chatMsg-whisper";
    var label = document.createElement("span");
    label.style.cssText = "font-weight:700; margin-right:4px;";
    // Prefer the seat's username (SWUSim) so chat reads from real names; fall back to P#/label.
    label.textContent = _ChatMessageLabel(msg);
    var body = document.createElement("span");
    body.textContent = msg.text;
    div.appendChild(label);
    div.appendChild(body);
  }

  // Optional host sink: a sim that merges chat into another surface (SWUSim renders chat inside its
  // game log, one stream instead of two tabs) takes the element and places it itself. Returning
  // anything but false means "placed" — the message is already on screen, so no toast for it.
  // Absent, or an explicit false (the sink's own surface isn't showing), falls back to #chatLog.
  if (typeof window.TCGChatMessageSink === "function"
      && window.TCGChatMessageSink(div, msg) !== false) {
    return;
  }

  var log = document.getElementById("chatLog");
  if (!log) return;
  log.appendChild(div);
  log.scrollTop = log.scrollHeight;
  if (notify && !msg.redacted && !_ChatHistoryIsOpen()) {
    _ShowChatToast(msg);
  }
}

function AddCardToHand() {
  var card = document.getElementById("manualAddCardToHand").value;
  SubmitInput(10011, "&cardID=" + card);
}

function ZoneClickHandler(zone) {
  if (window.SelectionMode && window.SelectionMode.active && window.SelectionMode.mode === 'CHOOSEZONE') {
    var allowedZoneSpecs = window.SelectionMode.allowedDecisionZones || [];
    for (var zi = 0; zi < allowedZoneSpecs.length; ++zi) {
      var spec = allowedZoneSpecs[zi];
      if (!spec || !spec.zone) continue;
      if (spec.zone !== zone) continue;

      var submittedValue = spec.submittedValue || zone;
      if (typeof window.SelectionMode.callback === 'function') {
        window.SelectionMode.callback(zone, submittedValue, window.SelectionMode.decisionIndex);
      }
      if (typeof ClearSelectionMode === 'function') {
        ClearSelectionMode();
      }
      return;
    }
  }

  var zoneData = GetZoneData(zone);
  switch(zoneData.DisplayMode) {
    case "All":
      break;
    case "Tile":
      break;
    case "Panel":
      break;
    case "Pane":
      break;
    case "Value":
      break;
    case "Radio":
      break;
    case "Calculate":
      break;
    default:
      //TogglePopup(zone);
      break;
  }
}

function FormInputValue(id) {
  var input = document.getElementById(id);
  return input ? input.value : "";
}

function AppendSubmitInputParams(url, params) {
  if (!params) return url;
  params = String(params);
  if (params === "") return url;
  if (params.charAt(0) === "&") return url + params;
  if (params.charAt(0) === "?") return url + "&" + params.substring(1);
  return url + "&" + params;
}

function SubmitEngineInput(mode, params, options) {
  options = options || {};
  if (!options.allowSpectator && IsSpectatorClient()) {
    return Promise.resolve({ success: false, message: "Spectators are view-only." });
  }

  mode = ModeAliasLookup(mode);
  var playerID = options.playerID != null ? String(options.playerID) : FormInputValue("playerID");
  var authKey = options.authKey != null ? String(options.authKey) : FormInputValue("authKey");
  var folderPath = options.folderPath != null ? String(options.folderPath) : FormInputValue("folderPath");
  var gameName = options.gameName != null ? String(options.gameName) : FormInputValue("gameName");

  var ajaxLink = "ProcessInput.php?gameName=" + encodeURIComponent(gameName);
  ajaxLink += "&playerID=" + encodeURIComponent(playerID);
  ajaxLink += "&authKey=" + encodeURIComponent(authKey);
  ajaxLink += "&folderPath=" + encodeURIComponent(folderPath);
  ajaxLink += "&mode=" + encodeURIComponent(mode);
  if (options.responseFormat) ajaxLink += "&responseFormat=" + encodeURIComponent(options.responseFormat);
  if (options.versionName) ajaxLink += "&versionName=" + encodeURIComponent(options.versionName);
  ajaxLink = AppendSubmitInputParams(ajaxLink, params);

  return new Promise(function(resolve, reject) {
    var xmlhttp = new XMLHttpRequest();
    xmlhttp.onreadystatechange = function () {
      if (this.readyState != 4) return;
      if (this.status < 200 || this.status >= 300) {
        reject(new Error("Input request failed with status " + this.status + "."));
        return;
      }

      if (options.fullRefresh) {
        location.reload();
        resolve("");
        return;
      }

      var responseText = this.responseText || "";
      if (options.afterSubmitReload === true && typeof window.QueueGameUpdate === "function") {
        window.QueueGameUpdate();
      }

      if (options.responseFormat === "json") {
        try {
          resolve(JSON.parse(responseText));
        } catch (e) {
          var preview = responseText.trim().substring(0, 80);
          reject(new Error("Input request returned invalid JSON" + (preview ? ": " + preview : ".")));
        }
      } else {
        resolve(responseText);
      }
    };
    xmlhttp.open("GET", ajaxLink, true);
    xmlhttp.send();
  });
}

// Surface a refused engine action to the player.
//
// ⚠ A REFUSAL RESOLVES, IT DOES NOT REJECT. ProcessInput answers one with HTTP 200 and the reason as the
// response BODY (ProcessInputReply's non-JSON branch just echoes $message), so SubmitInput's .catch never
// sees it — and SubmitInput discarded the resolved value entirely. Every refusal was therefore invisible:
// the board simply did not change and the player was told nothing.
//
// That is what produced a live bug report. On a hosted game the seat auth keys live ONLY in APCu
// (SimGameReadAuthKeys has no disk fallback, and SimGameRequiresManagedAuth('SWUSim') is true), so after
// an APCu eviction or an httpd restart every action is answered "Invalid auth key" — and the player sees
// absolutely nothing. Reported 2026-09-25 as "clicking Ability did nothing".
//
// What counts as a refusal: a SUCCESSFUL action's body is '' (EngineActionRunner's default) or 'OK'.
// Every other string on this channel is a reason the action did not happen — "Nothing to undo.",
// "Spectators are view-only.", "Invalid selection." — all of which were equally silent before.
function ShowEngineRefusal(result) {
  var msg = '';
  if (typeof result === 'string') msg = result.trim();
  else if (result && typeof result === 'object' && result.success === false) msg = String(result.message || '').trim();
  if (msg === '' || msg === 'OK') return;
  // Auth is the one refusal the player can actually act on, and reloading genuinely fixes it (the page
  // re-authenticates from the lastAuthKey cookie), so say so rather than leaving them stuck.
  if (/auth key/i.test(msg)) msg += ' — reload the page to reconnect.';
  if (typeof showFlashMessage === 'function') showFlashMessage(msg, 6000);
  else if (window.console && console.error) console.error(msg);
}

function SubmitInput(mode, params, fullRefresh = false) {
  // A submitted answer ends the current prompt immediately. Reset the delayed
  // undo affordance here so a following identical prompt gets its own delay.
  if (String(mode).toUpperCase() === 'DECISION'
      && typeof ResetDelayedDecisionUndoAffordance === 'function') {
    ResetDelayedDecisionUndoAffordance();
  }
  SubmitEngineInput(mode, params, { fullRefresh: fullRefresh }).then(function(result) {
    ShowEngineRefusal(result);
    if (!fullRefresh && typeof window.QueueGameUpdate === "function") window.QueueGameUpdate();
    if(_openPopup != null) RefreshPopupContent(_openPopup);
  }).catch(function(error) {
    if (window.console && console.error) console.error(error);
    // A transport failure was silent too — same dead end from the player's side.
    if (typeof showFlashMessage === 'function') showFlashMessage('That action could not be sent. Check your connection and try again.', 6000);
  });
}

function SetBotControllerState(state) {
  if (!state || typeof state !== "object") return;

  var players = Array.isArray(state.players) ? state.players.map(function(player) {
    return parseInt(player, 10);
  }).filter(function(player, index, allPlayers) {
    return player >= 1 && player <= 4 && allPlayers.indexOf(player) === index;
  }) : [];
  var pendingPlayer = parseInt(state.pendingPlayer || 0, 10);
  if (players.indexOf(pendingPlayer) === -1) pendingPlayer = 0;
  var stepDelayMs = parseInt(state.stepDelayMs || 0, 10);
  if (Number.isNaN(stepDelayMs) || stepDelayMs < 0) stepDelayMs = 0;

  window.BotController = {
    enabled: state.enabled === true && players.length > 0,
    mode: typeof state.mode === "string" ? state.mode : "",
    folderPath: typeof state.folderPath === "string" ? state.folderPath : "",
    players: players,
    pendingPlayer: pendingPlayer,
    stepDelayMs: Math.min(10000, stepDelayMs)
  };

  if (!window.BotController.enabled || pendingPlayer === 0) {
    window.__botControllerRetryCount = 0;
    window.__botControllerRetryRequested = false;
    window.__botControllerRunRequested = false;
    if (window.__botControllerRetryTimer) {
      window.clearTimeout(window.__botControllerRetryTimer);
      window.__botControllerRetryTimer = null;
    }
    if (window.__botControllerPaceTimer) {
      window.clearTimeout(window.__botControllerPaceTimer);
      window.__botControllerPaceTimer = null;
    }
  }
}

function ScheduleBotControllerRetry() {
  if (window.__botControllerRetryTimer) return;
  var controller = window.BotController || {};
  if (!controller.enabled || !controller.pendingPlayer) return;
  if (window.__botControllerStepInFlight) {
    window.__botControllerRetryRequested = true;
    return;
  }

  var retryCount = parseInt(window.__botControllerRetryCount || 0, 10);
  if (Number.isNaN(retryCount) || retryCount < 0) retryCount = 0;
  var delay = Math.min(5000, 250 * Math.pow(2, Math.min(retryCount, 5)));
  window.__botControllerRetryCount = retryCount + 1;
  window.__botControllerRetryTimer = window.setTimeout(function() {
    window.__botControllerRetryTimer = null;
    MaybeRunBotControllerStep();
  }, delay);
}

function MaybeRunBotControllerStep() {
  if (typeof window === "undefined") return;
  var controller = window.BotController || {};
  if (!controller.enabled) return;
  if (window.__botControllerRetryTimer) return;
  if (IsSpectatorClient()) return;

  var botPlayers = Array.isArray(controller.players) ? controller.players.map(function(player) {
    return parseInt(player, 10);
  }).filter(function(player) {
    return player >= 1 && player <= 4;
  }) : [];
  if (botPlayers.length === 0) return;

  var pendingPlayer = parseInt(controller.pendingPlayer || 0, 10);
  if (botPlayers.indexOf(pendingPlayer) === -1) return;
  if (window.__botControllerStepInFlight) {
    window.__botControllerRunRequested = true;
    return;
  }

  // Pacing (stepDelayMs from the server, Core/BotController.php): wait once per rendered update so the human
  // sees each bot move before the next one. Retries of the same update are not paced again — they have
  // their own backoff. A render arriving while the pace timer runs is absorbed by it.
  var stepDelayMs = parseInt(controller.stepDelayMs || 0, 10);
  var renderedUpdate = (typeof _lastUpdate === "number") ? _lastUpdate : 0;
  if (stepDelayMs > 0 && window.__botControllerPacedUpdate !== renderedUpdate) {
    if (window.__botControllerPaceTimer) return;
    window.__botControllerPaceTimer = window.setTimeout(function() {
      window.__botControllerPaceTimer = null;
      window.__botControllerPacedUpdate = (typeof _lastUpdate === "number") ? _lastUpdate : 0;
      MaybeRunBotControllerStep();
    }, stepDelayMs);
    return;
  }

  var folderPath = controller.folderPath || (typeof window.rootPath === "string" ? window.rootPath.replace(/^(\.\/|\/)/, "").replace(/\/.*$/, "") : "");
  if (folderPath === "") {
    if (window.console && console.warn) console.warn("Bot controller folder path is not available.");
    return;
  }

  window.__botControllerStepInFlight = true;
  window.__botControllerRunRequested = false;
  // Every human browser steps the bot. Sending the update this browser rendered lets the server refuse
  // a step another browser already took (the reply is flagged botStepStale). See Core/GameWriteLock.php.
  var stepParams = (typeof _lastUpdate === "number" && _lastUpdate > 0) ? "lastUpdate=" + _lastUpdate : "";
  SubmitEngineInput(10017, stepParams, {
    folderPath: folderPath,
    responseFormat: "json"
  }).then(function(response) {
    if (!response || response.success !== true) {
      if (response && response.botController) SetBotControllerState(response.botController);
      var message = response && response.message ? response.message : "Bot controller step failed.";
      if (window.console && console.warn) console.warn(message);
      if (!response || response.botStepRetryable !== false) ScheduleBotControllerRetry();
      return;
    }
    if (response.botStepApplied === true) {
      window.__botControllerRetryCount = 0;
      if (typeof window.QueueGameUpdate === "function") window.QueueGameUpdate();
    } else if (response.botStepStale === true && typeof window.QueueGameUpdate === "function") {
      // The game moved on under this browser. Fetch it; that render asks again with the current
      // token. No backoff: a stale step says nothing is wrong, only that this view is behind.
      if (response.botController) SetBotControllerState(response.botController);
      window.QueueGameUpdate();
    } else {
      if (response.botController) SetBotControllerState(response.botController);
      if ((window.BotController || {}).pendingPlayer) ScheduleBotControllerRetry();
    }
  }).catch(function(error) {
    if (window.console && console.error) console.error(error);
    ScheduleBotControllerRetry();
  }).finally(function() {
    window.__botControllerStepInFlight = false;
    if (window.__botControllerRetryRequested) {
      window.__botControllerRetryRequested = false;
      ScheduleBotControllerRetry();
    } else if (window.__botControllerRunRequested) {
      window.__botControllerRunRequested = false;
      MaybeRunBotControllerStep();
    }
  });
}

function ModeAliasLookup(mode) {
  switch(mode) {
    case 'DECISION':
      return 100;
    default:
      return mode;
  }
}

function RefreshPopupContent(name) {
  var id = name + "Popup";
  fetchPopupContent(name, function(responseText) {
    var popup = createPopupHTML(name, responseText);
    document.getElementById("popupContainer").innerHTML = popup;
  });
}

function ClosePopup() {
  if (_openPopup != null) {
    document.getElementById(_openPopup + "Popup").style.display = "none";
    _openPopup = null;
  }
}

function ZonePopupStyle() {
  return [
    "overflow: auto",
    "-webkit-overflow-scrolling: touch",
    "background-color: rgba(0, 0, 0, 0.6)",
    "backdrop-filter: blur(20px)",
    "-webkit-backdrop-filter: blur(20px)",
    "border-radius: 10px",
    "padding: 10px",
    "font-weight: 500",
    "scrollbar-color: #888888 rgba(0, 0, 0, 0)",
    "scrollbar-width: thin",
    "z-index: 5000",
    "position: fixed",
    "top: 50%",
    "left: 50%",
    "transform: translate(-50%, -50%)",
    "width: min(760px, calc(100vw - 24px))",
    "max-width: calc(100vw - 24px)",
    "height: min(420px, calc(100vh - 88px))",
    "height: min(56dvh, 420px, calc(100dvh - 88px))",
    "max-height: calc(100vh - 88px)",
    "max-height: calc(100dvh - 88px)",
    "box-sizing: border-box",
    "display: block"
  ].join("; ");
}

function ZonePopupContentStyle() {
  return [
    "#popupContainer .tcg-zone-popup-cards > span {",
    "  width: 100% !important;",
    "  height: auto !important;",
    "  min-width: 0 !important;",
    "  min-height: 0 !important;",
    "  max-width: 100% !important;",
    "  max-height: none !important;",
    "  display: grid !important;",
    "  grid-template-columns: repeat(auto-fit, minmax(74px, 96px)) !important;",
    "  justify-content: center !important;",
    "  align-items: start !important;",
    "  gap: 10px 8px !important;",
    "  overflow: visible !important;",
    "}",
    "#popupContainer .tcg-zone-popup-cards > span > span[id] {",
    "  width: 96px !important;",
    "  max-width: 100% !important;",
    "  height: auto !important;",
    "  margin: 0 !important;",
    "  display: flex !important;",
    "  justify-content: center !important;",
    "}",
    "#popupContainer .tcg-zone-popup-cards img:not(.counter-image-icon) {",
    "  height: 96px !important;",
    "  width: 96px !important;",
    "  max-width: 100% !important;",
    "  object-fit: contain !important;",
    "}",
    "@media (max-width: 430px) {",
    "  #popupContainer .tcg-zone-popup-cards > span {",
    "    grid-template-columns: repeat(auto-fit, minmax(68px, 86px)) !important;",
    "    gap: 9px 7px !important;",
    "  }",
    "  #popupContainer .tcg-zone-popup-cards > span > span[id] {",
    "    width: 86px !important;",
    "  }",
    "  #popupContainer .tcg-zone-popup-cards img:not(.counter-image-icon) {",
    "    height: 86px !important;",
    "    width: 86px !important;",
    "  }",
    "}"
  ].join("\n");
}

function ShowZonePopup(cardId) {
  // Extract zone name from card ID (format: "zoneName-index")
  // Handle cases where there's no "-" or the format is different
  var parts = cardId.split("-");
  var zoneName = parts.length > 1 ? parts[0] : cardId;
  if (zoneName) {
    var zoneData = GetZoneData(zoneName);
    if (zoneData) {
      var isOpponentZone = zoneName.indexOf("their") === 0;
      var visibility = zoneData.Visibility || "Public";
      var displayMode = zoneData.DisplayMode || "";
      var hiddenFromViewer =
        visibility === "Private" ||
        (visibility === "Self" && isOpponentZone);
      if (displayMode === "Single" && hiddenFromViewer) return;
    }
    // A sim whose board can show a seat other than the server's `my`/`their` (SWUSim Twin Suns matchups)
    // renames the zone to the one it is actually showing. Undefined everywhere else → no change.
    if (typeof window.SimRemapPopupZone === "function") zoneName = window.SimRemapPopupZone(zoneName) || zoneName;
    TogglePopup(zoneName);
  }
}

function TogglePopup(name) {
  var id = name + "Popup";
  var existing = document.getElementById(id);
  if (existing && existing.style.display !== "none") {
    existing.style.display = "none";
    _openPopup = null;
  } else {
    fetchPopupContent(name, function(responseText) {
      var popup = createPopupHTML(name, responseText);
      document.getElementById("popupContainer").innerHTML = popup;
      _openPopup = name;
    });
  }
}

function fetchPopupContent(name, callback) {
  var xmlhttp = new XMLHttpRequest();
  xmlhttp.onreadystatechange = function () {
    if (this.readyState == 4 && this.status == 200) {
      callback(this.responseText);
    }
  };
  var ajaxLink =
    "./GetPopupContent.php?gameName=" +
    document.getElementById("gameName").value;
  ajaxLink += "&playerID=" + document.getElementById("playerID").value;
  ajaxLink += "&authKey=" + document.getElementById("authKey").value;
  ajaxLink += "&folderPath=" + document.getElementById("folderPath").value;
  var viewerPerspective = document.getElementById("viewerPerspective");
  if (viewerPerspective) ajaxLink += "&viewerPerspective=" + encodeURIComponent(viewerPerspective.value);
  ajaxLink += "&popupType=" + name;
  xmlhttp.open("GET", ajaxLink, true);
  xmlhttp.send();
}

function createPopupHTML(name, responseText, options) {
  options = options || {};
  var id = name + "Popup";
  var folderPath = document.getElementById("folderPath").value;
  var popup = "<div id='" + id + "' class='tcg-zone-popup' style='" + ZonePopupStyle() + "'>";
  popup += "<style>" + ZonePopupContentStyle() + "</style>";
  popup += "<div style='display: flex; justify-content: center; align-items: center; padding-bottom: 10px; position: sticky; top: -10px; z-index: 1; background: rgba(0, 0, 0, 0.64); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px);'>";
  popup += "<h2 style='text-align: center; color: white; margin: 0;'>" + (options.titleHTML || name.split(/(?=[A-Z])/).join(" ").replace(/^./, str => str.toUpperCase())) + "</h2>";
  popup += "<button style='background-color: transparent; border: none; color: white; font-size: 24px; cursor: pointer; position: absolute; right: 10px;' onclick='ClosePopup()'>&times;</button>";
  popup += "</div>";
  var responseArr = responseText.split("</>");
  var macros = responseArr[0] == "" ? [] : responseArr[0].split(",");
  var cards = responseArr[1];
  popup += "<div class='tcg-zone-popup-cards'>";
  // SWU card art is ONE shared corpus at AppCore/SWU/Images/{concat,WebpImages}, deliberately NOT under
  // an app root — window.assetImageFolder (emitted by NextTurnRender.php) is that concat path, and Card()'s
  // isSharedSWUArt guard keeps it absolute and skips the reflection rewrite.
  // Hand-building "./" + folderPath + "/concat" instead yields ./SWUSim/concat/<id>.webp, the per-app tree
  // the shared-corpus migration deleted. That was bug #971 ("card image in discard not showing either"):
  // on a checkout without the legacy tree EVERY card in this popup 404s, and on an environment that still
  // has it only PREVIEW cards do — their art is mock_-prefixed and was only ever synced into the shared
  // corpus. Same root cause as #970's base-Fortify badge, a different call site.
  // Non-SWU roots (GrandArchive, Gudnak, FaB) have no shared corpus and keep the per-app folder.
  // Guarded by SWUSim/DevTools/tests/zone_popup_art_path_test.php.
  var popupArtFolder = (typeof window !== 'undefined' && window.assetImageFolder)
    ? String(window.assetImageFolder)
    : ("./" + folderPath + "/concat");
  popup += typeof options.contentHTML === 'string' ? options.contentHTML : PopulateZone(name, cards, 96, popupArtFolder, 1, "All");
  popup += "</div>";
  macros.forEach(function(macro) {
    popup += "<button style='margin: 5px; padding: 5px 10px; background-color: #444; color: white; border: none; border-radius: 5px; cursor: pointer;' onclick='SubmitInput(10000, \"&buttonInput=" + macro + "&inputText=" + name + "\")'>" + macro + "</button>";
  });
  popup += "</div>";
  return popup;
}
