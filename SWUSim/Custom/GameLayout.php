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
        --swu-pile-w:       var(--swu-cardsize, 80px);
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
        --swu-midline: 50%;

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
    .swu-playmat-top { top: var(--swu-playmat-margin-y); bottom: calc(50% + var(--swu-playmat-gap) / 2); }
    .swu-playmat-bot { top: calc(50% + var(--swu-playmat-gap) / 2); bottom: var(--swu-playmat-margin-y); }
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
    .swu-midline-bar { display: none; }
    .swu-midline-bar {
        position: fixed; left: 0; right: var(--swu-sidebar-w);
        top: calc(var(--swu-midline) - 1px); height: 2px;
        pointer-events: none; z-index: 15;
        background: linear-gradient(90deg,
            transparent,
            rgba(255,255,255,0.10) 10%,
            rgba(255,255,255,0.22) 50%,
            rgba(255,255,255,0.10) 90%,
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
    .swu-control-band.is-top    { top: 0; bottom: auto; }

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
        top: calc(var(--swu-hand-h) + var(--swu-arena-margin));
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
    .swu-arena-col-top    { top: calc(var(--swu-hand-h) + var(--swu-arena-margin) - var(--swu-rot-bleed)); bottom: calc(var(--swu-midline) + 4px - var(--swu-rot-bleed)); }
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
    body.swu-home .swu-home-strips { top: 8px; bottom: calc(var(--swu-midline) + 4px);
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

    /* ── Center column ───────────────────────────────────────────────────────── */
    .swu-center-col {
        position: fixed; z-index: 31; pointer-events: auto;
        left: var(--swu-center-left); width: var(--swu-center-w);
    }
    .swu-center-col-top {
        top: var(--swu-hand-h); bottom: calc(var(--swu-midline) + 4px);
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
    #theirPileRow { top: 0;    height: var(--swu-hand-h); }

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
        top:  calc((var(--swu-pile-w) - var(--swu-cardsize, 80px) - 2px) / 2);
        left: calc((var(--swu-pile-w) - var(--swu-cardsize, 80px) - 2px) / 2);
    }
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
        border: 1px solid var(--swu-border); border-radius: 10px;
        background: var(--swu-surface); overflow: visible; position: relative;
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
    #theirHandSlot { top: 0; border-radius: 0 0 8px 8px; }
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
    #swuSidebar #swuSidebarHeader,
    #swuSidebar .swu-round-phase-row,
    #swuSidebar #swuLastPlayedSection,
    #swuSidebar #swuLogLabel,
    #swuSidebar #swuLogPanel,
    #swuSidebar #swuChatMount { padding-left: calc(10px + var(--pa-cut) - 6px); }
    #swuSidebar #swuSidebarHeader,
    #swuSidebar .swu-round-phase-row,
    #swuSidebar #swuLastPlayedSection,
    #swuSidebar #swuLogLabel,
    #swuSidebar #swuChatMount { border-color: var(--pa-line); }
    /* Last Played is the one section with real content of its own — give it a well so the card it
       shows sits IN something, as the seat tiles do. */
    #swuSidebar #swuLastPlayedSection {
        margin: 6px 10px 6px calc(var(--pa-cut) - 2px);
        padding: 8px 10px;
        background: rgba(14, 17, 22, 0.34);
        border: 1px solid rgba(196, 208, 220, 0.14);
        border-radius: 4px;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.05);
    }
    #swuSidebar .swu-sidebar-section-label {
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
    #swuSidebar #chatWidget > * { gap: 6px; }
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
        #swuSidebar { display: none !important; }
        #chatWidget {
            position: fixed !important; bottom: 20px !important; left: 10px !important;
            width: 260px !important; flex: none !important;
        }
        #chatExpanded { display: none !important; flex: none !important; }
        #chatToggleBtn { display: block !important; }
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
                (50vh - 10px - var(--swu-hand-band-h) - var(--swu-pass-reserve-h, 94px) - var(--swu-lane-fixed-h, 40px))
                / var(--swu-lane-k, 1.45))));
        }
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
    </div>

</div>

<!-- ═══════════════════ CENTER — MY HALF (Base nearest mid → Leader bottom) ════ -->
<div class="swu-center-col swu-center-col-bot">

    <!-- My base (closest to midline) -->
    <div class="swu-base-slot-wrap">
        <!-- Base health bar, ABOVE my base (see the mirror of this on their half) -->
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
    <!-- Opponent resources badge -->
    <div id="swuTheirResBadge" class="swu-res-badge" data-motion-anchor="theirResources-0">
        <div class="swu-res-badge-btn" title="Opponent resources (hidden)">
            <img class="swu-res-img" src="./Assets/Icons/swusim-resource-badge.webp" alt="Resources">
            <span id="swuTheirResCount">0/0</span>
        </div>
    </div>
</div>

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
    <div id="swuLastPlayedSection">
        <div class="swu-sidebar-section-label">Last Played</div>
        <div id="swuLastPlayedCard">—</div>
    </div>
    <div class="swu-sidebar-section-label" id="swuLogLabel">Game Log</div>
    <div id="swuLogPanel"></div>
    <div id="swuChatMount"></div>
</div>

<?php include __DIR__ . '/GameLayoutShared.php'; ?>
