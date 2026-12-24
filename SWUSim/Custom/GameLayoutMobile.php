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
    .swu-m-section { padding: 4px 6px; border-bottom: 1px solid transparent; }
    .swu-m-section.is-mine, .swu-m-section.is-theirs { background: transparent; }   /* owner 2026-12-18: no green / red tint */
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
    /* 2-player phone: 3 cards per arena row (NextTurn.php CalculateCardSize solves the card size from this 8px column gap; keep the two in sync).
       Row gap stays 20px. */
    #swuMobileRoot.swu-m2:not(.swu-m3) #theirSpaceArena, #swuMobileRoot.swu-m2:not(.swu-m3) #mySpaceArena,
    #swuMobileRoot.swu-m2:not(.swu-m3) #theirGroundArena, #swuMobileRoot.swu-m2:not(.swu-m3) #myGroundArena { column-gap: 8px !important; }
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
        border-bottom: 1px solid transparent;
        /* Playmat (mobile): ApplyCosmeticPlaymats() sets the per-side mat image on
           this element; `cover` + top-anchor shows the top slice — matching the
           top-anchored desktop mats and the profile preview. */
        background-position: center top; background-size: cover; background-repeat: no-repeat;
    }
    /* Faint side tint — the base look when no playmat is set. */
    /* Owner 2026-12-18: the green / red side tints are OFF (no colour overlay on the rows; playmats off = plain table). */
    .swu-m-arena-row.is-mine, .swu-m-arena-row.is-theirs { background-color: transparent; }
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
        /* Gameboard redesign: the glowing HUD frame is GONE (owner 2026-12-18) — no border, no glow; only the corner brackets remain. The border stays as a
           transparent 1px so the column keeps its size. */
        border: 1px solid transparent; border-radius: 4px; box-shadow: none;
    }
    /* Pre-drawn PEAK layer that animates opacity only. z-index 0 + first child: under the cards
       (z-index 1) and under the shared ::after wash, exactly where the old element's own shadow sat.
       Higher specificity than `.swu-m-arena-col > *` below, which would otherwise make it relative. */
    .swu-m-arena-col > .swu-arena-glow {
        position: absolute; inset: -1px; z-index: 0; pointer-events: none;
        border: 1px solid rgba(var(--accent-rgb),0.29); border-radius: 4px;
        box-shadow: 0 0 13px rgba(var(--accent-rgb),0.22), inset 0 0 18px rgba(var(--accent-rgb),0.09);
        opacity: 0; will-change: opacity;
        animation: none; display: none;   /* redesign: the pulsing glow layer is off */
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
        filter: none;   /* redesign: no glow on the brackets */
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
    /* Owner 2026-12-18: the corner brackets are OFF too — no HUD arena border at all (phone, table). The scrim stays. */
    .swu-m-arena-col::before { display: none; }
    /* Owner 2026-12-18: a thin grey line splits Space | Ground, like the player divider. It reuses the second column's (now free) ::before, 2px wide, centred in the
       6px gap between the columns (left: -4px = gap/2 + half the line), faded at the ends. Out of flow, behind the cards. */
    .swu-m-arena-col + .swu-m-arena-col::before {
        display: block; content: ''; position: absolute; top: 0; bottom: 0; left: -4px; right: auto; width: 2px; z-index: 0; pointer-events: none; filter: none;
        background: linear-gradient(180deg, transparent, rgba(170,178,190,0.20) 10%, rgba(170,178,190,0.20) 90%, transparent);
    }

    /* ── Leader / Base row ───────────────────────────────────────────────────── */
    .swu-m-centers {
        display: flex; gap: var(--swu-m-gap); justify-content: center;
        padding: 6px; border-bottom: 1px solid transparent;
    }
    .swu-m-centers.is-mine, .swu-m-centers.is-theirs { background: transparent; }   /* owner 2026-12-18 */
    .swu-m-center { flex: 1 1 0; max-width: 48%; display: flex; justify-content: center; }
    .swu-m-center > div { width: 100%; display: flex; justify-content: center; }
    /* Consolidated single row: 4 zones, mine (left half) | theirs (right half).
       Extra side padding squishes the cards inward so the turn-indicator bars at the
       screen edges have room. */
    .swu-m-centers-row {
        gap: 4px; padding: 6px 30px;
        background: transparent;   /* owner 2026-12-18: no green / red tint */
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
    /* The desktop TABLE HUD (.swu-t2-hud) and the redesigned phone HUD (.swu-m-hud) are TOP bars: the list drops DOWN there, not up off the top of the screen. */
    .swu-t2-hud .swu-hr-wrap .swu-hr-pop, .swu-m-hud .swu-hr-wrap .swu-hr-pop { top: calc(100% + 6px); bottom: auto; left: 0; right: auto; }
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
<style id="swuM2Css">
/* ═══════════ GAMEBOARD REDESIGN — STAGE 2: the two-player PHONE board ═══════════════════════════════════════════════
   Scoped to #swuMobileRoot.swu-m2, which only a two-player game gets (a multi-seat table keeps today's markup: Stage 3).
   GameLayoutMobile does NOT inherit GameLayout.php's CSS, so the tray, bands, chip, pips and turn pointer written for the
   desktop board are re-stated here, phone-sized. Every rule carries `#swuMobileRoot.swu-m2` (id + class) so it outranks the
   legacy phone rules above without !important, except where the Core renderer writes inline styles.
   LAYOUT, top to bottom:
     HUD strip (sticky):  Round · Phase ····· [Undo ▾] [⚙] [chat + steel unread badge]
     THEIR mat:           [hand · Purge ‖ Discard · Deck]  /  [name · chip ····· resources]  → arenas → [leader │ base]
     the edge (their / my turn pointer lives on it)
     MY mat:              [base │ leader] → arenas → [You ····· resources] → [name · chip] → hand → [piles ····· Initiative Pass]
   Their band is YOURS MIRRORED top to bottom. The log + chat live in #swuTray, a sheet over the board (no Dock on a phone). */
#swuMobileRoot.swu-m2 {
    --swu-m-arena-h: 156px;                 /* two card rows still fit; the slot scrolls beyond (as before) */
    --m2-pile: 40px;                        /* a pile IS its card: square art. 40 = the mock's phone pile (~0.8x a hand card; was 44 = 0.92x) */
    --m2-pile-gap: 10px;
    --m2-mat-r: 18px;
}

/* ── HUD strip ─────────────────────────────────────────────────────────────────────────────────────────────────── */
#swuMobileRoot.swu-m2 > #swuSidebar {
    order: -2; position: sticky; top: 0; z-index: 50; margin: 0; padding: 0; flex: none;   /* above every pile badge / the Purge line (z 30-31) that scrolls under it */
    background: linear-gradient(180deg, rgba(16,21,29,0.97), rgba(8,12,18,0.95));
    border-top: 0; border-bottom: 1px solid rgba(196,208,220,0.20); box-shadow: 0 6px 14px rgba(0,0,0,0.35);
}
#swuMobileRoot.swu-m2 #swuSidebarHeader { padding: 6px 10px; gap: 8px; }
#swuMobileRoot.swu-m2 .swu-header-right { display: flex; align-items: center; gap: 6px; }
#swuMobileRoot.swu-m2 .swu-gear-btn { font-size: 30px; line-height: 1; padding: 0 2px; }
#swuMobileRoot.swu-m2 #swuChatBtn {
    display: inline-flex; align-items: center; justify-content: center; position: relative;
    width: 36px; height: 32px; padding: 0; cursor: pointer; margin: 0;
    color: var(--swu-log-default, #cfd6df);
    background: linear-gradient(180deg, rgba(60,70,84,0.85), rgba(34,41,51,0.92));
    border: 1px solid rgba(196,208,220,0.25); border-radius: 4px;
}
#swuMobileRoot.swu-m2 #swuChatBtn[aria-expanded="true"] { color: #f2d98f; border-color: rgba(200,151,30,0.7); }
#swuMobileRoot.swu-m2 #swuChatBtn svg { width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 1.8; }
/* Unread badge: STEEL (not gold/red), and it counts CHAT only — log lines never bump it. */
#swuMobileRoot.swu-m2 #swuChatBadge {
    position: absolute; top: -7px; right: -7px; min-width: 17px; height: 17px; padding: 0 4px;
    box-sizing: border-box; border-radius: 9px; font: 700 10px/17px var(--swu-font-label);
    text-align: center; color: #0b0f14; background: #aebccd; box-shadow: 0 0 0 2px rgba(11,15,20,0.9);
}
#swuMobileRoot.swu-m2 #swuChatBadge[hidden] { display: none; }

/* ── The log & chat SHEET ──────────────────────────────────────────────────────────────────────────────────────── */
#swuMobileRoot.swu-m2 #swuTray {
    position: fixed; z-index: 9000; left: 8px; right: 8px; top: calc(var(--swu-m-hud-h, 48px) + 6px); bottom: 8px;   /* above every card badge */
    display: none; flex-direction: column; min-height: 0; overflow: hidden;
    background: linear-gradient(165deg, rgb(26,32,41), rgb(8,12,18));
    border: 1px solid rgba(196,208,220,0.25); border-radius: 14px; box-shadow: 0 16px 40px rgba(0,0,0,0.6);
    animation: swuM2SheetIn 180ms ease-out;
}
#swuMobileRoot.swu-m2 #swuTray.is-open { display: flex; }
/* The turn-edge glow is a body-level overlay (z 4999) that would draw OVER the sheet: hide it while the sheet is open. */
html.swu-m-sheet #turn-miasma-overlay { visibility: hidden !important; }
@keyframes swuM2SheetIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) { #swuMobileRoot.swu-m2 #swuTray { animation: none; } }
#swuMobileRoot.swu-m2 #swuTray > * { flex: none; }
#swuMobileRoot.swu-m2 #swuTrayHead { display: flex; align-items: center; gap: 6px; padding: 10px 12px 8px; border-bottom: 1px solid rgba(196,208,220,0.18); }
#swuMobileRoot.swu-m2 .swu-tray-title { margin-right: auto; font: 700 13px/1 var(--swu-font-label); letter-spacing: 0.14em; text-transform: uppercase; color: #dde4ec; }
#swuMobileRoot.swu-m2 .swu-tray-btn, #swuMobileRoot.swu-m2 .swu-tray-tab {
    font: 700 10px/1 var(--swu-font-label); letter-spacing: 0.12em; text-transform: uppercase; cursor: pointer;
    padding: 7px 10px; color: #b9c4d1; border-radius: 4px; margin: 0;
    background: linear-gradient(180deg, rgba(60,70,84,0.7), rgba(34,41,51,0.85)); border: 1px solid rgba(196,208,220,0.25);
}
#swuMobileRoot.swu-m2 .swu-tray-tab[aria-selected="true"] { color: #f2d98f; border-color: rgba(200,151,30,0.75); background: linear-gradient(180deg, rgba(86,74,40,0.55), rgba(44,40,28,0.8)); }
#swuMobileRoot.swu-m2 #swuTrayTabs { display: flex; gap: 6px; padding: 8px 12px 4px; }
#swuMobileRoot.swu-m2 #swuTray #swuLastPlayedSection { display: block; margin: 6px 12px 0; padding: 7px 10px; border: 1px solid rgba(196,208,220,0.16); border-radius: 6px; background: rgba(255,255,255,0.03); }
#swuMobileRoot.swu-m2 #swuTray .swu-sidebar-section-label { font: 700 9px/1 var(--swu-font-label); letter-spacing: 0.16em; text-transform: uppercase; color: rgba(255,255,255,0.45); }
#swuMobileRoot.swu-m2 #swuTray #swuLogLabel { margin: 10px 12px 4px; }
#swuMobileRoot.swu-m2 #swuTray #swuLogPanel { flex: 1 1 auto; min-height: 0; max-height: none; overflow-y: auto; padding: 0 12px; font-size: 13px; }
/* margin, not padding: the composer must span the chat COLUMN exactly (swusim-chat-sidebar-fit-xbrowser.mjs), so the column IS the inset box */
#swuMobileRoot.swu-m2 #swuTray #swuChatMount { margin: 0 12px 10px; padding: 8px 0 0; border-top: 1px solid rgba(196,208,220,0.18); }
#swuMobileRoot.swu-m2 #swuLogPanel[data-filter="chat"] > .swu-log-entry:not(.swu-log-CHAT) { display: none; }
#swuMobileRoot.swu-m2 #swuLogPanel[data-filter="log"]  > .swu-log-CHAT { display: none; }

/* ── The mats: ROUNDED, and every seat's content sits INSIDE its own. ─────────────────────────────────────────── */
#swuMobileRoot.swu-m2 .swu-m-mat {
    display: flex; flex-direction: column; gap: 6px; box-sizing: border-box; flex: none;
    margin: 0 16px; padding: 8px 8px 6px; border: 1px solid transparent;   /* owner 2026-12-18: no hairline border on the mat (transparent, so the box size is unchanged) */
    border-radius: var(--m2-mat-r); background-position: center; background-size: cover; background-repeat: no-repeat;
}
#swuMobileRoot.swu-m2 .swu-m-mat.is-mine, #swuMobileRoot.swu-m2 .swu-m-mat.is-theirs { background-color: transparent; }   /* owner 2026-12-18: no green / red tint */
#swuMobileRoot.swu-m2 .swu-m-mat.is-theirs { margin-top: 6px; padding-bottom: 4px; }
#swuMobileRoot.swu-m2 .swu-m-mat.is-mine   { margin-bottom: 8px; padding-top: 4px; flex: 1 0 auto; }
#swuMobileRoot.swu-m2 .swu-m-edge { flex: none; height: 22px; }       /* the turn pointers hang into this gap */
#swuMobileRoot.swu-m2 .swu-m-arenas { display: flex; gap: 6px; }
#swuMobileRoot.swu-m2 .swu-m-arenas > .swu-m-arena-col { flex: 1 1 0; min-width: 0; }
#swuMobileRoot.swu-m2 .swu-m-lb { padding: 2px 0; border-bottom: 0; background: none; gap: 8px; }
#swuMobileRoot.swu-m2 .swu-m-lb .swu-m-center { max-width: none; flex: 1 1 0; min-width: 0; }
#swuMobileRoot.swu-m2 .swu-m-section { padding: 0; border-bottom: 0; background: none; }
#swuMobileRoot.swu-m2 .swu-m-center .swu-base-health { bottom: calc(100% + 3px); }

/* ── Turn pointer: a glowing triangle in the ACTIVE player's base colour, on the centre-line side of their base, pointing at it.
      The colour is read off the base's own health bar (--hb-c), so the two can never disagree. Pure presentation. ───── */
#swuMobileRoot.swu-m2 .swu-turn-ptr {
    position: absolute; left: 50%; width: 40px; height: 11px; margin-left: -20px; display: none;
    pointer-events: none; z-index: 5; --ptr-c: #c9ced6;
    background: linear-gradient(180deg, color-mix(in oklab, var(--ptr-c) 55%, white), var(--ptr-c));
    filter: drop-shadow(0 0 5px var(--ptr-c)) drop-shadow(0 0 10px var(--ptr-c));
}
#swuMobileRoot.swu-m2 .swu-turn-ptr.is-on { display: block; }
/* The OLD turn cue (the green / red screen-edge spikes of #turn-miasma-overlay) is gone on the 2-player board now that the pointer says whose turn it is (owner 2026-12-18). The "Waiting for the other player" pill stays.
   Kept on the multi-seat phone (.swu-m3) and the table: their home tiles / table have no pointer. */
html:has(#swuMobileRoot.swu-m2:not(.swu-m3)) #turn-miasma-overlay .turn-edge-glyph { display: none !important; }
#swuMobileRoot.swu-m2 .swu-turn-ptr-bot { top: -26px; clip-path: polygon(0 0, 100% 0, 50% 100%); }       /* above my base (and its bar), pointing DOWN */
#swuMobileRoot.swu-m2 .swu-turn-ptr-top { bottom: -15px; clip-path: polygon(50% 0, 100% 100%, 0 100%); } /* below their base, pointing UP */

/* ── The bands ─────────────────────────────────────────────────────────────────────────────────────────────────── */
#swuMobileRoot.swu-m2 .swu-m-band { background: none; border: 0; min-height: 0; padding: 0; gap: 8px; }
#swuMobileRoot.swu-m2 .swu-m-pile-label, #swuMobileRoot.swu-m2 .swu-init-placeholder { display: none; }
/* THEIR band: a two-line grid, MY band's mirror — piles + hand against their edge, then name · meters. */
#swuMobileRoot.swu-m2 #swuTheirControlBand {
    display: grid; grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "hand piles" "who res"; align-items: center; row-gap: 4px; column-gap: 8px;
}
#swuMobileRoot.swu-m2 #swuTheirControlBand .swu-m-hand-pile-wrap { grid-area: hand; justify-self: start; }
#swuMobileRoot.swu-m2 #swuTheirControlBand .swu-m-piles  { grid-area: piles; justify-self: end; }
#swuMobileRoot.swu-m2 #swuTheirControlBand .swu-band-who { grid-area: who; }
#swuMobileRoot.swu-m2 #swuTheirControlBand .swu-res-badge { grid-area: res; justify-self: end; }
/* the hand: ONE face-down card + its count (the phone's existing summary), the same square footprint as a pile */
#swuMobileRoot.swu-m2 .swu-m-hand-pile-slot { width: var(--m2-pile); height: var(--m2-pile); display: flex; align-items: center; justify-content: center; }
#swuMobileRoot.swu-m2 .swu-m-hand-pile-slot img { width: var(--m2-pile); height: var(--m2-pile); object-fit: cover; border-radius: 6px; }
#swuMobileRoot.swu-m2 .swu-m-hand-count {
    bottom: 4px; left: 50%; min-width: 22px; width: auto; height: auto; padding: 0 5px; border: 0; border-radius: 0; box-sizing: border-box;
    font: 700 11px/1.3 var(--swu-font-ui); color: #eef2f6; text-shadow: none; background: rgba(6,9,13,0.9); box-shadow: inset 0 0 0 1px rgba(196,208,220,0.30);
    clip-path: polygon(3px 0, 100% 0, 100% calc(100% - 3px), calc(100% - 3px) 100%, 0 100%, 0 3px);
}
/* MY band: line 1 (You · resources), line 2 (name · chip) */
#swuMobileRoot.swu-m2 .swu-m-l1 { display: flex; align-items: center; justify-content: flex-end; gap: 8px; min-height: 24px; }
#swuMobileRoot.swu-m2 .swu-m-wholine { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-height: 24px; margin: 6px 0 3px; padding: 0 2px; }   /* 6px: the clipped foot of the fan never touches the text */
#swuMobileRoot.swu-m2 .swu-m-wholine > .swu-band-who { flex: 1 1 auto; min-width: 0; }
#swuMobileRoot.swu-m2 .swu-m-wholine > .swu-m-l1 { flex: none; }
#swuMobileRoot.swu-m2 .swu-band-role { display: block; font: 700 10px/1 var(--swu-font-label); letter-spacing: 0.185em; text-transform: uppercase;
    color: rgba(198,208,220,0.62); text-shadow: 0 1px 4px rgba(0,0,0,0.85); }
