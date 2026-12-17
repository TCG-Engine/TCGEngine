<?php
// GameLayoutMobile.php — SWUSim phone layout: a single vertical scroll of the
// board, opponent at the top → me at the bottom. Routed to from GameLayout.php
// for phone user-agents (or ?swuLayout=mobile).
//
// Reuses the SAME engine slot IDs as the desktop layout, so GameLayoutShared.php
// (initiative reparenting, resource counts, log/chat, animations) drives it with
// zero changes. Only the markup order and CSS differ.
//
// Stack order:
//   [Init · Their Resources · Their Deck/Discard]   ← their control band
//   [Their Hand] [Their Space] [Their Ground]
//   [Their Leader · Their Base]
//   [My Leader · My Base]
//   [My Ground] [My Space] [My Hand]
//   [Init · My Resources · My Deck/Discard · Pass]  ← my control band
?>
<style>
    #swuMobileRoot {
        /* design tokens (desktop :root isn't loaded on this layout) */
        --swu-gold:       var(--accent-gold, #c8971e);   /* theme-driven (design-system token) */
        --swu-border:     rgba(255,255,255,0.10);
        --swu-border-hi:  rgba(255,255,255,0.22);
        --swu-font-ui:    "Aptos","Segoe UI Variable","Trebuchet MS",sans-serif;
        --swu-font-label: "Bahnschrift","Aptos Display","Franklin Gothic Medium",sans-serif;
        --swu-m-gap:      8px;
        --swu-m-arena-h:  200px;   /* visible height per arena; scrolls beyond. Trimmed from 252 —
                                      the seat rows above need the room and 2 card rows still fit. */
        /* Leader/base cap in the centre row. ⚠ PRE-TRANSFORM: these images carry transform:scale(1.1),
           so the rendered height is (value + 2px border) * 1.1. 85.5 is the leader's own natural
           height, so capping BOTH at it renders both at ~96px — capping at 96 instead rendered the
           base at 108 and left it visibly taller than the leaders it sits beside. */
        --swu-m-center-h:  85.5px;

        position: fixed; inset: 0; z-index: 20;
        overflow-y: auto; overflow-x: hidden;
        -webkit-overflow-scrolling: touch;
        display: flex; flex-direction: column;
        /* Board art (mobile variant) under a darkening overlay so UI stays legible.
           Follows the <base>.webp / <base>-mobile.webp convention — see SWUBoardBackground(). */
        background:
            linear-gradient(180deg, rgba(6,10,16,0.62), rgba(6,10,16,0.82)),
            var(--swu-cos-board, url('<?= SWUBoardBackground(true) ?>')) center center / cover no-repeat;
        color: rgba(255,255,255,0.92);
        font-family: var(--swu-font-ui);
    }

    /* ── Section wrapper + label ─────────────────────────────────────────────── */
    .swu-m-section { padding: 4px 6px; border-bottom: 1px solid rgba(255,255,255,0.05); }
    .swu-m-section.is-mine   { background: rgba(var(--turn-mine-rgb),0.06); }
    .swu-m-section.is-theirs { background: rgba(var(--turn-theirs-rgb),0.05); }
    /* Hand/arena labels removed to reclaim vertical space (zones are self-evident). */
    .swu-m-label { display: none; }

    /* ── Horizontal-scroll card rows (arenas + hands) ────────────────────────── */
    .swu-m-scroll {
        display: flex; align-items: center; gap: 4px;
        overflow-x: auto; overflow-y: hidden;
        min-height: 132px; padding: 2px;
        scrollbar-width: thin; scrollbar-color: var(--glow) transparent;
    }
    /* ⚠ SCALES WITH THE BOARD, not fixed px — same fixed-px-on-a-variable-container bug fixed
       elsewhere this session (sliver / orb / corner tokens / arena bracket). Mobile cardSize is a
       function of viewport WIDTH (~(width-52)/7, see CalculateCardSizeByWidth in NextTurn.php), so a
       flat 104px/74px was tuned generously against some reference width and left a huge dead band
       around every hand card at other widths (reported 2026-09-03: at cardSize 48 a 52px-tall hand
       card sat centered in a 108px box — 28px of empty space above AND below it, every board, every
       time — the "wasted space in the hand zone").
       card box height = cardSize + ~4px image border (mine) / +2px (their face-down concat crop) —
       measured, not assumed. The added constant is breathing room only (a hand card has no hover-lift
       reserve on mobile, unlike desktop), not a floor to protect any pre-existing reference size: this
       value was ALWAYS oversized, so unlike the other HD-scaling fixes there is no "don't shrink below
       today" floor here — shrinking IS the fix. */
    #theirHandSlot.swu-m-scroll { min-height: calc(var(--swu-cardsize, 80px) + 8px); }
    /* My hand sits in the sticky footer; keep it compact too. */
    #myHandSlot.swu-m-scroll { min-height: calc(var(--swu-cardsize, 80px) + 12px); }
    .swu-m-scroll::-webkit-scrollbar { height: 6px; width: 6px; }
    .swu-m-scroll::-webkit-scrollbar-thumb { background: var(--glow); border-radius: 99px; }
    /* Arenas: cards fill left→right, then wrap to the next line (row-major). The slot
       is a fixed ~2-row height and scrolls VERTICALLY for any overflow (not sideways). */
    #theirSpaceArenaSlot, #mySpaceArenaSlot,
    #theirGroundArenaSlot, #myGroundArenaSlot {
        display: block;                    /* override .swu-m-scroll flex */
        height: var(--swu-m-arena-h); min-height: 0;
        overflow-x: hidden; overflow-y: auto;
    }
    #swuMobileRoot #theirSpaceArena, #swuMobileRoot #mySpaceArena,
    #swuMobileRoot #theirGroundArena, #swuMobileRoot #myGroundArena {
        display: flex !important; flex-wrap: wrap !important;
        justify-content: safe center !important;
        align-content: flex-start !important; align-items: flex-start !important;
        gap: 20px; width: 100%;   /* 2× the desktop arena gap (10px) */
    }
    /* Hands stay a single horizontally-scrolling row. */
    #swuMobileRoot #myHand, #swuMobileRoot #theirHand {
        display: flex !important; flex-wrap: nowrap !important;
        justify-content: safe center !important; align-items: center !important;
        gap: 4px; height: 100%; min-width: 100%;
    }
    /* The engine wraps hand cards in a shrink-to-fit #myHandWrapper (NextTurnRender.php),
       which is a flex child pinned to the slot's left edge — so centering #myHand alone
       isn't enough. Center the wrapper at the SLOT level; `safe` falls back to start when
       the hand overflows so horizontal scroll still reaches the leading cards. */
    #swuMobileRoot #myHandSlot, #swuMobileRoot #theirHandSlot { justify-content: safe center; }
    /* Hide the empty-zone placeholder text label the engine injects (zone name, e.g.
       "Hand"/"Discard"/"SpaceArena"). :not(:has(img)) keeps it text-only so a real
       card pile (deck card back, single discard card) is never hidden. */
    #swuMobileRoot [id$="Arena"]   > span:only-child:not([id]):not(:has(img)),
    #swuMobileRoot [id$="Hand"]    > span:only-child:not([id]):not(:has(img)),
    #swuMobileRoot [id$="Discard"] > span:only-child:not([id]):not(:has(img)),
    #swuMobileRoot [id$="Purged"]  > span:only-child:not([id]):not(:has(img)),
    #swuMobileRoot [id$="Deck"]    > span:only-child:not([id]):not(:has(img)) { display: none; }

    /* On-card badges/icons shrunk to ~70% on mobile (power/HP/damage/keywords + shield
       orb). Uses `zoom` rather than `transform: scale()`: CounterRendering injects an
       INLINE transform: translate(...) on any badge with an OffsetX/OffsetY (Power & HP
       both do — see CounterRules) and on the centered Damage badge, and an inline
       transform beats a stylesheet one — so scale() was silently ignored. `zoom` is a
       separate property, so it composes with the inline translate instead of fighting it. */
    #swuMobileRoot [data-counter-field] { zoom: 0.64; }
    /* Power/HP get a LARGER share than the rest of the counters on mobile. They are the two numbers a
       player reads constantly, and on a ~52px card the shared 0.64 left them at 14px — legible but
       cramped (reported 2026-09-03). 0.75 puts them back to ~16.5px, which is where they sat before
       their desktop Size= was reduced 26 -> 22, while Damage and the keyword icons stay at 0.64 (both
       confirmed good at that size). Keep this as a RATIO on the mobile zoom rather than a bigger
       schema Size=, so desktop — signed off at 22 — is untouched. */
    #swuMobileRoot [data-counter-field="CurrentPower"],
    #swuMobileRoot [data-counter-field="CurrentHP"] { zoom: 0.75; }
    /* The BASE damage total is the single most-read number on the board (it is the win condition), and
       at the shared 0.64 it sat at ~31px on mobile — legible but undersized for what it is (reported
       2026-09-03). 0.78 puts it at ~37px. Scoped to the base slots so UNIT damage, confirmed good at
       0.64, is untouched — both share the counter field name "Damage", so the slot is what separates
       them. Kept as a mobile zoom rather than a bigger schema Size=, which would also move desktop. */
    #swuMobileRoot #myBaseSlot    [data-counter-field="Damage"],
    #swuMobileRoot #theirBaseSlot [data-counter-field="Damage"],
    #swuMobileRoot #swuTableRight [id$="BaseSlot"] [data-counter-field="Damage"] { zoom: 0.78; }   /* the table's 2nd column: p{n}BaseSlot */
    #swuMobileRoot img.counter-image-icon[title="Shield"] { zoom: 0.64; }

    /* ── Side-by-side arena row (Space | Ground) ─────────────────────────────── */
    .swu-m-arena-row {
        position: relative;
        display: flex; gap: 6px; padding: 5px 30px;
        border-bottom: 1px solid rgba(255,255,255,0.05);
        /* Playmat (mobile): ApplyCosmeticPlaymats() sets the per-side mat image on
           this element; `cover` + top-anchor shows the top slice — matching the
           top-anchored desktop mats and the profile preview. */
        background-position: center top; background-size: cover; background-repeat: no-repeat;
    }
    /* Faint side tint — the base look when no playmat is set. */
    .swu-m-arena-row.is-mine   { background-color: rgba(var(--turn-mine-rgb),0.06); }
    .swu-m-arena-row.is-theirs { background-color: rgba(var(--turn-theirs-rgb),0.05); }
    /* Twin Suns home "replace" mode (mobile) — hide the opponent's stacked sections; the preview windows
       (a fixed top band) stand in for the opponent board. Only on the home view (body.swu-home). */
    body.swu-home .swu-m-band.is-theirs,
    body.swu-home .swu-m-section.is-theirs,
    body.swu-home .swu-m-arena-row.is-theirs,
    body.swu-home .swu-m-centers.is-theirs,
    body.swu-home .swu-m-center.is-theirs { display: none !important; }
    /* Twin Suns mobile: opponents are stacked SUMMARY ROWS, not side-by-side tiles. Three tiles across
       ~430px gave ~130px each — overlapping and unreadable — and the 42vh band reserved ~390px of a
       ~930px screen. Rows cost ~170px, so the player's own board gains ~220px, which is the real win.
       Height is CONTENT driven now; the cap only guards a future format seating more players. */
    body.swu-home #swuHomeStrips {
        position: fixed; top: 4px; left: 0; right: 0; z-index: 39;
        /* ⚠ flex-start explicitly: the SHARED .swu-home-strips sets justify-content:center, which on a
           COLUMN axis centres the rows vertically and left ~100px of dead space above them. */
        display: flex; flex-direction: column; justify-content: flex-start; gap: 4px;
        height: auto; max-height: 52vh; overflow-y: auto; padding: 4px 6px; box-sizing: border-box;
    }
    /* ⚠ The rows own the TOP HALF and the player's own board the BOTTOM HALF, mirroring desktop.
       Previously the strips were a fixed overlay floating ON the board — inherited from the old 42vh
       band — so opaque rows sat on top of your own leaders. */
    /* ⚠ Padded by the rows' MEASURED height (swuRenderHomeStrips writes --swu-m-rows-h), not a fixed
       50vh. A fixed fraction left whatever the rows did not use as dead space between them and the
       board — ~157px with three 84px rows — and pushed the board low enough to need scrolling. */
    body.swu-home #swuMobileRoot { padding-top: var(--swu-m-rows-h, 300px); }
    /* ⚠ pointer-events:auto is REQUIRED, not decorative. The shared .swu-home-strips container is
       `pointer-events: none` so the fixed band does not swallow clicks meant for the board beneath it,
       and DESKTOP re-enables them on .swu-home-strip. The mobile row is a different element and was
       never given the same treatment, so every control inside it was click-dead — the Zoom button did
       nothing (reported), and so did the Discard chip. Anything interactive added to this row inherits
       the container's `none` unless this line keeps standing. */
    .swu-seat-row {
        pointer-events: auto;
        display: flex; flex-direction: column; justify-content: center; gap: 5px;
        width: 100%; box-sizing: border-box; min-height: 84px; padding: 8px; border-radius: 8px;
        background: var(--swu-surface, rgba(10,20,30,0.85));
        border: 1px solid var(--swu-border, #2a3a4a);
        font: 700 11px/1.2 var(--swu-font-label, sans-serif); color: var(--text, #dde);
    }
    .swu-sr-seat  { font-weight: 800; color: #eef; min-width: 22px; flex: 0 0 auto; }
    /* LANDSCAPE, ~628:450 — leaders AND bases are both landscape cards, and both are drawn from
       WebpImages (the whole card). The height DERIVES from the width so background-size:cover has
       nothing to crop; it was a flat 31px (ratio 1.419) and shaved the card's edges. Keep the ratio
       if you retune the width. Owner, 2026-09-26: "use the whole base image instead of a crop." */
    .swu-sr-lead,
    .swu-sr-base  { --swu-sr-card-w: 44px;
                    width: var(--swu-sr-card-w); height: calc(var(--swu-sr-card-w) * 0.717);
                    border-radius: 3px; flex: 0 0 auto; position: relative;
                    background-size: cover; background-position: center; border: 1px solid #10151f; }
    .swu-sr-base  { display: flex; align-items: center; justify-content: center; }
    .swu-sr-stat  { display: inline-flex; align-items: baseline; gap: 3px; padding: 2px 5px; flex: 0 0 auto;
                    border-radius: 4px; background: rgba(255,255,255,0.05);
                    border: 1px solid rgba(255,255,255,0.07); }
    .swu-sr-lbl   { font-size: 8px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; opacity: .5; }
    /* Legal-target cue. Blurred glow, never a zero-blur ring — the board's .has-action idiom. */
    .swu-seat-row.is-target-source {
        border-color: rgba(46,204,113,0.9);
        box-shadow: 0 0 14px 3px rgba(46,204,113,0.70), 0 0 4px 1px rgba(46,204,113,0.40);
    }
    .swu-seat-row.is-target-dimmed { opacity: 0.45; }
    .swu-sr-count { min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9px;
        display: inline-flex; align-items: center; justify-content: center;
        background: #2ecc71; color: #06210f; font: 700 11px/1 var(--swu-font-label, sans-serif); }
    .swu-sr-a, .swu-sr-b { display: flex; align-items: center; gap: 6px; width: 100%; }
    .swu-sr-b { gap: 5px; }
    .swu-sr-pills { display: inline-flex; align-items: center; gap: 4px; margin-left: auto; flex: 0 0 auto; }
    /* Ground/Space, stacked, pinned to the left of the Zoom button on row A. Two short chips in a
       column are the same height as the leader/base thumbnails beside them, so they cost the row NO
       extra height — laid out side by side they would have pushed the zoom button off a narrow phone.
       ⚠ margin-left is NOT set here, and this group sits BEFORE .swu-sr-pills in the DOM. The pills
       span carries `margin-left:auto`, so it is what pushes itself and the zoom button to the right
       edge; these chips stay left of that margin and so cluster with the base's fortify/arrest
       bubbles. Adding an auto margin here, or moving this after the pills, flings them back to the
       right edge against the zoom button. */
    .swu-sr-arenas { display: inline-flex; flex-direction: column; gap: 2px; flex: 0 0 auto; }
    .swu-sr-arenas .swu-sr-stat { padding: 1px 5px; }
    .swu-sr-zoom  { flex: 0 0 auto; width: 28px; height: 28px; border-radius: 6px; cursor: pointer; padding: 0;
                    background: var(--swu-surface, rgba(10,20,30,0.9));
                    border: 1px solid var(--swu-border, #2a3a4a); color: var(--accent-strong, #f0c040); }
    /* ⚠ The row's pips are small — keep their overlays proportional. A desktop regression once scaled
       this same icon to 75x75 on an 84px card, covering it entirely. */
    body.swu-home .swu-sr-base .swu-mb-cardicon,
    body.swu-home .swu-sr-lead .swu-mb-cardicon { width: 11px; height: 11px; }
    body.swu-home .swu-sr-base .swu-mb-dmgcounter { width: 19px; height: 19px; font-size: 11px; }
    /* Printed-HP pip on the phone's 46px base: the desktop HP badge scaled down (squarer than its 3:4 art, as on desktop), top-left, overhanging
       the top edge like desktop (the row's 13px top padding holds it). */
    body.swu-home .swu-sr-base .swu-mb-basehp { left: 1px; top: -5px; width: 12px; height: 13px; font-size: 8.5px; }
    /* Phone row bar: badge is 12px at 1px → starts at 13px; 2px tall (spec 2026-10-08). */
    body.swu-home .swu-sr-base .swu-hb--thin { left: 13px; height: 2px; --hb-cut: 1px; }
    body.swu-home .swu-seat-row .swu-mb-fx { width: 16px; height: 40px; margin-left: 2px; }
    body.swu-home .swu-seat-row .swu-mb-fxrow,
    body.swu-home .swu-seat-row .swu-mb-fxchip { height: 12px; border-radius: 6px; font-size: 9px; }
    /* The blue HUD darkening overlay lives on each arena BOX (.swu-m-arena-col ::after)
       so it's clipped to the cyan-bracketed boundary rather than the whole row. */
    /* Light-blue tech-HUD frame per arena — faint full border + glow plus bright
       cyan L-brackets at the corners (matches desktop .swu-arena-bg). Lives on the
       non-scrolling col wrapper so the brackets stay put while the slot scrolls. */
    .swu-m-arena-col {
        position: relative; isolation: isolate; flex: 1 1 0; min-width: 0; padding: 4px;
        /* STATIC at the pulse's dimmest values; the pulse is the .swu-arena-glow child (see the
           desktop .swu-arena-glow note in GameLayout.php — the old border/box-shadow/filter pulse
           repainted every column on every display refresh). */
        border: 1px solid rgba(var(--accent-rgb),0.18); border-radius: 4px;
        box-shadow: 0 0 5px rgba(var(--accent-rgb),0.08), inset 0 0 12px rgba(var(--accent-rgb),0.05);
    }
    /* Pre-drawn PEAK layer that animates opacity only. z-index 0 + first child: under the cards
       (z-index 1) and under the shared ::after wash, exactly where the old element's own shadow sat.
       Higher specificity than `.swu-m-arena-col > *` below, which would otherwise make it relative. */
    .swu-m-arena-col > .swu-arena-glow {
        position: absolute; inset: -1px; z-index: 0; pointer-events: none;
        border: 1px solid rgba(var(--accent-rgb),0.29); border-radius: 4px;
        box-shadow: 0 0 13px rgba(var(--accent-rgb),0.22), inset 0 0 18px rgba(var(--accent-rgb),0.09);
        opacity: 0; will-change: opacity;
        animation: swuMArenaGlow 3.2s ease-in-out infinite;
    }
    @keyframes swuMArenaGlow {
        0%, 100% { opacity: 0; }
        50%      { opacity: 1; }
    }
    /* The blue HUD darkening (.swu-m-arena-col::after) is a SHARED style, defined in
       GameLayoutShared.php so desktop (.swu-arena-bg) and mobile use one definition.
       Card content sits above it; brackets stay on top of everything. */
    .swu-m-arena-col > * { position: relative; z-index: 1; }
    .swu-m-arena-col::before,
    .swu-m-arena-col > .swu-arena-glow::before {
        content: ''; position: absolute; inset: -1px; z-index: 3; pointer-events: none;
        --c: var(--accent-strong);   /* bracket color (theme accent) */
        --len: 18px;                   /* arm length    */
        --th: 3px;                     /* arm thickness */
        filter: drop-shadow(0 0 3px rgba(var(--accent-rgb),0.45));   /* light glow on the brackets (pulse trough) */
        background:
            linear-gradient(var(--c),var(--c)) left  top    / var(--len) var(--th) no-repeat,
            linear-gradient(var(--c),var(--c)) left  top    / var(--th)  var(--len) no-repeat,
            linear-gradient(var(--c),var(--c)) right top    / var(--len) var(--th) no-repeat,
            linear-gradient(var(--c),var(--c)) right top    / var(--th)  var(--len) no-repeat,
            linear-gradient(var(--c),var(--c)) left  bottom / var(--len) var(--th) no-repeat,
            linear-gradient(var(--c),var(--c)) left  bottom / var(--th)  var(--len) no-repeat,
            linear-gradient(var(--c),var(--c)) right bottom / var(--len) var(--th) no-repeat,
            linear-gradient(var(--c),var(--c)) right bottom / var(--th)  var(--len) no-repeat;
    }
    /* The glow's bracket copy carries the PEAK glow; it fades in with its parent. */
    .swu-m-arena-col > .swu-arena-glow::before { filter: drop-shadow(0 0 8px rgba(var(--accent-rgb),0.95)); }

    /* ── Leader / Base row ───────────────────────────────────────────────────── */
    .swu-m-centers {
        display: flex; gap: var(--swu-m-gap); justify-content: center;
        padding: 6px; border-bottom: 1px solid rgba(255,255,255,0.05);
    }
    .swu-m-centers.is-mine   { background: rgba(var(--turn-mine-rgb),0.06); }
    .swu-m-centers.is-theirs { background: rgba(var(--turn-theirs-rgb),0.05); }
    .swu-m-center { flex: 1 1 0; max-width: 48%; display: flex; justify-content: center; }
    .swu-m-center > div { width: 100%; display: flex; justify-content: center; }
    /* Consolidated single row: 4 zones, mine (left half) | theirs (right half).
       Extra side padding squishes the cards inward so the turn-indicator bars at the
       screen edges have room. */
    .swu-m-centers-row {
        gap: 4px; padding: 6px 30px;
        background: linear-gradient(90deg,
            rgba(var(--turn-mine-rgb),0.06) 0 50%, rgba(var(--turn-theirs-rgb),0.05) 50% 100%);
    }
    .swu-m-centers-row .swu-m-center { max-width: none; }
    /* Phone base health bars: ABOVE both bases (they sit side by side in the middle band). Absolutely
       placed so the base cells keep lining up with the leader cells beside them. 7px = the desktop's 12px
       scaled to the phone's base width (spec 2026-10-08). */
    .swu-m-center { position: relative; }
    .swu-m-center .swu-base-health { position: absolute; left: 50%; transform: translateX(-50%); bottom: calc(100% + 3px); }
    .swu-m-center .swu-base-health:empty { display: none; }
    .swu-m-center .swu-hb--full { height: 7px; --hb-cut: 4px; --hb-ci: 3.414px; }
    /* ⚠ The BASE renders taller than the leaders beside it — measured 199x143 against a leader's
       96x96 — because a base is a LANDSCAPE card and nothing capped its height. On a phone that
       vertical difference is pure cost: it sets the whole centre row's height for no extra
       information. Cap both to one height and let the width follow, so the base keeps its aspect
       ratio and the row is as tall as a leader, not as tall as a base. */
    /* ⚠ MAX-height, and the selector must out-specify the landscape rule that already governs these
       images: `#myBaseWrapper img[data-orientation="landscape"] { height:auto !important }` beats a
       plain `.swu-m-centers img { height: … !important }` on specificity (id + attribute), so setting
       `height` here does nothing — measured 128px computed against a 96px rule that never applied.
       max-height cooperates with that `height:auto` instead of fighting it, and keeps the aspect. */
    .swu-m-centers img,
    .swu-m-centers #myBaseWrapper img[data-orientation="landscape"],
    .swu-m-centers #theirBaseWrapper img[data-orientation="landscape"],
    .swu-m-centers #myLeaderWrapper img[data-orientation="landscape"],
    .swu-m-centers #theirLeaderWrapper img[data-orientation="landscape"] {
        max-height: var(--swu-m-center-h) !important;
        width: auto !important;
        max-width: 100% !important;
    }

    /* ── Control bands (their header / my footer) ────────────────────────────── */
    .swu-m-band {
        display: flex; align-items: center; gap: 12px;   /* was 6px (user request 2026-09-03) */
        padding: 3px 8px; min-height: 54px;
        background: rgba(8,12,18,0.75);
        border-top: 1px solid var(--swu-border); border-bottom: 1px solid var(--swu-border);
    }
    /* My footer sticks to the bottom; the Take/Keep prompt rides directly above the band as
       one sticky stack (so it pins above the busy footer rather than scrolling away). The
       opponent's band scrolls normally at the top. */
    .swu-m-footer-stack { position: sticky; bottom: 0; z-index: 25; margin-top: auto;
        display: flex; flex-direction: column; }
    .swu-m-footer-stack .swu-m-band.is-mine { position: static; margin-top: 0; }
    .swu-m-band.is-mine   { position: sticky; bottom: 0; z-index: 25; margin-top: auto; }

    /* Take/Keep Initiative — lives INSIDE the Pass control (#swuPassControl), stacked directly
       above the Pass button and sharing its width (the column stretches both). Hidden until
       updateInitiative() shows it (canTake). */
    .swu-m-takeinit { display: flex; padding: 0; background: transparent; }
    .swu-m-takeinit[hidden] { display: none; }
    .swu-m-takeinit-btn {
        flex: 1 1 auto; pointer-events: auto; position: relative; cursor: pointer; border: 0;
        padding: 5px 10px; background: var(--accent); color: var(--btn-text, var(--text));
        font: 700 9px/1 var(--swu-font-label); letter-spacing: 0.16em; text-transform: uppercase;
        text-shadow: 0 0 5px var(--glow);
        clip-path: polygon(11px 0, 100% 0, 100% calc(100% - 11px), calc(100% - 11px) 100%, 0 100%, 0 11px);
        filter: drop-shadow(0 0 5px rgba(var(--accent-rgb),0.4));
    }
    .swu-m-takeinit-btn::before { content: ''; position: absolute; inset: 2px; z-index: 0;
        background: var(--btn-fill);
        clip-path: polygon(10px 0, 100% 0, 100% calc(100% - 10px), calc(100% - 10px) 100%, 0 100%, 0 10px); }
    .swu-m-takeinit-btn > span { position: relative; z-index: 1; }
    .swu-m-takeinit-btn:active { transform: translateY(0.5px); }
    /* Initiative already claimed this round — greyed & inert ("Initiative Claimed") instead of hidden. */
    .swu-take-init.is-taken .swu-m-takeinit-btn {
        background: rgba(255,255,255,0.14); color: rgba(255,255,255,0.42);
        text-shadow: none; filter: none; cursor: default; pointer-events: none;
    }
    .swu-take-init.is-taken .swu-m-takeinit-btn::before { background: rgba(20,24,30,0.92); }

    /* Piles inside the bands */
    .swu-m-pile { display: flex; flex-direction: column; align-items: center; gap: 2px; }
    .swu-m-pile-label { font: 700 7px/1 var(--swu-font-label); letter-spacing: 0.12em;
        text-transform: uppercase; color: rgba(255,255,255,0.45); }
    /* The pile SLOT only (not the label, which is also a direct div child). */
    .swu-m-pile > div:not(.swu-m-pile-label) {
        min-width: 30px; min-height: 42px; max-height: 46px;
        display: flex; align-items: center; justify-content: center; overflow: hidden;
    }
    /* Clamp the deck/discard card to a compact thumbnail (engine renders it at size 96). */
    .swu-m-pile > div:not(.swu-m-pile-label) img:not(.counter-image-icon) {
        height: 42px !important; width: auto !important; border-radius: 3px;
    }
    /* The stack-count bubble (.counter-bubble, e.g. discard "2") is sized for a full card,
       so it's oversized on the 42px pile thumbnail. Override the inline anchor transform
       (translate(-50%,-50%)) with !important to BOTH shrink it (scale 0.6) and lift it 8px.
       The -8px sits in the translate so it's true screen pixels (unscaled by the scale()). */
    #swuMobileRoot .swu-m-pile .counter-bubble {
        transform: translate(-50%, calc(-50% - 8px)) scale(0.6) !important;
    }

    /* ── Collapsed opponent-hand pile (user request 2026-09-03) ──────────────────────────────
       Visually a THIRD .swu-m-pile beside Deck/Discard, so it inherits their box sizing and image
       clamp above for free. Its own bits: */
    /* Pushes Deck+Discard to the far right of the band, leaving the requested gap after the hand
       pile. margin-left:auto on a flex child eats all remaining space on the main axis and shoves
       it (and every later sibling in the same flex line) to the end. */
    .swu-m-piles-right { display: flex; align-items: center; gap: 6px; margin-left: auto; }
    /* No onclick is ever wired to this pile (unlike Deck/Discard, which the engine makes
       clickable) — this is a summary, not a zone popup trigger. Make that legible at a glance. */
    .swu-m-hand-pile { cursor: default; }
    .swu-m-hand-pile-slot { position: relative; }
    /* Deliberately NOT the engine's .counter-bubble convention — that class carries no styling of
       its own (every discard/deck bubble's look is baked as an inline style string generated
       per-instance by Core/UILibraries' Card(), which this element never passes through). A small
       self-contained class is simpler than reproducing that generator's inline-style skeleton for
       one badge, and is visually matched to it by eye (dark radial fill, theme-accent ring).
       ⚠ Positioned INSIDE the slot's box (bottom/right: 1px, not a negative overhang) — the slot
       inherits `overflow:hidden` from the shared pile-slot rule above, and a negative inset here
       would be silently clipped exactly the way the comment above this block had to compensate for
       on the real .counter-bubble ("lift it 8px ... so it stays within the frame"). */
    /* Matched to the ENGINE's real .counter-bubble (Deck/Discard's stack-count, e.g. Discard's "2")
       — measured live, not eyeballed: background gradient, 3px #1a1a1a border (not a theme-accent
       ring), Orbitron/700 text with a dark double text-shadow instead of a box-shadow, and ~20px on
       a 42-44px pile thumbnail (their ratio, not an arbitrary round number). Positioned bottom:4px —
       measured gap from the real bubble's bottom edge to its own card image's bottom edge on Discard
       (4.4px) — horizontally centered via translateX only, so it sits "just above the bottom of the
       card" the same way Discard's count does, not dead-center (user request 2026-09-03; centering
       was the prior iteration, corrected here). */
    .swu-m-hand-count {
        position: absolute; bottom: 4px; left: 50%; transform: translateX(-50%);
        min-width: 20px; height: 20px; padding: 0 2px; box-sizing: border-box;
        display: flex; align-items: center; justify-content: center;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(64,64,64,1) 40%, rgba(142,142,142,1) 100%);
        border: 3px solid #1a1a1a;
        color: #ededed; font: 700 12px/1 Orbitron, sans-serif;
        text-shadow: 0 0 5px #1a1a1a, 0 0 10px #1a1a1a;
        pointer-events: none;
    }
    /* ⚠ Without this, the JS `count.hidden = true` on a 0-card hand did NOTHING — [hidden]{display:
       none} is a UA-stylesheet rule at (0,1,0) specificity, identical to this class selector, and
       author CSS beats the UA stylesheet at a tie regardless of which was "declared later" in intent;
       the explicit `display:flex` above wins and the "0" badge stayed visible (measured: a 0-card
       fixture rendered a bare "0" circle with no card image, screenshot-caught 2026-09-03). */
    .swu-m-hand-count[hidden] { display: none; }
    /* The whole "Their Hand" row is now fully represented by the pile above — hidden, not
       removed: the generated NextTurnRender.php still writes into #theirHandSlot by ID on every
       render (see the markup comment), and the observer driving the pile badge reads from it. */
    #theirHandSection { display: none; }

    /* ── Initiative hex (reused id; mobile-sized) ────────────────────────────── */
    .swu-init-control { flex: 0 0 auto; pointer-events: none; }
    /* Reserved slot for the initiative token — keeps each band's layout stable when the
       single token reparents to the OTHER side (mirrors desktop's reserved init gap, where
       the res badge is margin-left:auto'd). Width matches .swu-init-hex; it collapses in
       whichever band currently holds the real token, so it never doubles the footprint. */
    .swu-init-placeholder { flex: 0 0 auto; width: 44px; pointer-events: none; }
    .swu-m-band:has(#swuInitControl) .swu-init-placeholder { display: none; }
    /* Octagonal HUD initiative token (see desktop). Unclaimed = faded blue lines,
       claimed = solid cyan, takeable = brighter rim + glow. */
    .swu-init-hex {
        position: relative; width: 44px; height: 40px; box-sizing: border-box; padding: 1.5px;
        clip-path: polygon(9px 0, calc(100% - 9px) 0, 100% 9px, 100% calc(100% - 9px), calc(100% - 9px) 100%, 9px 100%, 0 calc(100% - 9px), 0 9px);
        background: rgba(120,200,255,0.50);
        pointer-events: auto; cursor: help;            /* status badge: hover shows the tooltip */
        filter: drop-shadow(0 1px 4px rgba(0,0,0,0.55));
    }
    #swuInitHexText {
        position: relative; overflow: hidden;
        display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;
        box-sizing: border-box; padding: 0 1px; text-align: center;
        clip-path: polygon(9px 0, calc(100% - 9px) 0, 100% 9px, 100% calc(100% - 9px), calc(100% - 9px) 100%, 9px 100%, 0 calc(100% - 9px), 0 9px);
        background:
            repeating-linear-gradient(0deg, transparent 0 0.2px, rgba(150,215,255,0.50) 0.8px, transparent 1.4px 2.5px),
            rgba(14,27,42,0.92);
    }
    .swu-init-fill {
        position: absolute; inset: 0; z-index: 0; pointer-events: none;
        transform: scaleY(0); transform-origin: bottom;
        background: linear-gradient(160deg, rgba(120,215,255,0.96), rgba(70,180,240,0.96));
        transition: transform 430ms cubic-bezier(0.32,0,0.2,1);
    }
    .swu-init-control.is-claimed .swu-init-fill { transform: scaleY(1); }
    .swu-init-word {
        position: relative; z-index: 1;
        color: rgba(185,222,255,0.85); font: 700 6.5px/1 var(--swu-font-label);
        letter-spacing: 0; text-transform: uppercase; white-space: nowrap;
        text-shadow: 0 1px 2px rgba(0,0,0,0.45);
        transition: color 360ms, text-shadow 360ms;
    }
    .swu-init-control.is-claimed .swu-init-word { color: rgba(8,22,38,0.95); text-shadow: none; }
    .swu-init-control.is-takeable .swu-init-hex {   /* status hint that the Take/Keep button is live */
        background: rgba(150,215,255,0.92); filter: drop-shadow(0 0 9px rgba(120,200,255,0.70));
    }
    .swu-init-control.is-takeable .swu-init-word { color: rgba(225,242,255,0.95); }
    .swu-init-control.is-claimed .swu-init-hex {
        background: rgba(150,215,255,0.95); filter: drop-shadow(0 0 8px rgba(120,200,255,0.55));
    }
    .swu-init-control.is-leaving  { animation: swuInitLeave 200ms ease forwards; }
    .swu-init-control.is-entering { animation: swuInitEnter 340ms ease; }
    @keyframes swuInitLeave  { to   { opacity: 0; } }
    @keyframes swuInitEnter  { from { opacity: 0; } }

    /* ── Resource badge (reused ids) ─────────────────────────────────────────── */
    .swu-res-badge { flex: 0 0 auto; pointer-events: auto; }
    .swu-res-badge-btn {
        display: flex; flex-direction: column; align-items: center; gap: 2px;
        padding: 3px 6px; border: 1px solid transparent; border-radius: 8px;
        color: rgba(255,255,255,0.92); font: 700 11px/1 var(--swu-font-ui);
        text-shadow: 0 1px 4px rgba(0,0,0,0.85); white-space: nowrap;
    }
    .swu-res-badge-btn.is-clickable { cursor: pointer; }
    .swu-res-img { width: 30px; height: 30px; object-fit: contain;
        filter: drop-shadow(0 1px 3px rgba(0,0,0,0.6)); }

    /* ── Pass button ─────────────────────────────────────────────────────────── */
    .swu-init-pass { flex: 0 0 auto; margin-left: auto; pointer-events: none;
        display: flex; flex-direction: column; align-items: stretch; gap: 4px; }
    /* Flat HUD panel — chamfered corners, thin cyan edge, flat fill (sci-fi interface).
       Cyan body = thin rim; ::before = flat fill inset inside it; label <span> on top. */
    .swu-init-pass-btn {
        position: relative; pointer-events: auto; cursor: pointer;
        padding: 5px 14px; border: 0; background: var(--accent);   /* rim */
        color: var(--btn-text, var(--text)); font: 700 9px/1 var(--swu-font-label);
        letter-spacing: 0.16em; text-transform: uppercase;
        text-shadow: 0 0 5px var(--glow);
        clip-path: polygon(9px 0, 100% 0, 100% calc(100% - 9px), calc(100% - 9px) 100%, 0 100%, 0 9px);
        filter: drop-shadow(0 0 4px var(--glow));
        transition: filter 150ms, color 150ms, transform 110ms;
    }
    .swu-init-pass-btn::before {
        content: ''; position: absolute; inset: 2px; z-index: 0;   /* whole px — see petranaki-hud --btn-rim-width */
        background: var(--btn-fill);   /* flat fill */
        clip-path: polygon(7.83px 0, 100% 0, 100% calc(100% - 7.83px), calc(100% - 7.83px) 100%, 0 100%, 0 7.83px);
        transition: background 150ms;
    }
    .swu-init-pass-btn > span { position: relative; z-index: 1; }
    .swu-init-pass-btn:active { transform: translateY(0.5px); }
    /* Active: accent-tinted themed fill (was hardcoded navy). */
    .swu-init-pass-btn:active::before { background: linear-gradient(rgba(var(--accent-rgb),0.60), rgba(var(--accent-rgb),0.60)), var(--btn-fill); }
    .swu-init-pass.is-idle .swu-init-pass-btn { opacity: 0.35; pointer-events: none; }
    /* Twin Suns: with counters on offer the cluster holds up to four buttons (Take/Keep + Blast + Plan + the house-rule
       Credit/Restore), and one column of them hung below the 54px footer (owner screenshot 2026-11-22, 4P table). Lay them out
       in a ROW instead — one line on a wide footer; on a narrow one the cluster shrinks to the room left and wraps, Take/Keep
       on the first line and the counters sharing the next. The two-player Take/Keep-over-Pass stack above is untouched.
       Harness: DevTools/ui-harness/swusim-pass-cluster-fit-xbrowser.mjs. */
    .swu-init-pass:has(.swu-take-counter:not([hidden])) {
        flex: 0 1 auto; flex-direction: row; flex-wrap: wrap; justify-content: flex-end; align-items: center; }
    .swu-init-pass:has(.swu-take-counter:not([hidden])) > :not([hidden]) { flex: 1 0 auto; }
    .swu-init-pass:has(.swu-take-counter:not([hidden])) .swu-init-pass-btn,
    .swu-init-pass:has(.swu-take-counter:not([hidden])) .swu-m-takeinit-btn { padding-left: 10px; padding-right: 10px; }

    /* ── Resource panel (slide-up overlay; reuses .is-open from shared JS) ────── */
    .swu-resource-panel {
        position: fixed; left: 0; right: 0; bottom: 0; z-index: 60;
        max-height: 55vh; overflow-y: auto; display: none;
        background: rgba(11,15,20,0.97); border-top: 1px solid var(--swu-border-hi);
        border-radius: 14px 14px 0 0; padding: 30px 10px 16px;
        backdrop-filter: blur(14px);
    }
    .swu-resource-panel.is-open { display: block; }
    .swu-resource-panel::before {
        content: "RESOURCES"; position: absolute; top: 10px; left: 14px;
        color: rgba(255,255,255,0.55); font: 700 10px/1 var(--swu-font-label);
        letter-spacing: 0.20em; text-transform: uppercase;
    }

    /* ── Log / chat drawer (collapsible, reuses #swuSidebar ids) ──────────────── */
    #swuSidebar {
        order: 99; margin-top: 0; border-top: 1px solid var(--swu-border);
        background: rgba(8,12,18,0.85); padding: 8px 10px;
    }
    #swuSidebarHeader { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
    /* Round + Phase, one line, midline-aligned with each other AND with Undo/Gear via
       #swuSidebarHeader's own align-items:center above (user request 2026-09-03). */
    .swu-round-phase-group { display: flex; align-items: center; gap: 10px; min-width: 0; }
    /* ⚠ display:flex + align-items:center — NOT plain inline text flow — is load-bearing here.
       "Round" (8px) and the number (16px) are two differently-sized inline spans; default
       inline layout aligns SIBLINGS BY BASELINE, not by visual center, so the small "Round"
       text sat 3px off the shared midline with everything else in the header (measured live:
       cy 766 vs 763 for the number/phase-dot/Undo/gear — reported 2026-09-03). Flex here
       centers the two spans against EACH OTHER, matching how .swu-phase-line already
       aligns its own dot+text pair, so the whole row reads on one true midline. */
    .swu-round-condensed {
        display: flex; align-items: center; gap: 4px;
        flex: 0 0 auto; white-space: nowrap;
    }
    .swu-round-label { font: 700 8px/1 var(--swu-font-label); letter-spacing: 0.14em;
        text-transform: uppercase; color: rgba(255,255,255,0.45); }
    #swuRoundNumber { font: 700 16px/1 var(--swu-font-ui); }
    /* The phone header sits low with the chip near the screen's LEFT edge: open the list upward and rightward. */
    .swu-hr-wrap { position: relative; display: inline-flex; flex: 0 0 auto; }
    .swu-hr-wrap .swu-hr-pop { top: auto; bottom: calc(100% + 6px); left: 0; right: auto; }
    /* Re-shape the SHARED .swu-phase-line rule (GameLayoutShared.php) from its own bordered,
       padded full-width row into a compact inline chip that fits beside Round. Scoped to this
       group only — GameLayoutShared's base rule, and desktop's separate own-row usage of the same
       class, are both untouched. */
    .swu-round-phase-group .swu-phase-line {
        flex: 0 0 auto; padding: 0; border-bottom: 0; white-space: nowrap;
    }
    /* Was 22px — a SIZE fix (not alignment; every element's vertical CENTER already agreed exactly)
       for the gear's 40px SHARED glyph (.swu-gear-btn, GameLayoutShared.php) dwarfing the 25px Undo
       button and 16px Round/Phase text once Round moved out of the taller stacked header that used
       to make the row tall enough to absorb it (reported 2026-09-03). Bumped to 44px on explicit
       request the same day — deliberately un-does that size match again; the row (and desktop's,
       identically) grows back to accommodate it. Mobile-only override either way — desktop has its
       own separate #swuSidebarHeader .swu-gear-btn rule (GameLayout.php), not this shared one. */
    #swuMobileRoot .swu-gear-btn { font-size: 44px; }
    /* Checked for the same ink-vs-box-center offset desktop had (see GameLayout.php's identical
       .swu-gear-btn rule) using the same pixel-diff method — mobile's measured gap (0.5px) was too
       small to trust: a 0.5px correction moved the re-measured gap by 1.5px, a non-physical 3x
       response (desktop's larger, clearly real 1.125px gap responded cleanly 1:1 to its correction).
       That means mobile's original reading was already at the measurement's own noise floor, not a
       real offset — so no nudge here. If a real gap ever needs fixing, re-measure with the same
       method rather than trusting a sub-1px result on its own. */
    #swuUndoBtn {
        padding: 6px 14px; border: 1px solid var(--swu-border-hi); border-radius: 7px;
        background: var(--panel-scrim); color: #fff; font: 700 11px/1 var(--swu-font-label);
        text-transform: uppercase; letter-spacing: 0.08em; cursor: pointer;
    }
    /* Split control: [Undo][v]. Written out IN FULL here — GameLayoutMobile does NOT inherit
       GameLayout's CSS. `!important` throughout because components.css's
       `button:not(.btn):not(.switch)` is (0,2,1) and outranks a plain class, which has previously
       hijacked both `display` and `position` on newly added buttons. */
    /* ⚠ THE WRAPPER'S DISPLAY IS NOT `.is-split`'s BUSINESS — that class means "show the CARET", and
       the caret's rule (`isPrivate || seats <= 2`) is FALSE in a public 3+ seat game. With the old
       `display: none` + `.is-split { display: inline-flex !important }` pair the whole control, Undo
       included, vanished there. Desktop was fixed 2026-09-25 (game 1310334, GameLayout.php); this copy
       was missed and Twin Suns players on phones lost Undo (reported 2026-10-08).
       No `!important` on display: swuUpdateUndoUI hides the control between actions with an inline
       `style.display='none'`, which an !important rule would beat. */
    #swuUndoSplit { position: relative !important; display: inline-flex; align-items: stretch; }
    #swuUndoSplit #swuUndoBtn { border-top-right-radius: 0 !important; border-bottom-right-radius: 0 !important; }
    #swuUndoMenuBtn {
        display: none;
        padding: 6px 9px !important; border: 1px solid var(--swu-border-hi) !important; border-left: 0 !important;
        border-radius: 0 7px 7px 0 !important;
        background: var(--panel-scrim) !important; color: #fff !important;
        font: 700 11px/1 var(--swu-font-label); cursor: pointer !important;
    }
    #swuUndoSplit.is-split #swuUndoMenuBtn { display: inline-block !important; }
    /* position:FIXED and mounted to <body> at open time (swuToggleUndoMenu). #swuSidebar sets
       overflow:hidden, which clips an absolutely-positioned child — the menu rendered with its left
       ~46px cut off. Same escape hatch swuOpenSettings uses for the settings overlay. */
    #swuUndoMenu {
        display: none; position: fixed !important; z-index: 10002;
        min-width: 190px; padding: 4px;
        /* OPAQUE, deliberately not var(--surface-raised): that token is rgba(...,0.62), which is right
           for a panel sitting on the settings dim-overlay but lets the game log read straight through a
           dropdown floating over it. Same hue at full alpha. */
        background: #222830; border: 1px solid var(--swu-border); border-radius: 7px;
        box-shadow: 0 6px 18px rgba(0,0,0,0.55);
    }
    #swuUndoMenu.is-open { display: block !important; }
    #swuUndoMenu button {
        display: block !important; width: 100% !important; text-align: left !important;
        background: transparent !important; border: 0 !important; color: rgba(255,255,255,0.88) !important;
        font: 500 12px/1.5 var(--swu-font-label); padding: 9px 10px !important;
        border-radius: 5px !important; cursor: pointer !important;
    }
    #swuUndoMenu button:hover { background: rgba(200,151,30,0.18) !important; }
    /* Hiding an item is a CLASS, not an inline style: the rule above needs `display: block !important`
       to beat components.css's `button:not(.btn):not(.switch)`, and !important also beats a
       non-important inline style — so `el.style.display='none'` silently did nothing. */
    #swuUndoMenu button.is-hidden { display: none !important; }
    #swuLastPlayedSection { display: none; }
    /* Was a Log/Chat tab bar; the two streams are merged into #swuLogPanel (see
       TCGChatMessageSink in GameLayoutShared.php), so this is now just a section label. */
    /* ⚠ Style it here explicitly: GameLayoutMobile does NOT inherit GameLayout's CSS, so the
       .swu-sidebar-section-label class it carries is unstyled on mobile and the heading rendered
       at browser-default size. */
    #swuLogLabel {
        margin: 8px 0 4px;
        font: 700 9px/1 var(--swu-font-label, sans-serif);
        letter-spacing: 0.16em; text-transform: uppercase;
        color: rgba(255,255,255,0.45);
    }
    #swuLogPanel { max-height: 34vh; overflow-y: auto; font-size: 12px; }

    /* ── Game-log palette ────────────────────────────────────────────────────────
       ⚠ A VERBATIM COPY of the :root block in GameLayout.php. This layout does NOT load that file, so
       until 2026-09-26 none of these existed here: every log line fell back to the panel's inherited
       near-white, which made the LOG louder than the CHAT and inverted the whole hierarchy of the
       merged panel (owner, looking at the phone board: "the chat patterns did not carry over").
       Values are pinned to the desktop board's by
       SWUSim/DevTools/tests/log_panel_desktop_mobile_parity_test.php — change them in BOTH files. */
    :root {
        --swu-log-default:    rgba(255,255,255,0.78);
        --swu-log-phase:      #9b59b6;
        --swu-log-overwhelm:  #e05050;
        --swu-log-reveal:     #f0c040;
        --swu-log-disclose:   var(--swu-log-reveal); /* disclose IS a reveal — share its color */
        --swu-log-ability:    var(--swu-log-default);
        --swu-log-play:       var(--swu-log-default);
        --swu-log-draw:       var(--swu-log-default);
        --swu-log-discard:    var(--swu-log-default);
        --swu-log-defeat:     var(--swu-log-default);
        --swu-log-attack:     var(--swu-log-default);
        --swu-log-resource:   var(--swu-log-default);
        --swu-log-namecard:   var(--swu-log-default);
        --swu-log-pass:       var(--swu-log-default);
        --swu-log-initiative: var(--swu-log-default);
        /* Deliberately RED — see the desktop palette in GameLayout.php for why. Kept in step with it;
           these two stylesheets are the only surfaces that define the log palette. */
        --swu-log-eliminated: #e05050;
        /* Kicked / conceded — plain on purpose; see the desktop palette for why. */
        --swu-log-removed:    var(--swu-log-default);
        --swu-log-undone-opacity: 0.45;
        --swu-log-chat:       rgba(255,255,255,0.92);
    }

    /* The row: a SEPARATOR under each entry, not a box around it. A phone panel is the narrowest
       place this log is ever read, so knowing where one entry ends matters more here than anywhere.
       ⚠ Not on the LAST row — a trailing rule reads as a message that failed to render. */
    .swu-log-entry {
        color: var(--swu-log-default);
        padding: 3px 0;
        word-break: break-word;
        border-bottom: 2px solid rgba(255, 255, 255, 0.14);
    }
    .swu-log-entry:last-child { border-bottom: 0; }
    .swu-log-PHASE { color: var(--swu-log-phase); font-style: italic; padding: 4px 0 2px; }
    /* One rule per log type → its var, exactly as the desktop board does it. */
    .swu-log-OVERWHELM  { color: var(--swu-log-overwhelm); }
    .swu-log-REVEAL     { color: var(--swu-log-reveal); }
    .swu-log-DISCLOSE   { color: var(--swu-log-disclose); }
    .swu-log-ABILITY    { color: var(--swu-log-ability); }
    .swu-log-PLAY       { color: var(--swu-log-play); }
    .swu-log-DRAW       { color: var(--swu-log-draw); }
    .swu-log-DISCARD    { color: var(--swu-log-discard); }
    .swu-log-DEFEAT     { color: var(--swu-log-defeat); }
    .swu-log-ATTACK     { color: var(--swu-log-attack); }
    .swu-log-RESOURCE   { color: var(--swu-log-resource); }
    .swu-log-NAMECARD   { color: var(--swu-log-namecard); }
    .swu-log-PASS       { color: var(--swu-log-pass); }
    .swu-log-INITIATIVE { color: var(--swu-log-initiative); }
    .swu-log-ELIMINATED { color: var(--swu-log-eliminated); font-weight: 600; }
    .swu-log-REMOVED    { color: var(--swu-log-removed); }

    /* Card names are links here too. `color: inherit` is what keeps a card named inside a CHAT line
       in that seat's colour instead of snapping back to the log default. */
    .swu-card-link {
        text-decoration: underline;
        text-decoration-style: dotted;
        cursor: pointer;
        color: inherit;
    }
    .swu-card-link:hover { opacity: 0.8; }

    /* Chat lines inside the combined log — a seat-tinted rail so a run of chat reads as
       conversation rather than as game events. Mirrors the desktop rule set. */
    .swu-log-CHAT {
        color: var(--swu-log-chat); font-size: 12px;
        padding: 2px 0 2px 7px; margin: 1px 0;
        border-left: 2px solid rgba(255,255,255,0.18);
    }
    .swu-log-CHAT > span:first-child { color: rgba(255,255,255,0.70); }
    /* Seat colour on the ROW so the message BODY inherits it, matching the desktop board. ⚠ The hexes
       here are a COPY of --swu-chat-p1..p4 in GameLayout.php; chat_seat_colour_surfaces_test.php pins
       the two together, because a palette change applied to one board only looks complete. */
    .swu-log-CHAT.chatMsg-p1 { border-left-color: #6fb8ff; color: #6fb8ff; }
    .swu-log-CHAT.chatMsg-p2 { border-left-color: #ff9b6f; color: #ff9b6f; }
    .swu-log-CHAT.chatMsg-p3 { border-left-color: #7fd88f; color: #7fd88f; }
    .swu-log-CHAT.chatMsg-p4 { border-left-color: #d79bff; color: #d79bff; }
    .swu-log-CHAT.chatMsg-p1 > span:first-child { color: #6fb8ff; }
    .swu-log-CHAT.chatMsg-p2 > span:first-child { color: #ff9b6f; }
    .swu-log-CHAT.chatMsg-p3 > span:first-child { color: #7fd88f; }
    .swu-log-CHAT.chatMsg-p4 > span:first-child { color: #d79bff; }

    /* An undone line — struck through + dimmed. Mirrors the desktop rule (this layout does not load
       GameLayout's CSS). */
    .swu-log-UNDONE { opacity: var(--swu-log-undone-opacity); text-decoration: line-through; text-decoration-thickness: 1px; }

    /* Chat — only the COMPOSER lives in the drawer now; the messages go into the log above.
       mountChat() (shared) reparents #chatWidget into #swuChatMount; these overrides un-float it.
       ⚠ Killing #chatToggleBtn is load-bearing beyond looks: TCGChatMessageSink treats a VISIBLE
       launcher as "floating mode" and declines the merge, so mobile must keep it hidden. */
    #chatToggleBtn { display: none !important; }   /* kill the floating "💬 Chat" launcher */
    #chatExpanded  { display: none !important; }   /* history is rendered in #swuLogPanel */
    #chatWidget {
        position: static !important; left: auto !important; right: auto !important;
        top: auto !important; bottom: auto !important;
        width: 100% !important; flex: none !important; min-height: 0 !important;
        /* NextTurn.php's inline max-width:calc(100vw - 156px) is for the FLOATING desktop widget; left in place it capped the
           Message | Send line at 234px on a 390px phone (owner 2026-11-22: "the message/send line should take up the whole
           width"). swusim-chat-sidebar-fit-xbrowser.mjs */
        max-width: none !important;
        display: flex !important; flex-direction: column !important;
        align-items: stretch !important; background: transparent !important;
        z-index: auto !important; padding: 0 !important;
    }
    #chatWidget input#chatText {
        background: rgba(255,255,255,0.05) !important; border: none !important;
        border-top: 1px solid var(--swu-border) !important;
        color: rgba(255,255,255,0.88) !important; font: 13px var(--swu-font-ui) !important;
        padding: 7px 8px !important; height: auto !important;
        border-radius: 0 !important; outline: none !important;
    }
    #chatWidget button:not(#chatToggleBtn) {
        background: rgba(200,151,30,0.15) !important; border: none !important;
        border-top: 1px solid var(--swu-border) !important;
        border-radius: 0 !important; color: rgba(200,151,30,0.90) !important;
        font: 600 12px var(--swu-font-label) !important;
        padding: 7px 12px !important; height: auto !important; cursor: pointer !important;
    }

    #EffectStackSlot { position: fixed; top: 8px; right: 8px; z-index: 55; pointer-events: auto; }
</style>

<script>
  /* ⚠ The layout is chosen SERVER-SIDE by user agent (GameLayoutDevice.php / SWUSimIsMobileRequest),
     and until now left NO client-side trace. Client code that must branch — the Twin Suns seat-row
     renderer — cannot infer it from viewport width, because a narrow DESKTOP window still gets the
     desktop layout. Set both: the flag for JS, the class for CSS.
     Safe here: this file is included inside <body>, so document.body already exists. */
  window.SWU_MOBILE_LAYOUT = true;
  document.body.classList.add('swu-m');
</script>
<?php
// The multiplayer TABLE (Custom/TableLayout.php): these rows become the LEFT column (you facing the seat above you — the ordinary
// my/their pair, on the matchup view for that seat) and a second column of the same rows is drawn beside it for the other pair,
// into seat-named slots (#p{n}<Zone>Slot, filled by the generated SWURenderSeatPair). Every other page renders exactly as before.
$swuTbl = (function_exists('SWUTableLayoutKind') && SWUTableLayoutKind() !== '')
    ? SWUTableClientConfig(intval($viewerPerspective ?? ($playerID ?? 0))) : ['kind' => ''];
$swuTblOn = $swuTbl['kind'] !== '';
$tr = function (string $row) use ($swuTblOn) { return $swuTblOn ? ' data-trow="' . $row . '"' : ''; };
?>
<div id="swuMobileRoot"<?php echo $swuTblOn ? ' class="swu-table' . ($swuTbl['kind'] === 'table3' ? ' swu-table3' : '') . '"' : ''; ?>>
<?php if ($swuTblOn) { ?><div class="swu-tcol" id="swuTableLeft" data-top="<?php echo intval($swuTbl['seating']['left']['top']); ?>" data-bottom="<?php echo intval($swuTbl['seating']['left']['bottom']); ?>"><?php } ?>

    <!-- ════════ THEIR control band: init (when they hold it) · resources · collapsed hand · piles ═══
         Layout: [init][resources][hand pile+count] ......... [deck][discard]  (user request 2026-09-03)
         The full-width horizontal-scroll hand ROW below is HIDDEN (#theirHandSection, display:none),
         not removed — the generated NextTurnRender.php still targets #theirHandSlot by ID every render
         (guarded `if(_bt_theirHand){...}`, so a missing element is also safe, but keeping it lets a
         MutationObserver mirror its live count + cosmetic card-back into the pile below with zero new
         server/schema plumbing: Hand's schema Display (Mode=All) is shared between "my" and "their"
         bindings, so it cannot be made Single(Stacked) for the opponent only without also collapsing
         the player's OWN hand — this stays entirely presentation-layer instead. ═══ -->
    <div id="swuTheirControlBand" class="swu-m-band is-theirs"<?php echo $tr('band'); ?>>
        <!-- Reserved init-token slot; collapses when they actually hold the token -->
        <div class="swu-init-placeholder" aria-hidden="true"></div>
        <div id="swuTheirResBadge" class="swu-res-badge" data-motion-anchor="theirResources-0">
            <div class="swu-res-badge-btn" title="Opponent resources (hidden)">
                <img class="swu-res-img" src="./Assets/Icons/swusim-resource-badge.webp" alt="Resources">
                <span id="swuTheirResCount">0/0</span>
            </div>
        </div>
        <!-- Collapsed hand pile: ONE face-down card (their live cosmetic back, mirrored from
             #theirHandSlot below) + a count badge. Deliberately NOT clickable — no onclick, no
             is-clickable class — this is a summary, not an interactive zone. -->
        <div class="swu-m-pile swu-m-hand-pile" id="swuTheirHandPile" title="Opponent hand size">
            <div class="swu-m-pile-label">Hand</div>
            <div class="swu-m-hand-pile-slot">
                <img id="swuTheirHandPileImg" alt="" draggable="false" hidden>
                <span id="swuTheirHandPileCount" class="swu-m-hand-count" hidden>0</span>
            </div>
        </div>
        <!-- Pushed to the far right of the band via margin-left:auto on this wrapper. -->
        <div class="swu-m-piles-right">
            <div class="swu-m-pile"><div class="swu-m-pile-label">Deck</div><div id="theirDeckSlot"></div></div>
            <div class="swu-m-pile"><div class="swu-m-pile-label">Discard</div><div id="theirDiscardSlot"></div></div>
            <div class="swu-m-pile"><div class="swu-m-pile-label">Purged</div><div id="theirPurgedSlot"></div></div>
        </div>
    </div>

    <!-- ════════ THEIR hand / arenas ════════
         #theirHandSection is hidden (see the control-band comment above) — engine-populated,
         zero visual footprint, read by the observer that drives the pile badge above. -->
    <div class="swu-m-section is-theirs" id="theirHandSection"><div class="swu-m-label">Their Hand</div>
        <div id="theirHandSlot" class="swu-m-scroll"></div></div>
    <div class="swu-m-arena-row is-theirs"<?php echo $tr('arena-top'); ?>>
        <div class="swu-m-arena-col"><div class="swu-arena-glow" aria-hidden="true"></div><div class="swu-m-label">Their Space</div>
            <div id="theirSpaceArenaSlot" class="swu-m-scroll"></div></div>
        <div class="swu-m-arena-col"><div class="swu-arena-glow" aria-hidden="true"></div><div class="swu-m-label">Their Ground</div>
            <div id="theirGroundArenaSlot" class="swu-m-scroll"></div></div>
    </div>

    <!-- ════════ Leader/Base — one row: my leader·base | their base·leader (bases meet mid) ════════ -->
    <div class="swu-m-centers swu-m-centers-row"<?php echo $tr('centers'); ?>>
        <div class="swu-m-center is-mine"><div id="myLeaderSlot"></div></div>
        <div class="swu-m-center is-mine"><div id="myBaseHealth" class="swu-base-health"></div><div id="myBaseSlot"></div><?php if ($swuTblOn) { ?><div id="myBaseTabs" class="swu-base-tabs"></div><?php } ?></div>
        <div class="swu-m-center is-theirs"><div id="theirBaseHealth" class="swu-base-health"></div><div id="theirBaseSlot"></div><?php if ($swuTblOn) { ?><div id="theirBaseTabs" class="swu-base-tabs"></div><?php } ?></div>
        <div class="swu-m-center is-theirs"><div id="theirLeaderSlot"></div></div>
    </div>

    <!-- ════════ MY arenas / hand ════════ -->
    <div class="swu-m-arena-row is-mine"<?php echo $tr('arena-bot'); ?>>
        <div class="swu-m-arena-col"><div class="swu-arena-glow" aria-hidden="true"></div><div class="swu-m-label">My Space</div>
            <div id="mySpaceArenaSlot" class="swu-m-scroll"></div></div>
        <div class="swu-m-arena-col"><div class="swu-arena-glow" aria-hidden="true"></div><div class="swu-m-label">My Ground</div>
            <div id="myGroundArenaSlot" class="swu-m-scroll"></div></div>
    </div>
    <div class="swu-m-section is-mine"<?php echo $tr('hand'); ?>><div class="swu-m-label">My Hand</div>
        <div id="myHandSlot" class="swu-m-scroll"></div></div>

    <!-- ════════ MY footer stack: Take/Keep prompt (when legal) sits above the control band ═══ -->
    <div class="swu-m-footer-stack"<?php echo $tr('footer'); ?>>
    <!-- ════════ MY control band: init (default home) · resources · piles · pass ════════ -->
    <div id="swuMyControlBand" class="swu-m-band is-mine">
        <!-- Initiative hex default home; updateInitiative() moves it to the controlling side -->
        <div id="swuInitControl" class="swu-init-control">
            <div id="swuInitHex" class="swu-init-hex" title="Initiative">
                <span id="swuInitHexText"><span class="swu-init-fill"></span><span class="swu-init-word">Initiative</span></span>
            </div>
        </div>
        <!-- Reserved init-token slot; collapses while my band holds the token (default) -->
        <div class="swu-init-placeholder" aria-hidden="true"></div>
        <div id="swuMyResBadge" class="swu-res-badge" data-motion-anchor="myResources-0">
            <div class="swu-res-badge-btn is-clickable"
                 title="View your resources" onclick="swuToggleMyResources()">
                <img class="swu-res-img" src="./Assets/Icons/swusim-resource-badge.webp" alt="Resources">
                <span id="swuMyResCount">0/0</span>
            </div>
        </div>
        <div class="swu-m-pile"><div class="swu-m-pile-label">Deck</div><div id="myDeckSlot"></div></div>
        <div class="swu-m-pile"><div class="swu-m-pile-label">Discard</div><div id="myDiscardSlot"></div></div>
        <div class="swu-m-pile"><div class="swu-m-pile-label">Purged</div><div id="myPurgedSlot"></div></div>
        <div id="swuPassControl" class="swu-init-pass is-idle">
            <!-- Take/Keep the Initiative — stacks directly above Pass in the same control; updateInitiative() unhides it when legal -->
            <div id="swuMobileTakeInit" class="swu-m-takeinit swu-take-init" hidden>
                <button class="swu-m-takeinit-btn" onclick="event.stopPropagation(); window.swuTakeInitiative();"><span>Take Initiative</span></button>
            </div>
            <button id="swuPassBtn" class="swu-init-pass-btn" title="Pass"><span>Pass</span></button>
            <!-- Twin Suns (Phase 4) counters — updateInitiative() shows these only when available (2P: hidden). -->
            <button id="swuBlastBtn" class="swu-init-pass-btn swu-take-counter" title="Take the Blast counter (1 damage to each enemy base)" hidden
                    onclick="event.stopPropagation(); window.swuTakeBlastCounter();"><span>Blast</span></button>
            <button id="swuPlanBtn" class="swu-init-pass-btn swu-take-counter" title="Take the Plan counter (draw 1, bottom 1)" hidden
                    onclick="event.stopPropagation(); window.swuTakePlanCounter();"><span>Plan</span></button>
            <!-- Twin Suns HOUSE RULE 4th counter (Take Credit / Take Restore) — updateInitiative() labels it from fourthKind and
                 shows it only when fourthAvailable; absent entirely from games without the rule. -->
            <button id="swuFourthBtn" class="swu-init-pass-btn swu-take-counter" hidden
                    onclick="event.stopPropagation(); window.swuTakeFourthCounter();"><span>Credit</span></button>
        </div>
    </div>
    </div><!-- /swu-m-footer-stack -->
<?php if ($swuTblOn) { echo "</div><!-- /swuTableLeft -->\n"; include __DIR__ . '/TableRightColumn.php'; } ?>

    <!-- ════════ Overlays / engine-managed zones ════════ -->
    <!-- Twin Suns pair-switcher — carousel side arrows (hidden ≤2 seats) -->
    <div id="swuPairNav" class="swu-pair-nav" style="display:none;">
        <button id="swuPairPrev" class="swu-pair-arrow" title="Previous view (back)">◀</button>
        <button id="swuPairNext" class="swu-pair-arrow" title="Next view">▶</button>
    </div>
    <!-- Twin Suns two-level nav (3-player): return from a matchup to the home preview (toggled by JS) -->
    <button id="swuGoBack" class="swu-go-back" style="display:none;">← Go back</button>
    <!-- Twin Suns 3-player home view — two opponent status strips (populated by swuRenderHomeStrips) -->
    <div id="swuHomeStrips" class="swu-home-strips" style="display:none;"></div>
    <!-- Twin Suns read-only badge (viewing a board that isn't yours) -->
    <div id="swuSpectateBadge" class="swu-spectate-badge">👁 Read-only — not your board</div>
    <div id="myResourcesSlot" class="swu-resource-panel"></div>
    <div id="theirResourcesSlot"
         style="width:1px; height:1px; overflow:hidden; opacity:0; pointer-events:none; position:fixed; top:0; left:0;"></div>
    <div id="EffectStackSlot"></div>

    <!-- ════════ Log / chat drawer ════════ -->
    <div id="swuSidebar">
        <!-- Condensed header row (user request 2026-09-03): Round + Phase share ONE line, midline-
             aligned with Undo/Gear. Desktop's #swuSidebar (GameLayout.php) is untouched — this markup
             and the CSS below are both scoped to #swuMobileRoot only.
             ⚠ The shared .swu-phase-line rule (GameLayoutShared.php) is deliberately its OWN full-width
             row there, per a comment warning that a nowrap label inside the Round column once pushed
             Undo/gear off-screen at a since-changed longer label ("Regroup Phase · Resource"). The
             CURRENT PHASE_WORD values are just Start/Action/Regroup/End (max 7 chars) — measured, not
             assumed — so it fits; the mobile-only override below re-shapes it from a bordered full row
             into a compact inline chip for exactly that reason. -->
        <div id="swuSidebarHeader">
            <div class="swu-round-phase-group">
                <div class="swu-round-condensed"><span class="swu-round-label">Round</span><span id="swuRoundNumber">—</span></div>
                <div id="swuPhaseLine" class="swu-phase-line"><span class="swu-phase-dot"></span><span id="swuPhaseName">—</span></div>
                <!-- Twin Suns house rules (see GameLayout.php) — "HR" here, the header is tight on a phone. -->
                <span class="swu-hr-wrap" hidden><button id="swuHouseRulesChip" class="swu-hr-chip" type="button" hidden
                    aria-label="House rules" aria-haspopup="true" aria-expanded="false"
                    onclick="event.stopPropagation(); window.swuToggleHouseRules();">HR</button>
                    <span id="swuHouseRulesPop" class="swu-hr-pop" role="tooltip" hidden></span></span>
            </div>
            <div class="swu-header-right">
                <span id="swuUndoSplit">
                    <button id="swuUndoBtn" onclick="SubmitInput(10004, '')">Undo</button>
                    <button id="swuUndoMenuBtn" title="More undo options" aria-label="More undo options"
                            aria-haspopup="true" aria-expanded="false" onclick="swuToggleUndoMenu(event)">&#9662;</button>
                    <div id="swuUndoMenu" role="menu">
                        <button role="menuitem" id="swuUndoPhaseItem" onclick="swuUndoPhase()">Undo Phase</button>
                        <button role="menuitem" id="swuBookmarkItem" onclick="swuPromptBookmark()">Bookmark Gamestate</button>
                    </div>
                </span>
                <button id="swuGearBtn" class="swu-gear-btn" title="Settings" aria-label="Settings" onclick="swuOpenSettings()">&#9881;</button>
            </div>
        </div>
        <?php echo SWUScenarioPanelHtml(false); /* Scenarios: title + objective (collapsed on a phone); '' for every other game */ ?>
        <div id="swuLastPlayedSection">
            <div class="swu-sidebar-section-label">Last Played</div>
            <div id="swuLastPlayedCard">—</div>
        </div>
        <div class="swu-sidebar-section-label" id="swuLogLabel">Game Log &amp; Chat</div>
        <div id="swuLogPanel"></div>
        <div id="swuChatMount"></div>
    </div>

</div>

<script>
  // ── Collapsed opponent-hand pile: mirror #theirHandSlot's live count + cosmetic card-back ──
  // (user request 2026-09-03). #theirHandSlot is hidden (#theirHandSection, display:none in the
  // <style> above) but stays fully engine-populated — the generated NextTurnRender.php writes into
  // it by element ID on every render regardless of whether anything is watching it. This runs
  // AFTER #swuMobileRoot's closing tag, so every element it references already exists (no
  // DOMContentLoaded wait needed — the browser has already parsed them by the time this executes).
  (function () {
    var slot  = document.getElementById('theirHandSlot');
    var img   = document.getElementById('swuTheirHandPileImg');
    var count = document.getElementById('swuTheirHandPileCount');
    if (!slot || !img || !count) return;   // markup drifted — fail quiet, not loud
    function syncHandPile() {
      // The engine's own PopulateZone renders one <img> per card (Hand's schema Display is
      // Mode=All — see the markup comment); an empty hand renders a plain text <span> with none.
      // So counting <img> tags is exactly "how many cards are in their hand", no separate data
      // source needed.
      var cards = slot.querySelectorAll('img');
      var n = cards.length;
      if (n > 0) {
        // data-cos-back carries the SAME cosmetic-resolved back path the real hand cards use
        // (falls back to .src, which is identical, if a future engine version drops the
        // attribute) — this is what "still using their cosmetic card back" means: read it from
        // the engine's own output rather than guessing/hardcoding a path.
        var back = cards[0].getAttribute('data-cos-back') || cards[0].src;
        if (img.src !== back) img.src = back;
        img.hidden = false;
        count.textContent = String(n);
        count.hidden = false;
      } else {
        img.hidden = true;
        count.hidden = true;
      }
    }
    syncHandPile();
    // ⚠ BOTH childList AND attributes are load-bearing, not one-or-the-other. The engine's initial
    // paint replaces theirHandSlot's whole subtree with generic '/concat/CardBack.webp' images
    // (childList mutation) — but GameLayoutShared's ApplyCosmeticCardBacks() then rewrites each
    // face-down <img>'s src IN PLACE to the viewer's real cosmetic back (an attribute mutation on
    // the SAME node, run on every board update per its own comment). childList-only missed that
    // second step entirely: measured, the pile stayed frozen on the generic CardBack.webp forever
    // while the real hand cards correctly showed the resolved cosmetic path. attributeFilter keeps
    // this from firing on unrelated churn (e.g. a selection-highlight class toggling) elsewhere in
    // the subtree; ApplyCosmeticCardBacks' own `data-cos-back !== back` guard stops any feedback
    // loop from this observer's reads triggering more of the writes it is watching for.
    new MutationObserver(syncHandPile).observe(slot, {
      childList: true, subtree: true, attributes: true, attributeFilter: ['src', 'data-cos-back']
    });
  })();
</script>

<?php include __DIR__ . '/GameLayoutShared.php'; ?>
