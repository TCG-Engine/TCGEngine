<?php
// GameLayout.php — SWUSim board layout v3: horizontal arena columns (desktop/tablet).
// LEFT = Space Arena, CENTER = Leader/Base/Piles, RIGHT = Ground Arena.
// Zone slot IDs must match BindTo values in GameSchema.txt.
//
// Phones are routed to the vertical-stack layout in GameLayoutMobile.php. Shared
// behaviour lives in GameLayoutShared.php and targets slot IDs, so both reuse it.
require_once __DIR__ . '/GameLayoutDevice.php';
// The multiplayer TABLE (Custom/TableLayout.php) is built on the phone layout's flowing rows — two columns of them, laid side by
// side when the window is wide — exactly as the 1v1 Always Two table's halves are, so desktop routes there too.
if (SWUSimIsMobileRequest() || (function_exists('SWUTableLayoutKind') && SWUTableLayoutKind() !== '')) { include __DIR__ . '/GameLayoutMobile.php'; return; }
?>
<style>
    :root {
        /* ── Palette ── */
        --swu-bg:           #0b0f14;
        --swu-surface:      rgba(255,255,255,0.04);
        --swu-border:       rgba(255,255,255,0.10);
        --swu-border-hi:    rgba(255,255,255,0.22);
        --swu-gold:         var(--accent-gold, #c8971e);   /* theme-driven (design-system token) */
        --swu-gold-soft:    rgba(200,151,30,0.22);
        --swu-font-ui:      "Aptos","Segoe UI Variable","Trebuchet MS",sans-serif;
        --swu-font-label:   "Bahnschrift","Aptos Display","Franklin Gothic Medium",sans-serif;

        /* ── Layout ── */
        --swu-sidebar-w:    clamp(160px, 14vw, 200px);
        --swu-board-w:      calc(100vw - var(--swu-sidebar-w));
        /* ⚠ WHERE THE BOARD'S BACKDROP STOPS — the sidebar's edge MINUS its chamfer, not the edge.
           The sidebar is a HUD panel floating OVER the table, and a chamfer REMOVES a corner, so
           whatever the cut exposes is simply what is behind the panel. When every backdrop layer
           stopped dead at var(--swu-sidebar-w) there was nothing behind the 14px cut but the page
           canvas (--swu-bg, #0b0f14) — which is invisible where the board art is dark and reads as a
           BLACK WEDGE wherever it is light (owner, 2026-09-22: "this chamfer is revealing a black
           box behind it"). Letting the table run under the cut is the honest scene and the only
           version that stays right whatever the art underneath happens to be; painting the cut in a
           fixed colour cannot track its backdrop and is the trap this corner has fallen into before.
           ⚠ max(0px, …), because the <800px breakpoint sets --swu-sidebar-w: 0 and a bare calc()
           would land on right:-14px — a fixed layer hanging past the viewport.
           ⚠ ONLY the three ART layers use this (.swu-board-bg / .swu-starfield / .swu-vignette).
           The flat .theirStuffWrapper / .myStuffWrapper slabs stay held to the sidebar edge: they
           are featureless grey, and it was THEIR overhang that made the cut read as uncut before.
           .swu-board-bg is opaque (it paints --swu-bg under the art) and sits above them, so the
           strip is fully covered. */
        --swu-board-bleed-r: max(0px, calc(var(--swu-sidebar-w) - var(--pa-cut, 14px)));

        /* Leader + base column width. Leader/base art FILLS this column
           (width:100% of the center col, via the object-fit rework), so this var
           IS their on-screen card size. The engine renders a LANDSCAPE card at
           width = cardSize * 1.35 (see UILibraries Card(): rotate/landscape branch),
           which is exactly a unit card's height — i.e. naturally proportional. So we
           match that constant: card width = cardSize * 1.35 (+18px for the col's
           padding/border). --swu-cardsize is window.cardSize, set by GameLayoutShared
           JS; the 80px fallback only applies for the first paint before the JS runs.
           The <=1100px / <=800px media queries below can still override.
           ── raw vs capped ──
           Every block below sets the RAW lane width; --swu-center-w is the raw width after the
           short-board height cap (see the min-height:681px block at the end of this stylesheet).
           Consume --swu-center-w everywhere; write --swu-center-w-raw. */
        --swu-center-w-raw: calc(var(--swu-cardsize, 80px) * 1.35 + 18px);
        --swu-center-w:     var(--swu-center-w-raw);
        /* min() not a breakpoint: whether the board is height-constrained depends on BOTH
           axes (at 1920 wide it is height-bound below ~972px tall), so no fixed max-height
           value can cover it — a 1280x600 window slipped through one and overlapped by 13px.
           118px is the historical fixed value and 1.475 the measured ratio (118px at cardSize
           80), so this is exactly "never larger than today, shrink when the cards shrink".
           CalculateCardSize() in NextTurn.php makes --swu-cardsize height-aware. */
        /* ⚠ The min() alone FROZE the band at 118px for every cardSize above 80, while the cards
           kept growing with the viewport — so on any large desktop board the hand overflowed its
           own band (measured: 6.4px past the viewport bottom at 2030x1275, cardSize 126.9, card
           box 130.9 in a 118px band). A hand card's box is cardSize + ~4px of image border, so the
           band has to be at least ~1.04 * cardSize; 1.10 leaves a little breathing room.
           max() rather than replacing the min(): below cardSize ~107 the old expression is still
           the larger value, so every small/medium board keeps EXACTLY today's band (cardSize 80 ->
           118px, 50 -> 73.75px) and only the sizes the cap was starving change. */
        --swu-hand-h:       max(min(118px, calc(var(--swu-cardsize, 80px) * 1.475)),
                                calc(var(--swu-cardsize, 80px) * 1.10));
        /* Clearance between the hand and the viewport's bottom edge, so the hand never sits flush
           on it (user request 2026-09-02). Card-size-scaled so it stays visually proportionate from
           a 36px phone card to a 4K board, with a 10px floor so small boards still get a real gap.
           --swu-hand-band-h is what BOTTOM-anchored elements clear; --swu-hand-h remains the band's
           own height and is what the TOP hand (which is not affected) and both hand panels use. */
        --swu-hand-bottom-gap: max(10px, calc(var(--swu-cardsize, 80px) * 0.08));
        --swu-hand-band-h:     calc(var(--swu-hand-h) + var(--swu-hand-bottom-gap));
        /* Hover "pop" for a card in MY hand, and the headroom reserved above the band for it.
           The card RISES IN PLACE — a pure translate, deliberately NO scale. The engine default
           (.selectable-card:hover = translateY(-4px) scale(1.04)) zooms the card as it lifts, which
           in the hand reads as the card growing rather than coming forward, and it visibly overlaps
           the neighbours on both sides. The hand is a single row against empty playmat, so a plain
           vertical move is both cleaner and stronger as a "this one is under the cursor" signal.
           Dropping the scale also makes the geometry card-size INDEPENDENT: the top edge rises by
           exactly --swu-hand-hover-rise at every card size, instead of rise + cardHeight*(scale-1)/2.
           ⚠ These two are still a PAIR: raise the rise and you MUST raise the headroom, or the top
           clips again — the exact bug this replaced. --swu-arena-margin (24px) is the ceiling, past
           which the panel would reach into the arena, so 22px is nearly the whole budget.
           ⚠ SIZE THE HEADROOM AGAINST FIREFOX, NOT CHROMIUM. Measured across cardsize 36-80, both
           engines rest identically (card top exactly --swu-hand-lift below the clip edge), but with
           a SCALED hover Firefox landed the card ~4px higher than Chromium — enough that an earlier
           18px/scale(1.06) pairing measured clean in Chromium at every size while Firefox already
           clipped at cardsize 36 and 50. A Chromium-only check would have shipped the original bug
           straight back to small boards. The scale is gone now, but keep the margin. */
        --swu-hand-hover-rise: 12px;
        --swu-hand-lift:       22px;
        /* EXACTLY the pile card's own box, so the empty-slot frame sits where the card sits.
           ⚠ This was `min(88px, calc(var(--swu-cardsize, 80px) * 1.1))` — "never wider than the
           historical 88px, but proportional once the cards shrink below the 80px reference". That
           cap silently inverted the relationship at the CURRENT card size: --swu-cardsize is 100px,
           so the frame froze at 88 (90 outer) while the pile card renders at 100 (102 outer) — the
           art overflowed its own frame by 9px top / 6px left. Invisible for as long as BOTH piles
           held a card, because `.swu-pile:has(img)` blanks the frame whenever one is present; the
           moment a pile was empty, its visible frame sat lower and smaller than the card next to it.
           Content width == --swu-cardsize means frame outer (100 + 2 border) == card outer (100 + 2
           border), so an empty pile and an occupied pile occupy the SAME rect at every card size.
           This also removes the ~4px the deck's and discard's art sat apart, since the pin formula
           below and the flex centring now both resolve to the same -1px. */
        /* The pile card is SMALLER than a hand card (owner 2026-12-17; the mock draws a 64px pile against an 80px card = 0.8x),
           so the trio reads as a quiet reference strip rather than three more hand cards. The frame AND the art follow this
           one value: the Core renderer writes the pile <img> inline at width/height = --swu-cardsize, so the art is forced down
           to --swu-pile-w by the `.swu-pile img` rule below. Floor so a tiny board's badge still fits on the card. */
        --swu-pile-w:       clamp(52px, calc(var(--swu-cardsize, 80px) * 0.7), 64px);   /* the mock's 64px, never larger (owner 2026-12-18: smaller still) */
        /* SQUARE, deliberately equal to --swu-pile-w. The deck/discard piles render from the
           `concat` folder, and Card() sizes a concat image `width = height = maxHeight` (see the
           folder branch in Core/UILibraries) — the crops are literally 450x450. So a pile card is
           a SQUARE cardSize box, not the 5:7 portrait a card is elsewhere on the board. */
        --swu-pile-h:       var(--swu-pile-w);
        /* Ratio of the current card size to the 80px reference the engine's counter sizes
           (Schemas/SWUSim/GameSchema.txt "Size=") were chosen against. Never above 1, so
           normal boards are untouched. --swu-cardsize-n is set by GameLayoutShared JS. */
        /* Cap raised 1 -> 1.33 (user request 2026-09-02): the counters are sized in the schema
           against an 80px reference card, so capping the ratio at 1 froze every badge at its
           reference size while the cards kept growing — on a 2030x1275 board the cards rendered at
           130.9px and the badges were still 26px. 1.33 matches the 33% card increase exactly, so
           badges and cards grow together and the board keeps its proportions. Still a cap, not a
           free ratio: unbounded, a 4K board would blow the counters up to ~2.7x and they would
           swamp the art. Boards at or below the 80px reference are untouched (ratio <= 1). */
        --swu-counter-scale: min(1.80, calc(var(--swu-cardsize-n, 80) / 80));
        /* Width the deck+discard+purged pile rows occupy on the right (3 piles + 2 gaps +
           breathing room). Hand panels stop before this so they never bleed
           under the piles. */
        /* Gap between the deck and discard piles. The deck is a Stacked zone whose offset layers deliberately
           spill past its box — up to 8 layers x 2px + the 1px card border each side = 18px for a big deck — so a
           gap smaller than that put the deck's layers ON the discard (player report 2026-09-21: a 74-card
           Twin Suns deck spilled 17px into a 6px gap). */
        --swu-pile-gap:     18px;
        --swu-pile-zone-w:  calc(var(--swu-pile-w) * 3 + var(--swu-pile-gap) * 2 + 14px);

        /* ── Game-log palette — ONE var per log type (single source of truth). ──
           Tune a type's color here; every .swu-log-<TYPE> rule below reads its var.
           Types pointing at --swu-log-default are currently un-tinted (no visual
           change) but are wired so they can be given a color later in one place. */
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
        /* The loudest line in the log, and the only one that is deliberately RED (owner, 2026-09-26):
           a real elimination puts the whole game on a timer (CR 12.7.1 — it ends at the end of this
           phase, highest base HP wins) and players were missing that entirely. Shares the overwhelm
           red rather than inventing a second one. */
        --swu-log-eliminated: #e05050;
        /* Its counterpart: a seat that was KICKED or CONCEDED. Deliberately the plain default — an
           administrative exit creates no end-game urgency, and reddening it would spend the one
           alarm colour on the case that does not mean the game is ending (owner, 2026-09-26). */
        --swu-log-removed:    var(--swu-log-default);
        /* A line an UNDO erased — kept in the log, struck through and dimmed (gamelog-updates #3). Dimmed
           with opacity, not color, so card-name links inside the line fade with it. */
        --swu-log-undone-opacity: 0.45;
        /* Chat is not a game event — it needs to read as a different KIND of line in the merged
           stream, not just another tint. Slightly brighter body + a seat-tinted name. */
        --swu-log-chat:       rgba(255,255,255,0.92);
        --swu-chat-p1:        #6fb8ff;
        --swu-chat-p2:        #ff9b6f;
        --swu-chat-p3:        #7fd88f;
        --swu-chat-p4:        #d79bff;

        /* Left bar eliminated — initiative + resources now live in the hand band
           (bottom-left / top-left), so the arenas reclaim the full left edge.
           --swu-res-badge-w kept at 0 so the arena/center offset calcs still work. */
        --swu-res-badge-w:  0px;
        /* Hand-band control slots, left of the hand: initiative hex, then resources.
           --swu-hud-pad pushes the whole cluster in from the left edge; --swu-res-w
           is a nominal reserve for the hand-width calc (the badge itself is now
           content-sized, not fixed). */
        --swu-hud-pad:      40px;
        --swu-init-w:       80px;
        --swu-res-w:        80px;
        /* Extra right-margin for the play cluster (resources / hand / deck / discard).
           Pulls that whole cluster LEFT off the mat's rounded right corner so the piles
           land on the flat mat, and tightens the gap between it and the far-left
           initiative token (which stays pinned to its corner). Tune to taste. */
        --swu-play-margin-r: 90px;

        /* Hand panel width (right-anchored). Factored out so the control band can
           span exactly up to the hand's left edge and balance its outer gaps. */
        --swu-hand-w: calc((100vw - var(--swu-sidebar-w) - var(--swu-play-margin-r) - var(--swu-init-w) - var(--swu-res-w) - var(--swu-pile-zone-w)) * 0.9);

        /* Arena column width: (board - res-badge - center - 2×gap) / 2 */
        --swu-col-w: calc((var(--swu-board-w) - var(--swu-res-badge-w) - var(--swu-center-w) - 20px) / 2);

        /* Column left edges (all offset by res-badge-w) */
        --swu-space-left:   var(--swu-res-badge-w);
        --swu-center-left:  calc(var(--swu-res-badge-w) + var(--swu-col-w) + 8px);
        --swu-ground-left:  calc(var(--swu-res-badge-w) + var(--swu-col-w) + var(--swu-center-w) + 16px);

        /* Midline vertical offset */
        /* TOP-BAR HUD (owner 2026-12-18, permanent 2026-12-19): --swu-hud-top is the height of the top HUD bar that the 2P board makes room for. It is 0px unless
           the tray is floating (html.swu-tray-mode, i.e. NOT docked: see #swuHudBarCss); docked = today's log/chat column and 0, so every value below is exactly what it was. The board's centre line moves down by half the bar so both
           halves shrink equally. --swu-midline measures from the TOP edge; --swu-midline-b is the same line measured from the BOTTOM edge (the two were both 50%
           when they were symmetric, so bottom-anchored rules must use -b now). */
        --swu-hud-top: 0px;
        --swu-midline: calc(50% + var(--swu-hud-top) / 2);
        --swu-midline-b: calc(50% - var(--swu-hud-top) / 2);

        /* Breathing room around each arena box (space / ground) — insets the frame
           + its card columns off the screen edges, center column, and hand bands,
           mirroring the mobile arena margins. Midline stays internal to the box. */
        --swu-arena-margin: 24px;

        /* Playmat / board-art corner rounding (makes the mat read as a physical mat) */
        --swu-playmat-radius: 64px;
        /* Vertical gap between the two per-side mats at the midline (desktop) — each
           pulls back half this, so the mats separate by the full amount. */
        --swu-playmat-gap: 18px;
        /* Outer vertical margin of the desktop playmats — my mat's BOTTOM edge and
           their mat's TOP edge (the hand-band-facing edges). 8px tighter than the
           shared arena margin. */
        --swu-playmat-margin-y: calc(var(--swu-arena-margin) - 16px);
        /* Mat edge — a hairline so the rounded corners read even where the art is
           dark (e.g. the top space-arena half against the dark background). */
        --swu-playmat-edge: 1px solid rgba(255,255,255,0.16);
        /* ── Board depth ──────────────────────────────────────────────────────────
           Two knobs that together make the cosmetic art read as a lit stage rather than a flat
           wallpaper. Both are pure overlay — no game element moves, and both layers are
           pointer-events:none, so nothing becomes harder to click.
           --swu-arena-scrim: how far the arena boxes are knocked back. It sits ABOVE the playmats
             and BELOW the cards (see .swu-arena-bg, z-index 29 vs .swu-arena-col 30), so it darkens
             the surface the cards sit on WITHOUT dimming the cards themselves — which is what makes
             the art pop instead of competing with the board.
           --swu-vignette-strength: depth of the whole-board EDGE vignette (see .swu-vignette).
           --swu-vignette-bottom: depth of the extra darkening along the bottom of the board, which
             exists to give the HAND a dark ground to read against. Independent of -strength on
             purpose: the edges and the hand floor want different amounts. */
        --swu-arena-scrim:       0.33;
        --swu-vignette-strength: 0.50;
        --swu-vignette-bottom:   1.55;
    }

    /* ── Global ─────────────────────────────────────────────────────────────── */
    body, #gameContainer { background: var(--swu-bg) !important; }
    #myStuff { border: 0 !important; }

    /* ── Board background ────────────────────────────────────────────────────────
       The framework's opaque .myStuff/.theirStuff/.stuff containers paint over
       <body>, so a body background can't show. Render the board art as its own
       fixed layer that sits ABOVE those containers (like .swu-starfield does) but
       below the starfield, arenas, and all game content. */
    .swu-board-bg {
        position: fixed; top: 0; bottom: 0; left: 0; right: var(--swu-board-bleed-r);
        z-index: 9; pointer-events: none;
        background:
            linear-gradient(to right,
                rgba(0,0,0,0.05) var(--swu-center-left),
                rgba(0,0,0,0.35) calc(var(--swu-center-left) + var(--swu-center-w))),
            var(--swu-bg) var(--swu-cos-board, url('<?= SWUBoardBackground(false) ?>')) center center / cover no-repeat;
    }

    /* ── Cosmetic playmats (per side; above board-bg=9, below zones) ──────────── */
    .swu-playmat {
        position: fixed; z-index: 10;
        /* Inset by the arena margin so each mat floats with the same breathing room as
           the arena boxes (desktop only — mobile paints an overfilled bg on its cols). */
        left:  var(--swu-arena-margin);
        right: calc(var(--swu-sidebar-w) + var(--swu-arena-margin));
        background-size: cover; background-position: center top; background-repeat: no-repeat;   /* playmats anchor to the top */
        pointer-events: none;
    }
    .swu-playmat-top { top: calc(var(--swu-playmat-margin-y) + var(--swu-hud-top)); bottom: calc(var(--swu-midline-b) + var(--swu-playmat-gap) / 2); }
    .swu-playmat-bot { top: calc(var(--swu-midline) + var(--swu-playmat-gap) / 2); bottom: var(--swu-playmat-margin-y); }
    /* Each side is its own physical mat — round all four corners + full edge. */
    .swu-playmat-top, .swu-playmat-bot {
        border-radius: var(--swu-playmat-radius);
        border: var(--swu-playmat-edge);
    }

    /* ── Board vignette ──────────────────────────────────────────────────────────
       Darkens the board toward its edges so the eye is pulled to the middle and the cosmetic
       art/playmats gain depth instead of reading flat to the frame.
       ⚠ Sits at z-index 11 — ABOVE .swu-board-bg (9) and the playmats/starfield (10), BELOW the
       arenas (29/30) and every HUD layer. That placement is the whole point: the vignette shades
       the BACKGROUNDS, never the cards, counters or buttons, so it adds depth without costing any
       legibility. Raising it above 29 would dim the game itself.
       Spans the board only (stops at the sidebar), matching .swu-board-bg's own right edge.
       TWO layers, and the order matters — in a `background` list the FIRST layer paints on TOP:
         1. a bottom band that deepens toward the floor of the screen, so the HAND reads against a
            dark ground instead of against playmat art. The hand panel is z-index 36, far above this,
            so the band darkens only what is BEHIND the cards.
         2. the edge vignette itself.
       ⚠ The band is measured in --swu-hand-h, not in % of viewport. The point is to frame the HAND,
       and the hand band is a fixed px height — at 1080p it is ~11% of the screen (so this matches
       "the bottom 10%"), but on a short board 10% would stop well above the cards and on a very tall
       one it would wash up into the arena. Tying it to the thing it is framing keeps it correct at
       every board size. It fades out by ~1.9x the hand height, which lands just under the arena.
       Strength is now folded into the stops via calc() rather than a single element `opacity`,
       because the two layers need independent knobs. calc() inside an rgba() alpha is safe here —
       measured identical in Chromium and Firefox to within 0.001, same as .swu-arena-bg's scrim. */
    .swu-vignette {
        position: fixed; top: 0; bottom: 0; left: 0; right: var(--swu-board-bleed-r);
        z-index: 11; pointer-events: none;
        background:
            linear-gradient(to top,
                rgba(0,0,0,calc(var(--swu-vignette-bottom, 0.72) * 1.00)) 0,
                rgba(0,0,0,calc(var(--swu-vignette-bottom, 0.72) * 0.72)) calc(var(--swu-hand-h) * 0.45),
                rgba(0,0,0,calc(var(--swu-vignette-bottom, 0.72) * 0.38)) var(--swu-hand-h),
                rgba(0,0,0,calc(var(--swu-vignette-bottom, 0.72) * 0.14)) calc(var(--swu-hand-h) * 1.4),
                rgba(0,0,0,0) calc(var(--swu-hand-h) * 1.9)),
            radial-gradient(ellipse 80% 76% at 50% 50%,
                rgba(0,0,0,0) 40%,
                rgba(0,0,0,calc(var(--swu-vignette-strength, 0.55) * 0.28)) 68%,
                rgba(0,0,0,calc(var(--swu-vignette-strength, 0.55) * 0.62)) 86%,
                rgba(0,0,0,calc(var(--swu-vignette-strength, 0.55) * 0.92)) 100%);
    }

    /* ── Starfield ───────────────────────────────────────────────────────────── */
    /* ⚠ inset: 0 <BLEED> 0 0 — NOT inset: 0. This layer was the odd one out: .swu-board-bg (z 9) and
       .swu-vignette (z 11) were both held off the sidebar, and the vignette's own comment says so,
       but the starfield spanned the FULL viewport — found 2026-09-22 by a DOM probe on the owner's
       board, overhanging the panel edge by 172px at their viewport. It must travel with the other
       two art layers, which now stop at --swu-board-bleed-r (the sidebar edge minus the chamfer, so
       the cut shows the table rather than the page canvas — see that token). A layer that keeps
       `inset: 0` paints under the WHOLE panel instead, which the glass then blurs into a band. */
    .swu-starfield {
        position: fixed; inset: 0 var(--swu-board-bleed-r) 0 0; pointer-events: none; z-index: 10;
        background:
            radial-gradient(ellipse at 20% 30%, rgba(var(--accent-rgb),0.10) 0%, transparent 50%),
            radial-gradient(ellipse at 80% 70%, rgba(200,151,30,0.06) 0%, transparent 50%);
    }

    /* ── Column separators ───────────────────────────────────────────────────── */
    /* HIDDEN (user feedback 2026-08-14). The board is space | leader-base | ground, so BOTH
       separators sit between the centre column and an arena — hiding the pair is what "remove
       the vertical line between leader/base and the arena" means. The arena background panels
       already imply the columns. Revert = delete this one display line. */
    .swu-col-sep { display: none; }
    .swu-col-sep {
        position: fixed; top: 0; bottom: 0; width: 1px; z-index: 14; pointer-events: none;
        background: linear-gradient(180deg,
            transparent 0%,
            var(--swu-border) 15%,
            rgba(255,255,255,0.14) 50%,
            var(--swu-border) 85%,
            transparent 100%);
    }

    /* ── Midline ─────────────────────────────────────────────────────────────── */
    /* HIDDEN (user feedback). Purely decorative — it is position:fixed + pointer-events:none, and
       the --swu-midline VARIABLE (which positions the arena columns, home strips and pass button)
       is untouched, so nothing moves. The two halves are still read from the arena frames and the
       card orientation. Revert = delete this one display line. */
    /* Gameboard redesign (owner 2026-12-18): BACK ON as a faint grey divider, so the split reads when playmats are hidden. z 15 — under the arenas (29), the
       centre column (31) and the turn pointer, so it sits behind them. */
    .swu-midline-bar {
        position: fixed; left: 0; right: var(--swu-sidebar-w);
        top: calc(var(--swu-midline) - 2px); height: 4px;   /* owner 2026-12-18: 4px */
        pointer-events: none; z-index: 15;
        background: linear-gradient(90deg,
            transparent,
            rgba(170,178,190,0.16) 8%,
            rgba(170,178,190,0.24) 50%,
            rgba(170,178,190,0.16) 92%,
            transparent);
    }

    /* ── Arena labels ────────────────────────────────────────────────────────── */
    .swu-arena-label {
        position: fixed; z-index: 16; pointer-events: none;
        font: 700 9px/1 var(--swu-font-label);
        letter-spacing: 0.30em; text-transform: uppercase; white-space: nowrap;
    }

    /* ── Phase track / midbar ────────────────────────────────────────────────── */
    .swu-midbar {
        position: fixed; z-index: 20; pointer-events: none;
        left: 50%; transform: translateX(calc(-50% - var(--swu-sidebar-w)/2));
        display: flex; align-items: center; gap: 18px;
        color: rgba(255,255,255,0.50);
        font: 700 10px/1 var(--swu-font-label);
        letter-spacing: 0.18em; text-transform: uppercase; white-space: nowrap;
    }
    .swu-phase-step { position: relative; padding: 0 2px; opacity: 0.7;
        transition: color 140ms, opacity 140ms, text-shadow 140ms; }
    .swu-phase-step::before {
        content: ""; position: absolute; left: -10px; top: 50%;
        transform: translateY(-50%); width: 3px; height: 3px;
        border-radius: 50%; background: rgba(255,255,255,0.28); }
    .swu-phase-step:first-child::before { display: none; }
    .swu-phase-step.is-active {
        color: rgba(255,220,120,0.98); opacity: 1;
        text-shadow: 0 0 14px rgba(200,151,30,0.7); }

    /* ── Initiative hex button (hand band, far-left slot) ─────────────────────────
       Leftmost slot of the hand band, left of the resources. Sits on whichever side
       currently controls the initiative — my band (bottom) or their band (top) —
       and moves to the claimer's side once taken (CR 2.2.2 / 4.7).
       updateInitiative() drives the side class, label, and state classes. */
    /* ── Hand-band control cluster — narrow per-side strip pinned to the left edge
       of each hand band. Holds the initiative hex (left) and the resource badge
       (right), spread apart with space-between; the hand itself is unaffected. The
       single init hex is reparented into the controlling band by updateInitiative(). */
    .swu-control-band {
        position: fixed; z-index: 38;
        /* Span the whole free zone — left edge to the hand's left edge — with equal
           --swu-hud-pad on both sides, so the gap (edge → init) matches (res → hand). */
        left: 0; right: calc(var(--swu-sidebar-w) + var(--swu-play-margin-r) + var(--swu-pile-zone-w) + var(--swu-hand-w));
        height: var(--swu-hand-h);
        padding: 0 var(--swu-hud-pad);
        display: flex; align-items: center; justify-content: space-between;
        pointer-events: none;                 /* children opt back in */
    }
    .swu-control-band.is-bottom { bottom: 0; top: auto; }
    .swu-control-band.is-top    { top: var(--swu-hud-top); bottom: auto; }

    .swu-init-control {
        position: relative; z-index: 38;
        width: var(--swu-init-w); height: 100%;
        display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px;
        pointer-events: none;                 /* the hex itself opts back in */
    }

    /* Octagonal HUD initiative token. A cyan rim (.swu-init-hex bg) wraps the inner
       fill (#swuInitHexText): UNCLAIMED = faded blue horizontal lines; CLAIMED = solid
       cyan; TAKEABLE (your turn) = brighter rim + cyan glow, clickable. The single
       word "Initiative" is the only label; the fill conveys the state. */
    .swu-init-hex {
        position: relative;
        width: 72px; height: 62px;
        box-sizing: border-box; padding: 2px;          /* rim thickness */
        clip-path: polygon(15px 0, calc(100% - 15px) 0, 100% 15px, 100% calc(100% - 15px), calc(100% - 15px) 100%, 15px 100%, 0 calc(100% - 15px), 0 15px);
        background: rgba(120,200,255,0.50);            /* cyan rim */
        filter: drop-shadow(0 1px 4px rgba(0,0,0,0.55));
        pointer-events: auto; cursor: help;            /* status badge: hover shows the tooltip, no click action */
        transition: background 180ms, filter 180ms, transform 120ms;
    }
    #swuInitHexText {
        position: relative; overflow: hidden;
        display: flex; align-items: center; justify-content: center;
        width: 100%; height: 100%;
        box-sizing: border-box; padding: 0 2px; text-align: center;
        clip-path: polygon(15px 0, calc(100% - 15px) 0, 100% 15px, 100% calc(100% - 15px), calc(100% - 15px) 100%, 15px 100%, 0 calc(100% - 15px), 0 15px);
        /* Unclaimed look: faded blue glowing horizontal rays over a dark base */
        background:
            repeating-linear-gradient(0deg, transparent 0 0.3px, rgba(150,215,255,0.50) 1px, transparent 1.7px 3.5px),
            rgba(14,27,42,0.92);
    }
    /* Cyan claimed fill — rises bottom→top whenever .is-claimed toggles on (keep), and
       on the new side after a take. clip-path on #swuInitHexText keeps it octagonal. */
    .swu-init-fill {
        position: absolute; inset: 0; z-index: 0; pointer-events: none;
        transform: scaleY(0); transform-origin: bottom;
        background: linear-gradient(160deg, rgba(120,215,255,0.96), rgba(70,180,240,0.96));
        transition: transform 430ms cubic-bezier(0.32,0,0.2,1);
    }
    .swu-init-control.is-claimed .swu-init-fill { transform: scaleY(1); }
    .swu-init-word {
        position: relative; z-index: 1;
        color: rgba(185,222,255,0.85);
        font: 700 10px/1 var(--swu-font-label);
        letter-spacing: 0; text-transform: uppercase; white-space: nowrap;
        text-shadow: 0 1px 2px rgba(0,0,0,0.45);
        transition: color 360ms, text-shadow 360ms;
    }
    .swu-init-control.is-claimed .swu-init-word { color: rgba(8,22,38,0.95); text-shadow: none; }
    /* Takeable (your turn, MAIN, still unclaimed) — brighter cyan rim + glow as a STATUS
       hint that the Take/Keep button is live; the token itself is no longer the action. */
    .swu-init-control.is-takeable .swu-init-hex {
        background: rgba(150,215,255,0.92);
        filter: drop-shadow(0 0 9px rgba(120,200,255,0.70));
    }
    .swu-init-control.is-takeable .swu-init-word { color: rgba(225,242,255,0.95); }
    /* Claimed — brighter cyan rim (the fill above carries the body) */
    .swu-init-control.is-claimed .swu-init-hex {
        background: rgba(150,215,255,0.95);
        filter: drop-shadow(0 0 8px rgba(120,200,255,0.55));
    }
    /* Take = initiative switched sides: fade out (old side) → fade in (new side) */
    .swu-init-control.is-leaving  { animation: swuInitLeave 200ms ease forwards; }
    .swu-init-control.is-entering { animation: swuInitEnter 340ms ease; }
    @keyframes swuInitLeave  { to   { opacity: 0; } }
    @keyframes swuInitEnter  { from { opacity: 0; } }

    /* ── Pass button — my side only, at the bottom of the center control cluster,
          just above my hand. Carries the "Space" helper. ───────────────────────── */
    .swu-init-pass {
        position: fixed; z-index: 38;
        left: var(--swu-center-left); width: var(--swu-center-w);
        /* Sit just above the hand. The Take/Keep button stacked on Pass made the cluster
           taller, so anchored higher (was +48px) its top butted into the leader/base column
           — which reaches down near the hand on wide/4K screens. Drop it toward the hand so
           the top clears the leader; --swu-pass-gap is the clearance above the hand. */
        bottom: calc(var(--swu-hand-band-h) + var(--swu-pass-gap, 10px));
        display: flex; flex-direction: column; align-items: center; gap: 4px;
        pointer-events: none;                  /* the button opts back in */
        transition: opacity 150ms;
    }
    /* Flat HUD panel — chamfered corners, thin cyan edge, flat fill (sci-fi interface).
       The cyan body shows as a thin rim; ::before is the flat fill inset inside it;
       the label sits in a <span> above the fill. drop-shadow gives the crisp edge glow. */
    .swu-init-pass-btn {
        position: relative; pointer-events: auto; cursor: pointer;
        /* Both buttons (Take/Keep + Pass) share this class, so one width makes them equal.
           Width + font scale with the center column (--swu-center-w grows with the board),
           so they stay proportional to the cards at any resolution — a fixed px looked tiny
           on wide/4K screens. --swu-init-btn-scale is the 80%-of-column knob.
           Sized off the RAW lane width, not the height-capped one: on a short board the lane
           narrows to clear this very cluster, and following it down would squeeze "KEEP
           INITIATIVE" until it wrapped to two lines — making the cluster TALLER, which shrinks
           the lane again. nowrap is the belt to that braces. The cluster is position:fixed and
           may overhang the lane into the arena gutters (it is centred on the lane). */
        box-sizing: border-box; white-space: nowrap;
        width: calc(var(--swu-center-w-raw) * var(--swu-init-btn-scale, 0.8));
        padding: 0.62em 0.9em; border: 0; background: var(--accent);   /* rim */
        color: var(--btn-text, var(--text));
        font: 700 10px/1 var(--swu-font-label); font-size: clamp(9px, 0.5vw, 15px);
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
    .swu-init-pass-btn:hover { color: #fff; filter: drop-shadow(0 0 9px var(--btn-glow-color, var(--glow))); }
    /* Hover/active: tint the themed fill with the accent (cyan under hud, gold under petranaki-hud)
       instead of the old hardcoded navy. */
    .swu-init-pass-btn:hover::before  { background: linear-gradient(rgba(var(--accent-rgb),0.40), rgba(var(--accent-rgb),0.40)), var(--btn-fill); }
    .swu-init-pass-btn:active { transform: translateY(0.5px); }
    .swu-init-pass-btn:active::before { background: linear-gradient(rgba(var(--accent-rgb),0.60), rgba(var(--accent-rgb),0.60)), var(--btn-fill); }

    /* Homepage steel buttons (owner 2026-12-18): 1px steel rim gradient, flat steel plane, TL / BR chamfer, no glow; Pass is steel too (owner 2026-12-18); ~30% narrower. */
    .swu-init-pass .swu-init-pass-btn {
        padding: 1.1em 0.2em;   /* width comes from --swu-band-btn-w via the band cluster (a width here is overridden) */
        background: linear-gradient(180deg, rgba(196,214,238,0.62), rgba(120,142,172,0.24) 76%); color: #e8edf3; text-shadow: none; filter: none;
        letter-spacing: 0.03em;
        clip-path: polygon(8px 0, 100% 0, 100% calc(100% - 8px), calc(100% - 8px) 100%, 0 100%, 0 8px);
    }
    .swu-init-pass .swu-init-pass-btn::before { inset: 1px; background: linear-gradient(180deg, #2c343f, #1e252d);
        clip-path: polygon(7.4px 0, 100% 0, 100% calc(100% - 7.4px), calc(100% - 7.4px) 100%, 0 100%, 0 7.4px); }
    .swu-init-pass .swu-init-pass-btn:hover { filter: none; color: #fff; translate: 0 -1px; }
    .swu-init-pass .swu-init-pass-btn:hover::before { background: linear-gradient(180deg, #38414d, #262e37); }
    .swu-init-pass .swu-init-pass-btn:active { translate: 0 0; }
    .swu-init-pass .swu-init-pass-btn:active::before { background: linear-gradient(180deg, #1e252d, #2c343f); }
    /* Dimmed + inert when it isn't your turn to act */
    .swu-init-pass.is-idle .swu-init-pass-btn { opacity: 0.35; pointer-events: none; cursor: default; }
    /* Hotseat: Switch Player must stay usable even while the pass controls are idle (setup /
       waiting for the other player) — that's exactly when you hand the device to the other seat. */
    .swu-init-pass.is-idle #swuSwitchPlayerBtn { opacity: 1; pointer-events: auto; cursor: pointer; }

    /* Take/Keep Initiative — same chamfered cyan HUD as Pass (inherits .swu-init-pass-btn);
       only difference is it's hidden until updateInitiative() shows it (canTake). */
    .swu-take-init[hidden] { display: none; }
    /* Initiative already claimed this round — greyed & inert ("Initiative Claimed") instead of hidden. */
    .swu-init-pass-btn.swu-take-init.is-taken {
        background: rgba(255,255,255,0.14); color: rgba(255,255,255,0.42);
        text-shadow: none; filter: none; cursor: default; pointer-events: none;
    }
    .swu-init-pass-btn.swu-take-init.is-taken::before { background: rgba(20,24,30,0.92); }

    /* The on-board <kbd> hint chips (and the midline hint strip) were removed: the shortcuts are
       listed in the gear menu's Hotkeys section instead (GameLayoutShared). The keys themselves are
       unchanged — only the always-on board furniture is gone. Each control keeps its key in its
       `title`, so hovering still tells you. */

    /* ── Base zone slot (generic) ────────────────────────────────────────────── */
    .swu-zone {
        position: fixed; z-index: 30; pointer-events: auto;
    }

    /* ── Arena shared frames ─────────────────────────────────────────────────── */
    /* One frame per arena, spanning both halves (their + mine). The arena-col
       children are position:fixed so they ignore this wrapper for layout; it only
       draws the HUD frame around both halves, letting the page background show through. */
    .swu-arena-bg {
        position: fixed; z-index: 29; pointer-events: none;
        width: calc(var(--swu-col-w) - 2 * var(--swu-arena-margin));
        top: calc(var(--swu-hand-h) + var(--swu-arena-margin) + var(--swu-hud-top));
        bottom: calc(var(--swu-hand-band-h) + var(--swu-arena-margin));
        /* Dark scrim on the arena surface. Was transparent, which let the playmat art run at full
           brightness right up under the cards and flattened both — the cards had nothing to sit
           against and the art had nothing to contrast with. The gradient is slightly deeper at the
           top and bottom edges than through the middle, which reads as a lit surface rather than a
           flat grey wash. Strength is --swu-arena-scrim.
           ⚠ This element is z-index 29 and the cards are 30, so the scrim goes UNDER the cards and
           over the playmat — darkening the surface without touching card legibility. It is also
           already pointer-events:none, so filling it in changes nothing about hit-testing. */
        background: linear-gradient(180deg,
            rgba(3,7,13,calc(var(--swu-arena-scrim, 0.34) * 1.15)) 0%,
            rgba(3,7,13,calc(var(--swu-arena-scrim, 0.34) * 0.78)) 45%,
            rgba(3,7,13,calc(var(--swu-arena-scrim, 0.34) * 1.15)) 100%);
        /* Faint theme-accent frame + soft glow — the sci-fi targeting-HUD look.
           ⚠ The INNER edge (the one facing the centre leader/base column) is omitted: that edge,
           not .swu-col-sep, is what actually drew the vertical line beside the leader/base.
           Hiding .swu-col-sep alone left these behind. The corner brackets (::before) still
           paint all four corners, so the HUD read survives. */
        /* STATIC at the pulse's dimmest values. The pulse itself is the .swu-arena-glow child below. */
        border: 1px solid rgba(var(--accent-rgb),0.18);
        border-radius: 4px;
        box-shadow: 0 0 5px rgba(var(--accent-rgb),0.08),
                    inset 0 0 12px rgba(var(--accent-rgb),0.05);
    }
    /* ── The HUD pulse: a pre-drawn PEAK layer that only fades ──────────────────
       ⚠ PERFORMANCE (2026-10-09). The pulse used to animate border-color + box-shadow on these two
       arena-sized frames and filter:drop-shadow on their brackets, forever. None of those can run on
       the compositor, so both frames were repainted on every display refresh, idle or not: ~75% of a
       core on an idle board with GPU acceleration, ~240% without it (fan-noise report). Now the frame
       and brackets above are static at the trough, and this child holds the peak look (the extra
       border/glow plus a second, brighter-glowing copy of the brackets) and animates OPACITY only,
       which the compositor runs without repainting anything.
       Alphas are the peak MINUS the static trough, composited (a = (peak − trough) / (1 − trough)),
       so trough + glow at opacity 1 ≈ the old 50% keyframe. */
    .swu-arena-glow {
        position: absolute; inset: -1px; z-index: 1; pointer-events: none;
        border: 1px solid rgba(var(--accent-rgb),0.29);
        border-radius: 4px;
        opacity: 0; will-change: opacity;
        animation: swuArenaGlow 3.2s ease-in-out infinite;
    }
    @keyframes swuArenaGlow {
        0%, 100% { opacity: 0; }
        50%      { opacity: 1; }
    }
    /* Bright cyan L-brackets at all four corners. Eight gradient slices (one
       horizontal + one vertical arm per corner) painted on a single pseudo. The glow child repeats
       them with the PEAK drop-shadow, so the bracket glow pulses by fading that copy in. */
    .swu-arena-bg::before,
    .swu-arena-bg > .swu-arena-glow::before {
        content: ''; position: absolute; inset: -1px; z-index: 1; pointer-events: none;
        --c:   var(--accent-strong);   /* bracket color (theme accent) */
        /* ⚠ SCALES WITH THE BOARD, not fixed px — same fixed-px-on-a-growing-container bug as the
           subcard sliver / shield orb / corner tokens fixed earlier this session (reported 2026-09-03:
           the bracket read as a hairline on a large desktop/UHD board). .swu-arena-bg's width is
           --swu-col-w, which DERIVES FROM --swu-cardsize, so the box this decorates genuinely grows
           with the board — unlike the MOBILE bracket below, whose box (.swu-m-arena-col) is a fixed
           flex:1/200px-tall container independent of cardSize, so it was correctly left alone.
           26/80 = 0.325 and 3/80 = 0.0375 are the ratios the CURRENT values were tuned at, matching
           --swu-cardsize's own 80px fallback used throughout this file. max() is a no-shrink floor:
           every board at or below the 80px reference renders BYTE-IDENTICAL 26px/3px arms; only boards
           above it grow. */
        --len: max(26px, calc(var(--swu-cardsize, 80px) * 0.325));   /* arm length    */
        --th:  max(3px,  calc(var(--swu-cardsize, 80px) * 0.0375)); /* arm thickness */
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
    /* ⚠ Dropping the inner BORDER is not enough — the frame's `inset 0 0 14px` glow hugs every
       inner edge and re-draws the same vertical line by itself (isolated by rendering the board
       chrome with the shadow toggled off: the line vanishes with the shadow, not the border).
       Offsetting the inset glow along x pushes it off the inner edge while keeping the interior
       glow on the other three, so the HUD look survives without the line beside leader/base. */
    .swu-arena-bg-space  { left: calc(var(--swu-space-left)  + var(--swu-arena-margin)); border-right: 0;
        box-shadow: -6px 0 5px -2px rgba(var(--accent-rgb),0.08), inset 10px 0 12px -6px rgba(var(--accent-rgb),0.05); }
    .swu-arena-bg-ground { left: calc(var(--swu-ground-left) + var(--swu-arena-margin)); border-left: 0;
        box-shadow: 6px 0 5px -2px rgba(var(--accent-rgb),0.08), inset -10px 0 12px -6px rgba(var(--accent-rgb),0.05); }
    /* The glow layer needs the same per-side treatment, or it re-draws the inner edge at the peak. */
    .swu-arena-bg-space  > .swu-arena-glow { right: 0; border-right: 0;
        box-shadow: -6px 0 13px -2px rgba(var(--accent-rgb),0.22), inset 10px 0 18px -6px rgba(var(--accent-rgb),0.09); }
    .swu-arena-bg-ground > .swu-arena-glow { left: 0; border-left: 0;
        box-shadow: 6px 0 13px -2px rgba(var(--accent-rgb),0.22), inset -10px 0 18px -6px rgba(var(--accent-rgb),0.09); }
    .swu-arena-bg > .swu-arena-glow::before { filter: drop-shadow(0 0 8px rgba(var(--accent-rgb),0.95)); }
    /* Gameboard redesign (owner 2026-12-18): the glowing HUD frame is OFF — no border, no glow, no pulse, no bracket glow. Only the corner brackets and the scrim stay. */
    .swu-arena-bg, .swu-arena-bg-space, .swu-arena-bg-ground { border-color: transparent; box-shadow: none; }
    .swu-arena-bg > .swu-arena-glow { display: none; animation: none; }
    /* Owner 2026-12-18: the corner brackets are OFF too — no HUD arena border at all. The scrim stays. */
    .swu-arena-bg::before { display: none; }
    /* Owner 2026-12-18: the arena scrim is OFF too (this dark gradient; the shared ::after wash is off in GameLayoutShared.php). */
    .swu-arena-bg { background: none; }

    /* ── Arena columns ───────────────────────────────────────────────────────── */
    /* --swu-rot-bleed: an EXHAUSTED card is rotated 9° (RotationRules), which makes its
       axis-aligned box ~8px taller and wider than the card itself. Cards sit flush against
       this column's edges, so with a plain `overflow: hidden` that bleed got clipped — the
       top of every exhausted card, and a whole corner off the first unit in a row (the one
       pinned to the column's center-facing edge). The column is INFLATED by the bleed on all
       four sides and the same amount is given back as padding, so the content box — and
       therefore every card position and the wrap points — is unchanged; only the clip
       boundary moves outward. Keep the two in sync if either changes.
       --swu-arena-pad is a SECOND, independent inset added on top of the bleed: it pulls the units
       away from the arena frame so they sit inside the box rather than flush against its edge (the
       first unit in a row used to touch the frame, and its power/HP badges — which hang past the
       card's own bounds — crossed it). It is added to the padding ONLY, never to the width/left/top,
       so the element's border box (and therefore the clip boundary the bleed buys) is untouched;
       only the content box shrinks. Scaled off the card size with a cap so a small board is not
       eaten by a fixed inset. Fewer cards fit per row before wrapping, which is the intent.
       ⚠ This file is DESKTOP-ONLY — GameLayout.php returns early into GameLayoutMobile.php for a
       mobile request (see the top of the file), so this inset cannot reach the mobile board. */
    .swu-arena-col {
        --swu-rot-bleed: 8px;
        --swu-arena-pad: min(14px, calc(var(--swu-cardsize, 80px) * 0.16));
        position: fixed; z-index: 30; pointer-events: auto;
        box-sizing: border-box;
        width: calc(var(--swu-col-w) - 2 * var(--swu-arena-margin) + 2 * var(--swu-rot-bleed));
        padding: calc(var(--swu-rot-bleed) + var(--swu-arena-pad));
        /* ⚠ SCROLL THE SURPLUS ROWS, don't clip them. This column is position:fixed between the hand
           row and the midline, so a side holding more units than fit (15 is easy: 3 bodies + a 12-droid
           screen) wrapped into rows that were simply GONE — unreachable while choosing an attack target
           or distributing Advantage, because there was nothing to scroll.
           ⚠ overflow-x stays HIDDEN, not visible: a `visible` axis forces the other to `auto`, which is
           the trap already documented for the leader/base/deck wrappers below (it would crop the wide
           rotated card). `hidden` is byte-identical to today's behaviour horizontally and, unlike
           `clip`, needs no Safari 16 floor. The rotation bleed still fits — it lives inside the padding. */
        overflow-x: hidden; overflow-y: auto; border-radius: 0;
        scrollbar-gutter: stable;        /* reserve the track so appearing/vanishing never re-wraps a row */
        scrollbar-width: thin; scrollbar-color: rgba(150,180,210,0.45) transparent;
    }
    .swu-arena-col::-webkit-scrollbar { width: 8px; }
    .swu-arena-col::-webkit-scrollbar-track { background: transparent; }
    .swu-arena-col::-webkit-scrollbar-thumb {
        background: rgba(150,180,210,0.40); border-radius: 4px;
        border: 2px solid transparent; background-clip: padding-box;
    }
    .swu-arena-col:hover::-webkit-scrollbar-thumb { background: rgba(170,200,230,0.65); background-clip: padding-box; }
    .swu-arena-col-space  { background: transparent; left: calc(var(--swu-space-left)  + var(--swu-arena-margin) - var(--swu-rot-bleed)); }
    .swu-arena-col-ground { background: transparent; left: calc(var(--swu-ground-left) + var(--swu-arena-margin) - var(--swu-rot-bleed)); }
    .swu-arena-col-top    { top: calc(var(--swu-hand-h) + var(--swu-arena-margin) + var(--swu-hud-top) - var(--swu-rot-bleed)); bottom: calc(var(--swu-midline-b) + 4px - var(--swu-rot-bleed)); }
    .swu-arena-col-bot    { top: calc(var(--swu-midline) + 4px - var(--swu-rot-bleed)); bottom: calc(var(--swu-hand-band-h) + var(--swu-arena-margin) - var(--swu-rot-bleed)); }

    /* Twin Suns home "replace" mode — the preview windows take over the opponent's whole board region:
       hide every opponent (top-half) zone and expand the strip grid to fill from the hand row to the
       midline. Only on the home view (body.swu-home). */
    body.swu-home .swu-center-col-top,
    body.swu-home .swu-arena-col-top,
    body.swu-home .swu-playmat-top,
    body.swu-home #theirPileRow,
    body.swu-home #theirHandSlot,
    body.swu-home #swuTheirResBadge { display: none !important; }
    body.swu-home .swu-home-strips { top: calc(8px + var(--swu-hud-top)); bottom: calc(var(--swu-midline-b) + 4px);
        left: 0; right: var(--swu-sidebar-w, 0px);   /* stay in the board area — left of the chat/log sidebar */
        height: auto; align-items: stretch; padding: 8px 12px;
        /* ⚠ NEVER `center` HERE — IT PUSHED THE FIRST OPPONENT OFF THE LEFT EDGE OF THE SCREEN (Petranaki P-55 / P-56).
           Each strip has a content-driven minimum width (~440px), so three of them need ~1,260px of board beside
           the chat/log sidebar — more than a laptop or an iPad Pro 11" in landscape has. `justify-content: center`
           splits an overflow EQUALLY between both edges, and the LEFT half sits at negative x, where no scrollbar
           can reach it: ST-149 could not take a token off Doctor Evazan, the first tile of the first strip.
           The strips grow to fill the row (flex: 1 1 0, max-width: none), so there is no slack to centre when they
           FIT — `flex-start` changes nothing on a wide window and, when they don't fit, anchors the overflow to the
           RIGHT, where overflow-x: auto lets it be scrolled to. Pair: Visual/TwinSuns_HomeStrips_NarrowViewport.md. */
        justify-content: flex-start; overflow-x: auto; scrollbar-width: thin; }
    /* ⚠ `top` was --swu-hand-h, reserving the opponent's HAND ROW above the tiles — but this view
       hides #theirHandSlot, and the seat-chip bar that used to sit up there is gone too, so that band
       was empty. The tiles start at the top of the board now and take the height back.

       THE HUD FRAME COVERS ONLY YOUR HALF ON THIS VIEW. .swu-arena-bg normally spans BOTH halves and
       draws the corner brackets at its extremes; on the home view its top half contains the preview
       tiles, so the brackets were framing three opponents' boards as though they were one arena.
       Starting it at the midline puts the top corners exactly on the halfway line, and the tiles then
       sit ABOVE those corners — which is the read we want: your board is the framed thing, the tiles
       are something else sitting over it.
       ⚠ Scoped to body.swu-home ON PURPOSE. Zoom into a matchup and the class is gone, so the frame
       spans both halves again and the board is pixel-identical to a 2-player game. */
    body.swu-home .swu-arena-bg { top: calc(var(--swu-midline) + 4px); }
    /* The initiative token reparents into #swuTheirControlBand whenever an OPPONENT holds it — a band
       that sits at the very top of the screen (y=0), which the preview tiles now cover. Two reasons it
       goes rather than getting moved: it is occluded, and on this view it is ambiguous anyway — the
       token only encodes mine-vs-theirs, and "theirs" is three different people here. The holder is
       named on their own tile instead (.swu-mb-initpill). When YOU hold it the token lives in
       #swuMyControlBand on your half, where it is visible and unambiguous, so this leaves it alone. */
    body.swu-home #swuTheirControlBand .swu-init-control { display: none !important; }

    /* Card flow inside arena cols — wrap, fill from edge nearest midline */
    /* ⚠ `safe` is load-bearing now that the column scrolls. Their arena packs rows toward the midline
       (flex-end), and an END-aligned flex container that OVERFLOWS pushes the surplus off the START
       edge — where scrolling cannot reach it, because scroll offsets can't go negative. `safe` tells
       the browser to fall back to start alignment the moment it overflows, which keeps every row
       reachable. My arena is flex-start and never had the problem. */
    #theirSpaceArena, #theirGroundArena { flex-wrap: wrap !important; align-content: safe flex-end !important; }
    #mySpaceArena,    #myGroundArena    { flex-wrap: wrap !important; align-content: flex-start !important; }
    /* Horizontal: both arenas flow inside-out from the midline. Ground (right column) builds left→right
       from its center-facing LEFT edge (flex-start). Space (left column) mirrors it: row-reverse pins
       index-0 to its center-facing RIGHT edge and grows each newer unit outward to the left, so a newly
       played space unit lands on the OUTSIDE — matching Ground — instead of shoving index-0 aside. */
    #mySpaceArena,    #theirSpaceArena  { justify-content: flex-start !important; flex-direction: row-reverse !important; }
    /* Hide the generic "GroundArena"/"SpaceArena" label that UILibraries injects when a zone is empty */
    #myGroundArena > span:only-child:not([id]), #theirGroundArena > span:only-child:not([id]),
    #mySpaceArena  > span:only-child:not([id]), #theirSpaceArena  > span:only-child:not([id]) { display: none; }
    /* Same for the deck/discard/hand zones — the grey .swu-pile-label is the real label,
       so hide the engine's black placeholder text. :not(:has(img)) spares real card piles. */
    #myDeck    > span:only-child:not([id]):not(:has(img)), #theirDeck    > span:only-child:not([id]):not(:has(img)),
    #myDiscard > span:only-child:not([id]):not(:has(img)), #theirDiscard > span:only-child:not([id]):not(:has(img)),
    #myPurged  > span:only-child:not([id]):not(:has(img)), #theirPurged  > span:only-child:not([id]):not(:has(img)),
    #myHand    > span:only-child:not([id]):not(:has(img)), #theirHand    > span:only-child:not([id]):not(:has(img)),
    #myLeader  > span:only-child:not([id]):not(:has(img)), #theirLeader  > span:only-child:not([id]):not(:has(img)) { display: none; }
    #myGroundArena,   #theirGroundArena { justify-content: flex-start !important; }
    #theirSpaceArena > span, #theirGroundArena > span,
    #mySpaceArena    > span, #myGroundArena    > span { flex: 0 0 auto; }
    /* Spacing between units in an arena */
    #theirSpaceArena, #theirGroundArena,
    #mySpaceArena,    #myGroundArena    { gap: 10px; }
    /* Owner 2026-12-18: AT MOST 4 units per row at ANY window size. NextTurn.php sizes the cards so 4 fit when the board is width-bound, but on a tall/large window the
       height budget caps the cards below that size and a 5th fits. So the unit FLOW is capped: 4 slots (card box cs+4 plus the renderer's 2x1px margins = cs+6) + 3 x 10px gaps
       + 1px rounding slack. The cap equals the available width where width-bound (no change at 900x600). Only the flow is capped — the arena frame / playmat stay full width.
       Space arenas pin to the centre-facing RIGHT edge (row-reverse), so they take margin-left:auto; ground arenas pin to the LEFT edge by default. */
    #theirSpaceArena, #theirGroundArena,
    #mySpaceArena,    #myGroundArena    { max-width: calc(var(--swu-arena-n, 4) * (var(--swu-cardsize, 80px) + 16px) - 5px); }   /* n per row: 4 normally; more once the unit width cap (syncArenaZoomVar, 256px) binds */
    #theirSpaceArena, #mySpaceArena     { margin-left: auto; }
    /* Owner 2026-12-18: the capped units still take the whole column — they are zoomed up by --swu-arena-zoom (syncArenaZoomVar() in GameLayoutShared.php: column
       width / the 4-slot cap, >= 1, bounded by the row height). The cap above is in this element's own (zoomed) units, so 4 still fit exactly and the 5th wraps.
       Only the unit flow scales: hands, leaders, bases and piles keep the height-budgeted --swu-cardsize. */
    #theirSpaceArena, #theirGroundArena,
    #mySpaceArena,    #myGroundArena    { zoom: var(--swu-arena-zoom, 1); }

    /* ── Center column ───────────────────────────────────────────────────────── */
    .swu-center-col {
        position: fixed; z-index: 31; pointer-events: auto;
        left: var(--swu-center-left); width: var(--swu-center-w);
    }
    .swu-center-col-top {
        top: calc(var(--swu-hand-h) + var(--swu-hud-top)); bottom: calc(var(--swu-midline-b) + 4px);
        display: flex; flex-direction: column; align-items: center;
        justify-content: flex-end;   /* P2: piles → Base → Leader (closest to mid) */
        gap: 6px; padding: 8px 6px;
    }
    .swu-center-col-bot {
        /* --swu-pass-reserve keeps the column clear of the KEEP-INITIATIVE/PASS cluster that
           is anchored just above the hand. It is 0 by default and only set on short boards:
           the column lays its children out flex-start, so on a tall board they never reach
           the bottom edge and reserving there would change nothing anyway. */
        top: calc(var(--swu-midline) + 4px);
        bottom: calc(var(--swu-hand-band-h) + var(--swu-pass-reserve, 0px));
        display: flex; flex-direction: column; align-items: center;
        justify-content: flex-start; /* P1: Leader → Base → piles */
        gap: 6px; padding: 8px 6px;
    }

    /* Base status tabs — [Base] / [FORTIFIED (n)] / [Leader]. The column gap is 6px; these add their
       own margin so the base and leader are visibly separated even when a base has no tabs at all,
       which is what makes room for a tab to appear without the column jumping. */
    /* Tucked UNDER the base like subcards, not floating beside it: the stack slides up behind the card
       (negative margin + z-index below it), each tab butts against the one above with no gap, and only
       the OUTER corners are rounded — so the run reads as one thing hanging off the base rather than
       loose pills. Each tab is inset slightly so the base's own edge stays the widest line. */
    .swu-base-tabs {
        display: flex; flex-direction: column; align-items: center; gap: 0;
        position: relative; z-index: 0; margin: -7px 0 6px; pointer-events: auto;
        align-self: stretch;   /* full column width, so a tab can match the base card edge-to-edge */
    }
    .swu-base-slot-wrap { position: relative; z-index: 1; }   /* the card overlaps the tabs it hides */
    /* Styled as the board's buttons (.swu-init-pass-btn): a coloured RIM with an inset flat fill and a
       chamfered clip-path, same label font / 0.16em tracking / uppercase — but deliberately more
       TRANSPARENT, because these are status, not controls, and must not out-shout the PASS cluster.
       ⚠ The chamfer is on the OUTER corners only; the edge meeting the card stays square so the tuck
       still reads as one piece. */
    .swu-base-tab {
        position: relative; display: inline-flex; align-items: baseline; justify-content: center; gap: 5px;
        padding: 3px 9px 2px; margin-top: -1px; width: 100%; box-sizing: border-box;
        font: 700 9px/1.25 var(--swu-font-label, sans-serif);
        letter-spacing: 0.16em; text-transform: uppercase; white-space: nowrap;
        border: 0; border-radius: 0;
        clip-path: polygon(0 0, 100% 0, 100% calc(100% - 7px), calc(100% - 7px) 100%, 7px 100%, 0 calc(100% - 7px));
    }
    .swu-base-tab::before {
        content: ''; position: absolute; inset: 2px; z-index: -1;
        background: rgba(10, 20, 30, 0.55);   /* translucent flat fill, mirroring --btn-fill */
        clip-path: polygon(0 0, 100% 0, 100% calc(100% - 5.83px), calc(100% - 5.83px) 100%, 5.83px 100%, 0 calc(100% - 5.83px));
    }
    /* Both tabs span the base card's full width — they read as part of the card, not as pills under
       it — so no inset step. The layering comes from the butt joint and the seam border alone. */
    /* THEIR half mirrors: the tabs sit ABOVE their base (leader → tabs → base), so they tuck UPWARD —
       rounded on top, butting downward, and the negative margin goes on the bottom. */
    .swu-center-col-top .swu-base-tabs { margin: 6px 0 -7px; flex-direction: column-reverse; }
    .swu-center-col-top .swu-base-tab { padding: 2px 9px 3px;
        clip-path: polygon(7px 0, calc(100% - 7px) 0, 100% 7px, 100% 100%, 0 100%, 0 7px);
        margin-top: 0; margin-bottom: -1px; }
    .swu-center-col-top .swu-base-tab::before {
        clip-path: polygon(6px 0, calc(100% - 6px) 0, 100% 6px, 100% 100%, 0 100%, 0 6px); }
    /* FORTIFIED — neutral grey. Carries the count AND the click/hover popup of the attached upgrades,
       which is why it uses the same data-lineage-subcards payload the old corner badge used. */
    /* Rim + text carry the type colour; the fill behind stays neutral and translucent. */
    .swu-base-tab-fort { background: rgba(190,196,206,0.55); color: rgba(222,228,238,0.95);
        text-shadow: 0 0 5px rgba(190,196,206,0.45); cursor: pointer; }
    .swu-base-tab-fort:hover, .swu-base-tab-fort:focus-visible {
        background: rgba(190,196,206,0.85); color: #fff; outline: none; }
    /* ARRESTED — goldenrod, and hoverable: captured cards are OPEN INFORMATION to every player
       (CR 1077.1 / 207.1), so the "Captured Units" panel naming them is correct, not a leak. */
    .swu-base-tab-arrest { background: rgba(218,165,32,0.58); color: rgba(245,205,110,0.98);
        text-shadow: 0 0 5px rgba(218,165,32,0.5); cursor: pointer; }
    .swu-base-tab-arrest:hover, .swu-base-tab-arrest:focus-visible {
        background: rgba(218,165,32,0.9); color: #fff; outline: none; }
    .swu-base-tab-n { font-size: 11px; font-weight: 900; }
    /* Base health bar containers: their bar UNDER their base, mine OVER mine, so both sit on the midline
       side. In flow inside .swu-base-slot-wrap: their height opens the gap between the two bases. The
       renderer sets the width to the base card's. */
    .swu-base-health { margin: 0 auto; }
    .swu-base-health:empty { display: none; }
    .swu-center-col-top .swu-base-health { margin-top: 4px; }
    .swu-center-col-bot .swu-base-health { margin-bottom: 4px; }

    /* ── Stacked-token count badge ("x30") ──────────────────────────────────────────────────────
       A run of 4+ of the SAME groupable token (Experience / Advantage / Weakness — NOT Shields)
       collapses to ONE 18px sliver carrying this badge, instead of one sliver each. Helgait doubled
       by Chimaera reaches 40 power off 34 subcards, which as individual slivers ran ~610px down the
       board and buried the arena rows underneath.
       Centred on the sliver: the concat crop's bottom band prints +power on the LEFT and +HP on the
       RIGHT, so the middle is the one region with nothing behind it. Sized to stay inside an 18px
       strip, and pointer-events:none on the wrapper so the sliver underneath keeps its hover/detail. */
    .swu-token-stack-pill {
        display: inline-flex; align-items: center; justify-content: center;
        min-width: 22px; height: 13px; padding: 0 5px; box-sizing: border-box;
        font: 900 10px/1 var(--swu-font-label, sans-serif); letter-spacing: 0.04em;
        color: #fff; background: rgba(10, 20, 30, 0.86);
        border: 1px solid rgba(255, 255, 255, 0.42); border-radius: 7px;
        text-shadow: 0 1px 2px rgba(0, 0, 0, 0.9);
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.55);
    }

    /* Inner slots inside center columns are relative, not fixed */
    .swu-center-inner {
        position: relative !important;
        top: auto !important; left: auto !important;
        right: auto !important; bottom: auto !important;
        width: 100%;
        text-align: center; /* center the landscape card so the tilt is symmetric
                               and the corner tokens (Force / Epic-used) sit on it */
    }
    /* Don't let the per-render card wrappers clip the card horizontally (their
       overflow-y forces overflow-x to auto, which would crop the wide card). */
    #myLeaderWrapper, #theirLeaderWrapper,
    #myBaseWrapper,   #theirBaseWrapper { overflow: visible !important; }
    /* Deck/Discard piles: the face-down card renders ~2px wider than the 88px pile, which trips
       the wrapper's default overflow-x:auto into a thin scrollbar. Let it overhang harmlessly
       (imperceptible) instead of scrolling — same treatment as the leader/base wrappers above. */
    #myDeckWrapper,    #theirDeckWrapper,
    #myDiscardWrapper, #theirDiscardWrapper,
    #myPurgedWrapper,  #theirPurgedWrapper  { overflow: visible !important; }

    /* Pile rows — right end of the hand strip */
    .swu-pile-row {
        position: fixed; z-index: 37; pointer-events: auto;
        display: flex; gap: var(--swu-pile-gap); align-items: center;
        right: calc(var(--swu-sidebar-w) + var(--swu-play-margin-r));
    }
    #myPileRow    { bottom: var(--swu-hand-bottom-gap); height: var(--swu-hand-h); }
    #theirPileRow { top: var(--swu-hud-top);    height: var(--swu-hand-h); }

    /* Engine-drawn overlays carry INLINE px sizes from the schema (Core/CounterRendering.js
       writes width/height from "Size=", and .counter-bubble is the zone stack-count), so they
       cannot be re-sized by width/height without also fixing up their inner <img> and text.
       The `scale` PROPERTY is used rather than `transform: scale()` because several counter
       positions (Center/Top/Bottom) already carry an inline `transform: translate(...)` for
       centering — `scale` composes with it instead of clobbering it. At the reference card
       size the ratio is 1, so full-size boards render exactly as before. */
    /* `zoom`, NOT `scale` / `transform: scale()`. Centre-positioned counters (the Damage
       bubble, Hidden) are placed with `top:50%; left:50%; transform: translate(-50%,-50%)`.
       A scale leaves that -50% resolving against the UNSCALED box and then rescales the
       displacement, so the centring stops cancelling — measured against a 1920x1080
       reference, Damage drifted from dx 0% to dx +7.7% and visibly sat off-centre on the
       card. `zoom` scales the layout box itself, so the -50% resolves against the scaled box
       and centring holds (Damage back to dx 0%; the corner counters also land nearer their
       reference insets, -40.4% vs -43.4%, against -33.7% under scale).
       Verified in Chromium and Firefox; Firefox has supported `zoom` since 126. */
    [data-counter-field], .counter-bubble {
        zoom: var(--swu-counter-scale, 1);
    }

    /* Card corner radii are flat px — 8px on the image (inline, from the engine's Card()) and
       4px on the selection frame, which is 2px LARGER than the image on each side. At cardSize
       120 the 8-vs-4 mismatch is 6.7% vs 3.3% of the card and invisible; at 59px it is 13.5%
       vs 6.8% and the frame's squarer corner visibly protrudes past the image's rounder one.
       Scale both by the same factor so the relationship holds at every size. min() makes this
       exact at the 80px reference, so normal boards render unchanged. */
    .selectable-card     { border-radius: min(4px, calc(var(--swu-cardsize, 80px) * 0.05)) !important; }
    .selectable-card img { border-radius: min(8px, calc(var(--swu-cardsize, 80px) * 0.10)) !important; }

    .swu-pile {
        /* Piles live inside the hand band, which now shrinks with the card size — same
           fixed-96px problem as the slot wrappers above. */
        /* ⚠ The placeholder is the ONLY thing drawn when a pile is empty, so its box has to match
           the pile CARD's footprint — and that footprint is SQUARE, not 5:7. These zones render
           from `concat`, where Card() sets width = height = maxHeight (the crops are 450x450).
           An earlier version used `* 1.4` here on the assumption that every card is 5:7; that is
           true on the BOARD (WebpImages) but not for the piles, and it reserved ~32px of dead
           height under the art at cardsize 80. The Stacked deck made it obvious, because the deck
           art plus its stack layers sat in a box far taller than itself.
           Square also keeps the deck and discard boxes identical, which is what makes them read as
           one row rather than two mismatched zones. */
        /* FIXED height, not min-height: the Stacked deck's wrapper is deliberately larger than its
           card (it pads right/bottom to make room for the offset layers), and a min-height would let
           that padding inflate the deck's box while the discard's stayed square — the two zones
           would sit at different heights again. overflow is visible, so the layers still peek out
           past the box; they just no longer resize it. */
        width: var(--swu-pile-w); height: var(--swu-pile-h);
        display: flex; align-items: center; justify-content: center;
        border: 1px solid var(--swu-border); border-radius: 10px;
        background: var(--swu-surface); overflow: visible; position: relative;
    }
    /* The Stacked wrapper (Core: CreateVisualSingleZoneStackHTML) is an inline-block containing an
       inline-block, so it inherits the baseline gap — it measured 98px tall around an 82px card,
       4px of which is pure descender space under the art. font-size:0 removes it (the wrapper holds
       no text; the layers are empty spans), leaving the wrapper exactly card + stack padding.
       ⚠ Pin the wrapper rather than letting the flex centring place it. Its padding is right/bottom
       ONLY (room for the offset layers) and scales with the pile's card COUNT
       (layerCount = min(8, ceil(log2(count))) * 2px), so centring a lopsided box seats the CARD half
       that padding left and up of centre — ~6px for a 50-card deck but ~2px for a 3-card discard, so
       the two piles' art would sit ~4px apart even though their boxes match. Insetting the wrapper by
       the (box - card) / 2 that centring would have produced puts the card in the same spot in every
       pile whatever it holds, and the layers still spill past the box (overflow is visible).
       ⚠ `position` needs !important: the Core renderer emits the wrapper with an INLINE
       `style="position:relative; …"`, and an inline declaration outranks any selector. top/left
       resolve against .swu-pile, which is already position:relative. */
    .swu-pile .tcg-single-zone-stack {
        font-size: 0;
        position: absolute !important;
        top:  calc((var(--swu-pile-w) - var(--swu-pile-w) - 2px) / 2);
        left: calc((var(--swu-pile-w) - var(--swu-pile-w) - 2px) / 2);
    }
    /* The pile ART is the pile box. The Core renderer writes the <img> inline at width/height = --swu-cardsize (a hand-sized
       card); the piles are 0.8x of that (--swu-pile-w), so force the art down to it. !important because the size is inline.
       Same geometry as before (art content box == frame content box), only the number changed. */
    .swu-pile img:not(.counter-image-icon) { width: var(--swu-pile-w) !important; height: var(--swu-pile-w) !important; }
    /* ZERO-STATE ONLY: the frame is an empty-slot placeholder, so it disappears once the pile
       actually holds a card — the card art is its own edge and the box around it just added
       noise. `:has(img)` is the same occupied-vs-empty test the placeholder-label rule above
       already uses, so no new browser requirement.
       ⚠ border-COLOR, not `border: none` — keeping the 1px width means the card does not shift
       by a pixel when the last card leaves the pile. Same for the surface fill, which would
       otherwise show as a bare rounded rect behind the art. */
    .swu-pile:has(img) { border-color: transparent; background: transparent; }
    /* Was an inline style="min-height:96px" on each of the four slots, which beat every
       stylesheet rule and kept the deck/discard boxes 98px tall inside a hand band that had
       shrunk to 72px.
       ⚠ It then carried `min(112px, calc(var(--swu-cardsize, 80px) * 1.4))` — a 1.4 PORTRAIT ratio
       on a pile whose art is SQUARE (see --swu-pile-h). At cardsize 100 that made the slot 112 tall
       inside a 100-tall pile, so the slot overflowed 6px each way and the discard's card was flex-
       centred 3px ABOVE its own frame. Harmless while both piles held art; once one pile was empty
       its frame visibly sat lower than the neighbouring card. The slot must never be taller than the
       frame it lives in, and .swu-pile already sets an explicit height, so it needs no floor of its
       own beyond matching. */
    #myDeckSlot, #myDiscardSlot, #theirDeckSlot, #theirDiscardSlot,
    #myPurgedSlot, #theirPurgedSlot {
        min-height: var(--swu-pile-h);
    }

    .swu-pile-label {
        position: absolute; top: 4px; left: 0; right: 0;
        text-align: center; font: 700 8px/1 var(--swu-font-label);
        letter-spacing: 0.16em; text-transform: uppercase;
        color: rgba(255,255,255,0.38); pointer-events: none;
    }

    /* Leader/Base/Resource ".has-action" glows now live in GameLayoutShared.php next to the JS
       that applies them, so both desktop and mobile pick them up. */

    /* Resource count line — full-width block so both it and the credit line center. */
    #swuMyResCount, #swuTheirResCount {
        display: block; width: 100%; text-align: center;
    }

    /* Credit-token count ("+ N") in the resource badge — gold, CR 3.13 */
    .swu-credit-count {
        display: block;
        color: #f2c14e;
        font-weight: 700;
        text-shadow: 0 0 4px rgba(242,193,78,0.55);
        cursor: help;
        margin-top: 2px;
    }

    /* Per-card Smuggle / discard-playable glows moved to GameLayoutShared.php (shared by mobile). */

    /* Per-unit "Action available" (.unit-action, cyan) and "can attack" (.can-attack,
       green) glows now live in GameLayoutShared.php next to the JS that applies them, so
       both desktop and mobile pick them up. */

    /* Attack / Ability chooser popup (.swu-unit-action-menu / .swu-uam-btn) moved to
       GameLayoutShared.php — on phones it was never styled (game 505707). */

    /* Discard-slot ".has-action" glow moved to GameLayoutShared.php (shared by mobile). */

    /* Leader deployed state: ghost the specific deployed leader card (per-index in Twin Suns). */
    #myLeaderSlot    [data-mzid].is-deployed > *,
    #theirLeaderSlot [data-mzid].is-deployed > * { opacity: 0; pointer-events: none; }
    .swu-leader-slot-wrap { position: relative; }
    #myLeaderSlot    [data-mzid].is-deployed,
    #theirLeaderSlot [data-mzid].is-deployed { position: relative; }
    #myLeaderSlot    [data-mzid].is-deployed::after,
    #theirLeaderSlot [data-mzid].is-deployed::after {
        content: "DEPLOYED";
        position: absolute; inset: 0;
        display: flex; align-items: center; justify-content: center;
        /* 9px/0.22em filled the slot almost edge to edge once the ring moved inside the card box —
           the label read as the contents rather than as a placeholder caption. Dropped a step, and the
           tracking with it, since letter-spacing is what actually drives the rendered width here. */
        font: 700 7px/1 var(--swu-font-label); letter-spacing: 0.18em;
        color: rgba(200,151,30,0.55); pointer-events: none; z-index: 2;
        /* ONE dotted placeholder ring PER DEPLOYED LEADER — see the note on the wrapper below for why
           `outline` and not a border/SVG. This used to live on the whole .swu-leader-slot-wrap, which
           was fine at one leader and wrong at two: a Twin Suns seat drew a single ring around BOTH
           leader slots with the word sitting in each half, reading as "DEPLOYED DEPLOYED" in one box.
           Worse, a seat with one leader deployed and one still on its card ringed them together, so the
           undeployed leader looked gone too. Anchoring the ring to this pseudo-element fixes both: it is
           already inset:0 on the individual leader's span, and it already inherits the exhaust-tilt
           counter-rotation below, so the ring and its label stay square together. */
        outline: 3px dotted rgba(255,255,255,0.30);
        outline-offset: -3px;
        border-radius: min(8px, calc(var(--swu-cardsize, 80px) * 0.10));
    }
    /* The badge is a ::after on the CARD span, and UILibraries writes the exhaust tilt as an
       INLINE `transform: rotate(Ndeg)` on that same span — so the text inherited the tilt and
       read diagonally. Counter-rotate by the same angle, but ONLY while the card is actually
       tilted (detected by the exhausted overlay UILibraries injects inside it); an unexhausted
       deployed leader is upright and must not be skewed the other way.
       ⚠ -9deg must stay in step with the leader zone's RotationRules degrees in the schema —
       the same 9° that --swu-rot-bleed above is derived from. */
    #myLeaderSlot    [data-mzid].is-deployed:has(.exhausted-status-overlay-layer)::after,
    #theirLeaderSlot [data-mzid].is-deployed:has(.exhausted-status-overlay-layer)::after {
        transform: rotate(-9deg);
    }

    /* Leader and Base slot wrappers inside center column */
    .swu-leader-slot-wrap, .swu-base-slot-wrap {
        width: 100%; flex-shrink: 0;
        /* Was a flat 96px — the last fixed-px constraint in the centre column. With a 55px
           card inside, two 98px wrappers + gap + padding needed 218px in a 143px column, so
           the leader overflowed past the column and back into the hand band. min() keeps the
           historical 96px wherever there is room.
           Keyed to the LANE, not --swu-cardsize: leader/base art fills the lane width, so the
           card inside is ~0.68 * lane tall and that is the only thing this box has to contain.
           Keying it to the global card size meant the box stayed 96px while the card inside
           shrank to 55px — 41px of dead height per wrapper that pinned the column open and
           put the initiative buttons back on the leader. */
        min-height: min(96px, calc(var(--swu-center-w) * 0.68));
        /* Owner 2026-12-19: "these background shadows are still visible when they're no longer needed" — the tall rounded panel (1px frame + 4% white surface) behind every
           leader / base slot is OFF: transparent frame (the box and its min-height stay, so nothing shifts), no surface. What still marks a slot lives on the CARD and the zone, not
           on this wrapper: the has-action / selectable glows, the DEPLOYED dotted ring (on the leader's own span) and the Fortified / Arrested chips. */
        border: 1px solid transparent; border-radius: 10px;
        background: none; overflow: visible; position: relative;
    }
    /* EMPTY leader zone (goldfish / no leader): draw nothing at all — no frame, no surface.
       The reserved height stays so the base does not jump when a leader appears. The engine's
       black "Leader" placeholder label is hidden just below, same treatment the arenas and
       piles already get. */
    .swu-leader-slot-wrap:not(:has(img)) { border-color: transparent; background: none; }
    /* DEPLOYED: the leader card is ghosted in place, so mark the frame as a placeholder rather
       than a real zone — a dotted ring.
       ⚠ Drawn as an OUTLINE, and that choice is deliberate after trying the alternatives on a real
       board (2026-08-15):
        · `border-style: dotted` at 1px pins the gap at ~1px — a dense crawling line, and it also
          changes layout if you widen it.
        · An inline-SVG `stroke-dasharray` ring decouples dot size from spacing (2px dots every
          12px) and looks correct in isolation, but on the board it read as too faint and sparse.
          It also has a sharp edge: the rect must sit at x/y 0.5 AND the viewport must be inset
          (background-size calc(100% - 2px), position 1px) or the right/bottom strokes are clipped
          in half — crisp dots on two edges, broken marks on the other two.
        · `outline` uses the browser's own dotted rasteriser: uniform, crisp, follows border-radius,
          and — unlike border-width — does NOT affect layout, so the box geometry is identical to
          the solid state. outline-offset pulls it inside the box.
       Native dotted ties dot size to gap, so the WIDTH is the single knob: 3px is the chosen
       balance. Raise for larger/sparser dots, lower for a tighter ring. */
    /* The wrapper only drops its own solid frame; the dotted ring itself is drawn per deployed leader
       on the ::after above, so two deployed leaders get two boxes rather than one shared box. */
    .swu-leader-slot-wrap:has(.is-deployed) {
        border-color: transparent;
    }

    /* The Force token is rendered INSIDE the base card (top-right corner) by the
       core Card() renderer, driven by the base's HasForce virtual — same path as the
       Epic-Action-Used token. See Core/UILibraries20261031.js. */

    /* ── Counter badges below the frame animations ───────────────────────────────
       The shared CreateCountersHTML hardcodes z-index:1100 on every counter badge,
       which is above the frame animations (ScreenAnimations.css, z-index 1000-1002).
       SWUSim centers the damage badge right where the damage/heal animation plays, so
       the animation was hidden behind it. Drop the counters below the animation layer
       (still well above the card art) so damage/heal/shield pops over the badge.
       Scoped to this page; other sims keep the default ordering. */
    [data-counter-field] { z-index: 950 !important; }

    /* ── Resource badge — hand-band slot, right of initiative / left of the hand ──
       Transparent centering shell; the bordered box (the btn) hugs the contents
       (+4px padding) and lights up light-blue on hover. */
    .swu-res-badge {
        position: relative; z-index: 37; pointer-events: auto;
        margin-left: auto;                    /* pin to the right end of the cluster */
        height: 100%;
        display: flex; align-items: center; justify-content: flex-end;
        background: transparent;
    }

    .swu-res-badge-btn {
        display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px;
        padding: 8px;
        text-align: center;
        background: transparent;
        border: 1px solid transparent; border-radius: 8px;
        color: rgba(255,255,255,0.92); cursor: default;
        font: 700 14px/1 var(--swu-font-ui);
        text-shadow: 0 1px 4px rgba(0,0,0,0.85);   /* legible over the board bg */
        white-space: nowrap;
        transition: box-shadow 150ms ease, border-color 150ms ease;
    }
    .swu-res-badge-btn.is-clickable { cursor: pointer; }
    .swu-res-badge-btn:hover {
        border-color: var(--badge-glow);
        box-shadow: 0 0 16px 2px var(--badge-glow),
                    inset 0 0 10px rgba(var(--accent-rgb),0.12);
    }
    .swu-res-img {
        width: 34px; height: 34px; object-fit: contain;
        filter: drop-shadow(0 1px 3px rgba(0,0,0,0.6));
    }

    /* ── Resource zone panel (expandable, my side only) ──────────────────────── */
    .swu-resource-panel {
        position: fixed; z-index: 50;
        left: calc(var(--swu-hud-pad) + var(--swu-init-w)); width: clamp(220px, 22vw, 320px);
        max-height: 40vh; overflow-y: auto;
        background: rgba(11,15,20,0.96);
        border: 1px solid var(--swu-border-hi);
        border-radius: 0 12px 12px 0;
        padding: 28px 8px 8px; display: none;
        backdrop-filter: blur(14px);
    }
    /* Opens upward from the resources slot in the hand band. */
    #myResourcesSlot { bottom: var(--swu-hand-band-h); }

    /* Lift the bottom-anchored selection prompt above the hand so it doesn't overlap cards */
    #selection-message {
        bottom: calc(var(--swu-hand-band-h) + 12px) !important;
    }
    /* …but the inline MultiChoose panel is CENTERED (Core sets top:50%; bottom:auto).
       The lift above would override that bottom:auto and stretch the panel tall, so
       restore bottom:auto for that mode (detected by its Confirm button). */
    #selection-message:has(#inline-multi-confirm) {
        bottom: auto !important;
    }
    /* …and once the prompt has been POSITIONED (Core's drag helper sets an inline top and bottom:auto, on
       every show — from the saved drag position when there is one), the lift must let go too. Left in force,
       the prompt was pinned at both edges: dragging it up stretched it into a tall see-through slab instead of
       moving it, and that top was saved, so every later prompt on that device covered the middle of the board
       (iPad report 2026-11-06: neither base clickable for General Grievous). The first show still measures
       its rect with the lift applied, before the inline bottom:auto lands, so the default spot is unchanged. */
    #selection-message[style*="bottom: auto"] {
        bottom: auto !important;
    }

    /* ── YES/NO prompts sit at the BOTTOM CENTRE OF THE BOARD ──────────────────────
       Owner 2026-09-28. Dead-centre put the panel on top of the very cards the question is about —
       including the unit the prompt now RINGS (.yesno-decision-target, GameLayoutShared.php). Bottom
       anchoring above the hand band is the idiom #selection-message already uses just above.
       ⚠ Centred on the BOARD, not the viewport: translateX(-50%) centres the panel on itself, and the
       second term shifts it left by HALF the right-hand chat/log sidebar so the result sits in the middle
       of the play area. Same correction as the mulligan modal's rule in GameLayoutShared.php.
       --swu-sidebar-w is 0px below 800px, so narrow screens need no special case, and the 0px fallback
       covers any context that never defined it.
       ⚠ position:absolute deliberately takes the panel OUT of the overlay's flex centring; the overlay is
       position:fixed, so it is the containing block. The overlay keeps its own dim, so the lightened dim
       that makes the ring visible is unaffected.
       ⚠ TWO variants are excluded, both because they are a different presentation rather than a prompt
       about a board unit: the MULLIGAN modal (opening-hand preview, and it has its own centring rule) and
       the card-REFERENCE modal, which sets an inline width of min(94vw,1120px) for its preview row that a
       max-width here would squash.
       Mobile (GameLayoutMobile.php) is untouched: it defines neither var and is a separate layout. */
    #yesno-decision-modal:not([data-swu-mulligan]):not(.yesno-decision-has-references)
        > .yesno-decision-panel {
        position: absolute !important;
        top: auto !important;
        left: 50% !important;
        bottom: calc(var(--swu-hand-band-h) + 12px) !important;
        transform: translateX(calc(-50% - var(--swu-sidebar-w, 0px) / 2)) !important;
        max-width: min(720px, calc(100vw - var(--swu-sidebar-w, 0px) - 32px)) !important;
        box-sizing: border-box !important;
    }

    /* The top-deck search popup centres on the BOARD too (owner 2026-09-28). Same sidebar correction as
       the YES/NO panel above, but it keeps its VERTICAL centring: it shows card art at 180px and has no
       room to sit above the hand band. Its minimise control (Core/UILibraries20261031.js) is what answers
       "let me read the board first" here, rather than moving it out of the way permanently.
       The overlay stays flex-centred; only the box is shifted, so nothing about its layout changes. */
    #topdecksearch-panel > .topdecksearch-box {
        transform: translateX(calc(-1 * var(--swu-sidebar-w, 0px) / 2)) !important;
        max-width: min(92vw, calc(100vw - var(--swu-sidebar-w, 0px) - 32px)) !important;
        box-sizing: border-box !important;
    }
    /* Minimised, the pill must not be dimmed by its own overlay or block the board underneath — the
       overlay's background and pointer-events are cleared in JS; this only keeps the pill clickable. */
    #topdecksearch-panel.is-minimized > .topdecksearch-box { pointer-events: auto !important; }
    .swu-resource-panel.is-open { display: block; }
    .swu-resource-panel::before {
        content: "RESOURCES"; position: absolute; top: 9px; left: 10px;
        color: rgba(255,255,255,0.55); font: 700 9px/1 var(--swu-font-label);
        letter-spacing: 0.20em; text-transform: uppercase; }

    /* ── Hand panels ─────────────────────────────────────────────────────────── */
    .swu-hand-panel {
        position: fixed; z-index: 36; pointer-events: auto;
        /* Right-anchored just before the deck/discard pile zone; sized to ~84% of
           the span between the resources slot and the piles. The freed space opens
           up on the left, between the resources slot and the hand. */
        right: calc(var(--swu-sidebar-w) + var(--swu-play-margin-r) + var(--swu-pile-zone-w));
        width: var(--swu-hand-w);
        height: var(--swu-hand-h);
        /* Border AND background both removed (user feedback) — the hand cards sit directly on
           the playmat with no panel behind them. */
        background: none;
        overflow: visible;
        transition: transform 250ms cubic-bezier(0.4,0,0.2,1);
    }
    /* border-top/bottom:none dropped with the border itself; the radii still round the
       gradient's inner corners. */
    #theirHandSlot { top: var(--swu-hud-top); border-radius: 0 0 8px 8px; }
    /* Taller than the hand band by the hover headroom. The panel is BOTTOM-anchored, so the extra
       strip grows UPWARD, away from the cards — and since the panel has no background or border, it
       is invisible. It occupies part of the 24px --swu-arena-margin gap, never the arena itself, and
       stops level with the Pass cluster (--swu-pass-gap), which is z-index 38 over the hand's 36 and
       so stays clickable regardless. The cards do not move: the wrapper's padding-top puts them back
       in the bottom --swu-hand-h of the panel. */
    #myHandSlot    { bottom: var(--swu-hand-bottom-gap); border-radius: 8px 8px 0 0;
                     height: calc(var(--swu-hand-h) + var(--swu-hand-lift)); }

    /* Card wrapper (rendered by NextTurnRender) = the horizontal scroll viewport.
       overflow-y hidden so the hand never grows into the deck/pile band; previews
       use the separate ShowDetail popup, not in-place growth. */
    #myHandWrapper, #theirHandWrapper {
        width: 100%; height: 100%;
        overflow-x: auto !important; overflow-y: hidden !important;
        scrollbar-width: thin;
        scrollbar-color: var(--glow) transparent;
    }
    /* Hover lift in MY hand — the card rises, same as a board card.
       The engine gives every selectable card `transform: translateY(-4px) scale(1.04)` on hover
       (UILibraries, .selectable-card:hover). That lift used to be sliced off the top here, because a
       hand card has almost no room above it: the band is cardsize * 1.475 while a card is
       cardsize * 1.4 PLUS the engine's 2px image border per edge — ~1px of slack per side at
       cardsize 80 and only ~0.25px at 60. So no scale/lift value is small enough to fit. Measured,
       not assumed.
       ⚠ The wrapper also cannot simply un-clip: `overflow-x: auto` forces the OTHER axis to compute
       to `auto` rather than `visible`, so opening overflow-y would turn the hand into a vertical
       scroller.
       The fix is to MAKE room rather than cancel the motion. Overflow clips to the PADDING box, not
       the content box, so padding-top here is headroom the lift expands into while overflow-y stays
       hidden. #myHandSlot grows by the same amount (upward, invisibly) so the cards stay exactly
       where they were — border-box keeps the content box at --swu-hand-h, which is what #myHand's
       `height: 100%` resolves against. */
    #myHandWrapper {
        box-sizing: border-box;
        padding-top: var(--swu-hand-lift);
    }
    /* Rise IN PLACE — translate only, no scale (see --swu-hand-hover-rise). This deliberately
       overrides the engine's `translateY(-4px) scale(1.04)`, whose zoom made the hand card grow into
       its neighbours instead of simply coming forward. Scoped to the hand, so board cards keep the
       engine's scaled lift. The engine's own 160ms transform transition carries the motion. */
    #myHandWrapper .selectable-card:hover {
        transform: translateY(calc(-1 * var(--swu-hand-hover-rise)));
    }
    /* A card you have SELECTED in an inline multi-select stays lifted, in the same pose as hover.
       The initial resource step (CR 5.2.1.f) is ONE multi-select over the hand — you mark two cards and
       confirm — and the only feedback a marked card had was the gold border from `.selected-inline`.
       Against a row of same-sized cards that reads as "did that click register?", especially once the
       pointer moves on and the hover lift drops away under it. Reported as "keep hand card popped up
       during initial resource". Applies to every hand multi-select, not just the opening one.
       The headroom already exists: #myHandWrapper reserves --swu-hand-lift (22px) against a 12px rise.
       Same specificity as the :hover rule above (1 ID + 2 classes) and deliberately placed AFTER it, so
       a selected card holds the lift while the pointer is elsewhere; both resolve to the same transform,
       so hovering a selected card is not a visual change. */
    #myHandWrapper .selectable-card.selected-inline {
        transform: translateY(calc(-1 * var(--swu-hand-hover-rise)));
    }
    /* The OPPONENT's hand keeps the lift suppressed. It is TOP-anchored at top:0, so there is no
       headroom to grow into — the lift would clip against the viewport edge instead of the panel,
       and the same padding trick would push their cards DOWN out of position. Their cards are card
       backs and not player-interactive, so there is nothing to gain. */
    #theirHandWrapper .selectable-card:hover { transform: none !important; }

    #myHandWrapper::-webkit-scrollbar, #theirHandWrapper::-webkit-scrollbar { height: 7px; }
    #myHandWrapper::-webkit-scrollbar-thumb, #theirHandWrapper::-webkit-scrollbar-thumb {
        background: var(--glow); border-radius: 99px; }

    /* Card row (PopulateZone's #myHand span) — single nowrap line. Centered while
       it fits; once it overflows, `safe center` falls back to flex-start so the
       leading cards stay reachable by scroll instead of being clipped. */
    #myHand, #theirHand {
        flex-wrap: nowrap !important;
        justify-content: safe center !important;
        align-items: center !important;
        min-width: 100%; height: 100%; gap: 4px;
    }
    #myHand > span, #theirHand > span { flex: 0 0 auto; }

    /* Suppress empty-state text */
    #myHand > span:not([id]), #theirHand > span:not([id]) { display: none; }

    /* ── Effect Stack ────────────────────────────────────────────────────────── */
    .swu-stack {
        width: clamp(200px, 24vw, 420px); min-height: 80px;
        border: 1px solid var(--border); border-radius: 16px;
        background: rgba(8,13,22,0.96);
        box-shadow: 0 0 0 1px rgba(255,255,255,0.06), 0 8px 32px rgba(0,0,0,0.7);
        backdrop-filter: blur(16px); padding: 28px 10px 10px;
    }
    .swu-stack::before {
        content: "Effect Stack ('U' to undo)"; position: absolute; top: 9px; left: 12px;
        color: var(--accent); font: 700 9px/1 var(--swu-font-label);
        letter-spacing: 0.20em; text-transform: uppercase; pointer-events: none; }
    #EffectStackSlot {
        position: fixed; z-index: 200; pointer-events: auto;
        left: 50%; transform: translateX(calc(-50% - var(--swu-sidebar-w)/2));
        max-width: calc(100vw - var(--swu-sidebar-w) - 32px);
    }
    #EffectStackSlot[data-draggable="true"] { cursor: grab; }
    #EffectStackSlot[data-dragging="true"]  { cursor: grabbing; user-select: none; }
    #EffectStackSlot.is-custom-position     { transform: none !important; }
    #EffectStackWrapper { overflow-x: auto !important; overflow-y: auto !important;
        max-height: min(25vh, 200px); scrollbar-width: thin; }
    #EffectStack { flex-wrap: wrap !important; min-width: 100%; gap: 6px; justify-content: center; }
    #EffectStack > span { flex: 0 0 auto; }

    /* ── Right sidebar ───────────────────────────────────────────────────────── */
    /* ⚠⚠ THE FLAT GREY SLABS MUST STOP AT THE BOARD EDGE, OR THE CHAMFER HAS NOTHING TO REVEAL.
       Reported three times on 2026-09-22 ("corners are not getting cut properly"). The clip-path was
       CORRECT every time — a chamfer REMOVES a corner, it does not paint one, so what you see in the
       cut is whatever sits behind the panel. Behind it were .theirStuffWrapper / .myStuffWrapper and
       their #theirStuff / #myStuff backdrop layers, all running the FULL viewport width — under a
       sidebar that starts at var(--swu-board-w) — even though every other board element is held to
       `right: var(--swu-sidebar-w)`. The cut revealed board-grey against a grey panel: invisible.

       ⚠ AN OPAQUE STRIP BEHIND THE PANEL IS NOT THE FIX, though it looks like one. That was the
       previous attempt: it painted a fixed dark colour into the cut, which matched only because the
       board happened to be dark. The owner switched the background to white and it was instantly a
       black wedge. A chamfer has to reveal WHAT IS ACTUALLY THERE, whatever that is.

       So: shrink these four to the board area. One rule reaches all of them, because
       #theirStuff / #myStuff are width:100% of these wrappers.
       ⚠ THE ART LAYERS ARE DELIBERATELY NOT IN THIS RULE. .swu-board-bg / .swu-starfield /
       .swu-vignette bleed 14px further right, to --swu-board-bleed-r, so the cut reveals the TABLE
       instead of the page canvas — see that token. Holding THEM here is what left a black wedge in
       the cut over light board art (owner, 2026-09-22). These four stay put because they are
       featureless grey and it was their overhang that made the cut read as uncut in the first place.
       ⚠ SAFE FOR THE SIDEBAR EVEN THOUGH IT IS A DOM CHILD of .myStuffWrapper: it is
       position:fixed, so it is laid out against the viewport and a parent's width cannot move it.
       ⚠ SAFE FOR THE BOARD: these four are pure backdrop panels — #theirStuff / #myStuff hold only a
       <br> and two 0x0 wrappers; every card, arena and frame is fixed-positioned elsewhere and
       already held left of var(--swu-sidebar-w). Verified by diffing every element's rect before and
       after. `width` (not clip-path or mask) because a mask/filter on an ANCESTOR of the glass makes
       it the backdrop root and kills #swuSidebar's backdrop-filter outright. */
    /* ⚠ calc(100% - …), NOT var(--swu-board-w). --swu-board-w is calc(100vw - sidebar), and 100vw
       INCLUDES a classic space-taking scrollbar while the sidebar is placed by `right: 0` INSIDE it.
       With a ~15px scrollbar the wrappers would overhang the sidebar by ~15px — almost exactly the
       14px chamfer — and the corner would look uncut again on exactly the machines that have one.
       These wrappers' parent is the scrollbar-free content box, so 100% is the honest width. */
    .theirStuffWrapper, .myStuffWrapper { width: calc(100% - var(--swu-sidebar-w)) !important; }

    /* ── The sidebar IS a New Petranaki HUD panel (owner, 2026-09-22) ─────────────────────────────
       The glass comes from SharedUI/Sites/SWUSim/css/petranaki-glass.css (linked by NextTurn.php for
       SWUSim). Only the things that are SPECIFIC to an edge-mounted, full-height HUD column live
       here; the blur, the fill and the hairline are the shared recipe and must not be restated or
       they drift from every other surface.

       ⚠ THE CHAMFER IS MIRRORED. The stock cut is top-left + bottom-right, which on a panel flush to
       the RIGHT edge of the screen puts one cut in the corner of the monitor where nobody sees it.
       Both visible corners of this panel are on its LEFT, facing the board, so that is where the
       cuts and the gold glows go.
       ⚠ overflow:hidden would clip the ::after shadow; the panel is at the screen edge so there is
       nothing to bleed into, and the children that actually need clipping do it themselves. */
    #swuSidebar {
        position: fixed; right: 0; top: 0; bottom: 0; width: var(--swu-sidebar-w);
        z-index: 38; pointer-events: auto;
        display: flex; flex-direction: column;
        /* ⚠⚠ CLIP THE ELEMENT, NOT JUST THE GLASS. .pa-glass clips its ::before — the GLASS — but a
           clip-path on a pseudo-element does nothing to the element's CHILDREN. The header, the
           section hairlines and the composer are laid out in the full rectangular box, so they
           painted straight through the chamfer and poked out as "spikes" at both cut corners
           (reported 2026-09-22). The original #swuSidebar had `overflow: hidden`, which had been
           hiding this; rewriting it for the glass dropped that and exposed it.
           Clipping the element clips its content AND its ::after shadow — acceptable here because
           the panel is flush to the screen edge, so the shadow has nowhere to fall (verified: the
           corners render identically with ::after disabled). */
        clip-path: var(--pa-glass-clip);
        --pa-glass-clip: polygon(var(--pa-cut) 0, 100% 0, 100% 100%, var(--pa-cut) 100%, 0 calc(100% - var(--pa-cut)), 0 var(--pa-cut));
        /* ⚠ A DARKER FILL FOR THIS SURFACE, and it is not optional. The stock --pa-glass is tuned for
           the sandy arena backdrop of the SITE pages, where a translucent stone-grey DARKENS what is
           behind it. The game board is near-black, so the same fill LIGHTENS it: the sidebar came out
           paler than the table it sits beside and read as washed-out grey, not as a HUD panel.
           Overriding the token (rather than restating the recipe) is the documented per-surface
           escape hatch — the chamfer, hairline, glow and shadow all still come from .pa-glass. */
        --pa-glass: linear-gradient(165deg, rgba(26, 32, 41, 0.90) 0%, rgba(8, 12, 18, 0.95) 100%);
        /* ⚠ A BOTTOM-LEFT GLOW HAS TO BE ITS OWN ARTWORK. The shipped glows are drawn per corner —
           --pa-glow-tl's stroke runs UP the left edge, across the cut and along the top. Re-using it
           at `bottom left` (the obvious shortcut, and my first cut) draws that same stroke the wrong
           way round and paints a gold WEDGE in the corner. This is the bottom-right artwork mirrored:
           same gradient, same two-pass blur+crisp stroke, path and gradient origin moved to the left.
           Keep it at 90×90 for a 14px cut or the diagonal misses the chamfer. */
        --pa-glow-bl: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='90' height='90'%3E%3Cdefs%3E%3CradialGradient id='g' cx='7' cy='83' r='84' gradientUnits='userSpaceOnUse'%3E%3Cstop offset='0' stop-color='%23ffd998'/%3E%3Cstop offset='.35' stop-color='%23e9b866' stop-opacity='.8'/%3E%3Cstop offset='1' stop-color='%23e9b866' stop-opacity='0'/%3E%3C/radialGradient%3E%3Cfilter id='b' x='-30%25' y='-30%25' width='160%25' height='160%25'%3E%3CfeGaussianBlur stdDeviation='2.6'/%3E%3C/filter%3E%3C/defs%3E%3Cpath d='M1 0V76L14 89H90' fill='none' stroke='url(%23g)' stroke-width='5' filter='url(%23b)'/%3E%3Cpath d='M.9 0V76L14 89.1H90' fill='none' stroke='url(%23g)' stroke-width='1.6'/%3E%3C/svg%3E");
    }
    /* Glows on the two LEFT corners — both of this panel's visible ones. The stock ::before also
       paints a bottom-RIGHT glow, which here would sit in the corner of the monitor. */
    #swuSidebar::before {
        /* Less brightness reduction than the stock layer: over a dark board there is nothing to
           darken, and 0.82 only muddied the fill. */
        -webkit-backdrop-filter: blur(18px) saturate(118%);
        backdrop-filter: blur(18px) saturate(118%);
        background:
            var(--pa-glow-tl) top left / 90px 90px no-repeat,
            var(--pa-glow-bl) bottom left / 90px 90px no-repeat,
            radial-gradient(ellipse 90% 70% at 30% 0%, rgba(255, 255, 255, 0.06), transparent 70%),
            linear-gradient(180deg, rgba(255, 255, 255, 0.045) 0, transparent 30%, transparent 65%, rgba(0, 0, 0, 0.28) 100%),
            var(--pa-glass);
    }
    #swuSidebar::after { inset: var(--pa-cut) 0 var(--pa-cut) var(--pa-cut); }
    #swuSidebarHeader {
        flex: 0 0 auto; display: flex; align-items: center;
        justify-content: space-between; padding: 12px 14px 10px;
        border-bottom: 1px solid var(--swu-border);
    }
    /* #swuSidebarHeader now holds only ONE child (Round moved out — see the markup comment above).
       Undo pinned LEFT, gear pinned RIGHT (user request 2026-09-03; the two used to just sit bunched
       together via the shared .swu-header-right's own gap:8px, pushed right as a pair). flex:1 makes
       .swu-header-right consume the header's full width instead of hugging one side, and
       justify-content:space-between then spreads Undo/gear to its own two edges — taking over the
       job #swuSidebarHeader's OWN space-between used to do across two children (Round vs this group)
       before Round moved out. */
    #swuSidebarHeader .swu-header-right { flex: 1 1 auto; justify-content: space-between; }
    /* Was 22px (measured to match Undo's 25px box height, after an earlier report that read as
       "misaligned" but was actually a SIZE mismatch — see the mobile override for the same fix).
       Bumped to 44px on explicit request (2026-09-03) — this deliberately re-introduces that size
       gap against Undo (44px vs 25px); still perfectly CENTERED (cy-matched), just visibly larger
       again. Only one #swuGearBtn exists on desktop, so scoping directly here is safe. */
    #swuSidebarHeader .swu-gear-btn { font-size: 44px; }
    /* ⚠ "Centered" (matching BOUNDING-BOX centers) is not the same thing as "middled on a shared
       baseline" (matching the VISIBLE GLYPH's own optical center) — user clarification 2026-09-03.
       Measured with real pixel data (a cropped screenshot + a per-row ink/background scan), not
       CSS geometry: with both boxes' cy already identical (36.00 == 36.00), the gear glyph's actual
       drawn shape still sits 1.5px below ITS box-center while "UNDO"'s text sits only 0.4px below
       its own — an intrinsic glyph-metrics asymmetry (⚙ U+2699 is a dingbat character; its drawn
       shape within its own em-square is not symmetric the way cap-height Latin text roughly is),
       not anything a bounding-box-based align-items:center can see or fix. `top`, not `transform`,
       so it composes cleanly with the existing :hover{transform:rotate(40deg)} instead of the two
       overwriting each other. Re-measure (the pixel-diff method above, not eyeballing) before ever
       changing the gear's font-size or line-height again — this offset is glyph-specific and a
       different size could shift it by a different amount, not just scale it proportionally. */
    #swuSidebarHeader .swu-gear-btn { position: relative; top: -1.1px; }
    /* Round + Phase, one row, midline-aligned, Round on the left with a clear gap before the phase
       dot+text (user request 2026-09-03: "Round N      · Phase"). Takes over the padded/bordered
       "own full-width row" box .swu-phase-line used to provide for itself alone — stripped back out
       of .swu-phase-line below so the border doesn't double up. */
    /* ⚠ flex-wrap:wrap, not nowrap — measured, not assumed. Just above the 1100px breakpoint (where
       the 220px sidebar override drops away and clamp(160px,14vw,200px) takes over), the sidebar
       narrows to ~161px and "Round 99  Regroup" (worst case, ~156px) no longer fits its ~133px
       content width — reproduced identically in Chromium/Firefox/WebKit. Wrapping degrades this to
       two lines ONLY in that narrow band (Round on one line, Phase below it) instead of silently
       clipping the phase text off the sidebar's edge everywhere else stays one line, unaffected. */
    .swu-round-phase-row {
        display: flex; align-items: center; flex-wrap: wrap; gap: 4px 18px;
        padding: 7px 14px; border-bottom: 1px solid var(--swu-border);
    }
    .swu-round-phase-row .swu-phase-line { padding: 0; border-bottom: 0; }
    .swu-round-inline { display: flex; align-items: center; gap: 6px; white-space: nowrap; }
    /* Twin Suns house rules chip — pushed to the row's right end. Its list spans the ROW (the row is the positioned
       ancestor, not the chip), because the sidebar is narrow and clips anything that pokes out of its left edge. */
    .swu-round-phase-row { position: relative; }
    .swu-hr-wrap { margin-left: auto; display: inline-flex; }
    .swu-round-phase-row .swu-hr-pop { left: 10px; right: 10px; min-width: 0; white-space: normal; }
    #swuUndoBtn {
        display: none;
        font: 600 11px/1 var(--swu-font-label);
        letter-spacing: 0.10em; text-transform: uppercase;
        background: rgba(200,151,30,0.15); color: rgba(200,151,30,0.90);
        border: 1px solid rgba(200,151,30,0.35); border-radius: 5px;
        padding: 6px 10px; cursor: pointer; transition: background 120ms;
    }
    #swuUndoBtn:hover:not(:disabled) { background: rgba(200,151,30,0.28) !important; }
    #swuUndoBtn:disabled { opacity: 0.35; cursor: not-allowed; }
    /* Split control: [Undo][v]. `!important` throughout — components.css ships
       `button:not(.btn):not(.switch)`, whose :not() args give it (0,2,1) specificity, which beats a
       plain id-less class and has previously hijacked both `display` and `position` on new buttons. */
    /* ⚠ THE WRAPPER'S DISPLAY IS NOT `.is-split`'s BUSINESS — that class means "show the CARET".
       This used to be `display: none` with `.is-split { display: inline-flex !important }`, so the
       wrapper only ever appeared when the caret did. The caret's rule is
       `showCaret = isPrivate || seats <= 2`, which is FALSE in a public 3+ seat game — so the whole
       control, Undo button included, was display:none there while swuUpdateUndoUI happily set the
       button to inline-block. Reported 2026-09-26 (game 1310334): no Undo button for anyone.
       The caret has its own independent gate (#swuUndoMenuBtn's base `display:none` plus the
       `.is-split` reveal below), so nothing needs this one.
       ⚠ NO `!important` on this display: swuUpdateUndoUI hides the control between actions with an
       inline `style.display='none'`, and an !important stylesheet rule beats a non-important inline
       style (the same trap documented at swuUpdateUndoMenuVisibility). `position` keeps its
       !important — that is what components.css actually fights over. */
    #swuUndoSplit { position: relative !important; display: inline-flex; align-items: stretch; }
    #swuUndoSplit #swuUndoBtn { border-top-right-radius: 0 !important; border-bottom-right-radius: 0 !important; }
    #swuUndoMenuBtn {
        display: none;
        font: 600 11px/1 var(--swu-font-label);
        background: rgba(200,151,30,0.15) !important; color: rgba(200,151,30,0.90) !important;
        border: 1px solid rgba(200,151,30,0.35) !important; border-left: 0 !important;
        border-radius: 0 5px 5px 0 !important;
        padding: 6px 7px !important; cursor: pointer !important; transition: background 120ms;
    }
    #swuUndoSplit.is-split #swuUndoMenuBtn { display: inline-block !important; }
    #swuUndoMenuBtn:hover { background: rgba(200,151,30,0.28) !important; }
    /* position:FIXED and mounted to <body> at open time (swuToggleUndoMenu). #swuSidebar sets
       overflow:hidden, which clips an absolutely-positioned child — the menu rendered with its left
       ~46px cut off. Same escape hatch swuOpenSettings uses for the settings overlay. */
    #swuUndoMenu {
        display: none; position: fixed !important; z-index: 10002;
        min-width: 190px; padding: 4px;
        /* OPAQUE, deliberately not var(--surface-raised): that token is rgba(...,0.62), which is right
           for a panel sitting on the settings dim-overlay but lets the game log read straight through a
           dropdown floating over it. Same hue at full alpha. */
        background: #222830; border: 1px solid var(--swu-border); border-radius: 6px;
        box-shadow: 0 6px 18px rgba(0,0,0,0.55);
    }
    #swuUndoMenu.is-open { display: block !important; }
    #swuUndoMenu button {
        display: block !important; width: 100% !important; text-align: left !important;
        background: transparent !important; border: 0 !important; color: rgba(255,255,255,0.88) !important;
        font: 500 12px/1.5 var(--swu-font-label); padding: 7px 10px !important;
        border-radius: 4px !important; cursor: pointer !important;
    }
    #swuUndoMenu button:hover { background: rgba(200,151,30,0.18) !important; }
    /* Hiding an item is a CLASS, not an inline style: the rule above needs `display: block !important`
       to beat components.css's `button:not(.btn):not(.switch)`, and !important also beats a
       non-important inline style — so `el.style.display='none'` silently did nothing. */
    #swuUndoMenu button.is-hidden { display: none !important; }
    .swu-round-label {
        font: 700 9px/1 var(--swu-font-label); letter-spacing: 0.18em;
        text-transform: uppercase; color: rgba(255,255,255,0.40); }
    /* 20px -> 15px: sized for when this was the single dominant element in its own stacked block;
       now sharing a slim 7px-14px-padded row with the phase dot+text (10px), 20px visibly outgrew
       the row and looked mismatched next to it. */
    #swuRoundNumber {
        font: 700 15px/1 var(--swu-font-label); color: rgba(255,255,255,0.90); }
    #swuLastPlayedSection {
        flex: 0 0 auto; padding: 8px 14px; border-bottom: 1px solid var(--swu-border); }
    .swu-sidebar-section-label {
        font: 700 8px/1 var(--swu-font-label); letter-spacing: 0.18em;
        text-transform: uppercase; color: rgba(255,255,255,0.35); margin-bottom: 6px; }
    #swuLastPlayedCard {
        min-height: 40px; display: flex; align-items: center; justify-content: center;
        color: rgba(255,255,255,0.20); font: 11px var(--swu-font-ui); font-style: italic; }

    /* ── Combined Game Log + Chat header ─────────────────────────────────────── */
    /* Was a Log/Chat tab bar. The two streams are merged into #swuLogPanel now, so this is a
       plain section label — nothing to switch between, which was the whole problem. */
    #swuLogLabel {
        flex: 0 0 auto; margin: 0;
        padding: 6px 10px;
        border-bottom: 1px solid var(--swu-border);
    }
    /* ── Log panel ───────────────────────────────────────────────────────────── */
    #swuLogPanel {
        flex: 1 1 0; min-height: 0;
        overflow-y: auto; padding: 8px 10px;
        scrollbar-width: thin;
    }
    /* ── The sidebar's insides, in the Petranaki idiom (2026-09-22) ──────────────────────────────
       The panel itself is glass; its sections read as SUNKEN WELLS and steel hairlines, the same
       vocabulary the room's seat tiles and the Games in Progress chips use. Padding on the left is
       stepped in past --pa-cut so nothing collides with the mirrored chamfer. */
    /* ⚠ #swuTray TWINS: the Log & Chat tray is a SIBLING of #swuSidebar (so the HUD's chamfer clip never clips
       it) and is re-parented INTO the sidebar when the owner docks it, so every sidebar-insides rule below
       matches under either parent. */
    #swuSidebar #swuSidebarHeader,
    #swuSidebar .swu-round-phase-row,
    #swuSidebar #swuLastPlayedSection,
    #swuSidebar #swuLogLabel,
    #swuSidebar #swuLogPanel,
    #swuSidebar #swuChatMount,
    #swuTray #swuLastPlayedSection,
    #swuTray #swuLogLabel,
    #swuTray #swuLogPanel,
    #swuTray #swuChatMount { padding-left: calc(10px + var(--pa-cut) - 6px); }
    #swuSidebar #swuSidebarHeader,
    #swuSidebar .swu-round-phase-row,
    #swuSidebar #swuLastPlayedSection,
    #swuSidebar #swuLogLabel,
    #swuSidebar #swuChatMount,
    #swuTray #swuLastPlayedSection,
    #swuTray #swuLogLabel,
    #swuTray #swuChatMount { border-color: var(--pa-line); }
    /* Last Played is the one section with real content of its own — give it a well so the card it
       shows sits IN something, as the seat tiles do. */
    #swuSidebar #swuLastPlayedSection,
    #swuTray #swuLastPlayedSection {
        margin: 6px 10px 6px calc(var(--pa-cut) - 2px);
        padding: 8px 10px;
        background: rgba(14, 17, 22, 0.34);
        border: 1px solid rgba(196, 208, 220, 0.14);
        border-radius: 4px;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.05);
    }
    #swuSidebar .swu-sidebar-section-label,
    #swuTray .swu-sidebar-section-label {
        font-family: 'Barlow', var(--swu-font-label), sans-serif;
        font-size: 9px; font-weight: 700; letter-spacing: 0.16em;
        color: rgba(226, 232, 240, 0.52);
    }
    /* The composer joins the same sunken-well + gold-focus family as every other SWUSim input. */
    /* ⚠ The composer's own look is set by the `#chatWidget input#chatText` !important block further
       down — a second rule here, however specific, loses to it. It is edited in place instead. */

    /* Composer only — the messages live in #swuLogPanel above (see TCGChatMessageSink). */
    #swuChatMount {
        flex: 0 0 auto; min-height: 0;
        display: flex; flex-direction: column;
        overflow: hidden;
        padding: 8px 10px 10px;
        border-top: 1px solid var(--pa-line);
    }
    /* The row is a gap-separated pair now, not two flush-welded bars. */
    #swuSidebar #chatWidget > *, #swuTray #chatWidget > * { gap: 6px; }
    /* Keep the always-visible input+send row from being squeezed by the log, and keep it
       inside the sidebar width so the Send button isn't clipped by #swuChatMount's overflow:hidden. */
    #chatComposer {
        flex: 0 0 auto !important;
        box-sizing: border-box !important;
        width: 100% !important; max-width: 100% !important; min-width: 0 !important;
    }
    /* Owner, 2026-09-26: a faint border between entries, chat and game events alike, so a long
       log is easier to read. A hairline SEPARATOR rather than a box per row -- this panel runs to
       hundreds of lines in a real game, and what makes that parseable is knowing where one entry
       ends, not drawing a frame around each. Same treatment as the Sideboard's panel
       (SharedUI/Render/ChatPanel.php .tcgc-row) -- 2px at 0.14 alpha, kept in step with it so the
       three chat surfaces do not drift; the padding goes up a little with it, because a rule
       between two 1px-padded rows reads as a cramped table.
       ⚠ Not on the LAST row: a trailing rule looks like a message that failed to render. */
    .swu-log-entry {
        font: 11px/1.55 var(--swu-font-ui);
        color: var(--swu-log-default);
        padding: 3px 0;
        word-break: break-word;
        border-bottom: 2px solid rgba(255, 255, 255, 0.14);
    }
    .swu-log-entry:last-child { border-bottom: 0; }
    .swu-log-PHASE {
        color: var(--swu-log-phase);
        font-style: italic;
        padding: 4px 0 2px;
    }
    /* One rule per log type → its var (single source of truth in :root above). */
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
    /* Bold as well as red: this line changes how the rest of the game is scored. */
    .swu-log-ELIMINATED { color: var(--swu-log-eliminated); font-weight: 600; }
    .swu-log-REMOVED    { color: var(--swu-log-removed); }
    /* An undone line ("(undone) P1 played X"): struck through + dimmed. line-through propagates to the
       inline card links, and opacity fades them too — a color alone would leave the links bright. */
    .swu-log-UNDONE {
        opacity: var(--swu-log-undone-opacity);
        text-decoration: line-through;
        text-decoration-thickness: 1px;
    }

    /* ── Chat lines inside the combined log ──────────────────────────────────── */
    /* Indented behind a rail so a run of chat reads as a conversation rather than as game events,
       and set a touch larger — the merged panel is now the only place chat appears. */
    .swu-log-CHAT {
        color: var(--swu-log-chat);
        font-size: 12px;
        padding: 3px 0 3px 7px;
        margin: 1px 0;
        border-left: 2px solid rgba(255,255,255,0.18);
        /* the seat rail is the left edge; the separator below comes from .swu-log-entry */
    }
    /* The name span is the first child that Core builds (seat class rides the row). */
    .swu-log-CHAT > span:first-child { color: rgba(255,255,255,0.70); }
    /* The ROW carries the seat colour so the MESSAGE BODY inherits it, not just the name (owner,
       2026-09-26: "make the text a player sends the same color as their player color"). The body is a
       bare second span with no class of its own, so the row is the only place this can live. Whisper
       rows inherit it too — .chatMsg-whisper sets italics and a wash, never a colour. */
    .swu-log-CHAT.chatMsg-p1 { border-left-color: var(--swu-chat-p1); color: var(--swu-chat-p1); }
    .swu-log-CHAT.chatMsg-p2 { border-left-color: var(--swu-chat-p2); color: var(--swu-chat-p2); }
    .swu-log-CHAT.chatMsg-p3 { border-left-color: var(--swu-chat-p3); color: var(--swu-chat-p3); }
    .swu-log-CHAT.chatMsg-p4 { border-left-color: var(--swu-chat-p4); color: var(--swu-chat-p4); }
    /* ⚠ NOT redundant with the rows above. The generic ".swu-log-CHAT > span:first-child" rule is more
       specific than an inherited colour, so deleting these would hand every NAME back to white-70%. */
    .swu-log-CHAT.chatMsg-p1 > span:first-child { color: var(--swu-chat-p1); }
    .swu-log-CHAT.chatMsg-p2 > span:first-child { color: var(--swu-chat-p2); }
    .swu-log-CHAT.chatMsg-p3 > span:first-child { color: var(--swu-chat-p3); }
    .swu-log-CHAT.chatMsg-p4 > span:first-child { color: var(--swu-chat-p4); }
    .swu-card-link {
        text-decoration: underline;
        text-decoration-style: dotted;
        cursor: pointer;
        color: inherit;
    }
    .swu-card-link:hover { opacity: 0.8; }
    /* ── Condensed Last Played ───────────────────────────────────────────────── */
    #swuLastPlayedSection {
        flex: 0 0 auto;
        padding: 4px 14px;
        border-bottom: 1px solid var(--swu-border);
        display: flex; align-items: center; gap: 8px;
    }
    .swu-sidebar-section-label { margin-bottom: 0 !important; }
    #swuLastPlayedCard {
        min-height: 0 !important;
        font-size: 10px !important;
        font-style: italic;
        flex: 1 1 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }

    /* Chat widget override */
    #chatWidget {
        position: static !important; left: auto !important; right: auto !important;
        bottom: auto !important; top: auto !important;
        width: 100% !important; flex: 0 0 auto !important; min-height: 0 !important;
        display: flex !important; flex-direction: column !important;
        align-items: stretch !important; background: transparent !important;
        z-index: auto !important; padding: 0 !important;
    }
    /* Chat history is rendered into the combined log, so Core's own history box is dead weight here.
       ⚠ The <800px block below re-hides it anyway and restores the floating launcher — that narrow-
       desktop path still uses #chatLog, which is why TCGChatMessageSink declines there. */
    #chatExpanded { display: none !important; }
    #chatLog {
        flex: 1 1 0 !important; height: auto !important; min-height: 0 !important;
        max-height: none !important; background: transparent !important;
        border: none !important; border-bottom: 1px solid var(--swu-border) !important;
        border-radius: 0 !important; color: rgba(255,255,255,0.78) !important;
        font: 12px/1.55 var(--swu-font-ui) !important;
        padding: 8px 10px !important; overflow-y: auto !important;
        scrollbar-width: thin !important;
        display: flex !important; flex-direction: column !important;
        box-sizing: border-box !important;
    }
    /* Spacer that eats unused vertical space, pushing messages to the bottom */
    #chatLog::before {
        content: '' !important; display: block !important; flex: 1 1 auto !important;
    }
    /* A SUNKEN WELL, matching every other SWUSim input (the room's deck field, the chat panel's
       composer). Was a flat 5%-white bar with a single top hairline. */
    #chatWidget input#chatText {
        background: rgba(14,17,22,0.42) !important;
        border: 1px solid rgba(196,208,220,0.14) !important;
        color: rgba(238,242,246,0.92) !important; font: 13px var(--swu-font-ui) !important;
        padding: 8px 10px !important; height: auto !important;
        border-radius: 4px !important; outline: none !important;
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.05), inset 0 2px 6px rgba(0,0,0,0.42) !important;
        /* Let the input shrink (default min-width:auto would otherwise push Send out of frame). */
        box-sizing: border-box !important; min-width: 0 !important; width: auto !important;
    }
    #chatWidget input#chatText:focus {
        border-color: rgba(233,184,102,0.75) !important;
        box-shadow: inset 0 0 0 1px rgba(233,184,102,0.28), inset 0 2px 6px rgba(0,0,0,0.42) !important;
    }
    #chatWidget button:not(#chatToggleBtn) {
        background: rgba(200,151,30,0.15) !important; border: none !important;
        border-top: 1px solid var(--swu-border) !important;
        border-left: 1px solid var(--swu-border) !important;
        border-radius: 4px !important; color: rgba(233,184,102,0.95) !important;
        font: 600 12px var(--swu-font-label) !important;
        padding: 8px 14px !important; height: auto !important;
        cursor: pointer !important; box-shadow: none !important;
        transition: background 120ms !important;
        /* Reset the inline width:50px; size to "Send" + padding and never grow/shrink or clip. */
        box-sizing: border-box !important; width: auto !important;
        flex: 0 0 auto !important; white-space: nowrap !important;
    }
    #chatWidget button:not(#chatToggleBtn):hover {
        background: rgba(200,151,30,0.28) !important; }
    #chatToggleBtn { display: none !important; }

    /* ── Turn miasma ─────────────────────────────────────────────────────────── */
    /* The OLD turn cue (green / red screen-edge spikes) is gone: the glowing triangle pointer (.swu-turn-ptr) says whose turn it is (owner 2026-12-18). The waiting pill stays. */
    #turn-miasma-overlay .turn-edge-glyph { display: none !important; }
    #turn-miasma-overlay .turn-edge-glyph { width: 32px; height: min(60vh,500px); }
    /* Keep the RIGHT turn-indicator spike INSIDE the board — clear of the chat sidebar (base CSS pins it
       to right:0, which tucks it under the chat panel). The left spike stays at the board's left edge. */
    #turn-edge-glyph-right { right: calc(var(--swu-sidebar-w) + 6px) !important; }
    #turn-miasma-overlay .turn-edge-glyph::before,
    #turn-miasma-overlay .turn-edge-glyph::after {
        width: 9px; transform: translateX(-50%); border-radius: 0; }
    #turn-miasma-overlay .turn-edge-glyph::before { clip-path: polygon(50% 0,100% 100%,0 100%); }
    #turn-miasma-overlay .turn-edge-glyph::after  { clip-path: polygon(0 0,100% 0,50% 100%); }

    /* ── Responsive ──────────────────────────────────────────────────────────── */
    @media (max-width: 1100px) {
        :root { --swu-sidebar-w: 220px; --swu-center-w-raw: 160px; --swu-res-badge-w: 0px; }
    }
    @media (max-width: 800px) {
        :root { --swu-sidebar-w: 0px; --swu-center-w-raw: 140px; --swu-res-badge-w: 0px; }
        html.swu-docked #swuSidebar { display: none !important; }   /* docked below 800px: no column (the top bar shows at every width otherwise) */
    }
    /* The two width-gated blocks above pin --swu-center-w to a fixed px, which defeats the
       card-size derivation when HEIGHT is the binding constraint: at 780x438 the leader/base
       column stayed 140px wide (so ~95px tall, since the art fills the column width) and the
       leader rendered INSIDE the hand band, overlapping the hand cards. Same min() rule as
       --swu-hand-h: never wider than the width-gated value, but proportional once the cards
       shrink below it. Declared after those blocks so it wins on source order; the sidebar /
       chat rules they also carry are deliberately left alone. */
    @media (max-width: 1100px) {
        :root { --swu-center-w-raw: min(160px, calc(var(--swu-cardsize, 80px) * 1.35 + 18px)); }
    }
    @media (max-width: 800px) {
        :root { --swu-center-w-raw: min(140px, calc(var(--swu-cardsize, 80px) * 1.35 + 18px)); }
    }

    /* ── Short boards: lay the initiative cluster out horizontally ─────────────────
       Stacked, the Take/Keep + Pass buttons are ~35px tall and sit directly below the
       leader — on a 780x438 board that landed ON the leader card. Side by side they are
       ~18px, which the centre column can reserve without shrinking the cards to the point
       of being unreadable. The cluster is position:fixed, so it may be wider than the
       centre column and overhang into the arena gutters; it is re-centred on the column
       rather than on the viewport because the column is not exactly centred (the chat
       sidebar shifts it). See the solved budget in CalculateCardSize(), NextTurn.php. */
    @media (max-height: 680px) {
        /* The lane becomes TWO cards wide and each half lays out as a row, so a half board
           costs one card row instead of two:
               [their leader][their base]
               [my leader   ][my base   ]
               [Take/Keep   ][Pass      ]
               [Blast       ][Plan      ]   (Twin Suns; hidden in 2-player)
           --swu-center-w is the whole LANE, so the arena columns re-flow around it for free
           (--swu-col-w / --swu-center-left / --swu-ground-left all derive from it). */
        :root {
            --swu-center-w-raw: calc(2 * (var(--swu-cardsize, 80px) * 1.35 + 18px) + 6px);
            --swu-pass-reserve: 45px;   /* two button rows + the gap above the hand */
        }
        .swu-center-col-top { flex-direction: row;         justify-content: center; }
        /* DOM order below the midline is [base][leader]; row-reverse puts the leader on the
           left so both halves read leader-then-base. */
        .swu-center-col-bot { flex-direction: row-reverse; justify-content: center; }
        .swu-center-col-top > *, .swu-center-col-bot > * {
            flex: 1 1 0; width: auto; min-width: 0;
        }

        /* ── FORTIFIED / ARRESTED chips in the side-by-side lane (owner 2026-12-19: "the fortified and arrested chips are odd looking") ────────────────────────────────
           The rule above turned #theirBaseTabs / #myBaseTabs into a THIRD flex cell between the leader and the base: a third of the lane (58px at 900x600), narrower than the
           66px "FORTIFIED 1", so the label clipped on its left ("ORTIFIED") and the chips floated detached between two cards. Now the tabs box is a ZERO-width, out-of-flow
           anchor on the boundary (the cancelled gap keeps the two cells exactly where a plain board draws them) and the chips hang off the BASE card, card-wide, tucked 8px
           behind it: THEIR chips stand on its top edge (away from the midline), MINE hang from its bottom edge. MEASURED (900x600 / 1024x640 / 1100x680, ExtremeBoard_2P): the tabs box
           is the column's content box (stretch); the cells (98px tall) are centred in it; a base cell is (lane - 6px) / 2 wide and its art 5px wider, 0.766 x the cell tall; THEIR art
           starts 1px above the cell, MINE 14px below it (the health bar sits above my card, below theirs). So both anchors are measured from the box's CENTRE. */
        .swu-center-col-top > .swu-base-tabs, .swu-center-col-bot > .swu-base-tabs {
            flex: 0 0 0; width: 0; min-width: 0; margin: 0 0 0 -6px; padding: 0; align-self: stretch; position: relative; overflow: visible; display: block;
            --swu-tab-w: calc((var(--swu-center-w) - 6px) / 2 + 5px);
            --swu-tab-h: 15px;
        }
        .swu-center-col-top > .swu-base-tabs > .swu-base-tab, .swu-center-col-bot > .swu-base-tabs > .swu-base-tab {
            position: absolute; left: 5px; margin: 0; width: var(--swu-tab-w); height: var(--swu-tab-h); padding: 0 3px; box-sizing: border-box;
            display: flex; align-items: center; justify-content: center; gap: 4px;
            font-size: 8.5px; line-height: 1; letter-spacing: 0.07em;
            overflow: hidden; text-overflow: clip;
            clip-path: polygon(4px 0, calc(100% - 4px) 0, 100% 4px, 100% calc(100% - 4px), calc(100% - 4px) 100%, 4px 100%, 0 calc(100% - 4px), 0 4px);
        }
        .swu-center-col-top > .swu-base-tabs > .swu-base-tab::before, .swu-center-col-bot > .swu-base-tabs > .swu-base-tab::before {
            inset: 1px; background: #151b23;
            clip-path: polygon(3.4px 0, calc(100% - 3.4px) 0, 100% 3.4px, 100% calc(100% - 3.4px), calc(100% - 3.4px) 100%, 3.4px 100%, 0 calc(100% - 3.4px), 0 3.4px);
        }
        /* flat steel (Fortified) / muted amber outline (Arrested): rim + label carry the colour over a dark plane, no glow; the Initiative chip stays the only solid gold */
        .swu-center-col-top > .swu-base-tabs > .swu-base-tab-fort, .swu-center-col-bot > .swu-base-tabs > .swu-base-tab-fort { background: rgba(170,180,194,0.62); color: rgba(206,214,226,0.96); text-shadow: none; }
        .swu-center-col-top > .swu-base-tabs > .swu-base-tab-arrest, .swu-center-col-bot > .swu-base-tabs > .swu-base-tab-arrest { background: rgba(214,168,72,0.70); color: rgba(232,190,100,0.98); text-shadow: none; }
        .swu-center-col-top > .swu-base-tabs > .swu-base-tab-fort:hover, .swu-center-col-bot > .swu-base-tabs > .swu-base-tab-fort:hover,
        .swu-center-col-top > .swu-base-tabs > .swu-base-tab-arrest:hover, .swu-center-col-bot > .swu-base-tabs > .swu-base-tab-arrest:hover { color: #fff; }
        .swu-base-tabs > .swu-base-tab .swu-base-tab-n { font-size: 9px; }
        /* THEIR chips: first one standing on the card's top edge, the second above it */
        .swu-center-col-top > .swu-base-tabs > .swu-base-tab:nth-child(1) { bottom: calc(50% + 56px); }
        .swu-center-col-top > .swu-base-tabs > .swu-base-tab:nth-child(2) { bottom: calc(50% + 56px + var(--swu-tab-h) - 1px); }
        /* MY chips: hanging from the card's bottom edge (centre - 49 + 14 + art height, minus the 8px tuck) */
        .swu-center-col-bot > .swu-base-tabs > .swu-base-tab:nth-child(1) { top: calc(50% - 43px + 0.383 * (var(--swu-center-w) - 6px)); }
        .swu-center-col-bot > .swu-base-tabs > .swu-base-tab:nth-child(2) { top: calc(50% - 43px + 0.383 * (var(--swu-center-w) - 6px) + var(--swu-tab-h) - 1px); }

        .swu-init-pass {
            flex-direction: row; flex-wrap: wrap; justify-content: center;
            gap: 3px; width: var(--swu-center-w);
        }
        /* Two per row, matching the card pair above. */
        .swu-init-pass-btn {
            flex: 0 0 calc(50% - 3px); width: auto; white-space: nowrap;
            padding: 0.3em 0.4em; letter-spacing: 0.06em;
        }
    }

    /* ── Short-but-not-tiny boards: cap the STACKED lane so it clears the pass cluster ─────
       Above the 680px breakpoint the centre lane is STACKED — base and leader are two card
       rows per half — while the initiative/pass cluster is anchored just above the hand. The
       lane grows from the midline downward, the cluster grows from the hand upward, and
       between roughly 680px and 840px tall they meet: KEEP INITIATIVE / PASS landed ON the
       leader card (reported at 1920x1080 @130% zoom, i.e. a 1477x831 viewport).

       CalculateCardSize()'s height clamp does not catch this. Its budget is solved for the
       SIDE-BY-SIDE lane below 680px — one card row per half, 45px reserved — so in this band
       it allows a card size the stacked lane cannot fit. Rather than shrink --swu-cardsize
       (which would shrink the arenas and the hand too, for a problem that is only in the
       centre lane), cap the LANE: leader/base art fills the column width, so a narrower lane
       is a shorter lane. The arenas re-flow around it for free and actually gain width, since
       --swu-col-w / --swu-center-left / --swu-ground-left all derive from --swu-center-w.
       (The formula itself is below the ⚠ note — it is measured now, not guessed.)

       --swu-pass-reserve-h is MEASURED and published by GameLayoutShared's syncCardSizeVar,
       not guessed: the button font is a vw clamp, so a hardcoded height would be wrong on wide
       screens and would rot the moment the buttons are restyled — which is exactly how the
       45px/680px budget above went stale. The fallback matches a 9px-font cluster.

       Scoped to min-height:681px so it never fights the side-by-side lane below, whose
       geometry (one card row, two cards wide) this formula does not describe. */
    /* ⚠ 2026-10-29: the guessed "2 * cardH + 26px, cardH ~ 0.68 * lane" went stale once the base
       health bar moved to the midline side (and the leader art renders a little taller than 0.68 *
       lane): KEEP INITIATIVE covered the bottom ~20px of the leader at EVERY desktop size — 1536x738
       (bug report), 1477x831 and 1920x1080 alike — in all three engines. The lane's shape is now
       MEASURED by GameLayoutShared's syncLaneCapVars, as the pass reserve already was:
           stack = --swu-lane-fixed-h + --swu-lane-k * lane      (from the lane's top, midline + 4px)
           stack <= (100vh - hand band - pass reserve) - (50vh + 4px) - 6px clearance
           lane  <= (50vh - 10px - hand band - pass reserve - fixed) / k
       The fallbacks are the values measured on a plain board (no Fortified/Arrested tab).
       FLOOR (owner, 2026-10-29): never narrower than 92px — the width a "FORTIFIED 3" / "ARRESTED 2" tab
       label needs (91.6px measured in all three engines; the tab spans the lane). Below that the labels
       clip and the art stops reading, which is worse than the cluster touching the leader's bottom edge.
       Only short boards reach it, and only with a tall stack or cluster. Measured at 1536x738: a plain or
       one-tab 2-player board stays clear. A 2-player base with BOTH tabs overlaps by ~14px, and Twin Suns
       with three or four counter rows by up to ~38px. Check: DevTools/ui-harness/swusim-center-lane-xbrowser.mjs */
    @media (min-height: 681px) {
        :root {
            --swu-center-w: min(var(--swu-center-w-raw), max(92px, calc(
                (50vh - var(--swu-hud-top) / 2 - 10px - var(--swu-hand-band-h) - var(--swu-pass-reserve-h, 94px) - var(--swu-lane-fixed-h, 40px))
                / var(--swu-lane-k, 1.45))));
        }
    }

    /* ══ THE LOG & CHAT TRAY (gameboard redesign, Stage 1 — owner rulings 2026-12-14/17) ══════════════════════
       The log/chat COLUMN comes off the board. #swuSidebar shrinks to a floating HUD (Undo, settings, a chat
       button, Round/Phase) at the top right; Last Played + the log + the composer live in #swuTray, a pop-out
       opened from the chat button. Its Dock button puts today's column back (html.swu-docked; remembered per
       browser in localStorage 'swuTrayDocked').
       ⚠ Every width (the top bar is the only HUD; the old <=800px floating-chat mode is gone). Docked below 800px keeps #swuSidebar hidden, as before.
       ⚠ html.swu-tray-mode is set by an inline script right after the markup, BEFORE first paint, so a
         returning player never sees the column flash. With JS off the board is simply today's column.
       ⚠ --swu-sidebar-w goes to 0 in tray mode so every `right: calc(var(--swu-sidebar-w) + …)` anchor on the
         board reclaims the column's width; the HUD floats OVER the table at the top right instead. */
    /* ── Turn pointer (redesign): a glowing triangle in the ACTIVE player's base colour, on the centre-line side
       of their base, pointing at it. The colour is read off the base's own health bar (--hb-c), so the two can
       never disagree. Pure presentation; the engine's turn-edge glow is untouched. */
    .swu-turn-ptr {
        position: absolute; left: 50%; width: 46px; height: 13px; margin-left: -23px; display: none;
        pointer-events: none; z-index: 5; --ptr-c: #c9ced6;
        background: linear-gradient(180deg, color-mix(in oklab, var(--ptr-c) 55%, white), var(--ptr-c));
        filter: drop-shadow(0 0 5px var(--ptr-c)) drop-shadow(0 0 12px var(--ptr-c));
    }
    .swu-turn-ptr.is-on { display: block; }
    .swu-turn-ptr-bot { top: -17px; clip-path: polygon(0 0, 100% 0, 50% 100%); }     /* above my base, pointing DOWN at it */
    .swu-turn-ptr-top { bottom: -17px; clip-path: polygon(50% 0, 100% 100%, 0 100%); } /* below their base, pointing UP at it */
    body.swu-board-calm .swu-turn-ptr { filter: none; }
    #swuChatBtn, #swuTrayHead { display: none; }
    @media all {   /* every width; html.swu-trayui is set permanently by the script after #swuTray */
        html.swu-tray-mode.swu-trayui { --swu-sidebar-w: 0px; --swu-hud-w: 276px; --swu-hud-r: 16px; }
        html.swu-tray-mode.swu-trayui #swuSidebar {
            top: 12px; right: var(--swu-hud-r); bottom: auto; width: var(--swu-hud-w); height: auto;
        }
        html.swu-tray-mode.swu-trayui #swuSidebarHeader { padding: 10px 12px 8px; }
        html.swu-tray-mode.swu-trayui #swuSidebarHeader .swu-header-right { gap: 8px; justify-content: flex-start; }
        html.swu-tray-mode.swu-trayui #swuSidebarHeader .swu-gear-btn { font-size: 30px; margin-left: auto; }
        html.swu-tray-mode.swu-trayui #swuSidebar .swu-round-phase-row { padding: 8px 12px 8px calc(10px + var(--pa-cut) - 6px); border-bottom: 0; }
        html.swu-tray-mode.swu-trayui #swuChatBtn {
            display: inline-flex; align-items: center; justify-content: center; position: relative;
            width: 34px; height: 30px; padding: 0; cursor: pointer;
            color: var(--swu-log-default, #cfd6df);
            background: linear-gradient(180deg, rgba(60,70,84,0.85), rgba(34,41,51,0.92));
            border: 1px solid var(--pa-line, rgba(196,208,220,0.25)); border-radius: 4px;
        }
        html.swu-tray-mode.swu-trayui #swuChatBtn:hover, html.swu-tray-mode.swu-trayui #swuChatBtn[aria-expanded="true"] {
            color: #f2d98f; border-color: rgba(200,151,30,0.7);
        }
        html.swu-tray-mode.swu-trayui #swuChatBtn svg { width: 17px; height: 17px; fill: none; stroke: currentColor; stroke-width: 1.8; }
        /* Unread badge: STEEL (not gold/red), and it counts CHAT only — log lines never bump it. */
        #swuChatBadge {
            position: absolute; top: -7px; right: -7px; min-width: 17px; height: 17px; padding: 0 4px;
            box-sizing: border-box; border-radius: 9px; font: 700 10px/17px var(--swu-font-label);
            text-align: center; color: #0b0f14; background: #aebccd; box-shadow: 0 0 0 2px rgba(11,15,20,0.9);
        }
        #swuChatBadge[hidden] { display: none; }

        /* The tray itself — over the board, not beside it: nothing underneath reflows when it opens. */
        html.swu-tray-mode.swu-trayui #swuTray {
            position: fixed; z-index: 37;
            right: var(--swu-hud-r); width: 360px; max-width: calc(100vw - 2 * var(--swu-hud-r));
            top: calc(var(--swu-hud-bottom, 150px) + 8px);
            bottom: calc(var(--swu-hand-band-h) + 16px);
            display: flex; flex-direction: column; min-height: 0;
            animation: swuTrayIn 180ms ease-out;
        }
        html.swu-tray-mode.swu-trayui #swuTray:not(.is-open) { display: none; }
        @keyframes swuTrayIn { from { opacity: 0; transform: translateX(14px); } to { opacity: 1; transform: none; } }
        @media (prefers-reduced-motion: reduce) { html.swu-tray-mode.swu-trayui #swuTray { animation: none; } }
        html.swu-tray-mode.swu-trayui #swuTray > * { flex: none; }
        html.swu-tray-mode.swu-trayui #swuTray #swuLogPanel { flex: 1 1 auto; min-height: 0; }
        html.swu-tray-mode.swu-trayui #swuTray { --pa-glass: linear-gradient(165deg, rgba(26,32,41,0.97) 0%, rgba(8,12,18,0.98) 100%); }
        html.swu-tray-mode.swu-trayui #swuTray::before { backdrop-filter: none; -webkit-backdrop-filter: none; }
        html.swu-tray-mode.swu-trayui #swuTrayHead {
            display: flex; align-items: center; gap: 6px;
            padding: 10px 10px 8px calc(10px + var(--pa-cut) - 6px); border-bottom: 1px solid var(--pa-line);
        }
        .swu-tray-title { margin-right: auto; font: 700 13px/1 var(--swu-font-label); letter-spacing: 0.14em; text-transform: uppercase; color: #dde4ec; }
        .swu-tray-btn, .swu-tray-tab {
            font: 700 10px/1 var(--swu-font-label); letter-spacing: 0.12em; text-transform: uppercase; cursor: pointer;
            padding: 6px 9px; color: #b9c4d1; border-radius: 4px;
            background: linear-gradient(180deg, rgba(60,70,84,0.7), rgba(34,41,51,0.85)); border: 1px solid var(--pa-line, rgba(196,208,220,0.25));
        }
        .swu-tray-btn:hover, .swu-tray-tab:hover { color: #f2d98f; }
        /* The ACTIVE tab: steel plane, gold rim, gold-hi ink — the homepage's active-tab treatment. */
        .swu-tray-tab[aria-selected="true"] { color: #f2d98f; border-color: rgba(200,151,30,0.75); background: linear-gradient(180deg, rgba(86,74,40,0.55), rgba(44,40,28,0.8)); }
        #swuTrayTabs { display: none; gap: 6px; padding: 8px 10px 4px calc(10px + var(--pa-cut) - 6px); }
        html.swu-tray-mode.swu-trayui #swuTrayTabs { display: flex; }
        /* Filters: rows are either chat (.swu-log-CHAT) or log; the panel's data-filter hides the other kind. */
        #swuLogPanel[data-filter="chat"] > .swu-log-entry:not(.swu-log-CHAT) { display: none; }
        #swuLogPanel[data-filter="log"]  > .swu-log-CHAT { display: none; }
        /* Docked: the tray is a child of #swuSidebar again and the column is today's — hide the tray-only chrome. */
    }
    html.swu-docked #swuChatBtn, html.swu-docked #swuTrayTabs { display: none !important; }
    /* Docked: the column is today's, plus ONE strip carrying Undock (the only way back to the tray). */
    html.swu-docked #swuTrayHead { display: flex; justify-content: flex-end; padding: 6px 10px 0; }
    html.swu-docked #swuTrayHead .swu-tray-title, html.swu-docked #swuTrayClose { display: none; }
    html.swu-docked #swuTray #swuLogPanel { flex: 1 1 auto; min-height: 0; }
    #swuTray { display: contents; }
</style>
<style id="swuBandsCss">
/* ═══════════ SEAT BANDS (desktop, 2P) — the gameboard redesign's three-line bands ═══════════════════════════════
   YOUR band, bottom edge up:  [Purge ‖ Discard · Deck] │ HAND │ [Initiative][Pass]      (line 3)
                               [Name · initiative chip]                                   (line 2)
                               [You · Resources · Credits]                                (line 1)
   The opponent's band is YOURS MIRRORED top to bottom (their piles at the very top, their line 1 against the arena).
   Everything already exists as a position:fixed element, so the bands are made by RE-HOMING those elements with CSS
   rather than renaming them (GameLayoutShared addresses them all by id). Scoped to >800px: the narrow layout keeps
   today's arrangement untouched. ⚠ These rules come AFTER the base block on purpose — `html #id` outranks `#id`. */
.swu-band-who, .swu-band-role, .swu-band-meters { display: none; }   /* band-only furniture: absent below 801px */
@media all {   /* every width (owner 2026-12-24: 'the top band in all widths': the iPad Mini at 744px showed the legacy pile row + init hex; this block used to be (min-width: 801px)) */
    :root {
        --swu-band-block-h:   50px;                                           /* owner 2026-12-18: the left cluster is a 2-line block (25px lines): [Credits chip · pips X/Y] / [name · Initiative chip · pips continued], above the piles line */
        --swu-hand-bottom-gap: max(22px, calc(var(--swu-cardsize, 80px) * 0.1));   /* the band's inset from the mat's edge (the mat floats 8px off the screen edge) */
        --swu-band-pad:       76px;                                           /* from the viewport edge: 24px mat inset + 52px, which keeps a pile's corner inside the mat's 64px round */
        --swu-band-pile-gap:  12px;
        /* The left cluster is name row + piles; it is never shorter than the hand. */
        --swu-band-body-h:    max(var(--swu-hand-h), calc(var(--swu-pile-h) + 6px));   /* was +36px: the name row left line 2 for line 1 (owner 2026-12-18) */
        /* The merged name / resources line now sits beside the HAND's left edge (not above its body), so the hand starts to the right of whichever is wider: the piles or the line.
           --swu-band-line-w = the line's widest measured width (their band, gold chip, 'Resources' word shown): 338px; the small-window block drops the word -> 223px. +2px slack. */
        --swu-band-line-w:    340px;   /* the 2-line block's width (credits chip / name chip column + the pips area); the hand starts to its right */
        --swu-band-left-w:    max(calc(var(--swu-pile-w) * 3 + var(--swu-band-pile-gap) * 2 + var(--swu-band-pad) + 18px), calc(var(--swu-band-pad) + var(--swu-band-line-w) + 6px));
        --swu-band-btn-w:     clamp(76px, calc(var(--swu-cardsize, 80px) * 1.0), 112px);   /* was clamp(104px, 1.45×, 168px) — owner 2026-12-18: narrower */
        --swu-band-right-w:   calc(var(--swu-band-btn-w) + var(--swu-band-pad) + 16px);   /* ONE column of buttons (owner 2026-12-19); the Plan/Blast game widens it, below */
        --swu-opp-right-w:    var(--swu-band-right-w);
        --swu-hand-w:         calc(100vw - var(--swu-sidebar-w) - var(--swu-band-left-w) - var(--swu-band-right-w));
        /* Owner 2026-12-23 ("scoot the hand to the left"): MY hand's left edge. --swu-band-left-w reserves the cluster's top lines at their worst case (22 Credits + 15 resources: they reach x=403-416),
           but the fanned hand's leftmost cards sit LOW (tucked + arc drop), under those lines, beside the PILES row (which ends ~120px before the old edge). So the hand may start just right of the piles:
           --swu-hand-left-min = pad + 3 piles + 2 gaps + 14px (306px at 1920x1080, 270-301px smaller). A TALLER fan reaches up into the lines' y-band, so past a fan card height of ~215px the edge slides back
           toward --swu-band-left-w: + 1.5px per extra px of card height, capped at --swu-band-left-w (measured with the worst-case fixture: first collision-free left edge was 306 @ card 217px, 336 @ 236,
           376 @ 273, 416 @ 309; this line is at or right of every one of them). --swu-fan-card-h is defined on html.swu-hand-fan (same element); 0px fallback = the min. Everything else
           (opponent hand, band width) keeps --swu-band-left-w. */
        --swu-hand-left-min:  calc(var(--swu-pile-w) * 3 + var(--swu-band-pile-gap) * 2 + var(--swu-band-pad) + 14px);
        --swu-hand-left:      clamp(var(--swu-hand-left-min), calc(var(--swu-hand-left-min) + 1.5 * (var(--swu-fan-card-h, 0px) - 215px)), var(--swu-band-left-w));
        --swu-hand-w-my:      calc(100vw - var(--swu-sidebar-w) - var(--swu-hand-left) - var(--swu-band-right-w));
        /* What BOTTOM-anchored things clear (arena, resource panel, tray) now includes line 1. */
        /* Owner 2026-12-18: the merged name / resources line sits DIRECTLY above the piles (--swu-band-line-gap), beside the hand, not above the hand's whole body — so the band
           reserves max(hand body, piles + gap + line) instead of body + line: the line's 30px is returned to the board on both halves (the hand is the taller of the two at every size). */
        --swu-band-line-gap:  7px;
        --swu-hand-band-h:    calc(max(var(--swu-band-body-h), calc(var(--swu-pile-h) + var(--swu-band-line-gap) + var(--swu-band-block-h))) + var(--swu-hand-bottom-gap));
        --swu-pass-reserve:   0px;                                            /* Initiative/Pass left the centre lane */
    }
    /* …and the lane-cap JS publishes --swu-pass-reserve-h INLINE on <html>; an !important author rule beats it. */
    html { --swu-pass-reserve-h: 0px !important; }
    html.swu-tray-mode { --swu-opp-right-w: calc(var(--swu-hud-w) + var(--swu-hud-r) + 16px); }   /* their band stands clear of the HUD */

    /* The arenas, centre lane and frames start BELOW the opponent's whole band (their line 1 included). */
    .swu-arena-bg      { top: calc(var(--swu-hand-band-h) + var(--swu-arena-margin) + var(--swu-hud-top)); }
    .swu-arena-col-top { top: calc(var(--swu-hand-band-h) + var(--swu-arena-margin) + var(--swu-hud-top) - var(--swu-rot-bleed)); }
    .swu-center-col-top { top: calc(var(--swu-hand-band-h) + var(--swu-hud-top)); }

    /* ── Hands ── */
    html #myHandSlot    { right: calc(var(--swu-sidebar-w) + var(--swu-band-right-w)); width: var(--swu-hand-w-my); }
    html #theirHandSlot { top: calc(var(--swu-hand-bottom-gap) + var(--swu-hud-top)); right: calc(var(--swu-sidebar-w) + var(--swu-opp-right-w));
                          width: calc(100vw - var(--swu-sidebar-w) - var(--swu-band-left-w) - var(--swu-opp-right-w)); }

    /* ── LINE 3, left: Purge ‖ Discard · Deck. Row-reverse because the DOM order is Deck, Discard, Purged. ── */
    html #myPileRow, html #theirPileRow {
        left: var(--swu-band-pad); right: auto; height: var(--swu-pile-h);
        flex-direction: row-reverse; gap: var(--swu-band-pile-gap); align-items: stretch;
    }
    html #myPileRow    { bottom: var(--swu-hand-bottom-gap); top: auto; }
    html #theirPileRow { top: calc(var(--swu-hand-bottom-gap) + var(--swu-hud-top)); bottom: auto; }
    /* The pile IS its card: no labels. An empty pile keeps its slot — a dashed well and a 0 — so nothing shifts. */
    #myPileRow .swu-pile-label, #theirPileRow .swu-pile-label { display: none; }
    #myPileRow .swu-pile:not(:has(img)), #theirPileRow .swu-pile:not(:has(img)) {
        border: 1px dashed rgba(196, 208, 220, 0.30); background: rgba(6, 9, 13, 0.35);
    }
    /* No card stack on the Deck: the Core renderer wraps a multi-card pile in .tcg-single-zone-stack and adds up to 8
       offset, empty aria-hidden layer spans plus right/bottom padding to hold them. In the bands the pile is JUST its
       card (the count badge carries the size), so drop the layers and the padding. The wrapper's top/left pin above
       is unaffected. !important because the renderer writes the padding inline. */
    #myPileRow .tcg-single-zone-stack, #theirPileRow .tcg-single-zone-stack { padding: 0 !important; }
    #myPileRow .tcg-single-zone-stack > span[aria-hidden="true"],
    #theirPileRow .tcg-single-zone-stack > span[aria-hidden="true"] { display: none !important; }
    /* Exile / Purge glow: the out-of-play pile (3rd in DOM) gets a cool white aura matching its white line, so the
       zone reads as "removed from the game". Outer glow only, so the card art and its count badge stay crisp. */
    #myPileRow .swu-pile:nth-child(3), #theirPileRow .swu-pile:nth-child(3) {
        box-shadow: 0 0 8px 1px rgba(220, 235, 255, 0.30), 0 0 20px 4px rgba(170, 205, 255, 0.16);
    }
    #myPileRow .swu-pile:nth-child(3):not(:has(img)), #theirPileRow .swu-pile:nth-child(3):not(:has(img)) {
        box-shadow: 0 0 6px 1px rgba(255, 255, 255, 0.14), inset 0 0 8px rgba(255, 255, 255, 0.06);
    }
    /* The purged card is DIMMED and sits BEHIND the same mist the Hidden status uses (smoke-overlay.webp, lifted
       brightness(1.2) like every image overlay): it is out of play, seen through fog. The overlay is the pile's ::before
       (an occupied pile has none: the 0 placeholder is for EMPTY piles only), above the art and below the count badge. */
    #myPileRow .swu-pile:nth-child(3) img, #theirPileRow .swu-pile:nth-child(3) img { filter: brightness(0.55) saturate(0.7); }
    #myPileRow .swu-pile:nth-child(3):has(img)::before, #theirPileRow .swu-pile:nth-child(3):has(img)::before {
        content: ""; position: absolute; inset: 0; z-index: 2; pointer-events: none; border-radius: 10px;
        background: url('./Assets/Overlays/smoke-overlay.webp') center / cover no-repeat; filter: brightness(1.2);
    }
    #myPileRow .swu-pile:nth-child(3) .counter-bubble, #theirPileRow .swu-pile:nth-child(3) .counter-bubble,
    #myPileRow .swu-pile:nth-child(3) .swu-pile-count, #theirPileRow .swu-pile:nth-child(3) .swu-pile-count { z-index: 3; }
    /* Purge is OUT OF PLAY: a solid WHITE line between it and the Discard, centred in the gap, the pile's full height. */
    #myPileRow .swu-pile:nth-child(3)::after, #theirPileRow .swu-pile:nth-child(3)::after {
        content: ""; position: absolute; top: 0; bottom: 0; width: 2px; background: #fff; pointer-events: none;
        right: calc(var(--swu-band-pile-gap) / -2 - 1px); z-index: 31;
    }
    /* Count badge: ON the card, centred, 6px off its bottom (owner: 4–8px). The deck's own badge, the engine's zone
       bubble (restyled through the renderer's --zone-count-* hooks), and a CSS "0" for an empty Discard / Purge. */
    #myPileRow .swu-pile, #theirPileRow .swu-pile {
        --zone-count-top: auto; --zone-count-bottom: 6px; --zone-count-left: 50%; --zone-count-right: auto;
        --zone-count-margin-right: 0px; --zone-count-transform: translateX(-50%);
        --zone-count-size: auto; --zone-count-radius: 0px; --zone-count-border-width: 0px;
        --zone-count-surface: rgba(6, 9, 13, 0.9); --zone-count-shadow: inset 0 0 0 1px rgba(196, 208, 220, 0.30);
        --zone-count-font-family: var(--swu-font-ui); --zone-count-font-size: 12px; --zone-count-font-weight: 700;
        --zone-count-line-height: 1.35; --zone-count-text: #eef2f6; --zone-count-text-shadow: none;
    }
    #myPileRow .counter-bubble, #theirPileRow .counter-bubble,
    #myPileRow .swu-pile-count, #theirPileRow .swu-pile-count,
    #myPileRow .swu-pile:nth-child(n+2):not(:has(img))::before, #theirPileRow .swu-pile:nth-child(n+2):not(:has(img))::before {
        zoom: 1; box-sizing: border-box; min-width: 28px; padding: 1px 6px; text-align: center; border-radius: 0; border: 0;
        font: 700 12px/1.35 var(--swu-font-ui); color: #eef2f6; letter-spacing: 0;
        background: rgba(6, 9, 13, 0.9); box-shadow: inset 0 0 0 1px rgba(196, 208, 220, 0.30);
        clip-path: polygon(4px 0, 100% 0, 100% calc(100% - 4px), calc(100% - 4px) 100%, 0 100%, 0 4px);
    }
    #myPileRow .swu-pile-count[hidden], #theirPileRow .swu-pile-count[hidden] { display: block; }   /* an empty deck still says 0 */
    #myPileRow .swu-pile:nth-child(n+2):not(:has(img))::before, #theirPileRow .swu-pile:nth-child(n+2):not(:has(img))::before {
        content: "0"; position: absolute; left: 50%; bottom: 6px; transform: translateX(-50%);
    }

    /* ── LINE 2, left: the name, and the initiative chip (or its ghost). ── */
    /* Owner 2026-12-18: the name + chip now live INSIDE the control band (line 1), on the same line as the resources and credits — no line 2. */
    .swu-band-who { display: flex; position: static; align-items: center; gap: 8px; flex: none; min-width: 0;
        height: 24px; max-width: calc(var(--swu-band-line-w) * 0.52); pointer-events: none; }
    .swu-band-name {
        order: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        font: 700 clamp(14px, 1.05vw, 19px)/1.05 var(--swu-font-label); letter-spacing: 0.045em; text-transform: uppercase;
        color: #eef2f6; text-shadow: 0 1px 6px rgba(0, 0, 0, 0.85);
    }
    .swu-band-noinit, .swu-band-who .swu-init-hex {
        height: 18px; box-sizing: border-box; display: inline-flex; align-items: center; flex: none;   /* was 22px: the chip is smaller so the meters fit beside it */
        clip-path: polygon(5px 0, 100% 0, 100% calc(100% - 5px), calc(100% - 5px) 100%, 0 100%, 0 5px);
    }
    .swu-band-noinit {
        order: 2; padding: 0 8px; font: 700 9px/1 var(--swu-font-label); letter-spacing: 0.12em; text-transform: uppercase;
        /* owner 2026-12-18: the OUTLINED chip when you don't hold it — a 1px steel rim (the ::before is the dark inner plane; clip-path would cut a border at the chamfers) */
        color: rgba(198, 208, 220, 0.75); background: rgba(170, 180, 194, 0.55); position: relative; isolation: isolate;
    }
    .swu-band-noinit::before {
        content: ''; position: absolute; inset: 1px; z-index: -1; background: rgba(12, 14, 18, 0.96);
        clip-path: polygon(4px 0, 100% 0, 100% calc(100% - 4px), calc(100% - 4px) 100%, 0 100%, 0 4px);
    }
    .swu-band-who:has(.swu-init-control) .swu-band-noinit { display: none; }
    /* The live token, restyled from the octagon into the band's chamfered chip. Gold ring = holds it; the fill rises when it is CLAIMED. */
    html .swu-band-who .swu-init-control { order: 2; width: auto; height: auto; flex-direction: row; gap: 0; }
    html .swu-band-who .swu-init-control.swu-init-control .swu-init-hex {   /* doubled class: outranks the shared .is-mine.is-claimed rim (0,4,0) !important */
        width: auto; padding: 1px; background: linear-gradient(180deg, #f2c67f, #d8a251) !important; filter: none;   /* owner 2026-12-18: GOLD when you hold it */
    }
    html .swu-band-who .swu-init-control #swuInitHexText {
        padding: 0 8px; background: linear-gradient(135deg, #f2c67f 0%, #d8a251 100%) !important;
        clip-path: polygon(4px 0, 100% 0, 100% calc(100% - 4px), calc(100% - 4px) 100%, 0 100%, 0 4px);
    }
    html .swu-band-who .swu-init-control .swu-init-fill { background: linear-gradient(180deg, #f2d98f, #c8971e) !important; }   /* !important: the shared .is-mine/.is-theirs fill rule (0,3,0) is !important and painted the claimed chip coral/green */
    html .swu-band-who .swu-init-control .swu-init-word { font: 700 9px/1 var(--swu-font-label); letter-spacing: 0.12em; color: #2a1c06; text-shadow: none; }
    html .swu-band-who .swu-init-control.is-claimed .swu-init-word { color: #2a1c06; }
    html .swu-band-who .swu-init-control.swu-init-control.is-takeable .swu-init-hex, html .swu-band-who .swu-init-control.swu-init-control.is-claimed .swu-init-hex { filter: none !important; }   /* no glow */

    /* ── LINE 3, right: [Initiative][Pass] (+ Plan / Blast when the game has them). The cluster left the centre lane. ── */
    html #swuPassControl {
        left: auto; right: calc(var(--swu-sidebar-w) + var(--swu-band-pad)); bottom: var(--swu-hand-bottom-gap);
        width: var(--swu-band-btn-w); height: var(--swu-hand-h);
        display: grid; grid-template-columns: 1fr; gap: 8px; align-content: center; align-items: center; --pc-rows: 2;
    }
    /* Owner 2026-12-19: the buttons are a STACK. Normal game: ONE column, Initiative over Pass. A game with the Plan / Blast counters (reserved slots, so nothing shifts) adds a SECOND column
       for them: col 1 = Initiative, Pass; col 2 = Blast, Plan, 4th. */
    html:has(#swuPassControl.has-counters) { --swu-band-right-w: calc(var(--swu-band-btn-w) * 2 + 8px + var(--swu-band-pad) + 16px); }
    html #swuPassControl.has-counters { width: calc(var(--swu-band-btn-w) * 2 + 8px); grid-template-columns: 1fr 1fr; --pc-rows: 3; }
    /* Owner 2026-12-19: all five buttons (Initiative / Pass / Blast / Plan / 4th) must fit the cluster's height, which is --swu-hand-h (80px at 900x600). Three rows + two 8px
       gaps: each button is at most (hand-h - 16px) / 3, never taller than its natural 31px, never under 20px. The vertical padding goes (the height is explicit; the label centres). */
    html #swuPassControl .swu-init-pass-btn { width: auto; min-width: 0; padding-block: 0; height: clamp(20px, calc((var(--swu-hand-h) - 8px * (var(--pc-rows) - 1)) / var(--pc-rows)), 36px); }
    #swuTakeInitBtn { grid-area: 1 / 1; }
    #swuPassBtn     { grid-area: 2 / 1; }
    #swuBlastBtn    { grid-area: 1 / 2; }
    #swuPlanBtn     { grid-area: 2 / 2; }
    #swuFourthBtn   { grid-area: 3 / 2; }
    #swuSwitchPlayerBtn { grid-column: 1 / -1; }
    /* Plan / Blast are CONTEXTUAL (as on the live board today) — in a game that has them their slot is RESERVED, so the band never shifts. */
    #swuPassControl.has-counters .swu-take-counter[hidden] { display: inline-block; visibility: hidden; }
    /* Their band has no buttons: the HUD owns that corner. */

    /* ── LINE 1: You · Resources · Credits (theirs mirrored: Opponent · …, against the arena). ── */
    /* Owner 2026-12-18: the band is a 2-LINE block above the piles: [Credits chip + word · resource pips and X/Y RESOURCES] over [name · Initiative chip · the pips' continuation]. The pips WRAP ON WIDTH
       (the script below splits them between the two cells), the Credits are ONE gold chip with the count. Yours: credits line on top, name line against the piles; theirs is mirrored top-to-bottom. */
    html .swu-control-band {
        left: var(--swu-band-pad); right: auto; width: var(--swu-band-line-w); max-width: calc(100vw - var(--swu-sidebar-w) - var(--swu-band-pad) * 2);
        height: var(--swu-band-block-h); padding: 0; gap: 0 12px;
        display: grid; grid-template-columns: minmax(0, max-content) minmax(0, 1fr); grid-template-rows: 1fr 1fr; align-items: center; justify-items: start;
    }
    html .swu-control-band.is-bottom { grid-template-areas: "credit res1" "who res2"; }
    html .swu-control-band.is-top    { grid-template-areas: "who res2" "credit res1"; }
    html .swu-control-band .swu-res-badge, html .swu-control-band .swu-res-badge-btn, html .swu-control-band .swu-band-meters { display: contents; }
    html .swu-control-band .swu-band-who { grid-area: who; }
    .swu-band-credit { grid-area: credit; display: flex; align-items: center; gap: 6px; }
    .swu-band-res1, .swu-band-res2 { display: flex; align-items: center; gap: 8px; min-width: 0; width: 100%; overflow: hidden; }
    .swu-band-res1 { grid-area: res1; }
    .swu-band-res2 { grid-area: res2; }
    /* the Credits chip: one GOLD chip (the Initiative holder chip's gold family), the count inside — a Credit is spent, never tapped, so there is no ready / exhausted state */
    .swu-band-chip {
        display: inline-flex; align-items: center; justify-content: center; height: 20px; min-width: 28px; box-sizing: border-box; padding: 0 9px;
        font: 700 13px/1 var(--swu-font-label); color: #2a1c06; background: linear-gradient(135deg, #f2c67f 0%, #d8a251 100%); text-shadow: none;
        clip-path: polygon(5px 0, 100% 0, 100% calc(100% - 5px), calc(100% - 5px) 100%, 0 100%, 0 5px);
    }
    html .swu-control-band.is-bottom { bottom: calc(var(--swu-hand-bottom-gap) + var(--swu-pile-h) + var(--swu-band-line-gap)); top: auto; }
    html .swu-control-band.is-top    { top:    calc(var(--swu-hand-bottom-gap) + var(--swu-pile-h) + var(--swu-band-line-gap) + var(--swu-hud-top)); bottom: auto; }
    /* Owner 2026-12-18: YOU / OPPONENT labels are gone on the 2P desktop bands (the 3P/4P table keeps its own). */
    .swu-band-role { display: none; font: 700 10px/1 var(--swu-font-label); letter-spacing: 0.185em; text-transform: uppercase;
        color: rgba(198, 208, 220, 0.62); text-shadow: 0 1px 4px rgba(0, 0, 0, 0.85); }
    html .swu-res-badge { margin-left: 0; height: auto; }
    html .swu-res-badge-btn { flex-direction: row; gap: 0; padding: 3px 8px; font: inherit; }
    html .swu-res-badge-btn .swu-res-img, html .swu-res-badge-btn #swuMyResCount, html .swu-res-badge-btn #swuTheirResCount { display: none; }
    .swu-band-meters { display: flex; align-items: center; gap: 18px; }
    .swu-band-pips { display: flex; align-items: center; gap: 8px; }
    .swu-band-pipsrow { display: flex; gap: 3px; }
    .swu-band-pipsrow i {
        display: block; width: 10px; height: 16px; background: rgba(196, 208, 220, 0.14);
        clip-path: polygon(3px 0, 100% 0, 100% calc(100% - 3px), calc(100% - 3px) 100%, 0 100%, 0 3px);
    }
    .swu-band-pipsrow i.on { background: linear-gradient(180deg, #dce6f2, #94a2b2); }
    .swu-band-pips--credit .swu-band-pipsrow i.on { background: linear-gradient(180deg, #f2d98f, #c8971e); }
    .swu-band-pipsn { font: 700 10px/1 var(--swu-font-label); letter-spacing: 0.185em; text-transform: uppercase;
        color: rgba(198, 208, 220, 0.62); text-shadow: 0 1px 4px rgba(0, 0, 0, 0.85); white-space: nowrap; }
    .swu-band-pipsn b { font-size: 15px; letter-spacing: 0; color: #eef2f6; }
    .swu-band-pips--credit .swu-band-pipsn b { color: #f2d98f; }
    html #myResourcesSlot { left: var(--swu-band-pad); }
}
/* Small windows (the 900x600 'potato laptop', owner 2026-12-18): the resources graphic ran into the leader/base column and read cramped — smaller pips, tighter label, more air to the label before it. */
@media (max-width: 1100px), (max-height: 700px) {
    .swu-band-meters { gap: 12px; }
    .swu-band-pips { gap: 6px; }
    .swu-band-pipsrow { gap: 2px; }
    .swu-band-pipsrow i { width: 7px; height: 12px; clip-path: polygon(2px 0, 100% 0, 100% calc(100% - 2px), calc(100% - 2px) 100%, 0 100%, 0 2px); }
    :root { --swu-band-line-w: 240px; }
    .swu-band-pipsn { font-size: 9px; letter-spacing: 0.1em; }
    .swu-band-pipsw:not(.swu-band-credw) { display: none; }   /* small windows: '5/5' and the pips say it — the word 'Resources' goes so the line stays inside the left cluster; the word 'Credits' STAYS (owner 2026-12-19: it disappeared and was missed; the credits sit on their own line now) */
    .swu-band-pipsn b { font-size: 13px; }
    .swu-control-band { gap: 16px; }
}
</style>
<style id="swuHudBarCss">
/* ═══════════ TOP-BAR HUD (owner 2026-12-18; permanent 2026-12-19) ═════════════════════════════════════════════
   The 2P desktop HUD is the 3P/4P table's slim top BAR (Round · Phase · House Rules ···· Undo ▾ · ⚙ · chat). It replaced the floating corner panel
   (the old ?swuHud=panel / localStorage swuHudBar switch and the fallback it guarded are gone). html.swu-hudbar is now set PERMANENTLY by the script after #swuTray, and
   html.swu-tray-mode (the tray is not docked) is what turns the bar on: docked = today's log/chat column, no bar, --swu-hud-top 0.
   The board makes room through --swu-hud-top (0px when docked), which the top-anchored rules above add in; the centre line moves down by half of it.
   Same ids as the corner panel, so every writer in GameLayoutShared is untouched. Every width. */
@media all {   /* every width (owner 2026-12-18) */
    html.swu-tray-mode.swu-hudbar { --swu-hud-top: 44px; --swu-opp-right-w: var(--swu-band-right-w); }   /* no corner panel to stand clear of */
    html.swu-tray-mode.swu-hudbar #swuSidebar {
        position: fixed; top: 0; left: 0; right: 0; bottom: auto; width: auto; height: var(--swu-hud-top); z-index: 60; margin: 0; padding: 0 12px; box-sizing: border-box;
        display: flex; flex-direction: row; align-items: center; gap: 12px; overflow: visible; clip-path: none;
        background: linear-gradient(180deg, rgba(16,21,29,0.98), rgba(8,12,18,0.96)); border: 0; border-bottom: 1px solid rgba(196,208,220,0.20); box-shadow: 0 4px 12px rgba(0,0,0,0.35);
    }
    html.swu-tray-mode.swu-hudbar #swuSidebar::before, html.swu-tray-mode.swu-hudbar #swuSidebar::after { display: none; }
    html.swu-tray-mode.swu-hudbar #swuSidebar .swu-round-phase-row { order: 0; display: flex; align-items: center; gap: 14px; margin: 0; padding: 0; border: 0; }
    html.swu-tray-mode.swu-hudbar #swuSidebarHeader { order: 1; margin-left: auto; flex: 0 0 auto; width: auto; padding: 0; border: 0; }
    html.swu-tray-mode.swu-hudbar #swuSidebarHeader .swu-header-right { flex: 0 0 auto; justify-content: flex-end; gap: 6px; }
    html.swu-tray-mode.swu-hudbar #swuSidebarHeader .swu-gear-btn { font-size: 30px; line-height: 1; margin-left: 0; padding: 0 2px; top: 0; }
    html.swu-tray-mode.swu-hudbar #swuChatBtn { width: 36px; height: 32px; margin: 0; }
    /* Scenario games only: the objective panel hangs under the bar instead of stretching it. */
    html.swu-tray-mode.swu-hudbar #swuSidebar > :not(#swuSidebarHeader):not(.swu-round-phase-row):not(#swuTray) { position: absolute; top: 100%; left: 12px; width: 276px; }
}
</style>

<!-- Board background + decorative -->
<div class="swu-board-bg"></div>
<div class="swu-playmat swu-playmat-top" style="display:none;"></div>
<div class="swu-playmat swu-playmat-bot" style="display:none;"></div>
<div class="swu-starfield"></div>
<!-- Whole-board vignette. AFTER the playmats/starfield so it shades them; its z-index (11) keeps it
     under every game layer, so cards and HUD stay at full contrast. -->
<div class="swu-vignette"></div>

<!-- Column separators -->
<div id="swuSepLeft"  class="swu-col-sep" style="left:var(--swu-center-left);"></div>
<div id="swuSepRight" class="swu-col-sep" style="left:var(--swu-ground-left);"></div>

<!-- Midline -->
<div class="swu-midline-bar"></div>


<!-- Phase track + initiative -->
<!--
<div id="swuMidbar" class="swu-midbar" style="top:calc(var(--swu-midline) - 22px);">
    <span class="swu-phase-step" data-phase-step="APS">Action</span>
    <span class="swu-phase-step" data-phase-step="MAIN">Action</span>
    <span class="swu-phase-step" data-phase-step="RGS">Regroup</span>
    <span class="swu-phase-step" data-phase-step="DRAW">Draw</span>
    <span class="swu-phase-step" data-phase-step="RES">Resource</span>
    <span class="swu-phase-step" data-phase-step="READY">Ready</span>
</div>
-->
<!-- Initiative hex now lives inside the hand-band control clusters below
     (#swuMyControlBand / #swuTheirControlBand); updateInitiative() reparents it. -->

<!-- Pass button — my side only, at the bottom of the center control cluster -->
<div id="swuPassControl" class="swu-init-pass is-idle">
    <!-- Take/Keep the Initiative — the action lives in YOUR controls, not on the token.
         updateInitiative() unhides it when legal (canTake) and sets the label Take vs Keep. -->
    <button id="swuTakeInitBtn" class="swu-init-pass-btn swu-take-init" title="Take the Initiative (I)" hidden
            onclick="event.stopPropagation(); window.swuTakeInitiative();"><span>Take Initiative</span></button>
    <button id="swuPassBtn" class="swu-init-pass-btn" title="Pass (Space)"><span>Pass</span></button>
    <!-- Twin Suns (Phase 4) counters — shown by updateInitiative() only when this seat may take each
         counter this round (blastAvailable / planAvailable); hidden entirely in 2-player games. -->
    <button id="swuBlastBtn" class="swu-init-pass-btn swu-take-counter" title="Take the Blast counter (1 damage to each enemy base)" hidden
            onclick="event.stopPropagation(); window.swuTakeBlastCounter();"><span>Blast</span></button>
    <button id="swuPlanBtn" class="swu-init-pass-btn swu-take-counter" title="Take the Plan counter (draw 1, bottom 1)" hidden
            onclick="event.stopPropagation(); window.swuTakePlanCounter();"><span>Plan</span></button>
    <!-- Twin Suns HOUSE RULE 4th counter (Take Credit / Take Restore) — updateInitiative() labels it from fourthKind and
         shows it only when fourthAvailable; absent entirely from games without the rule. -->
    <button id="swuFourthBtn" class="swu-init-pass-btn swu-take-counter" hidden
            onclick="event.stopPropagation(); window.swuTakeFourthCounter();"><span>Credit</span></button>
    <?php if (function_exists('SWUGameMode') && SWUGameMode() === 'hotseat'): ?>
    <!-- Hotseat: hand the device to the other player. Reloads this page as the other seat
         (shared authKey). Mirrors the test editor's swapPlayerBtn. -->
    <button id="swuSwitchPlayerBtn" class="swu-init-pass-btn" title="Switch Player (W)"
            onclick="event.stopPropagation(); window.swuSwitchPlayer();"><span>Switch Player</span></button>
    <?php endif; ?>
</div>

<?php if (function_exists('SWUGameMode') && SWUGameMode() === 'goldfish'): ?>
<!-- Goldfish ⚗ Practice menu — floating bottom-right popover of god-mode practice actions on YOUR
     (P1) board. Goldfish-only; CustomInput.php re-checks the mode, so the UI gate isn't relied on. -->
<div id="swuGfMenu">
    <div id="swuGfPanel">
        <div class="swu-gf-row">
            <span class="swu-gf-label">Base damage</span>
            <input id="swuGfBaseDmgInput" class="swu-gf-num" type="number" min="1" value="5">
            <button class="swu-gf-go" onclick="event.stopPropagation(); window.swuGfBaseDamage();">Apply</button>
        </div>
        <div class="swu-gf-row">
            <span class="swu-gf-label">Damage units</span>
            <input id="swuGfUnitDmgInput" class="swu-gf-num" type="number" min="1" value="3">
            <button class="swu-gf-go" onclick="event.stopPropagation(); window.swuGfDamageUnits();">Assign</button>
        </div>
        <div class="swu-gf-row">
            <span class="swu-gf-label">Defeat unit</span>
            <button class="swu-gf-go" onclick="event.stopPropagation(); window.swuGfDefeatUnit();">Choose</button>
        </div>
        <div class="swu-gf-row">
            <span class="swu-gf-label">Bounce unit</span>
            <button class="swu-gf-go" onclick="event.stopPropagation(); window.swuGfBounceUnit();">Choose</button>
        </div>
    </div>
    <button id="swuGfBtn" title="Goldfish practice tools" onclick="event.stopPropagation(); window.swuGfToggle();">⚗ Practice</button>
</div>
<style>
    #swuGfMenu { position: fixed; right: calc(var(--swu-sidebar-w, 0px) + 12px); bottom: 12px; z-index: 60;
                 display: flex; flex-direction: column; align-items: flex-end; gap: 6px; pointer-events: none; }
    #swuGfMenu > * { pointer-events: auto; }
    #swuGfBtn { background: rgba(60,120,60,0.85); color: #d7f7d7; border: 1px solid rgba(120,200,120,0.6);
                border-radius: 8px; padding: 6px 12px; font: 600 12px var(--swu-font-label); cursor: pointer;
                box-shadow: 0 2px 8px rgba(0,0,0,0.4); }
    #swuGfBtn:hover { background: rgba(75,140,75,0.95); }
    #swuGfPanel { display: none; flex-direction: column; gap: 6px; background: rgba(18,22,20,0.97);
                  border: 1px solid rgba(120,200,120,0.4); border-radius: 10px; padding: 10px;
                  box-shadow: 0 6px 20px rgba(0,0,0,0.5); min-width: 210px; }
    #swuGfPanel.is-open { display: flex; }
    .swu-gf-row { display: flex; align-items: center; gap: 6px; }
    .swu-gf-label { flex: 1 1 auto; color: rgba(255,255,255,0.85); font: 12px var(--swu-font-ui); white-space: nowrap; }
    .swu-gf-num { width: 48px; box-sizing: border-box; background: rgba(255,255,255,0.08); color: #fff;
                  border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 3px 5px; font: 12px var(--swu-font-ui); }
    .swu-gf-go { background: rgba(200,151,30,0.2); color: rgba(200,151,30,0.95); border: 1px solid rgba(200,151,30,0.4);
                 border-radius: 5px; padding: 4px 10px; font: 600 11px var(--swu-font-label); cursor: pointer; white-space: nowrap; }
    .swu-gf-go:hover { background: rgba(200,151,30,0.35); }
</style>
<?php endif; ?>
<!-- ═══════════════════ SPACE ARENA — LEFT COLUMN ══════════════════════════════ -->
<div id="spaceArenaBg" class="swu-arena-bg swu-arena-bg-space">
    <div class="swu-arena-glow" aria-hidden="true"></div>
    <div id="theirSpaceArenaSlot" class="swu-arena-col swu-arena-col-space swu-arena-col-top">
    </div>
    <div id="mySpaceArenaSlot" class="swu-arena-col swu-arena-col-space swu-arena-col-bot">
    </div>
</div>

<!-- ═══════════════════ GROUND ARENA — RIGHT COLUMN ═══════════════════════════ -->
<div id="groundArenaBg" class="swu-arena-bg swu-arena-bg-ground">
    <div class="swu-arena-glow" aria-hidden="true"></div>
    <div id="theirGroundArenaSlot" class="swu-arena-col swu-arena-col-ground swu-arena-col-top">
    </div>
    <div id="myGroundArenaSlot" class="swu-arena-col swu-arena-col-ground swu-arena-col-bot">
    </div>
</div>

<!-- ═══════════════════ CENTER — THEIR HALF (Leader top → Base nearest mid) ════ -->
<div class="swu-center-col swu-center-col-top">

    <!-- Their leader (further from midline) -->
    <div class="swu-leader-slot-wrap">
        <div id="theirLeaderSlot" class="swu-zone swu-center-inner"></div>
    </div>

    <!-- FORTIFIED / ARRESTED tabs — always on the LEADER side of the base, so on both halves the
         tab reads as hanging off the base rather than floating between two unrelated cards.
         Populated by swuRenderBaseTabs(); empty (and zero-height) when the base has neither. -->
    <div id="theirBaseTabs" class="swu-base-tabs"></div>

    <!-- Their base (closest to midline) -->
    <div class="swu-base-slot-wrap">
        <div id="theirBaseSlot" class="swu-zone swu-center-inner"></div>
        <!-- Base health bar: on the MIDLINE side of their base, so the two bars face each other across
             the middle (spec 2026-10-08). INSIDE the wrapper, not beside it: at max-height 680px the
             column becomes a row of flex:1 cells, and a sibling would turn into a third column.
             Populated by swuRenderBaseHealth(); empty (and hidden) with no base. -->
        <div id="theirBaseHealth" class="swu-base-health"></div>
        <i id="theirTurnPtr" class="swu-turn-ptr swu-turn-ptr-top" aria-hidden="true"></i>
    </div>

</div>

<!-- ═══════════════════ CENTER — MY HALF (Base nearest mid → Leader bottom) ════ -->
<div class="swu-center-col swu-center-col-bot">

    <!-- My base (closest to midline) -->
    <div class="swu-base-slot-wrap">
        <!-- Base health bar, ABOVE my base (see the mirror of this on their half) -->
        <i id="myTurnPtr" class="swu-turn-ptr swu-turn-ptr-bot" aria-hidden="true"></i>
        <div id="myBaseHealth" class="swu-base-health"></div>
        <div id="myBaseSlot" class="swu-zone swu-center-inner"></div>
    </div>

    <!-- FORTIFIED / ARRESTED tabs (see the mirror of this on their half) -->
    <div id="myBaseTabs" class="swu-base-tabs"></div>

    <!-- My leader (further from midline) -->
    <div class="swu-leader-slot-wrap">
        <div id="myLeaderSlot" class="swu-zone swu-center-inner"></div>
    </div>

</div>

<!-- ═══════════════════ PILE ROWS — bottom-right (mine) / top-right (theirs) ═══ -->
<div id="theirPileRow" class="swu-pile-row">
    <div class="swu-pile">
        <div class="swu-pile-label">Empty</div>
        <div id="theirDeckSlot"></div>
    </div>
    <div class="swu-pile">
        <div class="swu-pile-label">Discard</div>
        <div id="theirDiscardSlot"></div>
    </div>
    <div class="swu-pile">
        <div class="swu-pile-label">Purged</div>
        <div id="theirPurgedSlot"></div>
    </div>
</div>
<div id="myPileRow" class="swu-pile-row">
    <div class="swu-pile">
        <div class="swu-pile-label">Empty</div>
        <div id="myDeckSlot"></div>
    </div>
    <div class="swu-pile">
        <div class="swu-pile-label">Discard</div>
        <div id="myDiscardSlot"></div>
    </div>
    <div class="swu-pile">
        <div class="swu-pile-label">Purged</div>
        <div id="myPurgedSlot"></div>
    </div>
</div>

<!-- ═══════════════════ HAND-BAND CONTROL CLUSTERS (bottom-left / top-left) ═════
     Narrow per-side strip: initiative hex (left) ←space-between→ resource badge
     (right). The single init hex is reparented into the controlling band by
     updateInitiative(); the resource badge stays pinned right (margin-left:auto). -->
<!-- My control band — bottom-left, above my hand -->
<div id="swuMyControlBand" class="swu-control-band is-bottom">
    <span class="swu-band-role">You</span>
    <!-- Name + initiative chip share LINE 1 with the meters (owner 2026-12-18); updateInitiative() finds this by id -->
    <div id="swuMyWho" class="swu-band-who is-bottom"><span id="swuMyName" class="swu-band-name"></span><span class="swu-band-noinit">No Initiative</span></div>
    <!-- Initiative hex — default home; moves to the controlling side -->
    <div id="swuInitControl" class="swu-init-control">
        <div id="swuInitHex" class="swu-init-hex" title="Initiative">
            <span id="swuInitHexText"><span class="swu-init-fill"></span><span class="swu-init-word">Initiative</span></span>
        </div>
    </div>
    <!-- My resources badge -->
    <div id="swuMyResBadge" class="swu-res-badge" data-motion-anchor="myResources-0">
        <div class="swu-res-badge-btn is-clickable"
             title="Click to view your resources" onclick="swuToggleMyResources()">
            <img class="swu-res-img" src="./Assets/Icons/swusim-resource-badge.webp" alt="Resources">
            <span id="swuMyResCount">0/0</span>
        </div>
    </div>
</div>

<!-- Their control band — top-left, below their hand -->
<div id="swuTheirControlBand" class="swu-control-band is-top">
    <span class="swu-band-role">Opponent</span>
    <div id="swuTheirWho" class="swu-band-who is-top"><span id="swuTheirName" class="swu-band-name"></span><span class="swu-band-noinit">No Initiative</span></div>
    <!-- Opponent resources badge -->
    <div id="swuTheirResBadge" class="swu-res-badge" data-motion-anchor="theirResources-0">
        <div class="swu-res-badge-btn" title="Opponent resources (hidden)">
            <img class="swu-res-img" src="./Assets/Icons/swusim-resource-badge.webp" alt="Resources">
            <span id="swuTheirResCount">0/0</span>
        </div>
    </div>
</div>

<!-- Seat bands, line 2: the player's NAME, and the initiative chip beside it (updateInitiative() reparents the token here on
     the desktop layout). "No Initiative" is the ghost chip shown whenever the token is on the other side. >800px only. -->

<!-- Twin Suns pair-switcher — carousel side arrows; shown only at seat count > 2 (toggled by JS). -->
<div id="swuPairNav" class="swu-pair-nav" style="display:none;">
    <button id="swuPairPrev" class="swu-pair-arrow" title="Previous view (back)">◀</button>
    <button id="swuPairNext" class="swu-pair-arrow" title="Next view">▶</button>
</div>

<!-- Twin Suns two-level nav (3-player): return from a matchup to the home preview. Hidden by default;
     shown by swuRenderPairNav only on a matchup view of a two-level (home-bearing) view set. -->
<button id="swuGoBack" class="swu-go-back" style="display:none;">← Go back</button>

<!-- Twin Suns 3-player home view — two minimal opponent status strips (populated by swuRenderHomeStrips). -->
<div id="swuHomeStrips" class="swu-home-strips" style="display:none;"></div>

<!-- Twin Suns: read-only badge when viewing a board that isn't yours (4-player "other pair"). -->
<div id="swuSpectateBadge" class="swu-spectate-badge">👁 Read-only — not your board</div>

<!-- ═══════════════════ RESOURCE ZONES (managed by badge) ════════════════════ -->
<!-- My resources: expandable panel, opens upward from bottom-left -->
<div id="myResourcesSlot" class="swu-resource-panel"></div>
<!-- Their resources: hidden from engine (face-down cards, not shown) -->
<div id="theirResourcesSlot" class="swu-zone"
     style="width:1px; height:1px; overflow:hidden; opacity:0; pointer-events:none; top:0; left:0;">
</div>

<!-- ═══════════════════ HANDS ══════════════════════════════════════════════════ -->
<div id="theirHandSlot" class="swu-hand-panel"></div>
<div id="myHandSlot"    class="swu-hand-panel"></div>

<!-- ═══════════════════ EFFECT STACK ══════════════════════════════════════════ -->
<div id="EffectStackSlot" class="swu-stack swu-zone"
     style="top:calc(var(--swu-midline) - 44px);">
</div>

<!-- ═══════════════════ RIGHT SIDEBAR ══════════════════════════════════════════ -->
<div id="swuSidebar" class="pa-glass">
    <!-- Round condensed into the Phase row, LEFT of the dot+phase-text (user request 2026-09-03;
         was its own stacked label+number block up here beside Undo/gear — mirrors the mobile
         condense done earlier the same day). #swuRoundNumber is the SAME id GameLayoutShared's JS
         already writes a bare number into (`el.textContent = n`) — only its DOM position moved, the
         writer needed no change. .swu-header-right now needs margin-left:auto of its own (below):
         #swuSidebarHeader's justify-content:space-between has nothing to "space between" once it
         holds only one child, and would otherwise silently shove Undo/gear to the LEFT edge. -->
    <div id="swuSidebarHeader">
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
            <button id="swuChatBtn" type="button" title="Log &amp; chat" aria-label="Log and chat" aria-expanded="false" aria-controls="swuTray"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z" stroke-linejoin="round"/></svg><span id="swuChatBadge" hidden>0</span></button>
            <button id="swuGearBtn" class="swu-gear-btn" title="Settings" aria-label="Settings" onclick="swuOpenSettings()">&#9881;</button>
        </div>
    </div>
    <div class="swu-round-phase-row">
        <span class="swu-round-inline"><span class="swu-round-label">Round</span> <span id="swuRoundNumber">—</span></span>
        <div id="swuPhaseLine" class="swu-phase-line"><span class="swu-phase-dot"></span><span id="swuPhaseName">—</span></div>
        <!-- Twin Suns house rules: shown only when the game has any (myActionsData.houseRules); tap/click lists them. -->
        <span class="swu-hr-wrap" hidden><button id="swuHouseRulesChip" class="swu-hr-chip" type="button" hidden
            aria-haspopup="true" aria-expanded="false" onclick="event.stopPropagation(); window.swuToggleHouseRules();">House Rules</button>
            <span id="swuHouseRulesPop" class="swu-hr-pop" role="tooltip" hidden></span></span>
    </div>
    <?php echo SWUScenarioPanelHtml(true); /* Scenarios: title + objective; '' for every other game */ ?>
</div>

<!-- ═══════════════════ LOG & CHAT TRAY ════════════════════════════════════════
     A sibling of #swuSidebar so the HUD's chamfer clip can't clip it. Re-parented INTO the sidebar when docked
     (and below 801px, where the sidebar is the hidden floating-chat host) — see the script below. Every id here
     is the one GameLayoutShared already writes to. -->
<div id="swuTray" role="dialog" aria-label="Log and chat">
    <div id="swuTrayHead">
        <span class="swu-tray-title">Log &amp; Chat</span>
        <button type="button" class="swu-tray-btn" id="swuTrayDock" title="Put the log &amp; chat column back on the board">Dock</button>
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
<script>
// Turn pointer: whose turn it is (swuMyTurn, from GameLayoutShared) x each base's aspect colour (its health bar's --hb-c).
(function () {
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
        seat('my', has && mine); seat('their', has && !mine);
    };
    ['myBaseHealth', 'theirBaseHealth'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el && window.MutationObserver) new MutationObserver(function () { window.swuUpdateTurnPointer(); })
            .observe(el, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'data-hb-key'] });
    });
    window.addEventListener('load', function () { window.swuUpdateTurnPointer(); });
})();
</script>
<script>
(function () {
    var root = document.documentElement;
    // The top bar is the ONLY HUD (see #swuHudBarCss). Both classes are permanent: swu-hudbar keys the bar rules, swu-trayui keys the tray / chat-button rules, at every width.
    root.classList.add('swu-hudbar', 'swu-trayui');
    var sb = document.getElementById('swuSidebar'), tray = document.getElementById('swuTray');
    var dockBtn = document.getElementById('swuTrayDock'), chatBtn = document.getElementById('swuChatBtn'), badge = document.getElementById('swuChatBadge');
    function docked() { try { return localStorage.getItem('swuTrayDocked') === '1'; } catch (e) { return false; } }
    function place() {
        var out = !docked();                                 // floating tray vs. a child of the sidebar column
        root.classList.toggle('swu-tray-mode', !docked());
        root.classList.toggle('swu-docked', docked());
        tray.classList.toggle('pa-glass', out);
        if (out && tray.parentNode !== document.body) document.body.appendChild(tray);
        if (!out && tray.parentNode !== sb) sb.appendChild(tray);
        if (!out) tray.classList.remove('is-open');
        chatBtn.setAttribute('aria-expanded', tray.classList.contains('is-open') ? 'true' : 'false');
        dockBtn.textContent = docked() ? 'Undock' : 'Dock';
        dockBtn.title = docked() ? 'Back to the pop-out tray' : 'Put the log & chat column back on the board';
        hudBottom();
    }
    function hudBottom() { root.style.setProperty('--swu-hud-bottom', Math.round(sb.getBoundingClientRect().bottom) + 'px'); }
    function logPanel() { return document.getElementById('swuLogPanel'); }
    function setOpen(open) {
        if (root.classList.contains('swu-docked')) return;
        tray.classList.toggle('is-open', open);
        chatBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            hudBottom(); clearBadge();
            var lp = logPanel(); if (lp) lp.scrollTop = lp.scrollHeight;
            var t = document.getElementById('chatText'); if (t) { try { t.focus({ preventScroll: true }); } catch (e) {} }
        }
    }
    function clearBadge() { badge.hidden = true; badge.textContent = '0'; }
    chatBtn.addEventListener('click', function () { setOpen(!tray.classList.contains('is-open')); });
    document.getElementById('swuTrayClose').addEventListener('click', function () { setOpen(false); chatBtn.focus(); });
    dockBtn.addEventListener('click', function () { window.swuSetTrayDocked(!docked()); });
    window.swuSetTrayDocked = function (on) {
        try { localStorage.setItem('swuTrayDocked', on ? '1' : '0'); } catch (e) {}
        place();
    };
    document.getElementById('swuTrayTabs').addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-filter]'); if (!b) return;
        var lp = logPanel(); if (lp) { lp.setAttribute('data-filter', b.getAttribute('data-filter')); lp.scrollTop = lp.scrollHeight; }
        [].forEach.call(this.querySelectorAll('[data-filter]'), function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
    });
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && tray.classList.contains('is-open')) { setOpen(false); chatBtn.focus(); }
    });
    // Unread badge: counts CHAT rows from OTHER seats that land while the tray is shut. The first 3s are
    // history replay (the chat poll re-sends the backlog on load), so they never count.
    var armed = false; setTimeout(function () { armed = true; }, 3000);
    function mySeat() { var m = /[?&]playerID=(\d+)/.exec(location.search); return m ? m[1] : (window.playerID || ''); }
    var lp0 = logPanel();
    if (lp0 && window.MutationObserver) new MutationObserver(function (muts) {
        if (!armed || tray.classList.contains('is-open') || docked()) return;
        var add = 0;
        muts.forEach(function (m) { [].forEach.call(m.addedNodes, function (n) {
            if (n.nodeType === 1 && n.classList.contains('swu-log-CHAT') && !n.classList.contains('chatMsg-p' + mySeat())) add++;
        }); });
        if (!add) return;
        var n = (parseInt(badge.textContent, 10) || 0) + add;
        badge.textContent = n > 9 ? '9+' : String(n); badge.hidden = false;
    }).observe(lp0, { childList: true });
    window.addEventListener('resize', hudBottom);
    if (window.ResizeObserver) new ResizeObserver(hudBottom).observe(sb);
    window.swuTray = { open: function () { setOpen(true); }, close: function () { setOpen(false); }, place: place };
    place();
})();
</script>