#swuMobileRoot.swu-m2 .swu-band-who { display: flex; align-items: center; gap: 8px; min-width: 0; min-height: 24px; }
#swuMobileRoot.swu-m2 .swu-band-name {
    order: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    font: 700 14px/1.05 var(--swu-font-label); letter-spacing: 0.045em; text-transform: uppercase; color: #eef2f6; text-shadow: 0 1px 6px rgba(0,0,0,0.85);
}
/* Holder-only on a phone (owner ruling 2026-12-17): no ghost "No Initiative" chip. */
#swuMobileRoot.swu-m2 .swu-band-noinit { display: none; }
#swuMobileRoot.swu-m2 .swu-band-who .swu-init-control { order: 2; width: auto; height: auto; flex-direction: row; gap: 0; flex: none; }
#swuMobileRoot.swu-m2 .swu-band-who .swu-init-control.swu-init-control .swu-init-hex {   /* doubled class: outranks the shared .is-mine.is-claimed rim */
    width: auto; height: 22px; padding: 1px; background: linear-gradient(180deg, #f2c67f, #d8a251) !important; filter: none; display: inline-flex; align-items: center; box-sizing: border-box;   /* owner 2026-12-18: GOLD when you hold it */
    clip-path: polygon(6px 0, 100% 0, 100% calc(100% - 6px), calc(100% - 6px) 100%, 0 100%, 0 6px);
}
#swuMobileRoot.swu-m2 .swu-band-who #swuInitHexText {
    padding: 0 10px; background: linear-gradient(135deg, #f2c67f 0%, #d8a251 100%) !important;
    clip-path: polygon(5px 0, 100% 0, 100% calc(100% - 5px), calc(100% - 5px) 100%, 0 100%, 0 5px);
}
#swuMobileRoot.swu-m2 .swu-band-who .swu-init-fill { background: linear-gradient(180deg, #f2d98f, #c8971e) !important; }   /* !important: the shared .is-mine/.is-theirs fill rule (0,3,0) is !important and painted the claimed chip coral/green */
#swuMobileRoot.swu-m2 .swu-band-who .swu-init-word { font: 700 9px/1 var(--swu-font-label); letter-spacing: 0.185em; color: #2a1c06; text-shadow: none; }
#swuMobileRoot.swu-m2 .swu-band-who .swu-init-control.is-claimed .swu-init-word { color: #2a1c06; }
#swuMobileRoot.swu-m2 .swu-band-who .swu-init-control.swu-init-control.is-takeable .swu-init-hex, #swuMobileRoot.swu-m2 .swu-band-who .swu-init-control.swu-init-control.is-claimed .swu-init-hex { filter: none !important; }
/* MY band line 3: the piles, then [Initiative][Pass] against the right edge. */
#swuMobileRoot.swu-m2 #swuMyControlBand { display: flex; align-items: center; gap: 8px; padding: 0; min-height: var(--m2-pile); }
#swuMobileRoot.swu-m2 #swuMyControlBand > #swuInitControl { display: none; }   /* the default home is only a parking spot until updateInitiative() runs */
#swuMobileRoot.swu-m2 .swu-m-footer-stack { position: sticky; bottom: 0; z-index: 25; margin: auto -4px 0; padding: 5px 4px 3px; border-radius: 12px;   /* margin-top:auto: with spare room the footer sinks to the mat's foot */
    background: linear-gradient(180deg, rgba(8,12,18,0), rgba(8,12,18,0.88) 22%); }
/* The button group takes whatever the piles leave (flex 1 1 auto, NOT a shrink-wrapped box: its children are flex-basis 0, so a box sized by its
   content collapsed to ~100px at 360 and clipped "INITIATIVE"); the buttons share it equally, right-aligned. */
#swuMobileRoot.swu-m2 #swuPassControl { flex: 1 1 auto; min-width: 0; flex-direction: row; align-items: center; justify-content: flex-end; gap: 6px; margin-left: 0; }
#swuMobileRoot.swu-m2 #swuPassControl > :not([hidden]) { flex: 1 1 0; min-width: 0; max-width: 118px; }
#swuMobileRoot.swu-m2 #swuPassControl .swu-init-pass-btn, #swuMobileRoot.swu-m2 #swuPassControl .swu-m-takeinit-btn { width: 100%; padding: 8px 6px; letter-spacing: 0.1em; white-space: nowrap; text-align: center; }

/* ── Piles: Purge ‖ Discard · Deck, UNLABELLED, the count badge ON the card 4–8px off its bottom ─────────────────── */
#swuMobileRoot.swu-m2 .swu-m-piles { display: flex; flex-direction: row-reverse; align-items: stretch; gap: var(--m2-pile-gap); flex: none; }
#swuMobileRoot.swu-m2 .swu-m-piles > .swu-m-pile { position: relative; display: block; width: var(--m2-pile); height: var(--m2-pile); }
#swuMobileRoot.swu-m2 .swu-m-piles > .swu-m-pile > div:not(.swu-m-pile-label) {
    width: var(--m2-pile); height: var(--m2-pile); min-width: 0; min-height: 0; max-height: none; overflow: visible; display: block; position: relative;
    border-radius: 7px;
}
#swuMobileRoot.swu-m2 .swu-m-piles .swu-m-pile img:not(.counter-image-icon) { width: var(--m2-pile) !important; height: var(--m2-pile) !important; border-radius: 7px; }
#swuMobileRoot.swu-m2 .swu-m-piles .swu-m-pile > div:not(.swu-m-pile-label):not(:has(img)) { border: 1px dashed rgba(196,208,220,0.30); background: rgba(6,9,13,0.35); box-sizing: border-box; }
/* No card stack on the Deck: the Core renderer adds offset layer spans + padding; the pile is JUST its card. */
#swuMobileRoot.swu-m2 .swu-m-piles .tcg-single-zone-stack { padding: 0 !important; }
#swuMobileRoot.swu-m2 .swu-m-piles .tcg-single-zone-stack > span[aria-hidden="true"] { display: none !important; }
#swuMobileRoot.swu-m2 .swu-m-piles #myDeckWrapper, #swuMobileRoot.swu-m2 .swu-m-piles #theirDeckWrapper,
#swuMobileRoot.swu-m2 .swu-m-piles [id$="Wrapper"] { overflow: visible !important; }
/* Count badge (the engine's zone bubble via the renderer's --zone-count-* hooks; the deck's own .swu-pile-count; a CSS "0" when empty) */
#swuMobileRoot.swu-m2 .swu-m-piles > .swu-m-pile {
    --zone-count-top: auto; --zone-count-bottom: 4px; --zone-count-left: 50%; --zone-count-right: auto;
    --zone-count-margin-right: 0px; --zone-count-transform: translateX(-50%);
    --zone-count-size: auto; --zone-count-radius: 0px; --zone-count-border-width: 0px;
    --zone-count-surface: rgba(6,9,13,0.9); --zone-count-shadow: inset 0 0 0 1px rgba(196,208,220,0.30);
    --zone-count-font-family: var(--swu-font-ui); --zone-count-font-size: 11px; --zone-count-font-weight: 700;
    --zone-count-line-height: 1.3; --zone-count-text: #eef2f6; --zone-count-text-shadow: none;
}
#swuMobileRoot.swu-m2 .swu-m-piles .counter-bubble, #swuMobileRoot.swu-m2 .swu-m-piles .swu-pile-count,
#swuMobileRoot.swu-m2 .swu-m-piles > .swu-m-pile:nth-child(n+2):not(:has(img))::before {
    zoom: 1; box-sizing: border-box; min-width: 22px; padding: 0 5px; text-align: center; border-radius: 0; border: 0;
    font: 700 11px/1.3 var(--swu-font-ui); color: #eef2f6; letter-spacing: 0; background: rgba(6,9,13,0.9);
    box-shadow: inset 0 0 0 1px rgba(196,208,220,0.30);
    clip-path: polygon(3px 0, 100% 0, 100% calc(100% - 3px), calc(100% - 3px) 100%, 0 100%, 0 3px);
}
#swuMobileRoot.swu-m2 .swu-m-piles .counter-bubble { position: absolute !important; left: 50% !important; right: auto !important; top: auto !important; bottom: 4px !important;
    transform: translateX(-50%) !important; margin: 0 !important; }
#swuMobileRoot.swu-m2 .swu-m-piles .swu-pile-count { left: 50%; bottom: 4px; transform: translateX(-50%); }
#swuMobileRoot.swu-m2 .swu-m-piles .swu-pile-count[hidden] { display: block; }     /* an empty deck still says 0 */
#swuMobileRoot.swu-m2 .swu-m-piles > .swu-m-pile:nth-child(n+2):not(:has(img))::before { content: "0"; position: absolute; left: 50%; bottom: 4px; transform: translateX(-50%); z-index: 2; }
/* Exile / Purge (3rd in DOM): a subtle cool-white glow; the card DIMMED behind the Hidden-status mist; a solid WHITE line after it (out of play). */
#swuMobileRoot.swu-m2 .swu-m-piles > .swu-m-pile:nth-child(3) { border-radius: 7px; box-shadow: 0 0 8px 1px rgba(220,235,255,0.30), 0 0 20px 4px rgba(170,205,255,0.16); }
#swuMobileRoot.swu-m2 .swu-m-piles > .swu-m-pile:nth-child(3):not(:has(img)) { box-shadow: 0 0 6px 1px rgba(255,255,255,0.14), inset 0 0 8px rgba(255,255,255,0.06); }
#swuMobileRoot.swu-m2 .swu-m-piles > .swu-m-pile:nth-child(3) img:not(.counter-image-icon) { filter: brightness(0.55) saturate(0.7); }
#swuMobileRoot.swu-m2 .swu-m-piles > .swu-m-pile:nth-child(3):has(img)::before {
    content: ""; position: absolute; inset: 0; z-index: 2; pointer-events: none; border-radius: 7px;
    background: url('./Assets/Overlays/smoke-overlay.webp') center / cover no-repeat; filter: brightness(1.2);
}
#swuMobileRoot.swu-m2 .swu-m-piles > .swu-m-pile:nth-child(3) .counter-bubble, #swuMobileRoot.swu-m2 .swu-m-piles > .swu-m-pile:nth-child(3) .swu-pile-count { z-index: 3; }
#swuMobileRoot.swu-m2 .swu-m-piles > .swu-m-pile:nth-child(3)::after {
    content: ""; position: absolute; top: 0; bottom: 0; width: 2px; background: #fff; pointer-events: none; right: calc(var(--m2-pile-gap) / -2 - 1px); z-index: 31;
}

/* The Core renderer wraps a pile card in span(margin 1) > a(margin 1, inline-block) > img(border 1, inline): left alone the card sits 2px inside
   its slot, 4px bigger than it, and the inline img leaves a descender gap under it (which pushed the count badge to the slot's very bottom).
   The pile's card must BE the pile box, so the badge's 4px is measured from the card. */
#swuMobileRoot.swu-m2 .swu-m-piles [data-mzid], #swuMobileRoot.swu-m2 .swu-m-piles [data-mzid] > a { margin: 0 !important; display: block; }
#swuMobileRoot.swu-m2 .swu-m-piles .swu-m-pile img:not(.counter-image-icon) { display: block; box-sizing: border-box; }
#swuMobileRoot.swu-m2 .swu-m-piles span[id$="Discard"], #swuMobileRoot.swu-m2 .swu-m-piles span[id$="Purged"] { display: block !important; }
/* Narrow phones (360): the piles shrink a notch so [Purge ‖ Discard · Deck │ Initiative Pass] still fits one line. */
@media (max-width: 380px) {
    #swuMobileRoot.swu-m2 { --m2-pile: 36px; --m2-pile-gap: 8px; }
    #swuMobileRoot.swu-m2 .swu-m-mat { margin-left: 13px; margin-right: 13px; padding-left: 6px; padding-right: 6px; }
    #swuMobileRoot.swu-m2 #swuPassControl { gap: 4px; }
    #swuMobileRoot.swu-m2 #swuPassControl > :not([hidden]) { min-width: 0; }
    #swuMobileRoot.swu-m2 #swuPassControl .swu-init-pass-btn, #swuMobileRoot.swu-m2 #swuPassControl .swu-m-takeinit-btn { padding: 8px 4px; letter-spacing: 0.06em; font-size: 8.5px; }
}

/* ── PHONE ACTION BUTTONS (owner 2026-12-18, the desktop pass): NARROWER and TALLER, in the homepage's flat steel look — a 1px steel rim gradient, a flat steel plane, a TL / BR chamfer,
   NO glow; Pass is steel too (owner 2026-12-18). Cells are 72px wide (were 87–118 / ~93 in the 2×2 grid), 40px tall on the 2P board's single row and 34px per row in the multi-seat 2×2 grid
   (were ~25 / 19). Placed AFTER the 2P / multi-seat rules above: same (1,3,0) specificity as the legacy `.swu-init-pass-btn` / `.swu-m-takeinit-btn` rules, so ORDER decides. */
#swuMobileRoot.swu-m2 #swuPassControl > :not([hidden]) { flex: 0 1 72px; max-width: 72px; }
#swuMobileRoot.swu-m2 #swuPassControl .swu-init-pass-btn, #swuMobileRoot.swu-m2 #swuPassControl .swu-m-takeinit-btn {
    width: 100%; height: 40px; padding: 0 3px; box-sizing: border-box; letter-spacing: 0.06em; font-size: 10px;
    background: linear-gradient(180deg, rgba(196,214,238,0.62), rgba(120,142,172,0.24) 76%); color: #e8edf3; text-shadow: none; filter: none;
    font-weight: 700; white-space: nowrap;
    clip-path: polygon(6px 0, 100% 0, 100% calc(100% - 6px), calc(100% - 6px) 100%, 0 100%, 0 6px);
}
#swuMobileRoot.swu-m2 #swuPassControl .swu-init-pass-btn::before, #swuMobileRoot.swu-m2 #swuPassControl .swu-m-takeinit-btn::before {
    inset: 1px; background: linear-gradient(180deg, #2c343f, #1e252d);
    clip-path: polygon(5.4px 0, 100% 0, 100% calc(100% - 5.4px), calc(100% - 5.4px) 100%, 0 100%, 0 5.4px);
}
#swuMobileRoot.swu-m2 #swuPassControl .swu-init-pass-btn:active, #swuMobileRoot.swu-m2 #swuPassControl .swu-m-takeinit-btn:active { transform: none; }
#swuMobileRoot.swu-m2 #swuPassControl .swu-init-pass-btn:active::before, #swuMobileRoot.swu-m2 #swuPassControl .swu-m-takeinit-btn:active::before { background: linear-gradient(180deg, #1e252d, #2c343f); }
@media (max-width: 380px) {
    #swuMobileRoot.swu-m2 #swuPassControl .swu-init-pass-btn, #swuMobileRoot.swu-m2 #swuPassControl .swu-m-takeinit-btn { padding: 0 2px; letter-spacing: 0.03em; font-size: 9px; }
}
/* ── MIDLINE DIVIDER (2P phone): a faint grey 4px band down the middle of the gap between the two mats — .swu-m-edge is the 22px gap the turn pointers hang into. z-index 0 under the pointers
   (z 5, inside the mats), out of flow (absolute), so no size shifts. The multi-seat boards have no opponent / your-half gap, so they get none. */
#swuMobileRoot.swu-m2 .swu-m-edge { position: relative; }
#swuMobileRoot.swu-m2 .swu-m-edge::before { content: ""; position: absolute; left: 0; right: 0; top: 50%; height: 4px; margin-top: -2px; z-index: 0; pointer-events: none;
    background: linear-gradient(90deg, transparent, rgba(170,178,190,0.20) 8%, rgba(170,178,190,0.20) 92%, transparent); }

/* ── Resources & credits: the badge keeps its engine ids but shows the band's own text (stacked on a phone) ───────────── */
#swuMobileRoot.swu-m2 .swu-res-badge-btn { flex-direction: row; gap: 0; padding: 0; font: inherit; }
#swuMobileRoot.swu-m2 .swu-res-badge-btn .swu-res-img, #swuMobileRoot.swu-m2 .swu-res-badge-btn #swuMyResCount, #swuMobileRoot.swu-m2 .swu-res-badge-btn #swuTheirResCount { display: none; }
#swuMobileRoot.swu-m2 .swu-band-meters { display: flex; flex-direction: column; align-items: flex-end; gap: 1px; }
#swuMobileRoot.swu-m2 .swu-band-pips { display: flex; align-items: center; }
#swuMobileRoot.swu-m2 .swu-band-pipsrow { display: none; }                   /* text only on a phone, as the mock */
#swuMobileRoot.swu-m2 .swu-band-pipsn { font: 700 9px/1.15 var(--swu-font-label); letter-spacing: 0.16em; text-transform: uppercase;
    color: rgba(198,208,220,0.62); text-shadow: 0 1px 4px rgba(0,0,0,0.85); white-space: nowrap; }
#swuMobileRoot.swu-m2 .swu-band-pipsn b { font-size: 13px; letter-spacing: 0; color: #eef2f6; }
#swuMobileRoot.swu-m2 .swu-band-pips--credit .swu-band-pipsn b { color: #f2d98f; }
#swuMobileRoot.swu-m2 #swuMyWholine .swu-m-l1 .swu-band-meters { flex-direction: row; align-items: center; gap: 12px; }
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
// Gameboard redesign: which phone board this page gets (Stage 2 = 2P, Stage 3 = 3+ seats; Always Two keeps today's markup).
// Always Two (the 2x2 table's embedded halves, and the 1v1 boards of a 4P Always Two game) is NOT a Twin Suns table: each phone half is a 1v1 board in a 4-seat game,
// laid out by the table page (swusim-alwaystwo-xbrowser pins its leader/base rows). It keeps today's markup, exactly as before Stage 3.
$swuSeats = function_exists('SeatCountForGame') ? SeatCountForGame() : 2;
$swuA2 = (function_exists('SWUIsAlwaysTwo') && SWUIsAlwaysTwo()) || in_array(strval($_GET['swuEmbed'] ?? ''), ['a2', 'a2side'], true);
$swuMulti = !$swuTblOn && $swuSeats > 2 && !$swuA2;   // Stage 3: Twin Suns 3P/4P + Team Suns on a phone
// The redesigned phone board: a 2P game (Stage 2) AND a multi-seat game (Stage 3, where the Home rows stand in for THEIR mat). The seat count is the test, NOT
// `!$swuTblOn`: SWUTableLayoutKind() is '' for EVERY phone request (the table is a desktop layout), so a 3P/4P phone game has $swuTblOn false too.
$swuM2 = !$swuTblOn && ($swuSeats <= 2 || $swuMulti);
$tr = function (string $row) use ($swuTblOn) { return $swuTblOn ? ' data-trow="' . $row . '"' : ''; };
// Table seat bands (gameboard redesign): the small-caps role over a seat's name — You / Teammate / Opponent. Your own seat is "You"; in a team game (Team Suns /
// 4P Always Two) the seat on your side is your Teammate; everyone else is an Opponent. Printed server-side so the label is there before any script runs.
$swuTblViewerSeat = $swuTblOn ? intval($swuTbl['seating']['left']['bottom']) : 0;
$swuTblRole = function (int $seat) use ($swuTblViewerSeat) {
    if ($seat === $swuTblViewerSeat) return 'You';
    return (function_exists('SWUIsTeamGame') && SWUIsTeamGame() && SWUTeamOf($seat) === SWUTeamOf($swuTblViewerSeat)) ? 'Teammate' : 'Opponent';
};
?>
<div id="swuMobileRoot"<?php echo $swuTblOn ? ' class="swu-table swu-t2' . ($swuTbl['kind'] === 'table3' ? ' swu-table3' : '') . ((function_exists('SWUIsTeamGame') && SWUIsTeamGame()) ? ' swu-team' : '') . '"' : ($swuM2 ? ' class="swu-m2' . ($swuMulti ? ' swu-m3' : '') . '"' : ''); ?>>
<?php if ($swuMulti) { ?>
<style id="swuM3Css">
/* ═══════════ GAMEBOARD REDESIGN — STAGE 3: the multi-seat PHONE board (Twin Suns 3P/4P, Team Suns 2v2) ═══════════════════════
   Scoped to #swuMobileRoot.swu-m3 (which also carries .swu-m2: the HUD, the log/chat sheet, YOUR mat and band are Stage 2's, unchanged).
   What is new: the HOME view's opponent tiles are the redesigned compact bands, in the flow under the HUD (not the old fixed overlay band);
   Plan / Blast are CONTEXTUAL with their slot reserved; 2v2 wears a team rim.
   Specificity: every rule is #swuMobileRoot.swu-m3 (id + 2 classes) so it outranks the legacy `body.swu-home #swuHomeStrips` (1,1,1) rules. */
#swuMobileRoot.swu-m3 > #swuHomeStrips {
    order: -1; position: static; z-index: auto; flex: none; max-height: none; overflow: visible;
    gap: 8px; padding: 8px 6px 4px; box-sizing: border-box; margin: 0;
}
body.swu-home #swuMobileRoot.swu-m3 { padding-top: 0; }
#swuMobileRoot.swu-m3 .swu-seat-row {
    min-height: 0; gap: 8px; padding: 10px 10px 9px; border-radius: 18px; position: relative; overflow: hidden;
    background: linear-gradient(180deg, rgba(14,20,29,0.92), rgba(8,12,18,0.92));
    border: 1px solid rgba(196,208,220,0.16); box-shadow: inset 0 1px 0 rgba(255,255,255,0.05);
}
/* TURN CUE on the Home rows (owner 2026-12-19): the glowing triangle, in the seat's base aspect colour, on the row's LEFT edge at its middle, pointing right into the row (the base sits at
   the row's left). Out of flow, so the rows' heights are unchanged. The glow is the wrapper's drop-shadow; the shape is the ::before (a clip-path on the same element would clip its own glow).
   Turned on by swuTwHighlightActiveSeat() (GameLayoutShared.php) from TurnPlayerData: one row at most. */
#swuMobileRoot.swu-m3 .swu-sr-ptr { position: absolute; left: 1px; right: auto; top: 50%; bottom: auto; width: 9px; height: 28px; margin: -14px 0 0 0; display: none; pointer-events: none; z-index: 3; --ptr-c: #c9ced6;
    background: none; clip-path: none; filter: drop-shadow(0 0 4px var(--ptr-c)) drop-shadow(0 0 9px var(--ptr-c)); }   /* resets the matchup board's .swu-turn-ptr geometry (left:50%, -20px margin, gradient + clip) that this element also matches */
#swuMobileRoot.swu-m3 .swu-sr-ptr.is-on { display: block; }
#swuMobileRoot.swu-m3 .swu-sr-ptr::before { content: ""; position: absolute; inset: 0; clip-path: polygon(0 0, 100% 50%, 0 100%);
    background: linear-gradient(90deg, color-mix(in oklab, var(--ptr-c) 55%, white), var(--ptr-c)); }
/* The screen-edge spikes are gone on the Home view (the row cue, or your own board's pointer, says whose turn it is); the matchup view keeps them: a seat that is NOT the matchup's opponent
   has no pointer there, so the spikes (with the 'Waiting for…' pill) are its only graphic cue. */
html:has(#swuMobileRoot.swu-m3) body.swu-home #turn-miasma-overlay .turn-edge-glyph { display: none !important; }
#swuMobileRoot.swu-m3 .swu-seat-row.is-mate { box-shadow: inset 0 0 0 2px #5aa9e6; }
#swuMobileRoot.swu-m3 .swu-seat-row.is-foe  { box-shadow: inset 0 0 0 2px #d9737a; }
#swuMobileRoot.swu-m3 .swu-sr-head { display: flex; align-items: center; gap: 8px; width: 100%; min-height: 28px; }
#swuMobileRoot.swu-m3 .swu-sr-head .swu-sr-zoom { margin-left: auto; width: 28px; height: 28px; }
#swuMobileRoot.swu-m3 .swu-sr-arenas { margin-left: auto; }
#swuMobileRoot.swu-m3 .swu-sr-seat { font: 800 15px/1 var(--swu-font-ui); letter-spacing: 0; color: #eef2f6; min-width: 0; max-width: 150px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#swuMobileRoot.swu-m3 .swu-sr-init {
    flex: none; font: 700 9px/1 var(--swu-font-label); letter-spacing: 0.185em; text-transform: uppercase; color: #f2d98f;
    padding: 4px 7px; border: 1px solid rgba(242,217,143,0.55); border-radius: 3px; background: rgba(242,217,143,0.08);
    clip-path: polygon(4px 0, 100% 0, 100% calc(100% - 4px), calc(100% - 4px) 100%, 0 100%, 0 4px);
}
#swuMobileRoot.swu-m3 .swu-sr-stat { background: none; border: 0; padding: 0 2px; }
#swuMobileRoot.swu-m3 .swu-sr-lbl { font: 700 9px/1 var(--swu-font-label); letter-spacing: 0.16em; opacity: .62; }
/* line B: hand │ piles │ meters — ONE line */
#swuMobileRoot.swu-m3 .swu-sr-band { display: flex; align-items: center; gap: 8px; min-width: 0; width: 100%; }
#swuMobileRoot.swu-m3 .swu-sr-hand { display: inline-flex; align-items: center; gap: 6px; flex: 1 1 0; min-width: 0; overflow: hidden; position: relative; }
#swuMobileRoot.swu-m3 .swu-sr-fan { display: inline-flex; flex: none; }
#swuMobileRoot.swu-m3 .swu-sr-fan img { width: 20px; height: 28px; object-fit: cover; border-radius: 3px; margin-left: -10px; box-shadow: 0 1px 3px rgba(0,0,0,0.7); }
#swuMobileRoot.swu-m3 .swu-sr-fan img:first-child { margin-left: 0; }
#swuMobileRoot.swu-m3 .swu-sr-hl { font: 700 9px/1 var(--swu-font-label); letter-spacing: 0.1em; text-transform: uppercase; color: rgba(198,208,220,0.62); white-space: nowrap; }
#swuMobileRoot.swu-m3 .swu-sr-hl b { font-size: 13px; letter-spacing: 0; color: #eef2f6; }
#swuMobileRoot.swu-m3 .swu-sr-hand.is-one { flex: none; width: 36px; height: 36px; border-radius: 6px; }
#swuMobileRoot.swu-m3 .swu-sr-hand.is-one img { width: 36px; height: 36px; object-fit: cover; border-radius: 6px; display: block; }
#swuMobileRoot.swu-m3 .swu-sr-hand.is-empty { flex: none; width: 36px; height: 36px; border-radius: 6px; border: 1px dashed rgba(196,208,220,0.30); background: rgba(6,9,13,0.35); box-sizing: border-box; }
#swuMobileRoot.swu-m3 .swu-sr-hn, #swuMobileRoot.swu-m3 .swu-sr-pn {
    position: absolute; left: 50%; bottom: 4px; transform: translateX(-50%); min-width: 20px; box-sizing: border-box; padding: 0 4px; text-align: center;
    font: 700 11px/1.3 var(--swu-font-ui); color: #eef2f6; background: rgba(6,9,13,0.9); box-shadow: inset 0 0 0 1px rgba(196,208,220,0.30);
    clip-path: polygon(3px 0, 100% 0, 100% calc(100% - 3px), calc(100% - 3px) 100%, 0 100%, 0 3px); z-index: 3;
}
/* the piles: Purge ‖ Discard · Deck, unlabelled, the count ON the card */
#swuMobileRoot.swu-m3 { --m3-pile: 34px; }
#swuMobileRoot.swu-m3 .swu-sr-piles { display: flex; gap: var(--m2-pile-gap, 10px); flex: none; }
#swuMobileRoot.swu-m3 .swu-sr-pile { position: relative; display: block; width: var(--m3-pile); height: var(--m3-pile); border-radius: 6px; cursor: default; }
#swuMobileRoot.swu-m3 .swu-sr-pile.swu-mb-stat-btn { cursor: pointer; padding: 0; background: none; border: 0; }
#swuMobileRoot.swu-m3 .swu-sr-pile img { width: var(--m3-pile); height: var(--m3-pile); object-fit: cover; border-radius: 6px; display: block; }
#swuMobileRoot.swu-m3 .swu-sr-pile.is-empty { border: 1px dashed rgba(196,208,220,0.30); background: rgba(6,9,13,0.35); box-sizing: border-box; }
/* Purge: out of play — a solid white line after it, a subtle glow, the card dimmed behind the Hidden-status mist */
#swuMobileRoot.swu-m3 .swu-sr-pile--purge { box-shadow: 0 0 8px 1px rgba(220,235,255,0.30), 0 0 20px 4px rgba(170,205,255,0.16); }
#swuMobileRoot.swu-m3 .swu-sr-pile--purge.is-empty { box-shadow: 0 0 6px 1px rgba(255,255,255,0.14), inset 0 0 8px rgba(255,255,255,0.06); }
#swuMobileRoot.swu-m3 .swu-sr-pile--purge img { filter: brightness(0.55) saturate(0.7); }
#swuMobileRoot.swu-m3 .swu-sr-pile--purge:not(.is-empty)::before {
    content: ""; position: absolute; inset: 0; z-index: 2; pointer-events: none; border-radius: 6px;
    background: url('./Assets/Overlays/smoke-overlay.webp') center / cover no-repeat; filter: brightness(1.2);
}
#swuMobileRoot.swu-m3 .swu-sr-pile--purge::after {
    content: ""; position: absolute; top: 0; bottom: 0; width: 2px; background: #fff; pointer-events: none; right: calc(var(--m2-pile-gap, 10px) / -2 - 1px); z-index: 4;
}
#swuMobileRoot.swu-m3 .swu-sr-meters { flex: none; display: flex; flex-direction: column; align-items: flex-end; gap: 1px; }
#swuMobileRoot.swu-m3 .swu-sr-meters .swu-band-pipsn { letter-spacing: 0.08em; }
@media (max-width: 380px) { #swuMobileRoot.swu-m3 { --m3-pile: 30px; } #swuMobileRoot.swu-m3 .swu-sr-band { gap: 6px; } #swuMobileRoot.swu-m3 .swu-sr-hl { display: none; } }
#swuMobileRoot.swu-m3 .swu-seat-row.is-defeated { filter: grayscale(1); }
/* Plan / Blast are CONTEXTUAL (hidden unless available) but their slot is RESERVED, so the band never shifts when they appear. The cluster
   is a 2-column GRID with fixed cells — [Initiative][Pass] over [Blast][Plan] — so a hidden Pass (it hides while a counter is on offer) cannot pull
   Blast up into its cell. Four buttons do not fit one line beside the piles at 360-430px. */
#swuMobileRoot.swu-m3 #swuPassControl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 5px 6px; align-content: center; align-items: stretch; }
#swuMobileRoot.swu-m3 #swuPassControl > :not([hidden]) { flex: none; width: auto; max-width: none; }
#swuMobileRoot.swu-m3 #swuPassControl > #swuMobileTakeInit { grid-area: 1 / 1; }
#swuMobileRoot.swu-m3 #swuPassControl > #swuPassBtn { grid-area: 1 / 2; }
#swuMobileRoot.swu-m3 #swuPassControl > #swuBlastBtn { grid-area: 2 / 1; }
#swuMobileRoot.swu-m3 #swuPassControl > #swuPlanBtn { grid-area: 2 / 2; }
#swuMobileRoot.swu-m3 #swuPassControl > #swuFourthBtn { grid-area: 3 / 1 / 3 / 3; }
#swuMobileRoot.swu-m3 #swuPassControl > #swuBlastBtn[hidden], #swuMobileRoot.swu-m3 #swuPassControl > #swuPlanBtn[hidden] { display: inline-flex !important; visibility: hidden; pointer-events: none; }
#swuMobileRoot.swu-m3 #swuPassControl > #swuBlastBtn, #swuMobileRoot.swu-m3 #swuPassControl > #swuPlanBtn { padding-top: 5px; padding-bottom: 5px; font-size: 9px; }

/* multi-seat 2×2 grid: fixed 72px columns, right-aligned; every row 34px (the reserved Blast / Plan cells keep their height while hidden) */
#swuMobileRoot.swu-m3 #swuPassControl { grid-template-columns: repeat(2, 72px); grid-auto-rows: 34px; justify-content: end; }
#swuMobileRoot.swu-m3 #swuPassControl > :not([hidden]) { max-width: none; }
#swuMobileRoot.swu-m3 #swuPassControl .swu-init-pass-btn, #swuMobileRoot.swu-m3 #swuPassControl .swu-m-takeinit-btn { height: 34px; }
#swuMobileRoot.swu-m3 #swuPassControl > #swuBlastBtn, #swuMobileRoot.swu-m3 #swuPassControl > #swuPlanBtn { padding: 0 3px; font-size: 10px; }
@media (max-width: 380px) {
    #swuMobileRoot.swu-m3 #swuPassControl > #swuBlastBtn, #swuMobileRoot.swu-m3 #swuPassControl > #swuPlanBtn { font-size: 9px; }
}
/* The House Rules list drops DOWN from its chip: the legacy phone rule opens it upward, from a round row that used to sit low on the page, and the HUD is now the
   top strip, so an upward list was clipped off the top of the screen. */
#swuMobileRoot.swu-m3 .swu-hr-wrap .swu-hr-pop { top: calc(100% + 6px); bottom: auto; left: 0; right: auto; }
/* The matchup view's "Go back": in the flow under the HUD (the legacy fixed button sat behind the sticky HUD), in the homepage's steel-and-gold button style. */
#swuMobileRoot.swu-m3 > #swuGoBack { order: -1; position: static; align-self: flex-start; margin: 8px 12px 0; padding: 7px 14px; border-radius: 3px; z-index: auto;
    font: 700 11px/1 var(--swu-font-label); letter-spacing: 0.16em; text-transform: uppercase; color: #f2d98f; background: rgba(22,30,42,0.92); border: 1px solid rgba(242,217,143,0.45);
    clip-path: polygon(5px 0, 100% 0, 100% calc(100% - 5px), calc(100% - 5px) 100%, 0 100%, 0 5px); }
/* The carousel arrows (4-seat matchup): slimmer, hugging the edges, so they cover less of the mats. */
#swuMobileRoot.swu-m3 .swu-pair-arrow { width: 30px; height: 52px; font-size: 20px; border-radius: 8px; opacity: 0.8; }
#swuMobileRoot.swu-m3 #swuPairPrev { left: 4px; } #swuMobileRoot.swu-m3 #swuPairNext { right: 4px; }
/* 2v2: the team rim on YOUR mat and on the opposing mat (the Home rows wear theirs above) */
#swuMobileRoot.swu-m3.swu-team #swuMatMine { box-shadow: inset 0 0 0 2px #5aa9e6; }
#swuMobileRoot.swu-m3.swu-team #swuMatTheirs { box-shadow: inset 0 0 0 2px #d9737a; }
#swuMobileRoot.swu-m3.swu-team.is-teammate-view #swuMatTheirs { box-shadow: inset 0 0 0 2px #5aa9e6; }
</style>
<?php } ?>
<?php if ($swuTblOn) { ?>
<style id="swuT2Css">
/* ═══════════ GAMEBOARD REDESIGN — STAGE 3 DESKTOP: the multiplayer TABLE's seat bands (Twin Suns 3P/4P, Team Suns / Always Two 2v2) ═══════════
   Scoped to #swuMobileRoot.swu-t2 (the table; set only when SWUTableLayoutKind() !== ''). The grid/rows are the table's own (GameLayoutShared.php,
   window.SWUTableLayout); this restyles what sits IN the bands to the redesign rulings: piles Purge ‖ Discard · Deck UNLABELLED with the count ON the card,
   a white line after Purge, the Purge glow + dimmed card under the Hidden-status mist, a flat Deck (no stack), Plan / Blast contextual in a RESERVED slot. */
#swuMobileRoot.swu-t2 { --t2-pile: 40px; --t2-pile-gap: 10px; }
#swuMobileRoot.swu-t2 .swu-m-pile-label, #swuMobileRoot.swu-t2 .swu-init-placeholder { display: none; }
/* ── An opponent's HAND in the right column's bars: ONE card back (their cosmetic back, filled by swuTableRefreshBars) with its count ON it, the size of the piles
   beside it (owner gap 3, mock `.rhand--one`). Empty = the same dashed well + a 0 as an empty pile, so the slot never shifts. `.swu-tbar` = the right column's bars; `.swu-m-band` = the left-top opponent's band (owner 2026-12-19: an empty hand keeps its slot there too: dashed well + 0). */
#swuMobileRoot.swu-t2 .swu-tbar .swu-m-hand-pile,
#swuMobileRoot.swu-t2 .swu-m-band .swu-m-hand-pile { position: relative; display: block; width: var(--t2-pile); height: var(--t2-pile); }
#swuMobileRoot.swu-t2 .swu-tbar .swu-m-hand-pile-slot,
#swuMobileRoot.swu-t2 .swu-m-band .swu-m-hand-pile-slot {
    width: var(--t2-pile); height: var(--t2-pile); min-width: 0; min-height: 0; max-height: none; overflow: visible; display: block; position: relative; box-sizing: border-box; border-radius: 7px;
}
#swuMobileRoot.swu-t2 .swu-tbar .swu-m-hand-pile-slot img,
#swuMobileRoot.swu-t2 .swu-m-band .swu-m-hand-pile-slot img { display: block; width: var(--t2-pile) !important; height: var(--t2-pile) !important; object-fit: cover; border-radius: 7px; }
#swuMobileRoot.swu-t2 .swu-tbar .swu-m-hand-pile-slot:has(img[hidden]),
#swuMobileRoot.swu-t2 .swu-m-band .swu-m-hand-pile-slot:has(img[hidden]) { border: 1px dashed rgba(196,208,220,0.30); background: rgba(6,9,13,0.35); }
#swuMobileRoot.swu-t2 .swu-tbar .swu-m-hand-count,
#swuMobileRoot.swu-t2 .swu-m-band .swu-m-hand-count {
    position: absolute; left: 50%; right: auto; top: auto; bottom: 4px; transform: translateX(-50%); display: block; height: auto; min-width: 22px; padding: 0 5px; box-sizing: border-box;
    text-align: center; border: 0; border-radius: 0; font: 700 11px/1.3 var(--swu-font-ui); color: #eef2f6; letter-spacing: 0; text-shadow: none; background: rgba(6,9,13,0.9);
    box-shadow: inset 0 0 0 1px rgba(196,208,220,0.30); clip-path: polygon(3px 0, 100% 0, 100% calc(100% - 3px), calc(100% - 3px) 100%, 0 100%, 0 3px);
}
/* ── Piles: Purge ‖ Discard · Deck, UNLABELLED, the count badge ON the card 4–8px off its bottom ─────────────────── */
#swuMobileRoot.swu-t2 .swu-t2-piles { display: flex; margin: 0; flex-direction: row-reverse; align-items: stretch; gap: var(--t2-pile-gap); flex: none; }
#swuMobileRoot.swu-t2 .swu-t2-piles > .swu-m-pile { position: relative; display: block; width: var(--t2-pile); height: var(--t2-pile); }
#swuMobileRoot.swu-t2 .swu-t2-piles > .swu-m-pile > div:not(.swu-m-pile-label) {
    width: var(--t2-pile); height: var(--t2-pile); min-width: 0; min-height: 0; max-height: none; overflow: visible; display: block; position: relative;
    border-radius: 7px;
}
#swuMobileRoot.swu-t2 .swu-t2-piles .swu-m-pile img:not(.counter-image-icon) { width: var(--t2-pile) !important; height: var(--t2-pile) !important; border-radius: 7px; }
#swuMobileRoot.swu-t2 .swu-t2-piles .swu-m-pile > div:not(.swu-m-pile-label):not(:has(img)) { border: 1px dashed rgba(196,208,220,0.30); background: rgba(6,9,13,0.35); box-sizing: border-box; }
/* No card stack on the Deck: the Core renderer adds offset layer spans + padding; the pile is JUST its card. */
#swuMobileRoot.swu-t2 .swu-t2-piles .tcg-single-zone-stack { padding: 0 !important; }
#swuMobileRoot.swu-t2 .swu-t2-piles .tcg-single-zone-stack > span[aria-hidden="true"] { display: none !important; }
#swuMobileRoot.swu-t2 .swu-t2-piles #myDeckWrapper, #swuMobileRoot.swu-t2 .swu-t2-piles #theirDeckWrapper,
#swuMobileRoot.swu-t2 .swu-t2-piles [id$="Wrapper"] { overflow: visible !important; }
/* Count badge (the engine's zone bubble via the renderer's --zone-count-* hooks; the deck's own .swu-pile-count; a CSS "0" when empty) */
#swuMobileRoot.swu-t2 .swu-t2-piles > .swu-m-pile {
    --zone-count-top: auto; --zone-count-bottom: 4px; --zone-count-left: 50%; --zone-count-right: auto;
    --zone-count-margin-right: 0px; --zone-count-transform: translateX(-50%);
    --zone-count-size: auto; --zone-count-radius: 0px; --zone-count-border-width: 0px;
    --zone-count-surface: rgba(6,9,13,0.9); --zone-count-shadow: inset 0 0 0 1px rgba(196,208,220,0.30);
    --zone-count-font-family: var(--swu-font-ui); --zone-count-font-size: 11px; --zone-count-font-weight: 700;
    --zone-count-line-height: 1.3; --zone-count-text: #eef2f6; --zone-count-text-shadow: none;
}
#swuMobileRoot.swu-t2 .swu-t2-piles .counter-bubble, #swuMobileRoot.swu-t2 .swu-t2-piles .swu-pile-count,
#swuMobileRoot.swu-t2 .swu-t2-piles > .swu-m-pile:nth-child(n+2):not(:has(img))::before {
    zoom: 1; box-sizing: border-box; min-width: 22px; padding: 0 5px; text-align: center; border-radius: 0; border: 0;
    font: 700 11px/1.3 var(--swu-font-ui); color: #eef2f6; letter-spacing: 0; background: rgba(6,9,13,0.9);
    box-shadow: inset 0 0 0 1px rgba(196,208,220,0.30);
    clip-path: polygon(3px 0, 100% 0, 100% calc(100% - 3px), calc(100% - 3px) 100%, 0 100%, 0 3px);
}
#swuMobileRoot.swu-t2 .swu-t2-piles .counter-bubble { position: absolute !important; left: 50% !important; right: auto !important; top: auto !important; bottom: 4px !important;
    transform: translateX(-50%) !important; margin: 0 !important; }