<script>
// Seat bands (>800px): names, resource / credit pips, the reserved Plan/Blast slot. The board's own code is untouched — this only
// READS the engine-written text (#swuMyResCount etc.) and paints the band's own elements beside it.
(function () {
    window.SWU_BAND_LAYOUT = true;               // GameLayoutShared.updateInitiative(): chip beside the name, label "Initiative"
    window.SWU_PHONE_BANDS = true;               // the desktop bands are at EVERY width now (was >800px only): updateInitiative() homes the chip beside the name below 801px too
    function esc(t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function names() {
        var me = parseInt(window.SWU_VIEWER_SEAT, 10); if (me !== 1 && me !== 2) me = 1;
        var nm = window.SWU_SEAT_DISPLAY_NAMES || {};
        var a = document.getElementById('swuMyName'), b = document.getElementById('swuTheirName');
        if (a) a.textContent = nm[String(me)] || ('P' + me);
        if (b) b.textContent = nm[String(3 - me)] || ('P' + (3 - me));
    }
    function pipsFor(countId, hostId) {
        var src = document.getElementById(countId); if (!src) return;
        var btn = src.parentNode, host = document.getElementById(hostId);
        if (!host) { host = document.createElement('span'); host.id = hostId; host.className = 'swu-band-meters'; btn.appendChild(host); }
        // The band is a 2-line block (see the CSS): line 1 = [Credits chip + word] [pips run 1 + 'X/Y RESOURCES'], line 2 = [name + chip] [pips run 2].
        // The pips WRAP ON WIDTH: all of them start in run 1, then the ones that do not fit beside the label move to run 2.
        function split() {
            var r1 = host.querySelector('.swu-band-res1'), r2 = host.querySelector('.swu-band-res2'); if (!r1 || !r2) return;
            var row1 = r1.querySelector('.swu-band-pipsrow'), row2 = r2.querySelector('.swu-band-pipsrow'), pips = row1.querySelectorAll('i').length + row2.querySelectorAll('i').length;
            while (row2.firstChild) row1.appendChild(row2.firstChild);                       // reset: every pip in run 1
            var lab = r1.querySelector('.swu-band-pipsn'), all = row1.children; if (!all.length || !lab) return;
            var cell = r1.clientWidth; if (!cell) return;
            var gap = parseFloat(getComputedStyle(row1).columnGap) || 0, flexGap = parseFloat(getComputedStyle(r1).columnGap) || 0;
            var pw = all[0].getBoundingClientRect().width + gap;
            var fit = Math.max(1, Math.floor((cell - lab.getBoundingClientRect().width - flexGap + gap) / pw));
            if (fit >= pips) return;
            // Never strand a lone/tiny run (owner 2026-12-24: one pip alone on its own line — iPad landscape, and the opponent band at EVERY desktop width: 7 beside the label + 1 wrapped): a run 1 of under 3 pips (or under a third),
            // or a run 2 of exactly 1 pip, sends ALL pips to run 2 (the label alone on its line, the pips together on the other). Real splits (ExtremeBoard: 6+9, 7+8) are untouched.
            if (fit < 3 || fit * 3 < pips || pips - fit === 1) fit = 0;
            while (row1.children.length > fit) row2.insertBefore(row1.lastChild, row2.firstChild);
        }
        function paint() {
            var raw = src.textContent || '', m = /(\d+)\s*\/\s*(\d+)/.exec(raw), c = /\+\s*(\d+)/.exec(raw);
            var ready = m ? +m[1] : 0, total = m ? +m[2] : 0, cred = c ? +c[1] : 0, h = '';
            if (cred > 0) h += '<span class="swu-band-credit" onmousemove="swuLogCardHover(event,\'LAW_T01\')" onmouseout="HideCardDetail()"><b class="swu-band-chip">' + cred + '</b>' +
                 '<span class="swu-band-pipsn"><span class="swu-band-pipsw swu-band-credw">' + (cred === 1 ? 'Credit' : 'Credits') + '</span></span></span>';
            h += '<span class="swu-band-res1"><span class="swu-band-pipsrow">' + '<i class="on"></i>'.repeat(ready) + '<i></i>'.repeat(Math.max(0, total - ready)) +
                 '</span><span class="swu-band-pipsn"><b>' + ready + '</b>/' + total + ' <span class="swu-band-pipsw">Resources</span></span></span>' +
                 '<span class="swu-band-res2"><span class="swu-band-pipsrow"></span></span>';
            if (host.innerHTML !== h) { host.innerHTML = h; }
            split();
        }
        paint();
        if (window.MutationObserver) new MutationObserver(paint).observe(src, { childList: true, characterData: true, subtree: true });
        window.addEventListener('resize', split);
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(split);
        setTimeout(split, 400);
    }
    function init() {
        names();
        pipsFor('swuMyResCount', 'swuMyMeters'); pipsFor('swuTheirResCount', 'swuTheirMeters');
        // Plan / Blast exist only in a game with 3+ seats (SWU_PASS_ROWS > 2): reserve their slot there so the band never shifts.
        var pc = document.getElementById('swuPassControl');
        if (pc && parseInt(window.SWU_PASS_ROWS, 10) > 2) pc.classList.add('has-counters');
    }
    // SWU_SEAT_DISPLAY_NAMES / SWU_PASS_ROWS are printed by GameLayoutShared (included last), so wait for the page.
    if (document.readyState === 'complete') init(); else window.addEventListener('load', init);
})();
</script>

<style id="swuHandArrowsCss">
/* Hand scroll arrows (owner 2026-12-19): a small steel chevron at the left / right edge of a hand that scrolls (#myHandWrapper / #theirHandWrapper are overflow-x:auto). They are
   <button>s on <body>, position:fixed, placed over the slot by the script below — NOT inside the slot, because the engine rewrites the slot's innerHTML on every redraw. The BUTTON is the
   touch target (38 x 64px); the visible chevron chip inside it is 22 x 40px with the board's flat-steel + hairline look, over a dark edge fade so it reads on top of cards. z 37: above
   the hand (36), below the Initiative / Pass cluster (38) and the previews. pointer-events only on the buttons: the cards underneath keep hover / click / drag. */
.swu-hscroll { position: fixed; z-index: 37; width: 38px; height: 64px; margin: 0; padding: 0; border: 0; display: none; align-items: center; cursor: pointer;
    background: transparent; -webkit-tap-highlight-color: transparent; touch-action: manipulation; }
.swu-hscroll.is-on { display: flex; }
.swu-hscroll--l { justify-content: flex-start; background: linear-gradient(90deg, rgba(6,9,13,0.80), rgba(6,9,13,0)); }
.swu-hscroll--r { justify-content: flex-end;   background: linear-gradient(270deg, rgba(6,9,13,0.80), rgba(6,9,13,0)); }
.swu-hscroll > i { position: relative; display: block; width: 22px; height: 40px; background: #1e252d; box-shadow: inset 0 0 0 1px rgba(196,214,238,0.34);
    clip-path: polygon(5px 0, 100% 0, 100% calc(100% - 5px), calc(100% - 5px) 100%, 0 100%, 0 5px); }
.swu-hscroll > i::before { content: ""; position: absolute; left: 50%; top: 50%; width: 8px; height: 8px; margin: -4px 0 0 -2px; border: solid #e8edf3; border-width: 0 0 2px 2px; transform: rotate(45deg); }
.swu-hscroll--l > i { margin-left: 2px; }
.swu-hscroll--r > i { margin-right: 2px; }
.swu-hscroll--r > i::before { margin-left: -6px; transform: rotate(-135deg); }
.swu-hscroll:hover > i, .swu-hscroll:focus-visible > i { background: #2c343f; }
.swu-hscroll:focus-visible { outline: 2px solid rgba(232,237,243,0.75); outline-offset: -3px; }
.swu-hscroll:active > i { background: #161c22; }
</style>
<script>
// Hand scroll arrows (2P desktop). Tap / click = one step (about 3 cards, never more than 80% of the visible hand); press and HOLD keeps scrolling until release or the end;
// Enter / Space on a focused arrow = one step; prefers-reduced-motion = instant steps (and a stepped hold) instead of smooth scrolling.
(function () {
    var reduce = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : { matches: false };
    function make(slotId, wrapId, who) {
        var mk = function (dir) {
            var b = document.createElement('button'); b.type = 'button';
            b.className = 'swu-hscroll swu-hscroll--' + (dir < 0 ? 'l' : 'r'); b.id = 'swuHScroll' + who + (dir < 0 ? 'L' : 'R');
            b.setAttribute('aria-label', 'Scroll ' + (who === 'My' ? '' : "opponent's ") + 'hand ' + (dir < 0 ? 'left' : 'right'));
            b.title = b.getAttribute('aria-label'); b.innerHTML = '<i aria-hidden="true"></i>'; document.body.appendChild(b); return b;
        };
        var L = mk(-1), R = mk(1), raf = 0, holdT = 0, holding = 0, lastT = 0, stepT = 0, pending = false;
        function wrap() { return document.getElementById(wrapId); }
        function stepPx(w) {
            var c = w.querySelector('img, .selectable-card, span'); var cw = c ? c.getBoundingClientRect().width : 80; if (!(cw > 0)) cw = 80;
            return Math.max(cw, Math.min(3 * cw, 0.8 * w.clientWidth));
        }
        function update() {
            pending = false;
            var slot = document.getElementById(slotId), w = wrap();
            var sr = slot ? slot.getBoundingClientRect() : null;
            var shown = !!(w && sr && sr.width > 0 && sr.height > 0 && getComputedStyle(slot).display !== 'none' && getComputedStyle(slot).visibility !== 'hidden');
            var more = shown && w.scrollWidth > w.clientWidth + 1;
            var canL = more && w.scrollLeft > 1, canR = more && w.scrollLeft + w.clientWidth < w.scrollWidth - 1;
            if (more) {
                var wr = w.getBoundingClientRect(), row = document.getElementById(who === 'My' ? 'myHand' : 'theirHand'), rr = row ? row.getBoundingClientRect() : wr;
                // vertical centre of the CARD ROW (the wrapper also holds the hover-lift headroom above the cards and the scrollbar below)
                var cy = rr.height > 0 ? rr.top + rr.height / 2 : wr.top + wr.height / 2;
                var top = Math.round(cy - 32);
                L.style.left = Math.round(wr.left) + 'px'; L.style.top = top + 'px';
                R.style.left = Math.round(wr.right - 38) + 'px'; R.style.top = top + 'px';
            }
            L.classList.toggle('is-on', !!canL); R.classList.toggle('is-on', !!canR);
            if (holding && ((holding < 0 && !canL) || (holding > 0 && !canR))) stopHold();
        }
        function sched() { if (pending) return; pending = true; requestAnimationFrame(update); }
        function step(dir) { var w = wrap(); if (!w) return; w.scrollBy({ left: dir * stepPx(w), behavior: reduce.matches ? 'auto' : 'smooth' }); }
        function tick(t) {
            var w = wrap(); if (!holding || !w) return;
            var dt = lastT ? Math.min(64, t - lastT) : 16; lastT = t;
            if (reduce.matches) { if (t - stepT > 260) { stepT = t; w.scrollLeft += holding * stepPx(w) * 0.5; } }
            else w.scrollLeft += holding * 0.95 * dt;       // ~950 px / s
            sched(); raf = requestAnimationFrame(tick);
        }
        function startHold(dir) { holding = dir; lastT = 0; stepT = 0; var w = wrap(); if (w) w.style.scrollBehavior = 'auto'; raf = requestAnimationFrame(tick); }
        function stopHold() { clearTimeout(holdT); cancelAnimationFrame(raf); holding = 0; var w = wrap(); if (w) w.style.scrollBehavior = ''; }
        function bind(b, dir) {
            b.addEventListener('pointerdown', function (e) {
                if (e.button !== undefined && e.button > 0) return;
                e.preventDefault(); b.focus({ preventScroll: true });
                try { b.setPointerCapture(e.pointerId); } catch (x) {}
                step(dir);                                   // the click / tap: one step now…
                clearTimeout(holdT); holdT = setTimeout(function () { startHold(dir); }, 380);   // …and a hold keeps going after 380ms
            });
            ['pointerup', 'pointercancel', 'lostpointercapture'].forEach(function (ev) { b.addEventListener(ev, stopHold); });
            b.addEventListener('click', function (e) { if (e.detail === 0) step(dir); });      // keyboard Enter / Space (a pointer click already stepped on pointerdown)
            b.addEventListener('contextmenu', function (e) { e.preventDefault(); });
        }
        bind(L, -1); bind(R, 1);
        // The scroll event does not bubble: capture it at the document so the engine's replaced #…HandWrapper is always covered.
        document.addEventListener('scroll', function (e) { var t = e.target; if (t && t.id === wrapId) sched(); }, true);
        window.addEventListener('resize', sched);
        var obs = new MutationObserver(sched), ro = window.ResizeObserver ? new ResizeObserver(sched) : null;
        function watch() {
            var slot = document.getElementById(slotId); if (!slot) return;
            obs.observe(slot, { childList: true });                              // the engine redraws the slot with innerHTML
            if (ro) { ro.observe(slot); var w = wrap(); if (w) { ro.observe(w); if (w.firstElementChild) ro.observe(w.firstElementChild); } }
        }
        watch(); obs.observe(document.body, { attributes: true, attributeFilter: ['class'] });   // swu-home / defeated state flips
        setInterval(function () { var w = wrap(); if (w && ro) { try { ro.observe(w); if (w.firstElementChild) ro.observe(w.firstElementChild); } catch (x) {} } sched(); }, 700);
        sched();
    }
    function init() { make('myHandSlot', 'myHandWrapper', 'My'); make('theirHandSlot', 'theirHandWrapper', 'Their'); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
</script>

<!-- ════════ MY HAND: FULL CARDS, FANNED (gameboard redesign Stage 1, owner 2026-12-23: "change the hand cards to be the full cards rather than the square images ... move them down and fan them similar to MTG Arena") ════════
     2P DESKTOP ONLY (this file). The table and the phone layouts never load this block, so their hands are untouched until their own stages.
       1. FULL CARDS: window.SWU_HAND_FULLCARDS = true (set below, BEFORE the first render) makes the generated hand render ask for the full-card art (WebpImages, 450x628 portrait)
          instead of the square concat crops (zzGameCodeGenerator.php, the SWUSim Hand zone; NextTurnRender.php is GENERATED: prod needs a regenerate after this ships). A card whose full art 404s
          falls back to its crop (the error listener below).
       2. FAN: the engine rewrites #myHand with innerHTML on every redraw, so a MutationObserver (a microtask, i.e. BEFORE the next paint: no flash) re-applies the per-card pose:
          --fr (rotation) and --fy (arc drop) as custom properties, and the negative margin that makes the cards overlap. The cards are tucked --swu-fan-tuck of their height below the window edge (the
          slot is bottom-anchored at 0 and clips there); a hovered card lifts clear of the edge, straightens, scales and pushes its neighbours apart.
       3. SCROLL ARROWS are now only the fallback: the fan tightens its overlap until each card shows --swu-fan-min-visible of its width; past that the row overflows and the arrows (above) appear.
     ⚠ ALL the tuning knobs are the custom properties in the first rule below. -->
<style id="swuHandFanCss">
/* ── TUNING KNOBS (owner: tweak these in the browser) ─────────────────────────────────────────────────────────────────────────────────────────────────────────── */
html.swu-hand-fan {
    --swu-fan-size:        1.40;   /* card HEIGHT = --swu-hand-h x this. 1.40 -> a 118px band at 1366x768 gets a 165px card (118px wide). */
    --swu-fan-tuck:        0.35;   /* fraction of the card's height that sits BELOW the window edge at rest. */
    --swu-fan-min-visible: 0.28;   /* each card shows at least this fraction of its width; past it the fan scrolls (the arrows appear). */
    --swu-fan-rot-max:     8;      /* degrees at the outermost card (a plain number: the script reads it). */
    --swu-fan-rot-step:    2.6;    /* max degrees between neighbours (few cards fan less than a full hand). */
    --swu-fan-gap:         6px;    /* extra space between cards when the hand is small enough NOT to overlap. */
    --swu-fan-max-h:       320px;  /* cap on the card height, so a 4K window does not get a 490px hand. */
    --swu-fan-hover-scale: 1.12;   /* the hovered card's size. */
    --swu-fan-spread:      14px;   /* how far the hovered card pushes its immediate neighbours aside (the next ones get half). */
    --swu-fan-edge-gap:    12px;   /* the hovered card's bottom edge clears the window edge by this much. */
    --swu-fan-dur-in:      300ms;  /* hover pop-up duration (smoothness knob) */
    --swu-fan-dur-out:     260ms;  /* settle-back duration */
    --swu-fan-ease-in:     300ms cubic-bezier(0.3, 0.6, 0.25, 1);   /* gentle start (first frame ~10px, not 18), long soft landing */
    --swu-fan-ease-out:    260ms cubic-bezier(0.3, 0.5, 0.3, 1);
    /* derived — leave alone */
    --swu-fan-card-h:   min(calc(var(--swu-hand-h) * var(--swu-fan-size)), var(--swu-fan-max-h));
    --swu-fan-card-w:   calc(var(--swu-fan-card-h) * 0.7166);                                   /* 450 x 628 art */
    --swu-fan-vis:      calc(var(--swu-fan-card-h) * (1 - var(--swu-fan-tuck)));                /* the part of a card that is on screen at rest */
    --swu-fan-lift:     calc(var(--swu-fan-card-h) * var(--swu-fan-tuck) + var(--swu-fan-edge-gap) + 5px);   /* hover: translateY up by this (+5px: the engine's 1px image border + 1px margin per edge, measured) */
    --swu-fan-head:     calc(var(--swu-fan-card-h) * (var(--swu-fan-tuck) + var(--swu-fan-hover-scale) - 1) + var(--swu-fan-edge-gap) + 8px);   /* headroom the lifted card rises into */
    --swu-fan-overhang: calc(var(--swu-fan-card-h) * 0.09);                                     /* room for the outer cards' tilt, so a fan that fits never scrolls */
}
/* Portrait tablets (owner 2026-12-24: iPad Pro 11 portrait showed a 132px fan under ~400px of empty sky): bigger cards where the width allows. Tiers = the largest size at which an 8-card hand still fits
   WITHOUT arrows at >=28% visible (measured 744px:1.6, 834px:1.9, 1032px:2.0; one step under each). A hand that does NOT fit at the big size (11+ cards) drops to the base 1.40 via .swu-fan-compact (the script below). */
@media (orientation: portrait) and (min-width: 700px) { html.swu-hand-fan:not(.swu-fan-compact) { --swu-fan-size: 1.6; } }
@media (orientation: portrait) and (min-width: 800px) { html.swu-hand-fan:not(.swu-fan-compact) { --swu-fan-size: 1.8; } }
@media (orientation: portrait) and (min-width: 1000px) { html.swu-hand-fan:not(.swu-fan-compact) { --swu-fan-size: 2.0; } }
/* The slot: bottom-anchored AT the window edge (the tucked part is clipped there), as tall as the visible hand plus the headroom. Transparent and click-through: only the CARDS take the pointer. */
/* z-index 39: ABOVE the band cluster (37-38) so a hovered card covers the resources text instead of sliding behind it (owner 2026-12-23). The slot is click-through, only the cards take the pointer. */
html.swu-hand-fan #myHandSlot { z-index: 39; bottom: 0; height: calc(var(--swu-fan-vis) + var(--swu-fan-head)); border-radius: 0; pointer-events: none; }
html.swu-hand-fan #myHandWrapper { box-sizing: border-box; padding: var(--swu-fan-head) var(--swu-fan-overhang) 0; scrollbar-width: none; pointer-events: none; }
html.swu-hand-fan #myHandWrapper::-webkit-scrollbar { display: none; }
html.swu-hand-fan #myHand { gap: 0 !important; align-items: flex-start !important; height: var(--swu-fan-vis); min-height: var(--swu-fan-vis); }
html.swu-hand-fan #myHand > span[id] { pointer-events: auto; transform-origin: 50% 60%; z-index: 1;
    transform: translateY(var(--fy, 0px)) rotate(var(--fr, 0deg));
    /* Smoother pop (owner 2026-12-23): ONE easing for everything that moves (transform, the neighbours' translate, the transform-origin that flips from the arc pivot to the bottom edge on hover, the shadow),
       and the z-index drop is HELD until the card has settled back (the 0s/delay step), so a card that is leaving never snaps under its neighbours mid-flight. */
    transition: transform var(--swu-fan-ease-out), translate var(--swu-fan-ease-out), transform-origin var(--swu-fan-ease-out), filter var(--swu-fan-ease-out), z-index 0s linear var(--swu-fan-dur-out);
    will-change: transform;
    filter: drop-shadow(-5px 2px 6px rgba(0, 0, 0, 0.5)); }
/* the card art: the full card, at the fan's size (inline px from the engine are beaten with !important). A crop fallback (a missing full-art file) keeps the same box. */
html.swu-hand-fan #myHand img { height: var(--swu-fan-card-h) !important; width: var(--swu-fan-card-w) !important; border-radius: 9px; object-fit: cover; }
/* hover / marked: lift clear of the edge, straighten, grow, come to the front */
html.swu-hand-fan #myHandWrapper .selectable-card.swu-fan-lift,
html.swu-hand-fan #myHandWrapper .selectable-card.selected-inline {
    transform: translateY(calc(-1 * var(--swu-fan-lift))) rotate(0deg) scale(var(--swu-fan-hover-scale)); transform-origin: 50% 100%; z-index: 30;
    transition: transform var(--swu-fan-ease-in), translate var(--swu-fan-ease-in), transform-origin var(--swu-fan-ease-in), filter var(--swu-fan-ease-in), z-index 0s; }
@media (hover: hover) { html.swu-hand-fan #myHandWrapper .selectable-card:hover {
    transform: translateY(calc(-1 * var(--swu-fan-lift))) rotate(0deg) scale(var(--swu-fan-hover-scale)); transform-origin: 50% 100%; z-index: 30;
    transition: transform var(--swu-fan-ease-in), translate var(--swu-fan-ease-in), transform-origin var(--swu-fan-ease-in), filter var(--swu-fan-ease-in), z-index 0s; } }
html.swu-hand-fan #myHandWrapper .selectable-card.swu-fan-lift { filter: drop-shadow(0 4px 14px rgba(0, 0, 0, 0.65)); }
@media (hover: hover) { html.swu-hand-fan #myHandWrapper .selectable-card:hover { filter: drop-shadow(0 4px 14px rgba(0, 0, 0, 0.65)); } }
/* the neighbours part: ±1 by the full spread, ±2 by half. `translate` composes with `transform`, so the arc pose is kept. */
html.swu-hand-fan #myHand > span.swu-fan-lift + span { translate: var(--swu-fan-spread) 0; }
@media (hover: hover) { html.swu-hand-fan #myHand > span:hover + span { translate: var(--swu-fan-spread) 0; } }
html.swu-hand-fan #myHand > span.swu-fan-lift + span + span { translate: calc(var(--swu-fan-spread) / 2) 0; }
@media (hover: hover) { html.swu-hand-fan #myHand > span:hover + span + span { translate: calc(var(--swu-fan-spread) / 2) 0; } }
html.swu-hand-fan #myHand > span:has(+ span.swu-fan-lift) { translate: calc(-1 * var(--swu-fan-spread)) 0; }
@media (hover: hover) { html.swu-hand-fan #myHand > span:has(+ span:hover) { translate: calc(-1 * var(--swu-fan-spread)) 0; } }
html.swu-hand-fan #myHand > span:has(+ span + span.swu-fan-lift) { translate: calc(-0.5 * var(--swu-fan-spread)) 0; }
@media (hover: hover) { html.swu-hand-fan #myHand > span:has(+ span + span:hover) { translate: calc(-0.5 * var(--swu-fan-spread)) 0; } }
@media (prefers-reduced-motion: reduce) { html.swu-hand-fan #myHand > span[id] { transition: none; } }
</style>
<script>
(function () {
    // 1. before the first render: ask the generated hand render for the full-card art (the flag is read by NextTurnRender.php's `_hf_my` / `_hf_their`).
    window.SWU_HAND_FULLCARDS = true;
    document.documentElement.classList.add('swu-hand-fan');
    // A missing full-art file: fall back to the crop of the same card (error does not bubble, so capture it at the document).
    document.addEventListener('error', function (e) {
        var t = e.target; if (!t || t.tagName !== 'IMG' || !t.closest || !t.closest('#myHand')) return;
        if (t.dataset.fanFallback || t.src.indexOf('/WebpImages/') < 0) return;
        t.dataset.fanFallback = '1'; t.src = t.src.replace('/WebpImages/', '/concat/');
    }, true);
    // 2. the fan. Pure function of (n, the slot's width, the card's width) so it can run any number of times.
    function num(name, dflt) { var v = parseFloat(getComputedStyle(document.documentElement).getPropertyValue(name)); return isFinite(v) ? v : dflt; }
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
    var busy = false, tabletMq = window.matchMedia ? window.matchMedia('(orientation: portrait) and (min-width: 700px)') : null, compactTry = 0;
    function fan() {
        if (busy) return; busy = true;
        try {
            var wrap = document.getElementById('myHandWrapper'), hand = document.getElementById('myHand'); if (!wrap || !hand) return;
            var root = document.documentElement;
            if (tabletMq && tabletMq.matches) { if (!compactTry) root.classList.remove('swu-fan-compact'); }      // re-test the BIG size every pass (a hand that shrank may fit it again)
            else root.classList.remove('swu-fan-compact');
            var cards = Array.prototype.filter.call(hand.children, function (c) { return c.id && c.tagName === 'SPAN'; }); var n = cards.length; if (!n) return;
            var cw = cards[0].offsetWidth; if (!(cw > 0)) return;
            var cs = getComputedStyle(wrap), W = wrap.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
            var minVis = num('--swu-fan-min-visible', 0.28), rotMax = num('--swu-fan-rot-max', 8), rotStep = num('--swu-fan-rot-step', 2.6), gap = num('--swu-fan-gap', 6);
            var slotW = cw + 2;                                          // the span's width + its 1px margins: the pitch of a card with NO overlap and NO gap
            var step = n > 1 ? Math.min(slotW + gap, (W - 4 - slotW) / (n - 1)) : 0;      // 4px of slack: a fan that fits must never make the wrapper scroll (the arrows would flash on)
            var minStep = Math.max(2, cw * minVis), over = false;
            if (n > 1 && step < minStep) { step = minStep; over = true; }
            var c = (n - 1) / 2, dTh = n > 1 ? Math.min(rotStep, rotMax / c) : 0;
            var R = dTh > 0 ? step / (dTh * Math.PI / 180) : 0;          // the circle the fan lies on: neighbours `step` apart, `dTh` degrees apart
            var keep = false;
            for (var i = 0; i < n; i++) {
                var th = (i - c) * dTh, y = R > 0 ? R * (1 - Math.cos(th * Math.PI / 180)) : 0;
                var sp = cards[i];
                if (!sp.dataset.fp) { sp.style.transition = 'none'; (window.__swuFresh = window.__swuFresh || []).push(sp); }   /* a NEW card (the engine rewrites #myHand on every redraw) takes its pose with NO transition, else it eases from upright into the fan = a visible jerk */
                sp.style.setProperty('--fr', th.toFixed(2) + 'deg'); sp.style.setProperty('--fy', y.toFixed(1) + 'px');
                sp.style.marginLeft = (i === 0 ? 1 : (step - slotW + 1)) + 'px';
                if (lifted) { var on = (sp.id === lifted.id && srcOf(sp) === lifted.src); if (on) keep = true; sp.classList.toggle('swu-fan-lift', on); }      // 1px margin each side is the engine's; overlap = a negative left margin
            }
            { var fr = window.__swuFresh; if (fr && fr.length) { void hand.offsetWidth; for (var q = 0; q < fr.length; q++) { fr[q].style.transition = ''; fr[q].dataset.fp = '1'; } window.__swuFresh = []; } }
            if (lifted && !keep) lifted = null;        // the card it was is gone (played / the hand changed): nothing stays raised
            hand.dataset.fan = over ? 'scroll' : 'fit';
            if (over && tabletMq && tabletMq.matches && !root.classList.contains('swu-fan-compact') && !compactTry) {      // too many cards for the big portrait-tablet size: fall back to the base size, re-pose
                root.classList.add('swu-fan-compact'); compactTry = 1; busy = false; try { fan(); } finally { compactTry = 0; } return;
            }
        } finally { busy = false; }
    }
    function watch() {
        var slot = document.getElementById('myHandSlot'); if (!slot) return;
        new MutationObserver(fan).observe(slot, { childList: true, subtree: true });   // the engine redraws the slot with innerHTML: this callback runs before the next paint
        if (window.ResizeObserver) new ResizeObserver(fan).observe(slot);
        window.addEventListener('resize', fan); fan();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watch); else watch();
    setInterval(fan, 700);                                               // a cheap resync (card-size changes publish CSS variables without touching the hand)
})();
</script>

<?php include __DIR__ . '/GameLayoutShared.php'; ?>