#swuMobileRoot.swu-t2 .swu-t2-piles .swu-pile-count { left: 50%; bottom: 4px; transform: translateX(-50%); }
#swuMobileRoot.swu-t2 .swu-t2-piles .swu-pile-count[hidden] { display: block; }     /* an empty deck still says 0 */
#swuMobileRoot.swu-t2 .swu-t2-piles > .swu-m-pile:nth-child(n+2):not(:has(img))::before { content: "0"; position: absolute; left: 50%; bottom: 4px; transform: translateX(-50%); z-index: 2; }
/* Exile / Purge (3rd in DOM): a subtle cool-white glow; the card DIMMED behind the Hidden-status mist; a solid WHITE line after it (out of play). */
#swuMobileRoot.swu-t2 .swu-t2-piles > .swu-m-pile:nth-child(3) { border-radius: 7px; box-shadow: 0 0 8px 1px rgba(220,235,255,0.30), 0 0 20px 4px rgba(170,205,255,0.16); }
#swuMobileRoot.swu-t2 .swu-t2-piles > .swu-m-pile:nth-child(3):not(:has(img)) { box-shadow: 0 0 6px 1px rgba(255,255,255,0.14), inset 0 0 8px rgba(255,255,255,0.06); }
#swuMobileRoot.swu-t2 .swu-t2-piles > .swu-m-pile:nth-child(3) img:not(.counter-image-icon) { filter: brightness(0.55) saturate(0.7); }
#swuMobileRoot.swu-t2 .swu-t2-piles > .swu-m-pile:nth-child(3):has(img)::before {
    content: ""; position: absolute; inset: 0; z-index: 2; pointer-events: none; border-radius: 7px;
    background: url('./Assets/Overlays/smoke-overlay.webp') center / cover no-repeat; filter: brightness(1.2);
}
#swuMobileRoot.swu-t2 .swu-t2-piles > .swu-m-pile:nth-child(3) .counter-bubble, #swuMobileRoot.swu-t2 .swu-t2-piles > .swu-m-pile:nth-child(3) .swu-pile-count { z-index: 3; }
#swuMobileRoot.swu-t2 .swu-t2-piles > .swu-m-pile:nth-child(3)::after {
    content: ""; position: absolute; top: 0; bottom: 0; width: 2px; background: #fff; pointer-events: none; right: calc(var(--t2-pile-gap) / -2 - 1px); z-index: 31;
}

/* The Core renderer wraps a pile card in span(margin 1) > a(margin 1, inline-block) > img(border 1, inline): left alone the card sits 2px inside
   its slot, 4px bigger than it, and the inline img leaves a descender gap under it (which pushed the count badge to the slot's very bottom).
   The pile's card must BE the pile box, so the badge's 4px is measured from the card. */
#swuMobileRoot.swu-t2 .swu-t2-piles [data-mzid], #swuMobileRoot.swu-t2 .swu-t2-piles [data-mzid] > a { margin: 0 !important; display: block; }
#swuMobileRoot.swu-t2 .swu-t2-piles .swu-m-pile img:not(.counter-image-icon) { display: block; box-sizing: border-box; }
#swuMobileRoot.swu-t2 .swu-t2-piles span[id$="Discard"], #swuMobileRoot.swu-t2 .swu-t2-piles span[id$="Purged"] { display: block !important; }

/* ── HUD: a slim top BAR across the table (the redesign's multiplayer HUD), the log/chat in the #swuTray panel (no column). ─────────────────────── */
#swuMobileRoot.swu-t2 { --t2-hud-h: 44px; }
html #swuMobileRoot.swu-t2 > #swuSidebar {
    position: fixed !important; top: 0 !important; left: 0 !important; right: 0 !important; bottom: auto !important; width: auto !important; height: var(--t2-hud-h) !important;
    z-index: 60; margin: 0 !important; padding: 0 12px !important; box-sizing: border-box; overflow: visible !important; display: flex !important; flex-direction: row !important; align-items: center;
    background: linear-gradient(180deg, rgba(16,21,29,0.98), rgba(8,12,18,0.96)) !important; border: 0 !important; border-bottom: 1px solid rgba(196,208,220,0.20) !important; box-shadow: 0 4px 12px rgba(0,0,0,0.35);
}
html #swuMobileRoot.swu-t2 > #swuSidebar #swuSidebarHeader { flex: 1 1 auto; flex-wrap: nowrap !important; width: 100% !important; gap: 12px; padding: 0; }
html.swu-table-wide #swuMobileRoot.swu-t2.swu-table { top: var(--t2-hud-h) !important; }
html:not(.swu-table-wide) #swuMobileRoot.swu-t2.swu-table { padding-top: var(--t2-hud-h); box-sizing: border-box; }
html:not(.swu-table-wide) #swuMobileRoot.swu-t2.swu-table > .swu-tcol { height: calc(100vh - var(--t2-hud-h)); height: calc(100dvh - var(--t2-hud-h)); }
#swuMobileRoot.swu-t2 .swu-header-right { display: flex; align-items: center; gap: 6px; }
#swuMobileRoot.swu-t2 .swu-gear-btn { font-size: 30px; line-height: 1; padding: 0 2px; }
#swuMobileRoot.swu-t2 #swuChatBtn {
    display: inline-flex; align-items: center; justify-content: center; position: relative;
    width: 36px; height: 32px; padding: 0; cursor: pointer; margin: 0;
    color: var(--swu-log-default, #cfd6df);
    background: linear-gradient(180deg, rgba(60,70,84,0.85), rgba(34,41,51,0.92));
    border: 1px solid rgba(196,208,220,0.25); border-radius: 4px;
}
#swuMobileRoot.swu-t2 #swuChatBtn[aria-expanded="true"] { color: #f2d98f; border-color: rgba(200,151,30,0.7); }
#swuMobileRoot.swu-t2 #swuChatBtn svg { width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 1.8; }
/* Unread badge: STEEL (not gold/red), and it counts CHAT only — log lines never bump it. */
#swuMobileRoot.swu-t2 #swuChatBadge {
    position: absolute; top: -7px; right: -7px; min-width: 17px; height: 17px; padding: 0 4px;
    box-sizing: border-box; border-radius: 9px; font: 700 10px/17px var(--swu-font-label);
    text-align: center; color: #0b0f14; background: #aebccd; box-shadow: 0 0 0 2px rgba(11,15,20,0.9);
}
#swuMobileRoot.swu-t2 #swuChatBadge[hidden] { display: none; }

/* ── The log & chat SHEET ──────────────────────────────────────────────────────────────────────────────────────── */
#swuMobileRoot.swu-t2 #swuTray {
    position: fixed; z-index: 9000; left: 8px; right: 8px; top: calc(var(--swu-m-hud-h, 48px) + 6px); bottom: 8px;   /* above every card badge */
    display: none; flex-direction: column; min-height: 0; overflow: hidden;
    background: linear-gradient(165deg, rgb(26,32,41), rgb(8,12,18));
    border: 1px solid rgba(196,208,220,0.25); border-radius: 14px; box-shadow: 0 16px 40px rgba(0,0,0,0.6);
    animation: swuT2TrayIn 180ms ease-out;
}
#swuMobileRoot.swu-t2 #swuTray.is-open { display: flex; }
/* The turn-edge glow is a body-level overlay (z 4999) that would draw OVER the sheet: hide it while the sheet is open. */
html.swu-m-sheet #turn-miasma-overlay { visibility: hidden !important; }
@keyframes swuT2TrayIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) { #swuMobileRoot.swu-t2 #swuTray { animation: none; } }
#swuMobileRoot.swu-t2 #swuTray > * { flex: none; }
#swuMobileRoot.swu-t2 #swuTrayHead { display: flex; align-items: center; gap: 6px; padding: 10px 12px 8px; border-bottom: 1px solid rgba(196,208,220,0.18); }
#swuMobileRoot.swu-t2 .swu-tray-title { margin-right: auto; font: 700 13px/1 var(--swu-font-label); letter-spacing: 0.14em; text-transform: uppercase; color: #dde4ec; }
#swuMobileRoot.swu-t2 .swu-tray-btn, #swuMobileRoot.swu-t2 .swu-tray-tab {
    font: 700 10px/1 var(--swu-font-label); letter-spacing: 0.12em; text-transform: uppercase; cursor: pointer;
    padding: 7px 10px; color: #b9c4d1; border-radius: 4px; margin: 0;
    background: linear-gradient(180deg, rgba(60,70,84,0.7), rgba(34,41,51,0.85)); border: 1px solid rgba(196,208,220,0.25);
}
#swuMobileRoot.swu-t2 .swu-tray-tab[aria-selected="true"] { color: #f2d98f; border-color: rgba(200,151,30,0.75); background: linear-gradient(180deg, rgba(86,74,40,0.55), rgba(44,40,28,0.8)); }
#swuMobileRoot.swu-t2 #swuTrayTabs { display: flex; gap: 6px; padding: 8px 12px 4px; }
#swuMobileRoot.swu-t2 #swuTray #swuLastPlayedSection { display: block; margin: 6px 12px 0; padding: 7px 10px; border: 1px solid rgba(196,208,220,0.16); border-radius: 6px; background: rgba(255,255,255,0.03); }
#swuMobileRoot.swu-t2 #swuTray .swu-sidebar-section-label { font: 700 9px/1 var(--swu-font-label); letter-spacing: 0.16em; text-transform: uppercase; color: rgba(255,255,255,0.45); }
#swuMobileRoot.swu-t2 #swuTray #swuLogLabel { margin: 10px 12px 4px; }
#swuMobileRoot.swu-t2 #swuTray #swuLogPanel { flex: 1 1 auto; min-height: 0; max-height: none; overflow-y: auto; padding: 0 12px; font-size: 13px; }
/* margin, not padding: the composer must span the chat COLUMN exactly (swusim-chat-sidebar-fit-xbrowser.mjs), so the column IS the inset box */
#swuMobileRoot.swu-t2 #swuTray #swuChatMount { margin: 0 12px 10px; padding: 8px 0 0; border-top: 1px solid rgba(196,208,220,0.18); }
#swuMobileRoot.swu-t2 #swuLogPanel[data-filter="chat"] > .swu-log-entry:not(.swu-log-CHAT) { display: none; }
#swuMobileRoot.swu-t2 #swuLogPanel[data-filter="log"]  > .swu-log-CHAT { display: none; }


/* The tray is a RIGHT-hand panel under the HUD bar (the phone's was a full sheet). */
#swuMobileRoot.swu-t2 #swuTray {
    position: fixed; z-index: 9000; left: auto; right: 12px; top: calc(var(--t2-hud-h) + 8px); bottom: 12px; width: min(380px, calc(100vw - 24px));
    display: none; flex-direction: column; min-height: 0; overflow: hidden;
    background: linear-gradient(165deg, rgb(26,32,41), rgb(8,12,18));
    border: 1px solid rgba(196,208,220,0.25); border-radius: 14px; box-shadow: 0 16px 40px rgba(0,0,0,0.6);
    animation: swuT2TrayIn 180ms ease-out;
}
#swuMobileRoot.swu-t2 #swuTray.is-open { display: flex; }
html.swu-t2-tray #turn-miasma-overlay { visibility: hidden !important; }
/* Opponents' hands in the table are ONE card back + a count (the face-down backs repeated six times told you nothing but the number). Your teammate's hand stays face up. */
#swuMobileRoot.swu-t2 .swu-tbl-hand:not(.is-mate) [id$="Hand"] { position: relative; justify-content: center !important; }
#swuMobileRoot.swu-t2 .swu-tbl-hand:not(.is-mate) [id$="Hand"] > span:not(:first-child) { display: none !important; }
#swuMobileRoot.swu-t2 .swu-tbl-hand:not(.is-mate) [id$="Hand"][data-n]::after {
    content: attr(data-n); position: absolute; left: 50%; bottom: 6px; transform: translateX(-50%); z-index: 3; min-width: 28px; box-sizing: border-box; padding: 1px 6px; text-align: center;
    font: 700 12px/1.35 var(--swu-font-ui); color: #eef2f6; background: rgba(6,9,13,0.9); box-shadow: inset 0 0 0 1px rgba(196,208,220,0.30);
    clip-path: polygon(4px 0, 100% 0, 100% calc(100% - 4px), calc(100% - 4px) 100%, 0 100%, 0 4px);
}
/* ── PLAYMATS = WHOLE QUADRANTS (gameboard redesign, owner 2026-12-18: "as close to the mock as possible") ──────────────────────────────────────────────
   Each seat's quadrant — its band, its arenas, its leader/base line (and, for a bottom seat, its hand + footer band when they sit in the column) — lies
   inside ONE rounded mat (the mock's .mat, 24px). The rows are laid out by the table's static row grid (GameLayoutShared.php) and the 3-player table
   even makes the columns display:contents, so a per-seat WRAPPER would break every `.swu-tcol > [data-trow]` rule. Instead the mats are drawn BEHIND the
   rows by the script at the foot of this file: one <div class="swu-tblmat"> per seat, sized to the union of that seat's rows. No border, no glow, no hairline
   (owner): the mat is a faint panel fill, or the seat's playmat art when it has one (painted here, no longer on the arena row). 2v2 team rims stay (on the mat).
   Wide AND narrow (owner 2026-12-19): below 900px the columns stack and the page scrolls; the mats scroll with it (drawn in the root's content coordinates). */
html.swu-table-wide #swuMobileRoot.swu-t2,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 { isolation: isolate; }
.swu-tblmat { display: none; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-tblmat,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-tblmat {
    display: block; position: absolute; z-index: -1; box-sizing: border-box; pointer-events: none; border-radius: 24px;
    background-color: rgba(10,14,20,0.42); background-size: cover; background-position: center top; background-repeat: no-repeat;
}
/* Team rims (2v2): you and your teammate wear blue, the other pair rose — on the mat of every seat. */
#swuMobileRoot.swu-t2.swu-team .swu-tblmat.is-mine   { box-shadow: inset 0 0 0 2px #5aa9e6; }
#swuMobileRoot.swu-t2.swu-team .swu-tblmat.is-theirs { box-shadow: inset 0 0 0 2px #d9737a; }
/* The rows sit 6px in from the column edge (so two columns' mats are 12px apart), the arenas keep 14px of padding so the units clear the curve, and the
   rows' own tints / centre-line underline are OFF — the mat is the only surface. (1,4,1)+ and !important beat the injected row rules in GameLayoutShared.php. */
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-tcol > .swu-m-arena-row,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-tcol > .swu-m-arena-row { border-radius: 0; margin: 0 6px; padding: 12px 14px; box-shadow: none !important; background-image: none !important; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-tcol > [data-trow="band"] { height: 52px !important; margin: 4px 6px 0 !important; border-radius: 24px 24px 0 0; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-tcol > .swu-m-footer-stack { height: 58px !important; margin: 0 6px 4px !important; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-tcol > .swu-m-footer-stack .swu-m-band,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-tcol > .swu-m-footer-stack .swu-m-band { border-radius: 0 0 24px 24px; }
/* the right column's bars are `width:100%` in the shared rules, which with a 6px side margin would overflow the column by 12px */
html.swu-table-wide #swuMobileRoot.swu-t2 #swuTableRight .swu-tbar,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 #swuTableRight .swu-tbar { width: auto; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-tcol > [data-trow="hand"],
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-tcol > [data-trow="hand"] { margin-left: 6px !important; margin-right: 6px !important; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-tcol .swu-m-center,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-tcol .swu-m-center { background: none !important; box-shadow: none !important; }
/* The seam between the two seats of a column: the leader/base line is two 97px lines; a 24px gap between them is where the two mats part AND where the turn pointer (13px + glow) lives (owner 2026-12-18: boards move away from the centre line to make room for it). */
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) .swu-tcol > .swu-m-centers-row { height: 218px; row-gap: 24px; }
/* The 3-player table is one grid: its leader/base lines are rows 3 and 4 — row 4 grows by the gap and its items keep their 97px (a 24px top margin). */
html.swu-table-wide #swuMobileRoot.swu-t2.swu-table3 { grid-template-rows: 56px minmax(0,1fr) 97px 121px minmax(0,1fr) calc(var(--swu-cardsize, 80px) + 24px) 62px !important; }
html.swu-table-wide #swuMobileRoot.swu-t2.swu-table3 #myLeader-0, html.swu-table-wide #swuMobileRoot.swu-t2.swu-table3 #myLeader-1,
html.swu-table-wide #swuMobileRoot.swu-t2.swu-table3 #swuTableLeft .swu-m-center:nth-child(2) { margin-top: 24px; }
/* Your two leaders in the 3P grid were 50% of the wrapper's rule (`#myLeaderWrapper:has(#myLeader-1) [data-mzid] { width: 50% !important }`, GameLayoutShared.php) — but the wrapper is display:contents here,
   so 50% resolved against the 425px grid cell: a 213px span around a 90px card. The has-action glow (a box-shadow on the span) outlined the whole empty span and read as a black rectangle beside the
   card. The span is now exactly the card (the 4P table's leaders are 90px). Leader 0 was right-aligned in its cell with the card at the span's left, so it is start-aligned at the cell's centre
   instead (same x); leader 1 is start-aligned already. */
html.swu-table-wide #swuMobileRoot.swu-t2.swu-table3 #myLeader-0, html.swu-table-wide #swuMobileRoot.swu-t2.swu-table3 #myLeader-1,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2.swu-table3 #myLeader-0, html:not(.swu-table-wide) #swuMobileRoot.swu-t2.swu-table3 #myLeader-1 { width: calc(var(--swu-cardsize, 80px) + 10px) !important; flex: none !important; }
html.swu-table-wide #swuMobileRoot.swu-t2.swu-table3 #myLeader-0 { justify-self: start; margin-left: calc(50% - 1px) !important; }   /* !important: the renderer writes an inline margin:1px */
/* ── TURN POINTER on the table (gameboard redesign, owner 2026-12-18): the 2P glowing triangle, one per seat's base, in the base's aspect colour (--ptr-c, set by
   tblSeatState from the base's health bar). On the CENTRE-LINE side of the base, pointing at it: a TOP seat's base is in the upper line of its column, so its pointer hangs
   BELOW the card pointing up; a BOTTOM seat's hangs ABOVE the card pointing down. The seam between the two lines is 24px (see the mats block): the 13px pointer sits centred in it (5px clear on the card side, 6px on the far side).
   Out of flow, pointer-events none, above the cards, below tooltips. Replaces the gold per-seat band outline and the screen-edge spikes. ⚠ GameLayout.php's .swu-turn-ptr rules
   are desktop-2P only (that file is not loaded here) — these are the table's own. */
#swuMobileRoot.swu-t2 .swu-turn-ptr {
    position: absolute; left: 50%; width: 46px; height: 13px; margin-left: -23px; display: none; pointer-events: none; z-index: 5; --ptr-c: #c9ced6;
    background: linear-gradient(180deg, color-mix(in oklab, var(--ptr-c) 55%, white), var(--ptr-c));
    filter: drop-shadow(0 0 5px var(--ptr-c)) drop-shadow(0 0 12px var(--ptr-c));
}
#swuMobileRoot.swu-t2 .swu-turn-ptr.is-on { display: block; }
#swuMobileRoot.swu-t2 .swu-turn-ptr-bot { top: -18px; clip-path: polygon(0 0, 100% 0, 50% 100%); }
#swuMobileRoot.swu-t2 .swu-turn-ptr-top { bottom: -18px; clip-path: polygon(50% 0, 100% 100%, 0 100%); }
/* the table's screen-edge spikes (the old turn cue) are gone; the 'waiting' pill lives in the same overlay and stays */
html:has(#swuMobileRoot.swu-t2) #turn-miasma-overlay .turn-edge-glyph { display: none !important; }
/* An EMPTY Deck in the right column's bars says 0 like the other piles (the engine's seat-slot renderer emits no count for an empty deck). */
#swuMobileRoot.swu-t2 #swuTableRight .swu-t2-piles > .swu-m-pile:nth-child(1):not(:has(img)):not(:has(.swu-pile-count))::before {
    content: "0"; position: absolute; left: 50%; bottom: 4px; transform: translateX(-50%); z-index: 2; zoom: 1; box-sizing: border-box; min-width: 22px; padding: 0 5px; text-align: center;
    font: 700 11px/1.3 var(--swu-font-ui); color: #eef2f6; background: rgba(6,9,13,0.9); box-shadow: inset 0 0 0 1px rgba(196,208,220,0.30);
    clip-path: polygon(3px 0, 100% 0, 100% calc(100% - 3px), calc(100% - 3px) 100%, 0 100%, 0 3px);
}
/* Plan / Blast are CONTEXTUAL (hidden unless available) but their slot is RESERVED: hidden, they keep their box (invisible, inert) so the band never shifts. */
/* The cluster is ALWAYS the one-row layout the legacy `:has(.swu-take-counter:not([hidden]))` rule switches to when a counter is on offer: left to that rule,
   the cluster flipped between a column (Take over Pass) and a row every time Plan / Blast came and went, and the whole thing jumped. */
#swuMobileRoot.swu-t2 #swuPassControl { flex: 0 1 auto; flex-direction: row; flex-wrap: wrap; justify-content: flex-end; align-items: center; }
#swuMobileRoot.swu-t2 #swuPassControl > :not([hidden]) { flex: 1 0 auto; }
#swuMobileRoot.swu-t2 #swuPassControl .swu-init-pass-btn, #swuMobileRoot.swu-t2 #swuPassControl .swu-m-takeinit-btn { padding-left: 6px; padding-right: 6px; }
#swuMobileRoot.swu-t2 #swuPassControl > #swuBlastBtn[hidden], #swuMobileRoot.swu-t2 #swuPassControl > #swuPlanBtn[hidden] { display: inline-flex !important; visibility: hidden; pointer-events: none; }

/* ── ACTION BUTTONS in the HOMEPAGE's steel style (gameboard redesign, owner 2026-12-18: "closer to the main menu styles"). Initiative / Pass / Blast / Plan: the
   .swu2-btn look — a 1px steel rim gradient (--rim-hi → --rim-lo), a flat steel plane, a TL / BR chamfer, ink text, NO glow, NO accent text-shadow; Pass is steel too (owner 2026-12-18)
   (--primary) button. Narrower than before: the cluster is 172px wide (was 232) and the side padding 4–6px. ⚠ (1,2,0)+ outranks the legacy `.swu-init-pass-btn` (0,1,0). */
#swuMobileRoot.swu-t2 #swuPassControl .swu-init-pass-btn, #swuMobileRoot.swu-t2 #swuPassControl .swu-m-takeinit-btn {
    background: linear-gradient(180deg, rgba(196,214,238,0.62), rgba(120,142,172,0.24) 76%); color: #e8edf3; text-shadow: none; filter: none;
    font-weight: 700; letter-spacing: 0.06em; white-space: nowrap;
    clip-path: polygon(8px 0, 100% 0, 100% calc(100% - 8px), calc(100% - 8px) 100%, 0 100%, 0 8px);
}
#swuMobileRoot.swu-t2 #swuPassControl .swu-init-pass-btn::before, #swuMobileRoot.swu-t2 #swuPassControl .swu-m-takeinit-btn::before {
    inset: 1px; background: linear-gradient(180deg, #2c343f, #1e252d);
    clip-path: polygon(7.4px 0, 100% 0, 100% calc(100% - 7.4px), calc(100% - 7.4px) 100%, 0 100%, 0 7.4px);
}
#swuMobileRoot.swu-t2 #swuPassControl .swu-init-pass-btn:hover, #swuMobileRoot.swu-t2 #swuPassControl .swu-m-takeinit-btn:hover { filter: none; color: #fff; translate: 0 -1px; }
#swuMobileRoot.swu-t2 #swuPassControl .swu-init-pass-btn:hover::before, #swuMobileRoot.swu-t2 #swuPassControl .swu-m-takeinit-btn:hover::before { background: linear-gradient(180deg, #38414d, #262e37); }
#swuMobileRoot.swu-t2 #swuPassControl .swu-init-pass-btn:active, #swuMobileRoot.swu-t2 #swuPassControl .swu-m-takeinit-btn:active { translate: 0 0; transform: none; }
#swuMobileRoot.swu-t2 #swuPassControl .swu-init-pass-btn:active::before, #swuMobileRoot.swu-t2 #swuPassControl .swu-m-takeinit-btn:active::before { background: linear-gradient(180deg, #1e252d, #2c343f); }
/* the HUD bar's chat button: the same flat steel plane + hairline, no gradient sheen */
#swuMobileRoot.swu-t2 #swuChatBtn { background: #1e252d; border: 1px solid rgba(196,214,238,0.30); border-radius: 4px; }

/* ── YOUR HAND + ACTIONS: their OWN full-width bottom row (owner ruling 2026-12-17, 4P / 2v2: "a quadrant is too narrow for a hand of eight") ─────────────
   The 4-seat table (NOT table3 — in the 3-player table your board already spans the whole bottom) is two columns of aligned rows. Your hand section and the
   Initiative / Pass / Blast / Plan cluster sit INSIDE the left column's rows (hand · footer band), i.e. in half the width. Wide only: they are lifted out of the
   column with position:fixed (the same ids, the same DOM — the engine and the shared JS find everything where it was) into a strip along the bottom of the
   window, and the table's root stops above it, so no mat runs under the hand ("your mat stops above it"). Under 900px the columns stack and scroll as before.
   ⚠ position:fixed, not absolute: #swuMyControlBand and the footer stack are positioned, and an absolute cluster would resolve against them, not the window.
   ⚠ Selectors carry `html.swu-table-wide` + `:not(.swu-table3)` so they outrank the shared block's `html.swu-table-wide #swuMobileRoot.swu-table{bottom:0!important}`. */
#swuMobileRoot.swu-t2 { --t2-handrow-h: max(134px, calc(var(--swu-cardsize, 80px) + 36px)); --t2-actions-w: 124px; --t2-hand-gap: 16px; }
html.swu-table-wide #swuMobileRoot.swu-t2.swu-table:not(.swu-table3) { bottom: var(--t2-handrow-h) !important; }
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) #swuTableLeft > [data-trow="hand"] {
    position: fixed !important; left: 0; right: 0; bottom: 0; z-index: 6;
    height: var(--t2-handrow-h) !important; margin: 0 !important; box-sizing: border-box;
    display: flex; align-items: center; justify-content: center;
    padding: 0 calc(var(--t2-actions-w) + var(--t2-hand-gap) * 2) 0 var(--t2-hand-gap) !important;   /* one full-width panel; the cluster sits over its right end */
}
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) #swuTableLeft > [data-trow="hand"] > .swu-m-label { display: none; }
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) #swuTableLeft > [data-trow="hand"] .swu-m-scroll { width: 100%; justify-content: center; }
/* 2 x 2, as the phone board's cluster: [Initiative][Pass] over [Blast][Plan], each cell fixed so a hidden Initiative / Blast / Plan never moves its neighbour. */
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) #swuPassControl {
    position: fixed !important; right: var(--t2-hand-gap); bottom: 0; z-index: 7; width: var(--t2-actions-w); height: var(--t2-handrow-h); box-sizing: border-box;
    display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); grid-template-rows: repeat(2, 42px); grid-auto-rows: 42px; align-content: start; gap: 4px 6px; margin: 0;
    padding-top: calc((var(--t2-handrow-h) - 134px) / 2);   /* three rows (the house-rule 4th counter) fit; the first two never move when it comes and goes */
}
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) #swuPassControl > :not([hidden]) { flex: none; width: auto; max-width: none; min-width: 0; }
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) #swuPassControl > #swuMobileTakeInit { grid-area: 1 / 1; }
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) #swuPassControl > #swuPassBtn { grid-area: 1 / 2; }
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) #swuPassControl > #swuBlastBtn { grid-area: 2 / 1; }
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) #swuPassControl > #swuPlanBtn { grid-area: 2 / 2; }
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) #swuPassControl > #swuFourthBtn { grid-area: 3 / 1 / 3 / 3; }
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) #swuPassControl .swu-init-pass-btn,
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) #swuPassControl .swu-m-takeinit-btn { width: 100%; height: 42px; padding-left: 1px; padding-right: 1px; letter-spacing: 0.03em; }
/* The right column's bottom seat is an OPPONENT (its hand is one back + a count in its bar): its hand row goes, so the two columns' rows still line up now that
   yours left the left column. A TEAMMATE's hand (face-up) stays, and the left column gets a spacer of the same height so the footer bands still line up. */
html.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3):not(.swu-team) #swuTableRight > [data-trow="hand"] { display: none !important; }
html.swu-table-wide #swuMobileRoot.swu-t2.swu-team:not(.swu-table3) #swuTableLeft > .swu-m-footer-stack { margin-top: calc(var(--swu-cardsize, 80px) + 24px) !important; }

/* ── SEAT BAND (gameboard redesign, 4P mock): one line per board — [ROLE over NAME][initiative chip] ·· [hand][Purge ‖ Discard · Deck] ·· [Resources / Credits pips].
   The same furniture as the 2P bands, in the table's one 56px line. Every opponent's band is the same line; your own differs only by its role label.
   ⚠ `html.swu-table-wide #swuMobileRoot.swu-t2 …` so it outranks the shared stylesheet's `.swu-tbl-name` / `.swu-res-badge` rules. */
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band { gap: 14px; padding-left: 20px; padding-right: 20px; }
/* name block: the role (small caps) over the seat's name (the seat's chosen name, large) */
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-tbl-name,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-tbl-name {
    order: 1; display: block; flex: 0 1 auto; min-width: 0; max-width: 34%; margin: 0; align-self: center;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    font: 700 clamp(14px, 1.05vw, 19px)/1.1 var(--swu-font-label); letter-spacing: 0.045em; text-transform: uppercase; color: #eef2f6; text-shadow: 0 1px 6px rgba(0,0,0,0.85);
}
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-tbl-name::before,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-tbl-name::before {
    content: attr(data-role); display: block; margin-bottom: 3px;
    font: 700 10px/1 var(--swu-font-label); letter-spacing: 0.185em; color: rgba(198,208,220,0.62); text-shadow: 0 1px 4px rgba(0,0,0,0.85);
}
/* owner 2026-12-24: no "You" label on any board (Teammate / Opponent keep theirs) */
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-tbl-name[data-role="You"]::before,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-tbl-name[data-role="You"]::before,
#swuMobileRoot.swu-t2 .swu-tbl-name[data-role="You"]::before { content: none; display: none; }
/* the initiative token, as the band's gold chip beside the name — present on the HOLDER's band only (updateInitiative() parks it there) */
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control { order: 2; flex: none; width: auto; height: auto; flex-direction: row; gap: 0; margin: 0; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control.swu-init-control .swu-init-hex,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control.swu-init-control .swu-init-hex {   /* doubled class: outranks the shared .is-mine.is-claimed rim */
    width: auto; height: 22px; padding: 1px; box-sizing: border-box; display: inline-flex; align-items: center; flex: none; filter: none;
    background: linear-gradient(180deg, #f2c67f, #d8a251) !important; clip-path: polygon(6px 0, 100% 0, 100% calc(100% - 6px), calc(100% - 6px) 100%, 0 100%, 0 6px);   /* owner 2026-12-18: GOLD when you hold it */
}
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control #swuInitHexText,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control #swuInitHexText {
    display: inline-flex; align-items: center; height: 100%; padding: 0 10px; background: linear-gradient(135deg, #f2c67f 0%, #d8a251 100%) !important;
    clip-path: polygon(5px 0, 100% 0, 100% calc(100% - 5px), calc(100% - 5px) 100%, 0 100%, 0 5px);
}
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control .swu-init-fill,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control .swu-init-fill { background: linear-gradient(180deg, #f2d98f, #c8971e) !important; }   /* !important: the shared .is-mine/.is-theirs fill rule (0,3,0) is !important and painted the claimed chip coral/green */
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control .swu-init-word,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control .swu-init-word { font: 700 10px/1 var(--swu-font-label); letter-spacing: 0.185em; color: #2a1c06; text-shadow: none; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control.is-claimed .swu-init-word,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control.is-claimed .swu-init-word { color: #2a1c06; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control.swu-init-control.is-takeable .swu-init-hex,
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control.swu-init-control.is-claimed .swu-init-hex,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control.swu-init-control.is-takeable .swu-init-hex,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-init-control.swu-init-control.is-claimed .swu-init-hex { filter: none !important; }
/* hand size, then the piles, fill the middle; the resource / credit meters sit at the far end */
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-m-hand-pile,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-m-hand-pile { order: 3; margin-left: auto; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-t2-piles,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-t2-piles { order: 4; margin-left: auto; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-m-hand-pile ~ .swu-t2-piles,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-m-hand-pile ~ .swu-t2-piles { margin-left: 0; }   /* the hand sits right beside the piles it belongs with */
/* a band never outgrows its column (the right column's bottom bar was 866px in an 850px column, and its far-end meters ran off the screen) */
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-tcol > .swu-m-footer-stack,
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-tcol .swu-m-band,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-tcol > .swu-m-footer-stack,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-tcol .swu-m-band { box-sizing: border-box; max-width: 100%; min-width: 0; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-res-badge,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-res-badge { order: 5; margin: 0; height: auto; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band #swuPassControl,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band #swuPassControl { order: 6; }   /* 3P: the actions stay IN your band (4P/2v2 lift them into the hand row), at its far end */
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-res-badge-btn,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-res-badge-btn { flex-direction: row; gap: 0; padding: 0; background: none; border: 0; box-shadow: none; font: inherit; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-res-badge-btn .swu-res-img,
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-res-badge-btn > span[id$="ResCount"],
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-m-band .swu-res-badge-btn > span[id^="swuTblRes"],
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-res-badge-btn .swu-res-img,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-res-badge-btn > span[id$="ResCount"],
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-res-badge-btn > span[id^="swuTblRes"] { display: none; }   /* the engine still writes the count; the pips below read it */
/* Narrow windows (the table stacks under 900px): the SAME band furniture, wrapped onto two lines (the NARROW overrides block below). */
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-band-meters,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-band-meters { display: flex; flex-direction: column; align-items: flex-start; gap: 5px; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-band-pips,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-band-pips { display: flex; align-items: center; gap: 8px; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-band-pipsrow,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-band-pipsrow { display: flex; gap: 3px; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-band-pipsrow i,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-band-pipsrow i {
    display: block; width: 8px; height: 13px; background: rgba(196,208,220,0.14);
    clip-path: polygon(3px 0, 100% 0, 100% calc(100% - 3px), calc(100% - 3px) 100%, 0 100%, 0 3px);
}
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-band-pipsrow i.on,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-band-pipsrow i.on { background: linear-gradient(180deg, #dce6f2, #94a2b2); }
/* Owner 2026-12-19: Credits are ONE gold chip with the count (a Credit is spent, never tapped), not a pip per Credit — the same chip as the 2P board's (GameLayout.php .swu-band-chip). */
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-band-pips--credit,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-band-pips--credit { gap: 6px; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-band-chip,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-band-chip {
    display: inline-flex; align-items: center; justify-content: center; height: 20px; min-width: 28px; box-sizing: border-box; padding: 0 9px;
    font: 700 13px/1 var(--swu-font-label); color: #2a1c06; background: linear-gradient(135deg, #f2c67f 0%, #d8a251 100%); text-shadow: none;
    clip-path: polygon(5px 0, 100% 0, 100% calc(100% - 5px), calc(100% - 5px) 100%, 0 100%, 0 5px);
}
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-band-pipsn,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-band-pipsn { font: 700 10px/1 var(--swu-font-label); letter-spacing: 0.185em; text-transform: uppercase; color: rgba(198,208,220,0.62); text-shadow: 0 1px 4px rgba(0,0,0,0.85); white-space: nowrap; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-band-pipsn b,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-band-pipsn b { font-size: 14px; letter-spacing: 0; color: #eef2f6; }
html.swu-table-wide #swuMobileRoot.swu-t2 .swu-band-pips--credit .swu-band-pipsn b,
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-band-pips--credit .swu-band-pipsn b { color: #f2d98f; }
/* ═══════════ NARROW TABLE (< 900px, owner 2026-12-19): the redesigned seat bands and mats on the STACKED table ═══════════
   The columns stack (each one screen tall; the page scrolls). The wide band rules above are shared with this block (same furniture: ROLE over NAME, the gold Initiative
   HOLDER chip, the piles, the resource pips + the single gold Credits chip); only the LAYOUT differs: one 56px line does not hold it at 390-899px, so a band is TWO lines:
   line 1 = [ROLE over NAME][chip], line 2 = [hand][Purge ‖ Discard · Deck] ·· [resources / credits] (·· [the Initiative / Blast / Plan buttons], on your own band).
   The band's height is its content's (min 84px / 88px for the footer), so a long line can never clip: the two arenas (flex 1 1 0) absorb the difference. */
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-tcol > [data-trow="band"] { height: auto !important; min-height: 84px !important; margin: 4px 6px 0 !important; border-radius: 24px 24px 0 0; box-sizing: border-box; }
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-tcol > .swu-m-footer-stack { height: auto !important; min-height: 88px !important; margin: 0 6px 4px !important; }
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band { flex-wrap: wrap; align-content: center; align-items: center; column-gap: 10px; row-gap: 6px; padding: 6px 14px; min-height: 84px; }
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band::after { content: ''; order: 3; flex: 0 0 100%; height: 0; }   /* the line break: name + chip above, everything else below */
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-m-hand-pile { order: 4; margin-left: 0; }
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-t2-piles { order: 5; margin-left: 0; }
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-res-badge { order: 6; margin-left: auto; }
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band #swuPassControl { order: 7; }
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 #swuMyControlBand .swu-tbl-name { display: block !important; }   /* the shared rule hid your name while Blast / Plan are on offer: line 1 has the room now */
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-m-band .swu-tbl-name { max-width: 60%; }
/* the pips may wrap (15 resources are two short rows, not a 165px line) */
html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-band-pipsrow { flex-wrap: wrap; max-width: 90px; row-gap: 3px; }
/* the words 'Resources' / 'Credits' step aside on a narrow screen (the pips, 'N/N' and the gold chip say it) */
@media (max-width: 700px) { html:not(.swu-table-wide) #swuMobileRoot.swu-t2 .swu-band-pipsw { display: none; } }
/* 3 players, narrow: three stacked seats: [band · arena · leader/base line] twice, then you. The bands are content-high now; the footer too. */
html:not(.swu-table-wide) #swuMobileRoot.swu-t2.swu-table3 { grid-template-rows: auto 40vh 97px auto 40vh 97px 97px 45vh auto auto !important; }   /* `auto`, not minmax(84px, auto): a track's growth limit only applies with free space, and this scrolling grid has none */
</style>
<script>window.SWU_TABLE_BANDS = true;   // GameLayoutShared.updateInitiative(): the table's button says "Initiative" (owner ruling: never Take / Keep)</script>
<script>
// Table seat bands: the resource / credit PIPS. The board's own code is untouched — this only READS the engine-written count text in each band's (hidden) badge
// (#swuMyResCount, #swuTheirResCount, #swuTblRes{seat}) and paints the band's own meters beside it, as GameLayout.php does for the 2P bands.
(function () {
    function pipsFor(src) {
        var btn = src.parentNode, host = btn.querySelector('.swu-band-meters');
        if (!host) { host = document.createElement('span'); host.className = 'swu-band-meters'; btn.appendChild(host); }
        function paint() {
            var raw = src.textContent || '', m = /(\d+)\s*\/\s*(\d+)/.exec(raw), c = /\+\s*(\d+)/.exec(raw);
            var ready = m ? +m[1] : 0, total = m ? +m[2] : 0, cred = c ? +c[1] : 0;
            var h = '<span class="swu-band-pips"><span class="swu-band-pipsrow">' + '<i class="on"></i>'.repeat(ready) + '<i></i>'.repeat(Math.max(0, total - ready)) +
                    '</span><span class="swu-band-pipsn"><b>' + ready + '</b>/' + total + ' <span class="swu-band-pipsw">Resources</span></span></span>';
            if (cred > 0) h += '<span class="swu-band-pips swu-band-pips--credit" onmousemove="swuLogCardHover(event,\'LAW_T01\')" onmouseout="HideCardDetail()">' +
                '<b class="swu-band-chip">' + cred + '</b><span class="swu-band-pipsn swu-band-pipsw">' + (cred === 1 ? 'Credit' : 'Credits') + '</span></span>';   // ONE gold chip with the count (owner 2026-12-19), as the 2P board
            if (host.innerHTML !== h) host.innerHTML = h;      // only on change: the observer below must not retrigger itself
        }
        paint();
        if (window.MutationObserver) new MutationObserver(paint).observe(src, { childList: true, characterData: true, subtree: true });
    }
    function init() { document.querySelectorAll('#swuMobileRoot.swu-t2 .swu-res-badge-btn > span[id$="ResCount"], #swuMobileRoot.swu-t2 .swu-res-badge-btn > span[id^="swuTblRes"]').forEach(pipsFor); }
    if (document.readyState === 'complete') init(); else window.addEventListener('load', init);
})();
</script>
<?php } ?>
<?php if ($swuTblOn) { ?><div class="swu-tcol" id="swuTableLeft" data-top="<?php echo intval($swuTbl['seating']['left']['top']); ?>" data-bottom="<?php echo intval($swuTbl['seating']['left']['bottom']); ?>"><?php } ?>

<?php if ($swuM2) { ?>
    <!-- ════════ GAMEBOARD REDESIGN, STAGE 2 — the two-player PHONE board (see the .swu-m2 stylesheet below) ═══════════
         HUD strip (sticky) → THEIR mat [band · arenas · leader/base] → the edge → MY mat [base/leader · arenas · you · name ·
         hand · piles + Initiative/Pass]. Every engine id is the one GameLayoutShared.php already writes to; only the order
         and the wrappers are new. The log / chat leave the page for the #swuTray sheet (no Dock on a phone). -->
    <div id="swuSidebar" class="swu-m-hud">
        <div id="swuSidebarHeader">
            <div class="swu-round-phase-group">
                <div class="swu-round-condensed"><span class="swu-round-label">Round</span><span id="swuRoundNumber">—</span></div>
                <div id="swuPhaseLine" class="swu-phase-line"><span class="swu-phase-dot"></span><span id="swuPhaseName">—</span></div>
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
                <button id="swuChatBtn" type="button" title="Log &amp; chat" aria-label="Log and chat" aria-expanded="false" aria-controls="swuTray"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z" stroke-linejoin="round"/></svg><span id="swuChatBadge" hidden>0</span></button>
            </div>
        </div>
        <?php echo SWUScenarioPanelHtml(false); /* Scenarios: title + objective (collapsed on a phone); '' for every other game */ ?>
    </div>
    <!-- The LOG & CHAT sheet: a pop-out over the board from the HUD's chat button. Every id here is the one the shared JS writes to. -->
    <div id="swuTray" role="dialog" aria-label="Log and chat">
        <div id="swuTrayHead">
            <span class="swu-tray-title">Log &amp; Chat</span>
            <button type="button" class="swu-tray-btn" id="swuTrayClose" aria-label="Close log and chat">Close</button>
        </div>
        <div id="swuTrayTabs" role="tablist">
            <button type="button" class="swu-tray-tab" role="tab" data-filter="all" aria-selected="true">All</button>
            <button type="button" class="swu-tray-tab" role="tab" data-filter="log" aria-selected="false">Log</button>
            <button type="button" class="swu-tray-tab" role="tab" data-filter="chat" aria-selected="false">Chat</button>
        </div>
        <div id="swuLastPlayedSection">
            <div class="swu-sidebar-section-label">Last Played</div>
            <div id="swuLastPlayedCard">—</div>
        </div>
        <div class="swu-sidebar-section-label" id="swuLogLabel">Game Log</div>
        <div id="swuLogPanel"></div>
        <div id="swuChatMount"></div>
    </div>

    <!-- ════════ THEIR mat — their band is YOURS MIRRORED top to bottom: piles + hand against their edge, then name + meters ═══ -->
    <div id="swuMatTheirs" class="swu-m-mat swu-m-arena-row is-theirs">
        <div id="swuTheirControlBand" class="swu-m-band is-theirs">
            <div class="swu-m-hand-pile-wrap">
                <div class="swu-m-pile swu-m-hand-pile" id="swuTheirHandPile" title="Opponent hand size">
                    <div class="swu-m-pile-label">Hand</div>
                    <div class="swu-m-hand-pile-slot">
                        <img id="swuTheirHandPileImg" alt="" draggable="false" hidden>
                        <span id="swuTheirHandPileCount" class="swu-m-hand-count" hidden>0</span>
                    </div>
                </div>
            </div>
            <!-- DOM order Deck, Discard, Purged; row-reverse paints Purge ‖ Discard · Deck. -->
            <div class="swu-m-piles" id="theirPileRow">
                <div class="swu-m-pile"><div class="swu-m-pile-label">Deck</div><div id="theirDeckSlot"></div></div>
                <div class="swu-m-pile"><div class="swu-m-pile-label">Discard</div><div id="theirDiscardSlot"></div></div>
                <div class="swu-m-pile"><div class="swu-m-pile-label">Purged</div><div id="theirPurgedSlot"></div></div>
            </div>
            <div id="swuTheirWho" class="swu-band-who"><span id="swuTheirName" class="swu-band-name"></span><span class="swu-band-noinit">No Initiative</span></div>
            <div id="swuTheirResBadge" class="swu-res-badge" data-motion-anchor="theirResources-0">
                <div class="swu-res-badge-btn" title="Opponent resources (hidden)">
                    <img class="swu-res-img" src="./Assets/Icons/swusim-resource-badge.webp" alt="Resources">
                    <span id="swuTheirResCount">0/0</span>
                </div>
            </div>
        </div>
        <div class="swu-m-section is-theirs" id="theirHandSection"><div class="swu-m-label">Their Hand</div>
            <div id="theirHandSlot" class="swu-m-scroll"></div></div>
        <div class="swu-m-arenas">
            <div class="swu-m-arena-col"><div class="swu-arena-glow" aria-hidden="true"></div><div class="swu-m-label">Their Space</div>
                <div id="theirSpaceArenaSlot" class="swu-m-scroll"></div></div>
            <div class="swu-m-arena-col"><div class="swu-arena-glow" aria-hidden="true"></div><div class="swu-m-label">Their Ground</div>
                <div id="theirGroundArenaSlot" class="swu-m-scroll"></div></div>
        </div>
        <div class="swu-m-centers swu-m-lb is-theirs">
            <div class="swu-m-center is-theirs"><div id="theirLeaderSlot"></div></div>
            <div class="swu-m-center is-theirs"><div id="theirBaseHealth" class="swu-base-health"></div><div id="theirBaseSlot"></div><i id="theirTurnPtr" class="swu-turn-ptr swu-turn-ptr-top" aria-hidden="true"></i></div>
        </div>
    </div>

    <div class="swu-m-edge" aria-hidden="true"></div>

    <!-- ════════ MY mat ════════ -->
    <div id="swuMatMine" class="swu-m-mat swu-m-arena-row is-mine">
        <div class="swu-m-centers swu-m-lb is-mine">
            <div class="swu-m-center is-mine"><div id="myBaseHealth" class="swu-base-health"></div><i id="myTurnPtr" class="swu-turn-ptr swu-turn-ptr-bot" aria-hidden="true"></i><div id="myBaseSlot"></div></div>
            <div class="swu-m-center is-mine"><div id="myLeaderSlot"></div></div>
        </div>
        <div class="swu-m-arenas">
            <div class="swu-m-arena-col"><div class="swu-arena-glow" aria-hidden="true"></div><div class="swu-m-label">My Space</div>
                <div id="mySpaceArenaSlot" class="swu-m-scroll"></div></div>
            <div class="swu-m-arena-col"><div class="swu-arena-glow" aria-hidden="true"></div><div class="swu-m-label">My Ground</div>
                <div id="myGroundArenaSlot" class="swu-m-scroll"></div></div>
        </div>
        <!-- The pinned footer: your HAND, then band line 3 — Purge ‖ Discard · Deck │ [Initiative][Pass]. Both are sticky, so the hand and
             Pass are always in reach. ⚠ The hand has to be INSIDE the pinned part: with only the band pinned, the content (HUD + mats) is
             taller than a phone, so at load the pinned band sat ON TOP of the hand and swallowed taps on it (found by swusim-discard-pile-pick). -->
        <div class="swu-m-footer-stack">
        <div class="swu-m-section is-mine"><div class="swu-m-label">My Hand</div>
            <div id="myHandSlot" class="swu-m-scroll"></div></div>
        <!-- The name line (owner 2026-12-24: no "You" label; the name + initiative chip and the resources moved INTO the pinned footer, directly above the piles, so they never float over units):
             name · the initiative chip (updateInitiative() moves the token into #swuMyWho when you hold it) on the left, resources (+ credits) on the right. The badge keeps its engine ids. -->
        <div id="swuMyWholine" class="swu-m-wholine">
            <div id="swuMyWho" class="swu-band-who"><span id="swuMyName" class="swu-band-name"></span><span class="swu-band-noinit">No Initiative</span></div>
            <div class="swu-m-l1">
                <div id="swuMyResBadge" class="swu-res-badge" data-motion-anchor="myResources-0">
                    <div class="swu-res-badge-btn is-clickable" title="View your resources" onclick="swuToggleMyResources()">
                        <img class="swu-res-img" src="./Assets/Icons/swusim-resource-badge.webp" alt="Resources">
                        <span id="swuMyResCount">0/0</span>
                    </div>
                </div>
            </div>
        </div>
        <div id="swuMyControlBand" class="swu-m-band is-mine">
            <!-- Initiative token default home; updateInitiative() moves it into #swuMyWho / #swuTheirWho -->
            <div id="swuInitControl" class="swu-init-control">
                <div id="swuInitHex" class="swu-init-hex" title="Initiative">
                    <span id="swuInitHexText"><span class="swu-init-fill"></span><span class="swu-init-word">Initiative</span></span>
                </div>
            </div>
            <div class="swu-m-piles" id="myPileRow">
                <div class="swu-m-pile"><div class="swu-m-pile-label">Deck</div><div id="myDeckSlot"></div></div>
                <div class="swu-m-pile"><div class="swu-m-pile-label">Discard</div><div id="myDiscardSlot"></div></div>
                <div class="swu-m-pile"><div class="swu-m-pile-label">Purged</div><div id="myPurgedSlot"></div></div>
            </div>
            <div id="swuPassControl" class="swu-init-pass is-idle">
                <div id="swuMobileTakeInit" class="swu-m-takeinit swu-take-init" hidden>
                    <button class="swu-m-takeinit-btn" onclick="event.stopPropagation(); window.swuTakeInitiative();"><span>Initiative</span></button>
                </div>
                <button id="swuPassBtn" class="swu-init-pass-btn" title="Pass"><span>Pass</span></button>
                <button id="swuBlastBtn" class="swu-init-pass-btn swu-take-counter" title="Take the Blast counter (1 damage to each enemy base)" hidden
                        onclick="event.stopPropagation(); window.swuTakeBlastCounter();"><span>Blast</span></button>
                <button id="swuPlanBtn" class="swu-init-pass-btn swu-take-counter" title="Take the Plan counter (draw 1, bottom 1)" hidden
                        onclick="event.stopPropagation(); window.swuTakePlanCounter();"><span>Plan</span></button>
                <button id="swuFourthBtn" class="swu-init-pass-btn swu-take-counter" hidden
                        onclick="event.stopPropagation(); window.swuTakeFourthCounter();"><span>Credit</span></button>
            </div>
        </div>
        </div><!-- /swu-m-footer-stack -->
    </div>
<?php } else { ?>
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
        <div class="swu-m-piles-right<?php echo $swuTblOn ? ' swu-t2-piles' : ''; ?>">
            <div class="swu-m-pile"><div class="swu-m-pile-label">Deck</div><div id="theirDeckSlot"></div></div>
            <div class="swu-m-pile"><div class="swu-m-pile-label">Discard</div><div id="theirDiscardSlot"></div></div>
            <div class="swu-m-pile"><div class="swu-m-pile-label">Purged</div><div id="theirPurgedSlot"></div></div>
        </div>
<?php if ($swuTblOn) { $s = intval($swuTbl['seating']['left']['top']); echo '        <span class="swu-tbl-name" data-seat="' . $s . '" data-role="' . $swuTblRole($s) . '"></span>' . "\n"; } ?>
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
        <div class="swu-m-center is-mine"><div id="myBaseHealth" class="swu-base-health"></div><div id="myBaseSlot"></div><?php if ($swuTblOn) { ?><div id="myBaseTabs" class="swu-base-tabs"></div><i class="swu-turn-ptr swu-turn-ptr-bot" data-seat="<?php echo intval($swuTbl['seating']['left']['bottom']); ?>" aria-hidden="true"></i><?php } ?></div>
        <div class="swu-m-center is-theirs"><div id="theirBaseHealth" class="swu-base-health"></div><div id="theirBaseSlot"></div><?php if ($swuTblOn) { ?><div id="theirBaseTabs" class="swu-base-tabs"></div><i class="swu-turn-ptr swu-turn-ptr-top" data-seat="<?php echo intval($swuTbl['seating']['left']['top']); ?>" aria-hidden="true"></i><?php } ?></div>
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
<?php if ($swuTblOn) { ?>        <div class="swu-t2-piles"><?php } ?>
        <div class="swu-m-pile"><div class="swu-m-pile-label">Deck</div><div id="myDeckSlot"></div></div>
        <div class="swu-m-pile"><div class="swu-m-pile-label">Discard</div><div id="myDiscardSlot"></div></div>
        <div class="swu-m-pile"><div class="swu-m-pile-label">Purged</div><div id="myPurgedSlot"></div></div>
<?php if ($swuTblOn) { ?>        </div><?php } ?>
<?php if ($swuTblOn) { $s = $swuTblViewerSeat; echo '        <span class="swu-tbl-name" data-seat="' . $s . '" data-role="' . $swuTblRole($s) . '"></span>' . "\n"; } ?>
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
<?php } /* /$swuM2 else */ ?>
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
<?php if ($swuTblOn) { ?>
    <!-- GAMEBOARD REDESIGN, Stage 3 (desktop table): the right-hand log/chat COLUMN is gone. #swuSidebar is the HUD top BAR (Round · Phase · House Rules ····
         Undo ▾ · ⚙ · chat + steel unread badge); the Last Played / log / composer live in #swuTray, a pop-out panel. Every id is the one the shared JS writes to. -->
    <div id="swuSidebar" class="swu-t2-hud">
        <div id="swuSidebarHeader">
            <div class="swu-round-phase-group">
                <div class="swu-round-condensed"><span class="swu-round-label">Round</span><span id="swuRoundNumber">—</span></div>
                <div id="swuPhaseLine" class="swu-phase-line"><span class="swu-phase-dot"></span><span id="swuPhaseName">—</span></div>
                <span class="swu-hr-wrap" hidden><button id="swuHouseRulesChip" class="swu-hr-chip" type="button" hidden
                    aria-label="House rules" aria-haspopup="true" aria-expanded="false"
                    onclick="event.stopPropagation(); window.swuToggleHouseRules();">House Rules</button>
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
                <button id="swuChatBtn" type="button" title="Log &amp; chat" aria-label="Log and chat" aria-expanded="false" aria-controls="swuTray"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z" stroke-linejoin="round"/></svg><span id="swuChatBadge" hidden>0</span></button>
            </div>
        </div>
        <?php echo SWUScenarioPanelHtml(false); ?>
    </div>
    <div id="swuTray" role="dialog" aria-label="Log and chat">
        <div id="swuTrayHead">
            <span class="swu-tray-title">Log &amp; Chat</span>
            <button type="button" class="swu-tray-btn" id="swuTrayClose" aria-label="Close log and chat">Close</button>
        </div>
        <div id="swuTrayTabs" role="tablist">
            <button type="button" class="swu-tray-tab" role="tab" data-filter="all" aria-selected="true">All</button>
            <button type="button" class="swu-tray-tab" role="tab" data-filter="log" aria-selected="false">Log</button>
            <button type="button" class="swu-tray-tab" role="tab" data-filter="chat" aria-selected="false">Chat</button>
        </div>
        <div id="swuLastPlayedSection">
            <div class="swu-sidebar-section-label">Last Played</div>
            <div id="swuLastPlayedCard">—</div>
        </div>
        <div class="swu-sidebar-section-label" id="swuLogLabel">Game Log</div>
        <div id="swuLogPanel"></div>
        <div id="swuChatMount"></div>
    </div>
<?php } ?>
<?php if (!$swuM2 && !$swuTblOn) { ?>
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
<?php } ?>

</div>

<?php if ($swuTblOn) { ?>
<script>
// Gameboard redesign, Stage 3 (desktop table): the #swuTray panel (open/close, tabs, Escape) and the steel unread badge. The shared board code is untouched.
(function () {
    var tray = document.getElementById('swuTray'), chatBtn = document.getElementById('swuChatBtn'), badge = document.getElementById('swuChatBadge');
    if (!tray || !chatBtn || !badge) return;
    function logPanel() { return document.getElementById('swuLogPanel'); }
    function clearBadge() { badge.hidden = true; badge.textContent = '0'; }
    function setOpen(open) {
        tray.classList.toggle('is-open', open);
        document.documentElement.classList.toggle('swu-t2-tray', open);
        chatBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) { clearBadge(); var lp = logPanel(); if (lp) lp.scrollTop = lp.scrollHeight; }
    }
    chatBtn.addEventListener('click', function () { setOpen(!tray.classList.contains('is-open')); });
    document.getElementById('swuTrayClose').addEventListener('click', function () { setOpen(false); chatBtn.focus(); });
    document.getElementById('swuTrayTabs').addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-filter]'); if (!b) return;
        var lp = logPanel(); if (lp) { lp.setAttribute('data-filter', b.getAttribute('data-filter')); lp.scrollTop = lp.scrollHeight; }
        [].forEach.call(this.querySelectorAll('[data-filter]'), function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
    });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && tray.classList.contains('is-open')) { setOpen(false); chatBtn.focus(); } });
    // Unread badge: CHAT rows from OTHER seats that land while the tray is shut. The first 3s are history replay (the chat poll re-sends the backlog on load).
    var armed = false; setTimeout(function () { armed = true; }, 3000);
    function mySeat() { var m = /[?&]playerID=(\d+)/.exec(location.search); return m ? m[1] : (window.playerID || ''); }
    var lp0 = logPanel();
    if (lp0 && window.MutationObserver) new MutationObserver(function (muts) {
        if (!armed || tray.classList.contains('is-open')) return;
        var add = 0;
        muts.forEach(function (m) { [].forEach.call(m.addedNodes, function (n) {
            if (n.nodeType === 1 && n.classList.contains('swu-log-CHAT') && !n.classList.contains('chatMsg-p' + mySeat())) add++;
        }); });
        if (!add) return;
        var n = (parseInt(badge.textContent, 10) || 0) + add;
        badge.textContent = n > 9 ? '9+' : String(n); badge.hidden = false;
    }).observe(lp0, { childList: true });
    // Opponents' hand rows: the count the CSS draws on the ONE card back (the engine renders every back).
    function tagHands() {
        [].forEach.call(document.querySelectorAll('#swuTableRight .swu-tbl-hand:not(.is-mate) [id$="Hand"]'), function (h) {
            var n = h.children.length; if (n > 1 || n === 1) { if (h.getAttribute('data-n') !== String(n)) h.setAttribute('data-n', String(n)); } else h.removeAttribute('data-n');
        });
    }
    if (window.MutationObserver) new MutationObserver(tagHands).observe(document.getElementById('swuMobileRoot'), { childList: true, subtree: true });
    tagHands();
    window.swuTray = { open: function () { setOpen(true); }, close: function () { setOpen(false); } };
})();
</script>
<script>
// Gameboard redesign (desktop table): the WHOLE-QUADRANT mats (see the .swu-tblmat note in the stylesheet above). One rounded <div> per seat, drawn behind that
// seat's rows and sized to their union — nothing is wrapped, so every DOM id and every `.swu-tcol > [data-trow]` rule is untouched. Playmat art for each seat is
// painted HERE (ApplyCosmeticPlaymats still paints the arena rows; this re-applies right after it and clears the row, so there is one layer, on the mat).
(function () {
    var root = document.getElementById('swuMobileRoot'), L = document.getElementById('swuTableLeft'), R = document.getElementById('swuTableRight');
    if (!root || !L || !R) return;
    var mats = {}, queued = false;
    var TINT = 'rgba(10,10,10,0.67)';   // the same dark layer ApplyCosmeticPlaymats lays over mat art
    function ok(el) { if (!el) return null; var cs = getComputedStyle(el); if (cs.display === 'none' || cs.display === 'contents' || cs.visibility === 'hidden' || cs.position === 'fixed') return null;
        var r = el.getBoundingClientRect(); return (r.width > 0 && r.height > 0) ? r : null; }
    function union(els) { var u = null; els.forEach(function (el) { var r = ok(el); if (!r) return; u = u ? { l: Math.min(u.l, r.left), t: Math.min(u.t, r.top), r: Math.max(u.r, r.right), b: Math.max(u.b, r.bottom) } : { l: r.left, t: r.top, r: r.right, b: r.bottom }; }); return u; }
    function q(col, sel) { return [].slice.call(col.querySelectorAll(sel)); }
    function mat(seat) { if (!mats[seat]) { var d = document.createElement('div'); d.className = 'swu-tblmat'; d.setAttribute('data-seat', seat); d.setAttribute('aria-hidden', 'true'); root.insertBefore(d, root.firstChild); mats[seat] = d; } return mats[seat]; }
    function playmat(seat) { var c = window.SWU_COSMETICS; return (c && c.seats && c.seats[seat] && c.seats[seat].playmat) || ''; }
    function showMats() { try { return typeof window.swuShowPlaymats === 'function' ? !!window.swuShowPlaymats() : true; } catch (e) { return true; } }
    function layout() {
        queued = false;
        var wide = document.documentElement.classList.contains('swu-table-wide');
        var rr = root.getBoundingClientRect();
        // Narrow (< 900px): the root is the page's SCROLLER, so the mats are drawn in its CONTENT coordinates (+ scroll). In the stacked 4-place table the leader/base row holds
        // BOTH seats of a column side by side, so a seat's mat there takes its band + arena (or arena + hand + footer) and leaves that shared row as plain table; the 3-player table's
        // seats are whole stacked blocks, so its mats keep their leader/base cells.
        var sx = wide ? 0 : root.scrollLeft, sy = wide ? 0 : root.scrollTop, shared = !wide && !root.classList.contains('swu-table3');
        var specs = [], lt = +L.getAttribute('data-top'), lb = +L.getAttribute('data-bottom'), rt = +R.getAttribute('data-top'), rb = +R.getAttribute('data-bottom');
        var lc = '.swu-m-centers-row > .swu-m-center';
        specs.push({ seat: lt, rows: ['[data-trow="band"]', '[data-trow="arena-top"]'], col: L, cells: [lc + ':nth-child(3)', lc + ':nth-child(4)'], arena: '[data-trow="arena-top"]' });
        specs.push({ seat: lb, rows: ['[data-trow="arena-bot"]', '[data-trow="hand"]', '[data-trow="footer"]'], col: L, cells: [lc + ':nth-child(1)', lc + ':nth-child(2)'], arena: '[data-trow="arena-bot"]' });
        specs.push({ seat: rt, rows: ['[data-trow="band"]', '[data-trow="arena-top"]'], col: R, cells: [lc + '[data-seat="' + rt + '"]'], arena: '[data-trow="arena-top"]' });
        if (rb > 0) specs.push({ seat: rb, rows: ['[data-trow="arena-bot"]', '[data-trow="hand"]', '[data-trow="footer"]'], col: R, cells: [lc + '[data-seat="' + rb + '"]'], arena: '[data-trow="arena-bot"]' });
        var live = {}, c = window.SWU_COSMETICS, show = showMats();
        specs.forEach(function (sp) {
            var els = [];
            sp.rows.forEach(function (sel) { els = els.concat(q(sp.col, ':scope > ' + sel)); });
            if (!shared) sp.cells.forEach(function (sel) { els = els.concat(q(sp.col, sel)); });
            var u = union(els), m = mat(sp.seat); live[sp.seat] = 1;
            if (!u) { m.style.display = 'none'; return; }
            m.style.display = ''; m.style.left = Math.round(u.l - rr.left + sx) + 'px'; m.style.top = Math.round(u.t - rr.top + sy) + 'px';
            m.style.width = Math.round(u.r - u.l) + 'px'; m.style.height = Math.round(u.b - u.t) + 'px';
            var ar = sp.col.querySelector(':scope > ' + sp.arena);
            if (ar) { m.classList.toggle('is-mine', ar.classList.contains('is-mine')); m.classList.toggle('is-theirs', ar.classList.contains('is-theirs')); }
            var pm = show ? playmat(sp.seat) : '';
            var bg = pm ? "linear-gradient(" + TINT + "," + TINT + "), url('" + pm + "')" : '';
            if (m.getAttribute('data-pm') !== pm) { m.style.backgroundImage = bg; m.setAttribute('data-pm', pm); }
        });
        Object.keys(mats).forEach(function (k) { if (!live[k]) mats[k].style.display = 'none'; });
        [].forEach.call(root.querySelectorAll('.swu-tcol > .swu-m-arena-row'), function (r) { if (r.style.backgroundImage) r.style.backgroundImage = ''; });
    }
    function schedule() { if (queued) return; queued = true; (window.requestAnimationFrame || setTimeout)(layout); }
    window.swuLayoutTableMats = schedule;
    var orig = window.ApplyCosmeticPlaymats;
    if (typeof orig === 'function') window.ApplyCosmeticPlaymats = function () { var r = orig.apply(this, arguments); schedule(); return r; };
    window.addEventListener('resize', schedule);
    if (window.ResizeObserver) { var ro = new ResizeObserver(schedule); ro.observe(root); ro.observe(L); ro.observe(R); }
    if (window.MutationObserver) new MutationObserver(schedule).observe(root, { childList: true, subtree: true });
    [0, 300, 1200, 3000].forEach(function (t) { setTimeout(schedule, t); });
    schedule();
})();
</script>
<?php } ?>
<?php if ($swuM2) { ?>
<script>
// Gameboard redesign, Stage 2 (phone, 2P): the sheet, the unread badge, the names, the meters, the turn pointer.
// GameLayoutShared's board code is untouched — this only READS what the engine writes and paints the band's own elements.
(function () {
    window.SWU_BAND_LAYOUT = true;        // GameLayoutShared.updateInitiative(): the chip sits beside the NAME, and the label is "Initiative"
    window.SWU_PHONE_BANDS = true;        // ...at any width (the desktop bands are gated to >800px)
    var root = document.getElementById('swuMobileRoot');
    var multi = root.classList.contains('swu-m3');
    if (multi) window.SWU_M3 = true;      // Stage 3: GameLayoutShared draws the Home rows as the redesigned compact bands; the chip guards its holder
    var sb = document.getElementById('swuSidebar'), tray = document.getElementById('swuTray');
    var chatBtn = document.getElementById('swuChatBtn'), badge = document.getElementById('swuChatBadge');
    function hudH() { root.style.setProperty('--swu-m-hud-h', Math.round(sb.getBoundingClientRect().height) + 'px'); }
    function logPanel() { return document.getElementById('swuLogPanel'); }
    function clearBadge() { badge.hidden = true; badge.textContent = '0'; }
    function setOpen(open) {
        tray.classList.toggle('is-open', open);
        document.documentElement.classList.toggle('swu-m-sheet', open);
        chatBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            hudH(); clearBadge();
            var lp = logPanel(); if (lp) lp.scrollTop = lp.scrollHeight;
        }
    }
    chatBtn.addEventListener('click', function () { setOpen(!tray.classList.contains('is-open')); });
    document.getElementById('swuTrayClose').addEventListener('click', function () { setOpen(false); chatBtn.focus(); });
    document.getElementById('swuTrayTabs').addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-filter]'); if (!b) return;
        var lp = logPanel(); if (lp) { lp.setAttribute('data-filter', b.getAttribute('data-filter')); lp.scrollTop = lp.scrollHeight; }
        [].forEach.call(this.querySelectorAll('[data-filter]'), function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
    });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && tray.classList.contains('is-open')) { setOpen(false); chatBtn.focus(); } });
    // Unread badge: counts CHAT rows from OTHER seats that land while the sheet is shut. The first 3s are history replay
    // (the chat poll re-sends the backlog on load), so they never count.
    var armed = false; setTimeout(function () { armed = true; }, 3000);
    function mySeat() { var m = /[?&]playerID=(\d+)/.exec(location.search); return m ? m[1] : (window.playerID || ''); }
    var lp0 = logPanel();
    if (lp0 && window.MutationObserver) new MutationObserver(function (muts) {
        if (!armed || tray.classList.contains('is-open')) return;
        var add = 0;
        muts.forEach(function (m) { [].forEach.call(m.addedNodes, function (n) {
            if (n.nodeType === 1 && n.classList.contains('swu-log-CHAT') && !n.classList.contains('chatMsg-p' + mySeat())) add++;
        }); });
        if (!add) return;
        var n = (parseInt(badge.textContent, 10) || 0) + add;
        badge.textContent = n > 9 ? '9+' : String(n); badge.hidden = false;
    }).observe(lp0, { childList: true });
    window.addEventListener('resize', hudH);
    if (window.ResizeObserver) new ResizeObserver(hudH).observe(sb);
    window.swuTray = { open: function () { setOpen(true); }, close: function () { setOpen(false) } };
    hudH();

    // Turn pointer: whose turn it is (swuMyTurn, from GameLayoutShared) x each base's aspect colour (its health bar's --hb-c).
    function seat(which, on) {
        var ptr = document.getElementById(which + 'TurnPtr'); if (!ptr) return;
        var bar = document.querySelector('#' + which + 'BaseHealth .swu-hb');
        var c = bar && bar.style.getPropertyValue('--hb-c');
        if (c) ptr.style.setProperty('--ptr-c', c.trim());
        ptr.classList.toggle('is-on', !!on && !!bar);
    }
    window.swuUpdateTurnPointer = function () {
        var has = String(window.TurnPlayerData == null ? '' : window.TurnPlayerData).trim() !== '';
        var mine = has && typeof window.swuMyTurn === 'function' && window.swuMyTurn();
        var theirOn = has && !mine;
        // 3+ seats: the matchup board's opponent is ONE seat of several — point at it only when it is THAT seat's turn (another opponent's turn shows on its Home row).
        if (multi && window.swuView && window.swuView.mode === 'matchup' && window.swuView.oppSeat)
            theirOn = has && parseInt(String(window.TurnPlayerData).trim(), 10) === parseInt(window.swuView.oppSeat, 10);
        seat('my', has && mine); seat('their', theirOn);
    };
    ['myBaseHealth', 'theirBaseHealth'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el && window.MutationObserver) new MutationObserver(function () { window.swuUpdateTurnPointer(); })
            .observe(el, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'data-hb-key'] });
    });
    window.addEventListener('load', function () { window.swuUpdateTurnPointer(); hudH(); });

    // Names + the resource / credit meters (the same reader the desktop bands use).
    function names() {
        var a = document.getElementById('swuMyName'), b = document.getElementById('swuTheirName');
        if (multi && window.swuView) {
            // 3+ seats: YOU are the view's seat and THEIR band is the matchup's opponent (swuView changes when you Zoom a Home row).
            var nm3 = function (seat) { return typeof window.swuSeatName === 'function' ? window.swuSeatName(seat) : ('P' + seat); };
            if (a) a.textContent = nm3(window.swuView.viewSeat);
            if (b) b.textContent = nm3(window.swuView.oppSeat);
            root.classList.toggle('swu-team', !!window.SWUIsTeamGame);
            root.classList.toggle('is-teammate-view', !!window.SWUIsTeamGame && typeof window.swuIsTeammate === 'function' && window.swuIsTeammate(window.swuView.oppSeat));
            return;
        }
        var me = parseInt(window.SWU_VIEWER_SEAT, 10); if (me !== 1 && me !== 2) me = 1;
        var nm = window.SWU_SEAT_DISPLAY_NAMES || {};
        if (a) a.textContent = nm[String(me)] || ('P' + me);
        if (b) b.textContent = nm[String(3 - me)] || ('P' + (3 - me));
    }
    function pipsFor(countId, hostId) {
        var src = document.getElementById(countId); if (!src) return;
        var btn = src.parentNode, host = document.getElementById(hostId);
        if (!host) { host = document.createElement('span'); host.id = hostId; host.className = 'swu-band-meters'; btn.appendChild(host); }
        function paint() {
            var raw = src.textContent || '', m = /(\d+)\s*\/\s*(\d+)/.exec(raw), c = /\+\s*(\d+)/.exec(raw);
            var ready = m ? +m[1] : 0, total = m ? +m[2] : 0, cred = c ? +c[1] : 0, h = '';
            h += '<span class="swu-band-pips"><span class="swu-band-pipsn"><b>' + ready + '</b>/' + total + ' Resources</span></span>';
            if (cred > 0) h += '<span class="swu-band-pips swu-band-pips--credit"><span class="swu-band-pipsn"><b>' + cred + '</b> ' + (cred === 1 ? 'Credit' : 'Credits') + '</span></span>';
            if (host.innerHTML !== h) host.innerHTML = h;
        }
        paint();
        if (window.MutationObserver) new MutationObserver(paint).observe(src, { childList: true, characterData: true, subtree: true });
    }
    function init() {
        names(); pipsFor('swuMyResCount', 'swuMyMeters'); pipsFor('swuTheirResCount', 'swuTheirMeters'); hudH();
        if (multi && typeof window.swuSetView === 'function' && !window.swuSetView.__m3) {
            // A Home row's Zoom (or Go back) switches the matchup: repaint the names + team rim, and re-seat the initiative chip.
            var orig = window.swuSetView;
            window.swuSetView = function () { var r = orig.apply(this, arguments); names(); if (typeof window.swuRefreshInitiative === 'function') window.swuRefreshInitiative(); return r; };
            window.swuSetView.__m3 = true;
        }
        // The first view is assigned by the shared script after load (not through swuSetView), so keep the names / team rim in step with it.
        if (multi) setInterval(names, 800);
    }
    // SWU_SEAT_DISPLAY_NAMES / SWU_VIEWER_SEAT are printed by GameLayoutShared (included last), so wait for the page.
    if (document.readyState === 'complete') init(); else window.addEventListener('load', init);
})();
</script>
<?php } ?>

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
        // TABLE (swu-t2): an empty hand keeps its slot as the dashed well + a 0, like an empty pile (owner 2026-12-19). The phone / 2P keep the old behaviour (a bare 0 badge there was a bug).
        var root = document.getElementById('swuMobileRoot');
        if (root && root.classList.contains('swu-t2')) { if (count.textContent !== '0') count.textContent = '0'; count.hidden = false; }
        else count.hidden = true;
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

<?php if ($swuTblOn) { ?>
<!-- ════════ MY HAND: FULL CARDS, FANNED — TABLE layout (3P / 4P / 2v2) — gameboard redesign fan Stage 2, owner 2026-12-23 ════════
     The same Arena fan as the 2P desktop board (GameLayout.php #swuHandFanCss — a table-scoped COPY of its knobs/hover/script, so the 2P output is untouched). TABLE ONLY: the phone never emits this block,
     and window.SWU_HAND_FULLCARDS (read by the generated hand render) is set here only. Scoped to #swuMobileRoot.swu-t2, ONE rule set for wide AND narrow:
       • the hand SLOT is lifted out of its row (position:absolute, bottom = the row's bottom edge) and made tall enough to hold the visible fan + the headroom a hovered card rises into; it is click-through, only the CARDS take the pointer;
       • the wrapper clips at the row's bottom edge: that edge is the WINDOW edge for the 4P / 2v2 wide strip (fixed at bottom:0) and the top of the footer band for the 3P table and the narrow stack, so the tucked part of every card
         sits "behind" the band / the screen edge. The hovered card lifts clear of that edge and covers whatever is above it (owner: cover text, never go behind it).
       • --tfan-h is the row's height (wide 4P strip: --t2-handrow-h; otherwise cardsize + 24px, as the shared static row): card height = --tfan-h x --swu-fan-size.
     ⚠ ALL the tuning knobs are the custom properties in the first rule below (they live on the table root, not on <html>). -->
<style id="swuTableFanCss">
html.swu-hand-fan #swuMobileRoot.swu-t2 {
    --swu-fan-size:        1.45;
    --swu-fan-tuck:        0.35;
    --swu-fan-min-visible: 0.28;
    --swu-fan-rot-max:     8;
    --swu-fan-rot-step:    2.6;
    --swu-fan-gap:         6px;
    --swu-fan-max-h:       300px;
    --swu-fan-hover-scale: 1.12;
    --swu-fan-spread:      14px;
    --swu-fan-edge-gap:    12px;
    --swu-fan-dur-in:      300ms;
    --swu-fan-dur-out:     260ms;
    --swu-fan-ease-in:     300ms cubic-bezier(0.3, 0.6, 0.25, 1);
    --swu-fan-ease-out:    260ms cubic-bezier(0.3, 0.5, 0.3, 1);
    --tfan-h:              calc(var(--swu-cardsize, 80px) + 24px);        /* 3P table + the narrow stack: the shared static hand row */
    /* derived — leave alone */
    --swu-fan-card-h:   min(calc(var(--tfan-h) * var(--swu-fan-size)), var(--swu-fan-max-h));
    --swu-fan-card-w:   calc(var(--swu-fan-card-h) * 0.7166);
    --swu-fan-vis:      calc(var(--swu-fan-card-h) * (1 - var(--swu-fan-tuck)));
    --swu-fan-lift:     calc(var(--swu-fan-card-h) * var(--swu-fan-tuck) + var(--swu-fan-edge-gap) + 5px);
    --swu-fan-head:     calc(var(--swu-fan-card-h) * (var(--swu-fan-tuck) + var(--swu-fan-hover-scale) - 1) + var(--swu-fan-edge-gap) + 8px);
    --swu-fan-overhang: calc(var(--swu-fan-card-h) * 0.09);
}
html.swu-hand-fan.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) { --tfan-h: var(--t2-handrow-h); }   /* 4P / 2v2 wide: the full-width strip at the window edge */
/* the section that holds my slot: the anchor for the absolute slot, above the arenas/bands so the lifted card covers them */
html.swu-hand-fan #swuMobileRoot.swu-t2 .swu-tcol > [data-trow="hand"]:has(> #myHandSlot) { position: relative; z-index: 40 !important; overflow: visible; pointer-events: none; }   /* above the bands / the Initiative-Pass cluster (7) so a lifted card COVERS their text, never slides behind it */
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHandSlot {
    position: absolute; left: 0; right: 0; bottom: 0; top: auto; width: auto; height: calc(var(--swu-fan-vis) + var(--swu-fan-head)) !important; min-height: 0 !important;
    box-sizing: border-box; padding: 0 !important; margin: 0; display: block; overflow: visible; pointer-events: none; background: none; }
html.swu-hand-fan.swu-table-wide #swuMobileRoot.swu-t2:not(.swu-table3) #myHandSlot { left: var(--t2-hand-gap); right: calc(var(--t2-actions-w) + var(--t2-hand-gap) * 2); width: auto !important; }   /* !important: the strip's own `.swu-m-scroll{width:100%}` is more specific */   /* the cluster sits over the strip's right end */
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHandWrapper { box-sizing: border-box; width: 100%; max-width: 100%; height: 100%; margin: 0; padding: var(--swu-fan-head) var(--swu-fan-overhang) 0;
    overflow-x: auto; overflow-y: hidden; scrollbar-width: none; pointer-events: none; }
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHandWrapper::-webkit-scrollbar { display: none; }
/* fallback only: a hand too long to keep each card >= --swu-fan-min-visible scrolls, and the scrollbar comes back so it is discoverable */
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHandWrapper:has(#myHand[data-fan="scroll"]) { scrollbar-width: thin; scrollbar-color: rgba(196,208,220,0.55) transparent; pointer-events: none; }
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHandWrapper:has(#myHand[data-fan="scroll"])::-webkit-scrollbar { display: block; height: 6px; }
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHandWrapper:has(#myHand[data-fan="scroll"])::-webkit-scrollbar-thumb { background: rgba(196,208,220,0.55); border-radius: 3px; }
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHand { gap: 0 !important; align-items: flex-start !important; justify-content: safe center !important; height: var(--swu-fan-vis) !important; min-height: var(--swu-fan-vis); min-width: 100%; }
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHand > span[id] { pointer-events: auto; transform-origin: 50% 60%; z-index: 1;
    transform: translateY(var(--fy, 0px)) rotate(var(--fr, 0deg));
    transition: transform var(--swu-fan-ease-out), translate var(--swu-fan-ease-out), transform-origin var(--swu-fan-ease-out), filter var(--swu-fan-ease-out), z-index 0s linear var(--swu-fan-dur-out);
    will-change: transform; filter: drop-shadow(-5px 2px 6px rgba(0, 0, 0, 0.5)); }
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHand img { height: var(--swu-fan-card-h) !important; width: var(--swu-fan-card-w) !important; max-width: none !important; border-radius: 9px; object-fit: cover; }
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHandWrapper .selectable-card.swu-fan-lift,
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHandWrapper .selectable-card.selected-inline {
    transform: translateY(calc(-1 * var(--swu-fan-lift))) rotate(0deg) scale(var(--swu-fan-hover-scale)); transform-origin: 50% 100%; z-index: 30;
    transition: transform var(--swu-fan-ease-in), translate var(--swu-fan-ease-in), transform-origin var(--swu-fan-ease-in), filter var(--swu-fan-ease-in), z-index 0s; }
@media (hover: hover) { html.swu-hand-fan #swuMobileRoot.swu-t2 #myHandWrapper .selectable-card:hover {
    transform: translateY(calc(-1 * var(--swu-fan-lift))) rotate(0deg) scale(var(--swu-fan-hover-scale)); transform-origin: 50% 100%; z-index: 30;
    transition: transform var(--swu-fan-ease-in), translate var(--swu-fan-ease-in), transform-origin var(--swu-fan-ease-in), filter var(--swu-fan-ease-in), z-index 0s; } }
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHandWrapper .selectable-card.swu-fan-lift { filter: drop-shadow(0 4px 14px rgba(0, 0, 0, 0.65)); }
@media (hover: hover) { html.swu-hand-fan #swuMobileRoot.swu-t2 #myHandWrapper .selectable-card:hover { filter: drop-shadow(0 4px 14px rgba(0, 0, 0, 0.65)); } }
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHand > span.swu-fan-lift + span { translate: var(--swu-fan-spread) 0; }
@media (hover: hover) { html.swu-hand-fan #swuMobileRoot.swu-t2 #myHand > span:hover + span { translate: var(--swu-fan-spread) 0; } }
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHand > span.swu-fan-lift + span + span { translate: calc(var(--swu-fan-spread) / 2) 0; }
@media (hover: hover) { html.swu-hand-fan #swuMobileRoot.swu-t2 #myHand > span:hover + span + span { translate: calc(var(--swu-fan-spread) / 2) 0; } }
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHand > span:has(+ span.swu-fan-lift) { translate: calc(-1 * var(--swu-fan-spread)) 0; }
@media (hover: hover) { html.swu-hand-fan #swuMobileRoot.swu-t2 #myHand > span:has(+ span:hover) { translate: calc(-1 * var(--swu-fan-spread)) 0; } }
html.swu-hand-fan #swuMobileRoot.swu-t2 #myHand > span:has(+ span + span.swu-fan-lift) { translate: calc(-0.5 * var(--swu-fan-spread)) 0; }
@media (hover: hover) { html.swu-hand-fan #swuMobileRoot.swu-t2 #myHand > span:has(+ span + span:hover) { translate: calc(-0.5 * var(--swu-fan-spread)) 0; } }
@media (prefers-reduced-motion: reduce) { html.swu-hand-fan #swuMobileRoot.swu-t2 #myHand > span[id] { transition: none; } }
</style>
<script>
(function () {
    // before the first render: ask the generated hand render for the full-card art (NextTurnRender.php's `_hf_my`). Table only.
    window.SWU_HAND_FULLCARDS = true;
    document.documentElement.classList.add('swu-hand-fan');
    document.addEventListener('error', function (e) {      // a missing full-art file falls back to the crop of the same card
        var t = e.target; if (!t || t.tagName !== 'IMG' || !t.closest || !t.closest('#myHand')) return;
        if (t.dataset.fanFallback || t.src.indexOf('/WebpImages/') < 0) return;
        t.dataset.fanFallback = '1'; t.src = t.src.replace('/WebpImages/', '/concat/');
    }, true);
    var root = null;
    function num(name, dflt) { var v = parseFloat(getComputedStyle(root).getPropertyValue(name)); return isFinite(v) ? v : dflt; }
    // TOUCH MODEL (owner 2026-12-24, iPad: the first tap used to PLAY the card). Only where the primary input cannot hover ((hover: none): iPad / phone). A mouse (hover: hover) never enters this: it keeps the pure-CSS :hover lift.
    // First tap on a card LIFTS it (class swu-fan-lift = the same pose as :hover); a tap on the lifted card lets the click through = PLAYS it; a tap anywhere else lowers it. Capture phase, so the first tap never reaches the card's onclick.
    // During a decision (SelectionMode.active) a single tap selects as before. The engine rewrites #myHand on every redraw, so the class is re-applied by id + art src.
    var lifted = null;
    function touchOnly() { return !!(window.matchMedia && window.matchMedia('(hover: none)').matches); }
    function srcOf(sp) { var im = sp.querySelector('img'); return im ? im.getAttribute('src') : ''; }
    function lower() { lifted = null; var l = document.querySelectorAll('#myHand > span.swu-fan-lift'); for (var i = 0; i < l.length; i++) l[i].classList.remove('swu-fan-lift'); }
    document.addEventListener('click', function (e) {
        if (!touchOnly()) return;
        var t = e.target, card = t && t.closest ? t.closest('#myHand > span[id]') : null;
        if (!card) { if (lifted) lower(); return; }
        if (window.SelectionMode && window.SelectionMode.active) { if (lifted) lower(); return; }
        if (lifted && lifted.id === card.id) { lower(); return; }
        e.preventDefault(); e.stopPropagation();
        lower(); lifted = { id: card.id, src: srcOf(card) }; card.classList.add('swu-fan-lift');
    }, true);
    // iOS WebKit fires NO click for a tap on a non-interactive element (a delegated document click never sees it), so "tap elsewhere lowers" listens to pointerdown too.
    document.addEventListener('pointerdown', function (e) {
        if (!lifted || !touchOnly()) return;
        var t = e.target; if (t && t.closest && t.closest('#myHand > span[id]')) return;
        lower();
    }, true);
    var busy = false;
    function fan() {
        if (busy) return; busy = true;
        try {
            root = root || document.getElementById('swuMobileRoot');
            var wrap = document.getElementById('myHandWrapper'), hand = document.getElementById('myHand'); if (!wrap || !hand || !root) return;
            var cards = Array.prototype.filter.call(hand.children, function (c) { return c.id && c.tagName === 'SPAN'; }); var n = cards.length; if (!n) return;
            var cw = cards[0].offsetWidth; if (!(cw > 0)) return;
            var cs = getComputedStyle(wrap), W = wrap.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
            var minVis = num('--swu-fan-min-visible', 0.28), rotMax = num('--swu-fan-rot-max', 8), rotStep = num('--swu-fan-rot-step', 2.6), gap = num('--swu-fan-gap', 6);
            var slotW = cw + 2;
            var step = n > 1 ? Math.min(slotW + gap, (W - 4 - slotW) / (n - 1)) : 0;
            var minStep = Math.max(2, cw * minVis), over = false;
            if (n > 1 && step < minStep) { step = minStep; over = true; }
            var c = (n - 1) / 2, dTh = n > 1 ? Math.min(rotStep, rotMax / c) : 0;
            var R = dTh > 0 ? step / (dTh * Math.PI / 180) : 0;
            var keep = false;
            for (var i = 0; i < n; i++) {
                var th = (i - c) * dTh, y = R > 0 ? R * (1 - Math.cos(th * Math.PI / 180)) : 0, sp = cards[i];
                if (!sp.dataset.fp) { sp.style.transition = 'none'; (window.__swuFresh = window.__swuFresh || []).push(sp); }   /* a NEW card (the engine rewrites #myHand on every redraw) takes its pose with NO transition, else it eases from upright into the fan = a visible jerk */
                sp.style.setProperty('--fr', th.toFixed(2) + 'deg'); sp.style.setProperty('--fy', y.toFixed(1) + 'px');
                sp.style.marginLeft = (i === 0 ? 1 : (step - slotW + 1)) + 'px';
                if (lifted) { var on = (sp.id === lifted.id && srcOf(sp) === lifted.src); if (on) keep = true; sp.classList.toggle('swu-fan-lift', on); }
            }
            { var fr = window.__swuFresh; if (fr && fr.length) { void hand.offsetWidth; for (var q = 0; q < fr.length; q++) { fr[q].style.transition = ''; fr[q].dataset.fp = '1'; } window.__swuFresh = []; } }
            if (lifted && !keep) lifted = null;
            hand.dataset.fan = over ? 'scroll' : 'fit';
        } finally { busy = false; }
    }
    function watch() {
        var slot = document.getElementById('myHandSlot'); if (!slot) return;
        new MutationObserver(fan).observe(slot, { childList: true, subtree: true });
        if (window.ResizeObserver) new ResizeObserver(fan).observe(slot);
        window.addEventListener('resize', fan); fan();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watch); else watch();
    setInterval(fan, 700);
})();
</script>
<?php } ?>

<?php if ($swuM2) { ?>
<!-- ════════ MY HAND: FULL CARDS, FANNED — PHONE (2P and 3P/4P Twin Suns boards) — gameboard redesign fan Stage 3, owner 2026-12-23 ════════
     The same Arena fan as the 2P desktop board and the table (a phone-scoped COPY of their knobs/script: those outputs are untouched). PHONE ONLY: emitted for the redesigned phone board ($swuM2), never for the table
     or for the Always Two / legacy boards (they keep the square crops); window.SWU_HAND_FULLCARDS (read by the generated hand render) is set here only.
       • the hand SECTION (inside the pinned footer stack) is exactly as tall as the VISIBLE part of the fan; the slot is lifted out of it (absolute, bottom = the section's bottom edge, i.e. the top of the band line below),
         tall enough to hold the headroom a lifted card rises into, and click-through: only the CARDS take the pointer. The wrapper clips at that bottom edge, so the tucked part of each card sits "behind" the band.
       • TOUCH MODEL (no hover on a phone): the first tap on a card LIFTS it (straightens, grows, comes to the front = the preview); a tap on the lifted card PLAYS it (the engine's own click handler); a tap anywhere else lowers it.
         While a DECISION is picking cards (SelectionMode.active) a single tap selects, exactly as before.
       • --swu-fan-card-h = clamp(84px, min(26vw, 21vh), 140px): sized off the screen so a portrait phone gets a ~100px card and a landscape phone (short) a ~84px one.
     ⚠ ALL the tuning knobs are the custom properties in the first rule below (on the phone root, not on <html>). -->
<style id="swuPhoneFanCss">
/* 2P phone has ~240px of spare board height (owner 2026-12-24: "make the 2P phone fan cards a little bigger"): ~117px at 390x844 instead of ~101px. The 3P/4P phone (.swu-m3) keeps the smaller size. */
html.swu-hand-fan #swuMobileRoot.swu-m2:not(.swu-m3) { --swu-fan-card-h: clamp(84px, min(30vw, 24vh), 160px); }
html.swu-hand-fan #swuMobileRoot.swu-m2 {
    --swu-fan-card-h:      clamp(84px, min(26vw, 21vh), 140px);
    --swu-fan-tuck:        0.40;   /* fraction of the card's height tucked behind the band below */
    --swu-fan-min-visible: 0.28;
    --swu-fan-rot-max:     8;
    --swu-fan-rot-step:    2.6;
    --swu-fan-gap:         4px;
    --swu-fan-hover-scale: 1.3;    /* the LIFTED card's size: big enough to read, a phone has no hover zoom */
    --swu-fan-spread:      12px;
    --swu-fan-edge-gap:    10px;
    --swu-fan-dur-in:      240ms;
    --swu-fan-dur-out:     200ms;
    --swu-fan-ease-in:     240ms cubic-bezier(0.3, 0.6, 0.25, 1);
    --swu-fan-ease-out:    200ms cubic-bezier(0.3, 0.5, 0.3, 1);
    /* derived — leave alone */
    --swu-fan-card-w:   calc(var(--swu-fan-card-h) * 0.7166);
    --swu-fan-vis:      calc(var(--swu-fan-card-h) * (1 - var(--swu-fan-tuck)));
    --swu-fan-lift:     calc(var(--swu-fan-card-h) * var(--swu-fan-tuck) + var(--swu-fan-edge-gap) + 5px);
    --swu-fan-head:     calc(var(--swu-fan-card-h) * (var(--swu-fan-tuck) + var(--swu-fan-hover-scale) - 1) + var(--swu-fan-edge-gap) + 8px);
    --swu-fan-overhang: calc(var(--swu-fan-card-h) * 0.09);
}
/* the section that holds my slot: as tall as the visible fan, the anchor for the absolute slot, above everything in the footer stack so the lifted card COVERS the band text (never slides behind it) */
html.swu-hand-fan #swuMobileRoot.swu-m2 .swu-m-footer-stack > .swu-m-section.is-mine { position: relative; z-index: 40; overflow: visible; height: var(--swu-fan-vis); min-height: 0; flex: none; }
html.swu-hand-fan #swuMobileRoot.swu-m2 .swu-m-footer-stack > .swu-m-section.is-mine > .swu-m-label { display: none; }
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHandSlot {
    position: absolute; left: 0; right: 0; bottom: 0; top: auto; width: auto; height: calc(var(--swu-fan-vis) + var(--swu-fan-head)) !important; min-height: 0 !important;
    box-sizing: border-box; padding: 0 !important; margin: 0; display: block; overflow: visible; pointer-events: none; background: none; }
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHandWrapper { box-sizing: border-box; width: 100%; max-width: 100%; height: 100%; margin: 0; padding: var(--swu-fan-head) var(--swu-fan-overhang) 0;
    overflow-x: auto; overflow-y: hidden; scrollbar-width: none; pointer-events: none; -webkit-overflow-scrolling: touch; }
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHandWrapper::-webkit-scrollbar { display: none; }
/* fallback only: a hand too long to keep each card >= --swu-fan-min-visible scrolls sideways, and a thin scrollbar comes back so it is discoverable */
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHandWrapper:has(#myHand[data-fan="scroll"]) { scrollbar-width: thin; scrollbar-color: rgba(196,208,220,0.55) transparent; }
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHandWrapper:has(#myHand[data-fan="scroll"])::-webkit-scrollbar { display: block; height: 4px; }
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHandWrapper:has(#myHand[data-fan="scroll"])::-webkit-scrollbar-thumb { background: rgba(196,208,220,0.55); border-radius: 3px; }
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHand { gap: 0 !important; align-items: flex-start !important; justify-content: safe center !important; height: var(--swu-fan-vis) !important; min-height: var(--swu-fan-vis); min-width: 100%; }
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHand > span[id] { pointer-events: auto; transform-origin: 50% 60%; z-index: 1;
    transform: translateY(var(--fy, 0px)) rotate(var(--fr, 0deg));
    transition: transform var(--swu-fan-ease-out), translate var(--swu-fan-ease-out), transform-origin var(--swu-fan-ease-out), filter var(--swu-fan-ease-out), z-index 0s linear var(--swu-fan-dur-out);
    will-change: transform; filter: drop-shadow(-3px 2px 4px rgba(0, 0, 0, 0.5)); -webkit-tap-highlight-color: transparent; }
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHand img { height: var(--swu-fan-card-h) !important; width: var(--swu-fan-card-w) !important; max-width: none !important; border-radius: 7px; object-fit: cover; }
/* lifted (a tap; .swu-fan-lift is set by the script below) / marked by a decision: straighten, grow, come to the front. :hover only where a real pointer exists (a phone's sticky :hover would lift the last-tapped card forever). */
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHandWrapper .selectable-card.swu-fan-lift,
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHandWrapper .selectable-card.selected-inline {
    transform: translateY(calc(-1 * var(--swu-fan-lift))) rotate(0deg) scale(var(--swu-fan-hover-scale)); transform-origin: 50% 100%; z-index: 30; filter: drop-shadow(0 4px 12px rgba(0, 0, 0, 0.7));
    transition: transform var(--swu-fan-ease-in), translate var(--swu-fan-ease-in), transform-origin var(--swu-fan-ease-in), filter var(--swu-fan-ease-in), z-index 0s; }
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHand > span.swu-fan-lift + span                { translate: var(--swu-fan-spread) 0; }
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHand > span.swu-fan-lift + span + span         { translate: calc(var(--swu-fan-spread) / 2) 0; }
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHand > span:has(+ span.swu-fan-lift)           { translate: calc(-1 * var(--swu-fan-spread)) 0; }
html.swu-hand-fan #swuMobileRoot.swu-m2 #myHand > span:has(+ span + span.swu-fan-lift)    { translate: calc(-0.5 * var(--swu-fan-spread)) 0; }
@media (prefers-reduced-motion: reduce) { html.swu-hand-fan #swuMobileRoot.swu-m2 #myHand > span[id] { transition: none; } }
</style>
<script>
(function () {
    // before the first render: ask the generated hand render for the full-card art (NextTurnRender.php's `_hf_my`). Phone board only.
    window.SWU_HAND_FULLCARDS = true;
    document.documentElement.classList.add('swu-hand-fan');
    document.addEventListener('error', function (e) {      // a missing full-art file falls back to the crop of the same card
        var t = e.target; if (!t || t.tagName !== 'IMG' || !t.closest || !t.closest('#myHand')) return;
        if (t.dataset.fanFallback || t.src.indexOf('/WebpImages/') < 0) return;
        t.dataset.fanFallback = '1'; t.src = t.src.replace('/WebpImages/', '/concat/');
    }, true);
    var root = null, lifted = null;     // lifted = { id, src } of the card a tap raised (the engine rewrites #myHand on every redraw, so the class is re-applied by id)
    function num(name, dflt) { var v = parseFloat(getComputedStyle(root).getPropertyValue(name)); return isFinite(v) ? v : dflt; }
    function srcOf(sp) { var im = sp.querySelector('img'); return im ? im.getAttribute('src') : ''; }
    function lower() { lifted = null; var l = document.querySelectorAll('#myHand > span.swu-fan-lift'); for (var i = 0; i < l.length; i++) l[i].classList.remove('swu-fan-lift'); }
    var busy = false;
    function fan() {
        if (busy) return; busy = true;
        try {
            root = root || document.getElementById('swuMobileRoot');
            var wrap = document.getElementById('myHandWrapper'), hand = document.getElementById('myHand'); if (!wrap || !hand || !root) return;
            var cards = Array.prototype.filter.call(hand.children, function (c) { return c.id && c.tagName === 'SPAN'; }); var n = cards.length; if (!n) { lifted = null; return; }
            var cw = cards[0].offsetWidth; if (!(cw > 0)) return;
            var cs = getComputedStyle(wrap), W = wrap.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
            var minVis = num('--swu-fan-min-visible', 0.28), rotMax = num('--swu-fan-rot-max', 8), rotStep = num('--swu-fan-rot-step', 2.6), gap = num('--swu-fan-gap', 4);
            var slotW = cw + 2;
            var step = n > 1 ? Math.min(slotW + gap, (W - 4 - slotW) / (n - 1)) : 0;
            var minStep = Math.max(2, cw * minVis), over = false;
            if (n > 1 && step < minStep) { step = minStep; over = true; }
            var c = (n - 1) / 2, dTh = n > 1 ? Math.min(rotStep, rotMax / c) : 0;
            var R = dTh > 0 ? step / (dTh * Math.PI / 180) : 0, keep = false;
            for (var i = 0; i < n; i++) {
                var th = (i - c) * dTh, y = R > 0 ? R * (1 - Math.cos(th * Math.PI / 180)) : 0, sp = cards[i];
                if (!sp.dataset.fp) { sp.style.transition = 'none'; (window.__swuFresh = window.__swuFresh || []).push(sp); }   /* a NEW card (the engine rewrites #myHand on every redraw) takes its pose with NO transition, else it eases from upright into the fan = a visible jerk */
                sp.style.setProperty('--fr', th.toFixed(2) + 'deg'); sp.style.setProperty('--fy', y.toFixed(1) + 'px');
                sp.style.marginLeft = (i === 0 ? 1 : (step - slotW + 1)) + 'px';
                var on = !!(lifted && sp.id === lifted.id && srcOf(sp) === lifted.src);
                if (on) keep = true;
                sp.classList.toggle('swu-fan-lift', on);
            }
            { var fr = window.__swuFresh; if (fr && fr.length) { void hand.offsetWidth; for (var q = 0; q < fr.length; q++) { fr[q].style.transition = ''; fr[q].dataset.fp = '1'; } window.__swuFresh = []; } }
            if (lifted && !keep) lifted = null;       // the card it was is gone (played / the hand changed): nothing stays raised
            hand.dataset.fan = over ? 'scroll' : 'fit';
        } finally { busy = false; }
    }
    // TOUCH MODEL: capture phase, so the first tap never reaches the card's own onclick (which would play it).
    document.addEventListener('click', function (e) {
        var t = e.target, card = t && t.closest ? t.closest('#myHand > span[id]') : null;
        if (!card) { if (lifted) lower(); return; }
        if (window.SelectionMode && window.SelectionMode.active) { if (lifted) lower(); return; }     // a decision is picking cards: one tap selects, as before
        if (lifted && lifted.id === card.id) { lower(); return; }                                       // the lifted card: let the tap through = play it
        e.preventDefault(); e.stopPropagation();
        lower(); lifted = { id: card.id, src: srcOf(card) }; card.classList.add('swu-fan-lift');
    }, true);
    // iOS WebKit fires NO click for a tap on a non-interactive element (a delegated document click never sees it), so "tap elsewhere lowers" listens to pointerdown too.
    document.addEventListener('pointerdown', function (e) {
        if (!lifted) return;
        var t = e.target; if (t && t.closest && t.closest('#myHand > span[id]')) return;
        lower();
    }, true);
    function watch() {
        var slot = document.getElementById('myHandSlot'); if (!slot) return;
        new MutationObserver(fan).observe(slot, { childList: true, subtree: true });
        if (window.ResizeObserver) new ResizeObserver(fan).observe(slot);
        window.addEventListener('resize', fan); window.addEventListener('orientationchange', fan); fan();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watch); else watch();
    setInterval(fan, 700);
})();
</script>
<?php } ?>

<?php include __DIR__ . '/GameLayoutShared.php'; ?>
