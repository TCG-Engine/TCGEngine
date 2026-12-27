<?php
// GameLayoutShared.php — behaviour shared by GameLayout.php (desktop/tablet) and
// GameLayoutMobile.php (phones). Pure JS that targets engine slot IDs, so both
// layouts reuse it verbatim. Included within InitialLayout.php scope so the PHP
// interpolations below ($playerID, pilot-leader list) resolve.
?>
<!-- SWUSim in-game uses the cyan HUD theme. The design-system board stack (tokens + button +
     switch + hud.tokens overlay) is now emitted centrally by NextTurn.php from the SiteDef
     `theme` key, so no per-board <link> is needed here (removed to avoid a duplicate load). -->
<style>
/* ── Per-unit action glows ─────────────────────────────────────────────────────
   Applied by refreshUnitActionGlows() in this file's JS to ANY unit element with
   data-mzid (both layouts), so the CSS must live here in shared — it previously sat
   in desktop GameLayout.php only, so on mobile the class was added but never styled
   (token attackers in particular showed no green glow). */
.unit-action {   /* ready unit with an available Action ability (cyan) */
    box-shadow: 0 0 9px 3px #5fd0ff, inset 0 0 4px #5fd0ff;
    border-radius: 4px; cursor: pointer;
}
.can-attack {    /* ready unit with at least one valid attack target (green) */
    box-shadow: 0 0 9px 3px rgba(60,220,90,0.70), inset 0 0 4px rgba(60,220,90,0.55);
    border-radius: 4px; cursor: pointer;
}

/* Attack / Ability chooser popup for a glowing .unit-action unit (showUnitActionMenu below).
   Same history as the glows above: this sat in desktop GameLayout.php only, so on a phone the menu
   rendered unstyled — position static at the top-left of <body>, hidden under the fixed top control
   band — and a unit with an Action could neither attack nor use it (game 505707, Poe on a vehicle).
   Guarded by DevTools/ui-harness/unit-action-menu-mobile-xbrowser.mjs. */
.swu-unit-action-menu {
    position: fixed;
    z-index: 10000;
    display: flex;
    flex-direction: column;
    gap: 3px;
    padding: 4px;
    background: var(--panel-scrim);
    border: 1px solid var(--accent);
    border-radius: 6px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.6);
}
.swu-uam-btn {
    background: var(--surface-sunken);
    color: var(--text);
    border: 1px solid var(--border);
    border-radius: 4px;
    padding: 5px 16px;
    font-size: 13px;
    cursor: pointer;
    white-space: nowrap;
}
.swu-uam-btn:hover {
    background: var(--surface-raised);
    border-color: var(--accent);
}
/* Named Action abilities: one button per Action. A greyed one (the unit has it but can't use it now) is a disabled
   button, dimmed, with its reason under the label — it stays visible on purpose (owner decision 2026-11-02). */
.swu-uam-btn .swu-uam-label { display: block; }
.swu-uam-btn .swu-uam-reason { display: block; font-size: 11px; color: var(--text-muted, var(--text)); }
.swu-uam-btn[disabled] {
    opacity: 0.55;
    cursor: not-allowed;
}
.swu-uam-btn[disabled]:hover {
    background: var(--surface-sunken);
    border-color: var(--border);
}

/* ── Arena HUD darkening overlay (shared: desktop + mobile) ─────────────────────
   Blue cyan-interface wash inside each arena box, clipped to the box (behind the
   cards, below the corner brackets). Kept here so both layouts share one definition.
     • Desktop box = .swu-arena-bg — a z-index:29 fixed frame; the card columns are
       separate z-index:30 elements, so this ::after lands behind them.
     • Mobile box  = .swu-m-arena-col — an isolated stacking context whose card
       content is lifted to z-index:1 (see GameLayoutMobile.php). */
.swu-arena-bg::after,
.swu-m-arena-col::after {
    content: ''; position: absolute; inset: 0; z-index: 0; pointer-events: none;
    border-radius: 4px;
    /* Theme-driven arena wash: faint accent tint over near-black (was hardcoded cyan-HUD blue). */
    background: linear-gradient(180deg, rgba(var(--accent-rgb),0.12), rgba(0,0,0,0.33));
    display: none;   /* Gameboard redesign (owner 2026-12-18): the arena wash is OFF — playmat shows through. */
}
/* Action-available glows for the Leader / Base / Resource / Discard slots + per-card Smuggle /
   discard highlights. Applied by refreshActionGlows / refreshResourceCardGlows /
   refreshDiscardCardGlows in this file's JS — kept HERE (not desktop-only GameLayout.php) so the
   mobile layout styles them too (the class was added but never styled → leader/base/etc. showed
   no glow on phones). */
#myBaseSlot.has-action,
#swuMyResCount.has-action {
    box-shadow: 0 0 14px 3px rgba(60,220,90,0.70), 0 0 4px 1px rgba(60,220,90,0.40);
    border-color: rgba(60,220,90,0.75) !important;
    transition: box-shadow 0.3s ease, border-color 0.3s ease;
}
/* Leader action glow: on the specific leader CARD span (per-index in Twin Suns), so only the leader
   with an available action glows — not both twins. The slot no longer carries .has-action. */
#myLeaderSlot [data-mzid].has-action {
    box-shadow: 0 0 14px 3px rgba(60,220,90,0.70), 0 0 4px 1px rgba(60,220,90,0.40);
    border-radius: 7px;
    transition: box-shadow 0.3s ease;
}
/* Resource-box narrowing while a decision is picking resources (swuApplyResourcePanelFilter).
   Lives here, not in GameLayout.php, because the JS that sets these classes is shared by the
   desktop AND mobile layouts — a desktop-only rule would leave the phone box unfiltered. */
#myResourcesSlot .swu-res-not-offered { display: none !important; }
/* Outranks the plain `.swu-resource-panel::before` label in both layouts (id + class beats class),
   so the narrowed box says why it is short rather than looking like resources went missing. */
#myResourcesSlot.is-filtered::before { content: "SELECTABLE RESOURCES"; }
#myResourcesSlot .smuggle-available {
    box-shadow: 0 0 10px 2px rgba(60,220,90,0.65), 0 0 3px 1px rgba(60,220,90,0.35);
    border-radius: 4px;
    transition: box-shadow 0.3s ease;
}
#myDiscardSlot .discard-playable,
#theirDiscardSlot .discard-playable {
    box-shadow: 0 0 8px 3px var(--accent-strong, #f0c040), inset 0 0 4px var(--accent-strong, #f0c040);
    border-radius: 4px;
}
/* The same glow inside the discard POPUP (count bubble / Twin Suns discard chip) — the only place a
   playable card that is not on top of its pile is rendered. On the IMAGE, not the wrapper span: the
   popup stretches each span to its grid cell, so a span glow draws a box around empty space, while the
   image carries the card's own rounded corners. Without this rule the class was applied and invisible.
   The GOLD of the pile's own .has-action glow, not --accent-strong: that token is a pale theme accent
   (grey-blue in the default theme) which read as a faint white halo, and the pile the player just
   clicked glows gold — so the card it is glowing for should too. */
#popupContainer .discard-playable img:not(.counter-image-icon) {
    box-shadow: 0 0 14px 4px rgba(240,192,64,0.85), 0 0 3px 2px rgba(240,192,64,0.95);
    border-radius: 8px;
}
#popupContainer .discard-playable { cursor: pointer; }
#myDiscardSlot.has-action,
#theirDiscardSlot.has-action {
    box-shadow: 0 0 14px 3px rgba(240,192,64,0.70), 0 0 4px 1px rgba(240,192,64,0.40);
    border-color: rgba(240,192,64,0.75) !important;
    transition: box-shadow 0.3s ease, border-color 0.3s ease;
}

/* ── Twin Suns table shell (pair-switcher + home strips) — all hidden at ≤2 seats ── */
/* The fixed top-centre ORDER STRIP (a row of P1/P2/P3/P4 chips with a green ring on the turn player)
   lived here and was REMOVED: the home strips now carry the active-turn highlight themselves
   (.swu-home-strip.is-active-turn), so the bar was a second answer to the same question in a
   different visual language. See swuTwHighlightActiveSeat(). */

/* Pair-switcher — carousel side arrows, vertically centered: ▶ on the RIGHT edge advances to the next
   view; ◀ on the LEFT edge (shown only when there IS a view to the left) goes back. Each is shown/hidden
   by swuRenderPairNav based on the current index. .swu-pair-nav is a display:contents wrapper used only
   for the 2-player hide (its children are individually fixed to the board edges). */
.swu-pair-nav { display: contents; }
.swu-pair-arrow { position: fixed; top: 50%; transform: translateY(-50%); z-index: 42;
    width: 46px; height: 78px; border-radius: 10px; cursor: pointer;
    background: var(--swu-surface, rgba(10,20,30,0.82)); border: 1px solid var(--swu-border, #2a3a4a);
    color: var(--accent-strong, #f0c040); font-size: 30px; line-height: 1;
    align-items: center; justify-content: center; }
.swu-pair-arrow:hover { border-color: var(--accent-strong, #f0c040); background: rgba(10,20,30,0.95); }
/* Twin Suns two-level nav: a Go-back button shown on a matchup view (3-player). Replaces the ◀ arrow
   for the home-bearing view set; the carousel arrows are hidden there. */
/* Threaded into the gap BETWEEN the initiative hex and the arena frame's top-left corner bracket.
   Two things to clear, and the gap between them is only about 50px:
     • the hex above  — at top:56px the button sat right across it (measured: button y 56-80 over a
       hex at y 28-90);
     • the frame below — at hand-h + 8px it cleared the hex but its bottom edge (y 150) then cut
       through the corner bracket, which starts at hand-h + --swu-arena-margin (y 142).
   So it is anchored to the FRAME's top and pulled back by its own height plus a margin, which keeps
   it clear of both at any board size rather than hardcoding a number a band-height change would
   silently break. Harmless when the token is on the other side — nothing sits above it then. */
.swu-go-back { position: fixed; top: calc(var(--swu-hand-h, 56px) + var(--swu-arena-margin, 0px) - 34px);
    left: calc(var(--swu-arena-margin, 0px) + 8px); z-index: 42; cursor: pointer;
    padding: 5px 12px; border-radius: 8px; font: 700 12px/1 var(--swu-font-label, sans-serif);
    background: var(--swu-surface, rgba(10,20,30,0.85)); border: 1px solid var(--swu-border, #2a3a4a);
    color: var(--accent-strong, #f0c040); }
.swu-go-back:hover { border-color: var(--accent-strong, #f0c040); background: rgba(10,20,30,0.95); }
/* Sit inside the board, nudged in from the edges — the right arrow clears the chat/log sidebar (var from
   GameLayout; 0 on mobile) and sits just inside the right turn-indicator spike. */
#swuPairPrev { left: 40px; }
#swuPairNext { right: calc(var(--swu-sidebar-w, 0px) + 40px); }
/* Cross-view targeting: a glowing count pill on an arrow = that many legal targets on view(s) that
   way during an active targeting decision. Anchored to the fixed arrow (its own containing block). */
.swu-target-badge { position: absolute; top: -7px; right: -7px; min-width: 20px; height: 20px;
    padding: 0 5px; border-radius: 10px; background: #2ecc71; color: #06210f;
    font: 700 13px/20px var(--swu-font-label, system-ui, sans-serif); text-align: center;
    box-shadow: 0 0 9px 2px rgba(46,204,113,0.85); pointer-events: none; }
/* Two-level cross-view target cue: on the home view the legal-target mini cards glow (.mini-selectable);
   on a matchup the Go-back button pulses when a legal target sits on another board. */
@keyframes swuGoBackPulse { 0%,100% { box-shadow: 0 0 0 0 rgba(46,204,113,0.0); } 50% { box-shadow: 0 0 10px 2px rgba(46,204,113,0.85); } }
.swu-go-back.is-pulsing { border-color: #2ecc71; animation: swuGoBackPulse 1.1s ease-in-out infinite; }

/* Read-only / spectating a board that isn't yours (4-player "other pair"): block board clicks (via a
   capture-phase swallow in JS — this CSS just dims the action affordances), hide your action HUD, and
   show a badge. Hover-to-inspect still works. */
body.swu-spectating #swuPassControl { display: none !important; }
.swu-spectate-badge { position: fixed; top: 48px; left: 50%; transform: translateX(-50%); z-index: 43;
    display: none; padding: 3px 12px; border-radius: 999px;
    background: rgba(222,72,72,0.85); color: #fff; font: 700 11px/1 var(--swu-font-label, sans-serif);
    letter-spacing: 0.06em; pointer-events: none; }
body.swu-spectating .swu-spectate-badge { display: block; }
/* ⚠ On the HOME view the badge and the strip both want the top of the screen: the badge is fixed at 48px
   and .swu-home-strips starts at 52px, so the badge lands on the first tiles and covers a Zoom In button.
   They never collided before 2026-09-25 because an eliminated viewer was given a MATCHUP, never the home
   panels. Dock it to the bottom in home mode — the strip owns the top there. */
body.swu-home .swu-spectate-badge { top: auto; bottom: 10px; }

/* 3-player home view — two minimal opponent status strips across the top (gateways into their matchup). */
.swu-home-strips { position: fixed; top: 52px; left: 0; right: 0; z-index: 39;
    display: flex; gap: 8px; justify-content: center; padding: 0 12px; pointer-events: none; }
.swu-home-strip { flex: 1 1 0; max-width: 46%; pointer-events: auto; cursor: pointer;
    display: flex; align-items: center; gap: 10px; padding: 6px 10px;
    background: var(--swu-surface, rgba(10,20,30,0.85)); border: 1px solid var(--swu-border, #2a3a4a);
    border-radius: 8px; font: 600 11px/1.2 var(--swu-font-label, sans-serif); color: var(--text-muted,#aab); }
/* NO KEYART (seat has no playmat, or the viewer turned "Show playmats" off) — knock the WHOLE tile
   back with the SAME wash the mini-board arena boxes use (.swu-mb-arena, rgba(0,0,0,0.35)), expanded
   from just those boxes to the entire tile.
   ⚠ Why this is needed at all: .swu-home-strip's own background is --swu-surface, which is
   rgba(255,255,255,0.04) — an almost-transparent WHITE wash. Over a dark board that reads as a panel,
   but over a BRIGHT board cosmetic (the snow keyart) the header row, the chips and the gaps between
   the arena boxes let the board through at full brightness while the arena boxes stayed knocked back,
   so the tile read as half-scrimmed. Layered as a background-IMAGE so it composes over the surface
   colour and the class alone switches it, exactly like the playmat path.
   Desktop only by construction: mobile renders .swu-seat-row, not .swu-home-strip.
   .has-playmat is stamped by swuPaintHomeStripPlaymats() — the single painter — so this can never
   disagree with whether art is actually showing. */
.swu-home-strip:not(.has-playmat) {
    background-image: linear-gradient(rgba(0,0,0,0.35), rgba(0,0,0,0.35));
}
/* ...and the arena boxes do NOT stack a second copy on top. The tile wash IS the arena background now,
   so the whole tile reads as one surface and SPACE/GROUND are marked out by their BORDERS alone (see
   the silver/sand pair below) rather than by a darker fill. Without this the boxes composite to ~0.58
   against the tile's 0.35 and the tile is two-tone — the same half-scrimmed look the wash exists to fix.
   ⚠ Scoped to the no-keyart state only: WITH a playmat the tile's 0.72 art tint under 0.35 boxes is the
   established look and is deliberately untouched. */
.swu-home-strip:not(.has-playmat) .swu-mb-arena { background: transparent; }
/* No hover highlight on the tile itself — the tile is not a button. Its interactive parts (the cards,
   the Zoom-in button, the Discard chip) carry their own affordances, and a whole-tile glow on hover
   competed with the active-turn ring, which is the one border state that means something here. */
/* ACTIVE SEAT — whose turn it is right now. The home strips all carry a dimmed playmat behind them
   and read as equally "asleep", so the turn player is called out with a warm ring + lift rather than
   a colour swap on text that a dark keyart would swallow.
   ⚠ Deliberately NOT colour-only: .is-active-turn also prints a "TURN" pill next to the seat number,
   so the state survives a colourblind viewer and a screenshot. The ring uses box-shadow, not a border
   width change, so the strip does not reflow by a pixel when the turn passes. */
/* ── A DEFEATED SEAT'S PANEL (owner ruling 2026-09-25) ────────────────────────────────────────
   "keep the players' home panels up but with their units disappeared and then their leaders and base
   greyed out. people like this view already."
   The units are not drawn at all (swuRenderMiniBoard skips them when defeated), so nothing here needs to
   hide them — this file only has to say "inactive". Greyscale + dim rather than opacity on the whole
   tile, so the seat label and the numbers stay READABLE: the panel is still a record of where that
   player finished, it is just not live any more.
   ⚠ filter, not opacity, on the CARDS specifically. An opacity on the tile would fade the text too and
   at this size the chips become unreadable — measured on the 4P board, where three tiles compete. */
/* GRAYSCALE THE WHOLE TILE, including its PLAYMAT. Measured on the 4P board: greying only the cards left
   the dead seats sitting on full-colour playmat art, so at a glance they read as the LIVELIEST tiles on
   the strip — the opposite of the intent. Grayscale alone (no brightness drop) desaturates the art while
   leaving the seat label and the numbers at full contrast, which is why the dimming below is applied to
   the CARDS and CHIPS individually rather than to this element. */
.swu-home-strip.is-defeated,
.swu-seat-row.is-defeated { filter: grayscale(1); }
.swu-home-strip.is-defeated .swu-mb-card,
.swu-seat-row.is-defeated .swu-mb-card {
    filter: brightness(0.45) contrast(0.9);
}
/* The chips grey WITH the leader and base (owner choice 2026-09-25) so the whole tile reads inactive. */
.swu-home-strip.is-defeated .swu-mb-r2,
.swu-home-strip.is-defeated .swu-mb-seat,
.swu-seat-row.is-defeated .swu-sr-b,
.swu-seat-row.is-defeated .swu-sr-seat { opacity: 0.55; }
/* The empty arenas keep their frame — the panel must still read as a BOARD, just a cleared one. */
.swu-home-strip.is-defeated .swu-mb-arena { opacity: 0.5; }
/* Zoom In stays (owner choice 2026-09-25: it opens their emptied board) but must not look live. */
.swu-home-strip.is-defeated .swu-mb-zoom { opacity: 0.7; }

/* ZOOM IN on a defeated seat: the FULL board gets the same treatment as the tile. The opponent half is
   greyed and its units are hidden — the server may still hold that seat's units, and a dead board must
   not offer a clickable target. `my` zones are untouched: this is THEIR defeat, not yours. */
body.swu-opp-defeated #theirLeaderSlot,
body.swu-opp-defeated #theirBaseSlot,
body.swu-opp-defeated #theirBaseTabs,
body.swu-opp-defeated #theirPileRow,
body.swu-opp-defeated #theirResourcesSlot {
    filter: grayscale(1) brightness(0.5);
}
body.swu-opp-defeated #theirGroundArenaSlot > *,
body.swu-opp-defeated #theirSpaceArenaSlot > * { display: none !important; }
/* ...and their PLAYMAT with them. Same lesson as the tile: greying only the cards leaves the dead half
   sitting on full-colour art, which reads as more alive than the living half. .swu-playmat-top is the
   opponent side by construction (ApplyCosmeticPlaymats paints it from the current view's oppSeat), so
   this follows the view automatically and never touches the viewer's own mat. */
body.swu-opp-defeated .swu-playmat-top,
body.swu-opp-defeated .swu-m-arena-row.is-theirs:not(#swuTableRight .swu-m-arena-row) { filter: grayscale(1); }
/* The multiplayer table's right column greys per SEAT (.swu-tbl-defeated, swuTableAfterSeatPair), never by "their"/"mine". */

/* THE VIEWER'S OWN half, when THEY are the one who is out (owner ruling 2026-09-25: "keep them in the
   home panels page. with themselves greyed out"). Mirror image of the block above — same treatment, `my`
   selectors — so a dead player's board reads exactly like a dead opponent's rather than like a live one. */
body.swu-self-defeated #myLeaderSlot,
body.swu-self-defeated #myBaseSlot,
body.swu-self-defeated #myBaseTabs,
body.swu-self-defeated #myPileRow,
body.swu-self-defeated #myResourcesSlot,
body.swu-self-defeated #myHandSlot { filter: grayscale(1) brightness(0.5); }
body.swu-self-defeated #myGroundArenaSlot > *,
body.swu-self-defeated #mySpaceArenaSlot > * { display: none !important; }
body.swu-self-defeated .swu-playmat-bot,
body.swu-self-defeated .swu-m-arena-row.is-mine:not(#swuTableRight .swu-m-arena-row) { filter: grayscale(1); }

.swu-home-strip.is-active-turn {
    border-color: rgba(240,192,64,0.55);
    /* ⚠ Two BLURRED layers and no hard ring — the same idiom as 2P's .has-action glow
       (0 0 14px 3px + 0 0 4px 1px of the accent), scaled up for a tile-sized target. The first
       version used `0 0 0 2px`, a zero-blur spread, which paints a crisp solid outline: a different
       visual language from everything else on the board. Keep both layers blurred if you retune it. */
    box-shadow: 0 0 26px 6px rgba(240,192,64,0.50), 0 0 8px 2px rgba(240,192,64,0.42);
    filter: brightness(1.18) saturate(1.12);
    transition: box-shadow 0.3s ease, border-color 0.3s ease;
}
.swu-home-strip.is-active-turn .swu-mb-seat { color: #ffd970; }
.swu-mb-turnpill {
    margin-left: 4px; padding: 1px 5px; border-radius: 999px;
    background: var(--accent-strong, #f0c040); color: #1a1206;
    font: 800 8px/1.35 var(--swu-font-label, sans-serif); letter-spacing: 0.1em;
    text-transform: uppercase; vertical-align: middle; white-space: nowrap;
}
/* Initiative holder. Cyan, matching the initiative token's own palette and deliberately NOT the
   amber of the turn pill — "acts next" and "holds the initiative" are different facts and a seat can
   hold both at once. Outlined while unclaimed, filled once claimed for the round. */
.swu-mb-initpill {
    margin-left: 4px; padding: 1px 5px; border-radius: 999px;
    background: transparent; color: #7fe3ef; border: 1px solid rgba(127,227,239,0.85);
    font: 800 8px/1.35 var(--swu-font-label, sans-serif); letter-spacing: 0.1em;
    text-transform: uppercase; vertical-align: middle; white-space: nowrap;
}
.swu-mb-initpill.is-claimed { background: rgba(127,227,239,0.92); color: #062227; border-color: transparent; }
/* The pills only exist on the strips they belong to, so no :not() is needed to hide them elsewhere. */
.swu-home-strip .hs-seat { font-weight: 800; color: #eef; }
.swu-home-strip .hs-base { color: #f0c040; }
.swu-home-strip .hs-leaders { display: flex; gap: 4px; }
.swu-home-strip .hs-leader { padding: 1px 5px; border-radius: 4px; background: rgba(255,255,255,0.06); }
.swu-home-strip .hs-leader.is-exhausted { opacity: 0.5; }
.swu-home-strip .hs-leader.is-deployed  { color: #7fd; }

/* Mini-board tile (replaces the text strip content). Class stays .swu-home-strip; its rows use .swu-mb-*
   so the tile is a shrunk board: row 1 [leaders … base … Zoom-in], then full-width [Space] and [Ground]
   arena rows. Cards are clickable targets during a decision; the Zoom-in button opens the matchup. */
.swu-home-strip { position: relative; flex-direction: column; align-items: stretch; gap: 6px; padding: 8px; max-width: 46%; cursor: default; }
.swu-mb-r1 { display: flex; align-items: center; gap: 5px; }
.swu-mb-seat { font-weight: 800; color: #eef; margin-right: 2px; }
/* A named seat label (swuSeatLabelHtml): "username P3". The name truncates so a long one cannot push the
   leaders, base and Zoom button off the tile; the full "username (P3)" is in the title tooltip. */
.swu-mb-seat.has-name, .swu-sr-seat.has-name { display: inline-flex; align-items: baseline; gap: 4px; min-width: 0; }
.swu-seat-name { display: inline-block; max-width: 140px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
/* Phone row: the label is the one item allowed to SHRINK, so a long name gives way to the leaders, base, arena
   counts and Zoom button instead of pushing Zoom off the row (measured: a fixed 84px cap overflowed a 400px row). */
.swu-sr-seat.has-name { flex: 0 1 auto; overflow: hidden; }
.swu-sr-seat .swu-seat-name { max-width: 84px; min-width: 0; flex: 0 1 auto; }
.swu-seat-pn { font-weight: 600; font-size: 0.78em; opacity: 0.7; }
.swu-mb-spacer { flex: 1 1 auto; }
.swu-mb-card { position: relative; border-radius: 3px; border: 1px solid #10151f;
    background-size: cover; background-position: center; box-shadow: 0 1px 2px rgba(0,0,0,0.5); }
/* LANDSCAPE, ~628:450 — the real proportions of a leader card. This was 26x36 (portrait), which is a
   unit's shape, not a leader's; the art was cropped to fit it. Keep the ratio if you retune the size. */
.swu-mb-leader { --swu-mb-leader-w: 40px;
    width: var(--swu-mb-leader-w); height: calc(var(--swu-mb-leader-w) * 0.717); }
/* LANDSCAPE, ~628:450 — the real proportions of a BASE card, same treatment as the leader above.
   It was 44x30 (ratio 1.467) holding the 450x450 concat crop, so cover discarded 29% of the image's
   height. The thumbnail now draws the WHOLE card from WebpImages (628x450), and deriving the height
   from the width means cover has nothing left to crop. Keep the ratio if you retune the size. */
.swu-mb-base   { --swu-mb-base-w: 44px;
    width: var(--swu-mb-base-w); height: calc(var(--swu-mb-base-w) * 0.717);
    display: flex; align-items: center; justify-content: center; }
/* SQUARE, 1:1 — a unit thumbnail draws the concat crop (450x450), not the portrait card. See the
   folder choice in unitHtml(). --swu-mb-unit is the single knob; the arena grid below derives its
   track height and floor from it, so retuning the size never needs a second edit. */
.swu-mb-unit   { width: var(--swu-mb-unit, 30px); height: var(--swu-mb-unit, 30px); }
/* Base thumbnail corners — Force top-right, Epic-Action-Used bottom-right, matching where the full
   board puts them. Absolute, so they add no width to row 1. The centre belongs to the damage token. */
/* Shared corner icon for ANY mini-board card — the base (Force / epic-used) and each leader
   (epic-used). Named for the card, not the base, because both use it. */
.swu-mb-cardicon { position: absolute; right: 2px; z-index: 4; width: 12px; height: 12px;
    filter: drop-shadow(0 1px 2px rgba(0,0,0,0.8)); pointer-events: none; }
.swu-mb-ic-tr { top: 2px; }
.swu-mb-ic-br { bottom: 2px; opacity: 0.94; }
body.swu-home .swu-mb-cardicon { width: 16px; height: 16px; }
/* A leader thumbnail is smaller than the base, so its icon steps down to stay a corner marker rather
   than a lid — the 75x75-on-an-84px-card mistake this file already carries a warning about. */
body.swu-home .swu-mb-leader .swu-mb-cardicon { width: 13px; height: 13px; }
/* Static printed-HP pip — TOP-LEFT, over the card's own printed HP (swuMbBaseHP). Drawn with the board's
   usual HP badge art (swusim-hp_v2.png, the same token .swu-mb-hp and the schema's CurrentHP counter use;
   owner 2026-10-08: "use our usual hp badge"). The art is 96x128 (3:4) but the box is deliberately
   SQUARER (owner, same day: "reduce the badge height to look more square"), so the art is stretched to
   the box (100% 100%), not contained — contain would letterbox it back to 3:4. No z-index: it comes before the damage token in the DOM, so where they touch, the
   damage number paints on top. Click-through, like every other overlay here.
   ⚠ It OVERHANGS the card's top edge on purpose (owner 2026-10-08: "it can fall off the card some") —
   that is where the base health bar runs. The tile's 8px top padding (phone row: 13px) holds the
   overhang; nothing above it clips (all overflow:visible). Lift it further and it crosses the panel. */
.swu-mb-basehp { position: absolute; left: 2px; top: -5px; pointer-events: none;
    width: 12px; height: 13px; display: flex; align-items: center; justify-content: center;
    background: url('./Assets/Icons/swusim-hp_v2.png') center / 100% 100% no-repeat;
    color: #fff; text-shadow: 0 1px 2px #000, 0 0 3px #000;
    font: 800 8px/1 var(--swu-font-label, sans-serif); }
body.swu-home .swu-mb-basehp { top: -7px; width: 18px; height: 20px; font-size: 11px; }
/* The same pip on a FULL-SIZE base card, over its printed-HP corner (swuRenderBaseMaxHpPip — Extra Base HP only).
   Sized as a share of the card (the card element is what the player sees; the <img> is scaled + clipped inside it);
   the font size is set from the card's width in JS. Above the art, below nothing interactive (click-through). */
.swu-basehp-pip { position: absolute; left: -0.5%; top: -0.2%; width: 10%; aspect-ratio: 12 / 13; z-index: 3;
    pointer-events: none; display: flex; align-items: center; justify-content: center;
    background: url('./Assets/Icons/swusim-hp_v2.png') center / 100% 100% no-repeat;
    color: #fff; text-shadow: 0 1px 2px #000, 0 0 3px #000; font-weight: 800; line-height: 1;
    font-family: var(--swu-font-label, sans-serif); }
/* ── Base health bar: New Petranaki HUD depth (spec 2026-10-08) ────────────────────────────────────
   The main menu's chamfer primitive (SharedUI/Sites/SWUSim/css/swusim-menu-2.css, .ch / .inwrap):
   corners cut top-left / bottom-right, a 1px WHOLE-PX steel rim (the menu's --rim-hi / --rim-lo), and a
   sunken plane whose cut is cut − 0.586 × rim so the rim reads the same width on the diagonal. Height
   and cut are per surface: full-size 12px desktop / 7px phone, thin 3px tile / 2px phone row.
   ⚠ The drop-shadow filter is safe here: the bar contains no frosted glass, so the backdrop-root rule
   in swusim-menu-2.css doesn't apply. */
.swu-hb { --hb-cut: 7px; --hb-ci: 6.414px; --hb-c: #c9ced6;
    position: relative; height: 12px; pointer-events: none;
    filter: drop-shadow(0 1px 1.5px rgba(0,0,0,.75)); }
.swu-hb-rim { position: absolute; inset: 0;
    clip-path: polygon(var(--hb-cut) 0, 100% 0, 100% calc(100% - var(--hb-cut)), calc(100% - var(--hb-cut)) 100%, 0 100%, 0 var(--hb-cut));
    background: linear-gradient(180deg, rgba(196,214,238,.60), rgba(120,142,172,.18) 76%); }
.swu-hb-plane { position: absolute; inset: 1px; overflow: hidden;
    clip-path: polygon(var(--hb-ci) 0, 100% 0, 100% calc(100% - var(--hb-ci)), calc(100% - var(--hb-ci)) 100%, 0 100%, 0 var(--hb-ci));
    background: linear-gradient(180deg, #232930 0%, #3a414c 55%, #454e5b 100%);
    box-shadow: inset 0 2px 2px -1px rgba(0,0,0,.6); }
.swu-hb-fill { position: absolute; left: 0; top: 0; bottom: 0;
    background: linear-gradient(180deg, color-mix(in oklab, var(--hb-c) 55%, white) 0%, var(--hb-c) 42%, color-mix(in oklab, var(--hb-c) 68%, black) 100%);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.45), inset -1px 0 0 rgba(255,255,255,.65);
    transition: width 420ms cubic-bezier(.2,.8,.2,1); }
body.swu-hb-still .swu-hb-fill { transition: none; }
/* "Turn off health bars" (Profile → Game Settings / gear menu): every bar goes, full-size and tile. The
   Twin Suns HP badge (.swu-mb-basehp) is NOT a bar and stays. Hiding the containers also gives back the
   gap the full-size bars opened between the 1v1 bases. */
body.swu-hb-off .swu-hb, body.swu-hb-off .swu-base-health { display: none !important; }
/* "Reduce board animations" (gear menu, owner 2026-10-09): stops the two pulses that run for the whole
   game — the arena HUD frame glow (.swu-arena-glow, desktop + phone) and the turn-indicator glyphs.
   Any never-ending animation keeps the browser compositing a frame on every display refresh, which on a
   machine without GPU acceleration measured ~100% of a core on an idle board with both running. The
   frame stays at its static dim look (glow hidden); the turn glyphs stay fully visible, just still. */
body.swu-board-calm .swu-arena-glow { animation: none !important; opacity: 0 !important; }
body.swu-board-calm #turn-miasma-overlay .turn-edge-core,
body.swu-board-calm #turn-miasma-overlay .turn-edge-glyph::before,
body.swu-board-calm #turn-miasma-overlay .turn-edge-glyph::after { animation: none !important; }
/* Fill its container. ⚠ The phone layout's `.swu-m-center > div { display: flex }` makes the container a
   flex box, and an unsized child of one shrinks to 0px wide. */
.swu-base-health > .swu-hb { width: 100%; }
/* Thin bars (tiles): no room for a rim at 2–3px; they keep the cut, the shading and the lift. */
.swu-hb--thin .swu-hb-rim { display: none; }
.swu-hb--thin .swu-hb-plane { inset: 0;
    clip-path: polygon(var(--hb-cut) 0, 100% 0, 100% calc(100% - var(--hb-cut)), calc(100% - var(--hb-cut)) 100%, 0 100%, 0 var(--hb-cut)); }
/* Tile bar: along the thumbnail's TOP EDGE, from the HP badge's right edge (badge left + width) to 14%
   short of the right edge: the aspect icon starts at 88% of every base card. 2–3px keeps it above the
   title plate (7.4% of the card's height). Compact tiles: 12px badge at 2px → starts at 14px. */
.swu-mb-base .swu-hb--thin, .swu-sr-base .swu-hb--thin { position: absolute; top: 0; right: 14%;
    left: 14px; height: 2px; --hb-cut: 1px; }
body.swu-home .swu-mb-base .swu-hb--thin { left: 20px; height: 3px; --hb-cut: 2px; }

/* Effects column between the base and Zoom-in: THREE fixed rows, filled in arrival order.
   ⚠ Fixed width and height ALWAYS, empty or not — row 1 must stay identical across tiles. */
.swu-mb-fx { display: flex; flex-direction: column; justify-content: space-between;
    flex: 0 0 auto; width: 20px; height: 30px; margin-left: 4px; }
.swu-mb-fxrow, .swu-mb-fxchip { height: 8px; border-radius: 4px; }
.swu-mb-fxrow { background: rgba(255,255,255,0.05); }
.swu-mb-fxchip { display: flex; align-items: center; justify-content: center;
    font: 900 8px/1 var(--swu-font-label, sans-serif); box-shadow: 0 1px 2px rgba(0,0,0,0.6); }
.swu-mb-fxchip-fort   { background: #bec4ce; color: #14181f; cursor: pointer; }
.swu-mb-fxchip-arrest { background: #daa520; color: #1a1206; cursor: pointer; }
body.swu-home .swu-mb-fx { width: 26px; height: 46px; margin-left: 6px; }
body.swu-home .swu-mb-fxrow, body.swu-home .swu-mb-fxchip { height: 13px; border-radius: 6px; }
body.swu-home .swu-mb-fxchip { font-size: 11px; }
.swu-mb-card.is-exhausted { transform: rotate(8deg); filter: brightness(0.55) saturate(0.6); }
/* ⚠ A ROTATED SQUARE IS BIGGER THAN THE SQUARE. rotate(8deg) grows an NxN card's axis-aligned box to
   N*(cos8+sin8) = N*1.129 — 13% wider AND taller. At the old 34px thumbnail that was 4px nobody saw;
   on today's ~80px card it is ~10px in every direction, which is what made the enlarged tiles read as
   overlapping (a tapped unit's corners crossed into the next row and column, on top of gaps that had
   not grown with the cards). Scaling down by the same factor makes the ROTATED box match the card's
   own footprint, so the tilt costs no layout space at all and the grid tracks stay honest.
   ⚠ Units only. A leader/base thumbnail sits on row 1 with room around it and keeps the full tilt. */
.swu-mb-unit.is-exhausted { transform: rotate(8deg) scale(0.886); }
/* ── DEPLOYED leader: the same placeholder the full board draws ───────────────────────────────────
   A deployed leader's real card is the UNIT in the arena; the leader slot is an empty frame. The full
   board says so explicitly (GameLayout.php: hide the card, dotted ring, the word DEPLOYED), and the
   preview tile said it with a 1px dashed edge and 60% opacity — which reads as "dimmed", not "not
   here", and left the art competing with the units below it for attention.
   ⚠ ONE BOX PER LEADER, not one around the pair. That falls out of anchoring ring + caption to each
   leader's OWN span, which is the same fix GameLayout.php documents: put it on .swu-leader-slot-wrap
   and a Twin Suns seat gets a single ring around both slots reading "DEPLOYED DEPLOYED", and a seat
   with only one leader deployed makes the other look gone too.
   ⚠ background-image needs !important — swuRenderMiniBoard writes the art as an INLINE style, which a
   plain stylesheet declaration cannot beat. */
.swu-mb-leader.is-deployed {
    background-image: none !important; background-color: rgba(0,0,0,0.34);
    outline: 2px dotted rgba(255,255,255,0.30); outline-offset: -2px;
    display: flex; align-items: center; justify-content: center; opacity: 1;
    /* ⚠ Undo .is-exhausted's brightness(0.55). That dim exists to grey out ART; a placeholder has no
       art to grey, so all it did was make the caption on an exhausted deployed leader hard to read
       against the ring. The TILT is kept — it still carries the exhaust state. */
    filter: none; }
.swu-mb-leader.is-deployed > * { opacity: 0; pointer-events: none; }   /* as the full board does */
.swu-mb-leader.is-deployed::after {
    content: "DEPLOYED"; white-space: nowrap; pointer-events: none;
    /* SCALED, not pinned: the caption has to fit inside a box whose width changes between the compact
       and home tiles. 0.135em-of-the-box with tight tracking puts "DEPLOYED" at ~73% of the inner
       width at every size, so it never touches the ring. The full board can afford 0.18em tracking in
       a much larger slot; here tracking is the first thing that overflows. */
    font: 700 calc(var(--swu-mb-leader-w) * 0.135)/1 var(--swu-font-label, sans-serif);
    letter-spacing: 0.06em; color: rgba(200,151,30,0.78); }
/* The tilt is written on the span, so the caption inherits it and reads diagonally — counter-rotate,
   exactly as GameLayout.php does for the same reason. Mini cards tilt 8deg (not the board's 9deg). */
.swu-mb-leader.is-deployed.is-exhausted::after { transform: rotate(-8deg); }
/* Damage counter — matches the 2-player board (schema: Damage=Image(swusim-damage.png, Position=Center,
   TextColor=White)): the damage token centered on the card with the white number over it. */
.swu-mb-dmgcounter { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%);
    display: flex; align-items: center; justify-content: center; pointer-events: none;
    background: url('./Assets/Icons/swusim-damage.png') center / contain no-repeat;
    color: #fff; font-weight: 800; text-shadow: 0 1px 2px #000;
    width: 20px; height: 20px; font-size: 11px; }
.swu-mb-base .swu-mb-dmgcounter { width: 24px; height: 24px; font-size: 12px; }
/* Scaled off the card rather than pinned: the token used to be 26px on a 34px card (nearly a lid), and
   the same 26px on today's 74px card would read as a speck. 0.42 keeps it the same fraction of the
   card at every size the media query can produce. */
body.swu-home .swu-mb-unit .swu-mb-dmgcounter { width: calc(var(--swu-mb-unit) * 0.42);
    height: calc(var(--swu-mb-unit) * 0.42); font-size: calc(var(--swu-mb-unit) * 0.22); }
body.swu-home .swu-mb-base .swu-mb-dmgcounter { width: 34px; height: 34px; font-size: 17px; }
/* ── Live power / HP on a mini unit ──────────────────────────────────────────────────────────────
   Sits ON the printed pair in the concat crop's bottom corners, using the board's own token art so the
   preview and the zoomed board read alike.
   ⚠ These REPLACE misleading information rather than adding clutter: the art's printed numbers are
   wrong for any upgraded unit, and the tile has no other way to say so.
   ⚠ Scaled off --swu-mb-unit like everything else on this card; a px size tuned at one card size is a
   speck or a lid at another. */
.swu-mb-pw, .swu-mb-hp { position: absolute; z-index: 5; pointer-events: none;
    /* ⚠ NEGATIVE insets on purpose — the tokens sit PROUD of the card's bottom corners, pushed out and
       down so they clear the centre line where the damage token and the keyword badge strip live. The
       spill is what .swu-mb-row's padding-inline / padding-bottom exist to hold: without that padding
       the grid clips (overflow-x:auto forces overflow-y) and the outer half of each token is sliced
       clean off. If you push these further out, grow that padding to match. */
    bottom: calc(var(--swu-mb-unit) * -0.02);
    width: calc(var(--swu-mb-unit) * 0.30); height: calc(var(--swu-mb-unit) * 0.30);
    display: flex; align-items: center; justify-content: center;
    background-position: center; background-size: contain; background-repeat: no-repeat;
    color: #fff; text-shadow: 0 1px 2px #000, 0 0 3px #000;
    font: 800 calc(var(--swu-mb-unit) * 0.155)/1 var(--swu-font-label, sans-serif); }
.swu-mb-pw { left:  calc(var(--swu-mb-unit) * -0.07);
    background-image: url('./Assets/Icons/swusim-power_v2.png'); }
.swu-mb-hp { right: calc(var(--swu-mb-unit) * -0.07);
    background-image: url('./Assets/Icons/swusim-hp_v2.png'); }
/* ── Keyword badges + overlays on a mini unit thumbnail ───────────────────────────────────────────
   The preview's stand-in for the schema's `Counters: Has*=Image(...,Position=Bottom)` and
   `Overlay: HiddenUnattackable/HasSentinel`, which a background-image span never receives.
   ⚠ Both are sized off --swu-mb-unit, never in fixed px. Every other fixed-px value on these cards
   has already had to be rewritten once when the tiles grew (see the damage-token and grid-track
   warnings above) — a 12px icon that reads fine on a 30px thumbnail is a speck on a 110px one. */
/* ⚠ SIZE AND OVERHANG ARE THE FULL BOARD'S OWN PROPORTIONS, measured off a live board rather than
   guessed: the badge is 0.221 of the card's width and hangs 0.13 of it BELOW the card's bottom edge
   (so a bit over half the icon sits off the card). Matching the fractions is what makes a preview
   thumbnail and the card you get from "Zoom in" read as the same object at two sizes. */
.swu-mb-kw { position: absolute; left: 0; right: 0; z-index: 5;
    bottom: calc(var(--swu-mb-unit) * -0.13);
    display: flex; justify-content: center; align-items: flex-end;
    gap: calc(var(--swu-mb-unit) * 0.02); pointer-events: none; }
/* ⚠ The width is a min() of "the size I want" and "the share that actually fits", because a unit can
   carry several keywords at once (Grit + Bounty, Hidden + Restore, and Coordinate on top). At a fixed
   size four badges overflow the card and collide with the neighbouring thumbnail in the arena grid;
   dividing by --swu-mb-nb (written per-card by swuMbUnitBadges) lets a busy unit shrink its own strip
   instead. A single-badge unit is unaffected — the first term wins. */
.swu-mb-kw img { display: block; height: auto;
    width: min(calc(var(--swu-mb-unit) * 0.221),
               calc(var(--swu-mb-unit) * 0.92 / var(--swu-mb-nb, 1)));
    filter: drop-shadow(0 1px 2px rgba(0,0,0,0.9)); }
/* ── Active turn-effect badge ────────────────────────────────────────────────────────────────────
   TOP-LEFT, purple — the same corner and colour the full board uses for DisplayEffects, so the two
   views agree. Geometry deliberately matches the upgrade badge on the opposite corner: the two are
   read as a pair ("what is on this unit" / "what is happening to it"), and a mismatched size would
   make one look more important than the other.
   ⚠ Top-left is the LAST free corner on a mini unit — top-right is the upgrade badge, the centre is
   the damage token, the bottom corners are live power/HP and the bottom edge is the keyword strip.
   Anything added after this has to share. */
.swu-mb-fxbadge { position: absolute; z-index: 6; cursor: pointer; box-sizing: border-box;
    top: calc(var(--swu-mb-unit) * 0.03); left: calc(var(--swu-mb-unit) * 0.035);
    min-width: calc(var(--swu-mb-unit) * 0.26); height: calc(var(--swu-mb-unit) * 0.235);
    padding: 0 calc(var(--swu-mb-unit) * 0.04);
    border-radius: calc(var(--swu-mb-unit) * 0.12);
    display: flex; align-items: center; justify-content: center;
    background: #6b3fa0; color: #fff;
    border: 1px solid rgba(0,0,0,0.75);
    box-shadow: 0 1px 3px rgba(0,0,0,0.8);
    font: 800 calc(var(--swu-mb-unit) * 0.155)/1 var(--swu-font-label, sans-serif); }
.swu-mb-fxbadge:hover { background: #7d4cbb; border-color: var(--accent-strong, #f0c040); }
/* ── Attached-upgrade count badge ────────────────────────────────────────────────────────────────
   White pill, black digit, top-right of the unit. Deliberately the INVERSE of every other marker on a
   mini card (the damage token is red, the keyword badges are dark art icons, the effect chips are
   grey/gold) so it reads as a count rather than as another status icon, and stays legible over any
   card art underneath it.
   ⚠ Top-right is the one free corner: the damage token owns the centre, the keyword badges own the
   bottom edge, and the title band owns the top. Placed anywhere else it covers information.
   ⚠ Sized off --swu-mb-unit, never px — a badge tuned at one card size is a speck or a lid at another.
   ⚠ Costs NO height: it sits inside the card box, so the arena grid's tight vertical budget (see the
   min-height note) is untouched. */
.swu-mb-upgcount { position: absolute; z-index: 6; cursor: pointer; box-sizing: border-box;
    /* ⚠ HEIGHT IS BOUNDED BY THE DAMAGE TOKEN, which is centred and 0.42 of a card tall — its top edge
       therefore sits at ~0.29 of the card. top(0.03) + height(0.235) = 0.265 leaves real clearance;
       at 0.035 + 0.26 = 0.295 the two rectangles measurably touched. min-width stays wider than the
       height so a two-digit count still reads as a pill rather than being squeezed. */
    top: calc(var(--swu-mb-unit) * 0.03); right: calc(var(--swu-mb-unit) * 0.035);
    min-width: calc(var(--swu-mb-unit) * 0.26); height: calc(var(--swu-mb-unit) * 0.235);
    padding: 0 calc(var(--swu-mb-unit) * 0.04);
    border-radius: calc(var(--swu-mb-unit) * 0.12);
    display: flex; align-items: center; justify-content: center;
    background: #f4f4f4; color: #10151f;
    border: 1px solid rgba(0,0,0,0.75);
    box-shadow: 0 1px 3px rgba(0,0,0,0.8);
    font: 800 calc(var(--swu-mb-unit) * 0.155)/1 var(--swu-font-label, sans-serif); }
.swu-mb-upgcount:hover { background: #fff; border-color: var(--accent-strong, #f0c040); }
/* ── Captive count badge ─────────────────────────────────────────────────────────────────────────
   A GOLDENROD CIRCLE directly under the upgrade pill. Captives are split out of the upgrade count
   because a held card is not a buff, and the colour is the same goldenrod as the base tile's ARRESTED
   chip (.swu-mb-fxchip-arrest) and the full board's .swu-base-tab-arrest, so "someone is being held"
   reads identically wherever it appears.
   ⚠ Shape carries the meaning as much as the colour does: the upgrade badge is a PILL, this is a
   CIRCLE, so the two are distinguishable at thumbnail size and by a colour-blind player.
   ⚠ Stacked below the upgrade pill — top(0.03) + pill height(0.235) + a 0.02 gap = 0.285, which still
   clears the centred damage token's top edge at ~0.29. Keep that sum under 0.29 if either is retuned.
   ⚠ A circle cannot grow for a 2-digit count without becoming an oval, and it does not need to: a unit
   holding 10+ captives does not exist. It is sized to the pill's height so the two align. */
.swu-mb-capcount { position: absolute; z-index: 6; cursor: pointer; box-sizing: border-box;
    top: calc(var(--swu-mb-unit) * 0.285); right: calc(var(--swu-mb-unit) * 0.035);
    width: calc(var(--swu-mb-unit) * 0.235); height: calc(var(--swu-mb-unit) * 0.235);
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    background: rgba(218,165,32,0.92); color: #1a1205;
    border: 1px solid rgba(0,0,0,0.75);
    box-shadow: 0 1px 3px rgba(0,0,0,0.8);
    font: 800 calc(var(--swu-mb-unit) * 0.155)/1 var(--swu-font-label, sans-serif); }
.swu-mb-capcount:hover { background: rgba(245,196,80,1); border-color: var(--accent-strong, #f0c040); }
/* Full-card overlays. inset:0 rather than width/height:100% so they track the card's border box
   whatever --swu-mb-unit is, and they sit BELOW the damage token and badge strip by DOM order. */
.swu-mb-ov { position: absolute; inset: 0; z-index: 2; pointer-events: none; border-radius: 3px;
    background-position: center; background-size: cover; background-repeat: no-repeat; }
.swu-mb-ov-hidden { background-image: url('./Assets/Overlays/smoke-overlay.webp'); }
/* Image overlays read brighter (player feedback 2026-10-23: "overlays in general are not bright enough"): the full board's
   schema overlays (.card-image-overlay, Core's renderer) AND these preview-tile copies get the same light lift, so a thumbnail
   and its "Zoom in" card still match. Image overlays only — the exhausted dimming layer is meant to darken and is untouched.
   Visual check: SWUSim/Tests/Visual/Overlays_SentinelAndHidden_*.md; automated: DevTools/ui-harness/swusim-overlay-brightness-xbrowser.mjs. */
.card-image-overlay, .swu-mb-ov { filter: brightness(1.2); }
/* Sentinel keeps the schema's opacity (0.88 — raised from 0.71 on 2026-10-23, "too transparent"; keep the two equal) and scale (1.15), but NOT its -4px offset — the wall
   has to sit lower here than the schema's number produces.
   ⚠ WHY THE SCHEMA'S GEOMETRY DOES NOT TRANSFER. tech-wall.webp is SQUARE (413x405). The full board
   draws it over a PORTRAIT card, where `cover` crops the sides and the wall's bars land near the card
   edges; a thumbnail is SQUARE, so `cover` fits it exactly and the same numbers put the wall's emblem
   over the title and its bottom bar well short of the card's bottom. Reproducing the board's box
   geometry exactly (measured: overlay bottom 2.2% below the card) gives the WRONG picture here.
   ⚠ MOVED VIA background-position, NOT transform. A transform big enough to place the wall correctly
   pushed the element 17.5% of a card below its own box — measured at 5px INTO the thumbnail on the
   next grid row, whose gap is only 8% of a card. A background is clipped to the padding box, so the
   art moves and nothing can ever bleed into the row below. Keep it that way if you retune this. */
.swu-mb-ov-sentinel { background-image: url('./Assets/Overlays/tech-wall.webp'); opacity: 0.88;
    background-size: 115% 115%;
    /* ⚠ THE ONE KNOB. Tuned against both failure directions on a live board: the schema's own offset
       put the wall's emblem over the title and its bottom bar well short of the card's bottom ("too
       high"), and +0.025 dropped the bar past the trait strip ("too low"). -0.09 is where the wall's
       OPENING lines up with the card's art window and its top bar clears the title, which is the
       alignment to judge this by — not the schema's numbers, and not the midpoint of the two misses
       (-0.05, which still laid the top bar across the title). Nudge this number, nothing else. */
    background-position: center calc(var(--swu-mb-unit) * -0.09); }
/* Zoom-in button (row 1, right) → opens the you-vs-P{seat} matchup. Height matches the base card in the
   preview so row 1 reads as one aligned strip. */
.swu-mb-zoom { flex: 0 0 auto; cursor: pointer; white-space: nowrap; box-sizing: border-box;
    height: 30px; display: inline-flex; align-items: center;
    padding: 0 10px; border-radius: 7px; font: 700 11px/1 var(--swu-font-label, sans-serif);
    background: var(--swu-surface, rgba(10,20,30,0.9)); border: 1px solid var(--swu-border, #2a3a4a);
    color: var(--accent-strong, #f0c040); }
.swu-mb-zoom:hover { border-color: var(--accent-strong, #f0c040); background: rgba(10,20,30,1); }
body.swu-home .swu-mb-zoom { height: 46px; font-size: 13px; padding: 0 14px; }
/* The two arenas SPLIT the tile's leftover height evenly and keep it whether or not they hold units —
   an empty Space arena collapsing to a label-height sliver while Ground stood full height made two
   equivalent zones look like different kinds of thing, and the tile's lower half was dead space.
   flex:1 1 0 (not min-height) so they stay equal to each other at any tile height. */
/* Stat row: ready/total resources (+credits), deck size, discard size. flex:0 0 auto so it keeps its
   own height and the two arenas below still split everything that is left. */
.swu-mb-r2 { display: flex; align-items: center; gap: 10px; flex: 0 0 auto;
    font: 700 10px/1 var(--swu-font-label, sans-serif); color: #dde; }
.swu-mb-stat { display: inline-flex; align-items: baseline; gap: 4px; padding: 2px 6px;
    border-radius: 4px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.07); }
.swu-mb-statlbl { font-size: 8px; font-weight: 600; letter-spacing: 0.08em; text-transform: uppercase;
    opacity: 0.5; }
/* Only the chips that DO something get a hover affordance, now that the tile itself has none. */
/* RES is STATIC — reserved for "NN/NN +NN" and never resized by its contents. A chip that grew when a
   seat gained credits shifted everything after it, so the same fact sat in a different place on every
   tile. inline-block + min-width rather than a fixed width so an outlier can still overflow legibly
   instead of being clipped. */
.swu-mb-statval { display: inline-block; min-width: 4.9em; text-align: left; }
.swu-mb-pills { display: inline-flex; align-items: center; gap: 6px; margin-left: 2px; }
/* Row-2 pills: the seat-label margin no longer applies now that they sit in their own flex slot. */
.swu-mb-pills .swu-mb-turnpill, .swu-mb-pills .swu-mb-initpill { margin-left: 0; }
.swu-mb-stat-btn { cursor: pointer; }
.swu-mb-stat-btn:hover, .swu-mb-stat-btn:focus-visible {
    border-color: var(--accent-strong, #f0c040); background: rgba(240,192,64,0.12); outline: none; }
/* Gold, matching the main board's "+ N" credit chip (.swu-credit-count) — same fact, same colour. */
/* ⚠ 5px, and the RES value box reserves 4.9em (64px at the home font size) for it. The widest real
   value, "10/12 +12", measures 60px with this gap — inside the reserve, so the chip still never grows.
   Widen this and re-measure, or a 2-digit seat silently pushes the chip out again. */
.swu-mb-statcred { color: #f2c14e; margin-left: 5px; }
body.swu-home .swu-mb-r2 { font-size: 13px; gap: 12px; }
body.swu-home .swu-mb-statlbl { font-size: 9px; }

.swu-mb-arena { background: rgba(0,0,0,0.35); border: 1px solid #1c2438; border-radius: 5px; padding: 4px; min-width: 0;
    display: flex; flex-direction: column; flex: 1 1 0; }
/* SPACE = silver, GROUND = sandy brown. On a playmat-less tile the fill is uniform, so the border is
   the ONLY thing telling the two arenas apart at preview size — the colour carries real information
   there, not decoration. Kept at ~0.7 alpha so it reads as a material edge rather than a UI accent
   competing with the amber active-turn ring.
   ⚠ NOT colour-only: each box still prints its "SPACE"/"GROUND" tag, so the distinction survives a
   colourblind viewer — same rule the active-turn pill follows. */
.swu-mb-arena--space  { border-color: rgba(202, 212, 224, 0.70); }   /* silver */
.swu-mb-arena--ground { border-color: rgba(198, 160,  99, 0.70); }   /* sandy brown */
/* flex-start, not the default stretch: the row now has height to spare, and stretch would pull a
   thumbnail that has no explicit height out of shape.
   ⚠ min-height = one unit thumbnail, and the arena above must NOT carry `min-height: 0`. Together
   those are what stop the arenas collapsing: flex:1 1 0 alone lets a flex item shrink past its
   content, and on the short mobile tile both arenas duly shrank to 10px — padding and border, no
   cards — while looking fine on the roomy desktop tile. Leaving min-height at its `auto` default
   floors each arena at label + one card row, so the split stays even AND nothing disappears. */
/* ⚠ GRID, NOT WRAPPING FLEX. The arena fills ACROSS then DOWN (owner request 2026-10-03; it was down-
   then-across): a fixed row count plus an explicit column count of ceil(units / rows), flowing by ROW,
   so unit 1 sits right of unit 0. --swu-mb-rows literally is "how many rows this arena shows", and
   everything past the visible width is reached by scrolling sideways. The column count comes inline from
   swuMbRowOpen() as --swu-mb-c1 / --swu-mb-c2 (CSS cannot round inside repeat()); which one applies is
   chosen beside the --swu-mb-rows rules below — keep those two pairs in step.
   ⚠ `flex-flow: column wrap` expresses the same intent and was rejected: a column-wrap flex container
   does not reliably grow its SCROLLABLE width in Gecko/WebKit, so the overflow columns exist but
   cannot be scrolled to — the exact failure this layout must not have. A grid container's scroll width
   always tracks its columns.
   ⚠ overflow-y stays HIDDEN, not visible: `visible` on one axis forces the other to `auto` (the trap
   documented on the arena columns in GameLayout.php), which would put a vertical scrollbar in a box
   whose whole point is that it has exactly N rows. */
/* ⚠ GAPS SCALE WITH THE CARD, they are not a constant. A flat 5px was invisible at the old 34px
   thumbnail and read as "stuck together" the moment the cards tripled in size — spacing has to stay
   the same FRACTION of the card or the grid gets denser as it gets bigger. Column gap is the larger of
   the two because horizontal crowding is what makes a row unreadable; rows are already separated by
   the track's own headroom. */
/* ⚠ padding-bottom and row-gap BOTH carry the badge overhang (0.13 of a card, above). This grid
   CLIPS — `overflow-x: auto` forces overflow-y to a non-visible value, so a badge hanging past the
   card CANNOT bleed out of the row box and simply gets sliced. padding-bottom is what keeps the LAST
   row's badges whole; row-gap (was 0.08, which is under the overhang) is what stops a badge landing
   on top of the card in the row below. If you retune the overhang, retune all three together — and
   the min-height below, which has to account for both or the arena box shrinks under its content. */
/* ⚠ padding-inline exists so the power/HP counters can sit PROUD of the card's side corners without
   being sliced. This grid clips (overflow-x:auto forces overflow-y), and a counter hanging past the
   first or last card in a row was cut off flat at the container edge — the token lost its outer half.
   Keep this at least as large as the counters' negative left/right inset. */
.swu-mb-row { display: grid; padding-bottom: calc(var(--swu-mb-unit) * 0.14); flex: 1 1 auto;
    padding-left: calc(var(--swu-mb-unit) * 0.09); padding-right: calc(var(--swu-mb-unit) * 0.09);
    column-gap: calc(var(--swu-mb-unit) * 0.16); row-gap: calc(var(--swu-mb-unit) * 0.16);
    grid-auto-flow: row; grid-auto-columns: max-content;
    grid-template-columns: repeat(var(--swu-mb-c1, 1), max-content);   /* --swu-mb-rows: 1 (the :root default) */
    grid-template-rows: repeat(var(--swu-mb-rows, 1), calc(var(--swu-mb-unit) + 6px));
    justify-content: start; align-content: start;
    overflow-x: auto; overflow-y: hidden;
    /* ⚠ CONTENT-BOX: this min-height is the CONTENT height and padding is added on top of it, so the
       badge overhang's padding-bottom must NOT also be added here. It was, briefly, and the double
       count made each arena ~0.14 of a card too tall; the tile's height is fixed (the strips box is
       pinned between the top of the view and the midline), so the surplus had nowhere to go and the
       tile — which is `overflow: visible` — spilled its first row above its own rounded border and
       its last arena below it. Reported as "it is falling out of the container". Row-gap DOES belong
       here (it is content), padding does not. */
    min-height: calc(var(--swu-mb-rows, 1) * (var(--swu-mb-unit) + 6px)
                     + (var(--swu-mb-rows, 1) - 1) * var(--swu-mb-unit) * 0.16); }
/* ⚠ The TRACK is the card's BORDER box, not --swu-mb-unit. .swu-mb-card is content-box with a 1px
   border, so an N-px card occupies N+2; a track sized to the bare N clips 2px off every row and left
   an empty arena shorter than a populated one. The +4 on top is headroom for .is-exhausted's
   `rotate(8deg)`, whose axis-aligned box is taller than the card — without it a tapped unit's corners
   are sliced off, and overflow-y cannot be opened to let them bleed (see the rule above). */
/* ⚠ NO `--swu-mb-track` VARIABLE — the calc is inlined above ON PURPOSE. A custom property whose value
   contains var() is substituted at COMPUTED-VALUE TIME ON THE ELEMENT THAT DECLARES IT, and the result
   is what inherits. Declaring `--swu-mb-track: calc(var(--swu-mb-unit) + 6px)` here froze it at 36px
   from THIS rule's 30px fallback; overriding --swu-mb-unit on body.swu-home never re-evaluated it, so
   every grid track stayed 36px while the cards grew to ~81px and each one spilled 45px into the row
   below. That is the overlap. Inlining the calc in .swu-mb-row resolves it against the ROW's inherited
   --swu-mb-unit, which is the value that is actually in effect. */
:root { --swu-mb-unit: 30px; --swu-mb-rows: 1; }
.swu-mb-row::-webkit-scrollbar { height: 4px; }
.swu-mb-row::-webkit-scrollbar-thumb { background: #334; border-radius: 2px; }
/* A mini card whose any-player Action I may use (an opponent's TS26_15 C-3P0): the main board's cyan .unit-action glow.
   The bare .unit-action rule (top of this sheet) is the same specificity and EARLIER, so .swu-mb-card's own box-shadow
   above beat it and the class showed nothing. Before .mini-selectable on purpose: during a decision the target cue wins. */
.swu-mb-card.unit-action { cursor: pointer; outline: 2px solid #5fd0ff; outline-offset: 0;
    box-shadow: 0 0 9px 3px #5fd0ff; z-index: 3; }
/* A legal-target mini card during a decision: green glow + clickable (mirrors the main board's
   .selectable-card). Overrides an exhausted card's dim so a valid target still reads clearly. */
.swu-mb-card.mini-selectable { cursor: pointer; outline: 2px solid #2ecc71; outline-offset: 0;
    box-shadow: 0 0 9px 3px rgba(46,204,113,0.9); filter: none; z-index: 3;
    animation: swuGoBackPulse 1.2s ease-in-out infinite; }
.swu-mb-card.mini-selectable:hover { outline-color: #6cff9a; box-shadow: 0 0 13px 4px rgba(46,204,113,1); }
/* A SUBCARD HOST: the offered target is an upgrade/token ON this tile, not the tile itself (bug
   #1068). It glows like any other target — it IS the way to reach that upgrade — but clicking it opens
   the attached-card panel instead of submitting, so the cue says "there is something here to pick"
   rather than promising the unit is the answer. Dashed, to read as "opens something" the way the
   solid ring reads as "is the target".
   ⚠ The upgrade/captive badges must stay clickable in their own right, so the host's cue must never
   cover them: an outline, never an overlay. */
.swu-mb-card.mini-selectable.mini-subcard-host { outline-style: dashed; }
/* An ALREADY-PICKED mini card in a multi-select. Amber, matching the main board's .selected-inline
   (--highlight-color rgba(255,198,46,1)), so a pick reads the same whether it was made on the board
   or from a preview tile. The pulse is dropped: a chosen target is settled, not still asking. */
.swu-mb-card.mini-selectable.mini-selected { outline-color: rgba(255,198,46,1);
    box-shadow: 0 0 11px 3px rgba(255,198,46,0.85); animation: none; }
.swu-mb-card.mini-selectable.mini-selected:hover { outline-color: rgba(255,214,96,1); }
/* ── MZSPLITASSIGN −/+ controls hosted on a PREVIEW TILE ──────────────────────────────────────────
   The engine's overlay is sized for a full board card (26px circles + a 28px readout ≈ 82px wide).
   A tile card is --swu-mb-unit across, which at the small end of the clamp is narrower than that, so
   the controls are re-scaled off the SAME variable instead of being pinned: the overlay can never be
   wider than the thing it sits on, at any viewport the media query can produce.
   ⚠ Scoped to .swu-mb-card. The identical overlay on the real board is untouched — a tile is a
   secondary rendering, not a replacement, and the two must not drift apart in behaviour. */
.swu-mb-card .mzsplit-card-overlay { gap: 1px; padding: 2px 1px; border-radius: 0 0 3px 3px; }
.swu-mb-card .mzsplit-btn { width: calc(var(--swu-mb-unit) * 0.30); height: calc(var(--swu-mb-unit) * 0.30);
    font-size: calc(var(--swu-mb-unit) * 0.20); line-height: calc(var(--swu-mb-unit) * 0.30); }
.swu-mb-card .mzsplit-amount { min-width: calc(var(--swu-mb-unit) * 0.26);
    font-size: calc(var(--swu-mb-unit) * 0.24); }
/* A tile carrying an assignment must read as "in play" even while the arena scrolls: the engine's
   .mzsplit-target-card outline is drawn with outline-offset:-2px, which on a 3px-radius thumbnail sits
   almost on the art. Pull it out so it reads as a ring around the card, matching .mini-selectable. */
.swu-mb-card.mzsplit-target-card { outline-offset: 0; z-index: 3; }

/* Home "replace" mode (shared bits): the preview windows take over the opponent's board region — cards
   scale up to suit the larger area. The container-fill + opponent-zone hiding are per-layout (each
   layout's own zone geometry). Only applies on the home view (body.swu-home). */
body.swu-home .swu-home-strip { max-width: none; justify-content: center; }
body.swu-home .swu-mb-leader { --swu-mb-leader-w: 61px; }   /* landscape, ~628:450 (see .swu-mb-leader) */
/* ⚠ Set the WIDTH ONLY. The height derives from it in .swu-mb-base above (* 0.717) so the box keeps a
   base card's 628:450 ratio and the whole card shows. An explicit height here re-introduces the crop
   the 2026-09-26 change removed — it was `width: 66px; height: 46px`, i.e. ratio 1.435. */
body.swu-home .swu-mb-base   { --swu-mb-base-w: 66px; }
/* The home view REPLACES the opponent's whole board region with these tiles, so the space is there to
   be used — the old 34x48 thumbnails left most of each arena box empty (and a 15-unit board still
   scrolled). Two rows of a much larger square crop is the same footprint spent on legibility.
   ⚠ ROWS ARE GATED ON VIEWPORT HEIGHT, not width. What limits this is the strip region's height —
   .swu-home-strips runs from the top of the board to the midline, i.e. ~half the viewport — and two
   arena boxes at two rows each need ~350px of it. A 1080p screen clears that; a 768p laptop does not
   and drops to one row rather than crushing the cards. Width is irrelevant: a wide-but-short window
   has exactly the same problem. */
/* ⚠ SIZE IS vh-DERIVED, NOT A CONSTANT. The arena box's height comes from the strip region, which is
   half the viewport — so a fixed px card either leaves the box half empty on a tall screen or
   overflows it on a short one. The coefficients are the measured fill: at 1080p a two-row ground box
   has ~195px of interior, i.e. ~95px per track, and one row on a 768p laptop has ~117px. Both are
   deliberately tuned a little UNDER the ideal, because slack at the bottom of the box is invisible
   while one pixel of overflow clips a card. clamp() floors it at legible and caps it so a short-but-
   enormous window does not produce absurd thumbnails. */
body.swu-home { --swu-mb-unit: clamp(52px, 7.1vh, 92px); --swu-mb-rows: 2; }
@media (max-height: 900px) { body.swu-home { --swu-mb-unit: clamp(52px, 11.0vh, 110px); --swu-mb-rows: 1; } }
/* Column count to match each row count above (left→right fill, see .swu-mb-row). Change one, change both. */
body.swu-home .swu-mb-row { grid-template-columns: repeat(var(--swu-mb-c2, 1), max-content); }
@media (max-height: 900px) { body.swu-home .swu-mb-row { grid-template-columns: repeat(var(--swu-mb-c1, 1), max-content); } }
body.swu-home .swu-mb-basedmg { font-size: 18px; }
body.swu-home .swu-mb-dmg { font-size: 10px; }

/* ── Initiative token palette = turn-indicator palette ───────────────────────────
   Green when the initiative sits on MY side, red on the opponent's — matching the
   turn-edge glow (green rgba(64,214,110) / red rgba(222,72,72)). updateInitiative()
   adds .is-mine / .is-theirs; one --init-rgb recolors the cyan token in BOTH layouts.
   No class yet (state unset) → falls back to the layout's base cyan. */
.swu-init-control.is-mine   { --init-rgb: var(--turn-mine-rgb); }
.swu-init-control.is-theirs { --init-rgb: var(--turn-theirs-rgb); }
.swu-init-control.is-mine .swu-init-hex,
.swu-init-control.is-theirs .swu-init-hex { background: rgba(var(--init-rgb), 0.50) !important; }
.swu-init-control.is-mine #swuInitHexText,
.swu-init-control.is-theirs #swuInitHexText {       /* the faded unclaimed rays */
    background:
        repeating-linear-gradient(0deg, transparent 0 0.3px, rgba(var(--init-rgb), 0.55) 1px, transparent 1.7px 3.5px),
        rgba(14,27,42,0.92) !important;
}
.swu-init-control.is-mine .swu-init-fill,
.swu-init-control.is-theirs .swu-init-fill {        /* the claimed fill that rises bottom→top */
    background: linear-gradient(160deg, rgba(var(--init-rgb), 0.96), rgba(var(--init-rgb), 0.78)) !important;
}
.swu-init-control.is-mine.is-takeable .swu-init-hex,
.swu-init-control.is-theirs.is-takeable .swu-init-hex,
.swu-init-control.is-mine.is-claimed .swu-init-hex,
.swu-init-control.is-theirs.is-claimed .swu-init-hex {   /* brighter rim + glow */
    background: rgba(var(--init-rgb), 0.93) !important;
    filter: drop-shadow(0 0 9px rgba(var(--init-rgb), 0.68)) !important;
}

/* ── Leader + base art fill (2P) ────────────────────────────────────────────────
   Goal: the leader/base art FILLS its cell, and an EXHAUSTED card may overflow (the engine
   tilts exhausted cards with transform:rotate on the card container, GameLayout notes the
   ~9° tilt). The earlier mask/blow-up approach was the wrong tool: any clip that contains
   the fill also clips that tilt. So instead we fill with object-fit:cover — it crops to
   fill the box INTERNALLY, so while the card is ready there is no overflow to clip — and we
   leave the wrappers overflow:visible (desktop already requires this for the wide card), so
   the tilt spills out freely instead of being cut. width:100% fills the cell horizontally;
   the box height stays the engine's cardSize. object-position is top-biased toward the art.
   Bases keep their damage counter (a separate centered element). 2P layouts; revisit for 4P. */
#myLeaderWrapper, #theirLeaderWrapper,
#myBaseWrapper,   #theirBaseWrapper { overflow: visible !important; }
/* Stretch + clip the card container (the data-mzid span). It's shrink-wrapped by default,
   so width:100% on the img alone does nothing — stretch it to fill the cell. We also clip
   HERE (overflow:hidden), not on the wrapper above: the span is the element the engine
   tilts (transform:rotate when exhausted), so the clip rotates WITH the card and never cuts
   the tilt, while the wrapper stays overflow:visible so the tilted card spills out freely.
   border-radius rounds the trimmed corners. */
#myLeaderWrapper [data-mzid], #theirLeaderWrapper [data-mzid],
#myBaseWrapper [data-mzid],   #theirBaseWrapper [data-mzid] {
    display: block !important; width: 100% !important;
    overflow: hidden !important; border-radius: 7px;
}
/* selectable-card draws its green highlight as a border on the IMG, which the span clip
   above would eat — re-emit it as the span's own box-shadow (not clipped by the span's own
   overflow), using the engine's dynamic --highlight-color (falls back to green). */
#myLeaderWrapper [data-mzid].selectable-card, #theirLeaderWrapper [data-mzid].selectable-card,
#myBaseWrapper [data-mzid].selectable-card,   #theirBaseWrapper [data-mzid].selectable-card {
    box-shadow: 0 0 12px 2px var(--highlight-color, #3cdc5a),
                inset 0 0 0 2px var(--highlight-color, #3cdc5a) !important;
}
#myLeaderWrapper img[data-orientation='landscape'],
#theirLeaderWrapper img[data-orientation='landscape'],
#myBaseWrapper img[data-orientation='landscape'],
#theirBaseWrapper img[data-orientation='landscape'] {
    width: 100% !important; height: auto !important; display: block !important;
    object-fit: cover !important;
    object-position: 50% 38% !important;
    /* Scale the art up so the black print edge is pushed past the span and clipped by it.
       object-view-box would trim at the source, but it's not honored in this browser.
       --border-trim is the zoom (1 = none); raise it if any black still peeks through. */
    --border-trim: 1.10;
    transform: scale(var(--border-trim));
    transform-origin: center;
    /* Shorten the container from the BOTTOM: a negative bottom margin pulls the span's
       bottom edge up by --bottom-chop, so the span clip trims that much off the bottom
       (object-position keeps the top art). */
    --bottom-chop: 8px;
    margin-bottom: calc(-1 * var(--bottom-chop)) !important;
}
/* ── Twin Suns: two leaders share the slot width (side-by-side square concat crops) ──────
   The single-leader rules above force each leader card to width:100%, so a SECOND leader
   wraps to a new row (stacks). When the wrapper holds a second leader (myLeader-1 /
   theirLeader-1), lay both in one nowrap row and split the width so the square concat crops
   sit side-by-side. A single-leader wrapper never matches :has(), so 2P is unchanged. */
#myLeaderWrapper:has([data-mzid="myLeader-1"]),
#theirLeaderWrapper:has([data-mzid="theirLeader-1"]) { display: flex !important; }
#myLeaderWrapper:has([data-mzid="myLeader-1"]) > span,
#theirLeaderWrapper:has([data-mzid="theirLeader-1"]) > span {
    display: flex !important; flex-wrap: nowrap !important; gap: 4px; width: 100%;
}
#myLeaderWrapper:has([data-mzid="myLeader-1"]) [data-mzid],
#theirLeaderWrapper:has([data-mzid="theirLeader-1"]) [data-mzid] {
    width: 50% !important; flex: 1 1 0 !important; min-width: 0 !important;
}
/* ⚠ img[id$="-img"] — the CARD ART ONLY, not every <img> in the card. Card() gives the art element
   id="<mzID>-img"; the overlays it stacks on top (Epic-Action-Used, the Force token, counter icons)
   are plain <img> with no id. A bare `[data-mzid] img` selector caught those too and, being
   width:100% !important, beat their inline 22px: on an 84px two-leader card the Epic-Action-Used
   icon rendered 75x75 and all but covered the leader. 2P never showed it because this whole block
   only matches a wrapper holding a SECOND leader. */
#myLeaderWrapper:has([data-mzid="myLeader-1"]) [data-mzid] img[id$="-img"],
#theirLeaderWrapper:has([data-mzid="theirLeader-1"]) [data-mzid] img[id$="-img"] {
    width: 100% !important; height: auto !important; object-fit: cover !important;
}
/* The engine's exhausted darkening layer sits 2px inset (its -ovr parent is calc(100%-4px),
   top/left 2px). That was hidden by the card's own dark print border before — but now that
   we trim the border and fill edge-to-edge, the inset leaves a bright ring of art uncovered,
   obvious on a tilted exhausted leader. Expand the layer to cover the full card (it rotates
   with the card already) and match our corner radius. */
#myLeaderWrapper .exhausted-status-overlay-layer,
#theirLeaderWrapper .exhausted-status-overlay-layer,
#myBaseWrapper .exhausted-status-overlay-layer,
#theirBaseWrapper .exhausted-status-overlay-layer {
    inset: -3px !important; width: auto !important; height: auto !important;
    border-radius: 7px !important;
}
/* ── The multiplayer table's second column (#swuTableRight, TableRightColumn.php) ─────────────────────────────────────────
   Its leader / base wrappers are named by seat (#p3LeaderWrapper, #p4BaseWrapper), so none of the id rules above reached them and
   the other players' leaders and bases came out a different size and shape from yours (owner, 2026-11-22: "the card sizes of the
   leaders and base on desktop for the other players are still wonky"). The same rules, by suffix, for that column only.
   swusim-table-bases-arenas-xbrowser.mjs */
#swuTableRight [id$="LeaderWrapper"], #swuTableRight [id$="BaseWrapper"] { overflow: visible !important; }
#swuTableRight [id$="LeaderWrapper"] [data-mzid], #swuTableRight [id$="BaseWrapper"] [data-mzid] {
    display: block !important; width: 100% !important;
    overflow: hidden !important; border-radius: 7px;
}
#swuTableRight [id$="LeaderWrapper"] img[data-orientation='landscape'],
#swuTableRight [id$="BaseWrapper"] img[data-orientation='landscape'] {
    width: 100% !important; height: auto !important; display: block !important;
    object-fit: cover !important; object-position: 50% 38% !important;
    --border-trim: 1.10; transform: scale(var(--border-trim)); transform-origin: center;
    --bottom-chop: 8px; margin-bottom: calc(-1 * var(--bottom-chop)) !important;
}
#swuTableRight [id$="LeaderWrapper"]:has([data-mzid$="Leader-1"]) { display: flex !important; }
#swuTableRight [id$="LeaderWrapper"]:has([data-mzid$="Leader-1"]) > span {
    display: flex !important; flex-wrap: nowrap !important; gap: 4px; width: 100%;
}
#swuTableRight [id$="LeaderWrapper"]:has([data-mzid$="Leader-1"]) [data-mzid] {
    width: 50% !important; flex: 1 1 0 !important; min-width: 0 !important;
}
#swuTableRight [id$="LeaderWrapper"]:has([data-mzid$="Leader-1"]) [data-mzid] img[data-orientation='landscape'] {
    width: 100% !important; height: auto !important; object-fit: cover !important;
}
#swuTableRight [id$="LeaderWrapper"] .exhausted-status-overlay-layer,
#swuTableRight [id$="BaseWrapper"] .exhausted-status-overlay-layer {
    inset: -3px !important; width: auto !important; height: auto !important; border-radius: 7px !important;
}
/* The span above clips, which would eat a lit target's glow (drawn on the <img>): re-draw it on the span, as .selectable-card is. */
#swuTableRight [id$="LeaderWrapper"] [data-mzid].swu-table-target, #swuTableRight [id$="BaseWrapper"] [data-mzid].swu-table-target {
    box-shadow: 0 0 12px 2px rgba(100,250,0,.5), inset 0 0 0 2px rgba(100,250,0,.85) !important;
}
#swuTableRight [id$="LeaderWrapper"] [data-mzid].swu-table-picked, #swuTableRight [id$="BaseWrapper"] [data-mzid].swu-table-picked {
    box-shadow: 0 0 14px 2px rgba(255,198,46,.9), inset 0 0 0 2px rgba(255,198,46,1) !important;
}

/* ── SWUSim decision-button sweep REMOVED (Tier 2 / Phase 2) ────────────────────
   The MZChoose/MZMultiChoose/MZSplitAssign + inline-multi buttons now carry the shared
   .btn/.btn-primary/.btn-secondary/.btn-danger/.btn-success classes (Tier 1), so their
   HUD skin comes from button.css + hud.tokens.css (loaded in-game by NextTurn). The old
   !important overrides here were redundant and have been deleted (see spec §4.6). Only the
   selection-message LAYOUT below is kept (not button skin). */

/* (inline-multi button skin removed — now .btn/.btn-primary/.btn-secondary from Tier 1.)
   Message gets its own first line; the "N selected / M max" counter + controls drop
   to a second line (msgSpan is the panel's first child). */
#selection-message:has(#inline-multi-confirm) > span:first-child { flex-basis: 100% !important; }
#selection-message:has(#inline-multi-confirm) #inline-multi-counter { margin-top: 2px !important; }
/* Override the engine's hardcoded inline navy gradient on the selection prompt so the panel
   fill follows the theme scrim (sandy dark-brown under petranaki-hud, cyan-navy under hud). */
#selection-message { background: var(--panel-scrim) !important; }
/* Same for the mz-choose popup modal's navy backdrop — recolor ONLY the modal's own background
   layer (keeping its parchment sheen). Its card buttons/images are children that render above
   this, so unlike the blanket panel fill this never covers content (hence the earlier exclusion
   doesn't apply to a plain background swap). */
#mzchoose-popup > div {
  background: linear-gradient(180deg, rgba(244,236,219,0.12), rgba(255,255,255,0.02)), var(--panel-scrim) !important;
}
/* Game-over inner panels (stats container + the Save-Replay box) carry their own hardcoded
   navy from the engine/replay stylesheets. Recolor them to a subtle dark inset so they read as
   recessed regions over the now-themed #game-over-overlay, on any theme. */
#game-over-stats,
.match-replay-stats-actions { background: rgba(0,0,0,0.20) !important; }

/* (End-game button skin removed — #game-over buttons now carry .btn.btn-primary from Tier 1,
   so their HUD look comes from button.css + hud.tokens.) */

/* ── End-game overlay → 80% floating split panel (SWUSim only) ──────────────────
   Shrink the shared full-screen game-over overlay to an 80%×80% centered panel so
   the game board + chat stay visible AND interactive in the surrounding margin
   (post-game review/chat). Inside, lay it out as a grid: the big "YOU WON!" title
   spans the top, the action buttons stack vertically on the LEFT, and the stats
   tables fill the RIGHT half (scrolling within their cell). All ID overrides need
   !important to beat the shared ScreenAnimations.css #game-over-* rules. */
#game-over-overlay {
    inset: 10vh 20vw 10vh 10vw !important;  /* desktop: 80% tall, shifted left — 10% left / 30% right margin */
    width: auto !important; height: auto !important;
    padding: 46px 22px 20px !important;   /* top strip reserved for #swuEndGameToggle (absolute) */
    background: var(--panel-scrim) !important;
    border: 1px solid var(--border) !important;
    border-radius: 16px !important;
    box-shadow: 0 24px 80px rgba(0,0,0,0.65), 0 0 0 1px rgba(0,0,0,0.4) !important;
    backdrop-filter: blur(4px) !important; -webkit-backdrop-filter: blur(4px) !important;
    overflow: hidden !important;           /* the stats pane scrolls, not the panel */
    grid-template-columns: minmax(190px, 290px) minmax(0, 1fr) !important;
    grid-template-rows: auto auto minmax(0, 1fr) !important;
    grid-template-areas: "title title" "buttons stats" "replay stats" !important;
    column-gap: 24px !important; row-gap: 12px !important;
    align-items: stretch !important; justify-items: stretch !important;
}
#game-over-overlay.active { display: grid !important; }  /* shared sets display:flex */

/* ⚠ CATCH-ALL PLACEMENT for stray children — this is what made "Return to Menu" collide with the
   minimise control, and it is NOT a spacing problem, which is why two rounds of clearance did not fix
   it. The overlay is a NAMED grid, and a direct child with no grid-area gets AUTO-PLACED into an
   IMPLICIT cell — top-right, on top of the control. The same trap the .has-subtitle rule below already
   warns about. It shows as the button "sliding" because implicit placement is recomputed as async code
   adds children: MatchReplayClient.addGameOverButton falls back to `target = overlay` whenever
   #game-over-stats is absent (hotseat), inserting a bare child; hotseat's own panel does the same.
   Forcing every unplaced child into the buttons area means no future end-game path can land one in the
   control's corner, whatever it builds. Keep this LAST-but-one so the named children still win. */
#game-over-overlay > *:not(#game-over-title):not(#game-over-subtitle):not(#game-over-buttons):not(#game-over-stats):not(#swuEndGameToggle) {
    grid-area: buttons;
}
/* A game with no match behind it (Goldfish, Hotseat, a harness game) gets the core's lone "Return to Menu" instead of
   #game-over-buttons. The core floats it in the panel corner (position:absolute; top/right 24px) — but an absolute grid
   item takes its grid AREA as its containing block and gives that row no height, so the "buttons" row collapsed to 0px
   and the button landed 24px down, on top of the save-replay row under it. In this grid it is an ordinary item. */
#game-over-overlay > #game-over-menu-btn {
    position: static !important; justify-self: start !important; align-self: start !important; margin: 0 !important;
}

/* ── Minimise / restore ───────────────────────────────────────────────────────────────────────
   The panel covers 80% of the board, and the whole reason it is a panel rather than a full-screen
   takeover is that the board and chat stay usable around it — but reviewing the board UNDER it still
   meant having no way out. Minimised it collapses to a title bar in the bottom-left, leaving the
   board clear, and the same button restores it.
   ⚠ The overlay is a NAMED grid, so minimising is not just "hide the children": an unplaced child in
   a grid with named areas gets AUTO-placed into an implicit cell, so the collapsed state has to
   declare its own areas too, exactly like .has-subtitle above. */
/* ⚠ ABSOLUTE, not a grid item. Placing it in a grid area only works if you know which container the
   panel's buttons live in — and that varies by end-game path (hotseat's panel does not use
   #game-over-buttons, which is why clearing THAT container did not fix it). Taking the control out of
   flow and reserving its strip with padding on the OVERLAY clears every child of every container at
   once, whatever the path builds. */
#swuEndGameToggle {
    position: absolute; top: 10px; right: 12px;
    pointer-events: auto; cursor: pointer; z-index: 3;
    width: 26px; height: 26px; padding: 0; line-height: 1;
    display: inline-flex; align-items: center; justify-content: center;
    border-radius: 6px; border: 1px solid var(--border, #2a3a4a);
    background: var(--swu-surface, rgba(10,20,30,0.85));
    color: var(--accent-strong, #f0c040); font: 700 15px/1 var(--swu-font-label, sans-serif);
}
#swuEndGameToggle:hover { border-color: var(--accent-strong, #f0c040); background: rgba(10,20,30,0.98); }
#game-over-overlay.is-minimized {
    inset: auto auto 16px 16px !important;
    width: auto !important; height: auto !important;
    max-width: min(360px, 60vw) !important;
    padding: 8px 44px 8px 14px !important;   /* right strip reserved for the absolute control */
    grid-template-columns: minmax(0, 1fr) !important;
    grid-template-rows: auto !important;
    grid-template-areas: "title" !important;
    column-gap: 0 !important; row-gap: 0 !important;
    align-items: center !important;
    overflow: hidden !important;
}
/* Every other child is hidden — including any the shared markup adds later, hence the child selector
   rather than a list of ids that would silently miss a new one. */
#game-over-overlay.is-minimized > *:not(#game-over-title):not(#swuEndGameToggle) { display: none !important; }
#game-over-overlay.is-minimized #game-over-title {
    grid-area: title !important; align-self: center !important; justify-self: start !important;
    margin: 0 !important; font-size: 15px !important; letter-spacing: 0.5px !important;
    white-space: nowrap !important; overflow: hidden !important; text-overflow: ellipsis !important;
}
#game-over-overlay.is-minimized #swuEndGameToggle { top: 50%; transform: translateY(-50%); }

/* "Winner(s): …" line under the title. It only exists when the caller names winners (Twin Suns,
   where three of four seats read "You Lost" and nothing else would say who took it), so the extra
   grid row is scoped to .has-subtitle — otherwise every ordinary game would pay a row-gap of dead
   space for an empty area. An unplaced child in a grid with named areas gets AUTO-placed into an
   implicit cell, which is why this needs its own area rather than just appearing in the DOM. */
#game-over-overlay.has-subtitle {
    grid-template-rows: auto auto auto minmax(0, 1fr) !important;
    grid-template-areas: "title title" "subtitle subtitle" "buttons stats" "replay stats" !important;
}
#game-over-subtitle {
    grid-area: subtitle !important;
    margin: 0 !important; align-self: center !important;   /* the grid row-gap does the spacing */
    font-size: clamp(14px, 1.5vw, 20px) !important;
    letter-spacing: 1px !important;
    color: var(--text) !important; opacity: 0.9 !important;
}

#game-over-title {
    grid-area: title !important;
    font-size: clamp(30px, 4.4vw, 64px) !important;
    letter-spacing: 4px !important;
    margin: 0 0 4px !important;
    align-self: center !important;
}
/* SWUSim win/lose title colors (override the shared gold/red). "You Won!" uses the primary
   button text color + a cyan HUD glow; "You Lost" is a darker, less-saturated muted red. */
#game-over-overlay.won #game-over-title {
    color: var(--text) !important;
    text-shadow: 0 0 30px rgba(var(--accent-rgb),0.85), 0 0 80px rgba(var(--accent-rgb),0.50), 0 4px 12px rgba(0,0,0,0.8) !important;
}
#game-over-overlay.lost #game-over-title {
    color: #9b3e3e !important;
    text-shadow: 0 0 26px rgba(150,62,62,0.58), 0 0 60px rgba(120,42,42,0.30), 0 4px 12px rgba(0,0,0,0.8) !important;
}
/* "Draw" (both bases fell together, CR 6.3): a solid cool silver with a soft glow — neither the win cyan nor the loss red. */
#game-over-overlay.draw #game-over-title {
    color: #c9d3de !important;
    text-shadow: 0 0 26px rgba(190,210,230,0.45), 0 0 60px rgba(150,175,200,0.22), 0 4px 12px rgba(0,0,0,0.8) !important;
}

#game-over-stats {
    grid-area: stats !important;
    width: auto !important; max-width: none !important;
    height: 100% !important; min-height: 0 !important; max-height: 100% !important;
    margin: 0 !important; overflow-y: auto !important;
}

/* Buttons: vertical stack on the left. Full-width by default (each on its own row);
   the Rematch + Best-of toggle are flex:1 so they SHARE one row (Best-of sits to the
   right of Rematch). */
#game-over-buttons {
    grid-area: buttons !important;
    flex-direction: row !important; flex-wrap: wrap !important;
    align-content: flex-start !important; justify-content: flex-start !important;
    gap: 10px !important; align-self: stretch !important;
    /* No clearance needed here: the minimise control is absolute and the overlay's own top padding
       reserves its strip, so every child of every container starts below it. */
    margin: 0 !important;
}
#game-over-buttons button { flex: 0 0 100% !important; }
/* Rematch fills the row; the short Bo1/Bo3 toggle sits compact to its right. */
#game-over-buttons #swu-rematch-btn { flex: 1 1 auto !important; }
/* A finished 1v1 match's end screen: Quick Rematch shares its row with the same toggle (its length). */
#game-over-buttons #swu-end-quick   { flex: 1 1 auto !important; }
#game-over-buttons #swu-bestof-btn  { flex: 0 0 auto !important; }
/* Twin Suns table rematch: your own vote reads pressed (gold rim); the tally/waiting line spans the row. */
#game-over-buttons button[aria-pressed="true"] { box-shadow: inset 0 0 0 2px #e9b866 !important; }
#game-over-buttons .swu-tr-status { flex: 0 0 100%; font: 500 12px/1.4 var(--swu-font-ui, inherit);
    color: rgba(255,255,255,0.72); }
#game-over-buttons .swu-tr-status button { flex: 0 0 auto !important; margin-left: 6px; }
/* A 3-4 seat end screen has no stats table, so the save-replay block lands as a bare overlay child — and the catch-all
   rule above puts every bare child in the BUTTONS cell, on top of the (now longer) button row. Give it the empty stats
   cell instead: the right column on desktop, the row under the buttons on a phone. Scoped to .swu-table (set by
   SWUShowEndGameMenu for seatCount > 2) so the 2-seat layout is untouched. */
#game-over-overlay.swu-table > .match-replay-stats-actions { grid-area: stats !important; align-self: start !important; }
/* The 2-seat end screen: the save-replay row (Save Replay, Export SWUPGN) lands as a bare overlay child too, and the
   catch-all put it in the BUTTONS cell — under the button stack (its caption ran beneath Report Bug on desktop; on a phone
   the stack covered both buttons outright). It gets its own "replay" area: under the buttons on desktop (the stats span
   both rows), between the buttons and the stats on a phone. The .swu-table rule above still wins for 3-4 seats. */
#game-over-overlay > .match-replay-stats-actions { grid-area: replay !important; align-self: start !important; margin: 0 !important; }

/* Best-of toggle → WHITE button, black text (SWUSim secondary-button style). MUST be
   scoped under #game-over-buttons: the general `#game-over-buttons button::before/::after`
   rules carry an extra element term, so a bare `#swu-bestof-btn::before` (fewer specificity
   terms) loses even with !important. The double-id selector here outranks them. */
#game-over-buttons #swu-bestof-btn {
    color: #3a3a3a !important; text-shadow: none !important; text-transform: none !important;
    filter: drop-shadow(0 0 6px rgba(var(--accent-rgb),0.55)) !important;   /* theme-accent HUD glow */
}
/* Cool sci-fi border: a glowing accent chamfered rim around the off-white fill (the off-white
   ::after is inset a touch more so the edge reads as a crisp ~2.5px HUD keyline). The white fill
   is the deliberate Bo1/Bo3 TOGGLE look (distinct from the primary Rematch); only cyan → tokens. */
#game-over-buttons #swu-bestof-btn::before { background: var(--accent); }   /* accent border */
#game-over-buttons #swu-bestof-btn::after  {
    background: #dde2e9 !important; inset: 2.5px !important;                                     /* off-white fill */
    clip-path: polygon(5.5px 0, 100% 0, 100% calc(100% - 5.5px), calc(100% - 5.5px) 100%, 0 100%, 0 5.5px) !important;
}
#game-over-buttons #swu-bestof-btn:not(:disabled):hover {
    color: #1f1f1f !important; filter: drop-shadow(0 0 12px rgba(var(--accent-rgb),0.85)) !important;
}
#game-over-buttons #swu-bestof-btn:not(:disabled):hover::before { background: var(--accent-strong); }
#game-over-buttons #swu-bestof-btn:not(:disabled):hover::after  { background: #e9edf2 !important; }

/* Mobile / portrait → the 2-column split squeezes the stats into an unreadable sliver,
   so collapse to ONE column: title, then the buttons, then the stats below (scrolling). */
@media (orientation: portrait), (max-width: 760px) {
    #game-over-overlay {
        inset: 10vh 10vw !important;          /* mobile: keep the panel centered (80% wide) */
        grid-template-columns: minmax(0, 1fr) !important;
        grid-template-rows: auto auto auto minmax(0, 1fr) !important;
        grid-template-areas: "title" "buttons" "replay" "stats" !important;
        row-gap: 10px !important;
    }
    #game-over-overlay.has-subtitle {
        grid-template-rows: auto auto auto auto minmax(0, 1fr) !important;
        grid-template-areas: "title" "subtitle" "buttons" "replay" "stats" !important;
    }
    #game-over-subtitle { font-size: clamp(12px, 2.6vw, 16px) !important; letter-spacing: 0.5px !important; }
    #game-over-buttons { align-self: start !important; }
    /* Compact the win-screen content to ~75% on phones (zoom on the fixed panel breaks
       its inset sizing, so scale the content metrics down instead — panel stays 80%).
       The stats tables carry INLINE font-size/padding (StatsSubmit.php), so target the
       table/cells directly with !important to beat them. */
    #game-over-title { font-size: clamp(22px, 3.3vw, 48px) !important; letter-spacing: 3px !important; }
    #game-over-buttons button { font-size: 10px !important; padding: 7px 16px !important; }
    #game-over-stats { font-size: 11px !important; padding: 12px 13px !important; }
    #game-over-stats table { font-size: 10px !important; }
    #game-over-stats th, #game-over-stats td { padding: 2px 5px !important; }
    /* Truncate long card names (first column) to ~12 chars + ellipsis so the table stays compact;
       tapping a truncated cell reveals the full name in a .swu-stat-tip bubble (wired in JS below). */
    #game-over-stats td:first-child, #game-over-stats th:first-child {
        max-width: 12ch !important; white-space: nowrap !important;
        overflow: hidden !important; text-overflow: ellipsis !important;
    }
    #game-over-stats td:first-child { cursor: pointer !important; }
}

/* Tap-to-reveal bubble for a truncated card name (mobile end-game stats). HUD look:
   navy fill + cyan border. Dismissed by the next tap anywhere (handled in JS). */
.swu-stat-tip {
    position: fixed; z-index: 10001; max-width: 70vw;
    padding: 8px 11px; border-radius: 8px;
    background: rgba(8,15,25,0.97);
    border: 1px solid var(--accent);
    box-shadow: 0 6px 22px rgba(0,0,0,0.55), 0 0 10px rgba(var(--accent-rgb),0.35);
    color: #e8f4ff; font-size: 13px; font-weight: 600; line-height: 1.25;
    animation: swuStatTipIn 120ms ease-out;
}
@keyframes swuStatTipIn { from { opacity: 0; transform: translateY(-3px); } to { opacity: 1; transform: none; } }

/* ── Decision-queue picker sweep → SWUSim HUD treatment ─────────────────────────
   The live decision UIs are UILibraries/OptionChooseUI overlays whose buttons are
   styled INLINE (no class) or by their own class. Target each by overlay id (the
   panel is the only child div; cards are <img>, so the only <button>s are actions)
   or by class (.optchoose-*). External !important beats the inline styles. Covers:
     • #topdecksearch-panel  — TOPDECKSEARCH "Take N cards" (SOR_042 Search Your Feelings)
     • #scry-panel           — SCRY "LOOK AT THE TOP" Top/Bottom
     • #revealarrange-panel  — REVEALARRANGE Top/Discard
     • #yesno-decision-modal — YESNO Yes/No
     • .optchoose-*          — OPTIONCHOOSE (Annihilator JTL_041 deck/hand reveal OK,
                               SOR_221 Ground/Space, etc.)
   #mzchoose-popup is intentionally EXCLUDED — it has a minimize button + card buttons
   that the dark fill would cover; it needs scoped handling. */
/* Panels → cyan HUD frame + corner brackets (matches the arena frames). */
#topdecksearch-panel > div, #scry-panel > div, #revealarrange-panel > div,
#yesno-decision-modal > div, .optchoose-banner {
    position: relative !important;
    /* Override the engine's hardcoded inline navy (#0D1B2A) so the panel fill follows the
       theme's panel scrim — cyan-navy under hud, sandy dark-brown under petranaki-hud. */
    background: var(--panel-scrim) !important;
    border: 1px solid rgba(var(--accent-rgb),0.30) !important; border-radius: 6px !important;
    box-shadow: 0 0 10px rgba(var(--accent-rgb),0.18), inset 0 0 26px rgba(var(--accent-rgb),0.06), 0 14px 44px rgba(0,0,0,0.6) !important;
}
#topdecksearch-panel > div::before, #scry-panel > div::before, #revealarrange-panel > div::before,
#yesno-decision-modal > div::before, .optchoose-banner::before {
    content: '' !important; position: absolute !important; inset: -1px !important; pointer-events: none !important;
    background:
        linear-gradient(var(--accent-strong),var(--accent-strong)) left  top    / 22px 2px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) left  top    / 2px  22px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) right top    / 22px 2px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) right top    / 2px  22px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) left  bottom / 22px 2px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) left  bottom / 2px  22px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) right bottom / 22px 2px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) right bottom / 2px  22px no-repeat !important;
    filter: drop-shadow(0 0 4px rgba(var(--accent-rgb),0.55)) !important;
}
/* The OPTIONCHOOSE banner (peek hand / peek deck reveal) is itself the fixed element
   (no overlay wrapper, unlike the other panels), so the combined rule's
   position:relative would break it. Keep it fixed and CENTER it on screen — both
   horizontally and vertically — instead of bottom-anchored. fixed also establishes
   the containing block its ::before corner brackets need. */
.optchoose-banner {
    position: fixed !important;
    top: 50% !important; bottom: auto !important; left: 50% !important;
    transform: translate(-50%, -50%) !important;
}
/* Action buttons → chamfered cyan HUD (closed two-pseudo border). */
#topdecksearch-panel button, #scry-panel button, #revealarrange-panel button,
#yesno-decision-modal button, .optchoose-btn {
    position: relative !important; z-index: 0 !important; isolation: isolate !important;
    border: 0 !important; border-radius: 0 !important; background: transparent !important; box-shadow: none !important;
    color: var(--text) !important; text-transform: uppercase !important; letter-spacing: 0.12em !important;
    text-shadow: 0 0 6px rgba(var(--accent-rgb),0.5) !important;
    filter: drop-shadow(0 0 5px rgba(var(--accent-rgb),0.45)) !important;
    transition: filter 150ms, color 150ms, transform 110ms !important;
}
#topdecksearch-panel button::before, #scry-panel button::before, #revealarrange-panel button::before,
#yesno-decision-modal button::before, .optchoose-btn::before {
    content: '' !important; position: absolute !important; inset: 0 !important; z-index: -2 !important;
    clip-path: polygon(8px 0, 100% 0, 100% calc(100% - 8px), calc(100% - 8px) 100%, 0 100%, 0 8px) !important;
    background: var(--accent) !important;
}
#topdecksearch-panel button::after, #scry-panel button::after, #revealarrange-panel button::after,
#yesno-decision-modal button::after, .optchoose-btn::after {
    content: '' !important; position: absolute !important; inset: 2px !important; z-index: -1 !important;   /* whole px: see petranaki-hud --btn-rim-width */
    clip-path: polygon(6.83px 0, 100% 0, 100% calc(100% - 6.83px), calc(100% - 6.83px) 100%, 0 100%, 0 6.83px) !important;
    background: var(--btn-fill) !important;
}
#topdecksearch-panel button:hover, #scry-panel button:hover, #revealarrange-panel button:hover,
#yesno-decision-modal button:hover, .optchoose-btn:hover {
    color: #fff !important; filter: drop-shadow(0 0 10px rgba(var(--accent-rgb),0.65)) !important; transform: translateY(-1px) !important;
}
#topdecksearch-panel button:hover::before, #scry-panel button:hover::before, #revealarrange-panel button:hover::before,
#yesno-decision-modal button:hover::before, .optchoose-btn:hover::before {
    background: var(--accent-strong) !important;
}

/* ── The YESNO prompt's highlighted target ─────────────────────────────────────
   A prompt about an already-chosen unit rings that unit on the board, so the player can see WHICH one the
   question is about (reported 2026-09-28, SEC_010 Dedra Meero: "Deal 2 damage to your own unit?" named
   nothing, and the popup covers the board). The class is applied by ApplyYesNoDecisionHighlight
   (Core/UILibraries20261031.js) from the decision's "hilite:<UniqueID>" param, and the same code lightens
   the overlay dim to 15% — a ring under a 50% black wash would not have been visible.
   ⚠ z-index is DELIBERATELY NOT raised above the overlay (5000). Escaping a full-screen overlay's stacking
   context depends on every ancestor of the card, and the arenas clip and transform — the lighter dim is
   what makes this visible, and it cannot be clipped. Keep it that way.
   The glow is drawn with box-shadow rather than border so it costs no layout: a border would resize the
   card and shift the whole arena row while the prompt is open.
   ⚠ TWO BLURRED LAYERS, NO HARD RING — the board's `.has-action` idiom (0 0 14px 3px + 0 0 4px 1px of the
   accent, see #myBaseSlot.has-action above), scaled up slightly for a card-sized target. The first version
   here was a crisp `outline: 3px solid` and read as a BORDER, not a selection glow (owner 2026-09-28); the
   `.swu-home-strip.is-active-turn` note below records the same mistake being made and corrected with a
   zero-blur `0 0 0 2px` spread, which paints an equally crisp ring. Keep every layer blurred if you retune
   this — a zero-blur spread is a different visual language from the rest of the board.
   ⚠ STATIC with a transition, and `rgba(var(--accent-rgb), a)` with NO fallback — both to match the
   .has-action glows above, which are the board's only other accent glows. A @keyframes pulse and a
   `var(--accent-rgb, 90,160,255)` fallback were both tried and dropped on 2026-09-28. Each was briefly
   SUSPECTED of a WebKit-only failure; neither was the cause, and both were dropped for house consistency
   alone, so do not read a browser bug into their absence. (The actual WebKit oddity was in the probe's
   reading of one card's computed style, not in the style — see swusim-yesno-prompt-length-xbrowser.mjs.)
   tokens.css is loaded by NextTurn.php on every board, so the variable is always defined anyway. */
.yesno-decision-target {
    border-radius: 5px !important;
    box-shadow: 0 0 18px 5px rgba(var(--accent-rgb),0.75),
                0 0 6px 2px rgba(var(--accent-rgb),0.45) !important;
    transition: box-shadow 0.3s ease !important;
}

/* ── Mulligan opening-hand preview ─────────────────────────────────────────────
   The mulligan YESNO modal (#yesno-decision-modal) is a fixed full-screen overlay
   that blocks scrolling to the real board, so on mobile the player can't see the
   hand they're deciding whether to mulligan. The wrapper in JS (below) injects the
   freshly-drawn hand as a thumbnail row ABOVE the prompt. The row wraps and is
   scroll-capped so it never pushes the YES/NO buttons off a short mobile viewport. */
.swu-mulligan-hand {
    display: flex !important; flex-wrap: wrap !important;
    justify-content: center !important; align-items: center !important;
    gap: 6px !important; margin: 0 0 18px 0 !important;
    /* Wide enough for 6 cards in one row (the square 124px concat tiles: 6 x 124 + 5 x 6px gap = 774px),
       but never wider than the game area (board = 100vw - sidebar) so it can't spill under the chat
       sidebar on a narrow window (there it falls back to wrapping). */
    max-width: min(786px, calc(var(--swu-board-w, 92vw) - 40px)) !important;
    max-height: 46vh !important; overflow-y: auto !important; overflow-x: hidden !important;
}
/* Center the mulligan modal on the GAME AREA, not the whole viewport — i.e. excluding the right
   chat/log sidebar — matching the board's other centered elements (translateX(... - sidebar/2)).
   The 0px fallback means no shift on mobile / when no sidebar var is defined. Marker set by the
   ShowYesNoDecisionPopup wrapper so this only affects the mulligan prompt, not every YES/NO modal. */
#yesno-decision-modal[data-swu-mulligan] > .yesno-decision-panel {
    transform: translateX(calc(-1 * var(--swu-sidebar-w, 0px) / 2)) !important;
}
.swu-mulligan-hand .swu-mulligan-card {
    display: inline-flex !important; cursor: pointer !important; line-height: 0 !important;
    border-radius: 5px !important; transition: transform 0.12s ease !important;
}
.swu-mulligan-hand .swu-mulligan-card:hover { transform: translateY(-3px) !important; }
.swu-mulligan-hand img {
    height: 124px !important; width: auto !important; border-radius: 5px !important;
    box-shadow: 0 2px 8px rgba(0,0,0,0.6) !important;
}
/* ── The Plot window's effect-stack tile ───────────────────────────────────────
   The CR 19 Plot window is an orderable trigger like any other (bug #1024), but it is NOT a card, and
   its EffectStack entry only carries a CardID because a tile has to render something. That CardID is
   the first affordable Plot card in resources, so with two Plot cards the tile showed one card's art
   over a window that offers both. This covers the art with the animated Plot keyword icon — the same
   Assets/Icons/plot.webp the HasPlot resource counter uses — so the tile reads as "the Plot window".
   ⚠ THE SQUARE CONTAINER IS DELIBERATELY UNTOUCHED: inset:0 fills the tile the card render already
   sized, so this entry keeps the exact footprint of its neighbours and the stack stays a even row.
   ⚠ pointer-events:auto, NOT none. It has to swallow the HOVER (otherwise the card underneath pops
   its detail popup and leaks the card this exists to hide) while the CLICK bubbles up to the span's
   own handler, which is what makes the tile pickable in the "Choose_trigger_to_resolve" MZCHOOSE. */
.swu-es-plot-tile {
    position: absolute; inset: 0; z-index: 6;
    display: flex; align-items: center; justify-content: center;
    border-radius: 5px; overflow: hidden;
    pointer-events: auto; cursor: pointer;
    background:
        radial-gradient(ellipse at 50% 42%, rgba(86, 66, 128, 0.42) 0%, rgba(16, 24, 34, 0) 62%),
        linear-gradient(160deg, #1b2331 0%, #10161f 58%, #0b0f16 100%);
    box-shadow: inset 0 0 0 1px rgba(244, 236, 219, 0.16),
                inset 0 10px 26px rgba(7, 14, 20, 0.55);
}
.swu-es-plot-tile img {
    /* FILL THE TILE. The asset is a circular badge inscribed in a square canvas with almost no
       transparent margin, so contain-at-100% puts the circle edge to edge rather than floating it in
       a field of background — which is what the first pass did at 58% and it read as an afterthought.
       `contain` (not `cover`) because the tile is only approximately square: cover would crop the
       badge's rim on whichever axis is shorter. */
    width: 100%; height: 100%;
    object-fit: contain;
    filter: drop-shadow(0 4px 14px rgba(7, 14, 20, 0.65));
    pointer-events: none;   /* the wrapper already owns hover+click; the img must not re-target them */
}

/* While the "Resolve whose abilities first?" prompt is up, lift the effect stack ABOVE the modal's
   dark backdrop (z 5000) and pin it just above the centered prompt, so the two trigger cards are
   bright and uncovered while the rest of the board stays dimmed. Toggled by the ShowYesNoDecisionPopup
   wrapper. id+class + !important beats the drag's .is-custom-position and its inline position. */
#EffectStackSlot.swu-es-order-front {
    z-index: 5001 !important;
    top: 20vh !important; bottom: auto !important; left: 50% !important;
    transform: translateX(calc(-50% - var(--swu-sidebar-w)/2)) !important;
    pointer-events: none !important; /* context only during the choice — no card clicks/zoom */
}
/* max-height is the third trigger on purpose: a 780x438 laptop clears the 760px width
   breakpoint by 20px AND is landscape, so it kept the full 124px tiles — 6 of them
   (774px) no longer fit, the 6th wrapped to a second row, and that row collided with
   the prompt text while pushing YES/NO down onto the hand band. At 92px the six tiles
   are 572px and stay on one row. */
@media (orientation: portrait), (max-width: 760px), (max-height: 560px) {
    .swu-mulligan-hand img { height: 92px !important; }
    .swu-mulligan-hand { gap: 4px !important; margin-bottom: 12px !important; }
}

/* ── Short viewports — keep decision panels inside the window ──────────────────
   Every panel above is positioned for a tall window. At 780x438 the mulligan modal
   filled the entire viewport and its buttons landed on top of the hand band. Cap the
   panels to the viewport and let them scroll instead of overlapping the board.
   Height-gated, so nothing above 560px tall is affected. */
@media (max-height: 560px) {
    #topdecksearch-panel > div, #scry-panel > div, #revealarrange-panel > div,
    #yesno-decision-modal > div, .optchoose-banner {
        max-height: calc(100vh - 12px) !important;
        max-width:  calc(100vw - 12px) !important;
        overflow-y: auto !important; overflow-x: hidden !important;
    }
}

/* ── Decision-queue sweep, part 2 — the remaining modules ──────────────────────
   NUMBERCHOOSE (.numchoose-*), TWOSIDEDSLIDER (.twosided-slider-*), MZMODAL panel
   (.mzmodal-panel; its .mzmodal-submit-btn is styled above), MZREARRANGE
   (.mzrearrange-*), NAMECARD (.namecard-modal), and the single-target MZCHOOSE
   "Pass" button (#selection-message's id-less <button>). Deferred: IconChoice icon
   buttons and #mzchoose-popup — they contain <img>s the dark fill would cover. */
/* Panels in flex-centered overlays (relative-safe). */
.twosided-slider-panel, .mzmodal-panel, .mzrearrange-modal, .namecard-modal {
    position: relative !important;
    border: 1px solid rgba(var(--accent-rgb),0.30) !important; border-radius: 6px !important;
    box-shadow: 0 0 10px rgba(var(--accent-rgb),0.18), inset 0 0 26px rgba(var(--accent-rgb),0.06), 0 14px 44px rgba(0,0,0,0.6) !important;
}
/* NUMBERCHOOSE is a fixed bottom bar (like the OPTIONCHOOSE banner) — frame it in
   place; do NOT force position:relative (that would drop it out of fixed). */
.numchoose-banner {
    border: 1px solid rgba(var(--accent-rgb),0.30) !important; border-radius: 6px !important;
    box-shadow: 0 0 10px rgba(var(--accent-rgb),0.18), inset 0 0 26px rgba(var(--accent-rgb),0.06), 0 4px 24px rgba(0,0,0,0.5) !important;
}
.twosided-slider-panel::before, .mzmodal-panel::before, .mzrearrange-modal::before,
.namecard-modal::before, .numchoose-banner::before {
    content: '' !important; position: absolute !important; inset: -1px !important; pointer-events: none !important;
    background:
        linear-gradient(var(--accent-strong),var(--accent-strong)) left  top    / 22px 2px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) left  top    / 2px  22px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) right top    / 22px 2px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) right top    / 2px  22px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) left  bottom / 22px 2px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) left  bottom / 2px  22px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) right bottom / 22px 2px no-repeat,
        linear-gradient(var(--accent-strong),var(--accent-strong)) right bottom / 2px  22px no-repeat !important;
    filter: drop-shadow(0 0 4px rgba(var(--accent-rgb),0.55)) !important;
}
/* Action / confirm / stepper buttons → chamfered cyan HUD (closed two-pseudo). */
.numchoose-confirm, .numchoose-btn-minus, .numchoose-btn-plus, .twosided-slider-confirm,
.mzrearrange-btn-submit, .mzrearrange-btn-reset, .namecard-modal button,
#selection-message > button:not([id]) {
    position: relative !important; z-index: 0 !important; isolation: isolate !important;
    border: 0 !important; border-radius: 0 !important; background: transparent !important; box-shadow: none !important;
    color: var(--text) !important; text-transform: uppercase !important; letter-spacing: 0.12em !important;
    text-shadow: 0 0 6px rgba(var(--accent-rgb),0.5) !important;
    filter: drop-shadow(0 0 5px rgba(var(--accent-rgb),0.45)) !important;
    transition: filter 150ms, color 150ms, transform 110ms !important;
}
.numchoose-confirm::before, .numchoose-btn-minus::before, .numchoose-btn-plus::before, .twosided-slider-confirm::before,
.mzrearrange-btn-submit::before, .mzrearrange-btn-reset::before, .namecard-modal button::before,
#selection-message > button:not([id])::before {
    content: '' !important; position: absolute !important; inset: 0 !important; z-index: -2 !important;
    clip-path: polygon(8px 0, 100% 0, 100% calc(100% - 8px), calc(100% - 8px) 100%, 0 100%, 0 8px) !important;
    background: var(--accent) !important;
}
.numchoose-confirm::after, .numchoose-btn-minus::after, .numchoose-btn-plus::after, .twosided-slider-confirm::after,
.mzrearrange-btn-submit::after, .mzrearrange-btn-reset::after, .namecard-modal button::after,
#selection-message > button:not([id])::after {
    content: '' !important; position: absolute !important; inset: 2px !important; z-index: -1 !important;   /* whole px: see petranaki-hud --btn-rim-width */
    clip-path: polygon(6.83px 0, 100% 0, 100% calc(100% - 6.83px), calc(100% - 6.83px) 100%, 0 100%, 0 6.83px) !important;
    background: var(--btn-fill) !important;
}
.numchoose-confirm:hover, .numchoose-btn-minus:hover, .numchoose-btn-plus:hover, .twosided-slider-confirm:hover,
.mzrearrange-btn-submit:hover, .mzrearrange-btn-reset:hover, .namecard-modal button:hover,
#selection-message > button:not([id]):hover {
    color: #fff !important; filter: drop-shadow(0 0 10px rgba(var(--accent-rgb),0.65)) !important; transform: translateY(-1px) !important;
}
.numchoose-confirm:hover::before, .numchoose-btn-minus:hover::before, .numchoose-btn-plus:hover::before, .twosided-slider-confirm:hover::before,
.mzrearrange-btn-submit:hover::before, .mzrearrange-btn-reset:hover::before, .namecard-modal button:hover::before,
#selection-message > button:not([id]):hover::before {
    background: var(--accent-strong) !important;
}
/* MZSplitAssign +/- steppers → chamfered HUD, red (minus) / green (plus). The design-system migration
   (7468247d) dropped the .mzsplit-* selectors from the decision-UI chamfer sweep, so these steppers fell
   back to the bespoke ROUND .mzsplit-btn styling in Core/MZSplitAssignUI.js. Re-skin them here like the
   sibling .numchoose steppers, keeping the +/- red/green affordance — all theme-driven (danger/success),
   so they follow petranaki-hud (and every other theme). !important beats the non-!important base rules. */
.mzsplit-btn-minus, .mzsplit-btn-plus {
    position: relative !important; z-index: 0 !important; isolation: isolate !important;
    border: 0 !important; border-radius: 0 !important; background: transparent !important; box-shadow: none !important;
    transition: filter 150ms, color 150ms, transform 110ms !important;
}
.mzsplit-btn-minus::before, .mzsplit-btn-plus::before {
    content: '' !important; position: absolute !important; inset: 0 !important; z-index: -2 !important;
    clip-path: polygon(8px 0, 100% 0, 100% calc(100% - 8px), calc(100% - 8px) 100%, 0 100%, 0 8px) !important;
}
.mzsplit-btn-minus::after, .mzsplit-btn-plus::after {
    content: '' !important; position: absolute !important; inset: 2px !important; z-index: -1 !important;   /* whole px: see petranaki-hud --btn-rim-width */
    clip-path: polygon(6.83px 0, 100% 0, 100% calc(100% - 6.83px), calc(100% - 6.83px) 100%, 0 100%, 0 6.83px) !important;
}
.mzsplit-btn-minus            { color: var(--on-danger) !important; text-shadow: 0 0 6px rgba(0,0,0,0.5) !important; filter: drop-shadow(0 0 4px var(--danger)) !important; }
.mzsplit-btn-minus::before    { background: var(--danger) !important; }
.mzsplit-btn-minus::after     { background: var(--danger-surface) !important; }
.mzsplit-btn-minus:hover:not(:disabled) { color: #fff !important; filter: drop-shadow(0 0 9px var(--danger)) !important; transform: translateY(-1px) !important; }
.mzsplit-btn-plus             { color: var(--on-success) !important; text-shadow: 0 0 6px rgba(0,0,0,0.5) !important; filter: drop-shadow(0 0 4px var(--success)) !important; }
.mzsplit-btn-plus::before     { background: var(--success) !important; }
.mzsplit-btn-plus::after      { background: var(--success-surface) !important; }
.mzsplit-btn-plus:hover:not(:disabled)  { color: #fff !important; filter: drop-shadow(0 0 9px var(--success)) !important; transform: translateY(-1px) !important; }
.mzsplit-btn-minus:disabled, .mzsplit-btn-plus:disabled { color: var(--text-muted) !important; filter: none !important; }
.mzsplit-btn-minus:disabled::before, .mzsplit-btn-plus:disabled::before { background: var(--border) !important; }
.mzsplit-btn-minus:disabled::after,  .mzsplit-btn-plus:disabled::after  { background: var(--surface-sunken) !important; }
/* "Waiting for the other player…" — center it over the board (both bases), not pinned above the
   hand. !important beats the shared JS's per-frame inline top/bottom (_positionMessageNearAnchor).
   left:50% comes from the base rule; the -sidebar/2 X-shift matches how the bases/midbar center over
   the BOARD (which is inset by the right sidebar) — see GameLayout.php's base-slot rule. Fallback 0px
   keeps it viewport-centered on mobile (no sidebar). */
#turn-miasma-message {
    top: var(--swu-midline, 50%) !important;   /* the board centre line (moves down with the 2P top bar), not the viewport centre */
    bottom: auto !important;
    transform: translate(calc(-50% - var(--swu-sidebar-w, 0px) / 2), -50%) !important;
}
/* The turn-miasma overlay (ambient turn indicator + the "Waiting for the other player" pill)
   must sit BELOW decision modals like the mulligan #yesno-decision-modal (z-index 5000), so the
   waiting pill renders behind the prompt instead of over its YES/NO buttons. Shared default is
   9998 (Core/Styles/ScreenAnimations.css); lowered here (SWUSim-scoped) to just under the modal
   tier. Still well above the board, so the turn glyphs stay visible during normal play. */
#turn-miasma-overlay { z-index: 4999 !important; }
/* ── Whisper chat (spec docs/superpowers/specs/2026-09-17-swusim-twinsuns-whisper-chat-design.md) ──
   Shared, not desktop-only: GameLayoutMobile.php does not inherit GameLayout.php's CSS. */
.swu-whisper-row {
    display: flex; flex-wrap: wrap; align-items: center; gap: 4px 5px;
    width: 100%; min-width: 0; box-sizing: border-box; padding: 4px 2px;
    font-family: barlow, sans-serif;   /* the composer's font; the row otherwise falls back to the UA serif */
    font-size: 12px; line-height: 1.2; color: rgba(255,255,255,0.72);
}
.swu-whisper-row .swu-whisper-head {
    font-weight: 700; font-size: 10px; letter-spacing: 0.06em; margin-right: 1px; text-transform: uppercase;
    color: rgba(255,255,255,0.5);
}
.swu-whisper-row.is-active .swu-whisper-head { color: #c9a2ff; }
/* Each target is a pill toggle; .is-on is set by the change handler (not :has(), for older engines). */
.swu-whisper-row label {
    display: inline-flex; align-items: center; gap: 4px; cursor: pointer; user-select: none;
    max-width: 100%; min-width: 0; box-sizing: border-box; padding: 2px 7px 2px 4px;
    border: 1px solid rgba(255,255,255,0.16); border-radius: 999px; background: rgba(255,255,255,0.04);
    color: rgba(255,255,255,0.78); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    transition: background-color 120ms ease, border-color 120ms ease, color 120ms ease;
}
.swu-whisper-row label:hover { border-color: rgba(201,162,255,0.55); color: #fff; }
.swu-whisper-row label.is-on {
    background: rgba(160,110,255,0.26); border-color: #b98cff; color: #f3eaff;
}
.swu-whisper-row input[type=checkbox] {
    -webkit-appearance: none; appearance: none; margin: 0; flex: 0 0 auto; cursor: pointer;
    width: 12px; height: 12px; border-radius: 3px; box-sizing: border-box;
    border: 1.5px solid rgba(255,255,255,0.45); background: transparent;
    background-position: center; background-repeat: no-repeat; background-size: 10px 10px;
}
.swu-whisper-row input[type=checkbox]:focus { outline: none; }
/* Keyboard focus only — a mouse click must not leave a ring around the pill. */
.swu-whisper-row input[type=checkbox]:focus-visible { outline: 2px solid #e2ccff; outline-offset: 2px; }
.swu-whisper-row input[type=checkbox]:checked {
    border-color: #c9a2ff; background-color: #c9a2ff;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12'%3E%3Cpath d='M2.5 6.3l2.3 2.3 4.7-5' fill='none' stroke='%23180c2c' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
}
@media (prefers-reduced-motion: reduce) { .swu-whisper-row label { transition: none; } }
/* A whisper you can READ: italics plus a faint wash. ⚠ It must never set `color` — the seat colour
   reaches whisper text by INHERITING from .chatMsg-p{N} on the row, which is what makes a whisper read
   in its sender's colour (owner, 2026-09-26: "include that text coloring for Whisper chats. keep the
   italics."). */
.chatMsg-whisper, .swu-log-CHAT.chatMsg-whisper { font-style: italic; background: rgba(160,110,255,0.10); }
/* Chat send time (owner 2026-10-09), desktop AND phone board — both load this file. Drawn from the row's
   data-time (Core/jsInclude.js _AppendChatMessage) so it is NOT a child: the seat-colour name rules key on
   `> span:first-child`. Muted and upright so it never reads as part of the message (whispers are italic). */
.chatMsg[data-time]::before { content: attr(data-time); margin-right: 6px; font-size: 10.5px; font-weight: 400;
    font-style: normal; color: rgba(226,232,240,0.45); font-variant-numeric: tabular-nums; }
/* In the merged log panel the time sits at the RIGHT of the row's first line (owner 2026-10-09): floated,
   so the message wraps around it and keeps the full width below. flow-root makes the row contain the float
   (a one-line row would otherwise let it hang into the next row). */
.swu-log-CHAT.chatMsg[data-time] { display: flow-root; }
.swu-log-CHAT.chatMsg[data-time]::before { float: right; margin: 0 4px 0 8px; }
/* The PUBLIC piece of a whisper — the redacted stub every non-party sees ("P2 whispered something to
   P1 and P4"). Owner, 2026-09-26: "for all public pieces of whispers, keep the backwash to a grey hue
   now". It is the neutral log grey (#aab6c4), the same family as the game-log rows it sits between,
   because a stub IS an announcement rather than a message. This also retires a real collision: the
   purple wash above is the same hue as P4's seat colour #d79bff, so purple used to mean both "private"
   and "P4 said it". The stub rule follows the whisper rule on purpose — equal specificity, later wins. */
.chatMsg-whisperStub, .swu-log-CHAT.chatMsg-whisperStub { opacity: 0.72; background: rgba(170,182,196,0.10); }
/* ── Inactivity clock + kick vote ──
   z-index 4990: just BELOW the decision-modal tier (5000), because the stalled player is still allowed
   to act and their own prompt must always win. Fixed-position and outside the zone containers, so a
   board re-render (ClearSelectionMode) cannot wipe it. */
.swu-kick-host {
    position: fixed; z-index: 4990; left: 50%; transform: translateX(-50%); top: 12px;
    display: none; flex-direction: column; align-items: center; gap: 6px;
    width: max-content; max-width: calc(100vw - 24px); box-sizing: border-box;
    font-family: barlow, sans-serif; pointer-events: none;
}
.swu-kick-host.is-open { display: flex; }
.swu-kick-clock {
    background: rgba(0,0,0,0.82); border: 1px solid #555; border-radius: 6px; color: #e6e6e6;
    padding: 4px 10px; font-size: 13px; line-height: 1.3; text-align: center;
}
.swu-kick-clock.is-you { border-color: #ffb648; color: #ffd9a0; }
.swu-kick-prompt {
    pointer-events: auto;
    background: rgba(14,12,20,0.95); border: 1px solid #b98cff; border-radius: 8px;
    box-shadow: 0 6px 24px rgba(0,0,0,0.55); padding: 10px 14px; text-align: center; color: #f3eaff;
    max-width: 100%; box-sizing: border-box;
}
.swu-kick-title { font-size: 14px; line-height: 1.35; }
.swu-kick-tally { font-size: 12px; opacity: 0.8; margin-top: 3px; }
.swu-kick-actions {
    display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; align-items: center; margin-top: 8px;
}
.swu-kick-actions button {
    font-family: barlow, sans-serif; font-size: 13px; font-weight: 600; cursor: pointer;
    border-radius: 5px; padding: 5px 10px; margin: 0; box-shadow: none; white-space: nowrap;
}
.swu-kick-yes  { background: #7a2f3a; border: 1px solid #ff8fa3; color: #ffe6ea; }
.swu-kick-yes:hover { background: #933845; }
.swu-kick-wait { background: #2a2a33; border: 1px solid #777; color: #e6e6e6; }
.swu-kick-wait:hover { background: #363642; }
.swu-kick-voted { font-size: 12px; opacity: 0.85; }
/* Deck count badge (updateDeckCount below). Sits at the bottom-centre of the pile, over the card art, above the
   stack layers (their z-index tops out at 9). Desktop .swu-pile is already position:relative; the mobile pile is
   made so here. pointer-events:none keeps the pile's own click (the zone popup) working through it. */
.swu-m-pile { position: relative; }
.swu-pile-count {
    position: absolute; left: 50%; bottom: 6px; transform: translateX(-50%); z-index: 30;
    min-width: 24px; padding: 1px 7px; box-sizing: border-box; text-align: center;
    border-radius: 10px;
    background: rgba(12, 15, 20, 0.88);
    border: 1px solid rgba(196, 208, 220, 0.45);
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.5);
    font: 700 13px/1.35 'Barlow', sans-serif; color: #eef2f6; letter-spacing: 0.02em;
    pointer-events: none;
}
.swu-pile-count[hidden] { display: none; }
/* Scenario objective panel (SWUScenarioPanelHtml) — one definition for both layouts. A native <details>: the summary is the title row,
   the list is the objective. Sits in the sidebar column above Last Played; never taller than its text. */
.swu-scn { margin: 6px 10px 6px 10px; padding: 0; background: rgba(14, 17, 22, 0.34); border: 1px solid rgba(196, 208, 220, 0.14);
    border-radius: 4px; box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.05); min-width: 0; }
.swu-scn__head { display: flex; flex-direction: column; gap: 2px; padding: 7px 10px; cursor: pointer; list-style: none; min-width: 0; }
.swu-scn__head::-webkit-details-marker { display: none; }
.swu-scn__head::after { content: '▾'; position: absolute; }
.swu-scn { position: relative; }
.swu-scn__head::after { right: 10px; top: 8px; font-size: 10px; color: rgba(226, 232, 240, 0.52); transition: transform 0.15s; }
.swu-scn:not([open]) > .swu-scn__head::after { transform: rotate(-90deg); }
.swu-scn__kind { font: 700 9px/1.2 'Barlow', sans-serif; letter-spacing: 0.16em; text-transform: uppercase; color: rgba(226, 232, 240, 0.52); }
.swu-scn__title { font: 600 13px/1.3 'Barlow', sans-serif; color: #eef2f6; overflow-wrap: anywhere; padding-right: 16px; }
.swu-scn__credit { font: 400 11px/1.3 'Barlow', sans-serif; color: rgba(226, 232, 240, 0.52); overflow-wrap: anywhere; padding-right: 16px; }
.swu-scn__rules { margin: 0; padding: 0 10px 8px 26px; font: 500 12px/1.4 'Barlow', sans-serif; color: rgba(226, 232, 240, 0.82); }
.swu-scn__rules li { margin: 2px 0; overflow-wrap: anywhere; }
@media (prefers-reduced-motion: reduce) { .swu-scn__head::after { transition: none; } }
/* Phone: the bottom strip has no spare height, so an OPEN panel floats its rules above the title row instead of pushing the chat composer
   off the bottom of the screen (measured: +6px at 390x844). The title row keeps its place either way. */
#swuMobileRoot .swu-scn[open] > .swu-scn__rules { position: absolute; left: -1px; right: -1px; bottom: 100%; margin: 0 0 4px; padding: 8px 12px 8px 28px;
    background: rgba(14, 17, 22, 0.97); border: 1px solid rgba(196, 208, 220, 0.22); border-radius: 4px; box-shadow: 0 -6px 18px rgba(0, 0, 0, 0.55); z-index: 30; }
.swu-m-pile .swu-pile-count { font-size: 11px; bottom: 2px; padding: 0 5px; min-width: 18px; }
</style>
<script src="./SWUSim/SwuPgnViewerClient.js?v=<?= filemtime(__DIR__ . '/../SwuPgnViewerClient.js') ?>"></script><?php /* SWU-PGN replay viewer controls; inert unless ?swupgnViewer=1 */ ?>
<script src="./SWUSim/SwuPgnExportClient.js?v=<?= filemtime(__DIR__ . '/../SwuPgnExportClient.js') ?>"></script><?php /* SWU-PGN "Export SWUPGN" on the end-game overlay (seated players) */ ?>
<script>
window.SWU_PILOT_LEADERS = <?php echo json_encode([
    'JTL_001','JTL_003','JTL_006','JTL_008','JTL_009',
    'JTL_011','JTL_012','JTL_015','JTL_017','JTL_018'
]); ?>;
</script>
<script>
(function (MY_PLAYER_ID, PERSPECTIVE_SEAT) {
    'use strict';
    // The seat whose board is drawn at the bottom. For a player that is MY_PLAYER_ID. A spectator's
    // MY_PLAYER_ID is 0 (intval('S')) and the server draws the seat picked in "Spectator View"
    // (viewerPerspective), so the Twin Suns views must be built around THAT seat (owner report 2026-10-07:
    // "when viewing as P1, they still see P1 in the home panels"). Only the views use it. Turn ownership,
    // undo and elimination still read MY_PLAYER_ID, so a spectator never gets a seated player's controls.
    var BOARD_SEAT = MY_PLAYER_ID || PERSPECTIVE_SEAT || 0;
    // Always Two (spec 2026-11-20): the turn belongs to a TEAM — either board of it may act. The board view asks this instead of
    // "turn player === me" (and so does Core's highlight / turn-overlay code, through window.SimViewerOwnsTurn). Outside Always Two
    // it is exactly that equality.
    window.SWUIsAlwaysTwo = <?php echo (function_exists('SWUIsAlwaysTwo') && SWUIsAlwaysTwo()) ? 'true' : 'false'; ?>;
    // A half of the 1v1 Always Two table (SWUSim/AlwaysTwoTable.php): 'a2' = the seat's first board, 'a2side' = its second, '' = the
    // ordinary board. Both halves hide the teammate's panel (it is the other half); the second also hides round / undo / log / chat
    // and stays silent (no chime, no game-over overlay) so the table shows each once.
    window.SWUEmbed = <?php $swuEmbedMode = strval($_GET['swuEmbed'] ?? ''); echo json_encode(in_array($swuEmbedMode, ['a2', 'a2side'], true) ? $swuEmbedMode : ''); ?>;
    // …and the opponent board this half FACES on the 2×2 table (spec "The 2×2 table"): it opens on that matchup view instead of Home
    // (swuInitPairSwitcher). 0 = not embedded / not given — every other board is unchanged.
    window.SWUEmbedFace = <?php $swuFaceSeat = intval($_GET['swuFace'] ?? 0); echo ($swuEmbedMode !== '' && in_array($swuEmbedMode, ['a2', 'a2side'], true) && $swuFaceSeat >= 1 && $swuFaceSeat <= 4) ? $swuFaceSeat : 0; ?>;
    if (window.SWUEmbed) {
        (function () {
            // The 2×2 table: each half is a matchup ("your board vs the opponent above it"), so the Home summary rows and the matchup
            // carousel (◀ ▶, Go back) have no place here — the other boards are on the table itself.
            // WIDE = the TABLE shows its columns side by side (AlwaysTwoTable.php stacks them at <= 900px). Decided by the WHOLE window,
            // not this frame: at 1600px a column frame is only ~660px wide, and a frame-width query would call it a phone.
            var syncWide = function () {
                var w; try { w = (window.top || window).innerWidth; } catch (e) { w = window.innerWidth; }
                document.documentElement.classList.toggle('a2-wide', w > 900);
            };
            syncWide(); window.addEventListener('resize', syncWide);
            // Inside corner (owner, 2026-11-20): the LEFT column's bases sit on its right edge, the RIGHT column's on its left edge, so
            // the four bases meet in the middle of the table. Centre cells in DOM order: my leader, my base, their base, their leader.
            var o = (window.SWUEmbed === 'a2side') ? { ml: 3, mb: 4, tb: 2, tl: 1 } : { ml: 4, mb: 3, tb: 1, tl: 2 };
            var W = 'html.a2-wide ';
            var css = '#swuHomeStrips,#swuPairPrev,#swuPairNext,#swuGoBack{display:none!important}'
                    // STATIC like a real tabletop (owner, 2026-11-20): every row has a FIXED height except the two arenas, which share what is
                    // left — so nothing that changes mid-game (art loading, a hand overflowing, a button appearing, a go-wide arena) moves a
                    // row, and both columns line up row for row. Full arenas scroll inside, as on the phone.
                    + '#swuMobileRoot > *{flex:none}'
                    + '#swuMobileRoot > .swu-m-arena-row{flex:1 1 0!important;min-height:0!important}'
                    + '#swuMobileRoot > .swu-m-arena-row > .swu-m-arena-col{display:flex;flex-direction:column;min-height:0}'
                    + '#swuMobileRoot > .swu-m-arena-row .swu-m-scroll{flex:1 1 auto;height:auto!important;min-height:0!important}'
                    + '#swuMobileRoot > .swu-m-centers-row{box-sizing:border-box;height:97px;margin-top:0!important}'
                    + '#swuMobileRoot #myHandSlot{box-sizing:border-box;height:calc(var(--swu-cardsize, 80px) + 16px);min-height:0!important}'
                    // The controls: a fixed slot; anything taller grows UP over the hand edge rather than moving the board.
                    + '#swuMobileRoot .swu-m-footer-stack{position:static!important;margin-top:0!important;height:62px;justify-content:flex-end}'
                    // The 2×2 (wide only): the leader/base row becomes TWO lines — the opponent's pair above yours, the centre line between —
                    // with the bases on the inner side. A 390px phone column keeps the single row (yours · theirs, bases meeting mid).
                    + W + '#swuMobileRoot > .swu-m-centers-row{height:194px;flex-wrap:wrap;row-gap:0;padding:0 30px!important;background:none!important}'
                    + W + '.swu-m-centers-row > .swu-m-center{flex:0 0 calc(50% - 2px)!important;height:97px;box-sizing:border-box;align-items:center}'
                    + W + '.swu-m-centers-row > .swu-m-center.is-theirs{background:rgba(var(--turn-theirs-rgb),0.05);box-shadow:inset 0 -2px 0 rgba(226,177,60,.55)}'
                    + W + '.swu-m-centers-row > .swu-m-center.is-mine{background:rgba(var(--turn-mine-rgb),0.06)}'
                    + W + '.swu-m-centers-row > .swu-m-center:nth-child(1){order:' + o.ml + '}'
                    + W + '.swu-m-centers-row > .swu-m-center:nth-child(2){order:' + o.mb + '}'
                    + W + '.swu-m-centers-row > .swu-m-center:nth-child(3){order:' + o.tb + '}'
                    + W + '.swu-m-centers-row > .swu-m-center:nth-child(4){order:' + o.tl + '}'
                    // Crossing the table: a card here that answers the OTHER half's open choice (marked by AlwaysTwoTable.php). Same look as
                    // the board's own .selectable-card glow; a unit carrying an offered upgrade gets a dashed edge; a picked one ("up to N") gold.
                    + '.a2-cross-target,.a2-cross-subhost{display:inline-block;position:relative;border-radius:8px;cursor:pointer;transition:transform 160ms cubic-bezier(.2,.9,.2,1)}'
                    + '.a2-cross-target:hover,.a2-cross-subhost:hover{transform:translateY(-4px) scale(1.04)}'
                    + '.a2-cross-target img:not(.counter-image-icon){border-radius:6px;border:2px solid rgba(100,250,0,.5);box-shadow:0 0 12px rgba(100,250,0,.5),0 0 6px rgba(100,250,0,.5)}'
                    + '.a2-cross-subhost img:not(.counter-image-icon){border-radius:6px;border:2px dashed rgba(100,250,0,.85);box-shadow:0 0 10px rgba(100,250,0,.35)}'
                    + '.a2-cross-picked img:not(.counter-image-icon){border-color:rgba(255,198,46,1);box-shadow:0 0 14px rgba(255,198,46,.9)}'
                    + (window.SWUEmbed === 'a2side'
                        ? '#swuSidebar{display:none!important}'
                        // The RIGHT half carries the table's log / chat / undo: a full-height column on the right when the table is wide; on a
                        // phone it stays at the bottom, ending the page. 280px = AlwaysTwoTable.php's --a2-sb.
                        : W + '#swuSidebar{position:fixed!important;top:0!important;right:0!important;bottom:0!important;'
                          + 'width:280px!important;height:auto!important;overflow:hidden!important;z-index:20;box-sizing:border-box;padding:10px 12px!important;'
                          + 'display:flex!important;flex-direction:column!important;'
                          // Opaque: the phone drawer's 85% fill let the board layer behind it show through as a seam halfway down.
                          + 'background:rgb(8,12,18)!important}'
                          // As in regular games: the log fills the column and scrolls on its own; Message | Send pinned at the bottom.
                          + W + '#swuSidebar > *{flex:none;max-width:100%;box-sizing:border-box}'
                          + W + '#swuSidebar #swuLogPanel{flex:1 1 auto!important;min-height:0!important;max-height:none!important;overflow-y:auto!important}'
                          + W + '#swuSidebarHeader{flex-wrap:wrap!important;gap:6px;width:auto!important}'
                          + W + '#swuMobileRoot,' + W + '#swuHomeStrips,' + W + '#turn-miasma-overlay{right:280px!important;width:auto!important}');
            var st = document.createElement('style'); st.id = 'swuEmbedStyle'; st.textContent = css;
            (document.head || document.documentElement).appendChild(st);
        })();
    }
    // ── The multiplayer TABLE (docs/superpowers/specs/2026-11-21-swusim-multiplayer-table-design.md) ─────────────────────────────
    // Every 4-seat game on one page: two columns of the phone layout's rows (#swuTableLeft = you vs the seat above you, the ordinary
    // my/their pair; #swuTableRight = the other pair, SWUSim/Custom/TableRightColumn.php), in the 1v1 Always Two table's look — the
    // rules below are the embed block's above, written for a column instead of a frame.
    if (window.SWUTableLayout && window.SWUTableLayout.kind) {
        (function () {
            // WIDE = the columns side by side with the sidebar beside them; below 900px they stack and the page scrolls (as the 1v1
            // table). Decided by the window — the table IS the page here.
            var syncWide = function () { document.documentElement.classList.toggle('swu-table-wide', window.innerWidth > 900); };
            syncWide(); window.addEventListener('resize', syncWide);
            // NextTurn.php recomputes window.cardSize on resize but nothing redraws, so the cards kept the old size until the next poll —
            // across the 900px line that is a 40px card in an 80px layout. Redraw from the cached update when the size actually moved.
            var drawnSize = window.cardSize, resizeT = null;
            window.addEventListener('resize', function () {
                clearTimeout(resizeT);
                resizeT = setTimeout(function () {
                    if (window.cardSize === drawnSize || !window.swuLastResponseArr || typeof RenderUpdate !== 'function') return;
                    drawnSize = window.cardSize;
                    RenderUpdate(window.swuLastResponseArr, window.__lastRenderedGameUpdate || 0);
                }, 120);
            });
            var W = 'html.swu-table-wide ';
            var N = 'html:not(.swu-table-wide) ', T3 = '#swuMobileRoot.swu-table.swu-table3';   // the 3-player table (Phase 2)
            var SB = (typeof window.SWUTableLayout.sidebarW === 'number' ? window.SWUTableLayout.sidebarW : 280) + 'px';   // the log/chat column's width (TableLayout.php SWUTableSidebarWidth)
            // Inside corners: left column bases on its RIGHT edge, right column bases on its LEFT edge. Centre cells in DOM order (both
            // columns): bottom leader, bottom base, top base, top leader — the top pair is the first line.
            var ord = function (col, o) {
                return [1, 2, 3, 4].map(function (n) { return W + '#' + col + ' > .swu-m-centers-row > .swu-m-center:nth-child(' + n + '){order:' + o[n - 1] + '}'; }).join('');
            };
            var css = '#swuHomeStrips,#swuPairNav,#swuPairPrev,#swuPairNext,#swuGoBack{display:none!important}'
                    + '.swu-tbl-hidden-hand,.swu-tbl-res{display:none!important}'
                    // STATIC rows (owner, 2026-11-20): fixed heights except the two arenas, which share what is left and scroll inside.
                    + '.swu-tcol{display:flex;flex-direction:column;min-width:0;box-sizing:border-box}'
                    + '.swu-tcol > *{flex:none}'
                    + '.swu-tcol > .swu-m-arena-row{flex:1 1 0!important;min-height:0!important}'
                    + '.swu-tcol > .swu-m-arena-row > .swu-m-arena-col{display:flex;flex-direction:column;min-height:0;min-width:0}'
                    + '.swu-tcol > .swu-m-arena-row .swu-m-scroll{flex:1 1 auto;height:auto!important;min-height:0!important}'
                    // Every arena is a VERTICAL scroll box, as the left column's are (GameLayoutMobile.php styles those by id: #my/#their…
                    // ArenaSlot). The right column's #p{n}…ArenaSlot only had the phone ROW class (.swu-m-scroll: overflow-y hidden), so on
                    // a shorter screen P3/P4's extra units were cut off with no way to scroll (owner, 2026-11-22).
                    + '.swu-tcol > .swu-m-arena-row [id$="ArenaSlot"]{display:block!important;overflow-x:hidden!important;overflow-y:auto!important}'
                    + '.swu-tcol > [data-trow="band"]{box-sizing:border-box;height:56px!important;min-height:0!important;margin:0!important}'
                    + '.swu-tcol > .swu-m-centers-row{box-sizing:border-box;height:97px;margin-top:0!important}'
                    + '.swu-tcol > [data-trow="hand"]{box-sizing:border-box;height:calc(var(--swu-cardsize, 80px) + 24px);padding-top:4px!important;padding-bottom:4px!important}'
                    + '.swu-tcol > [data-trow="hand"] .swu-m-scroll{box-sizing:border-box;height:calc(var(--swu-cardsize, 80px) + 16px);min-height:0!important}'
                    + '.swu-tcol > .swu-m-footer-stack{position:static!important;margin-top:0!important;height:62px;justify-content:flex-end;box-sizing:border-box}'
                    + '#swuTableRight .swu-tbar{width:100%}'
                    + '.swu-tbl-name{font:600 12px var(--swu-font-label, system-ui),sans-serif;color:rgba(240,230,200,.9);letter-spacing:.03em;white-space:nowrap;'
                    + 'overflow:hidden;text-overflow:ellipsis;max-width:30%;align-self:center;margin:0 6px}'
                    // On a narrow footer the Twin Suns counters (Take/Keep + Blast + Plan, wrapped in two lines) need the room the
                    // seat name takes — which there is squeezed to a lone "P" anyway. Your own name in your own bar says nothing the
                    // bar doesn't, so it steps aside while counters are on offer (swusim-pass-cluster-fit-xbrowser.mjs).
                    + 'html:not(.swu-table-wide) #swuMyControlBand:has(.swu-take-counter:not([hidden])) .swu-tbl-name{display:none}'
                    + '#swuMyControlBand.is-turn,#swuTheirControlBand.is-turn,#swuTableRight .swu-tbar.is-turn{box-shadow:none}'   // the turn pointer says whose turn it is (owner 2026-12-18)
                    + '#swuTableRight .swu-tbl-defeated{filter:grayscale(1) brightness(.6)}'
                    // Base tabs (Fortified / Arrested) as compact chips just RIGHT of the base card, on every board (owner, 2026-11-22:
                    // "move the 'Fortified' and 'Arrested' chips to be on the right of each base card. and make them smaller to fit the
                    // space") — the phone markup has no tab styling of its own (desktop's lives in GameLayout.php, not loaded here).
                    // ⚠ The phone CSS gives EVERY child of a centre cell width:100% (.swu-m-center > div): the base SLOT is shrunk to its
                    // card so the chips sit against the card, not past an empty half-cell; the tabs take only their own width. The health
                    // bar follows the card by script (inline left/width), so it moves with it. swusim-table-bases-arenas-xbrowser.mjs
                    + '.swu-tcol .swu-m-center > [id$="BaseSlot"]{flex:0 0 auto;width:auto!important;max-width:100%}'
                    + '.swu-tcol .swu-m-center > .swu-base-tabs{display:flex;flex-direction:column;justify-content:center;align-items:flex-start;gap:3px;margin:0 0 0 4px;flex:none;width:auto!important}'
                    + '.swu-tcol .swu-m-center > .swu-base-tabs:empty{display:none}'
                    + '.swu-tcol .swu-base-tab{display:inline-flex;align-items:baseline;gap:3px;padding:1px 4px;border-radius:3px;cursor:pointer;'
                    + 'font:700 7px/1.2 var(--swu-font-label, sans-serif);letter-spacing:.08em;text-transform:uppercase;white-space:nowrap}'
                    + '.swu-tcol .swu-base-tab-fort{background:rgba(190,196,206,.28);color:rgba(222,228,238,.95);box-shadow:inset 0 0 0 1px rgba(190,196,206,.6)}'
                    + '.swu-tcol .swu-base-tab-arrest{background:rgba(218,165,32,.25);color:rgba(245,205,110,.98);box-shadow:inset 0 0 0 1px rgba(218,165,32,.7)}'
                    + '.swu-tcol .swu-base-tab-n{font-size:8px;font-weight:900}'
                    // Phone / narrow (plan Task 5): the columns STACK — yours first — and the page scrolls. Each column is one screen tall so
                    // its arenas have room to fill (as each frame of the 1v1 table on a phone). dvh where supported: the browser bar.
                    // The phone root is the page's SCROLLER (a fixed, screen-tall box that scrolls) and a flex column: stacked columns must not be
                    // squeezed into one screen, so it lays them out as blocks — and keeps scrolling, which is how you reach the other column.
                    + 'html:not(.swu-table-wide) #swuMobileRoot.swu-table{display:block!important;overflow-x:hidden!important;overflow-y:auto!important}'
                    + 'html:not(.swu-table-wide) #swuMobileRoot.swu-table > .swu-tcol{height:100vh;height:100dvh}'
                    + 'html:not(.swu-table-wide) #swuTableRight{border-top:2px solid rgba(226,177,60,.45)}'
                    + '#swuTblChip{position:fixed;left:50%;bottom:calc(14px + env(safe-area-inset-bottom, 0px));transform:translateX(-50%);z-index:1200;display:none;'
                    + 'padding:8px 14px;border-radius:999px;border:1px solid rgba(100,250,0,.7);background:rgba(10,24,10,.94);color:#e8ffe0;'
                    + 'font:600 13px system-ui,sans-serif;box-shadow:0 4px 16px rgba(0,0,0,.55);cursor:pointer;white-space:nowrap}'
                    // Wide: the two columns side by side, the full-height sidebar on the right.
                    + W + 'body{overflow:hidden}'
                    + W + '#swuMobileRoot.swu-table{position:fixed!important;top:0!important;left:0!important;bottom:0!important;right:' + SB + '!important;'
                    + 'width:auto!important;height:auto!important;min-height:0!important;display:flex!important;flex-direction:row!important;padding:0!important;margin:0!important;overflow:hidden!important}'
                    + W + '#swuMobileRoot.swu-table > .swu-tcol{flex:1 1 0;height:100%;overflow:hidden}'
                    + W + '#swuTableRight{border-left:1px solid rgba(226,177,60,.35)}'
                    // The leader/base row becomes TWO lines — the top board's pair above the bottom board's, the centre line between.
                    + W + '.swu-tcol > .swu-m-centers-row{height:194px;flex-wrap:wrap;row-gap:0;padding:0 30px!important;background:none!important}'
                    + W + '.swu-tcol > .swu-m-centers-row > .swu-m-center{flex:0 0 calc(50% - 2px)!important;height:97px;box-sizing:border-box;align-items:center}'
                    + W + '.swu-tcol > .swu-m-centers-row > .swu-m-center:nth-child(n+3){background:rgba(var(--turn-theirs-rgb),0.05);box-shadow:inset 0 -2px 0 rgba(226,177,60,.55)}'
                    + ord('swuTableLeft', [3, 4, 2, 1]) + ord('swuTableRight', [4, 3, 1, 2])
                    // ── 3 players (plan Phase 2; owner 2026-11-22: "[them1][them2] / [Me]") ─────────────────────────────────────────────
                    // Same rows, re-flowed into ONE 4-column grid: the two columns and the centre rows become display:contents, so every row
                    // (and each centre cell) is placed by itself. Them 1 = the left column's top board, them 2 = the right column's (it holds
                    // nothing else). Your leader cards are lifted out of their slot too, so the two Twin Suns leaders sit either side of your
                    // base, which is centred under the seam. Selectors stay on the original DOM (the generated render targets those ids).
                    + T3 + ' > .swu-tcol,' + T3 + ' .swu-tcol > .swu-m-centers-row,' + T3 + ' #swuTableLeft .swu-m-centers-row > .swu-m-center:nth-child(1),'
                    + T3 + ' #myLeaderSlot,' + T3 + ' #myLeaderWrapper,' + T3 + ' #myLeader{display:contents!important}'
                    + T3 + '{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr));column-gap:0;row-gap:0}'
                    + T3 + ' #swuTableLeft .swu-m-center:nth-child(4){grid-column:1/2}'        // them 1's leaders, outward
                    + T3 + ' #swuTableLeft .swu-m-center:nth-child(3){grid-column:2/3}'        // them 1's base, inside
                    + T3 + ' #swuTableRight .swu-m-center:nth-child(1){grid-column:3/4}'       // them 2's base, inside
                    + T3 + ' #swuTableRight .swu-m-center:nth-child(2){grid-column:4/5}'       // them 2's leaders, outward
                    + T3 + ' #swuTableLeft .swu-m-center:nth-child(3),' + T3 + ' #swuTableLeft .swu-m-center:nth-child(4),' + T3 + ' #swuTableRight .swu-m-center'
                    + '{height:97px;box-sizing:border-box;align-items:center;background:rgba(var(--turn-theirs-rgb),0.05);box-shadow:inset 0 -2px 0 rgba(226,177,60,.55)}'
                    + T3 + ' #myLeader-0{grid-column:1/2;justify-self:end;align-self:center}'
                    + T3 + ' #myLeader-1{grid-column:4/5;justify-self:start;align-self:center}'
                    + T3 + ' #swuTableLeft .swu-m-center:nth-child(2){grid-column:2/4;justify-self:center;width:calc(50% - 2px)!important;height:97px;box-sizing:border-box;align-items:center}'
                    + T3 + ' #swuTableLeft > [data-trow="arena-bot"],' + T3 + ' #swuTableLeft > [data-trow="hand"],' + T3 + ' #swuTableLeft > [data-trow="footer"]{grid-column:1/5}'
                    // Wide: one screen, fixed rows — bands · their arenas · their leader/base line · yours · your arenas · hand · footer.
                    // ⚠ The 4-place wide rule sets display:flex at html.swu-table-wide weight — the grid must carry the same prefix to win.
                    + W + T3 + '{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr));grid-template-rows:56px minmax(0,1fr) 97px 97px minmax(0,1fr) calc(var(--swu-cardsize, 80px) + 24px) 62px}'
                    + W + T3 + ' #swuTheirControlBand{grid-area:1/1/2/3}' + W + T3 + ' #swuTableRight > [data-trow="band"]{grid-area:1/3/2/5}'
                    + W + T3 + ' #swuTableLeft > [data-trow="arena-top"]{grid-area:2/1/3/3}' + W + T3 + ' #swuTableRight > [data-trow="arena-top"]{grid-area:2/3/3/5}'
                    + W + T3 + ' .swu-m-center[data-seat],' + W + T3 + ' #swuTableLeft .swu-m-center:nth-child(3),' + W + T3 + ' #swuTableLeft .swu-m-center:nth-child(4){grid-row:3/4}'
                    + W + T3 + ' #myLeader-0,' + W + T3 + ' #myLeader-1,' + W + T3 + ' #swuTableLeft .swu-m-center:nth-child(2){grid-row:4/5}'
                    + W + T3 + ' #swuTableLeft > [data-trow="arena-bot"]{grid-row:5/6}' + W + T3 + ' #swuTableLeft > [data-trow="hand"]{grid-row:6/7}'
                    + W + T3 + ' #swuTableLeft > [data-trow="footer"]{grid-row:7/8}'
                    // Narrow desktop window: them 1, them 2, then you, stacked — the page scrolls (as the 4-place table stacks).
                    + N + T3 + '{display:grid!important;overflow-x:hidden!important;overflow-y:auto!important;'
                    + 'grid-template-rows:56px 40vh 97px 56px 40vh 97px 97px 45vh auto 62px}'
                    + N + T3 + ' #swuTheirControlBand{grid-area:1/1/2/5}' + N + T3 + ' #swuTableLeft > [data-trow="arena-top"]{grid-area:2/1/3/5}'
                    + N + T3 + ' #swuTableLeft .swu-m-center:nth-child(4){grid-area:3/1/4/3}' + N + T3 + ' #swuTableLeft .swu-m-center:nth-child(3){grid-area:3/3/4/5}'
                    + N + T3 + ' #swuTableRight > [data-trow="band"]{grid-area:4/1/5/5}' + N + T3 + ' #swuTableRight > [data-trow="arena-top"]{grid-area:5/1/6/5}'
                    + N + T3 + ' #swuTableRight .swu-m-center:nth-child(1){grid-area:6/1/7/3}' + N + T3 + ' #swuTableRight .swu-m-center:nth-child(2){grid-area:6/3/7/5}'
                    + N + T3 + ' #myLeader-0,' + N + T3 + ' #myLeader-1,' + N + T3 + ' #swuTableLeft .swu-m-center:nth-child(2){grid-row:7/8}'
                    + N + T3 + ' #swuTableLeft > [data-trow="arena-bot"]{grid-row:8/9}' + N + T3 + ' #swuTableLeft > [data-trow="hand"]{grid-row:9/10}'
                    + N + T3 + ' #swuTableLeft > [data-trow="footer"]{grid-row:10/11}'
                    // The log/chat sidebar ends the narrow page at full width (it is in the root's flow here; auto-placed it took ONE column).
                    + N + T3 + ' #swuSidebar{grid-column:1/-1}'
                    // Your leaders are lifted out of #myLeaderSlot (display:contents draws no box), so the slot's eliminated-player grey
                    // (body.swu-self-defeated #myLeaderSlot, above) never reaches them — the cards carry it here (final review).
                    + 'body.swu-self-defeated ' + T3 + ' [data-mzid^="myLeader-"]{filter:grayscale(1) brightness(0.5)}'
                    + W + '#swuSidebar{position:fixed!important;top:0!important;right:0!important;bottom:0!important;'
                    + 'width:' + SB + '!important;height:auto!important;overflow:hidden!important;z-index:20;box-sizing:border-box;padding:10px 6px 10px 12px!important;'
                    + 'display:flex!important;flex-direction:column!important;background:rgb(8,12,18)!important}'
                    + W + '#swuSidebar > *{flex:none;max-width:100%;box-sizing:border-box}'
                    + W + '#swuSidebar #swuLogPanel{flex:1 1 auto!important;min-height:0!important;max-height:none!important;overflow-y:auto!important}'
                    + W + '#swuSidebarHeader{flex-wrap:wrap!important;gap:6px;width:auto!important}'
                    + W + '#turn-miasma-overlay{right:' + SB + '!important;width:auto!important}'
                    + W.trim() + '{--swu-sidebar-w:' + SB + '}';   // the Effect Stack's drag clamp reads it
            var st = document.createElement('style'); st.id = 'swuTableStyle'; st.textContent = css;
            (document.head || document.documentElement).appendChild(st);
            // The right column's bars: resources (ready/total + Credits, the same counter the opponent badge uses) and hand size.
            // Written ONLY when a value changed: the column's MutationObserver calls this, and a write of the same text still counts
            // as a mutation — writing unconditionally re-triggered it every frame for the whole game (final review, 960 writes / 2s).
            var tblResRaw = {};
            window.swuTableRefreshBars = function () {
                var s = window.SWUTableLayout.seating; if (!s) return;
                [s.right.top, s.right.bottom].forEach(function (n) {
                    if (!n) return;   // 3P: no bottom board in the right column
                    var raw = String(window['p' + n + 'ResourcesData'] || '');
                    if (tblResRaw[n] !== raw && typeof updateResCounterFromData === 'function') {
                        tblResRaw[n] = raw; updateResCounterFromData('p' + n + 'ResourcesData', 'swuTblRes' + n);
                    }
                    var hc = document.getElementById('swuTblHand' + n), hs = document.getElementById('p' + n + 'HandSlot');
                    var cnt = hs ? String(hs.querySelectorAll('[id^="p' + n + 'Hand-"]').length) : '';
                    if (hc && hc.textContent !== cnt) hc.textContent = cnt;
                    // The hand is ONE card back with its count on it (gameboard redesign): the back is the same cosmetic-resolved path the engine's
                    // own hand cards carry (data-cos-back, as the 2P opponent pile reads it). Written only on change (this runs from the observer).
                    var hi = document.getElementById('swuTblHandImg' + n);
                    if (hi) {
                        var first = hs ? hs.querySelector('[id^="p' + n + 'Hand-"]') : null;
                        var him = first ? (first.tagName === 'IMG' ? first : first.querySelector('img')) : null;
                        if (him) {
                            var back = him.getAttribute('data-cos-back') || him.getAttribute('src') || him.src;
                            if (back && hi.getAttribute('src') !== back) hi.setAttribute('src', back);
                            if (hi.hidden) hi.hidden = false;
                        } else if (!hi.hidden) hi.hidden = true;
                    }
                });
                tblSeatState();
            };
            // Per SEAT, on every board of the table: whose turn it is (.is-turn on its bar), who is out (.swu-tbl-defeated, right column
            // — the left column keeps the board's own swu-opp-/swu-self-defeated), and each board's name. Class toggles and text writes
            // happen only on change.
            var tblSeatState = function () {
                var s = window.SWUTableLayout.seating; if (!s) return;
                var my = document.getElementById('swuMyControlBand'), their = document.getElementById('swuTheirControlBand');
                if (my && !my.hasAttribute('data-seat')) my.setAttribute('data-seat', String(s.left.bottom));
                if (their && !their.hasAttribute('data-seat')) their.setAttribute('data-seat', String(s.left.top));
                [my, their].forEach(function (band) {
                    if (!band || band.querySelector('.swu-tbl-name')) return;
                    var nm = document.createElement('span'); nm.className = 'swu-tbl-name'; nm.setAttribute('data-seat', band.getAttribute('data-seat'));
                    band.appendChild(nm);
                });
                document.querySelectorAll('.swu-tbl-name[data-seat]').forEach(function (nm) {
                    var n = +nm.getAttribute('data-seat');
                    var label = (typeof swuSeatName === 'function') ? swuSeatName(n) : ('P' + n);
                    if (nm.textContent !== label) nm.textContent = label;
                });
                var turn = parseInt(String(window.TurnPlayerData || '').trim(), 10);
                document.querySelectorAll('#swuMyControlBand, #swuTheirControlBand, #swuTableRight .swu-tbar').forEach(function (bar) {
                    bar.classList.toggle('is-turn', +bar.getAttribute('data-seat') === turn);
                });
                // The TURN POINTER, one per seat's base (gameboard redesign; the gold band outline is gone): on only for the seat whose turn it
                // is, tinted with that base's own aspect colour (its health bar's --hb-c, so the two can never disagree). Change-only writes.
                document.querySelectorAll('.swu-tcol .swu-turn-ptr[data-seat]').forEach(function (ptr) {
                    var bar = ptr.parentNode && ptr.parentNode.querySelector('.swu-hb');
                    var c = bar && bar.style.getPropertyValue('--hb-c'); c = c ? c.trim() : '';
                    if (c && ptr.style.getPropertyValue('--ptr-c') !== c) ptr.style.setProperty('--ptr-c', c);
                    var on = +ptr.getAttribute('data-seat') === turn && !!bar;
                    if (ptr.classList.contains('is-on') !== on) ptr.classList.toggle('is-on', on);
                });
                var live = String(window.LiveSeatsData || window.SeatOrderData || '').trim();
                document.querySelectorAll('#swuTableRight [data-seat]').forEach(function (el) {
                    el.classList.toggle('swu-tbl-defeated', live !== '' && live.indexOf(el.getAttribute('data-seat')) === -1);
                });
            };
            // The TurnPlayerData setter (below) calls this on the turn's move, so the pointer follows at once rather than on the 250ms tick.
            window.swuUpdateTurnPointer = function () { tblSeatState(); };
            // Called by the generated render right after it draws the right column (SWURenderSeatPair). That column is DISPLAY-ONLY:
            // the shared card renderer marks a card playable from the server's metadata — in 4P Always Two your partner's hand comes
            // face-up AND glowing, because the team may act through either board — but you only ever act for your own board. So its
            // play state and click handlers are stripped here, every render; a choice's targets are lit separately (swuTableMarkTargets).
            window.swuTableAfterSeatPair = function () {
                var col = document.getElementById('swuTableRight'); if (!col) return;
                col.querySelectorAll('[onclick]').forEach(function (el) { el.removeAttribute('onclick'); });
                col.querySelectorAll('.selectable-card').forEach(function (el) { el.classList.remove('selectable-card'); });
                // What the left column shows for its bases, per right-column seat: tabs, health bar, the Extra Base HP pip.
                var s = window.SWUTableLayout.seating;
                [s.right.top, s.right.bottom].forEach(function (n) {
                    if (!n) return;   // 3P: no bottom board in the right column
                    if (window.swuRenderBaseTabs) window.swuRenderBaseTabs('p' + n);
                    if (window.swuRenderBaseHealth) window.swuRenderBaseHealth('p' + n);
                    if (window.swuRenderBaseMaxHpPip) window.swuRenderBaseMaxHpPip('p' + n);
                });
                // An opponent's any-player Action (C-3P0) drawn here stays usable (it is acting as yourself, not for their board).
                if (window.swuRefreshUnitActionGlows) window.swuRefreshUnitActionGlows();
                window.swuTableRefreshBars();
                if (typeof window.swuTableMarkTargets === 'function') window.swuTableMarkTargets();
            };
            // ── Targeting across the table (plan Task 4) ───────────────────────────────────────────────────────────────────────
            // A choice names its cards by seat (SelectionMode._twAllSpecs, e.g. p3GroundArena-0), and the right column's cards carry
            // exactly those ids — so a legal one is lit and a click submits it through swuSubmitPreviewTarget (the path the Home tiles
            // use: single picks submit, "up to N" picks accumulate). A spec on a subcard (…-i.u<k>) lights its host with a dashed edge
            // and opens a small picker. Your own column keeps the board's ordinary selection.
            var tblLegal = function () {
                var sm = window.SelectionMode, v = window.swuView || {}, legal = {}, sub = {};
                if (!(sm && sm.active && Array.isArray(sm._twAllSpecs))) return null;
                sm._twAllSpecs.forEach(function (sp) {
                    if (!sp || !sp.zone || sp.actionPayload) return;
                    var z = String(sp.zone), m = /^p(\d+)(.+)$/.exec(z), seat = 0, suffix = '';
                    if (m) { seat = +m[1]; suffix = m[2]; }
                    else if (z.indexOf('my') === 0) { seat = +v.viewSeat; suffix = z.slice(2); }
                    else if (z.indexOf('their') === 0) { seat = +v.oppSeat; suffix = z.slice(5); }
                    if (!seat) return;
                    var key = 'p' + seat + suffix;
                    if (sp.subIndex !== null && sp.subIndex !== undefined) {
                        if (sp.isSpecificCard) { var h = key + '-' + sp.specificIndex; (sub[h] = sub[h] || []).push(h + '.u' + sp.subIndex); }
                        return;
                    }
                    legal[key + '-' + (sp.isSpecificCard ? sp.specificIndex : '*')] = true;
                });
                return { legal: legal, sub: sub, picked: Array.isArray(sm.multiSelected) ? sm.multiSelected : [] };
            };
            window.swuTableMarkTargets = function () {
                var col = document.getElementById('swuTableRight'); if (!col) return;
                var L = tblLegal(), first = null;
                col.querySelectorAll('[id^="p"]').forEach(function (el) {
                    var m = /^(p\d[A-Za-z]+)-(\d+)$/.exec(el.id); if (!m) return;   // card elements only (not slots/wrappers)
                    var hit = !!(L && (L.legal[el.id] || L.legal[m[1] + '-*'])), subHit = !hit && !!(L && L.sub[el.id]);
                    el.classList.toggle('swu-table-target', hit);
                    el.classList.toggle('swu-table-subhost', subHit);
                    el.classList.toggle('swu-table-picked', hit && L.picked.indexOf(el.id) >= 0);
                    el._swuTblSubs = subHit ? L.sub[el.id] : null;
                    if ((hit || subHit) && !first) first = el;
                });
                // A NEW choice with targets here: bring the first one into view inside its (scrolling) arena.
                var sm = window.SelectionMode;
                var key = L ? (String(sm.decisionIndex) + '|' + Object.keys(L.legal).concat(Object.keys(L.sub)).sort().join(',')) : '';
                // Only the ARENA scrolls (it scrolls inside its fixed box) — never the page: on a phone the chip below says where the
                // targets are, and jumping the whole page to the other column unasked would lose the player's place.
                if (key && key !== window.__swuTableChoiceKey && first) {
                    var box = first.closest('.swu-m-scroll');
                    if (box) {
                        var fr = first.getBoundingClientRect(), br = box.getBoundingClientRect();
                        if (fr.top < br.top || fr.bottom > br.bottom) box.scrollTop += (fr.top - br.top) - Math.max(0, (box.clientHeight - fr.height) / 2);
                        if (fr.left < br.left || fr.right > br.right) box.scrollLeft += (fr.left - br.left) - Math.max(0, (box.clientWidth - fr.width) / 2);
                    }
                }
                window.__swuTableChoiceKey = key;
                tblChip(sm && sm.active);
            };
            // Phone: when the open choice's targets are all off-screen (typically in the other column), a chip says where and scrolls
            // there on tap. Wide tables show everything at once and never need it.
            var tblChip = function (choosing) {
                var chip = document.getElementById('swuTblChip');
                var wide = document.documentElement.classList.contains('swu-table-wide');
                var lit = choosing && !wide ? [].slice.call(document.querySelectorAll('#swuTableRight .swu-table-target, #swuTableRight .swu-table-subhost, #swuTableLeft .selectable-card')) : [];
                var H = window.innerHeight;
                var visible = lit.some(function (el) { var r = el.getBoundingClientRect(); return r.width > 0 && r.bottom > 0 && r.top < H; });
                if (!lit.length || visible) { if (chip) chip.style.display = 'none'; return; }
                if (!chip) {
                    chip = document.createElement('button'); chip.type = 'button'; chip.id = 'swuTblChip'; document.body.appendChild(chip);
                    chip.addEventListener('click', function () {
                        // By id: every render replaces the column's cards, so a held element would be a detached copy.
                        var t = chip._swuTargetId ? document.getElementById(chip._swuTargetId) : null;
                        if (t && t.scrollIntoView) t.scrollIntoView({ block: 'center' });
                        chip.style.display = 'none';
                    });
                }
                var first = lit[0], r = first.getBoundingClientRect();
                var seat = +((/^p(\d)/.exec(first.id) || [])[1] || 0);
                var who = seat ? ("P" + seat + "'s board") : 'your board';
                chip.textContent = 'Targets on ' + who + ' ' + (r.top >= H ? '\u2193' : '\u2191');
                chip._swuTargetId = first.id;
                chip.style.display = 'block';
            };
            var tblPickSubcard = function (list) {
                if (!list || !list.length) return;
                if (list.length === 1) { window.swuSubmitPreviewTarget(list[0]); return; }
                var box = document.getElementById('swuTblSubPick');
                if (!box) { box = document.createElement('div'); box.id = 'swuTblSubPick'; document.body.appendChild(box); }
                box.innerHTML = '<div class="swu-tbl-sub-title">Choose an upgrade</div>';
                list.forEach(function (mz, i) {
                    var b = document.createElement('button'); b.type = 'button'; b.textContent = 'Upgrade ' + (i + 1);
                    b.onclick = function () { box.style.display = 'none'; window.swuSubmitPreviewTarget(mz); };
                    box.appendChild(b);
                });
                var c = document.createElement('button'); c.type = 'button'; c.textContent = 'Cancel'; c.className = 'swu-tbl-sub-cancel';
                c.onclick = function () { box.style.display = 'none'; }; box.appendChild(c);
                box.style.display = 'flex';
            };
            var tst = document.createElement('style'); tst.id = 'swuTableTargetStyle';
            tst.textContent = '.swu-table-target,.swu-table-subhost{display:inline-block;position:relative;border-radius:8px;cursor:pointer;transition:transform 160ms cubic-bezier(.2,.9,.2,1)}'
                + '.swu-table-target:hover,.swu-table-subhost:hover{transform:translateY(-4px) scale(1.04)}'
                + '.swu-table-target img:not(.counter-image-icon){border-radius:6px;border:2px solid rgba(100,250,0,.5);box-shadow:0 0 12px rgba(100,250,0,.5),0 0 6px rgba(100,250,0,.5)}'
                + '.swu-table-subhost img:not(.counter-image-icon){border-radius:6px;border:2px dashed rgba(100,250,0,.85);box-shadow:0 0 10px rgba(100,250,0,.35)}'
                + '.swu-table-picked img:not(.counter-image-icon){border-color:rgba(255,198,46,1);box-shadow:0 0 14px rgba(255,198,46,.9)}'
                + '#swuTblSubPick{position:fixed;left:50%;top:50%;transform:translate(-50%,-50%);z-index:1000;display:none;flex-direction:column;gap:6px;'
                + 'padding:12px;border-radius:10px;background:rgba(10,16,24,.97);border:1px solid rgba(226,177,60,.6);box-shadow:0 8px 24px rgba(0,0,0,.6)}'
                + '#swuTblSubPick button{font:600 13px system-ui,sans-serif;padding:6px 14px;border-radius:6px;border:1px solid rgba(100,250,0,.6);background:rgba(20,40,20,.9);color:#e8ffe0;cursor:pointer}'
                + '#swuTblSubPick .swu-tbl-sub-cancel{border-color:rgba(255,255,255,.25);background:rgba(40,40,40,.9);color:#ddd}'
                + '.swu-tbl-sub-title{color:#f0e6c8;font:600 13px system-ui,sans-serif;margin-bottom:2px}';
            (document.head || document.documentElement).appendChild(tst);
            var armBars = function () {
                var col = document.getElementById('swuTableRight'); if (!col) return;
                var queued = false;
                new MutationObserver(function () {
                    if (queued) return; queued = true;
                    requestAnimationFrame(function () { queued = false; window.swuTableRefreshBars(); window.swuTableMarkTargets(); });
                }).observe(col, { childList: true, subtree: true });
                // A lit card's click answers the CHOICE (capture phase: it never reaches the card's own handlers).
                col.addEventListener('click', function (e) {
                    var el = e.target && e.target.closest ? e.target.closest('.swu-table-target, .swu-table-subhost') : null;
                    var choosing = !!(window.SelectionMode && window.SelectionMode.active);
                    if (!el && !choosing && e.target && e.target.closest) {
                        // No open choice: an any-player Action opens its menu; a discard pile opens (public information).
                        var act = e.target.closest('.unit-has-actions[data-swu-act-mz]');
                        if (act && col.contains(act) && window.swuShowUnitActionMenu) {
                            e.preventDefault(); e.stopPropagation();
                            window.swuShowUnitActionMenu(act.getAttribute('data-swu-act-mz'), act, true); return;
                        }
                        var pile = e.target.closest('[id$="DiscardSlot"], [id$="PurgedSlot"]'), pm = pile && /^p(\d)(Discard|Purged)Slot$/.exec(pile.id);
                        if (pm && col.contains(pile) && typeof ShowZonePopup === 'function') {
                            e.preventDefault(); e.stopPropagation(); ShowZonePopup('p' + pm[1] + pm[2]); return;
                        }
                    }
                    if (!el || !col.contains(el)) return;
                    e.preventDefault(); e.stopPropagation();
                    if (el.classList.contains('swu-table-subhost')) tblPickSubcard(el._swuTblSubs);
                    else if (typeof window.swuSubmitPreviewTarget === 'function') window.swuSubmitPreviewTarget(el.id);
                    setTimeout(window.swuTableMarkTargets, 30);
                }, true);
                // The decision UI establishes SelectionMode after the board is drawn, and a multi-pick changes without a repaint, so the
                // marks are also refreshed on a short tick (a handful of elements; cheap).
                setInterval(function () { window.swuTableMarkTargets(); tblSeatState(); }, 250);
                window.swuTableRefreshBars();
            };
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', armBars); else armBars();
        })();
    }
    window.SimViewerOwnsTurn = function (turnSeat, viewerSeat) {
        turnSeat = parseInt(turnSeat, 10); viewerSeat = parseInt(viewerSeat, 10);
        if (isNaN(turnSeat) || isNaN(viewerSeat)) return false;
        if (turnSeat === viewerSeat) return true;
        return !!window.SWUIsAlwaysTwo && (turnSeat % 2) === (viewerSeat % 2);
    };
    window.swuMyTurn = function () { return window.SimViewerOwnsTurn(String(window.TurnPlayerData || '').trim(), MY_PLAYER_ID); };

    // ── Phase track ────────────────────────────────────────────────────────────
    var PHASE_ALIASES = {
        APS:'APS', ACTIONPHASESTART:'APS', MAIN:'MAIN',
        RGS:'RGS', REGROUPSTART:'RGS', DRAW:'DRAW', DRAWPHASE:'DRAW',
        RES:'RES', RESOURCEPHASE:'RES', READY:'READY', READYPHASE:'READY'
    };
    function normalizePhase(raw) {
        return PHASE_ALIASES[(raw||'').toString().trim().toUpperCase().replace(/[^A-Z0-9]/g,'')] || '';
    }
    function updatePhaseTrack() {
        var bar = document.getElementById('swuMidbar'); if (!bar) return;
        var norm = normalizePhase(typeof window.CurrentPhaseData === 'string' ? window.CurrentPhaseData : '');
        bar.querySelectorAll('[data-phase-step]').forEach(function(el) {
            el.classList.toggle('is-active', el.getAttribute('data-phase-step') === norm);
        });
    }

    // ── Phase line ────────────────────────────────────────────────────────────
    // USER RULING 2026-08-31: the vocabulary is START → ACTION → REGROUP → ACTION → REGROUP → … → END,
    // and nothing finer. The community ask behind it is that players read the regroup phase as "the
    // start of the next turn" rather than as a phase of its own, so a round reads as "turn 1, turn 2,
    // turn 3". Naming the two phases — and letting the player watch the line flip back and forth under
    // a Round number that only ticks once per loop — is what makes the structure legible.
    // The regroup SUB-STEPS (Draw / Resource / Ready) are deliberately NOT shown: they are noise for
    // this purpose, and "REGROUP PHASE · RESOURCE" did not fit the sidebar without clipping.
    //
    // APS/MAIN are the action phase, RGS/DRAW/RES/READY the regroup phase (TurnSchema.txt).
    // ⚠ START IS APS AT ROUND 1. The pregame (mulligan + "choose 2 cards to resource") runs inside the
    //   first ActionPhaseStart, which otherwise auto-advances straight to MAIN — so an APS you can
    //   actually SEE at round 1 is the pregame. Measured live: it used to label itself "Action".
    //   A round-1 APS held open by a start-of-round trigger would also read START; that window is the
    //   pregame in every practical case.
    // ⚠ END is driven by the GAMEOVER/MATCHOVER flash interception further down — the only signal the
    //   client gets — and is sticky, because the flash itself is transient.
    var PHASE_KIND = { APS:'action', MAIN:'action', RGS:'regroup', DRAW:'regroup', RES:'regroup', READY:'regroup' };
    var PHASE_WORD = { start:'Start', action:'Action', regroup:'Regroup', end:'End' };
    function updatePhaseLine() {
        var line = document.getElementById('swuPhaseLine'); if (!line) return;
        var name = document.getElementById('swuPhaseName');
        var norm = normalizePhase(typeof window.CurrentPhaseData === 'string' ? window.CurrentPhaseData : '');
        var kind = PHASE_KIND[norm] || '';
        if (window.swuGameHasEnded) kind = 'end';
        else if (kind === 'action' && norm === 'APS' && parseInt(window.TurnNumberData, 10) === 1) kind = 'start';
        if (kind === '') { line.removeAttribute('data-phase-kind');
                           if (name) name.textContent = '—'; return; }
        line.setAttribute('data-phase-kind', kind);
        if (name) name.textContent = PHASE_WORD[kind];
    }

    // ── Round counter ─────────────────────────────────────────────────────────
    function updateRound() {
        var el = document.getElementById('swuRoundNumber'); if (!el) return;
        var n = parseInt(window.TurnNumberData, 10);
        el.textContent = isNaN(n) ? '—' : n;
    }

    // ── Twin Suns house rules chip ────────────────────────────────────────────
    // Lists the game's house rules (myActionsData.houseRules — fixed at setup). Hidden in every game without any.
    // A click/tap toggles the list (a title tooltip alone would never show on a phone).
    function updateHouseRulesChip() {
        var chip = document.getElementById('swuHouseRulesChip');
        var pop  = document.getElementById('swuHouseRulesPop');
        if (!chip || !pop) return;
        var ad = window.myActionsData || {};
        // [{id, text}]; the 4th counter's line carries its live state (nothing else on the board shows who took it).
        var rules = (ad.houseRules || []).map(function (r) {
            var t = String((r && r.text) || r || '');
            if (r && (r.id === 'takeCredit' || r.id === 'takeRestore') && ad.fourthState) {
                t += ad.fourthState === 'AVAILABLE' ? ' · available' : ' · taken by ' + ad.fourthState;
            }
            return t;
        });
        chip.hidden = rules.length === 0;
        // The WRAPPER too: it is a flex item in the round row, and an empty one still takes a gap (and can wrap).
        if (chip.parentElement) chip.parentElement.hidden = rules.length === 0;
        if (!rules.length) { pop.hidden = true; return; }
        var text = rules.join('\n');
        if (pop.getAttribute('data-text') !== text) {
            pop.setAttribute('data-text', text);
            pop.innerHTML = '<span class="swu-hr-pop-title">House rules</span>' +
                rules.map(function (r) { return '<span class="swu-hr-pop-row">' + String(r).replace(/[&<>"]/g, function (c) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }) + '</span>'; }).join('');
            chip.title = 'House rules: ' + rules.join(', ');
        }
    }
    window.swuToggleHouseRules = function () {
        var chip = document.getElementById('swuHouseRulesChip');
        var pop  = document.getElementById('swuHouseRulesPop');
        if (!chip || !pop) return;
        pop.hidden = !pop.hidden;
        chip.setAttribute('aria-expanded', pop.hidden ? 'false' : 'true');
    };
    document.addEventListener('click', function () {
        var pop = document.getElementById('swuHouseRulesPop');
        if (pop && !pop.hidden) window.swuToggleHouseRules();
    });

    // ── Initiative ────────────────────────────────────────────────────────────
    // The hex button lives on whichever side currently controls the initiative
    // counter. InitiativeCounterData encodes that as P<n>_UNCLAIMED (the holder
    // still has it "available" this round) or P<n>_CLAIMED (that player took it
    // this round — it has moved to its "taken" side). CR 2.2.2 / 4.7.
    window.swuRefreshInitiative = function () { updateInitiative(); };
    function updateInitiative() {
        var ctrl = document.getElementById('swuInitControl');
        var txt  = document.getElementById('swuInitHexText');
        if (!ctrl || !txt) return;

        var state = typeof window.InitiativeCounterData === 'string'
            ? window.InitiativeCounterData.trim() : '';
        var pn      = parseInt(state.charAt(1), 10);          // 1 or 2 (NaN if unset)
        var claimed = /_CLAIMED$/.test(state);
        var sideIsMe = (pn === MY_PLAYER_ID);                 // controller's side = the button's side

        // Palette like the turn indicator: green on my side, red on theirs (cyan if unset).
        var hasSide = !isNaN(pn);
        ctrl.classList.toggle('is-mine',   hasSide && sideIsMe);
        ctrl.classList.toggle('is-theirs', hasSide && !sideIsMe);

        var isMyTurn    = window.swuMyTurn();
        var isMainPhase = (String(window.CurrentPhaseData||'').trim() === 'MAIN');
        var canAct      = isMyTurn && isMainPhase;
        var canTake     = canAct && !claimed;                 // "Take the Initiative" action legal

        // The word is static ("Initiative", in the markup); state is shown by the fill
        // (claimed = cyan, rising bottom→top) and a fade when initiative changes sides.
        // The desktop seat bands (GameLayout.php, >800px) hold the token as a chip beside the player's NAME (#swuMyWho / #swuTheirWho);
        // every other layout keeps it in the hand-band control cluster.
        // The phone's 2P seat bands (GameLayoutMobile.php, .swu-m2) are the same idea at any width: they set SWU_PHONE_BANDS.
        var bandUI = !!window.SWU_BAND_LAYOUT && (!!window.SWU_PHONE_BANDS || (window.matchMedia && window.matchMedia('(min-width: 801px)').matches));
        // Stage 3 (phone, 3+ seats): THEIR band is whichever opponent the matchup view shows, so a holder who is a THIRD seat (or any seat, on the
        // Home view) has no band to sit on — the chip parks in the hidden default home and that seat's tile names the holder instead.
        var holderOffBoard = !!window.SWU_M3 && !sideIsMe && hasSide && !(window.swuView && window.swuView.mode === 'matchup' && window.swuView.oppSeat === pn);
        var targetBand = document.getElementById(bandUI ? (sideIsMe ? 'swuMyWho' : (holderOffBoard ? 'swuMyControlBand' : 'swuTheirWho')) : (sideIsMe ? 'swuMyControlBand' : 'swuTheirControlBand'));
        // The multiplayer table: the token sits on the HOLDER's own board — a right-column seat's bar when it is one of those.
        if (!sideIsMe && hasSide && window.SWUTableLayout && window.SWUTableLayout.kind) {
            var tblBar = document.querySelector('#swuTableRight .swu-tbar[data-seat="' + pn + '"]');
            if (tblBar) targetBand = tblBar;
        }
        var prevState  = ctrl.dataset.initState || '';
        var firstRun   = (prevState === '');
        ctrl.dataset.initState = state;

        function applyInitState() {
            ctrl.classList.toggle('is-claimed', claimed);   // fill scaleY(0→1) via CSS transition
            ctrl.classList.toggle('is-takeable', canTake);
        }

        var inBand    = ctrl.parentNode && (ctrl.parentNode.id === 'swuMyControlBand' || ctrl.parentNode.id === 'swuTheirControlBand'
                        || ctrl.parentNode.id === 'swuMyWho' || ctrl.parentNode.id === 'swuTheirWho'
                        || (ctrl.parentNode.classList && ctrl.parentNode.classList.contains('swu-tbar')));
        var sideMoved = !firstRun && inBand && ctrl.parentNode !== targetBand;

        if (sideMoved && targetBand && ctrl.dataset.initAnimating !== '1') {
            // TAKE — initiative switched sides: fade out on the old side, reparent while
            // invisible, fade IN UNFILLED on the new side, THEN let the fill rise (adding
            // is-claimed in the same frame as the reparent skips the fill transition).
            ctrl.dataset.initAnimating = '1';
            ctrl.classList.add('is-leaving');
            setTimeout(function () {
                targetBand.insertBefore(ctrl, targetBand.firstChild);
                ctrl.classList.remove('is-leaving', 'is-claimed');   // settle on new side, unfilled
                ctrl.classList.add('is-entering');
                ctrl.classList.toggle('is-takeable', canTake);
                setTimeout(function () {
                    ctrl.classList.remove('is-entering');
                    ctrl.classList.toggle('is-claimed', claimed);    // fill rises after the fade-in
                    ctrl.dataset.initAnimating = '0';
                }, 340);
            }, 200);
        } else if (ctrl.dataset.initAnimating !== '1') {
            // KEEP (claim, same side → fill rises) or initial placement.
            if (targetBand && ctrl.parentNode !== targetBand) targetBand.insertBefore(ctrl, targetBand.firstChild);
            applyInitState();
        }

        // The home tiles name the initiative holder per seat; repaint them from here, since this is
        // the one place that already runs on every initiative change.
        if (typeof swuTwHighlightActiveSeat === 'function') swuTwHighlightActiveSeat();

        // Pass button (my side only) — live whenever it's my turn in MAIN (CR 4.7).
        var passCtrl = document.getElementById('swuPassControl');
        if (passCtrl) passCtrl.classList.toggle('is-idle', !canAct);

        // Take/Keep Initiative button(s) live in MY controls (desktop: beside Pass; mobile:
        // a prompt bar above the footer). The action is the same engine input wherever the
        // token sits — so this decouples it from the badge's location. The BUTTON shows while
        // the action is live (my MAIN phase, unclaimed) OR once initiative is claimed this round
        // — staying greyed & inert ("Initiative Claimed") for the rest of the round on BOTH
        // sides, including the claimer (who passes out the round, so canAct goes false). Label
        // reflects intent: KEEP if I already hold the unclaimed token, TAKE if the opponent does.
        // The hotkey HINT stays visible alongside the button (even greyed/claimed) — the "I" key
        // is just gated to a no-op while it isn't live, so the hint stays as a reminder.
        var verb = sideIsMe ? 'Keep' : 'Take';
        document.querySelectorAll('.swu-take-init').forEach(function (el) {
            el.hidden = !(canAct || claimed);
            el.classList.toggle('is-taken', claimed);
            var lbl = el.querySelector('span');
            // The seat-band layout says "Initiative" (owner ruling 2026-12-14: never Keep / Take); the claimed state is greyed + the chip fills.
            if (lbl) lbl.textContent = (bandUI || window.SWU_TABLE_BANDS) ? 'Initiative' : (claimed ? 'Initiative Claimed' : (verb + ' Initiative'));
        });

        // Token is a status badge now — hover tooltip explains who holds it / what taking does.
        var hex = document.getElementById('swuInitHex');
        if (hex) {
            var who = sideIsMe ? 'You have' : 'Opponent has';
            hex.title = 'Initiative: ' + who + ' it' + (claimed ? ' (claimed this round)' : '')
                + '. Taking the initiative means you act first next round and pass for the rest of this one.';
        }

        // Twin Suns (Phase 4) counter HUD. Show the Blast/Plan buttons only when this seat may take each
        // counter this round; enforce "a player may only pass if no counter is available to take" (CR §12.5)
        // by disabling the Pass button while a counter is available. The keys are absent/false in a 2-player
        // game (SeatCountForGame() <= 2 → SWUComputeActionsData leaves them false), so both buttons stay
        // hidden and Pass is never disabled — premier is unchanged.
        var _ad = window.myActionsData || {};
        // Dualing Suns: stealing the initiative costs 1 damage to your own base — say so on the control. The default title
        // is remembered on first sight and put back otherwise, so every other format's tooltip is unchanged.
        document.querySelectorAll('.swu-take-init').forEach(function (el) {
            if (el.dataset.defaultTitle === undefined) el.dataset.defaultTitle = el.getAttribute('title') || '';
            var _t = (_ad.initiativeToll > 0 && !claimed)
                ? 'Take the initiative — costs ' + _ad.initiativeToll + ' damage to your base (your opponent holds it)'
                : el.dataset.defaultTitle;
            if (_t) el.setAttribute('title', _t); else el.removeAttribute('title');
        });
        var _blastBtn = document.getElementById('swuBlastBtn');
        var _planBtn  = document.getElementById('swuPlanBtn');
        if (_blastBtn) _blastBtn.hidden = !(canAct && _ad.blastAvailable);
        if (_planBtn)  _planBtn.hidden  = !(canAct && _ad.planAvailable);
        // Twin Suns house rule "Plan Scry" changes what Plan does — say so on the button.
        if (_planBtn) _planBtn.title = _ad.planScry > 0
            ? 'Take the Plan counter (look at the top ' + _ad.planScry + ' cards of your deck: put each on the top or bottom)'
            : 'Take the Plan counter (draw 1, bottom 1)';
        // Twin Suns house rule: the 4th counter. Its label and tooltip follow the game's kind (Credit / Restore N).
        var _fourthBtn = document.getElementById('swuFourthBtn');
        if (_fourthBtn) {
            var _restore = _ad.fourthKind === 'restore';
            var _fLabel = _restore ? 'Restore' : 'Credit';
            var _fSpan = _fourthBtn.querySelector('span');
            if (_fSpan && _fSpan.textContent !== _fLabel) _fSpan.textContent = _fLabel;
            _fourthBtn.title = _restore
                ? 'Take the Restore counter (heal ' + (_ad.restoreAmount || 1) + ' from your base)'
                : 'Take the Credit counter (gain a Credit token)';
            _fourthBtn.hidden = !(canAct && _ad.fourthAvailable);
        }
        var _passBtn = document.getElementById('swuPassBtn');
        if (_passBtn) {
            // CR §12.6.1.a — "players may only pass if there are no counters available to take".
            //
            // ⚠ THE SERVER DECIDES (myActionsData.passAvailable), for two reasons. It counts the
            // INITIATIVE counter, which the old blast/plan-only test here missed — so at three seats,
            // where the last free counter is very often the initiative, Pass stayed offered exactly
            // when the rules forbid it. And it is the same predicate CustomInput enforces, so the
            // button and the server can never disagree.
            //
            // HIDDEN, not disabled (owner, 2026-09-20): a disabled button that silently swallows the
            // click reads as a broken button. Layout is safe — syncPassReserveVar already reserves the
            // worst case (two rows) precisely so the lane does not re-flow as buttons come and go.
            // Absent key (premier / 1P, or an older payload) ⇒ true ⇒ unchanged behaviour.
            var _passOk = (_ad.passAvailable === undefined) ? true : !!_ad.passAvailable;
            _passBtn.hidden = !_passOk;
            _passBtn.disabled = false;
            _passBtn.title = 'Pass (Space)';
        }
    }

    window.swuTakeInitiative = function () {
        SubmitInput('10001', '&cardID=' + encodeURIComponent('InitiativeCounter-0!CustomInput!TakeInitiative'));
    };

    window.swuPassAction = function () {
        SubmitInput('10001', '&cardID=' + encodeURIComponent('myHealth-0!CustomInput!Pass'));
    };

    // Twin Suns (Phase 4): take the blast / plan counter. Routes to CustomInput's BlastCounter/PlanCounter
    // case → SWUTakeCounter (1 dmg to each enemy base / draw-1-bottom-1); taking a counter is a pass.
    window.swuTakeBlastCounter = function () {
        SubmitInput('10001', '&cardID=' + encodeURIComponent('BlastCounter-0!CustomInput!TakeCounter'));
    };
    window.swuTakePlanCounter = function () {
        SubmitInput('10001', '&cardID=' + encodeURIComponent('PlanCounter-0!CustomInput!TakeCounter'));
    };
    // Twin Suns house rule: take the 4th counter (Credit / Restore). CustomInput's FourthCounter case picks the kind.
    window.swuTakeFourthCounter = function () {
        SubmitInput('10001', '&cardID=' + encodeURIComponent('FourthCounter-0!CustomInput!TakeCounter'));
    };
    // Twin Suns pass rule (CR §12.6.1.a): a seat may only pass if no counter is available to take.
    // Guards the Pass BUTTON's click handler and the Space-key shortcut, so neither can route around a
    // hidden button.
    // ⚠ Reads the server's own verdict rather than re-deriving it. The previous version tested only
    // blast/plan and so missed the INITIATIVE counter — the common last-counter case at three seats.
    // Absent key (premier / 1P, older payload) ⇒ passing is allowed ⇒ unchanged.
    window.swuMustTakeCounter = function () {
        var ad = window.myActionsData || {};
        return ad.passAvailable === undefined ? false : !ad.passAvailable;
    };

    // The most button rows the pass cluster can show at once in THIS game (syncPassReserveVar reserves for it).
    // Two players: Take/Keep Initiative + Pass. Twin Suns: Pass is hidden while any counter is available, so the
    // worst case is Take Initiative + one row per counter kind — Blast and Plan, plus the house-rule fourth
    // counter (Credit/Restore) when the game has it. Fixed for the game, so it is printed once here.
    window.SWU_PASS_ROWS = <?php
        $swuPassRows = 2;
        if (function_exists('SeatCountForGame') && SeatCountForGame() > 2) {
            $swuPassRows = max(2, 1 + 2 + ((function_exists('SWUFourthCounterKind') && SWUFourthCounterKind() !== '') ? 1 : 0));
        }
        echo intval($swuPassRows);
    ?>;

    // Hotseat: one person plays both seats from one browser (shared authKey). Switch reloads the
    // page as the OTHER seat. No-op in non-hotseat games.
    window.SWUIsHotseat = <?php echo (function_exists('SWUGameMode') && SWUGameMode() === 'hotseat') ? 'true' : 'false'; ?>;
    window.swuSwitchPlayer = function () {
        if (!window.SWUIsHotseat) return;
        var url = new URL(window.location.href);
        var cur = parseInt(url.searchParams.get('playerID') || '1', 10);
        url.searchParams.set('playerID', cur === 1 ? '2' : '1');
        window.location.href = url.toString();
    };

    // ── Goldfish ⚗ Practice menu — god-mode helpers acting on YOUR (P1) board. Goldfish only;
    // the server re-checks the mode, so these are inert (and the UI absent) in real games. ──
    window.SWUIsGoldfish = <?php echo (function_exists('SWUGameMode') && SWUGameMode() === 'goldfish') ? 'true' : 'false'; ?>;

    // Team Suns (2v2). Orthogonal to SWUGameMode() — that answers goldfish/hotseat/normal and returns
    // '' here — so it gets its own flag, exactly as the server keeps SWU_MODE_TEAMS separate.
    window.SWUIsTeamGame = <?php echo (function_exists('SWUIsTeamGame') && SWUIsTeamGame()) ? 'true' : 'false'; ?>;
    (function () {
        if (!window.SWUIsGoldfish) return;
        function send(action) {
            SubmitInput('10001', '&cardID=' + encodeURIComponent('GfPractice-0!CustomInput!' + action));
        }
        function posInt(id) {
            var el = document.getElementById(id);
            var n = el ? parseInt(el.value, 10) : 0;
            return (isFinite(n) && n > 0) ? n : 0;
        }
        window.swuGfToggle = function () {
            var p = document.getElementById('swuGfPanel');
            if (p) p.classList.toggle('is-open');
        };
        window.swuGfBaseDamage = function () { var n = posInt('swuGfBaseDmgInput'); if (n > 0) send('BaseDamage:' + n); };
        window.swuGfDamageUnits = function () { var n = posInt('swuGfUnitDmgInput'); if (n > 0) send('DamageUnits:' + n); };
        window.swuGfDefeatUnit = function () { send('DefeatUnit'); };
        window.swuGfBounceUnit = function () { send('BounceUnit'); };
        // Close the panel on an outside click.
        document.addEventListener('click', function (e) {
            var panel = document.getElementById('swuGfPanel'), btn = document.getElementById('swuGfBtn');
            if (!panel || !panel.classList.contains('is-open')) return;
            if (panel.contains(e.target) || (btn && btn.contains(e.target))) return;
            panel.classList.remove('is-open');
        });
    })();

    // ── Resource counters ─────────────────────────────────────────────────────
    // Resources collapse to one DOM element (CollapseGroupBy CardID), so DOM counting
    // is unreliable. Parse the raw data string set by NextTurnRender instead.
    // Format: "cardID count json_with_underscores" separated by "<|>".
    // SWUSim convention: Status=1 means ready; Status=0 means exhausted.
    // Opponent cards have no JSON ("-").
    // Credit tokens (CR 3.13) sit in the resource zone but are NOT resources — they're counted
    // separately and excluded from ready/total. The only Credit token is LAW_T01.
    var SWU_CREDIT_TOKEN_ID = 'LAW_T01';
    function parseResCountFromData(rawData) {
        if (!rawData || rawData === '' || rawData === '-') return {ready:0, total:0, credits:0};
        var entries = rawData.split('<|>');
        var total = 0, exhausted = 0, credits = 0;
        for (var i = 0; i < entries.length; i++) {
            var entry = entries[i].trim();
            if (!entry) continue;
            var spaceIdx = entry.indexOf(' ');
            var cardId = spaceIdx >= 0 ? entry.substring(0, spaceIdx) : entry;
            if (cardId === SWU_CREDIT_TOKEN_ID) { credits++; continue; } // Credit token, not a resource
            total++;
            var rest = spaceIdx >= 0 ? entry.substring(spaceIdx + 1) : '';
            var spaceIdx2 = rest.indexOf(' ');
            var jsonPart = spaceIdx2 >= 0 ? rest.substring(spaceIdx2 + 1) : '-';
            if (jsonPart && jsonPart !== '-') {
                try {
                    var obj = JSON.parse(jsonPart.replace(/_/g, ' '));
                    if (obj && parseInt(obj.Status) === 0) exhausted++;
                } catch(e) {}
            }
        }
        return {ready: total - exhausted, total: total, credits: credits};
    }

    function updateResCounterFromData(dataVar, countElId) {
        var el = document.getElementById(countElId); if (!el) return;
        var raw = window[dataVar] || '';
        var c = parseResCountFromData(raw);
        var html = c.ready + '/' + c.total;
        // "+ N" in gold for Credit tokens — only shown when the player has 1+. Hover shows the
        // Credit token card preview (so an opponent can read it).
        if (c.credits > 0) {
            html += ' <span class="swu-credit-count"' +
                ' onmousemove="swuLogCardHover(event,\'' + SWU_CREDIT_TOKEN_ID + '\')"' +
                ' onmouseout="HideCardDetail()">+ ' + c.credits + '</span>';
        }
        el.innerHTML = html;
    }

    function watchResZone(slotId, countElId, dataVar) {
        updateResCounterFromData(dataVar, countElId);
        var slot = document.getElementById(slotId); if (!slot) return;
        new MutationObserver(function() {
            updateResCounterFromData(dataVar, countElId);
        }).observe(slot, {childList: true, subtree: true, attributes: true});
    }

    // ── Deck count badge (player report 2026-09-21: "can't see own deck size") ─────────────────
    // The deck renders as a Stacked single zone, and Core's renderer deliberately zeroes the card's own
    // count bubble in that mode (the stack depth stands in for it — CreateVisualSingleZoneStackHTML), so no
    // number was shown for either deck. The count is in the zone data: a private zone arrives as ONE
    // "CardBack <count> -" entry. The badge lives on the pile (the slot's PARENT), because the renderer
    // replaces the slot's whole contents on every update. Works on desktop (.swu-pile) and mobile
    // (.swu-m-pile) alike, and shows 1 too — the stack draws no layers for a single card, which is exactly
    // when the number matters most (deck-out).
    function swuDeckCountFromData(dataVar) {
        var raw = String(window[dataVar] || '').trim();
        if (!raw) return 0;
        var n = parseInt(raw.split(' ')[1], 10);
        return isFinite(n) && n > 0 ? n : 0;
    }
    function updateDeckCount(slotId, dataVar) {
        var slot = document.getElementById(slotId); if (!slot || !slot.parentElement) return;
        var pile = slot.parentElement;
        var badge = pile.querySelector(':scope > .swu-pile-count');
        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'swu-pile-count';
            badge.setAttribute('aria-label', 'Cards in deck');
            pile.appendChild(badge);
        }
        var n = swuDeckCountFromData(dataVar);
        badge.textContent = String(n);
        badge.hidden = n === 0;              // an empty deck already reads "Empty" on the pile frame
        badge.title = n + (n === 1 ? ' card' : ' cards') + ' in deck';
    }
    function watchDeckCount(slotId, dataVar) {
        updateDeckCount(slotId, dataVar);
        var slot = document.getElementById(slotId); if (!slot) return;
        new MutationObserver(function() { updateDeckCount(slotId, dataVar); })
            .observe(slot, {childList: true, subtree: true});
    }

    // ── Resource panel toggle (mine only) ─────────────────────────────────────
    window.swuToggleMyResources = function() {
        var panel = document.getElementById('myResourcesSlot'); if (!panel) return;
        panel.classList.toggle('is-open');
    };

    // Close resource panel when clicking outside — EXCEPT while a decision is actively asking the
    // player to pick their own resource(s) (paying with Credit tokens, Han Solo's defeat-a-resource,
    // etc.). The Select All / Deselect All / Confirm controls live in the #selection-message bar
    // OUTSIDE the panel, so without this guard clicking them would dismiss the panel mid-selection.
    // The panel must persist until the selection completes; refreshResourceSelectionPanel then
    // auto-closes any panel it auto-opened.
    document.addEventListener('click', function(e) {
        var panel = document.getElementById('myResourcesSlot'); if (!panel) return;
        if (!panel.classList.contains('is-open')) return;
        var sm = window.SelectionMode;
        var selectingResource = !!(sm && sm.active && Array.isArray(sm.allowedZones) &&
            sm.allowedZones.some(function(z) { return z && z.zone === 'myResources'; }));
        if (selectingResource) return; // keep the panel open until the player confirms / picks
        var badge = document.getElementById('swuMyResBadge');
        // The click's PATH, not contains(e.target): opening the panel makes the counter repaint, and once the pips wrap onto a second
        // line that repaint replaces the very pip that was clicked before this listener runs. A detached target is "outside" of
        // everything, so the panel closed in the same click (Petranaki P-86: fine early on, dead once enough resources wrapped).
        var path = e.composedPath();
        if (path.indexOf(panel) < 0 && (!badge || path.indexOf(badge) < 0)) {
            panel.classList.remove('is-open');
        }
    });

    // ── Effect Stack visibility ───────────────────────────────────────────────
    // The centered popup is shown ONLY when the player must actively PICK a trigger from it — i.e.
    // there's an active selection whose allowed zones include EffectStack (a "choose trigger to
    // resolve" MZCHOOSE, which only happens when you control 2+ simultaneous triggers and must order
    // them). In every other case it stays HIDDEN: a lone trigger auto-resolves now, board-target
    // pings cover the board, and while the OPPONENT resolves their trigger you have nothing to click.
    // Previously it showed whenever the stack had entries, so it flashed the trigger cards on/off as
    // they auto-resolved. Updates are coalesced through a short settle so a transient
    // populate→clear (or a full re-render's empty→refill) never flickers.
    var ES_SETTLE_MS = 130;
    var _esTimer = null;
    function _esShouldShow(el) {
        if (!el || el.querySelector('[id$="-0"]') === null) return false; // no entries → nothing to show
        // Show while the "Resolve whose abilities first?" prompt is open, so the two trigger cards are
        // visible context for the Yours/Theirs choice (the prompt is dropped below the stack, see the
        // ShowYesNoDecisionPopup wrapper). Self-clears when that modal is removed.
        if (document.querySelector('#yesno-decision-modal[data-swu-order]')) return true;
        // Otherwise only when the player must PICK a trigger from it (an EffectStack MZCHOOSE).
        var sm = window.SelectionMode;
        return !!(sm && sm.active && Array.isArray(sm.allowedZones) && sm.allowedZones.length
            && sm.allowedZones.some(function(z){ return z && z.zone === 'EffectStack'; }));
    }
    // Restore a slot we lifted to <body> for the order choice back onto the board.
    function _esRestoreParent(el) {
        if (!el || !el._swuOrigParent) return;
        el.classList.remove('swu-es-order-front');
        if (el._swuOrigNext && el._swuOrigNext.parentNode === el._swuOrigParent) el._swuOrigParent.insertBefore(el, el._swuOrigNext);
        else el._swuOrigParent.appendChild(el);
        el._swuOrigParent = null; el._swuOrigNext = null;
    }
    window.UpdateEffectStackVisibility = function() {
        if (_esTimer) return; // a settle is already scheduled — it will read the final state
        _esTimer = setTimeout(function() {
            _esTimer = null;
            var el = document.getElementById('EffectStackSlot'); if (!el) return;
            // Defensive: if the slot is still lifted but the order prompt is gone (e.g. an undo removed
            // it without going through the button handler), put it back before applying visibility.
            if (el._swuOrigParent && !document.querySelector('#yesno-decision-modal[data-swu-order]')) _esRestoreParent(el);
            el.style.display = _esShouldShow(el) ? '' : 'none';
        }, ES_SETTLE_MS);
    };

    // ── Auto-hide Effect Stack when empty ─────────────────────────────────────
    function watchSlot(id) {
        var el = document.getElementById(id); if (!el) return;
        el.style.display = 'none';
        new MutationObserver(function() {
            window.UpdateEffectStackVisibility();
        }).observe(el, {childList:true, subtree:true});
    }

    // ── Effect Stack drag ─────────────────────────────────────────────────────
    function setupEffectStackDrag() {
        var slot = document.getElementById('EffectStackSlot'); if (!slot) return;
        var KEY = 'swu-effect-stack-pos-v2';
        var drag = null;
        slot.setAttribute('data-draggable', 'true');

        function sidebarW() {
            return parseFloat(getComputedStyle(document.documentElement)
                .getPropertyValue('--swu-sidebar-w')) || 280;
        }
        function clamp(v,lo,hi){ return Math.min(hi,Math.max(lo,v)); }
        function applyPos(left,top) {
            var r = slot.getBoundingClientRect();
            var l = clamp(left, 8, window.innerWidth - sidebarW() - r.width - 8);
            var t = clamp(top, 8, window.innerHeight - r.height - 8);
            slot.classList.add('is-custom-position');
            slot.style.left=l+'px'; slot.style.top=t+'px';
            slot.style.right='auto'; slot.style.bottom='auto';
        }
        function savePos(){ var l=parseFloat(slot.style.left),t=parseFloat(slot.style.top);
            if(isFinite(l)&&isFinite(t)) try{localStorage.setItem(KEY,JSON.stringify({left:l,top:t}));}catch(e){} }
        function loadPos(){ try{var d=JSON.parse(localStorage.getItem(KEY)||'null');
            if(d&&isFinite(d.left)&&isFinite(d.top)) applyPos(d.left,d.top);}catch(e){} }

        slot.addEventListener('mousedown', function(ev) {
            if (ev.button!==0) return;
            var r=slot.getBoundingClientRect();
            if(ev.clientY-r.top>28) return;
            drag={sx:ev.clientX,sy:ev.clientY,sl:r.left,st:r.top};
            slot.setAttribute('data-dragging','true'); slot.classList.add('is-custom-position');
            ev.preventDefault();
        });
        window.addEventListener('mousemove',function(ev){if(!drag)return; applyPos(drag.sl+(ev.clientX-drag.sx),drag.st+(ev.clientY-drag.sy));});
        window.addEventListener('mouseup',function(){if(!drag)return; drag=null; slot.removeAttribute('data-dragging'); savePos();});
        window.addEventListener('resize',function(){ if(slot.classList.contains('is-custom-position')){
            var l=parseFloat(slot.style.left),t=parseFloat(slot.style.top);
            if(isFinite(l)&&isFinite(t)) applyPos(l,t); }});
        loadPos();
    }

    // ── Mount the chat COMPOSER in the sidebar ────────────────────────────────
    // Only the input row is wanted here now: the messages themselves go into the game log via
    // TCGChatMessageSink below, so #chatExpanded/#chatLog are hidden by CSS in merged mode.
    function mountChat() {
        var chatWidget = document.getElementById('chatWidget');
        var mount      = document.getElementById('swuChatMount');
        if (!chatWidget || !mount) return;
        mount.appendChild(chatWidget);
    }

    // ── Chat merged INTO the game log ─────────────────────────────────────────
    // ONE stream, no Log/Chat tabs. Players were not discovering that the panel could be switched,
    // so chat arrived in a tab nobody had open. Core's _AppendChatMessage builds the element and
    // hands it here; we drop it into #swuLogPanel.
    //
    // ⚠ MERGED BY TIME, NOT BY ARRIVAL (owner, 2026-09-26: "i send a chat, then refreshed and it
    // moved to the top"). Both streams carry wall-clock microtime now — a log entry as
    // '@<microtime>' in field 2 (AddGameLogEntry) and a chat row as `ts` (SubmitChat) — so the two
    // can finally be ordered against each other. An UNSTAMPED row is history from before that
    // change: it goes above everything stamped rather than on the end, which is what used to throw
    // a fresh message to the top of an old game's log.
    // ⚠ Returns FALSE in floating-chat mode — the <800px desktop breakpoint hides #swuSidebar (and
    //   with it the log panel) and restores the "💬 Chat" launcher, so #chatLog + its toast are the
    //   only visible surface there. Core then falls back to them. Detected via a VISIBLE
    //   #chatToggleBtn rather than a width test: the mobile layout kills that button outright, so
    //   mobile always takes the merged path even while its drawer is closed.
    // Place a row among rows that carry data-ts. Scans from the END because rows normally arrive
    // in order. An unstamped row is older than anything we can place, so it goes above the stamped
    // ones (and after any unstamped rows already there, keeping their order).
    function swuLogInsertByTs(panel, node, ts, isHistory) {
        // ⚠ WHAT AN UNSTAMPED ROW MEANS DEPENDS ON WHICH KIND IT IS.
        // A LOG entry with no stamp is HISTORY -- a game played before 2026-09-26 -- and belongs
        // above anything we can place. A CHAT row with no stamp just ARRIVED, and belongs at the
        // bottom. One rule for both sent every unstamped message to the top of the panel.
        if (isNaN(ts)) {
            if (!isHistory) { panel.appendChild(node); return; }
            var firstStamped = null;
            for (var j = 0; j < panel.children.length; j++) {
                if (!isNaN(parseFloat(panel.children[j].getAttribute('data-ts')))) { firstStamped = panel.children[j]; break; }
            }
            panel.insertBefore(node, firstStamped);   // null => append, right when nothing is stamped
            return;
        }
        for (var i = panel.children.length - 1; i >= 0; i--) {
            var t = parseFloat(panel.children[i].getAttribute('data-ts'));
            if (!isNaN(t) && t <= ts) { panel.insertBefore(node, panel.children[i].nextSibling); return; }
        }
        var first = panel.firstChild;
        while (first && first.nodeType === 1 && isNaN(parseFloat(first.getAttribute('data-ts')))) first = first.nextSibling;
        panel.insertBefore(node, first);
    }

    window.TCGChatMessageSink = function(el, msg) {
        var toggle = document.getElementById('chatToggleBtn');
        if (toggle && toggle.getClientRects().length > 0) return false;
        var panel = document.getElementById('swuLogPanel');
        if (!panel) return false;
        el.style.cssText = '';                       // drop Core's inline sizing; SWUSim styles it
        if (msg && String(msg.playerID) === '0' && el.children.length === 2) {
            // A seat-0 row is a SYSTEM notice ("alice left the game." — AnnounceLeave.php; the Sideboard
            // countdown), not somebody talking: a plain grey log line, without the "Game:" label that the
            // floating chat and the Sideboard panel still show.
            el.removeChild(el.firstElementChild);
            el.classList.add('swu-log-entry', 'swu-log-NOTICE');
        } else {
            el.classList.add('swu-log-entry', 'swu-log-CHAT');
        }
        var nearBottom = (panel.scrollHeight - panel.scrollTop - panel.clientHeight) < 60;
        swuLogInsertByTs(panel, el, parseFloat(el.getAttribute('data-ts')), false);   // chat: never history
        if (nearBottom) panel.scrollTop = panel.scrollHeight;
        return true;
    };

    // ── Card link hover ───────────────────────────────────────────────────────
    window.swuLogCardHover = function(event, cardId) {
        ShowDetail(event, '/TCGEngine/AppCore/SWU/Images/concat/' + (typeof resolveCardImageID === 'function' ? resolveCardImageID(cardId) : cardId) + '.webp');
    };

    // ── Log renderer ──────────────────────────────────────────────────────────
    var _swuLogRenderedCount = 0;

    function swuParseLogText(text) {
        return text.replace(/\[\[([^\]|]+)\|([^\]]+)\]\]/g, function(_, cardId, name) {
            return '<span class="swu-card-link"' +
                ' onmousemove="swuLogCardHover(event,\'' + cardId.replace(/'/g, '') + '\')"' +
                ' onmouseout="HideCardDetail()">' +
                name.replace(/</g, '&lt;') + '</span>';
        });
    }

    window.swuRenderGameLog = function() {
        var panel = document.getElementById('swuLogPanel');
        if (!panel) return;
        var raw = window.GameLogData || '';
        if (!raw || raw === '-') return;
        var entries = raw.split('<NL>');
        // Log shrank (undo, or the match advanced to a new game) — rebuild it.
        //
        // ⚠ REMOVE ONLY THE ROWS THIS RENDERER MADE. `panel.innerHTML = ''` also destroyed every
        // CHAT row: chat lives in this panel but comes from the chat poll, which only ever sends
        // messages NEWER than lastId -- so once wiped, the conversation never came back. At the
        // end of a game the match advances to a fresh, shorter log, this branch fired, and the
        // whole panel emptied: "if i refresh while the You Won screen pops up, then all the chats
        // and gamelogs disappear completely" (owner, 2026-09-26).
        if (entries.length < _swuLogRenderedCount) {
            var stale = panel.querySelectorAll('.swu-log-entry:not(.swu-log-CHAT)');
            for (var d = 0; d < stale.length; d++) stale[d].remove();
            _swuLogRenderedCount = 0;
        }
        if (entries.length <= _swuLogRenderedCount) return;

        var wasNearBottom = (panel.scrollHeight - panel.scrollTop - panel.clientHeight) < 60;
        var frag = document.createDocumentFragment();

        for (var i = _swuLogRenderedCount; i < entries.length; i++) {
            var entry = entries[i].trim();
            if (!entry) continue;
            var parts = entry.split('|');
            if (parts.length < 3) continue;
            var type = parts[0];
            // ⚠ Field 2 is the '@<microtime>' stamp on entries written since 2026-09-26; on any
            // gamestate saved before that it is the TEXT. Both shapes have to render.
            var stamped = parts[2].charAt(0) === '@' && !isNaN(parseFloat(parts[2].slice(1)));
            var text = parts.slice(stamped ? 3 : 2).join('|');
            var div  = document.createElement('div');
            div.className = 'swu-log-entry swu-log-' + type;
            if (stamped) div.setAttribute('data-ts', parts[2].slice(1));
            div.innerHTML = swuParseLogText(swuNameSeatsInLog(text.replace(/</g, '&lt;')));
            // ⚠ PLACED, not appended. On a refresh the chat poll normally resolves before this
            // runs, so appending a fragment dropped the whole game log BELOW the chat -- which is
            // exactly "i send a chat, then refreshed and it moved to the top", measured on a live
            // game. Log entries are history: unstamped ones sort above anything stamped.
            swuLogInsertByTs(panel, div, stamped ? parseFloat(parts[2].slice(1)) : NaN, true);
        }
        _swuLogRenderedCount = entries.length;

        if (wasNearBottom) panel.scrollTop = panel.scrollHeight;
    };

    // ── Turn indicator settings ───────────────────────────────────────────────
    window.TurnIndicatorSettings = {
        showWaitingMessage: true,
        messageAnchorId: 'myHandSlot',
        waitingMessageBuilder: function(ctx) {
            // 3-4 seats: name who the game is waiting on — every seat that owes a decision, else the
            // turn player. "The other player" means nothing at a four-seat table, and the turn player
            // used to get no message at all while a far seat finished its mulligan (bug report P-16).
            if (String(window.SeatOrderData || '').trim().length > 2) {
                var waiting = (ctx && ctx.waitingSeats && ctx.waitingSeats.length)
                    ? ctx.waitingSeats : [parseInt(window.TurnPlayerData, 10)];
                var names = waiting.filter(function(s) { return s >= 1; }).map(swuSeatName);
                if (names.length) return 'Waiting for ' + names.join(', ');
            }
            return (ctx && typeof ctx.defaultBuilder==='function') ? ctx.defaultBuilder() : null;
        }
    };

    // Auto-open the resource panel while a decision is asking the player to pick one
    // of their own resources (e.g. Han Solo's "defeat a resource you control" trigger).
    // Resources live behind a collapsed badge, so a board-level MZCHOOSE would otherwise
    // have nothing visible to click. We only auto-close a panel we ourselves opened, so a
    // panel the player opened manually is left alone.
    // While such a decision is open the panel also NARROWS to the resources actually being offered
    // (see swuOfferedResourceIndices): a player asked to defeat one Credit should not have to find it
    // among twenty near-identical resource cards. The pool the server sent IS the filter, so this can
    // never hide a legal choice or show an illegal one — there is no second list to drift out of sync.
    // A whole-zone offer ("myResources", no index) means every resource is legal, so nothing is hidden.
    //
    // Returns a {index: true} map of the offered resources, or null when the panel must show them all.
    function swuOfferedResourceIndices() {
        var sel = window.SelectionMode;
        if (!sel || !sel.active || !Array.isArray(sel.allowedZones)) return null;
        var specs = sel.allowedZones.filter(function(z) { return z && z.zone === 'myResources'; });
        if (specs.length === 0) return null;
        var offered = {};
        for (var i = 0; i < specs.length; i++) {
            var idx = specs[i].specificIndex;
            if (typeof idx !== 'number' || isNaN(idx)) return null;   // whole-zone offer → show everything
            offered[idx] = true;
        }
        return offered;
    }

    // Hide the resource cards outside the offer. The engine re-renders the zone on every update and
    // that wipes these classes, so this re-runs from pollGlobals and from an observer on the slot.
    var _swuResFilterBusy = false;
    function swuApplyResourcePanelFilter(panel) {
        if (_swuResFilterBusy) return;
        _swuResFilterBusy = true;
        try {
            var offered = swuOfferedResourceIndices();
            var cards = panel.querySelectorAll('[data-mzid]');
            var hidden = 0;
            for (var i = 0; i < cards.length; i++) {
                var m = /^myResources-(\d+)$/.exec(cards[i].getAttribute('data-mzid') || '');
                if (!m) continue;                                   // subcards etc. are not resource cards
                var hide = !!offered && !offered[parseInt(m[1], 10)];
                cards[i].classList.toggle('swu-res-not-offered', hide);
                if (hide) hidden++;
            }
            // Relabels the panel header, so a narrowed box reads as deliberate rather than as
            // resources having gone missing.
            panel.classList.toggle('is-filtered', hidden > 0);
        } finally {
            _swuResFilterBusy = false;
        }
    }

    function refreshResourceSelectionPanel() {
        var panel = document.getElementById('myResourcesSlot'); if (!panel) return;
        var sel = window.SelectionMode;
        var selectingResource = !!(sel && sel.active && Array.isArray(sel.allowedZones) &&
            sel.allowedZones.some(function(z) { return z && z.zone === 'myResources'; }));
        if (selectingResource) {
            if (!panel.classList.contains('is-open')) {
                panel.classList.add('is-open');
                window.__swuAutoOpenedResPanel = true;
            }
        } else if (window.__swuAutoOpenedResPanel) {
            panel.classList.remove('is-open');
            window.__swuAutoOpenedResPanel = false;
        }
        swuApplyResourcePanelFilter(panel);
    }

    // Re-apply after the engine repaints the zone (a repaint can land between polls, and it drops
    // every class we set). Toggling a class to the value it already has mutates nothing, so this
    // cannot feed itself; the busy flag is belt-and-braces.
    function watchResourcePanelFilter() {
        var panel = document.getElementById('myResourcesSlot'); if (!panel) return;
        new MutationObserver(function() { swuApplyResourcePanelFilter(panel); })
            .observe(panel, { childList: true, subtree: true });
    }

    // The Force token is rendered inside the base card by the core Card() renderer
    // (driven by the base's HasForce virtual), the same way the Epic-Action-Used
    // token is — no separate wrapper element or polling needed here.

    // ── Poll global data ──────────────────────────────────────────────────────
    // Mirror the engine's board card size (window.cardSize px) into a CSS var so the
    // leader/base center column can size itself to ~2x a unit card. Leader/base art
    // fills the column width (see GameLayoutShared object-fit block), so without this
    // their size would be divorced from the unit cards and look out of proportion.
    function syncCardSizeVar() {
        var cs = parseFloat(window.cardSize);
        if (!cs || isNaN(cs)) return;
        document.documentElement.style.setProperty('--swu-cardsize', cs + 'px');
        // Unitless twin. CSS can't divide two lengths to get a ratio, and the counter/badge
        // overlays are sized in px by the engine (Core/CounterRendering.js writes inline
        // width/height from the schema's Size=), so scaling them needs a plain number.
        // 80 is the reference card size those schema sizes were chosen against.
        document.documentElement.style.setProperty('--swu-cardsize-n', String(cs));
        syncPassReserveVar();
        syncArenaZoomVar(cs);
    }

    // ── ARENA UNIT ZOOM (2P desktop, owner 2026-12-18: "if it's capped at 4, i still want them to take up the space — bigger on bigger screens") ──
    // GameLayout.php caps each arena's unit flow at 4 per row (max-width = 4 * (cs + 6) + 31). The global card size is HEIGHT-budgeted (hand band, leader/base
    // stack), so on a big window 4 such cards are narrower than the arena column and the rest of the column sat empty. Scale ONLY the units up instead:
    // GameLayout.php gives the four arenas `zoom: var(--swu-arena-zoom, 1)`. `zoom` (not transform) so layout, wrapping and hit-testing follow the scaled box, and
    // the cap above is in the arena's own (zoomed) units, so 4 still fit exactly and the 5th wraps. Hands, leaders, bases and piles keep the budgeted size.
    //   k = (slot content width - 8px scrollbar gutter) / (4 (cs + 6) + 31)       measured live off #mySpaceArenaSlot, so it follows every CSS width rule in force
    //   k >= 1 (never shrinks: where the column is the binding constraint - 900x600 - k is 1 and nothing changes)
    //   k <= the VERTICAL bound: SWU_ARENA_MIN_ROWS full rows of units (slot (cs + 6) tall + ~0.3 cs of upgrade strip, 10px apart) must fit the slot's content height.
    //   Rows beyond that scroll in the slot, as they always have. 1 = bigger units, the 2nd row scrolls; 2 = the 2nd row always fits (k hovers at 1 on most windows).
    var SWU_ARENA_MIN_ROWS = 1;
    var SWU_ARENA_MAX_UNIT_W = 248;   // max unit card width in CSS px (owner 2026-12-19); tune here
    function syncArenaZoomVar(cs) {
        var root = document.documentElement;
        var slot = document.getElementById('mySpaceArenaSlot');
        // Desktop 2P board only: the phone / table layouts have no .swu-arena-col, and an Always Two embed keeps its own sizing.
        if (!slot || !slot.classList.contains('swu-arena-col') || document.getElementById('swuMobileRoot') || /[?&]swuEmbed=/.test(location.search)) {
            root.style.removeProperty('--swu-arena-zoom'); root.style.removeProperty('--swu-arena-n'); return;
        }
        var st = getComputedStyle(slot);
        var w = slot.clientWidth - parseFloat(st.paddingLeft) - parseFloat(st.paddingRight) - 8;
        var h = slot.clientHeight - parseFloat(st.paddingTop) - parseFloat(st.paddingBottom);
        if (!(w > 0) || !(h > 0)) return;                       // not laid out yet; the CSS fallback (1) stands
        var k = w / (4 * (cs + 6) + 31);
        var rowH = (cs + 6) + 0.3 * cs;                          // unit slot + the upgrade strip that hangs below it
        var kMaxV = (h - (SWU_ARENA_MIN_ROWS - 1) * 10) / (SWU_ARENA_MIN_ROWS * rowH);
        k = Math.max(1, Math.min(k, kMaxV));
        // MAX UNIT WIDTH (owner 2026-12-19: "256 may be good", then "try 248"): on a very big window 4 per row makes the units huge (388px at 3840x2160, 20% above the hand cards). Cap the unit
        // card at SWU_ARENA_MAX_UNIT_W: past it the zoom stops growing and MORE units fit per row instead. n = as many units as fit once the unit is exactly the cap (never fewer than 4; any leftover is blank arena)
        //   unit width = cs * k,  k(n) = w / (n (cs + 16) - 9)   (the same slot arithmetic as the 4-per-row cap: n (cs + 6) + (n - 1) 10 + 1),   n >= 4.
        // The CSS cap (max-width in GameLayout.php) reads --swu-arena-n, so n units fit per row and the (n+1)th wraps. Below the cap (everything up to ~2560 wide) n stays 4: unchanged.
        var n = 4;
        if (cs * k > SWU_ARENA_MAX_UNIT_W) {
            k = Math.min(SWU_ARENA_MAX_UNIT_W / cs, kMaxV);                      // the unit is EXACTLY the max (owner: aim for 4 per row, then the max)
            n = Math.max(4, Math.floor((w / k + 9) / (cs + 16)));                // as many as then fit; the leftover (< one unit) is blank arena
        }
        k = Math.floor(k * 1000) / 1000;
        if (root.style.getPropertyValue('--swu-arena-zoom') !== String(k)) root.style.setProperty('--swu-arena-zoom', String(k));
        if (root.style.getPropertyValue('--swu-arena-n') !== String(n)) root.style.setProperty('--swu-arena-n', String(n));
        window.SWU_ARENA_ZOOM = k;
    }

    // Publish how much vertical room the initiative/pass cluster needs, so the centre lane can
    // keep clear of it (GameLayout's min-height:681px cap on --swu-center-w). Measured rather
    // than hardcoded: the button font is a vw clamp, so the cluster is taller on wide screens,
    // and any constant here would rot the next time the buttons are restyled.
    //
    // The reserve is the WORST case — two rows — even while Take/Keep Initiative is `hidden`.
    // Reserving only what is currently on screen would re-widen the lane whenever the button
    // is not offered, so every claim/pass would visibly re-flow the board.
    function syncPassReserveVar() {
        var btn = document.getElementById('swuPassBtn');
        if (!btn) return;
        var rowH = btn.getBoundingClientRect().height;
        if (rowH <= 0) return;                       // not laid out yet; the CSS fallback stands
        // Take/Keep sits above Pass with the same class, so two rows plus the 4px gap between them,
        // plus the clearance above the hand. Twin Suns can stack more rows (the counter buttons) — see
        // SWU_PASS_ROWS; reserving only two put the counters on the leader at every size (2026-10-29).
        var rows = Math.max(2, parseInt(window.SWU_PASS_ROWS, 10) || 2);
        var reserve = rowH * rows + 4 * (rows - 1) + 10;
        document.documentElement.style.setProperty('--swu-pass-reserve-h', Math.round(reserve) + 'px');
        syncLaneCapVars();
    }

    // Publish the measured shape of MY stacked centre lane, so GameLayout's min-height:681px cap can size
    // the lane to clear the pass cluster. The lane's height is (nearly) affine in its width:
    //     stack height = fixed + k * lane width
    // where k is the base + leader art's height per pixel of lane (the art fills the lane) and fixed is
    // everything else — the base health bar, padding, gaps, wrapper borders and any FORTIFIED/ARRESTED tabs.
    // The cap used to GUESS both (k from "cardH ~ 0.68 * lane", 26px of overhead) and the guess went stale
    // once the health bar moved to the midline side: KEEP INITIATIVE covered the bottom ~20px of the
    // leader at every desktop size (bug report 2026-10-29, 1536x738 @ DPR 1.25; still 18px at 1920x1080).
    // Measured only in the STACKED lane and only once both cards have rendered; hysteresis keeps a value
    // that the narrowing itself nudges from re-flowing the board on every poll.
    function syncLaneCapVars() {
        var col = document.querySelector('.swu-center-col-bot');
        var base = document.getElementById('myBaseSlot');
        var leader = document.getElementById('myLeaderSlot');
        if (!col || !base || !leader || !window.matchMedia('(min-height: 681px)').matches) return;
        if (getComputedStyle(col).flexDirection !== 'column') return;
        // This runs from pollGlobals, i.e. when game data ARRIVES — usually before the card art has loaded,
        // and then not again until the next update. So re-measure when a not-yet-loaded card image finishes
        // (a fresh board would otherwise keep the fallback until the opponent acts).
        var imgs = [base.querySelector('img'), leader.querySelector('img')];
        for (var i = 0; i < imgs.length; i++) {
            if (!imgs[i]) return;
            if (!imgs[i].complete || !imgs[i].naturalHeight) {
                if (!imgs[i].dataset.swuLaneWait) {
                    imgs[i].dataset.swuLaneWait = '1';
                    imgs[i].addEventListener('load', syncLaneCapVars, { once: true });
                }
                return;
            }
        }
        var laneW = parseFloat(getComputedStyle(col).width);
        var leaderWrap = leader.closest('.swu-leader-slot-wrap') || leader;
        var cardsH = base.getBoundingClientRect().height + leader.getBoundingClientRect().height;
        var stackH = leaderWrap.getBoundingClientRect().bottom - col.getBoundingClientRect().top;
        if (!(laneW > 0) || !(cardsH > 0) || !(stackH > cardsH)) return;
        var k = Math.round(cardsH / laneW * 100) / 100;
        var fixed = Math.round(stackH - cardsH);
        var root = document.documentElement.style;
        var oldK = parseFloat(root.getPropertyValue('--swu-lane-k')), oldFixed = parseFloat(root.getPropertyValue('--swu-lane-fixed-h'));
        if (isNaN(oldK) || Math.abs(oldK - k) > 0.02) root.setProperty('--swu-lane-k', String(k));
        if (isNaN(oldFixed) || Math.abs(oldFixed - fixed) > 2) root.setProperty('--swu-lane-fixed-h', fixed + 'px');
    }
    // A resize can cross into (or out of) the stacked lane, or change how tall the lane may be.
    window.addEventListener('resize', function () { requestAnimationFrame(syncLaneCapVars); });
    function pollGlobals() {
        swuHbSyncMotion();
        if (typeof window.swuApplyHealthBarVisibility === 'function') window.swuApplyHealthBarVisibility();
        if (typeof window.swuApplyBoardAnimationPref === 'function') window.swuApplyBoardAnimationPref();
        syncCardSizeVar();
        swuInitPairSwitcher();   // sets window.swuSpectating BEFORE the glows read it
        updatePhaseTrack(); updatePhaseLine(); updateInitiative(); updateRound(); updateHouseRulesChip(); refreshActionGlows();
        swuRenderBaseTabs('my'); swuRenderBaseTabs('their');
        swuRenderBaseHealth('my'); swuRenderBaseHealth('their');
        swuRenderBaseMaxHpPip('my'); swuRenderBaseMaxHpPip('their');
        swuRenderHomeStrips();
        refreshResourceSelectionPanel();
        swuUpdateUndoUI(MY_PLAYER_ID);
        syncLaneCapVars();   // again, AFTER the base tabs above are drawn — a new FORTIFIED/ARRESTED tab adds height
    }
    function watchGlobalData() {
        pollGlobals();
        // ⚠ The end-game toggle is NOT driven from pollGlobals: that runs on data change, not on a
        // timer, so an overlay that appears while the board is idle would never get its control. The
        // overlay is also torn down and rebuilt by the replay client, so a one-shot hook is not enough
        // either. A light poll covers both — swuEnsureEndGameToggle early-returns unless the overlay
        // is up and the button is missing, so the steady-state cost is one getElementById.
        setInterval(swuEnsureEndGameToggle, 700);
        window.addEventListener('resize', syncCardSizeVar);
        window.addEventListener('resize', function () { swuRenderBaseHealth('my'); swuRenderBaseHealth('their'); });
        // pollGlobals runs on DATA change, so crossing the 800px line (the desktop seat bands switch on/off there) would leave the
        // initiative token in the wrong home until the next initiative move: re-home it as the line is crossed.
        if (window.matchMedia) {
            var _bandMq = window.matchMedia('(min-width: 801px)');
            if (_bandMq.addEventListener) _bandMq.addEventListener('change', updateInitiative); else if (_bandMq.addListener) _bandMq.addListener(updateInitiative);
        }
        var g=document.getElementById('globalStuff'); if(!g) return;
        new MutationObserver(pollGlobals).observe(g,{childList:true,subtree:true});
    }

    // ── Leader popup ──────────────────────────────────────────────────────────

    function swuParseZoneCard(dataStr) {
        if (!dataStr || dataStr === '-') return null;
        var first = dataStr.split('<|>')[0];
        var spaceIdx = first.indexOf(' ');
        if (spaceIdx === -1) return {CardID: first};
        var cardID    = first.slice(0, spaceIdx);
        var rest      = first.slice(spaceIdx + 1);
        var spaceIdx2 = rest.indexOf(' ');
        if (spaceIdx2 === -1) return {CardID: cardID};
        var jsonStr = rest.slice(spaceIdx2 + 1).replace(/_/g, ' ');
        try { var obj = JSON.parse(jsonStr); return obj; } catch (e) { return {CardID: cardID}; }
    }

    // entries: the leader's front Action entries ({id, label, enabled, reason} — named Action abilities); a greyed one is
    // a disabled button with its reason. The deploy buttons are unchanged.
    function showLeaderMenu(cardID, entries, deployAvail, leaderIndex) {
        var idx = (leaderIndex === undefined || leaderIndex === null) ? 0 : leaderIndex;
        var existing = document.getElementById('swuLeaderMenu');
        if (existing) { existing.remove(); return; }
        var menu = document.createElement('div');
        menu.id = 'swuLeaderMenu';
        menu.style.cssText = 'position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);z-index:9998;' +
            'background:var(--surface-raised,#0d1b2a);border:2px solid var(--border,#c8971e);border-radius:var(--radius,10px);padding:24px 32px;' +
            'text-align:center;box-shadow:0 0 30px var(--glow,rgba(200,151,30,0.35));min-width:220px;' +
            'backdrop-filter:blur(10px) saturate(110%);-webkit-backdrop-filter:blur(10px) saturate(110%);' +
            'font-family:var(--swu-font-ui,sans-serif);';
        var isPilot = (window.SWU_PILOT_LEADERS || []).indexOf(cardID) !== -1;
        var btnStyle = 'width:100%;padding:8px 16px;background:var(--btn-plain-fill,#1e3a5f);border:1px solid var(--border,#888);' +
            'border-radius:var(--radius,5px);color:var(--btn-text,#eee);cursor:pointer;font-size:13px;margin-bottom:2px;';
        var html = '<div style="font-size:15px;font-weight:bold;color:var(--accent-strong,#f0c040);margin-bottom:16px;">Leader Actions</div>';
        html += '<div id="swuLeaderMenuActions"></div>';   // the Action entries, built below (titles may hold quotes)
        if (deployAvail && !isPilot) {
            html += '<div style="margin-bottom:8px;"><button style="' + btnStyle + '" ' +
                'onclick="swuDoLeaderAction(\'DeployLeader:Unit\',' + idx + ')">Deploy Leader</button></div>';
        }
        if (deployAvail && isPilot) {
            html += '<div style="margin-bottom:8px;"><button style="' + btnStyle + '" ' +
                'onclick="swuDoLeaderAction(\'DeployLeader:Unit\',' + idx + ')">Deploy as Unit</button></div>';
            html += '<div style="margin-bottom:8px;"><button style="' + btnStyle + '" ' +
                'onclick="swuDoLeaderAction(\'DeployLeader:Pilot\',' + idx + ')">Deploy as Pilot</button></div>';
        }
        html += '<div><button style="width:100%;padding:6px 16px;background:transparent;border:1px solid var(--border,#555);' +
            'border-radius:var(--radius,5px);color:var(--text-muted,#aaa);cursor:pointer;font-size:12px;" ' +
            'onclick="document.getElementById(\'swuLeaderMenu\').remove()">Cancel</button></div>';
        menu.innerHTML = html;
        var holder = menu.querySelector('#swuLeaderMenuActions');
        (entries || []).forEach(function (en) {
            var wrap = document.createElement('div');
            wrap.style.marginBottom = '8px';
            var btn = document.createElement('button');
            btn.className = 'swu-uam-btn';
            btn.style.cssText = btnStyle;
            var lab = document.createElement('span'); lab.className = 'swu-uam-label'; lab.textContent = en.label; btn.appendChild(lab);
            if (!en.enabled) {
                btn.disabled = true;
                if (en.reason) { var why = document.createElement('span'); why.className = 'swu-uam-reason'; why.textContent = en.reason; btn.appendChild(why); btn.title = en.reason; }
            } else {
                btn.addEventListener('click', function () { window.swuDoLeaderAction('LeaderAbility:' + en.id, idx); });
            }
            wrap.appendChild(btn);
            holder.appendChild(wrap);
        });
        document.body.appendChild(menu);
        setTimeout(function () {
            document.addEventListener('click', function outsideClose(e) {
                var m = document.getElementById('swuLeaderMenu');
                if (!m || !m.contains(e.target)) {
                    if (m) m.remove();
                    document.removeEventListener('click', outsideClose);
                }
            });
        }, 0);
    }

    window.swuDoLeaderAction = function (action, leaderIndex) {
        var existing = document.getElementById('swuLeaderMenu');
        if (existing) existing.remove();
        var idx = (leaderIndex === undefined || leaderIndex === null) ? 0 : leaderIndex;
        SubmitInput('10001', '&cardID=' + encodeURIComponent('myLeader-' + idx + '!CustomInput!' + action));
    };

    function handleLeaderClick(e) {
        var d = window.myActionsData || {};
        var deployByIdx  = d.leaderDeployByIndex  || {0: d.leaderDeploy};
        // Which leader was clicked? Walk up to the nearest myLeader-{i} span; default to 0 (single leader).
        var idx = 0;
        var el = e.target;
        while (el && el !== e.currentTarget) {
            if (el.getAttribute && /^myLeader-\d+$/.test(el.getAttribute('data-mzid') || '')) {
                idx = parseInt(el.getAttribute('data-mzid').split('-')[1], 10); break;
            }
            el = el.parentNode;
        }
        var entries = (d.leaderActionEntriesByIndex || {})[idx] || [];
        var usable  = entries.filter(function (en) { return en.enabled; });
        var deploy  = !!deployByIdx[idx];
        if (!entries.length && !deploy) return;
        e.stopPropagation(); e.preventDefault();
        // Parse the i-th card from the split leader data.
        var raw = String(window.myLeaderData || '').trim();
        var parts = raw.length ? raw.split('<|>') : [];
        var obj = swuParseZoneCard(parts[idx] || parts[0] || '');
        var cardID = (obj && obj.CardID) ? obj.CardID : '';
        var isPilot = (window.SWU_PILOT_LEADERS || []).indexOf(cardID) !== -1;
        // One usable Action and nothing else (no deploy, nothing greyed) → it just runs; a lone non-pilot deploy likewise.
        if (!deploy && usable.length === 1 && entries.length === 1) {
            window.swuDoLeaderAction('LeaderAbility:' + usable[0].id, idx);
        } else if (!entries.length && deploy && !isPilot) {
            window.swuDoLeaderAction('DeployLeader:Unit', idx);
        } else {
            showLeaderMenu(cardID, entries, deploy, idx);
        }
    }

    function setupLeaderClick() {
        var slot = document.getElementById('myLeaderSlot'); if (!slot) return;
        slot.addEventListener('click', handleLeaderClick, true);
    }

    // ── Base popup ────────────────────────────────────────────────────────────

    window.swuDoBaseAction = function () {
        SubmitInput('10001', '&cardID=' + encodeURIComponent('myBase-0!CustomInput!EpicAction'));
    };

    // Named Action abilities: the base opens the shared Action menu — one button per base Action (its own / Epic and
    // each Fortify upgrade's), greyed ones included — and submits "EpicAction:<id>".
    function handleBaseClick(e) {
        var d = window.myActionsData || {};
        var entries = d.baseActionEntries || [];
        if (!entries.length) return;
        e.stopPropagation(); e.preventDefault();
        var anchor = e.currentTarget || document.getElementById('myBaseSlot');
        showActionEntryMenu(anchor, entries.map(function(en) {
            return { label: en.label, enabled: !!en.enabled, reason: en.reason || '', run: function() {
                SubmitInput('10001', '&cardID=' + encodeURIComponent('myBase-0!CustomInput!EpicAction:' + en.id));
            } };
        }));
    }

    function setupBaseClick() {
        var slot = document.getElementById('myBaseSlot'); if (!slot) return;
        slot.addEventListener('click', handleBaseClick, true);
    }

    // ── Discard play click ────────────────────────────────────────────────────
    function handleDiscardClick(e, owner) {
        var el = e.target;
        while (el && el !== e.currentTarget) {
            if (el.classList && el.classList.contains('discard-playable')) {
                var mzid = el.getAttribute && el.getAttribute('data-mzid');
                if (mzid) {
                    var parts = mzid.split('-');
                    var idx = parts[parts.length - 1];
                    // Twin Suns: the rendered mzID already names the pile ("p3Discard-4"), so the seat
                    // is read off the zone prefix rather than needing a new data attribute. 2-player
                    // renders "theirDiscard-4" and keeps the seatless token byte-identical.
                    var seatM = /^p(\d+)Discard$/.exec(parts[0] || '');
                    e.stopPropagation();
                    e.preventDefault();
                    if (owner === 'opp') {
                        var tok = seatM ? ('PlayFromOpponentDiscard-' + seatM[1] + '-' + idx)
                                        : ('PlayFromOpponentDiscard-' + idx);
                        SubmitInput('10001', '&cardID=' + encodeURIComponent(tok + '!CustomInput!'));
                    } else {
                        // Named Action abilities (spec §9): a card with SEVERAL ways to be played (Cobb Vanth's free play,
                        // Boga's 1 less) opens the shared Action menu, each with its price; one way plays at once.
                        var pd = ((window.myActionsData || {}).playableDiscards || []).filter(function (x) { return String(x.idx) === String(idx); })[0];
                        var ents = (pd && pd.entries) || [];
                        var play = function (id) {
                            SubmitInput('10001', '&cardID=' + encodeURIComponent('PlayFromDiscard-' + idx + '!CustomInput!' + (id ? 'Play:' + id : '')));
                        };
                        if (ents.length > 1) {
                            showActionEntryMenu(el, ents.map(function (en) {
                                return { label: en.label, enabled: !!en.enabled, reason: en.reason || '', note: en.note || '',
                                         run: function () { play(en.id); } };
                            }), true);
                        } else {
                            play(ents.length ? ents[0].id : '');
                        }
                    }
                    return;
                }
            }
            el = el.parentElement;
        }
    }

    // Clicking the PILE opens the full discard viewer (owner, 2026-10-02: players did not realise the
    // only way in was the small count bubble). Runs after handleDiscardClick, so a glowing playable TOP
    // card still plays in one click (that handler preventDefault()s when it acts). Stands aside for
    // anything that owns the click: an active target selection, a selectable card, or a CHOOSEZONE
    // binding on the pile — those listeners sit below this capture-phase one and would never fire.
    // Covers the count bubble too, and stopPropagation keeps the bubble's own toggle from shutting the
    // viewer this just opened. The card's default CardClick → FSM is a no-op for a discard card
    // (ActionMap has no discard case), so nothing is lost by not letting it through.
    function openDiscardPileFromSlot(e, zone) {
        if (e.defaultPrevented) return;
        if (window.SelectionMode && window.SelectionMode.active) return;
        var slot = e.currentTarget;
        var t = e.target;
        if (t && t.closest && (t.closest('.selectable-card') || t.closest('.choosezone-selectable'))) return;
        if (slot.classList.contains('choosezone-selectable') || slot.querySelector('.choosezone-selectable')
            || (slot.closest && slot.closest('.choosezone-selectable'))) return;
        if (!slot.querySelector('[data-mzid]')) return;              // empty pile: nothing to show
        if (typeof ShowZonePopup !== 'function') return;
        e.stopPropagation();
        e.preventDefault();
        ShowZonePopup(zone);
    }

    function setupDiscardClick() {
        var mySlot = document.getElementById('myDiscardSlot');
        if (mySlot) mySlot.addEventListener('click', function(e) {
            handleDiscardClick(e, 'mine');
            openDiscardPileFromSlot(e, 'myDiscard');
        }, true);
        var theirSlot = document.getElementById('theirDiscardSlot');
        if (theirSlot) theirSlot.addEventListener('click', function(e) {
            handleDiscardClick(e, 'opp');
            openDiscardPileFromSlot(e, 'theirDiscard');
        }, true);
        // The discard POPUP (count bubble / Twin Suns discard chip). A discard slot is
        // Mode=Single(Latest) and renders only its TOP card, so a playable card anywhere else in the
        // pile exists ONLY in the popup. With the click bound to the slots alone, that card fell
        // through to the generic CardClick → FSM and nothing happened — the permission silently worked
        // only while the card happened to be on top (game 1438045: Stolen AT-Hauler under a
        // Sheathipede). CAPTURE phase so this runs before the card's inline CardClick; the owner is
        // read off the card's own zone, so one listener serves every pile.
        var popups = document.getElementById('popupContainer');
        if (popups) {
            popups.addEventListener('click', function(e) {
                var card = e.target && e.target.closest ? e.target.closest('.discard-playable[data-mzid]') : null;
                if (!card) return;
                var mine = /^myDiscard-/.test(card.getAttribute('data-mzid') || '');
                handleDiscardClick(e, mine ? 'mine' : 'opp');
                if (typeof ClosePopup === 'function') ClosePopup();   // the pile is about to change
            }, true);
            // The popup is built asynchronously (fetch → innerHTML), after the last glow pass ran.
            if (typeof MutationObserver === 'function') {
                new MutationObserver(function() { refreshDiscardCardGlows(); })
                    .observe(popups, { childList: true });
            }
        }
    }

    // Clicking a unit that has an available Action (glowing .unit-action) is ambiguous:
    // a ready unit can either Attack OR use its Action (both exhaust it). Present a small
    // menu so the player picks. Skips when a selection/targeting is active so attacks/
    // targets are unaffected.
    function removeUnitActionMenu() {
        var ex = document.getElementById('swuUnitActionMenu');
        if (ex && ex.parentNode) ex.parentNode.removeChild(ex);
    }
    // abilityOnly: a unit I do NOT control whose Action any opponent may use (TS26_15 C-3P0, LAW_156, SHD_256) — it is not
    // mine to attack with, so the menu offers the Ability alone. `mzid` is then the SERVER's id from the offer list
    // ("their…" at 2 seats, "p{n}…" at 3-4), which is what CustomInput routes; never the rendered one.
    // Named Action abilities: "Attack" (when the unit can attack) + ONE BUTTON PER ACTION from
    // myActionsData.unitActionEntries[mzid] — {id, label, enabled, reason}. A greyed entry is a disabled button with its
    // reason; it does nothing. With exactly one usable button and nothing greyed, the click doesn't open a menu at all.
    function showUnitActionMenu(mzid, anchorEl, abilityOnly) {
        removeUnitActionMenu();
        var d = window.myActionsData || {};
        var entries = (d.unitActionEntries || {})[mzid] || [];
        var canAttack = !abilityOnly && (d.attackers || []).indexOf(mzid) !== -1;
        var attack = function() {
            // Delegate to the framework's normal unit-click attack flow. CardClick's
            // GetZoneClickActions switches on the BARE zone name (no my/their prefix),
            // while the mzid passed as cardId stays player-prefixed (e.g. myGroundArena-0).
            var zone = mzid.replace(/-\d+$/, '').replace('my', '').replace('their', '');
            if (typeof CardClick === 'function') {
                CardClick({ stopPropagation: function() {} }, zone, mzid);
            }
        };
        var use = function(id) {
            SubmitInput('10001', '&cardID=' + encodeURIComponent(mzid + '!CustomInput!Activate:' + id));
        };
        var items = [];
        if (canAttack) items.push({ label: 'Attack', enabled: true, reason: '', run: attack });
        entries.forEach(function(e) {
            items.push({ label: e.label, enabled: !!e.enabled, reason: e.reason || '', run: function() { use(e.id); } });
        });
        // A unit click NEVER runs an Action outright (allowDirect=false): before named Action abilities a unit with an
        // Action always opened its menu, and a lone usable Action can be costly to misclick — one tap on an opponent's
        // Mercenary Gunship would spend 4 and take control; on an exhausted Heroic Resolve host it would defeat the
        // upgrade for nothing.
        showActionEntryMenu(anchorEl, items, false);
    }
    // The shared Action menu (units, the base): items = [{label, enabled, reason, run}]. A disabled item is a dimmed
    // button with its reason and does nothing. With allowDirect (the base's long-standing one-click use), exactly one
    // usable item and nothing greyed just runs; a unit passes false and always gets the menu.
    function showActionEntryMenu(anchorEl, items, allowDirect) {
        removeUnitActionMenu();
        var usable = items.filter(function(it) { return it.enabled; });
        if (allowDirect !== false && usable.length === 1 && usable.length === items.length) { usable[0].run(); return; }
        if (items.length === 0) return;

        var menu = document.createElement('div');
        menu.id = 'swuUnitActionMenu';
        menu.className = 'swu-unit-action-menu';
        items.forEach(function(it) {
            var btn = document.createElement('button');
            btn.className = 'swu-uam-btn';
            var lab = document.createElement('span');
            lab.className = 'swu-uam-label';
            lab.textContent = it.label;
            btn.appendChild(lab);
            if (it.enabled && it.note) {   // e.g. a discard play's price ("Free", "1 resource")
                var note = document.createElement('span');
                note.className = 'swu-uam-reason';
                note.textContent = it.note;
                btn.appendChild(note);
            }
            if (!it.enabled) {
                btn.disabled = true;
                if (it.reason) {
                    var why = document.createElement('span');
                    why.className = 'swu-uam-reason';
                    why.textContent = it.reason;
                    btn.appendChild(why);
                    btn.title = it.reason;
                }
            }
            btn.addEventListener('click', function(ev) {
                ev.stopPropagation();
                if (!it.enabled) return;
                removeUnitActionMenu();
                it.run();
            });
            menu.appendChild(btn);
        });
        document.body.appendChild(menu);

        // Position centered above the unit; flip below if it would clip the top.
        var rect = anchorEl.getBoundingClientRect();
        var left = rect.left + rect.width / 2 - menu.offsetWidth / 2;
        var top  = rect.top - menu.offsetHeight - 6;
        if (top < 4) top = rect.bottom + 6;
        left = Math.max(4, Math.min(left, window.innerWidth - menu.offsetWidth - 4));
        menu.style.left = left + 'px';
        menu.style.top  = top + 'px';

        // Dismiss on the next outside click (capture phase so it fires before card onclicks).
        setTimeout(function() {
            document.addEventListener('click', function dismiss(ev) {
                var m = document.getElementById('swuUnitActionMenu');
                if (m && !m.contains(ev.target)) removeUnitActionMenu();
                document.removeEventListener('click', dismiss, true);
            }, true);
        }, 0);
    }
    function handleUnitActionClick(e) {
        if (window.SelectionMode && window.SelectionMode.active) return;
        var el = e.target;
        while (el && el !== e.currentTarget) {
            // .unit-has-actions: any unit with an Action, usable or greyed (refreshUnitActionGlows) — owner decision
            // 2026-11-02: such a unit always opens the menu, so its greyed Actions stay visible.
            if (el.classList && el.classList.contains('unit-has-actions')) {
                // An opponent's unit carries the server's offer id (refreshUnitActionGlows) — the rendered
                // "their…" of a Twin Suns matchup view is not the seat the server's "their" names.
                var actMz = el.getAttribute && el.getAttribute('data-swu-act-mz');
                var mzid = actMz || (el.getAttribute && el.getAttribute('data-mzid'));
                if (mzid) {
                    e.stopPropagation();
                    e.preventDefault();
                    showUnitActionMenu(mzid, el, !!actMz);
                    return;
                }
            }
            el = el.parentElement;
        }
    }
    window.swuRefreshUnitActionGlows = function () { refreshUnitActionGlows(); };
    window.swuShowUnitActionMenu = function (mz, el, abilityOnly) { showUnitActionMenu(mz, el, abilityOnly); };
    function setupUnitActionClick() {
        // The opponent's arenas too: an any-player Action (C-3P0, Hunter For Hire, Mercenary Gunship) sits on THEIR board.
        // Only a glowing .unit-action element is intercepted, so every other click on their units is untouched.
        ['myGroundArenaSlot', 'mySpaceArenaSlot', 'theirGroundArenaSlot', 'theirSpaceArenaSlot'].forEach(function(id) {
            var slot = document.getElementById(id);
            if (slot) slot.addEventListener('click', handleUnitActionClick, true);
        });
    }
    function refreshUnitActionGlows() {
        var d = window.myActionsData || {};
        document.querySelectorAll('.unit-action, .unit-has-actions').forEach(function(el) {
            el.classList.remove('unit-action'); el.classList.remove('unit-has-actions'); el.removeAttribute('data-swu-act-mz');
        });
        document.querySelectorAll('.can-attack').forEach(function(el) { el.classList.remove('can-attack'); });
        // Read-only: a board that isn't yours (4-player other-pair) shows no "you can act" glows — the
        // actions data is computed for YOU, not the seat on screen, so its mzIDs don't apply here.
        if (window.swuSpectating) return;
        // An opponent's any-player Action is offered as "their…" (2 seats) or "p{n}…" (3-4 seats). The board draws
        // the CURRENT view's opponent as "their…", so a p{n} id is mapped onto it (off-view → nothing on the board),
        // and the element keeps the server id for the submit. The Twin Suns Home tiles carry p{n} ids as data-mz.
        var mark = function(mz, cls) {
            var rendered = mz, theirs = /^their/.test(mz);
            var pm = /^p(\d+)(GroundArena|SpaceArena)-(\d+)$/.exec(mz);
            if (pm) {
                var frame = swuRenderedZoneForSeat(parseInt(pm[1], 10));
                rendered = frame === 'their' ? ('their' + pm[2] + '-' + pm[3]) : null;
                theirs = true;
            }
            var el = rendered ? document.querySelector('[data-mzid="' + rendered + '"]') : null;
            if (el) { el.classList.add(cls); if (theirs) el.setAttribute('data-swu-act-mz', mz); }
            if (pm) {
                var tile = document.querySelector('#swuHomeStrips .swu-mb-card[data-mz="' + mz + '"]');
                if (tile) { tile.classList.add(cls); tile.setAttribute('data-swu-act-mz', mz); }
                // The multiplayer table's right column draws the other two seats with their own seat ids — an any-player Action
                // there must be usable too ("usable from every surface it is drawn on", Discord fix 2026-10-22).
                var tcard = document.querySelector('#swuTableRight [data-mzid="' + mz + '"]');
                if (tcard) { tcard.classList.add(cls); tcard.setAttribute('data-swu-act-mz', mz); }
            }
        };
        // Every unit with an Action (usable or greyed) opens the menu on click; the cyan glow is only for a unit with
        // at least one USABLE Action (unitActions).
        Object.keys(d.unitActionEntries || {}).forEach(function(mz) { mark(mz, 'unit-has-actions'); });
        var abilityMz = {};
        (d.unitActions || []).forEach(function(mz) { abilityMz[mz] = true; mark(mz, 'unit-action'); });
        // "Can attack" green glow — skip units already showing the cyan ability glow (their click menu
        // already offers Attack), so a unit never carries both highlights.
        (d.attackers || []).forEach(function(mz) {
            if (abilityMz[mz]) return;
            var el = document.querySelector('[data-mzid="' + mz + '"]');
            if (el) el.classList.add('can-attack');
        });
    }

    // ── Resource Smuggle click ─────────────────────────────────────────────────
    // Intercept resource card clicks to trigger Smuggle when conditions are met.
    // Uses capture phase so it fires before the framework FSM onclick on the card.
    function handleResourceClick(e) {
        var isMyTurn    = window.swuMyTurn();
        var isMainPhase = (String(window.CurrentPhaseData || '').trim() === 'MAIN');
        if (!isMyTurn || !isMainPhase) return;
        // Don't intercept when selection mode is active (MZCHOOSE picking a resource target).
        if (window.SelectionMode && window.SelectionMode.active) return;
        // Walk up from the click target to find the card element with data-mzid.
        var el = e.target;
        var mzid = null;
        while (el && el !== e.currentTarget) {
            var m = el.getAttribute && el.getAttribute('data-mzid');
            if (m && /^myResources-\d+$/.test(m)) { mzid = m; break; }
            el = el.parentElement;
        }
        if (!mzid) return;
        e.stopPropagation();
        e.preventDefault();
        SubmitInput('10001', '&cardID=' + encodeURIComponent(mzid + '!CustomInput!Smuggle'));
    }

    function setupResourceClick() {
        var slot = document.getElementById('myResourcesSlot'); if (!slot) return;
        slot.addEventListener('click', handleResourceClick, true);
    }

    // ── Init ──────────────────────────────────────────────────────────────────
    function init() {
        watchSlot('EffectStackSlot');
        mountChat();
        watchGlobalData();
        setupEffectStackDrag();
        watchResZone('myResourcesSlot',    'swuMyResCount',    'myResourcesData');
        watchResZone('theirResourcesSlot', 'swuTheirResCount', 'theirResourcesData');
        watchDeckCount('myDeckSlot',    'myDeckData');
        watchDeckCount('theirDeckSlot', 'theirDeckData');
        watchResourcePanelFilter();
        // (Initiative token is a status badge now — taking it lives on the Take/Keep button
        //  in the player's own controls, wired via inline onclick → window.swuTakeInitiative.)
        var passBtn = document.getElementById('swuPassBtn');
        if (passBtn) passBtn.addEventListener('click', function () {
            var isMyTurn    = window.swuMyTurn();
            var isMainPhase = (String(window.CurrentPhaseData||'').trim() === 'MAIN');
            if (window.swuMustTakeCounter()) return;   // Twin Suns: must take a counter before passing
            if (isMyTurn && isMainPhase) window.swuPassAction();
        });
        setupLeaderClick();
        setupBaseClick();
        setupResourceClick();
        setupDiscardClick();
        setupUnitActionClick();
        // Space key = Pass (only fires when no input element is focused)
        document.addEventListener('keydown', function(e) {
            if (e.code !== 'Space' && e.keyCode !== 32) return;
            if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA')) return;
            e.preventDefault();
            // A visible decision prompt with its own Pass button (e.g. the Resource
            // step's "Resource up to N cards") takes priority — Space clicks it.
            // Match by label so we never click a Confirm/Select-All on a multi-select.
            var sel = document.getElementById('selection-message');
            if (sel && sel.style.display !== 'none') {
                var btns = sel.querySelectorAll('button');
                for (var i = 0; i < btns.length; i++) {
                    if ((btns[i].textContent || '').trim().toLowerCase() === 'pass') {
                        btns[i].click(); return;
                    }
                }
            }
            // Otherwise: the MAIN-phase action pass.
            var isMyTurn    = window.swuMyTurn();
            var isMainPhase = (String(window.CurrentPhaseData||'').trim() === 'MAIN');
            if (window.swuMustTakeCounter()) return;   // Twin Suns: must take a counter before passing
            if (isMyTurn && isMainPhase) window.swuPassAction();
        });
        // "I" key = Take/Keep the Initiative. Gated on the Take/Keep button being live
        // (not hidden) — updateInitiative() only shows it when the action is legal (canTake),
        // so this reuses that same gate. No-op on layouts/states where it isn't shown.
        document.addEventListener('keydown', function(e) {
            if (e.key !== 'i' && e.key !== 'I') return;
            if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT' || e.target.tagName === 'TEXTAREA')) return;
            var btn = document.getElementById('swuTakeInitBtn');
            if (!btn || btn.hidden || btn.classList.contains('is-taken')) return;
            e.preventDefault();
            window.swuTakeInitiative();
        });
        // "W" swaps which player's board is shown — a schema-editor convenience that
        // normally only works when the OUTER page has focus. Extend it into the game
        // iframe so it also fires while focus is inside the board. Gated to the
        // shared-control test sandbox: only when this view's authKey is "testschema"
        // (the editor loads BOTH player views with that key, and the server's auth
        // only accepts it there — so a real game can never trigger the swap).
        document.addEventListener('keydown', function(e) {
            if (e.key !== 'w' && e.key !== 'W') return;
            if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT' || e.target.tagName === 'TEXTAREA')) return;
            // Hotseat: W hands the device to the other seat (reload as the other playerID).
            if (window.SWUIsHotseat) { e.preventDefault(); window.swuSwitchPlayer(); return; }
            var authKey = '';
            try { authKey = new URLSearchParams(window.location.search).get('authKey') || ''; } catch (err) {}
            if (authKey !== 'testschema') return;
            e.preventDefault();
            try {
                var btn = (window.parent && window.parent !== window)
                    ? window.parent.document.getElementById('swap-player-btn') : null;
                if (btn && !btn.disabled) btn.click();
            } catch (err) { /* no editor parent / cross-origin — nothing to swap */ }
        });
    }

    // ── Game-over banner ──────────────────────────────────────────────────────
    function showGameOverBanner(msg) {
        var existing = document.getElementById('swuGameOverBanner');
        if (existing) return;
        var banner = document.createElement('div');
        banner.id = 'swuGameOverBanner';
        banner.style.cssText = [
            'position:fixed', 'top:50%', 'left:50%',
            'transform:translate(-50%,-50%)',
            'z-index:9999',
            'background:var(--surface-raised,#0d1b2a)',
            'border:2px solid var(--border,#f0c040)',
            'border-radius:var(--radius,10px)',
            'padding:32px 48px',
            'text-align:center',
            'box-shadow:0 0 40px var(--glow,rgba(240,192,64,0.4))',
            'backdrop-filter:blur(10px) saturate(110%)',
            '-webkit-backdrop-filter:blur(10px) saturate(110%)',
            'min-width:320px'
        ].join(';');
        banner.innerHTML =
            '<div style="font-size:22px;font-weight:bold;color:var(--accent-strong,#f0c040);margin-bottom:8px;">Game Over</div>' +
            '<div style="font-size:14px;color:var(--text,#d4d4d4);margin-bottom:20px;">' + msg.replace(/</g,'&lt;') + '</div>' +
            '<button onclick="document.getElementById(\'swuGameOverBanner\').remove()" ' +
            'style="padding:6px 18px;background:var(--btn-plain-fill,#1e3a5f);border:1px solid var(--border,#888);border-radius:var(--radius,4px);' +
            'color:var(--btn-text,#eee);cursor:pointer;font-size:12px;">Dismiss ×</button>';
        document.body.appendChild(banner);
    }

    // ── Action-available glow ─────────────────────────────────────────────────

    // Applies/removes the .smuggle-available class on individual resource card elements.
    function refreshResourceCardGlows() {
        var slot = document.getElementById('myResourcesSlot'); if (!slot) return;
        slot.querySelectorAll('.smuggle-available').forEach(function(el) {
            el.classList.remove('smuggle-available');
        });
        var d = window.myActionsData || {};
        var indices = d.smugglableResources || [];
        for (var i = 0; i < indices.length; i++) {
            var cardEl = document.getElementById('myResources-' + indices[i]);
            if (cardEl) cardEl.classList.add('smuggle-available');
        }
    }

    // The Twin Suns ORDER STRIP (swuRenderOrderStrip) was removed here. It drew a fixed top-centre row
    // of seat chips whose only live signal was a green ring on the turn player — the same thing the
    // home strips now show in place, on the board the player is already looking at. Two indicators for
    // one fact, in two colour languages, is worse than one.
    // ⚠ It also rendered `myActionsData.roundState`'s third value, 'took-counter'
    // (_SWUSeatTookCounterThisRound), which nothing displays now. The server still computes and sends
    // it, so re-surfacing it is a client-only change if it turns out to be wanted.

    // ── Twin Suns pair-switcher ───────────────────────────────────────────────
    // Build the ordered list of views for THIS viewer from SeatOrder/LiveSeats. For 3+ players it's the
    // two-level model: a 'home' view (you vs everyone — one mini-board preview per opponent) followed by
    // one 'matchup' view per opponent (you vs that one seat). Returns [] at ≤2 seats (no switcher shown).
    // Egocentric by design: every view's viewSeat is YOU (no opp-vs-opp spectate view).
    // Team Suns: mirrors the server's SWUTeamOf() — seat parity, seats 1,3 = Red and 2,4 = Blue.
    // Outside a team game every seat is its own team, so swuIsTeammate() is always false and every
    // downstream branch degenerates to Twin Suns behaviour.
    // ⚠ Keep the parity rule HERE ONLY, as it is server-side. Do not inline `% 2` anywhere else.
    function swuTeamOf(seat) { return window.SWUIsTeamGame ? (seat % 2) : seat; }
    // Exported because swuUpdateUndoUI (a top-level function, outside this scope) needs the same rule to
    // decide who is asked to answer an undo request. Exporting keeps the "HERE ONLY" instruction above
    // intact — the alternative was inlining `% 2` a second time, which is exactly what it forbids.
    window.swuTeamOf = swuTeamOf;
    function swuIsTeammate(seat) {
        return !!window.SWUIsTeamGame && seat !== BOARD_SEAT && swuTeamOf(seat) === swuTeamOf(BOARD_SEAT);
    }

    function swuBuildViews() {
        var order = String(window.LiveSeatsData || window.SeatOrderData || '').trim();
        var seats = order.length ? order.split('').map(function (c) { return parseInt(c, 10); }) : [];
        var me = BOARD_SEAT;   // a spectator watching P3 gets exactly P3's views (see BOARD_SEAT)
        // ELIMINATED, BUT STILL WATCHING (owner, 2026-09-20). A player knocked out of a 3-seat game is
        // "effectively a spectator of the last 2 remaining": show them the survivors' board (P2 vs P3),
        // not the emptied board of their own dead seat, which is what falling through to `return []`
        // gave them. Giving viewSeat to a seat that is NOT them is exactly what swuApplySpectate() keys
        // on, so the read-only badge and the board click guard arm themselves with no extra wiring.
        //   • SeatOrder decides "were you ever a player here" and LiveSeats "are you still in it", so a
        //     genuine SPECTATOR (never seated, seat 0) is untouched and keeps its own path.
        //   • EXACTLY two survivors. At 3+ the existing branch below already builds a home view and a
        //     matchup per survivor, which an eliminated player can page through (owner: keep 4P as-is).
        //     At 1 the game is over and there is no matchup to show.
        //   • Hands need nothing here: the server gates them on "the viewer IS seat N"
        //     ($canSeePrivatePlayerN), so another seat's hand is never sent to this viewer whatever the
        //     client renders. Face-down backs still show, which is the hand SIZE everyone can see.
        var seatedEver = String(window.SeatOrderData || '').trim();
        // ⚠ AN ELIMINATED PLAYER GETS THE HOME PANELS TOO (owner ruling 2026-09-25): "even for those
        // defeated. keep them in the home panels page. with themselves greyed out."
        // This used to short-circuit to a single `P{a} vs P{b}` matchup of the two survivors, which is why
        // a knocked-out player saw "Read-only — viewing P1 vs P2" instead of the strip everyone likes.
        // They now fall through to the SAME home + matchup build as a live player; their own board is
        // greyed by body.swu-self-defeated and read-only is armed by swuViewerIsEliminated() rather than
        // by handing them someone else's viewSeat.
        // ⚠ DO NOT COLLAPSE A MULTI-SEAT GAME TO THE 2-PLAYER VIEW (owner ruling 2026-09-25). This was
        // `if (seats.length <= 2) return [];`, which "zoomed in" on the last two survivors: the Home view
        // and its preview tiles vanished and the board re-framed itself as a plain 1v1. Owner: "people
        // actually like the Home panels" — so a 4P game that loses TWO seats and a 3P game that loses ONE
        // both keep the multi-seat chrome, with the 4P -> 3P shift as the baseline. Eliminated seats drop
        // out of `opps` and stop being tiled, which is exactly what already happens at 4P -> 3P.
        //   • seats.length <= 1 — the game is over, there is no matchup left to build.
        //   • A GENUINE two-player game (SeatOrder of 2) still returns [] and renders as it always has;
        //     that is what `seatedEver.length <= 2` protects. Only a game that SEATED 3+ keeps the chrome.
        if (seats.length <= 1) return [];
        if (seats.length <= 2 && seatedEver.length <= 2) return [];
        // A DEFEATED SEAT KEEPS ITS PANEL (owner ruling 2026-09-25): "keep the players' home panels up but
        // with their units disappeared and then their leaders and base greyed out. people like this view
        // already." So the strip tiles every seat that was ever SEATED, not just the live ones, and each
        // dead seat also keeps a matchup view so Zoom In still opens its emptied board.
        // ⚠ `opps` stays LIVE-ONLY. It also supplies the home view's oppSeat, and a dead seat there would
        // make swuRenderedZoneForSeat resolve a corpse as 'their' — the shape of bug #4160. `tiles` is the
        // render list; `opps` remains the live-opponent list every other reader expects.
        // ⚠ Fall back to the live order when SeatOrderData is missing (games older than Twin Suns ship
        // neither field), or a 3+ seat game would suddenly tile nothing.
        var seatedSrc = seatedEver.length ? seatedEver : order;
        var seatedList = seatedSrc.split('').map(function (c) { return parseInt(c, 10); });

        // OPPONENT ORDER IS RELATIVE TO THE VIEWER (owner request 2026-09-26). Both lists used to be
        // plain ascending seat order with yourself filtered out, so P2 read "P1 P3 P4" — a sequence with
        // a hole in it that tells you nothing about the table. They now START AT THE SEAT TO YOUR RIGHT
        // and wrap:  P1 → P2 P3 P4 · P2 → P3 P4 P1 · P3 → P4 P1 P2 · P4 → P1 P2 P3.
        // Reading the strip left to right is then the same walk as "the player to your right" (the
        // adjacency TS26_80 Reveal Intentions and friends are worded in), and the last tile is the seat
        // that comes back round to you.
        // ⚠ ONE ranking drives BOTH lists on purpose. `tiles` orders the strip and the matchup carousel;
        // `opps[0]` is the home view's oppSeat, i.e. the one opponent whose zones resolve as `their…`.
        // Rotating the strip alone would leave P2 looking at a strip led by P3 while the board still
        // treated P1 as `their` — a pairing every consumer here assumes is the same seat.
        // ⚠ The anchor is the SEATED order, not the live one, so an ELIMINATED viewer (still watching,
        // and absent from `seats`) keeps a stable rotation instead of silently falling back to ascending.
        // A SPECTATOR's `me` is the seat they picked (BOARD_SEAT), so they get that seat's rotation. rank()
        // falls back to plain seat number only when `me` is in no seat order at all.
        var myIdx = seatedList.indexOf(me);
        var rank = function (s) {
            var i = seatedList.indexOf(s);
            if (i === -1 || myIdx === -1) return s;
            return (i - myIdx + seatedList.length) % seatedList.length;
        };
        var byRight = function (a, b) { return rank(a) - rank(b); };

        var opps  = seats.filter(function (s) { return s !== me; }).sort(byRight);
        var tiles = seatedList.filter(function (s) { return s !== me; }).sort(byRight);
        var isDead = function (s) { return seats.indexOf(s) === -1; };
        var views = [{ viewSeat: me, oppSeat: opps[0], mode: 'home', opps: opps, tiles: tiles, label: 'Home' }];
        tiles.forEach(function (o) {
            // Team Suns: your teammate is not an opponent, so "vs P3" is wrong for them. ONLY the label
            // changes — the view list, its order, viewSeat/oppSeat/mode and the home view's `opps` array
            // are all untouched, so the board and preview tiles render exactly as in Twin Suns.
            // ⚠ Do NOT filter the teammate out of `opps`. That would drop their preview tile from the
            // home view and their entry from the carousel, breaking Zoom In on your own teammate — the
            // opposite of USER RULING 2026-08-25 (the home view stays as it is; Zoom In is how you look
            // at your ally's board).
            views.push({ viewSeat: me, oppSeat: o, mode: 'matchup', defeated: isDead(o),
                         label: (swuIsTeammate(o) ? '' : 'vs ') + swuSeatName(o) });
        });
        return views;
    }

    // ── Twin Suns cross-view targeting: mzID ↔ seat / view mapping ──────────────
    // A target mzID is seat-tagged server-side as `p{n}<Zone>-{i}`; on the client only the two seats on
    // the CURRENT view render (as `my…`/`their…`). These map an mzID to its owning seat and to the frame
    // the current view would render it in.
    // ShowZonePopup hook (Core/jsInclude.js). The board repaints `my…`/`their…` from the CURRENT view's seats,
    // but a popup is fetched from the server by NAME, and the server resolves `their…` to the HOME view's
    // oppSeat (swuViews[0]) — so in "you vs P3" the discard slot drew P3's top card while tapping it opened
    // P2's pile (mobile report 2026-10-03, desktop identical). Rename to the seat-tagged zone the home tiles
    // already open (`p3Discard`) whenever the view's seat differs from the server's.
    // ⚠ PUBLIC ZONES ONLY — the allowlist below is deliberate; do not add a hidden zone to it.
    // Unchanged (byte-identical) for 2 seats and for the home view's own opponent, which keeps the
    // playable-from-popup discard flow on its `theirDiscard-N` ids.
    var SWU_POPUP_REMAP_PUBLIC = { Discard: 1, Purged: 1 };   // Purged is as public as the discard (SKY)
    window.SimRemapPopupZone = function (zoneName) {
        var v = window.swuView, home = (window.swuViews || [])[0];
        if (!v || !home) return zoneName;
        var m = /^(my|their)(.+)$/.exec(String(zoneName || ''));
        if (!m || !SWU_POPUP_REMAP_PUBLIC[m[2]]) return zoneName;
        var seat = (m[1] === 'their') ? v.oppSeat : v.viewSeat;
        var serverSeat = (m[1] === 'their') ? home.oppSeat : home.viewSeat;
        return (seat && seat !== serverSeat) ? ('p' + seat + m[2]) : zoneName;
    };

    // ── The target prompt must never sit on one of its own targets ─────────────────────────────────
    // Core places #selection-message ("Choose a unit… / PASS") bottom-centre, or wherever the player last
    // dragged it — blind to the board. On an iPad Pro 11" in landscape (Safari's ~1194x760) a go-wide board
    // wraps the ground arena to a second row and the prompt covered it: ASH_052 Chimaera could not take the
    // Mandalorian token it was offering (report 2026-11-06). After Core places it, slide it to the NEAREST
    // spot that covers no .selectable-card. Wrapped here rather than in Core so it is SWUSim-only and needs
    // no UILibraries cache bump; UILibraries loads in <head>, before this layout, and its own calls resolve
    // ShowSelectionMessage through the global binding, so they reach the wrapper.
    // ⚠ The saved drag position is NOT rewritten — this is a per-prompt displacement, and the next prompt
    //   starts again from where the player put it.
    // ⚠ If no spot is clear, the spot covering the LEAST target area wins; ties keep the nearest.
    function swuPromptOverlapArea(r, rects) {
        var a = 0;
        for (var i = 0; i < rects.length; i++) {
            var t = rects[i];
            var w = Math.min(r.right, t.right) - Math.max(r.left, t.left);
            var h = Math.min(r.bottom, t.bottom) - Math.max(r.top, t.top);
            if (w > 0 && h > 0) a += w * h;
        }
        return a;
    }
    function swuKeepPromptOffTargets() {
        var el = document.getElementById('selection-message');
        if (!el || el.style.display === 'none' || el.parentElement !== document.body) return;   // hidden, or embedded in a panel
        var targets = [];
        document.querySelectorAll('.selectable-card').forEach(function (c) {
            var r = c.getBoundingClientRect();
            if (r.width > 0 && r.height > 0) targets.push(r);
        });
        if (!targets.length) return;
        var cur = el.getBoundingClientRect();
        if (swuPromptOverlapArea(cur, targets) === 0) return;
        var vw = window.innerWidth, vh = window.innerHeight, w = cur.width, h = cur.height;
        var sidebar = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--swu-sidebar-w')) || 0;
        var maxLeft = Math.max(8, vw - sidebar - w - 8), maxTop = Math.max(8, vh - h - 8);
        // A full-width prompt (the phone layout pins left AND right) can only slide vertically.
        var lefts = el.style.right && el.style.right !== 'auto'
            ? [cur.left]
            : [cur.left, (vw - sidebar - w) / 2, 8, maxLeft];
        var best = null;
        for (var li = 0; li < lefts.length; li++) {
            var left = Math.min(maxLeft, Math.max(8, lefts[li]));
            for (var top = 8; top <= maxTop; top += 4) {
                var r = { left: left, top: top, right: left + w, bottom: top + h };
                var cost = swuPromptOverlapArea(r, targets);
                var dist = Math.abs(left - cur.left) + Math.abs(top - cur.top);
                if (!best || cost < best.cost || (cost === best.cost && dist < best.dist)) best = { left: left, top: top, cost: cost, dist: dist };
            }
        }
        if (!best || best.cost >= swuPromptOverlapArea(cur, targets)) return;
        el.style.transform = 'none';
        el.style.bottom = 'auto';
        el.style.left = Math.round(best.left) + 'px';
        el.style.top = Math.round(best.top) + 'px';
    }
    if (typeof window.ShowSelectionMessage === 'function') {
        var swuCoreShowSelectionMessage = window.ShowSelectionMessage;
        window.ShowSelectionMessage = function () {
            var result = swuCoreShowSelectionMessage.apply(this, arguments);
            swuKeepPromptOffTargets();
            // Legacy render paths rebuild the rows AFTER the prompt, and pulse/selectable classes land a tick later.
            setTimeout(swuKeepPromptOffTargets, 0);
            return result;
        };
        window.addEventListener('resize', function () { setTimeout(swuKeepPromptOffTargets, 0); });
    }
    // ── An OPTIONAL target decision must ALWAYS have its prompt (the Pass/decline button lives in it) ─────────────────────────
    // Twin Suns hold a target OFF-VIEW when its seat isn't on the board being viewed (swuTwNormalizeSelection: "badge only"). When EVERY
    // legal target is off-view, Core's CheckAndShowDecisionQueue finds no inline spec and no popup card and draws NO prompt at all —
    // the decision stays pending with its "you may" and no way to say no (Petranaki P-79, LOF_095 Lor San Tekka: the only unique
    // units were on other seats' boards). After Core's pass, if an optional decision is active with nothing drawn, show the bar so the
    // player can at least decline. SWUSim-only wrapper (UILibraries loads first; its own callers resolve through the global binding).
    if (typeof window.CheckAndShowDecisionQueue === 'function') {
        var swuCoreCheckAndShow = window.CheckAndShowDecisionQueue;
        window.CheckAndShowDecisionQueue = function (decisionQueue, phase) {
            var result = swuCoreCheckAndShow.apply(this, arguments);
            try {
                var sm = window.SelectionMode;
                if (phase !== 'prepare' && sm && sm.active && sm.mayPass && sm.decisionIndex != null
                    && !(sm.inlineSpecs && sm.inlineSpecs.length) && !(sm.popupCards && sm.popupCards.length)
                    && typeof window.ShowSelectionMessage === 'function') {
                    var dq = typeof decisionQueue === 'string' && typeof ParseDecisionQueue === 'function' ? ParseDecisionQueue(decisionQueue) : decisionQueue;
                    var entry = Array.isArray(dq) ? dq[sm.decisionIndex] : null;
                    var tip = entry && entry.Tooltip && entry.Tooltip !== '-' ? String(entry.Tooltip).replace(/_/g, ' ') : 'Choose a target on another board, or pass';
                    window.ShowSelectionMessage(tip, true, sm.decisionIndex);
                }
            } catch (e) { /* never let the safety net break a render */ }
            return result;
        };
    }

    function swuSeatOfMzid(mzid) {
        var s = String(mzid || '');
        var pm = s.match(/^p(\d+)/);
        if (pm) return parseInt(pm[1], 10);
        if (s.indexOf('my') === 0)    return (window.swuView && window.swuView.viewSeat) || MY_PLAYER_ID;
        if (s.indexOf('their') === 0) return (window.swuView && window.swuView.oppSeat) || 0;
        return 0;
    }
    function swuZoneSuffixOfMzid(mzid) {
        // strip a leading p{n}/my/their and a trailing -{index}
        return String(mzid || '').replace(/^(p\d+|my|their)/, '').replace(/-\d+$/, '');
    }
    function swuRenderedZoneForSeat(seat) {
        var v = window.swuView;
        // ⚠ NO VIEW ≠ NO MAPPING. This branch is now reached only by a GENUINE two-player game and by a
        // multi-seat game narrowed to its last single seat — since 2026-09-25 a Twin Suns game that has
        // narrowed to two LIVE seats KEEPS its views (see swuBuildViews: the owner wants the Home panels),
        // so it no longer falls through here. The branch is kept because the reasoning below still holds
        // for the cases that do reach it, and because it is the safety net if views ever go missing.
        // The SERVER does not narrow with the client: ZoneSearch's seat-tagged fan-out is
        // gated on SeatCountForGame(), which counts SEAT ORDER, so it keeps emitting `p3GroundArena-0`
        // for the rest of the game. Returning null here left those specs untranslated, and
        // IsSelectableCard compares spec.zone to the rendered zone as an EXACT string — so nothing on
        // the board lit up and nothing could be clicked. That is bug game #4160 ("after a player was
        // eliminated, i can't choose a target with my Cad Bane leader"), and it was never about Cad
        // Bane: EVERY targeting decision in a narrowed Twin Suns game was unanswerable.
        // With no view the frame is unambiguous by construction — at most two seats are live, so one is
        // me and the other is "their". A DEAD seat still maps to nothing, which is correct: it is not
        // rendered anywhere and must not be offered.
        if (!v) {
            if (seat === MY_PLAYER_ID) return 'my';
            var liveRaw = String(window.LiveSeatsData || window.SeatOrderData || '').trim();
            if (liveRaw && liveRaw.indexOf(String(seat)) === -1) return null;   // eliminated
            return 'their';
        }
        if (seat === v.viewSeat) return 'my';
        if (seat === v.oppSeat)  return 'their';
        return null; // off-view
    }
    function swuViewIndicesForSeat(seat) {
        var out = [], views = window.swuViews || [];
        for (var i = 0; i < views.length; i++) {
            if (views[i].viewSeat === seat || views[i].oppSeat === seat) out.push(i);
        }
        return out;
    }

    // Normalize an MZCHOOSE decision's parsed target specs to the CURRENT view. For each spec whose
    // seat is on-view, rewrite its `zone` to the rendered frame (`p3GroundArena`→`theirGroundArena`)
    // while PRESERVING `originalSpec` (the `p{n}…` string) so the existing submit-remap in
    // OnSelectableCardClick sends the real seat-tagged mzID. Off-view specs are held out (returned for
    // the arrow badge). 2-player (no swuViews) → identity passthrough → byte-identical.
    window.swuTwNormalizeSelection = function (parsedSpecs) {
        // ⚠ The `if (!swuViews.length) return parsedSpecs` short-circuit that used to sit here was the
        // other half of the narrowed-game bug: it skipped translation entirely whenever the client had
        // no views, which is true both for a real 2-player game AND for a Twin Suns game narrowed by
        // elimination — where the server is still sending `p{n}…`. It is also redundant for the case it
        // was protecting: a genuine 2-player game's specs are already `my…`/`their…`, and the
        // `!/^p\d+/` guard below passes those through untouched. So 2-player stays byte-identical and
        // the narrowed game now gets the mapping it always needed.
        var inlineNormalized = [], offViewSpecs = [];
        (parsedSpecs || []).forEach(function (spec) {
            if (!spec || !spec.zone || spec.actionPayload) { inlineNormalized.push(spec); return; }
            if (!/^p\d+/.test(spec.zone)) { inlineNormalized.push(spec); return; }   // already my/their
            var seat = parseInt((spec.zone.match(/^p(\d+)/) || [])[1], 10);
            var frame = swuRenderedZoneForSeat(seat);                                // 'my' | 'their' | null
            // ⚠ A POPUP zone is NOT view-dependent, so it must never be held out as "off-view".
            // The off-view holdout means "we cannot draw this here — show an arrow badge and let them
            // Zoom In and click it". That is right for an arena unit, and useless for a hidden zone
            // (a HAND, a deck): no view renders one as cards, so there is nothing to badge and nothing
            // to click — the spec lands in neither inlineSpecs nor popupCards and the decision gets NO
            // UI AT ALL. Reported 2026-09-25 (game 1310334): "play Remnant Lookouts, choose P2, nothing
            // happens." It only appeared to work if you happened to be zoomed into the picked seat.
            // ⚠ AND ZOOMING IN IS NOT THE ANSWER (owner, 2026-09-25): players do essentially everything
            // from the Home panels, so a prompt that is only reachable after a Zoom In is a prompt they
            // never see. Keep the seat-tagged spec here and let CategorizeMZChooseSpecs route it to the
            // popup, which draws over the Home view just as happily.
            if (frame === null && typeof window.ShouldUseMZChoosePopupForSpec === 'function'
                && window.ShouldUseMZChoosePopupForSpec(spec)) {
                inlineNormalized.push(spec);                                          // popup handles it
                return;
            }
            // ⚠ The same holds for a PILE (a discard — DisplayMode Single): an off-view seat's pile is not on
            // screen, and even on screen only its latest card is drawn, so there is nothing to badge. Flag it
            // for the popup (IsMZChooseSpecUndrawnPileCard honours forcePopup). Reported 2026-10-03: TWI_040 A
            // Fine Addition could take an upgrade from P2's discard (on view) but never from P3's.
            if (frame === null && typeof window.GetZoneData === 'function'
                && String((window.GetZoneData(spec.zone) || {}).DisplayMode || '').toLowerCase() === 'single') {
                inlineNormalized.push(Object.assign({}, spec, { forcePopup: true }));  // seat-tagged; popup draws it
                return;
            }
            if (frame === null) { offViewSpecs.push(spec); return; }                 // off-view → badge only
            var suffix = spec.zone.replace(/^p\d+/, '');                             // 'GroundArena' | 'Base' | 'SpaceArena'
            inlineNormalized.push(Object.assign({}, spec, { zone: frame + suffix }));// originalSpec preserved
        });
        return { inlineNormalized: inlineNormalized, offViewSpecs: offViewSpecs };
    };

    // Map a rendered target mzID (e.g. 'theirBase-0' on the other-pair view) back to its original
    // seat-tagged spec ('p4Base-0') via the active decision's normalized allowedZones. The engine expects
    // the seat-tagged mzID. 2-player: originalSpec === the rendered id, so this is a no-op.
    window.swuTwRemapCardId = function (cardId) {
        var sm = window.SelectionMode;
        if (!(sm && sm.allowedZones)) return cardId;
        // The optional '.uN' tail addresses a SUBCARD (an upgrade/token on the unit at index N).
        // It must take part in the match, or a subcard click would remap onto whichever spec merely
        // shares its host and submit the wrong target.
        var m = /^(.+)-(\d+)(?:\.u(\d+))?$/.exec(cardId || ''); if (!m) return cardId;
        var zone = m[1], idx = parseInt(m[2], 10);
        var sub = (m[3] !== undefined) ? parseInt(m[3], 10) : null;
        var sp = sm.allowedZones.find(function (s) {
            return s && s.isSpecificCard && s.zone === zone && s.specificIndex === idx
                && (((s.subIndex === null || s.subIndex === undefined) ? null : s.subIndex) === sub);
        });
        return (sp && sp.originalSpec) ? sp.originalSpec : cardId;
    };

    // Is the currently-viewed board someone else's (4-player "other pair")? Such a view is READ-ONLY:
    // you can read/inspect it but not act — you're not that seat. Only a view whose bottom board is YOU
    // (viewSeat === MY_PLAYER_ID) is interactive. Cross-view targeting (below) selectively re-enables
    // clicking a legal target on such a view.
    // Was this viewer SEATED in this game and is no longer live? Seat 0 (a true spectator, never seated)
    // is NOT eliminated — it keeps its own path and must not be greyed as if it had lost.
    function swuViewerIsEliminated() {
        var seated = String(window.SeatOrderData || '').trim();
        var live   = String(window.LiveSeatsData || seated).trim();
        if (!seated || MY_PLAYER_ID < 1) return false;
        return seated.indexOf(String(MY_PLAYER_ID)) !== -1 && live.indexOf(String(MY_PLAYER_ID)) === -1;
    }
    window.swuViewerIsEliminated = swuViewerIsEliminated;

    function swuApplySpectate() {
        // ⚠ TWO ways to be read-only. Viewing someone else's seat is one; being ELIMINATED is the other,
        // and it is not implied by the first — since 2026-09-25 a knocked-out player views their OWN seat
        // on the home panels, so viewSeat === MY_PLAYER_ID and the old test alone would hand a dead player
        // a live board.
        var eliminated = swuViewerIsEliminated();
        var spectating = !!(window.swuView && window.swuView.viewSeat !== MY_PLAYER_ID) || eliminated;
        window.swuSpectating = spectating;
        document.body.classList.toggle('swu-spectating', spectating);
        // Home "replace" mode: on the home view the preview windows take over the opponent's board
        // region entirely (opponent zones hidden via body.swu-home CSS).
        document.body.classList.toggle('swu-home', !!(window.swuView && window.swuView.mode === 'home'));
        // Zoom In on a DEFEATED seat: the full board gets the same treatment as its tile — units gone,
        // leader and base greyed. Owner ruling 2026-09-25.
        document.body.classList.toggle('swu-opp-defeated', !!(window.swuView && window.swuView.defeated));
        // The viewer's OWN half greys when they are the one who is out (owner ruling 2026-09-25).
        document.body.classList.toggle('swu-self-defeated', eliminated);
        var badge = document.getElementById('swuSpectateBadge');
        if (badge && window.swuView) {
            // On the home view "viewing P1 vs P2" is meaningless — there is no single opponent. Say what
            // is actually true instead, and say WHY it is read-only when the viewer has been knocked out.
            badge.textContent = (window.swuView.mode === 'home')
                ? (eliminated ? '👁 Read-only — you were eliminated' : '👁 Read-only — viewing ' + swuSeatName(window.swuView.viewSeat))
                : '👁 Read-only — viewing ' + swuSeatName(window.swuView.viewSeat) + ' vs ' + swuSeatName(window.swuView.oppSeat);
        }
    }

    window.swuSetView = function (index) {
        var views = window.swuViews || [];
        if (!views.length || index < 0 || index >= views.length) return;
        var v = views[index];
        window.swuView = { viewSeat: v.viewSeat, oppSeat: v.oppSeat, mode: v.mode, opps: v.opps,
                           tiles: v.tiles, defeated: !!v.defeated, index: index };
        swuApplySpectate();
        // Cross-view targeting: RenderUpdate ALWAYS ClearSelectionMode()s and re-establishes selection only
        // from the response's decision data — but we repaint from the CACHED (pre-decision) responseArr, so
        // an active targeting decision would be lost. Re-normalize it for the NEW view NOW and tell
        // RenderUpdate to preserve the selection, so the repainted cards wire OnSelectableCardClick and glow.
        if (window.SelectionMode && window.SelectionMode.active && window.SelectionMode._twAllSpecs
            && typeof window.swuTwNormalizeSelection === 'function') {
            var _twn = window.swuTwNormalizeSelection(window.SelectionMode._twAllSpecs);
            window.SelectionMode.allowedZones = _twn.inlineNormalized;
            window.SelectionMode._twOffView   = _twn.offViewSpecs;
            window.SelectionMode.inlineSpecs  = (typeof CategorizeMZChooseSpecs === 'function')
                ? CategorizeMZChooseSpecs(_twn.inlineNormalized).inlineSpecs : _twn.inlineNormalized;
            window.__swuTwPreserveSelection = true;   // one-shot: RenderUpdate skips ClearSelectionMode
        }
        // Repaint from the cached responseArr WITHOUT a poll/animation replay (RenderUpdate is the repaint
        // entry point; frame animations live in ProcessRenderQueue, which we bypass here).
        if (window.swuLastResponseArr && typeof RenderUpdate === 'function') {
            RenderUpdate(window.swuLastResponseArr, window.__lastRenderedGameUpdate || 0);
        }
        swuRenderPairNav();
        swuRenderHomeStrips();
    };

    // A view set is "two-level" (3-player home ⇄ matchup) iff it contains a 'home' view. 4-player has
    // no home view and keeps the carousel arrows.
    function swuIsTwoLevel() {
        return (window.swuViews || []).some(function (v) { return v.mode === 'home'; });
    }

    // Indices of the matchup ("you vs one seat") views, in view order.
    function swuMatchupIndices() {
        var out = [];
        (window.swuViews || []).forEach(function (v, i) { if (v.mode === 'matchup') out.push(i); });
        return out;
    }

    // One step of the ◀ / ▶ arrows. In the two-level model a matchup CYCLES within the matchup views
    // and wraps, so paging past the last opponent lands on the first rather than falling into the home
    // view (index 0) — home has its own button, and a wrap that silently changes what KIND of view you
    // are on is the sort of thing that makes a carousel feel broken. Flat carousels keep the old
    // clamped linear step.
    function swuStepView(delta) {
        var views = window.swuViews || [];
        var idx = (window.swuView && typeof window.swuView.index === 'number') ? window.swuView.index : 0;
        if (swuIsTwoLevel() && window.swuView && window.swuView.mode === 'matchup') {
            var m = swuMatchupIndices();
            var at = m.indexOf(idx);
            if (at === -1) { swuSetView(m.length ? m[0] : idx); return; }
            swuSetView(m[(at + delta + m.length) % m.length]);
            return;
        }
        if (idx + delta < 0 || idx + delta >= views.length) return;
        swuSetView(idx + delta);
    }

    function swuRenderPairNav() {
        var nav = document.getElementById('swuPairNav'); if (!nav) return;
        var views = window.swuViews || [];
        var prev = document.getElementById('swuPairPrev'), next = document.getElementById('swuPairNext');
        var back = document.getElementById('swuGoBack');
        if (views.length <= 1) {                        // 2-player: no switcher
            if (prev) prev.style.display = 'none';
            if (next) next.style.display = 'none';
            if (back) back.style.display = 'none';
            nav.style.display = 'none';
            return;
        }
        var idx = (window.swuView && typeof window.swuView.index === 'number') ? window.swuView.index : 0;
        if (swuIsTwoLevel()) {
            // Two-level (3+ player). HOME shows neither arrows nor Go-back — every opponent is already
            // on screen as a tile, so there is nothing to page through.
            // ZOOMED IN (a matchup) shows Go-back → home AND the ◀ ▶ arrows, which CYCLE between the
            // other opponents without going back out to home first. The arrows were built for the flat
            // 4-player carousel and were switched off wholesale when the two-level model landed; this
            // brings them back for the only place they still make sense.
            var onMatchup = !!(window.swuView && window.swuView.mode === 'matchup');
            var matchups = swuMatchupIndices();
            var showArrows = onMatchup && matchups.length > 1;
            if (prev) prev.style.display = showArrows ? 'flex' : 'none';
            if (next) next.style.display = showArrows ? 'flex' : 'none';
            nav.style.display = showArrows ? 'contents' : 'none';
            if (back) back.style.display = onMatchup ? 'block' : 'none';
        } else {
            // Carousel (4-player): arrows as before; no Go-back.
            if (back) back.style.display = 'none';
            if (prev) prev.style.display = (idx > 0) ? 'flex' : 'none';
            if (next) next.style.display = (idx < views.length - 1) ? 'flex' : 'none';
            nav.style.display = 'contents';   // wrapper is display:contents; children are fixed to the edges
        }
        swuTwRenderTargetBadges();
    }

    // Cross-view targeting: render a glowing count pill on ◀ / ▶ for legal targets on OFF-view seats
    // during an active decision. Bucket each off-view target by direction (a view index below the
    // current = ◀, above = ▶). Clears when no decision / no off-view targets. Exposed for the UILibraries
    // MZCHOOSE hook + swuSetView re-apply.
    // MOBILE: the seat ROWS carry the targeting cue, because a summary row has no thumbnail to glow.
    // ⚠ Buckets _twAllSpecs, NOT _twOffView. "Off view" excludes the CURRENT view's own opponent, so on
    // the home view one seat's targets are treated as on-board and its row would never light up —
    // measured: a 3-target Arrest reported off=[p3,p4] with p2 missing. On mobile every opponent is
    // off-board by construction, so the full candidate list is the right source.
    function swuTwRenderRowTargets() {
        var rows = document.querySelectorAll('#swuHomeStrips .swu-seat-row');
        if (!rows.length) return;
        var sm = window.SelectionMode || {};
        var specs = (sm.active && (sm._twAllSpecs || sm._twOffView)) || [];
        var bySeat = {};
        specs.forEach(function (spec) {
            var seat = parseInt((String(spec.zone || '').match(/^p(\d+)/) || [])[1], 10);
            if (seat) bySeat[seat] = (bySeat[seat] || 0) + 1;
        });
        var anyTargets = Object.keys(bySeat).length > 0;
        for (var i = 0; i < rows.length; i++) {
            var row = rows[i], seat = parseInt(row.getAttribute('data-seat'), 10);
            var n = bySeat[seat] || 0;
            row.classList.toggle('is-target-source', n > 0);
            row.classList.toggle('is-target-dimmed', anyTargets && n === 0);
            var pills = row.querySelector('.swu-sr-pills');
            var badge = row.querySelector('.swu-sr-count');
            if (n > 0 && pills) {
                if (!badge) { badge = document.createElement('span'); badge.className = 'swu-sr-count'; pills.appendChild(badge); }
                badge.textContent = String(n);
            } else if (badge) { badge.remove(); }
        }
    }
    window.swuTwRenderRowTargets = swuTwRenderRowTargets;

    function swuTwRenderTargetBadges() {
        var off = (window.SelectionMode && window.SelectionMode.active && window.SelectionMode._twOffView) || [];

        if (swuIsTwoLevel()) {
            // Highlight the actual legal-target mini cards in each preview (like the main board), so you
            // can click a target directly on the home view.
            swuHighlightPreviewTargets();
            // Pulse Go-back on a matchup view if there's an off-view target to go back for.
            var back = document.getElementById('swuGoBack');
            if (back) back.classList.toggle('is-pulsing',
                !!(window.swuView && window.swuView.mode === 'matchup' && off.length > 0));
            return;
        }

        // Carousel (4-player): ◀/▶ count badges (original behavior).
        var prev = document.getElementById('swuPairPrev'), next = document.getElementById('swuPairNext');
        function setBadge(arrow, n) {
            if (!arrow) return;
            var bb = arrow.querySelector('.swu-target-badge');
            if (!n) { if (bb) bb.remove(); return; }
            if (!bb) { bb = document.createElement('span'); bb.className = 'swu-target-badge'; arrow.appendChild(bb); }
            bb.textContent = String(n);
        }
        swuTwRenderRowTargets();   // mobile rows carry their own cue
        var curIdx = (window.swuView && typeof window.swuView.index === 'number') ? window.swuView.index : 0;
        var left = 0, right = 0;
        off.forEach(function (spec) {
            var seat = parseInt((String(spec.zone).match(/^p(\d+)/) || [])[1], 10);
            var idxs = swuViewIndicesForSeat(seat);
            var goesRight = idxs.some(function (ix) { return ix > curIdx; });
            var goesLeft  = idxs.some(function (ix) { return ix < curIdx; });
            if (goesRight) right++; else if (goesLeft) left++;
        });
        setBadge(prev, left);
        setBadge(next, right);
    }
    window.swuTwRenderTargetBadges = swuTwRenderTargetBadges;

    // Highlight (and make clickable) each mini-board card that is a legal target of the active decision.
    // Reads the RAW decision specs (SelectionMode._twAllSpecs — seat-tagged p{n}… for Twin Suns, or
    // my/their in the degenerate case) and marks matching preview cards by their data-mz. A card is a
    // target if a spec covers its whole zone, or names its exact index. Clears when no decision.
    function swuHighlightPreviewTargets() {
        var cards = document.querySelectorAll('#swuHomeStrips .swu-mb-card[data-mz]');
        var sm = window.SelectionMode;
        var specs = (sm && sm.active && sm._twAllSpecs) ? sm._twAllSpecs : [];
        function seatOfZone(z) {
            var m = String(z).match(/^p(\d+)/); if (m) return parseInt(m[1], 10);
            if (String(z).indexOf('my') === 0)    return (window.swuView && window.swuView.viewSeat) || 0;
            if (String(z).indexOf('their') === 0) return (window.swuView && window.swuView.oppSeat) || 0;
            return 0;
        }
        var legal = {};   // "p{seat}{Suffix}-{idx}" (exact) or "p{seat}{Suffix}-*" (whole zone)
        // ⚠ A SUBCARD SPEC NAMES AN UPGRADE, NOT ITS HOST ("p3GroundArena-0.u0" — see the parser's
        // `subIndex`). Folding it into `legal` lit the HOST tile up as a target and
        // swuPreviewTargetClick then submitted the bare host mzID, which the server refuses
        // ("Invalid selection.", Core/EngineActionRunner.php) — bug #1068, LAW_078 Sabine Wren's
        // "defeat an upgrade" against a Shield on seat 3. The home view is the ONLY rendering of a far
        // seat, and its upgrades are a count badge, so that made EVERY subcard effect unplayable from
        // the view the game defaults to. Subcard specs are bucketed separately: their host tile is
        // reachable, but clicking it opens the panel (which addresses the upgrade) instead of
        // submitting the unit.
        var subHosts = {};
        specs.forEach(function (sp) {
            if (!sp || !sp.zone || sp.actionPayload) return;
            var seat = seatOfZone(sp.zone); if (!seat) return;
            var suffix = String(sp.zone).replace(/^(p\d+|my|their)/, '');   // GroundArena / SpaceArena / Base
            if (sp.subIndex !== null && sp.subIndex !== undefined) {
                // Only a SPECIFIC host can carry a subcard, so a whole-zone subcard spec cannot exist.
                if (sp.isSpecificCard) subHosts['p' + seat + suffix + '-' + sp.specificIndex] = true;
                return;
            }
            if (sp.isSpecificCard) legal['p' + seat + suffix + '-' + sp.specificIndex] = true;
            else                   legal['p' + seat + suffix + '-*'] = true;
        });
        cards.forEach(function (el) {
            var mz = el.getAttribute('data-mz');                 // p{seat}{Suffix}-{idx}
            var m = /^(p\d+[A-Za-z]+)-(\d+)$/.exec(mz);
            var hit    = !!m && (!!legal[m[1] + '-' + m[2]] || !!legal[m[1] + '-*']);
            // A tile glows for its OWN offered subcards only — never for merely HAVING upgrades, which
            // would promise a click that opens a panel with nothing selectable in it.
            var subHit = !!m && !!subHosts[m[1] + '-' + m[2]];
            el.classList.toggle('mini-selectable', hit || subHit);
            el.classList.toggle('mini-subcard-host', !hit && subHit);
        });
        // One key per DECISION: its slot plus every offered spec. No decision → null, which re-arms the scroll.
        swuAutoScrollToFirstTarget(specs.length ? ((sm.decisionIndex === undefined ? '' : sm.decisionIndex) + '|' +
            specs.map(function (sp) { return (sp && (sp.originalSpec || sp.zone)) || ''; }).join('&')) : null);
    }
    window.swuHighlightPreviewTargets = swuHighlightPreviewTargets;

    // ── Bring the FIRST legal target's strip into view, once per decision ──────────────────────────────
    // On a window too narrow for all the opponent strips the row scrolls sideways (GameLayout.php, the
    // `body.swu-home .swu-home-strips` rule — Petranaki P-55 / P-56), and a legal target can sit in a strip
    // scrolled out of view with nothing to say so. "First" = DOCUMENT order: strip order, then arena order.
    // ⚠ ONCE PER DECISION, not once per render: swuRenderHomeStrips rebuilds every tile on every poll and
    //   swuHighlightPreviewTargets runs after each, so without the key the row would snap back every few
    //   seconds and fight a player who scrolled to a different target on purpose. The key is cleared when
    //   no decision is active, so the same prompt arising twice scrolls both times.
    // ⚠ Only moves the row when the target tile is NOT fully visible; a target already on screen stays put.
    // ⚠ Sets scrollLeft on the row itself (scrollTo) — never scrollIntoView, which also scrolls the page.
    // ⚠ Left unarmed while there is no glowing tile or the row cannot scroll (a render may not have landed
    //   yet; an on-board target has no tile), so the next call retries — it costs one querySelector.
    // Desktop only by construction: the phone layout renders .swu-seat-row, which has no .swu-mb-card.
    var swuAutoScrolledKey = null;
    function swuAutoScrollToFirstTarget(key) {
        if (!key) { swuAutoScrolledKey = null; return; }
        if (key === swuAutoScrolledKey) return;
        var box = document.getElementById('swuHomeStrips');
        if (!box || box.scrollWidth <= box.clientWidth + 1) return;
        var tile = box.querySelector('.swu-mb-card.mini-selectable');
        if (!tile) return;
        swuAutoScrolledKey = key;
        var bb = box.getBoundingClientRect(), tb = tile.getBoundingClientRect(), pad = 16;
        if (tb.left >= bb.left && tb.right <= bb.right) return;           // already fully in view
        // Align the tile's WHOLE strip when it fits (seat name and Zoom In come with it), else just the tile.
        var strip = tile.closest('.swu-home-strip');
        var sb = (strip && strip.getBoundingClientRect().width <= bb.width - 2 * pad) ? strip.getBoundingClientRect() : tb;
        var delta = (sb.left < bb.left + pad) ? sb.left - (bb.left + pad) : sb.right - (bb.right - pad);
        var reduce = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
        var left = Math.max(0, box.scrollLeft + delta);
        if (typeof box.scrollTo === 'function') box.scrollTo({ left: left, behavior: reduce ? 'auto' : 'smooth' });
        else box.scrollLeft = left;
    }

    // Submit a clicked preview target through the active decision. The mini card's data-mz IS the engine's
    // seat-tagged mzID (p{seat}{Zone}-{idx}), which is exactly what the decision expects — the callback's
    // swuTwRemapCardId leaves an already-seat-tagged id untouched.
    function swuPreviewTargetClick(cardEl) {
        var sm = window.SelectionMode;
        if (!(sm && sm.active)) return;
        var mz = cardEl.getAttribute('data-mz'); if (!mz) return;
        // SUBCARD HOST (bug #1068): the offered target is an upgrade/token ON this tile, so the tile
        // itself is not a legal answer. Open the attached-card panel — its entries carry the full
        // "<host>.u<sub>" mzIDs — and let the pick come from there. The captive panel is tried as well,
        // because a captive is a subcard too and an effect may name one.
        if (cardEl.classList && cardEl.classList.contains('mini-subcard-host')) {
            var badge = (cardEl.querySelector && (cardEl.querySelector('.swu-mb-upgcount')
                                               || cardEl.querySelector('.swu-mb-capcount'))) || null;
            if (badge && typeof window.swuClickPanel === 'function') window.swuClickPanel(badge);
            return;
        }
        // ⚠ A MULTI-SELECT IS ACCUMULATED, NOT SUBMITTED. OnSelectableCardClick branches on
        // inlineMultiActive before it ever reaches SelectionMode.callback; this path used to skip
        // straight to the callback, which is the single-target submit — and an MZMULTI_INLINE
        // decision never assigns a callback at all (ClearSelectionMode resets it to null and the
        // MZMULTI_INLINE branch does not set one). So on the home view every click on a highlighted
        // preview target bailed on the very first line and did LITERALLY NOTHING: the card glowed,
        // the "n selected / 3 max" counter never moved, and Confirm stayed disabled. That was
        // bug #1020 — IG-2000 JTL_140 "Deal 1 damage to each of up to 3 units" could only ever
        // reach the units rendered on your own half.
        // ⚠ The home view is the ONLY way to pick most of these targets: it hides every opponent
        // zone (body.swu-home), and seats past opps[0] are off-view entirely, so their units exist
        // nowhere on the board — only as preview tiles. A single-target-only preview click makes an
        // "up to N" effect unplayable from the view the game defaults to.
        swuSubmitPreviewTarget(mz);
    }

    // Accumulate (inline-multi) or submit ONE preview-view target mzID. Split out of
    // swuPreviewTargetClick so the attached-card panel's subcard picks go through exactly the same
    // path — a subcard target must honour an "up to N" accumulation just like a unit target does.
    // `mz` is the engine's seat-tagged id, optionally with a ".u<sub>" subcard tail.
    function swuSubmitPreviewTarget(mz) {
        var sm = window.SelectionMode;
        if (!(sm && sm.active) || !mz) return;
        var inlineMultiActive = !!(Array.isArray(sm.multiSelected) && Number(sm.multiMax) > 0
            && document.getElementById('inline-multi-confirm'));
        if (inlineMultiActive) {
            // Mirrors OnSelectableCardClick's inline-multi branch. data-mz is already the engine's
            // seat-tagged mzID, which is the form Confirm submits, so nothing is remapped here.
            var at = sm.multiSelected.indexOf(mz);
            if (at >= 0) {
                sm.multiSelected.splice(at, 1);
            } else {
                if (sm.multiSelected.length >= sm.multiMax) return;
                if (typeof InlineMultiBlocked === 'function' && InlineMultiBlocked(mz)) return;
                sm.multiSelected.push(mz);
            }
            if (typeof ApplyInlineMultiSelectionDomState === 'function') ApplyInlineMultiSelectionDomState();
            if (typeof UpdateInlineMultiChooseMessage === 'function') UpdateInlineMultiChooseMessage();
            swuMarkPreviewMultiSelection();
            return;
        }
        if (typeof sm.callback !== 'function') return;
        // ⚠ The ZONE is arg 1, and the regex has to tolerate the ".u<sub>" tail or a subcard mzID would
        // pass the whole address as its own zone name.
        var m = /^(.+)-(\d+)(?:\.u\d+)?$/.exec(mz);
        sm.callback(m ? m[1] : mz, mz, sm.decisionIndex);
    }

    // The 1v1 Always Two table (SWUSim/AlwaysTwoTable.php) answers this half's open choice with a card drawn in the OTHER half — the
    // same seat-tagged submit the preview tiles use (single picks submit, "up to N" picks accumulate).
    window.swuSubmitPreviewTarget = swuSubmitPreviewTarget;

    // ── Attached-card panel: subcard picking (bug #1068) ────────────────────────────────────────
    // The panel (showLineageOverflowPopup) renders one entry per attached card. When its payload
    // carries `mzids`, Core asks these two hooks whether an entry is a legal target and what to do
    // when it is clicked — which is how a Shield token on a far seat's unit becomes reachable from the
    // home view at all. Both are no-ops outside an active decision, so the panel stays a read-only
    // glance the rest of the time.
    // ⚠ Legality is read from _twAllSpecs (the RAW, seat-tagged specs), NOT from IsSelectableSubcard,
    // which matches against inlineSpecs — those are remapped into the CURRENT view's my/their frame and
    // a far seat is not in it at all.
    window.PanelSubcardSelectable = function (mz) {
        var sm = window.SelectionMode;
        if (!(sm && sm.active) || !mz) return false;
        var specs = sm._twAllSpecs || sm.allowedZones || [];
        var m = /^(.+)-(\d+)\.u(\d+)$/.exec(String(mz)); if (!m) return false;
        var zone = m[1], idx = parseInt(m[2], 10), sub = parseInt(m[3], 10);
        for (var i = 0; i < specs.length; i++) {
            var sp = specs[i];
            if (!sp || !sp.zone || sp.actionPayload) continue;
            if (sp.subIndex === null || sp.subIndex === undefined) continue;
            if (sp.zone !== zone || sp.specificIndex !== idx || sp.subIndex !== sub) continue;
            return true;
        }
        return false;
    };
    window.PanelSubcardPick = function (mz) {
        if (!window.PanelSubcardSelectable(mz)) return;
        if (typeof hideLineageOverflowPopup === 'function') hideLineageOverflowPopup();
        swuSubmitPreviewTarget(mz);
    };

    // ── Split-assign (MZSPLITASSIGN) target → element ──────────────────────────────────────────
    // Which DOM node should carry a target's −/+ overlay. Three places a target can live, tried in
    // the order that puts the controls on the biggest, most obvious rendering of the card:
    //   1. its own id — 2-player, and your OWN units in any format (ZoneSearch leaves those `my…`)
    //   2. the rendered frame for this view — `p2GroundArena-0` is `theirGroundArena-0` on the
    //      matchup view that draws seat 2
    //   3. the home view's preview tile, which is the ONLY rendering of a seat this view does not draw
    // ⚠ VISIBILITY IS PART OF THE TEST, not just existence. On the home view the opponent's zones are
    // still in the DOM — body.swu-home hides them with `display: none` — so an id lookup "succeeds" and
    // would hang the controls on an invisible card. getClientRects() is the check that catches that
    // (and unlike offsetParent it does not lie about position:fixed ancestors, which the arena columns
    // are). Falling through to the tile is what makes the effect answerable from the default view.
    function swuSplitTargetIsVisible(el) {
        return !!(el && typeof el.getClientRects === 'function' && el.getClientRects().length > 0);
    }
    function swuTwRenderedIdFor(mzid) {
        var m = /^p(\d+)([A-Za-z]+)-(\d+)$/.exec(String(mzid || ''));
        if (!m) return null;
        var frame = swuRenderedZoneForSeat(parseInt(m[1], 10));   // 'my' | 'their' | null (off-view)
        return frame ? (frame + m[2] + '-' + m[3]) : null;
    }
    window.MZSplitResolveTargetElement = function (mzID) {
        var direct = document.getElementById(mzID);
        if (swuSplitTargetIsVisible(direct)) return direct;
        var framedID = swuTwRenderedIdFor(mzID);
        if (framedID) {
            var framed = document.getElementById(framedID);
            if (swuSplitTargetIsVisible(framed)) return framed;
        }
        var tile = document.querySelector('#swuHomeStrips .swu-mb-card[data-mz="' + mzID + '"]');
        if (swuSplitTargetIsVisible(tile)) return tile;
        // Nothing visible anywhere — hand back the off-screen node if there is one rather than null, so
        // the amount is still tracked and submitted even though its controls cannot be reached here.
        return direct || null;
    };

    // Paint the picked state onto the preview tiles. ApplyInlineMultiSelectionDomState only walks
    // `.selectable-card`, which exists on the rendered board — an off-view seat has no such element,
    // so without this the player accumulates picks they cannot see.
    function swuMarkPreviewMultiSelection() {
        var sm = window.SelectionMode;
        var picked = (sm && Array.isArray(sm.multiSelected)) ? sm.multiSelected : [];
        document.querySelectorAll('#swuHomeStrips .swu-mb-card[data-mz]').forEach(function (el) {
            el.classList.toggle('mini-selected', picked.indexOf(el.getAttribute('data-mz')) >= 0);
        });
    }
    window.swuMarkPreviewMultiSelection = swuMarkPreviewMultiSelection;

    function swuInitPairSwitcher() {
        window.swuViews = swuBuildViews();
        if (!window.swuViews.length) {                                        // 2-player: no switcher
            window.swuView = undefined; window.swuSpectating = false;
            document.body.classList.remove('swu-spectating');
            document.body.classList.remove('swu-home');
            return;
        }
        if (!window.swuView) {
            // A half of the 1v1 Always Two 2×2 table opens on the matchup against the board it faces (window.SWUEmbedFace), not on
            // Home. Same view object swuSetView builds; the repaint below draws it. Falls back to Home if that matchup is missing.
            var _v0 = 0;
            // The multiplayer TABLE likewise: its left column is you facing the seat above you (SWUTableLayout.seating.left.top).
            var _face = window.SWUEmbedFace
                || (window.SWUTableLayout && window.SWUTableLayout.kind && window.SWUTableLayout.seating ? window.SWUTableLayout.seating.left.top : 0);
            if (_face) {
                for (var _vi = 0; _vi < window.swuViews.length; _vi++) {
                    if (window.swuViews[_vi].mode === 'matchup' && +window.swuViews[_vi].oppSeat === +_face) { _v0 = _vi; break; }
                }
            }
            var _v = window.swuViews[_v0];
            window.swuView = { viewSeat: _v.viewSeat, oppSeat: _v.oppSeat, mode: _v.mode, opps: _v.opps,
                tiles: _v.tiles, defeated: !!_v.defeated, index: _v0 };
        }
        swuApplySpectate();
        // ⚠ ESTABLISHING A VIEW HAS TO REPAINT. This function runs from pollGlobals (on data change),
        // which is AFTER the render that just drew the board — so adopting a view here changed
        // window.swuView but left the pixels drawn against the PREVIOUS one. For a normal player that
        // was invisible (their first view is viewSeat = themselves, which is what was already drawn).
        // It is very visible for a player who has just been ELIMINATED: their first view is the two
        // survivors, so without this they keep staring at their own emptied board and their own hand.
        // Repaint only when the applied pair actually changed, so a steady board never re-renders in a
        // loop; swuSetView() does its own repaint and is unaffected.
        var _vk = window.swuView.viewSeat + 'v' + window.swuView.oppSeat;
        if (window.__swuAppliedViewKey !== _vk) {
            window.__swuAppliedViewKey = _vk;
            if (window.swuLastResponseArr && typeof RenderUpdate === 'function') {
                RenderUpdate(window.swuLastResponseArr, window.__lastRenderedGameUpdate || 0);
            }
        }
        // Read-only guard: swallow clicks on the board zones (capture phase, before the framework's
        // attack/activate handlers) when spectating a board that isn't yours. Hover-to-inspect still
        // works (only click is blocked). Wired once. The pair-switcher arrows/dots/strips + order strip
        // sit OUTSIDE the "…Slot" zones, so they stay clickable.
        if (!document.body._swuSpectateGuard) {
            document.body._swuSpectateGuard = 1;
            document.addEventListener('click', function (e) {
                if (!window.swuSpectating) return;
                var t = e.target;
                // Cross-view targeting: a legal target (marked .selectable-card by an active decision)
                // stays clickable even on a spectated board; everything else is still read-only.
                if (t && t.closest && t.closest('.selectable-card')) return;
                if (t && t.closest && t.closest('[id$="Slot"]')) { e.stopPropagation(); e.preventDefault(); }
            }, true);
        }
        var prev = document.getElementById('swuPairPrev'), next = document.getElementById('swuPairNext');
        if (prev && !prev._swuWired) { prev._swuWired = 1; prev.addEventListener('click', function () { swuStepView(-1); }); }
        if (next && !next._swuWired) { next._swuWired = 1; next.addEventListener('click', function () { swuStepView(1); }); }
        var back = document.getElementById('swuGoBack');
        if (back && !back._swuWired) { back._swuWired = 1; back.addEventListener('click', function () {
            var views = window.swuViews || [];
            var home = 0;
            for (var i = 0; i < views.length; i++) if (views[i].mode === 'home') { home = i; break; }
            swuSetView(home);
        }); }
        var strips = document.getElementById('swuHomeStrips');
        if (strips && !strips._swuWired) { strips._swuWired = 1; strips.addEventListener('click', function (e) {
            var t = e.target;
            // Zoom-in button → open that opponent's you-vs-1 matchup.
            // ⚠ BOTH zoom classes, and the tile is found by [data-view] rather than by .swu-home-strip.
            // Desktop renders .swu-mb-zoom inside .swu-home-strip; MOBILE renders .swu-sr-zoom inside
            // .swu-seat-row, which matched neither half of the old selector pair — so the mobile Zoom
            // button was inert from the day the mobile rows were introduced. Keying on the data
            // attribute the handler actually consumes means a future third row shape only has to carry
            // data-view to work, instead of also having to be added to a class list here.
            var zoom = t.closest && t.closest('.swu-mb-zoom, .swu-sr-zoom');
            if (zoom) {
                var tile = zoom.closest('[data-view]');
                if (tile) swuSetView(parseInt(tile.getAttribute('data-view'), 10));
                return;
            }
            // Discard chip → open that seat's discard pile.
            var zoneBtn = t.closest && t.closest('#swuHomeStrips [data-zone]');
            if (zoneBtn) {
                e.stopPropagation();
                if (typeof ShowZonePopup === 'function') ShowZonePopup(zoneBtn.getAttribute('data-zone'));
                return;
            }
            // A glowing tile unit with an any-player Action I may use (TS26_15 C-3P0 …) → the Ability menu, straight from
            // the Home view — the surface Twin Suns players actually act from. Not during a decision: then a click picks.
            var actTile = t.closest && t.closest('#swuHomeStrips .swu-mb-card.unit-has-actions[data-swu-act-mz]');
            if (actTile && !(window.SelectionMode && window.SelectionMode.active)) {
                e.stopPropagation();
                showUnitActionMenu(actTile.getAttribute('data-swu-act-mz'), actTile, true);
                return;
            }
            // A highlighted legal-target card → select it (cross-view targeting straight from the preview).
            var card = t.closest && t.closest('#swuHomeStrips .mini-selectable');
            if (card) swuPreviewTargetClick(card);
        }); }
        swuRenderPairNav();
    }

    // ── Keyword badges + overlays for a mini-board unit ──────────────────────────────────────────
    // A home-strip thumbnail is a background-image SPAN, not a Card() render, so nothing the schema
    // declares under `Counters:` / `Overlay:` reaches it — it has to be emitted here explicitly, the
    // same reason the leader tile emits its own Epic-Action-used icon.
    //
    // ⚠ This needs NO new server data. The flags below are the arena zones' schema Virtuals, and they
    // are already on the wire for EVERY seat, 3 and 4 included (verified against a live 3-seat payload:
    // each p{n}GroundArena/p{n}SpaceArena entry carries HasSaboteur…HasRestore + HiddenUnattackable).
    // So Twin Suns and Team Suns are one code path here — swuRenderMiniBoard renders any seat, and the
    // Team Suns home view deliberately keeps the TEAMMATE's tile too (see the `opps` guard above).
    //
    // ⚠ ORDER MATCHES THE SCHEMA's Counters: block, so a unit's badges read left-to-right the same in
    // the preview as on the full board you get when you zoom in. Keep the two in step.
    // HasSentinel is deliberately absent — it is an Overlay in the schema, not a Counter, and is
    // rendered as one below.
    var SWU_MB_BADGES = [
        ['CoordinateActive',   'coordinate_active.webp',   'Coordinate (active)'],
        ['CoordinateInactive', 'coordinate_inactive.webp', 'Coordinate (not active)'],
        ['HasSaboteur',        'saboteur.webp',            'Saboteur'],
        ['HasOverwhelm',       'overwhelm.webp',           'Overwhelm'],
        ['HasGrit',            'grit.webp',                'Grit'],
        ['HasHidden',          'hidden.webp',              'Hidden'],
        ['HasAmbush',          'ambush.webp',              'Ambush'],
        ['HasBounty',          'bounty.webp',              'Bounty'],
        ['HasRaid',            'raid.webp',                'Raid'],
        ['HasRestore',         'restore.webp',             'Restore']
    ];
    // Full-card overlays, in the schema's own DrawOrder. Both sit UNDER the badges and under the
    // damage token, which is why they are emitted FIRST in unitHtml rather than z-index-juggled.
    var SWU_MB_OVERLAYS = [
        ['HiddenUnattackable', 'swu-mb-ov-hidden',   'Hidden \u2014 cannot be attacked yet'],
        ['HasSentinel',        'swu-mb-ov-sentinel', 'Sentinel']
    ];
    function swuMbTruthy(v) { return v === true || v === 'true' || v === 1 || v === '1'; }

    // The bottom badge strip. The icons SHRINK as a unit gains more of them: --swu-mb-nb is the count,
    // and the CSS divides the card's width by it, so a 4-keyword unit still fits inside its own
    // thumbnail instead of spilling into its neighbours in the arena grid.
    function swuMbUnitBadges(u) {
        var html = '', n = 0;
        for (var i = 0; i < SWU_MB_BADGES.length; i++) {
            var k = SWU_MB_BADGES[i];
            if (!swuMbTruthy(u[k[0]])) continue;
            n++;
            html += "<img src='./Assets/Icons/" + k[1] + "' title='" + k[2] + "' alt='' />";
        }
        if (!n) return '';
        return "<span class='swu-mb-kw' style='--swu-mb-nb:" + n + "'>" + html + "</span>";
    }

    // Active turn effects — the tile's echo of the full board's purple TopLeft badge
    // (schema: DisplayEffects=Badge(Color=Purple,Position=TopLeft,ShowZero=false,Mode=CardIDs)).
    //
    // ⚠ WITHOUT THIS THE TILE IS ACTIVELY MISLEADING, not merely incomplete. A debuff moves the live
    // power/HP counters and a granted keyword adds a keyword badge, so an effect's CONSEQUENCES were
    // already showing on the tile with no indication of where they came from or that they are
    // temporary — a Battlefield Marine under Make an Opening reads a flat 1/1, exactly like a printed
    // 1/1 unit that will still be 1/1 next phase.
    //
    // ⚠ TOKEN SHAPE. DisplayEffects is a COMMA-delimited list, each entry a source CardID plus
    // optional params and an "@attack|@phase|@perm" duration ("SOR_076-2-2@phase"). The count is
    // DISTINCT SOURCE CARDS, not raw tokens — one card firing two effects is one source, which is what
    // Core/CounterRendering's CardIDs mode does and what the zoomed board will show.
    // ⚠ And the usual transport trap: the ids arrive space-delimited ("SOR 076-2-2@phase"), so the
    // underscore has to go back BEFORE resolving — resolveEffectSourceCardId matches on SET_NNN and
    // silently falls through to its legacy branch otherwise.
    function swuMbUnitEffects(u) {
        var raw = String((u && u.DisplayEffects) || '').trim();
        if (!raw) return '';
        var seen = {}, ids = [];
        raw.split(',').forEach(function (tok) {
            tok = tok.trim().replace(/ /g, '_');
            if (!tok) return;
            var src = (typeof resolveEffectSourceCardId === 'function')
                ? resolveEffectSourceCardId(tok)
                : (function () {                       // same rule, in case the helper is not loaded
                    var caret = tok.indexOf('^');
                    if (caret >= 0) return tok.slice(caret + 1);
                    var m = tok.match(/^[A-Z0-9]{2,5}_\d{3}/);
                    return m ? m[0] : tok.replace(/[#@].*$/, '').replace(/-[^-]+$/, '');
                  }());
            if (!src || seen[src]) return;
            seen[src] = 1; ids.push(src);
        });
        if (!ids.length) return '';
        var payload = encodeURIComponent(JSON.stringify({
            subcards: ids, folder: swuBaseArtRoot(), size: 150, title: 'Active Effects'
        }));
        return "<span class='swu-mb-fxbadge' data-lineage-subcards='" + payload + "' tabindex='0'" +
               " title='" + ids.length + " active effect" + (ids.length === 1 ? '' : 's') + " \u2014 click to view'" +
               " onclick='event.stopPropagation(); swuClickPanel(this);'>" + ids.length + "</span>";
    }

    // Live power / HP, drawn OVER the printed pair in the concat art's bottom corners — same corners
    // and same tokens the full board uses (schema: CurrentPower BottomLeft, CurrentHP BottomRight).
    // ⚠ ALWAYS rendered, even when the live values equal the printed ones. Showing the overlay only on
    // modified units would mean an unmodified unit and a modified one are read two different ways, and
    // "no overlay" would be indistinguishable from "not loaded yet" — the number has to be trustworthy
    // without the viewer first working out whether the unit is upgraded.
    // ⚠ ShowNegative is not a concern here the way it is in the schema: a debuffed unit can reach 0 and
    // that is a real, meaningful number on an opponent's board, so 0 prints.
    function swuMbUnitStats(u) {
        var pw = parseInt(u.CurrentPower, 10), hp = parseInt(u.CurrentHP, 10);
        var html = '';
        if (isFinite(pw)) html += "<span class='swu-mb-pw'>" + pw + "</span>";
        if (isFinite(hp)) html += "<span class='swu-mb-hp'>" + hp + "</span>";
        return html;
    }

    // ── Attached-card badges ─────────────────────────────────────────────────────────────────────
    // TWO count badges per unit — upgrades (neutral) and captives (goldenrod) — each opening its own
    // panel. They are the unit-tile echo of the base tile's FORTIFIED / ARRESTED chips (swuMbFxColumn),
    // and split for the same reason: a captive is not an upgrade, it is a card this unit is HOLDING, so
    // one lumped total answered neither "how buffed is that unit" nor "who is being held".
    //
    // ⚠ THIS REPLACED A PER-UPGRADE RAIL (a vertical strip of art chips down the card's right edge).
    // The rail worked and was fully tested, and it still looked bad: at ~17px a concat crop is not
    // recognisable, so the chips read as visual noise stacked on the art rather than as upgrades. The
    // badge says the one thing a glance view can actually deliver — HOW MANY — and defers the detail
    // to the panel, which has room to show real card art. Don't reinstate per-upgrade art at thumbnail
    // size without solving the legibility problem first; the space is the easy part.
    //
    // ⚠ Peek-from-below slivers (what the FULL board does) were never an option here: one sliver at the
    // board's proportion is ~17px and the space below a mini card is ~3.7px between grid rows, with the
    // tile itself pinned to zero free height. Measured — see the notes on the arena grid's min-height.
    //
    // ⚠ SUBCARD CardIDs ARRIVE SPACE-DELIMITED. swuParseZoneCard rewrites every '_' in the zone JSON to
    // a space, so "SOR_T01" reaches us as "SOR T01" and every popup image 404s unless the underscore is
    // put back — the same trap the base's FORTIFIED payload documents.
    // $hostMz is the tile's own seat-tagged mzID ("p3GroundArena-0"); each entry's "<host>.u<raw>" is
    // carried in the payload so the panel can submit it as a target (bug #1068).
    // ⚠ THE INDEX IS THE RAW Subcards KEY, including entries this render skips. It is the index space
    // the server addresses (SWUQueueMoveUpgrade / SWUQueueDefeatUpgrade emit "<hostMz>.u<i>"), so it
    // must NOT be re-derived from the filtered list.
    function swuMbUnitUpgrades(u, hostMz) {
        var subs = (u && Array.isArray(u.Subcards)) ? u.Subcards : [];
        if (!subs.length) return '';
        var upg = { ids: [], mzids: [] }, cap = { ids: [], mzids: [] };
        for (var i = 0; i < subs.length; i++) {
            var sc = subs[i];
            if (sc && (sc.removed === true || sc.removed === 'true')) continue;
            var id = (typeof sc === 'string') ? sc : (sc && sc.CardID ? sc.CardID : null);
            if (!id || id === '-') continue;
            var isCaptive = !!(sc && (sc.IsCaptive === true || sc.IsCaptive === 'true'));
            var bucket = isCaptive ? cap : upg;
            bucket.ids.push(String(id).replace(/ /g, '_'));      // ⚠ underscores back, see above
            bucket.mzids.push(hostMz ? (hostMz + '.u' + i) : null);
        }
        if (!upg.ids.length && !cap.ids.length) return '';
        // EVERY attached card counts and is listed — real upgrades, token upgrades (Experience, Shield,
        // Weakness…), captives, unit PILOTS and pilot LEADERS. A pilot is attached as an upgrade and is
        // exactly what an opponent needs to see, so nothing is filtered out and nothing is collapsed:
        // the number is the honest total of what is on that unit. Captives are COUNTED SEPARATELY (see
        // the header) but nothing is hidden — a captive is open information (CR 1077.1 / 207.1).
        //
        // ⚠ A PILOT DOES NOT SHOW ITS CONCAT FACE. Mirrors Core/UILibraries' board rule exactly:
        //   leader flown as a pilot -> WebpImages/<id>_back.webp  (its UNIT side; the leader front is
        //                                                          the wrong card — that side is not
        //                                                          what is attached to the vehicle)
        //   unit pilot              -> WebpImages/<id>.webp       (full portrait, not the square crop)
        //   everything else         -> concat/<id>.webp
        // Detected the same way the board detects it: the 'pilot' TRAIT plus a 'Leader' TYPE. Both
        // dictionaries are published to the client; if either is missing we fall through to concat
        // rather than guessing a filename that would 404.
        var folder = swuBaseArtRoot();
        function srcFor(id) {
            var rid = (typeof resolveCardImageID === 'function') ? resolveCardImageID(id) : id;
            var ty = (window.typeData  && window.typeData[id])  ? String(window.typeData[id])  : '';
            var tr = (window.traitData && window.traitData[id]) ? String(window.traitData[id]) : '';
            var isPilot = tr.toLowerCase().indexOf('pilot') !== -1;
            if (isPilot && ty.indexOf('Leader') !== -1) return './' + folder + '/WebpImages/' + rid + '_back.webp';
            if (isPilot && ty.indexOf('Unit')   !== -1) return './' + folder + '/WebpImages/' + rid + '.webp';
            return './' + folder + '/concat/' + rid + '.webp';
        }
        function badge(bucket, cls, title, noun) {
            if (!bucket.ids.length) return '';
            var payload = encodeURIComponent(JSON.stringify({
                subcards: bucket.ids, srcs: bucket.ids.map(srcFor), mzids: bucket.mzids,
                folder: folder, size: 150, title: title
            }));
            return "<span class='" + cls + "' data-lineage-subcards='" + payload + "' tabindex='0'" +
                   " title='" + bucket.ids.length + " " + noun + " \u2014 click to view'" +
                   " onclick='event.stopPropagation(); swuClickPanel(this);'>" + bucket.ids.length + "</span>";
        }
        // Captive badge second so it stacks BELOW the upgrade badge \u2014 the same order the base tile's
        // fx column uses (Fortify above Arrest).
        return badge(upg, 'swu-mb-upgcount', 'Attached Upgrades', 'attached')
             + badge(cap, 'swu-mb-capcount', 'Captured Units', 'captured');
    }

    function swuMbUnitOverlays(u) {
        var html = '';
        for (var i = 0; i < SWU_MB_OVERLAYS.length; i++) {
            var k = SWU_MB_OVERLAYS[i];
            if (!swuMbTruthy(u[k[0]])) continue;
            html += "<span class='swu-mb-ov " + k[1] + "' title='" + k[2] + "'></span>";
        }
        return html;
    }

    // Read a seat's zones from the cached responseArr (stride-32 blocks). Offsets: Purged=4, Resources=5, Leader=6, Base=7,
    // GroundArena=8, SpaceArena=9 (per NextTurnRender's window.*Data bindings).
    // ⚠ POSITIONAL, so a per-seat zone added to the schema shifts every later offset AND the stride (the Purged zone, 2026-12-05,
    // took the block from 31 to 32 and moved Resources..SpaceArena up one). Re-derive from the generated NextTurnRender.php
    // (`responseArr[<off> + (seat-1)*<stride>]`) whenever a zone is added — a stale offset reads another zone, silently. Units are parsed to
    // {CardID, Status, Damage} so the mini-board can render art + exhaust + damage; counts derive from
    // the parsed arrays.
    function swuReadSeatBlock(seat) {
        var arr = window.swuLastResponseArr; if (!arr) return null;
        var b = (seat - 1) * 32;
        function zone(off) { return String(arr[off + b] || '').trim(); }
        function units(s) {
            if (!s.length) return [];
            return s.split('<|>').map(function (p) {
                var o = swuParseZoneCard(p) || {};
                var u = {
                    CardID: String(p).trim().split(' ')[0],   // raw part keeps the underscore (SOR_032)
                    Status: o.Status,
                    Damage: parseInt(o.Damage, 10) || 0
                };
                // Keyword badge + overlay flags, copied straight off the wire. Previously this parser
                // threw the whole rest of the object away, so the preview could not have drawn them
                // even though the server had already sent them for every seat.
                for (var bi = 0; bi < SWU_MB_BADGES.length; bi++) u[SWU_MB_BADGES[bi][0]] = o[SWU_MB_BADGES[bi][0]];
                for (var oi = 0; oi < SWU_MB_OVERLAYS.length; oi++) u[SWU_MB_OVERLAYS[oi][0]] = o[SWU_MB_OVERLAYS[oi][0]];
                // Attached upgrades / captives / pilots / tokens, for the upgrade rail. Already on the
                // wire for every seat (3 and 4 included) — no new server data.
                u.Subcards = Array.isArray(o.Subcards) ? o.Subcards : [];
                // LIVE power/HP. ⚠ These are NOT decoration: the thumbnail's art is the concat crop,
                // whose bottom corners show the card's PRINTED stats, and an upgraded unit's real
                // numbers can be far from them — a Devastator wearing one pilot reads 10/10 in the art
                // and is actually 16/14. Without this overlay the tile confidently shows a wrong number.
                u.CurrentPower = o.CurrentPower;
                u.CurrentHP    = o.CurrentHP;
                u.DisplayEffects = o.DisplayEffects;   // active turn effects (schema Virtual)
                return u;
            });
        }
        var leaderData = zone(6);
        var ground = units(zone(8)), space = units(zone(9));
        // Offsets, for the next person counting on their fingers: the payload's first field is the
        // update number, so a seat's zones start at 1 — 1 Deck, 2 Hand, 3 Discard, 4 Purged, 5 Resources,
        // 6 Leader, 7 Base, 8 GroundArena, 9 SpaceArena.
        var deckRaw = zone(1), discardRaw = zone(3), handRaw = zone(2), purgedRaw = zone(4);
        return {
            baseObj: swuParseZoneCard(zone(7)),
            leaders: leaderData.length ? leaderData.split('<|>') : [],
            groundUnits: ground,
            spaceUnits: space,
            groundCount: ground.length,
            spaceCount: space.length,
            // THE SAME parser the main board's resource badge uses, deliberately: the preview must not
            // be able to disagree with the board you get when you zoom in. It works unchanged on an
            // opponent's masked data — real resources arrive as "CardBack 0 {Status:N}" (identity
            // hidden, ready/exhausted intact, which is all ready/total needs), while Credit tokens
            // arrive with their real LAW_T01 id because credits are public information.
            res: (typeof parseResCountFromData === 'function')
                ? parseResCountFromData(zone(5)) : { ready: 0, total: 0, credits: 0 },
            // A private zone renders as one "CardBack <count>" entry, so the COUNT is field 1.
            // ⚠ An empty deck now emits nothing at all (it renders as the empty pile frame), so the
            // whole piece is '' — hence the guard rather than trusting a split.
            deckCount: (function () {
                if (!deckRaw) return 0;
                var n = parseInt(deckRaw.split(' ')[1], 10);
                return isFinite(n) ? n : 0;
            }()),
            // The discard is PUBLIC, so every card is listed — count the entries.
            discardCount: discardRaw
                ? discardRaw.split('<|>').filter(function (x) { return x.trim().length; }).length : 0,
            // The Purged pile is PUBLIC too (SKY's Inherit) — same shape as the discard.
            purgedCount: purgedRaw
                ? purgedRaw.split('<|>').filter(function (x) { return x.trim().length; }).length : 0,
            // ⚠ HAND COUNTS LIKE THE DISCARD, **NOT** LIKE THE DECK — despite both Hand and Deck being
            // hidden zones. The deck collapses to ONE "CardBack <count>" entry, so its count is field 1
            // of a single entry; the hand serializes ONE "CardBack 0 -" entry PER CARD, so its count is
            // the number of entries. Copying the deckCount idiom here parses the `0` out of the first
            // CardBack and reports every opponent as holding 0 cards — verified on the wire before
            // writing this (a 3-card hand arrives as three <|>-joined CardBack entries).
            handCount: handRaw
                ? handRaw.split('<|>').filter(function (x) { return x.trim().length; }).length : 0,
            // The top cards of the two PUBLIC piles, for the phone's seat-row piles (Stage 3). Both zones are Single(Latest), so the
            // card on show is the LAST entry (the schema's own rule, not the first).
            discardTop: swuLastCardId(discardRaw),
            purgedTop: swuLastCardId(purgedRaw)
        };
    }
    function swuLastCardId(raw) {
        if (!raw) return '';
        var parts = raw.split('<|>').filter(function (x) { return x.trim().length; });
        return parts.length ? String(parts[parts.length - 1]).trim().split(' ')[0] : '';
    }

    // One opponent's miniature board: row 1 = [Leader1] [Leader2] … [Base]; row 2 = [Space | Ground]
    // with tiny real card-art thumbnails. Statuses mirror the live board: leaders ghost when deployed
    // and dim/tilt when exhausted; base shows a centered damage number; units tilt/dim when exhausted
    // and carry a corner damage badge. Arena rows scroll horizontally on overflow.
    // Hover attributes for a mini-board thumbnail: blow the card up the way the full board does.
    // These are background-image spans, not <img>, so the preview is driven from the CardID —
    // ShowMiniCardDetail (Core/jsInclude.js) resolves the art path and reuses the normal preview.
    // ⚠ The RESOLVED id (resolveCardImageID) is what goes in, so preview/mock cards preview correctly.
    function swuMbHoverAttrs(resolvedCardID) {
        if (!resolvedCardID) return '';
        return "data-card-id='" + String(resolvedCardID).replace(/'/g, '&#39;') + "'" +
               " onmouseover='ShowMiniCardDetail(event, this)' onmouseout='HideCardDetail()'";
    }

    // Fortify / arrest pips on a preview tile's base — the tile-sized echo of the FORTIFIED / ARRESTED
    // tabs on the full board. Overlaid on the thumbnail's corners rather than placed beside it, so a
    // fortified seat's row 1 stays exactly as wide as everyone else's (the tiles are a comparison view;
    // anything that changes width per seat breaks the comparison). The centre is left to the damage
    // counter. Counts only — no popup here: the tile is a glance, and a captive is face down anyway.
    // Overlays ON the base thumbnail: the Force top-right and Epic-Action-Used bottom-right, mirroring
    // where the full board puts them on the base card. The CENTRE stays reserved for the damage token.
    // ⚠ Effect COUNTS are deliberately not here any more — they live in the fixed three-row column
    // beside the base (swuMbFxColumn), so the base's corners are free for these two states and the
    // counts have somewhere to grow.
    // Static printed-HP pip, top-left of a Home Panel base thumbnail (feature request 2026-10-08). The
    // card prints its HP in that corner, but at tile size the number is ~6px tall; the pip is that same
    // number, made bigger. ⚠ PRINTED, NOT REMAINING: PrintedHP is the schema virtual over CardHp(), so
    // it never counts down — damage keeps its own centred token. Emitted BEFORE the damage token so,
    // where the two meet, the live number paints on top. No value (no base yet) → no pip.
    // ── Base health bar (spec: docs/superpowers/specs/2026-10-08-swusim-base-health-bar-design.md) ──
    // Fill colours: SWUSim's lobby palette (SWUSim/LobbyAdapter.php). '' = no aspect (JTL_031 Lake
    // Country), drawn light grey; a missing Aspect field (prod not regenerated) falls back to it too.
    var SWU_ASPECT_FILL = { Vigilance: '#3b7dd8', Command: '#2e9e4f', Aggression: '#c0392b', Cunning: '#e2b13c', '': '#c9ced6' };
    // Everything a bar needs from one base: remaining share of PRINTED HP (clamped 0..1), colour, label.
    // ⚠ swuParseZoneCard turns '_' into ' ', so the CardID gets its underscore back here.
    function swuHbState(baseObj) {
        var hp = baseObj ? parseInt(baseObj.PrintedHP, 10) : NaN;
        if (!isFinite(hp) || hp <= 0) return null;
        var dmg = parseInt(baseObj.Damage, 10) || 0;
        var aspect = String(baseObj.Aspect == null ? '' : baseObj.Aspect).split(',')[0].trim();
        var share = Math.max(0, Math.min(1, (hp - dmg) / hp));
        return {
            card: String(baseObj.CardID || '').replace(/ /g, '_'),
            // Seat + card: two Twin Suns opponents may share a base, and switching the zoomed board must
            // rebuild the bar rather than slide one seat's HP into the other's.
            key: String(baseObj.PlayerID == null ? '' : baseObj.PlayerID) + '/' + String(baseObj.CardID || '').replace(/ /g, '_'),
            pct: Math.round(share * 10000) / 100,
            color: Object.prototype.hasOwnProperty.call(SWU_ASPECT_FILL, aspect) ? SWU_ASPECT_FILL[aspect] : SWU_ASPECT_FILL[''],
            title: 'Base HP ' + Math.max(0, hp - dmg) + ' of ' + hp
        };
    }
    // The bar's markup. $variant 'full' (rimmed, full-size bases) or 'thin' (tiles). $fromPct, when given,
    // is the width to START at; data-hb-to carries the target for swuHbSettle.
    function swuBaseHealthBar(baseObj, variant, fromPct) {
        var st = swuHbState(baseObj);
        if (!st) return '';
        var start = (fromPct == null) ? st.pct : fromPct;
        return "<div class='swu-hb swu-hb--" + (variant === 'thin' ? 'thin' : 'full') + "' data-hb-card='" + st.card + "' data-hb-key='" + st.key + "'"
             + " data-hb-to='" + st.pct + "' style='--hb-c:" + st.color + "' title='" + st.title + "'>"
             + "<div class='swu-hb-rim'></div>"
             + "<div class='swu-hb-plane'><div class='swu-hb-fill' style='width:" + start + "%'></div></div>"
             + "</div>";
    }
    window.swuBaseHealthBar = swuBaseHealthBar;
    // Slide only when the player has card motion on (Settings → Card motion, whose default honours the
    // OS's reduced-motion setting). Off → body.swu-hb-still kills the transition everywhere.
    function swuHbSyncMotion() {
        var on = (window.TCGCardMotion && typeof window.TCGCardMotion.isEnabled === 'function')
            ? !!window.TCGCardMotion.isEnabled('SWUSim')
            : !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
        document.body.classList.toggle('swu-hb-still', !on);
    }
    // After a tile rebuild the fills sit at their PREVIOUS width (swuMbBaseHealth); move each to its
    // data-hb-to target two frames later, so the browser has committed the old width and the transition runs.
    function swuHbSettle(root) {
        var bars = root ? root.querySelectorAll('.swu-hb[data-hb-to]') : [];
        if (!bars.length) return;
        requestAnimationFrame(function () { requestAnimationFrame(function () {
            for (var i = 0; i < bars.length; i++) {
                var to = bars[i].getAttribute('data-hb-to'), f = bars[i].querySelector('.swu-hb-fill');
                if (f && f.style.width !== to + '%') f.style.width = to + '%';
            }
        }); });
    }

    function swuMbBaseHP(baseObj) {
        var hp = baseObj ? parseInt(baseObj.PrintedHP, 10) : NaN;
        if (!isFinite(hp) || hp <= 0) return '';
        return "<span class='swu-mb-basehp' title='Base HP " + hp + " (printed)'>" + hp + "</span>";
    }

    // Thin health bar on a Home Panel base thumbnail (spec 2026-10-08). Emitted BEFORE the HP badge so the
    // badge paints over the bar's left end.
    // swuRenderHomeStrips rebuilds every tile with innerHTML on every poll, which would kill a CSS
    // transition. So each seat's last width is remembered: the fill is emitted at that width and
    // swuHbSettle moves it to the new one. First sight of a seat (page load) emits at the target: no slide.
    var swuHbLast = {};
    function swuMbBaseHealth(baseObj, seat) {
        var st = swuHbState(baseObj);
        if (!st) return '';
        var key = String(seat) + '/' + st.card;
        var from = Object.prototype.hasOwnProperty.call(swuHbLast, key) ? swuHbLast[key] : null;
        swuHbLast[key] = st.pct;
        return swuBaseHealthBar(baseObj, 'thin', from);
    }

    function swuMbBaseOverlays(baseObj) {
        if (!baseObj) return '';
        var truthy = function (v) { return v === true || v === 'true' || v === 1 || v === '1'; };
        var html = '';
        if (truthy(baseObj.HasForce))
            html += "<img class='swu-mb-cardicon swu-mb-ic-tr' title='The Force is with you'"
                 +  " src='./Assets/Icons/force-token.webp' alt='' />";
        if (truthy(baseObj.EpicActionUsed))
            html += "<img class='swu-mb-cardicon swu-mb-ic-br' title='Epic Action used'"
                 +  " src='./Assets/Icons/action-used.svg' alt='' />";
        return html;
    }

    // The effects column between the base and the Zoom-in button: THREE fixed rows that fill in the
    // order the effects arrived (Fortify or Arrest, whichever came first), leaving a spare row for a
    // third effect later.
    // ⚠ The column is ALWAYS rendered at a fixed size, even when empty. Row 1 of every tile has to stay
    // the same width — the tiles are a comparison view — so this must not grow when a seat gains an
    // effect, exactly like the static RES chip on row 2.
    // $hostMz ("p3Base-0") lets each chip carry its entries' "<host>.u<raw>" mzIDs, so a FORTIFY upgrade
    // on a far seat's base is a reachable target from the home view (bug #1068 — same defect class as
    // the unit tiles, and Fortify upgrades live ONLY on a base).
    // ⚠ The mzIDs come from baseObj.Subcards (the raw index space the server addresses). The
    // UpgradeCardIDs / CaptiveCardIDs counter strings are a display list with no indices, so when
    // Subcards is absent the chip still renders — just without selectability.
    function swuMbFxColumn(baseObj, hostMz) {
        var rows = [];
        if (baseObj) {
            var fort   = parseInt(baseObj.UpgradeCount, 10) || 0;
            var arrest = parseInt(baseObj.CaptiveCount, 10)  || 0;
            var subs   = Array.isArray(baseObj.Subcards) ? baseObj.Subcards : [];
            var fortMz = [], arrestMz = [];
            for (var si = 0; si < subs.length; si++) {
                var sc = subs[si];
                if (sc && (sc.removed === true || sc.removed === 'true')) continue;
                var scid = (typeof sc === 'string') ? sc : (sc && sc.CardID ? sc.CardID : null);
                if (!scid || scid === '-') continue;
                var mz = hostMz ? (hostMz + '.u' + si) : null;
                if (sc && (sc.IsCaptive === true || sc.IsCaptive === 'true')) arrestMz.push(mz);
                else                                                          fortMz.push(mz);
            }
            // Order is arrival order. Nothing records which landed first, so this is the stable
            // fallback: Fortify (a persistent upgrade) above Arrest (which clears every regroup).
            if (fort > 0)   rows.push({cls: 'fort',   n: fort,   t: 'Fortify upgrades on this base',
                                       ids: String(baseObj.UpgradeCardIDs || ''), mzids: fortMz});
            if (arrest > 0) rows.push({cls: 'arrest', n: arrest, t: 'Units arrested and held under this base',
                                       ids: String(baseObj.CaptiveCardIDs || ''), title: 'Captured Units',
                                       mzids: arrestMz});
        }
        var html = "<span class='swu-mb-fx'>";
        for (var i = 0; i < 3; i++) {
            if (!rows[i]) { html += "<span class='swu-mb-fxrow'></span>"; continue; }
            var extra = '';
            if (rows[i].ids) {
                // ⚠ Put the UNDERSCORES BACK — swuParseZoneCard rewrites every '_' in the JSON to a
                // space, so "HMW_081" arrives as "HMW 081" and every popup image 404s. Same trap the
                // 2P FORTIFIED tab documents.
                var ids = rows[i].ids.split(',').map(function (t) { return t.trim().replace(/ /g, '_'); })
                                     .filter(function (t) { return t !== ''; });
                if (ids.length) {
                    // Same contract as the full board's tab: a data-lineage-subcards payload driven by
                    // showLineageOverflowPopup, so the tile and the zoomed board show the same panel.
                    // mzids only when the raw Subcards list backed them AND it lines up with the
                    // display list — a mismatch would address the wrong subcard, which is worse than
                    // not offering the pick at all.
                    var mzids = (Array.isArray(rows[i].mzids) && rows[i].mzids.length === ids.length
                                 && rows[i].mzids.every(function (x) { return !!x; }))
                        ? rows[i].mzids : null;
                    var payload = encodeURIComponent(JSON.stringify({
                        subcards: ids, mzids: mzids, folder: swuBaseArtRoot(), size: 150,
                        title: rows[i].title || 'Attached Upgrades'
                    }));
                    extra = " data-lineage-subcards='" + payload + "' tabindex='0'"
                          + " onclick='event.stopPropagation(); swuClickPanel(this);'"
                          + "";
                }
            }
            html += "<span class='swu-mb-fxchip swu-mb-fxchip-" + rows[i].cls + "'" + extra
                 +  " title='" + rows[i].t + "'>" + rows[i].n + "</span>";
        }
        return html + "</span>";
    }

    // The seat label on a Twin Suns preview (desktop tile and mobile row): the player's username followed by
    // their seat, "alice P3", so a table of four reads as people rather than numbers (owner request
    // 2026-09-22). A guest, or a game outside the match system, has no entry in SWU_SEAT_USERNAMES (only real
    // accounts go in) and keeps the bare "P3". The username is escaped: it lands in innerHTML.
    // Escape a username for innerHTML / an attribute. [ and ] too: the game log turns [[id|name]] into a card link.
    function swuEscName(t) {
        return String(t).replace(/[&<>"'\[\]]/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; });
    }

    // Plain-text seat name. A logged-in seat is its username — "alice (P3)" at a multiplayer table
    // (CHAT_SEAT_SUFFIX, 3+ seats), plain "alice" in 1v1. Any other seat of a match game takes its display name
    // from the server: "Guest P3" for a guest (the site-wide pattern), "Arenabot" for the bot. A game with no
    // match record (goldfish, hotseat, a test board) has neither, and keeps "P3". Used by the game log, the
    // matchup labels, the read-only badge and the Zoom tooltips. Escape it (swuEscName) before it goes into HTML.
    function swuSeatName(seat) {
        var s = String(seat);
        var name = (window.SWU_SEAT_USERNAMES || {})[s];
        if (name) return window.CHAT_SEAT_SUFFIX === true ? String(name) + ' (P' + s + ')' : String(name);
        var shown = (window.SWU_SEAT_DISPLAY_NAMES || {})[s];
        return shown ? String(shown) : 'P' + s;
    }

    // The game log is written server-side with bare seat numbers ("P1 took the initiative", "P3's Grogu") and
    // each one is shown by name at render (swuSeatName), in 1v1 and multiplayer alike (owner request 2026-09-22).
    // The stored log keeps "P1", so replays and the match record are unchanged. Card links ([[id|name]]) are
    // left alone. Takes and returns HTML-escaped text (swuRenderGameLog has already escaped "<").
    function swuNameSeatsInLog(text) {
        return text.split(/(\[\[[^\]]*\]\])/).map(function (seg, i) {
            if (i % 2 === 1) return seg;
            return seg.replace(/\bP([1-9])\b/g, function (m, s) { return swuEscName(swuSeatName(s)); });
        }).join('');
    }

    function swuSeatLabelHtml(seat, cls) {
        var s = String(seat);
        var name = (window.SWU_SEAT_USERNAMES || {})[s];
        // No account: the server's display name ("Guest P3") already carries the seat; else the bare "P3".
        if (!name) return '<span class="' + cls + '">' + swuEscName(swuSeatName(s)) + '</span>';
        var esc = swuEscName(name);
        return '<span class="' + cls + ' has-name" title="' + esc + ' (P' + s + ')">' +
               '<span class="swu-seat-name">' + esc + '</span><span class="swu-seat-pn">P' + s + '</span></span>';
    }

    // $defeated (owner ruling 2026-09-25): this seat is eliminated. Its panel STAYS, but its units are
    // not drawn at all and CSS greys the leader/base/chips (.swu-home-strip.is-defeated).
    function swuRenderMiniBoard(seat, defeated) {
        var b = swuReadSeatBlock(seat) || { leaders: [], baseObj: null, groundUnits: [], spaceUnits: [] };
        // Leaders
        var leadHtml = b.leaders.map(function (ld) {
            var o = swuParseZoneCard(ld) || {};
            var cid = String(ld).trim().split(' ')[0];
            // TWI_017 "Flipatine" flips in place — never treat its Deployed face as a unit deploy.
            var isFlipatine = String(ld).indexOf('TWI_017') !== -1;
            var cls = 'swu-mb-card swu-mb-leader';
            if (String(o.Ready) === 'false' || o.Ready === false) cls += ' is-exhausted';
            if (!isFlipatine && (o.Deployed === true || String(o.Deployed) === 'true')) cls += ' is-deployed';
            // WebpImages, not concat: a LEADER is a 628x450 LANDSCAPE card, while concat holds a
            // 450x450 SQUARE crop of it. Rendered through the landscape .swu-mb-leader box the square
            // crop lost ~28% of the card's width and then got cropped again to fit — you saw a vertical
            // slice of the middle. WebpImages is the whole card at the box's own aspect ratio.
            var rid = (typeof resolveCardImageID === 'function') ? resolveCardImageID(cid) : cid;
            // Epic Action used, bottom-right — the same corner the full board's leader card uses.
            // ⚠ These thumbnails are background-image spans, not Card() renders, so the icon Card()
            // would have stacked does not exist here; it has to be emitted explicitly.
            var epic = (o.EpicActionUsed === true || o.EpicActionUsed === 'true'
                        || o.EpicActionUsed === 1 || o.EpicActionUsed === '1')
                ? "<img class='swu-mb-cardicon swu-mb-ic-br' title='Epic Action used'"
                  + " src='./Assets/Icons/action-used.svg' alt='' />" : '';
            return '<span class="' + cls + '" ' + swuMbHoverAttrs(rid) +
                ' style="background-image:url(/TCGEngine/AppCore/SWU/Images/WebpImages/' + rid + '.webp)">'
                + epic + '</span>';
        }).join('');
        // Base (centered damage, tint when hit)
        var dmg = b.baseObj ? (parseInt(b.baseObj.Damage, 10) || 0) : 0;
        var baseCid = b.baseObj ? String(b.baseObj.CardID || '').replace(/ /g, '_') : '';
        var baseRid = baseCid ? ((typeof resolveCardImageID === 'function') ? resolveCardImageID(baseCid) : baseCid) : '';
        // WebpImages, NOT concat — the same decision as the leaders above and for the same reason.
        // A base card is natively LANDSCAPE (628x450), so the whole card fits the box's own ratio:
        // title, HP shield and aspect icon included. concat/ is the 450x450 SQUARE art crop, and
        // cover threw away 29% of its height to fit this box — the title and the HP were simply
        // outside the thumbnail. Owner, 2026-09-26: "use the whole base image instead of a crop."
        // ⚠ Units stay on concat/ (see unitHtml): their WebpImages is the PORTRAIT card, two thirds
        // rules box at this size. The folder follows the card's SHAPE, never a blanket rule.
        var baseHtml = '<span class="swu-mb-card swu-mb-base" data-mz="p' + seat + 'Base-0" ' + swuMbHoverAttrs(baseRid) +
            (baseCid ? ' style="background-image:url(/TCGEngine/AppCore/SWU/Images/WebpImages/' + baseRid + '.webp)"' : '') +
            '>' + swuMbBaseHealth(b.baseObj, seat) + swuMbBaseHP(b.baseObj) + (dmg > 0 ? '<span class="swu-mb-dmgcounter">' + dmg + '</span>' : '')
                + swuMbBaseOverlays(b.baseObj) + '</span>' + swuMbFxColumn(b.baseObj, 'p' + seat + 'Base-0');
        // A single unit thumbnail, tagged with its engine mzID (p{seat}{arena}Arena-{idx}) so it can be
        // highlighted + clicked as a cross-view attack/ability target (matches the seat-tagged targets
        // SWUGetAllValidAttackTargets emits for Twin Suns).
        function unitHtml(arena) {
            return function (u, i) {
                var cls = 'swu-mb-card swu-mb-unit';
                if (String(u.Status) === '0') cls += ' is-exhausted';
                var badge = (u.Damage > 0) ? '<span class="swu-mb-dmgcounter">' + u.Damage + '</span>' : '';
                var urid = (typeof resolveCardImageID === 'function') ? resolveCardImageID(u.CardID) : u.CardID;
                // concat, NOT WebpImages — the inverse of the .swu-mb-leader decision above, for the
                // same reason: match the crop to the box. WebpImages is the whole 450x628 PORTRAIT
                // card, so at thumbnail size the art was a third of it and the rest was an unreadable
                // rules box; concat is the 450x450 SQUARE crop (art + title + stat boxes, no rules
                // text), which is all a preview can legibly show. The box is square to suit it — keep
                // the ratio if you retune .swu-mb-unit, or the crop gets cropped a second time.
                // Stacking order is DOM order, deliberately, so it cannot drift out of step with the
                // schema's DrawOrder: full-card overlays underneath, then the centred damage token,
                // then the keyword badge strip on top along the bottom edge.
                var hostMz = 'p' + seat + arena + 'Arena-' + i;
                return '<span class="' + cls + '" data-mz="' + hostMz + '" ' + swuMbHoverAttrs(urid) + ' ' +
                    'style="background-image:url(/TCGEngine/AppCore/SWU/Images/concat/' + urid + '.webp)">' +
                    swuMbUnitOverlays(u) + badge + swuMbUnitStats(u) + swuMbUnitBadges(u) +
                    swuMbUnitUpgrades(u, hostMz) + swuMbUnitEffects(u) + '</span>';
            };
        }
        // ⚠ Emitted as NOTHING for a defeated seat rather than hidden with CSS, so "their units
        // disappeared" holds whether or not the server still ships this seat's units after elimination —
        // and so a stale unit can never be clicked as a cross-view target from a dead board.
        var spaceHtml  = defeated ? '' : b.spaceUnits.map(unitHtml('Space')).join('');
        var groundHtml = defeated ? '' : b.groundUnits.map(unitHtml('Ground')).join('');
        // Layout: [Leader1 Leader2 Base … Zoom in] / [Space arena] / [Ground arena]. The Zoom-in button
        // opens the you-vs-P{seat} matchup; the cards are clickable targets during a decision.
        return '' +
            '<div class="swu-mb-r1">' +
                swuSeatLabelHtml(seat, 'swu-mb-seat') + leadHtml + baseHtml +
                '<span class="swu-mb-spacer"></span>' +
                '<button type="button" class="swu-mb-zoom" title="Open your board vs ' + swuEscName(swuSeatName(seat)) + '">🔍 Zoom in</button>' +
            '</div>' +
            // Row 2 — the numbers you would otherwise have to zoom in to read: resources as
            // ready/total (+credits when they hold any), deck size, discard size.
            '<div class="swu-mb-r2">' +
                '<span class="swu-mb-stat swu-mb-stat-res"><span class="swu-mb-statlbl">Res</span>' +
                    // The value sits in a FIXED-WIDTH span so the chip never resizes: it is reserved
                    // for the widest case ("NN/NN +NN") whether or not this seat has credits.
                    '<span class="swu-mb-statval">' + b.res.ready + '/' + b.res.total +
                    (b.res.credits > 0 ? '<span class="swu-mb-statcred">+' + b.res.credits + '</span>' : '') +
                    '</span>' +
                '</span>' +
                // Hand sits between Res and Deck: it is the stat a Twin Suns player most wants off an
                // opponent's tile and, unlike Deck/Discard, it is the one they cannot infer from the
                // board. NOT clickable — the hand is a hidden zone (contrast the Discard chip below,
                // which opens because the discard is public).
                '<span class="swu-mb-stat"><span class="swu-mb-statlbl">Hand</span>' + b.handCount + '</span>' +
                '<span class="swu-mb-stat"><span class="swu-mb-statlbl">Deck</span>' + b.deckCount + '</span>' +
                // Clickable: opens that seat's discard pile, the same popup the full board opens from
                // its discard counter. Safe for ANY seat because the Discard is a PUBLIC zone — this
                // deliberately does not open Deck/Hand/Resources, which are not.
                '<span class="swu-mb-stat swu-mb-stat-btn" role="button" tabindex="0"' +
                    ' title="View P' + seat + '\u2019s discard pile" data-zone="p' + seat + 'Discard">' +
                    '<span class="swu-mb-statlbl">Discard</span>' + b.discardCount + '</span>' +
                // Purged (SKY): public like the Discard, so it opens the same kind of popup. Beside the Discard chip.
                '<span class="swu-mb-stat swu-mb-stat-btn" role="button" tabindex="0"' +
                    ' title="View P' + seat + '\u2019s purged cards" data-zone="p' + seat + 'Purged">' +
                    '<span class="swu-mb-statlbl">Purged</span>' + b.purgedCount + '</span>' +
                // Turn / Initiative pills live HERE, not on the seat label. On row 1 they pushed that
                // seat's leaders and base to the right, so a tile with pills no longer lined up with a
                // tile without them — the tiles are a comparison view, and mismatched rows break it.
                '<span class="swu-mb-pills"></span>' +
            '</div>' +
            // --space / --ground carry the arena's IDENTITY, not just its label: the two boxes were
            // previously indistinguishable in CSS (same classes, differing only by their text tag), so
            // nothing could style them apart. The border colours below key off these.
            // No "SPACE"/"GROUND" text tags: at preview size they cost a line of height in each box and
            // repeat what the layout already says. The arenas keep a NON-COLOUR distinction — their
            // fixed vertical ORDER, space above ground, exactly as on the full board — so the silver /
            // sand borders reinforce that reading rather than being the only carrier of it.
            '<div class="swu-mb-arena swu-mb-arena-full swu-mb-arena--space">' + swuMbRowOpen(defeated ? 0 : b.spaceUnits.length) + spaceHtml + '</div></div>' +
            '<div class="swu-mb-arena swu-mb-arena-full swu-mb-arena--ground">' + swuMbRowOpen(defeated ? 0 : b.groundUnits.length) + groundHtml + '</div></div>';
    }

    // The arena grid fills LEFT→RIGHT then TOP→BOTTOM, so it needs its column count — ceil(units / rows).
    // The row count is CSS (--swu-mb-rows: 1 or 2, by window height) and CSS cannot round inside repeat(),
    // so emit the column count for BOTH row counts; the .swu-mb-row rules beside --swu-mb-rows pick one.
    function swuMbRowOpen(n) {
        n = Math.max(1, parseInt(n, 10) || 0);   // repeat(0, …) is invalid — an empty arena still gets one track
        return '<div class="swu-mb-row" style="--swu-mb-c1:' + n + ';--swu-mb-c2:' + Math.ceil(n / 2) + '">';
    }

    // 3-player home view: one mini board per opponent, each a gateway button into that opponent's
    // matchup view. Shown only on the 'home' view. Tile class stays .swu-home-strip so the existing
    // click delegate (data-view → swuSetView) keeps working.
    // MOBILE seat row: one compact threat-summary line per opponent. Deliberately NO arena
    // thumbnails — at phone width three tiles across ~430px gave ~140px each, overlapping and
    // unreadable, and a card small enough to fit is too small to tap. Targeting drills in instead
    // (spec D1/D2). Reads the SAME seat block the desktop tiles read, so the two views cannot
    // disagree about what a seat holds.
    // $defeated (owner ruling 2026-09-25): the mobile mirror of the desktop tile's defeated state —
    // the row STAYS, its GROUND/SPACE counts read 0 (the units are gone, not merely hidden) and CSS
    // greys it via .swu-seat-row.is-defeated.
    function swuRenderSeatRow(seat, viewIndex, defeated) {
        var b = swuReadSeatBlock(seat) || {leaders:[], baseObj:null, groundCount:0, spaceCount:0,
                                           res:{ready:0,total:0,credits:0}, deckCount:0, discardCount:0, purgedCount:0};
        if (defeated) { b = Object.assign({}, b, { groundCount: 0, spaceCount: 0 }); }
        var lead = b.leaders.map(function (ld) {
            var cid = String(ld).trim().split(' ')[0];
            var rid = (typeof resolveCardImageID === 'function') ? resolveCardImageID(cid) : cid;
            return "<span class='swu-sr-lead swu-mb-card' " + swuMbHoverAttrs(rid) +
                   " style=\"background-image:url(/TCGEngine/AppCore/SWU/Images/WebpImages/" + rid + ".webp)\"></span>";
        }).join('');
        var baseCid = b.baseObj ? String(b.baseObj.CardID || '').replace(/ /g, '_') : '';
        var brid = baseCid ? ((typeof resolveCardImageID === 'function') ? resolveCardImageID(baseCid) : baseCid) : '';
        var dmg = b.baseObj ? (parseInt(b.baseObj.Damage, 10) || 0) : 0;
        // WebpImages, NOT concat — the phone's Home Panel is the desktop tile's other layout and must
        // show the same thing: the WHOLE landscape base card (2026-09-26). See swuRenderMiniBoard.
        var base = "<span class='swu-sr-base swu-mb-card' " + swuMbHoverAttrs(brid) +
                   (brid ? " style=\"background-image:url(/TCGEngine/AppCore/SWU/Images/WebpImages/" + brid + ".webp)\"" : "") +
                   ">" + swuMbBaseHealth(b.baseObj, seat) + swuMbBaseHP(b.baseObj) + (dmg > 0 ? "<span class='swu-mb-dmgcounter'>" + dmg + "</span>" : "") +
                   swuMbBaseOverlays(b.baseObj) + "</span>";
        // ⚠ Fixed-width value box, same reason as desktop: rows are a COMPARISON view, so a chip that
        // grows when a seat gains credits moves everything after it and the same fact sits in a
        // different place on every row.
        var res = "<span class='swu-sr-stat'><span class='swu-sr-lbl'>Res</span>" +
                  "<span class='swu-mb-statval'>" + b.res.ready + "/" + b.res.total +
                  (b.res.credits > 0 ? "<span class='swu-mb-statcred'>+" + b.res.credits + "</span>" : "") +
                  "</span></span>";
        // Gameboard redesign, Stage 3 (phone, 3+ seats): the opponent's tile gets the redesigned compact band instead of the labelled chips.
        if (window.SWU_M3 === true) return swuRenderSeatRowM3(seat, viewIndex, defeated, b, lead, base);
        // TWO lines per tile (revised from the spec's single line — there is vertical room on a phone):
        //   A: seat · leaders · base · other info (fortify / arrest) · zoom
        //   B: the counts, as LABELLED chips — res · deck · discard · ground · space
        // Labelled beats the compact glyph form: at this width the row is a scoreboard, and "GROUND 2"
        // cannot be misread the way an unlabelled icon can.
        // ⚠ data-view is what the Zoom button's click delegate reads to know which matchup to open —
        // the same contract the desktop tile carries. A row without it renders fine and its Zoom
        // button silently does nothing.
        return "<div class='swu-seat-row" + (defeated ? ' is-defeated' : '') + "' data-seat='" + seat + "' data-view='" + (parseInt(viewIndex, 10) || 0) + "'>" +
                 "<i class='swu-turn-ptr swu-sr-ptr' data-seat='" + seat + "' aria-hidden='true'></i>" +
                 "<div class='swu-sr-a'>" +
                   swuSeatLabelHtml(seat, 'swu-sr-seat') + lead + base +
                   // Same host address as the desktop tile: the mobile row's fortify/arrest bubbles
                   // open the same panel, so a Fortify upgrade is pickable on a phone too.
                   swuMbFxColumn(b.baseObj, 'p' + seat + 'Base-0') +
                   // Ground/Space moved up here from row B, stacked, so row B holds only the four
                   // ZONE counts (Res/Hand/Deck/Discard) and this row holds what is ON the board. Row B
                   // had grown to six chips and wrapped at phone width; splitting it by KIND rather
                   // than trimming keeps every number and stops the wrap.
                   // ⚠ BEFORE .swu-sr-pills, deliberately. The pills span carries `margin-left:auto`,
                   // so everything after it is flushed to the right edge — putting the arena counts
                   // there parked them against the Zoom button with a wide gap behind. Sitting them
                   // ahead of the auto margin clusters them with the base's fortify/arrest bubbles,
                   // which is the reading order that matches what they describe: the board, not a
                   // pile count. The gap now falls between them and the zoom button.
                   "<span class='swu-sr-arenas'>" +
                     "<span class='swu-sr-stat'><span class='swu-sr-lbl'>Ground</span>" + b.groundCount + "</span>" +
                     "<span class='swu-sr-stat'><span class='swu-sr-lbl'>Space</span>" + b.spaceCount + "</span>" +
                   "</span>" +
                   "<span class='swu-sr-pills'></span>" +
                   "<button type='button' class='swu-sr-zoom' title='Open your board vs " + swuEscName(swuSeatName(seat)) + "'>&#128269;</button>" +
                 "</div>" +
                 // Row B is now the ZONE counts only — Ground/Space moved up to row A above.
                 "<div class='swu-sr-b'>" +
                   res +
                   "<span class='swu-sr-stat'><span class='swu-sr-lbl'>Hand</span>" + b.handCount + "</span>" +
                   "<span class='swu-sr-stat'><span class='swu-sr-lbl'>Deck</span>" + b.deckCount + "</span>" +
                   "<span class='swu-sr-stat swu-mb-stat-btn' role='button' tabindex='0'" +
                     // "Discard", not the old abbreviated "Disc": moving Ground/Space up to row A
                     // freed the width, and the row now matches the desktop tile's wording.
                     " data-zone='p" + seat + "Discard'><span class='swu-sr-lbl'>Discard</span>" + b.discardCount + "</span>" +
                   "<span class='swu-sr-stat swu-mb-stat-btn' role='button' tabindex='0'" +
                     " data-zone='p" + seat + "Purged'><span class='swu-sr-lbl'>Purged</span>" + b.purgedCount + "</span>" +
                 "</div>" +
               "</div>";
    }

    // Stage 3 seat row (phone, 3+ seats): line A is the seat's board summary (name · chip · leaders · base · arena counts · Zoom); line B is the
    // seat's COMPACT BAND — hand │ Purge ‖ Discard · Deck │ resources / credits. The piles are their cards (top of the Discard and the Purge, the
    // seat's own card back for the Deck) with the count ON the card; Discard and Purge open the zone popup like the chips they replace. The
    // initiative chip shows on the HOLDER only. A 4-seat table shows the opponent's hand as ONE back + count; three seats keep the small fan.
    function swuRenderSeatRowM3(seat, viewIndex, defeated, b, lead, base) {
        function cardSrc(cid) {
            if (!cid) return '';
            var rid = (typeof resolveCardImageID === 'function') ? resolveCardImageID(cid) : cid;
            return '/TCGEngine/AppCore/SWU/Images/concat/' + rid + '.webp';
        }
        var back = (typeof SwuCosmeticCardBackForSeat === 'function' && SwuCosmeticCardBackForSeat(seat))
            || (document.querySelector("#theirHandSlot img[src*='CardBack'], #myHandSlot img[src*='CardBack']") || {}).src || './Assets/CardBacks/SWUSim/default.webp';
        var seated = String(window.SeatOrderData || '').trim().length;
        var many = seated >= 4;
        var initState = String(window.InitiativeCounterData || '').trim();
        var holds = !defeated && parseInt(initState.charAt(1), 10) === seat;
        function pile(kind, zone, topId, n, extra) {
            var img = kind === 'deck' ? back : cardSrc(topId);
            return "<span class='swu-sr-pile swu-sr-pile--" + kind + (n > 0 ? '' : ' is-empty') + (zone ? ' swu-mb-stat-btn' : '') + "'" +
                   (zone ? " role='button' tabindex='0' data-zone='p" + seat + zone + "'" : '') + " title='" + kind.charAt(0).toUpperCase() + kind.slice(1) + "'>" +
                   (n > 0 && img ? "<img src='" + img + "' alt='' draggable='false'>" : '') + "<span class='swu-sr-pn'>" + n + "</span></span>";
        }
        var hc = b.handCount || 0, hand;
        if (hc <= 0) hand = "<span class='swu-sr-hand is-empty'><span class='swu-sr-hn'>0</span></span>";
        else if (many) hand = "<span class='swu-sr-hand is-one'><img src='" + back + "' alt='' draggable='false'><span class='swu-sr-hn'>" + hc + "</span></span>";
        else {
            var backs = '', fan = Math.min(hc, 4);
            for (var i = 0; i < fan; i++) backs += "<img src='" + back + "' alt='' draggable='false'>";
            hand = "<span class='swu-sr-hand is-fan'><span class='swu-sr-fan'>" + backs + "</span><span class='swu-sr-hl'>Hand <b>" + hc + "</b></span></span>";
        }
        var meters = "<span class='swu-band-meters swu-sr-meters'><span class='swu-band-pips'><span class='swu-band-pipsn'><b>" + b.res.ready + "</b>/" + b.res.total + " Resources</span></span>" +
            (b.res.credits > 0 ? "<span class='swu-band-pips swu-band-pips--credit'><span class='swu-band-pipsn'><b>" + b.res.credits + "</b> " + (b.res.credits === 1 ? 'Credit' : 'Credits') + "</span></span>" : '') + "</span>";
        var team = window.SWUIsTeamGame ? (typeof swuIsTeammate === 'function' && swuIsTeammate(seat) ? ' is-mate' : ' is-foe') : '';
        return "<div class='swu-seat-row" + (defeated ? ' is-defeated' : '') + team + "' data-seat='" + seat + "' data-view='" + (parseInt(viewIndex, 10) || 0) + "'>" +
                 "<i class='swu-turn-ptr swu-sr-ptr' data-seat='" + seat + "' aria-hidden='true'></i>" +
                 "<div class='swu-sr-head'>" +
                   swuSeatLabelHtml(seat, 'swu-sr-seat') + (holds ? "<span class='swu-sr-init'>Initiative</span>" : '') +
                   "<button type='button' class='swu-sr-zoom' title='Open your board vs " + swuEscName(swuSeatName(seat)) + "'>&#128269;</button>" +
                 "</div>" +
                 "<div class='swu-sr-a'>" + lead + base +
                   swuMbFxColumn(b.baseObj, 'p' + seat + 'Base-0') +
                   "<span class='swu-sr-arenas'>" +
                     "<span class='swu-sr-stat'><span class='swu-sr-lbl'>Ground</span>" + b.groundCount + "</span>" +
                     "<span class='swu-sr-stat'><span class='swu-sr-lbl'>Space</span>" + b.spaceCount + "</span>" +
                   "</span>" +
                   "<span class='swu-sr-pills'></span>" +
                 "</div>" +
                 "<div class='swu-sr-band'>" + hand +
                   "<span class='swu-sr-piles'>" + pile('purge', 'Purged', b.purgedTop, b.purgedCount) + pile('discard', 'Discard', b.discardTop, b.discardCount) + pile('deck', '', b.deckCount > 0 ? 'x' : '', b.deckCount) + "</span>" +
                   meters +
                 "</div>" +
               "</div>";
    }

    function swuRenderHomeStrips() {
        var box = document.getElementById('swuHomeStrips'); if (!box) return;
        var v = window.swuView;
        if (!v || v.mode !== 'home' || !v.opps) { box.style.display = 'none'; return; }
        var views = window.swuViews || [];
        var html = '';
        // `tiles` includes DEFEATED seats (owner ruling 2026-09-25); `opps` is live-only. Older cached
        // views may predate `tiles`, so fall back rather than render an empty strip.
        var liveRaw = String(window.LiveSeatsData || window.SeatOrderData || '').trim();
        (v.tiles || v.opps).forEach(function (opp) {
            var dead = liveRaw !== '' && liveRaw.indexOf(String(opp)) === -1;
            var mi = 0;
            for (var i = 0; i < views.length; i++) if (views[i].mode === 'matchup' && views[i].oppSeat === opp) { mi = i; break; }
            // ⚠ The tile's PLAYMAT is deliberately NOT written here. It used to be emitted as an
            // inline style at this point, which made this function a SECOND writer of the same visual
            // concept — bypassing ApplyCosmeticPlaymats(), the one place that reads the viewer's
            // "Show playmats" setting. Two consequences, both reported as bugs: the toggle did nothing
            // to these tiles, and because this renderer fires on BOARD data changes while cosmetics
            // fire on the 6s poller / MutationObserver, the two could disagree about which seats had
            // art. swuPaintHomeStripPlaymats() below is now the single painter for both triggers.
            // data-seat is what the turn highlight keys off — swuTwHighlightActiveSeat() toggles the
            // class in place rather than re-rendering, so a turn change never wipes the target chips.
            // Mobile gets stacked summary ROWS; desktop keeps the side-by-side tiles unchanged.
            html += (window.SWU_MOBILE_LAYOUT === true)
                ? swuRenderSeatRow(opp, mi, dead)
                : ('<div class="swu-home-strip' + (dead ? ' is-defeated' : '') + '" data-seat="' + opp
                   + '" data-view="' + mi + '">' + swuRenderMiniBoard(opp, dead) + '</div>');
        });
        box.innerHTML = html;
        swuHbSettle(box);   // tile health bars: slide from their previous width (swuMbBaseHealth)
        box.style.display = 'flex';
        // MOBILE: publish the rows' real height so the board can sit immediately beneath them. The
        // band is position:fixed, so it contributes nothing to flow — without this the root has to
        // guess a reserve, and any guess is either a gap or an overlap.
        if (window.SWU_MOBILE_LAYOUT === true) {
            var h = Math.ceil(box.getBoundingClientRect().height);
            document.documentElement.style.setProperty('--swu-m-rows-h', (h + 8) + 'px');
        }
        // Rebuilding the tiles wiped any target chips — re-stamp them for an active decision.
        if (typeof swuTwRenderTargetBadges === 'function') swuTwRenderTargetBadges();
        // Same trap as the chip re-stamp above, for a decision UI rather than a class: a live
        // MZSPLITASSIGN hangs its −/+ controls on these very tiles, and the innerHTML above just
        // deleted them along with everything else. splitState still holds the amounts, so without this
        // the player watches their assignment lose its buttons on the next board update.
        if (typeof window.MZSplitReinjectOverlays === 'function') window.MZSplitReinjectOverlays();
        swuTwHighlightActiveSeat();
        // ⚠ AFTER the innerHTML rebuild, not before: this function stamps CLASSES onto the rows, and a
        // rebuild replaces the elements that carry them. Measured — the glow was being applied and then
        // wiped in the same tick, so a manual call lit all three rows while the live view showed none.
        // Same trap the target-chip re-stamp above already guards.
        if (typeof swuTwRenderRowTargets === 'function') swuTwRenderRowTargets();
        // Same reason as the two re-stamps above: the rebuild replaced the elements the playmat was
        // painted onto, so repaint AFTER innerHTML — never before.
        if (typeof window.swuPaintHomeStripPlaymats === 'function') window.swuPaintHomeStripPlaymats();
        // …and the "you may use this unit's Action" glow on a tile (an opponent's TS26_15 C-3P0), for the same reason.
        refreshUnitActionGlows();
    }
    window.swuRenderHomeStrips = swuRenderHomeStrips;   // the health-bar harness re-renders the tiles

    // Mark the home strip belonging to the seat whose turn it is. Called on every strip rebuild AND
    // from the TurnPlayerData setter, because the turn can pass without the strips being re-rendered
    // (nothing on an opponent's mini-board has to change for the turn to move on).
    // Only OPPONENT seats have a strip: when the turn is YOURS, nothing highlights here, which is
    // correct — your own board is the whole bottom half of the screen and has its own indicators.
    function swuTwHighlightActiveSeat() {
        var turn = parseInt(String(window.TurnPlayerData || '').trim(), 10);
        // InitiativeCounterData is "P<seat>_CLAIMED" / "P<seat>_UNCLAIMED" — the seat is on the wire,
        // it was just never surfaced per-seat. The bottom-left token only knows mine-vs-theirs, which
        // answers nothing when there are THREE opponents, so name the holder on its own tile.
        var initState = String(window.InitiativeCounterData || '').trim();
        var initSeat  = parseInt(initState.charAt(1), 10);
        var initClaimed = /_CLAIMED$/.test(initState);
        // PHONE HOME ROWS (gameboard redesign, owner 2026-12-19): the TURN POINTER on the seat row whose turn it is, tinted with that seat's base aspect colour (the
        // health bar's --hb-c in the same row, as the table does). One per row, change-only writes. Rows are rebuilt on every poll, and this runs after each rebuild.
        var ptrs = document.querySelectorAll('#swuHomeStrips .swu-seat-row .swu-sr-ptr');
        for (var pi = 0; pi < ptrs.length; pi++) {
            var ptr = ptrs[pi], row = ptr.parentNode;
            var hb = row && row.querySelector('.swu-hb');
            var pc = hb && hb.style.getPropertyValue('--hb-c'); pc = pc ? pc.trim() : '';
            if (pc && ptr.style.getPropertyValue('--ptr-c') !== pc) ptr.style.setProperty('--ptr-c', pc);
            var pon = parseInt(ptr.getAttribute('data-seat'), 10) === turn && !!hb;
            if (ptr.classList.contains('is-on') !== pon) ptr.classList.toggle('is-on', pon);
        }
        var strips = document.querySelectorAll('#swuHomeStrips .swu-home-strip');
        for (var i = 0; i < strips.length; i++) {
            var strip  = strips[i];
            var seat   = parseInt(strip.getAttribute('data-seat'), 10);
            var active = !!seat && seat === turn;
            strip.classList.toggle('is-active-turn', active);
            var seatEl = strip.querySelector('.swu-mb-pills');
            if (!seatEl) continue;
            swuTwSeatPill(seatEl, 'swu-mb-turnpill', active, 'Turn', '');
            swuTwSeatPill(seatEl, 'swu-mb-initpill', !!seat && seat === initSeat,
                'Initiative',
                initClaimed ? 'Has the initiative (claimed this round)'
                            : 'Has the initiative (not yet claimed)');
            var ip = seatEl.querySelector('.swu-mb-initpill');
            if (ip) ip.classList.toggle('is-claimed', initClaimed);
        }
    }

    // Add/remove/update one pill on a tile's seat label. Kept as a helper so the two pills cannot
    // drift apart, and so a pill is only rebuilt when it has to be (a rebuild every poll would
    // restart its transition and make it flicker).
    function swuTwSeatPill(seatEl, cls, wanted, text, title) {
        var pill = seatEl.querySelector('.' + cls);
        if (wanted && !pill) {
            pill = document.createElement('span');
            pill.className = cls;
            pill.textContent = text;
            seatEl.appendChild(pill);
        } else if (!wanted && pill) {
            pill.remove();
            return;
        }
        if (pill && title && pill.title !== title) pill.title = title;
    }
    window.swuTwHighlightActiveSeat = swuTwHighlightActiveSeat;

    // ── Base status tabs — FORTIFIED (n) / ARRESTED (n) under each base ───────────────────────────
    // Replaces the base's old bottom-left corner badge: same count, same click/hover popup of the
    // attached Fortify upgrades, but labelled, so "this base is fortified" reads without decoding a
    // bare number in a corner.
    // ⚠ The popup is NOT reimplemented — it reuses Core/CounterRendering.js's contract exactly: an
    // element carrying a data-lineage-subcards JSON payload plus showLineageOverflowPopup /
    // hideLineageOverflowPopup. The art folder derivation is the fiddly part of that payload (bug #970
    // — deriving it from the app root 404s every image), so it is copied from there rather than
    // re-derived: window.assetImageFolder trimmed back to the shared SWU corpus root.
    // Click to open, click anywhere to dismiss — the same interaction as the discard pile, so every
    // panel on the board behaves one way. Replaced hover-to-open: a panel that appears while the
    // pointer is merely crossing a chip is easy to trigger by accident and impossible to dismiss
    // deliberately.
    function swuClickPanel(el) {
        if (typeof showLineageOverflowPopup !== 'function') return;
        showLineageOverflowPopup(el);
        // ⚠ Deferred by a tick: the click that OPENED the panel is still propagating, and a listener
        // registered synchronously would catch that very event and close it again immediately.
        setTimeout(function () {
            var off = function () {
                if (typeof hideLineageOverflowPopup === 'function') hideLineageOverflowPopup();
                document.removeEventListener('click', off, true);
            };
            // Capture phase, so a click on ANOTHER chip closes this panel before that chip opens its
            // own — otherwise the two would race and the second could be closed by the first's handler.
            document.addEventListener('click', off, true);
        }, 0);
    }
    window.swuClickPanel = swuClickPanel;

    function swuBaseArtRoot() {
        var f = (typeof window !== 'undefined' && window.assetImageFolder) ? String(window.assetImageFolder) : '';
        if (f.indexOf('AppCore/SWU/Images') !== -1) {
            return f.substring(f.indexOf('AppCore/SWU/Images')).replace(/\/(concat|WebpImages)\/?$/, '');
        }
        return (typeof AssetReflectionPath === 'function' && AssetReflectionPath())
            ? AssetReflectionPath()
            : ((typeof window !== 'undefined' && window.rootPath) ? String(window.rootPath).replace(/^\.\//, '') : '');
    }

    function swuRenderBaseTabs(which) {
        var box = document.getElementById(which + 'BaseTabs'); if (!box) return;
        var o = (typeof swuParseZoneCard === 'function') ? (swuParseZoneCard(window[which + 'BaseData'] || '') || {}) : {};
        var fort   = parseInt(o.UpgradeCount, 10) || 0;
        var arrest = parseInt(o.CaptiveCount, 10)  || 0;
        var html = '';
        if (fort > 0) {
            // ⚠ Put the UNDERSCORES BACK. swuParseZoneCard runs .replace(/_/g,' ') over the whole JSON
            // string — underscores are the transport's stand-in for spaces — so "HMW_081" arrives as
            // "HMW 081" and every popup image 404s (measured: naturalWidth 0 on all three). The main
            // card path (createCardHTML) parses WITHOUT that replace, which is why the old corner
            // badge never hit this. A CardID is SET_NNN, so the space is unambiguously the underscore.
            var ids = String(o.UpgradeCardIDs || '').split(',')
                        .map(function (t) { return t.trim().replace(/ /g, '_'); })
                        .filter(function (t) { return t !== ''; });
            var payload = encodeURIComponent(JSON.stringify({
                subcards: ids, folder: swuBaseArtRoot(), size: 150, title: 'Attached Upgrades'
            }));
            html += "<span class='swu-base-tab swu-base-tab-fort' tabindex='0'"
                 +  " title='Fortify upgrades attached to this base \u2014 click to see them'"
                 +  " data-lineage-subcards='" + payload + "'"
                 +  " onclick='event.stopPropagation(); swuClickPanel(this);'"
                 +  ">"
                 +  "Fortified <span class='swu-base-tab-n'>" + fort + "</span></span>";
        }
        if (arrest > 0) {
            // ⚠ The identities ARE shown: captured cards are OPEN INFORMATION to every player
            // (CR 1077.1 / 207.1). Facedown under the base is a placement, not secrecy.
            var cids = String(o.CaptiveCardIDs || '').split(',')
                        .map(function (t) { return t.trim().replace(/ /g, '_'); })
                        .filter(function (t) { return t !== ''; });
            var cAttrs = '';
            if (cids.length) {
                var cPayload = encodeURIComponent(JSON.stringify({
                    subcards: cids, folder: swuBaseArtRoot(), size: 150, title: 'Captured Units'
                }));
                cAttrs = " tabindex='0' data-lineage-subcards='" + cPayload + "'"
                       + " onclick='event.stopPropagation(); swuClickPanel(this);'"
                       + "";
            }
            html += "<span class='swu-base-tab swu-base-tab-arrest'" + cAttrs
                 +  " title='Units arrested and held under this base until the regroup phase'>"
                 +  "Arrested <span class='swu-base-tab-n'>" + arrest + "</span></span>";
        }
        if (box.innerHTML !== html) box.innerHTML = html;   // avoid restarting hover state every poll
    }

    // Full-size base health bars: fixed containers beside each base (#myBaseHealth / #theirBaseHealth,
    // the FORTIFIED-tabs pattern). While the base is the same card the bar is UPDATED IN PLACE, so the
    // fill's width transition runs; it is rebuilt only when the card changes.
    function swuHbApply(bar, baseObj) {
        var st = swuHbState(baseObj);
        if (!st) return;
        bar.style.setProperty('--hb-c', st.color);
        bar.setAttribute('title', st.title);
        bar.setAttribute('data-hb-to', String(st.pct));
        var f = bar.querySelector('.swu-hb-fill');
        if (f && f.style.width !== st.pct + '%') f.style.width = st.pct + '%';
    }
    function swuRenderBaseHealth(which) {
        swuHbSyncMotion();
        var box = document.getElementById(which + 'BaseHealth');
        if (!box) return;
        var o = (typeof swuParseZoneCard === 'function') ? swuParseZoneCard(window[which + 'BaseData'] || '') : null;
        var st = o ? swuHbState(o) : null;
        if (!st) { if (box.innerHTML !== '') box.innerHTML = ''; return; }
        var bar = box.querySelector('.swu-hb');
        if (bar && bar.getAttribute('data-hb-key') === st.key) swuHbApply(bar, o);
        else box.innerHTML = swuBaseHealthBar(o, 'full');
        swuHbWatch(which);
        // Size and place from the CARD ELEMENT (#myBase-0 / #theirBase-0), which is what the player sees.
        // ⚠ Not the <img>: the art is transform-scaled 1.1x inside the card, which clips it (overflow
        // hidden, 7px radius), so the img box overshoots the visible card by ~8px all round (measured 203px
        // vs 185px). The card also clips its damage token, so nothing pokes past it. ⚠ Wait for a LOADED
        // image: before that the card has no size (measuring early gave a 4px bar), and pollGlobals only
        // re-runs on data changes.
        var img = document.querySelector('#' + which + 'BaseSlot img');
        var card = document.getElementById(which + 'Base-0');
        if (!img || !card) return;
        if (!img.complete) {
            // Still loading. 'error' too: a base whose art fails (a preview card with no image yet) must
            // still get a placed bar, sized from the card element.
            if (!img.__hbOnLoad) {
                img.__hbOnLoad = true;
                var again = function () { swuRenderBaseHealth(which); };
                img.addEventListener('load', again, { once: true });
                img.addEventListener('error', again, { once: true });
            }
            return;
        }
        swuHbPlace(box, which, card);   // loaded, or failed (complete with no naturalWidth): place from the card
    }
    window.swuRenderBaseHealth = swuRenderBaseHealth;
    window.swuRenderBaseTabs = function (which) { swuRenderBaseTabs(which); };
    window.swuRenderBaseMaxHpPip = function (which) { swuRenderBaseMaxHpPip(which); };
    // Twin Suns house rule "Extra Base HP": the full-size base card's art prints its ORIGINAL HP (27), but the base
    // really has 37. The same blue HP pip the Home Panel tiles use goes over that printed corner, showing the max
    // (PrintedHP is already printed + bonus). Only while the rule is on — otherwise the printed number is right and
    // nothing is drawn, so every other game (and all of 2-player) is unchanged. Re-applied on every data change,
    // because the zone renderer rebuilds the card element.
    function swuRenderBaseMaxHpPip(which) {
        var card = document.getElementById(which + 'Base-0');
        if (!card) return;
        var pip = card.querySelector('.swu-basehp-pip');
        var extra = parseInt(((window.myActionsData || {}).extraBaseHp), 10) || 0;
        var o = (extra > 0 && typeof swuParseZoneCard === 'function') ? swuParseZoneCard(window[which + 'BaseData'] || '') : null;
        var hp = o ? parseInt(o.PrintedHP, 10) : NaN;
        if (!(extra > 0) || !isFinite(hp) || hp <= 0) { if (pip) pip.remove(); return; }
        if (!pip) {
            pip = document.createElement('span');
            pip.className = 'swu-basehp-pip';
            card.appendChild(pip);
        }
        if (pip.textContent !== String(hp)) pip.textContent = String(hp);
        pip.title = 'Base HP ' + hp;
        var w = card.getBoundingClientRect().width;
        if (w > 0) pip.style.fontSize = Math.max(9, Math.round(w * 0.06)) + 'px';
    }
    function swuHbPlace(box, which, card) {
        var ir = card.getBoundingClientRect();
        if (!ir.width) return;
        var w = Math.round(ir.width) + 'px';
        if (box.style.width !== w) box.style.width = w;
        if (getComputedStyle(box).position === 'absolute') {
            // Phone: above the card inside its cell, 3px clear of the card's top, centred on it.
            var host = box.offsetParent;
            if (!host) return;
            var hr = host.getBoundingClientRect();
            box.style.bottom = Math.round(hr.bottom - ir.top + 3) + 'px';
            box.style.left = Math.round(ir.left - hr.left + ir.width / 2) + 'px';
        } else {
            // Desktop: in flow on the midline side, 4px from the card's edge, lined up with its left edge.
            var pr = box.parentElement.getBoundingClientRect();
            box.style.marginLeft = Math.round(ir.left - pr.left) + 'px';
            box.style.marginRight = '0px';
            // Signed: the card's edge can sit inside or outside its slot depending on the layout.
            var sr = document.getElementById(which + 'BaseSlot').getBoundingClientRect();
            if (which === 'their') box.style.marginTop = Math.round(ir.bottom - sr.bottom + 4) + 'px';
            else box.style.marginBottom = Math.round(sr.top - ir.top + 4) + 'px';
        }
    }
    // Re-place when the slot's layout changes (window resize, the max-height:680px row layout, art swaps).
    var swuHbObserved = {};
    function swuHbWatch(which) {
        if (swuHbObserved[which] || typeof ResizeObserver !== 'function') return;
        var slot = document.getElementById(which + 'BaseSlot');
        if (!slot) return;
        swuHbObserved[which] = true;
        new ResizeObserver(function () { swuRenderBaseHealth(which); }).observe(slot);
    }

    // The end-game panel's minimise/restore control. Injected rather than shipped in markup because
    // #game-over-overlay is SHARED (Core), and this collapse behaviour is SWUSim's panel-not-takeover
    // treatment. Idempotent: called from the poll, so it survives the overlay being torn down and
    // rebuilt (replay Reset does exactly that — Core/MatchReplayClient.js).
    function swuEnsureEndGameToggle() {
        var ov = document.getElementById('game-over-overlay');
        if (!ov || !ov.classList.contains('active')) return;
        var btn = document.getElementById('swuEndGameToggle');
        if (!btn) {
            btn = document.createElement('button');
            btn.id = 'swuEndGameToggle';
            btn.type = 'button';
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                var o = document.getElementById('game-over-overlay'); if (!o) return;
                o.classList.toggle('is-minimized');
                swuSyncEndGameToggle();
            });
            ov.appendChild(btn);
        }
        swuSyncEndGameToggle();
    }
    function swuSyncEndGameToggle() {
        var ov = document.getElementById('game-over-overlay');
        var btn = document.getElementById('swuEndGameToggle');
        if (!ov || !btn) return;
        var min = ov.classList.contains('is-minimized');
        btn.textContent = min ? '+' : '\u2013';                      // + restore / – minimise
        btn.title       = min ? 'Restore the results panel' : 'Minimise the results panel';
        btn.setAttribute('aria-label', btn.title);
    }
    window.swuEnsureEndGameToggle = swuEnsureEndGameToggle;

    function refreshActionGlows() {
        // Read-only: on a board that isn't yours, apply NO action glows (blank the data). The deployed-
        // ghost reapply below reads the slot dataset (not this data), so it still runs correctly.
        var d = window.swuSpectating ? {} : (window.myActionsData || {});

        // Leader glow: per-index in Twin Suns (a seat can hold two leaders). Toggle .has-action on the
        // specific #myLeader-{i} card span using leaderAbilityByIndex/leaderDeployByIndex. Falls back to
        // the scalar keys (index 0) when the per-index arrays are absent (older payload / single leader).
        var abilityByIdx = d.leaderAbilityByIndex || {0: d.leaderAbility};
        var deployByIdx  = d.leaderDeployByIndex  || {0: d.leaderDeploy};
        var leaderSlot = document.getElementById('myLeaderSlot');
        if (leaderSlot) {
            var leaderCards = leaderSlot.querySelectorAll('[data-mzid^="myLeader-"]');
            for (var li = 0; li < leaderCards.length; li++) {
                var hasAct = !!(abilityByIdx[li] || deployByIdx[li]);
                leaderCards[li].classList.toggle('has-action', hasAct);
            }
        }

        var baseSlot = document.getElementById('myBaseSlot');
        if (baseSlot) {
            baseSlot.classList.toggle('has-action', !!d.baseEpic);
        }

        var resCount = document.getElementById('swuMyResCount');
        if (resCount) {
            resCount.classList.toggle('has-action', !!(d.smugglableResources && d.smugglableResources.length > 0));
        }

        var myDiscardSlot = document.getElementById('myDiscardSlot');
        if (myDiscardSlot) myDiscardSlot.classList.toggle('has-action',
            !!(d.playableDiscards && d.playableDiscards.length > 0));
        var theirDiscardSlot = document.getElementById('theirDiscardSlot');
        if (theirDiscardSlot) theirDiscardSlot.classList.toggle('has-action',
            !!(d.opponentPlayableDiscards && d.opponentPlayableDiscards.length > 0));

        // Reapply cached deployed flags to freshly-rendered leader spans (Task A4). The data setter runs
        // before the innerHTML populate, so the spans didn't exist yet when .is-deployed was computed.
        ['myLeaderSlot', 'theirLeaderSlot'].forEach(function (sid) {
            var s = document.getElementById(sid); if (!s || !s.dataset.leaderDeployedFlags) return;
            var f = s.dataset.leaderDeployedFlags.split(',');
            var pfx = (sid === 'theirLeaderSlot') ? 'theirLeader' : 'myLeader';
            for (var i = 0; i < f.length; i++) {
                var sp = document.getElementById(pfx + '-' + i);
                if (sp) sp.classList.toggle('is-deployed', f[i] === '1');
            }
        });
    }

    function refreshDiscardCardGlows() {
        var d = window.myActionsData || {};
        var mySlot = document.getElementById('myDiscardSlot');
        if (mySlot) {
            mySlot.querySelectorAll('.discard-playable').forEach(function(el) {
                el.classList.remove('discard-playable');
            });
            (d.playableDiscards || []).forEach(function(entry) {
                var el = document.getElementById('myDiscard-' + entry.idx);
                if (el) el.classList.add('discard-playable');
            });
        }
        var theirSlot = document.getElementById('theirDiscardSlot');
        if (theirSlot) {
            theirSlot.querySelectorAll('.discard-playable').forEach(function(el) {
                el.classList.remove('discard-playable');
            });
            (d.opponentPlayableDiscards || []).forEach(function(entry) {
                // Twin Suns: the entry names its pile's seat, so glow p{n}Discard-N. Without an owner
                // (2-player, and any pre-sweep payload) fall back to theirDiscard-N unchanged.
                var el = (entry.owner ? document.getElementById('p' + entry.owner + 'Discard-' + entry.idx) : null)
                      || document.getElementById('theirDiscard-' + entry.idx);
                if (el) el.classList.add('discard-playable');
            });
        }
        // The same cards inside an open discard POPUP — the only place a playable card that is not on
        // top of its pile is rendered (see setupDiscardClick). Matched by data-mzid, never by id: the
        // top card's id exists in BOTH the slot and the popup, so getElementById finds the slot copy.
        var popups = document.getElementById('popupContainer');
        if (popups) {
            popups.querySelectorAll('.discard-playable').forEach(function(el) {
                el.classList.remove('discard-playable');
            });
            var mark = function(mzid) {
                popups.querySelectorAll('[data-mzid="' + mzid + '"]').forEach(function(el) {
                    el.classList.add('discard-playable');
                });
            };
            (d.playableDiscards || []).forEach(function(entry) { mark('myDiscard-' + entry.idx); });
            // An opponent entry names its pile's seat. A Twin Suns seat popup is p{n}Discard; the
            // theirDiscard popup is the opponent currently in view, so it only takes that seat's entries
            // (2-player has no view seat and keeps the one opponent).
            var viewOpp = window.swuView && window.swuView.oppSeat ? parseInt(window.swuView.oppSeat, 10) : 0;
            (d.opponentPlayableDiscards || []).forEach(function(entry) {
                var owner = parseInt(entry.owner, 10) || 0;
                if (owner) mark('p' + owner + 'Discard-' + entry.idx);
                if (!owner || !viewOpp || owner === viewOpp) mark('theirDiscard-' + entry.idx);
            });
        }
    }

    // ── Leader deployed state intercept ───────────────────────────────────────
    // Intercept myLeaderData / theirLeaderData assignments to toggle .is-deployed
    // on the leader slots so the card ghosts when the leader is in the arena.
    function applyLeaderDeployedClass(slotId, dataStr) {
        var slot = document.getElementById(slotId); if (!slot) return;
        var prefix = (slotId === 'theirLeaderSlot') ? 'theirLeader' : 'myLeader';
        var raw = String(dataStr || '').trim();
        var parts = raw.length ? raw.split('<|>') : [];
        var flags = [];
        for (var i = 0; i < parts.length; i++) {
            var obj = swuParseZoneCard(parts[i] || '');
            // TWI_017 "Flipatine" flips IN PLACE (its "Deployed" is the flipped Villainy face, not a unit
            // deploy) — never ghost it. Match the RAW part, not obj.CardID — swuParseZoneCard runs
            // .replace(/_/g,' ') so obj.CardID reads "TWI 017"; the raw string keeps "TWI_017".
            var isFlipatine = (parts[i] || '').indexOf('TWI_017') !== -1;
            var dep = obj && (obj.Deployed === true || obj.Deployed === 'true' || parseInt(obj.Deployed, 10) === 1)
                      && !isFlipatine;
            flags.push(dep ? '1' : '0');
            var span = document.getElementById(prefix + '-' + i);
            if (span) span.classList.toggle('is-deployed', !!dep);
        }
        // Cache for a post-render reapply (the innerHTML populate runs after this setter fires).
        slot.dataset.leaderDeployedFlags = flags.join(',');
    }

    // ── Your-turn tab indicators: favicon dot + chime ──────────────────────────
    // Ported from SWUOnline, which swaps a whole ready.png/notReady.png favicon and plays
    // Assets/prioritySound.wav. Two deliberate differences:
    //   • NO idle state. SWUOnline shows a grey "not ready" dot; we leave the plain site favicon
    //     alone and only ADD a green dot on your turn, so the tab is quiet by default.
    //   • The dot is COMPOSITED at runtime onto whatever favicon the page already has, rather than
    //     shipping a second pre-dotted PNG. One asset to maintain, and it follows the site favicon
    //     automatically (it picked up the Petranaki icon with no extra work).

    function swuIsMyTurnValue(v) {
        // Always Two: your TEAM's turn (either board) — the same rule the board's controls use. Elsewhere: turn player === me.
        if (typeof window.SimViewerOwnsTurn === 'function') return window.SimViewerOwnsTurn(String(v == null ? '' : v).trim(), MY_PLAYER_ID);
        return String(v == null ? '' : v).trim() === String(MY_PLAYER_ID);
    }

    // Effective mute = the per-BROWSER choice when this browser has made one, else the ACCOUNT
    // default, else off. The browser layer is what lets a logged-OUT player mute at all.
    function swuSoundsMuted() {
        try {
            if (window.TCGSettings && typeof window.TCGSettings.get === 'function') {
                var local = window.TCGSettings.get('MuteSounds', { rootName: 'SWUSim', type: 'boolean', defaultValue: null });
                if (local === true || local === false) return local;
            }
        } catch (e) {}
        return window.SWU_ACCOUNT_MUTE === true;
    }
    window.swuSoundsMuted = swuSoundsMuted;

    // Write both layers. The browser layer always wins locally and is written first so the UI is
    // instant; the account write is fire-and-forget (a failed POST must not desync the checkbox).
    function swuSetSoundsMuted(muted) {
        try { if (window.TCGSettings) window.TCGSettings.set('MuteSounds', !!muted, { rootName: 'SWUSim', type: 'boolean' }); } catch (e) {}
        if (window.SWU_LOGGED_IN) {
            window.SWU_ACCOUNT_MUTE = !!muted;
            try {
                var body = 'action=set&mute=' + (muted ? '1' : '0');
                var x = new XMLHttpRequest();
                x.open('POST', swuAppBase() + 'SWUSim/PlayerSettingsApi.php', true);
                x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                x.send(body);
            } catch (e) {}
        }
    }
    window.swuSetSoundsMuted = swuSetSoundsMuted;

    function swuAppBase() {
        var p = location.pathname, i = p.indexOf('/TCGEngine/');
        return i >= 0 ? p.slice(0, i + 11) : '/TCGEngine/';
    }

    // "Set it in the browser, then log in, and it carries onto your profile." Only fires when the
    // ACCOUNT has no stored value (SWU_ACCOUNT_MUTE === null): an account that already has an
    // opinion must not be overwritten by whatever a shared or borrowed browser had set. The server
    // re-checks the same condition, so a racing second tab cannot double-promote.
    (function swuPromoteBrowserMuteOnLogin() {
        if (!window.SWU_LOGGED_IN || window.SWU_ACCOUNT_MUTE !== null) return;
        var local = null;
        try {
            if (window.TCGSettings) local = window.TCGSettings.get('MuteSounds', { rootName: 'SWUSim', type: 'boolean', defaultValue: null });
        } catch (e) {}
        if (local !== true && local !== false) return;   // nothing to carry over
        window.SWU_ACCOUNT_MUTE = local;
        try {
            var x = new XMLHttpRequest();
            x.open('POST', swuAppBase() + 'SWUSim/PlayerSettingsApi.php', true);
            x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            x.send('action=promote&mute=' + (local ? '1' : '0'));
        } catch (e) {}
    })();

    // "Turn off health bars" (owner request 2026-10-08). Same two layers as mute: the per-BROWSER choice
    // when this browser has made one (the only layer a logged-out player has), else the ACCOUNT value
    // (Profile → Game Settings), else off. Hides every base health bar; the Twin Suns HP badge stays.
    function swuHealthBarsHidden() {
        try {
            if (window.TCGSettings && typeof window.TCGSettings.get === 'function') {
                var local = window.TCGSettings.get('HideHealthBars', { rootName: 'SWUSim', type: 'boolean', defaultValue: null });
                if (local === true || local === false) return local;
            }
        } catch (e) {}
        return window.SWU_ACCOUNT_HIDE_HEALTH_BARS === true;
    }
    window.swuHealthBarsHidden = swuHealthBarsHidden;
    function swuApplyHealthBarVisibility() {
        if (document.body) document.body.classList.toggle('swu-hb-off', swuHealthBarsHidden());
    }
    window.swuApplyHealthBarVisibility = swuApplyHealthBarVisibility;
    // Write both layers (browser always; account when signed in), then apply at once.
    function swuSetHealthBarsHidden(hide) {
        try { if (window.TCGSettings) window.TCGSettings.set('HideHealthBars', !!hide, { rootName: 'SWUSim', type: 'boolean' }); } catch (e) {}
        if (window.SWU_LOGGED_IN) {
            window.SWU_ACCOUNT_HIDE_HEALTH_BARS = !!hide;
            try {
                var x = new XMLHttpRequest();
                x.open('POST', swuAppBase() + 'SWUSim/PlayerSettingsApi.php', true);
                x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                x.send('action=setHideHealthBars&hide=' + (hide ? '1' : '0'));
            } catch (e) {}
        }
        swuApplyHealthBarVisibility();
    }
    window.swuSetHealthBarsHidden = swuSetHealthBarsHidden;

    // "Home Panels Layout" (owner 2026-11-22). The server picks the layout BEFORE the page loads (SWUTableLayoutKind →
    // SWUTableHomePanelsPreferred), so the browser layer is a COOKIE, not TCGSettings' localStorage; the account layer follows when
    // signed in. Then the board reloads in the other layout. A choice still open on the board survives (it lives on the server).
    window.swuSetHomePanels = function (on) {
        try { document.cookie = 'swuHomePanels=' + (on ? '1' : '0') + '; path=/; max-age=31536000; SameSite=Lax'; } catch (e) {}
        var go = function () { location.reload(); };
        if (!window.SWU_LOGGED_IN) { go(); return; }
        try {
            var x = new XMLHttpRequest();
            x.open('POST', swuAppBase() + 'SWUSim/PlayerSettingsApi.php', true);
            x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            x.onloadend = go;   // the cookie alone decides this browser; wait only so the account is saved before leaving
            x.send('action=setHomePanels&on=' + (on ? '1' : '0'));
        } catch (e) { go(); }
    };

    // "Reduce board animations" (owner 2026-10-09). Per-BROWSER only, like Card motion: what it fixes is
    // the device's cost (fans / laggy animation on a weak or GPU-less machine), so a player can turn it on
    // for that laptop without changing their desktop. Default follows the OS reduced-motion preference.
    function swuBoardAnimationsReduced() {
        var osReduce = false;
        try { osReduce = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches); } catch (e) {}
        try {
            if (window.TCGSettings && typeof window.TCGSettings.get === 'function') {
                return window.TCGSettings.get('ReduceBoardAnimations', { rootName: 'SWUSim', type: 'boolean', defaultValue: osReduce }) === true;
            }
        } catch (e) {}
        return osReduce;
    }
    window.swuBoardAnimationsReduced = swuBoardAnimationsReduced;
    function swuApplyBoardAnimationPref() {
        if (document.body) document.body.classList.toggle('swu-board-calm', swuBoardAnimationsReduced());
    }
    window.swuApplyBoardAnimationPref = swuApplyBoardAnimationPref;
    swuApplyBoardAnimationPref();
    // Carry a logged-out browser choice onto the account at login — only onto an account that has never
    // set it (SWU_ACCOUNT_HIDE_HEALTH_BARS === null). The server re-checks, so two tabs can't double-promote.
    (function swuPromoteBrowserHealthBarsOnLogin() {
        if (!window.SWU_LOGGED_IN || window.SWU_ACCOUNT_HIDE_HEALTH_BARS !== null) return;
        var local = null;
        try {
            if (window.TCGSettings) local = window.TCGSettings.get('HideHealthBars', { rootName: 'SWUSim', type: 'boolean', defaultValue: null });
        } catch (e) {}
        if (local !== true && local !== false) return;
        window.SWU_ACCOUNT_HIDE_HEALTH_BARS = local;
        try {
            var x = new XMLHttpRequest();
            x.open('POST', swuAppBase() + 'SWUSim/PlayerSettingsApi.php', true);
            x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            x.send('action=promoteHideHealthBars&hide=' + (local ? '1' : '0'));
        } catch (e) {}
    })();

    // Composite a green dot onto the page's own favicon. Cached after the first successful draw:
    // the source image is same-origin, so the canvas stays untainted and toDataURL works.
    var _swuFavBase = null, _swuFavDotted = null, _swuFavCurrent = null;
    function swuFaviconLink() {
        // The Always Two table (SWUSim/AlwaysTwoTable.php): its first half owns the TAB — the table page's favicon, not its own frame's.
        var doc = document;
        if (window.SWUEmbed === 'a2') { try { if (window.top && window.top !== window && window.top.document) doc = window.top.document; } catch (e) {} }
        var l = doc.querySelector('link[rel="icon"], link[rel="shortcut icon"]');
        if (!l) { l = doc.createElement('link'); l.rel = 'icon'; doc.head.appendChild(l); }
        return l;
    }
    function swuBuildDottedFavicon(cb) {
        if (_swuFavDotted) return cb(_swuFavDotted);
        var link = swuFaviconLink();
        var src  = link.getAttribute('href');
        if (!src) return cb(null);
        if (_swuFavBase === null) _swuFavBase = src;
        var img = new Image();
        img.onload = function () {
            try {
                var S = 64, c = document.createElement('canvas');
                c.width = S; c.height = S;
                var g = c.getContext('2d');
                g.drawImage(img, 0, 0, S, S);
                // CENTRED and large: a tab favicon is painted at 16px, where a small corner badge is
                // easy to miss in a row of pinned tabs. Centring it and taking ~2/3 of the width makes
                // "it's your turn" readable at a glance without the player hunting for a corner — the
                // same call SWUOnline makes by swapping the whole icon, but keeping our artwork
                // visible around the ring instead of replacing it.
                // The dark ring is what keeps the green legible over a LIGHT favicon; the Petranaki
                // icon is dark, but this composites onto whatever the site favicon happens to be.
                var r = S * 0.33, cx = S / 2, cy = S / 2;
                g.beginPath(); g.arc(cx, cy, r + S * 0.055, 0, Math.PI * 2);
                g.fillStyle = 'rgba(0,0,0,0.65)'; g.fill();
                g.beginPath(); g.arc(cx, cy, r, 0, Math.PI * 2);
                g.fillStyle = '#3ad12a'; g.fill();
                _swuFavDotted = c.toDataURL('image/png');
                cb(_swuFavDotted);
            } catch (e) { cb(null); }   // tainted canvas / no 2d context: leave the favicon alone
        };
        img.onerror = function () { cb(null); };
        img.src = src;
    }
    function swuSetFaviconTurnDot(on) {
        if (window.SWUEmbed === 'a2side') return;   // the table's tab is the first half's to mark
        if (on === _swuFavCurrent) return;                 // idempotent: the poller calls this a lot
        if (on) {
            swuBuildDottedFavicon(function (url) {
                if (!url) return;
                _swuFavCurrent = true;
                swuFaviconLink().setAttribute('href', url);
            });
        } else {
            if (_swuFavBase) swuFaviconLink().setAttribute('href', _swuFavBase);
            _swuFavCurrent = false;
        }
    }

    function swuPlayTurnChime() {
        if (window.SWUEmbed === 'a2side') return;   // the Always Two table chimes once, from its first half
        if (swuSoundsMuted()) return;
        try {
            var a = document.getElementById('yourTurnSound');
            if (!a) return;
            a.currentTime = 0;
            var pr = a.play();
            // Browsers reject autoplay until the page has been interacted with. In a live game the
            // player has clicked long before their turn comes round, but swallow it either way —
            // an unhandled rejection here would surface as a console error every turn.
            if (pr && typeof pr.catch === 'function') pr.catch(function () {});
        } catch (e) {}
    }

    // Edge-triggered by the TurnPlayerData setter. `wasMine`/`isMine` is what keeps the chime to the
    // MOMENT the turn arrives rather than every poll tick while it stays yours.
    function swuOnTurnMaybeChanged(wasMine, isMine) {
        swuSetFaviconTurnDot(isMine);
        if (isMine && !wasMine) swuPlayTurnChime();
    }

    // Initial paint: the setter only fires on CHANGE, so a page that loads already on your turn
    // needs the dot stamped once here. No chime on load — arriving at a page is not the turn
    // arriving, and a sound the player did not cause is startling.
    if (document.readyState !== 'loading') swuSetFaviconTurnDot(swuIsMyTurnValue(window.TurnPlayerData));
    else document.addEventListener('DOMContentLoaded', function () {
        swuSetFaviconTurnDot(swuIsMyTurnValue(window.TurnPlayerData));
    });

    (function () {
        var _myLeaderInternal    = window.myLeaderData    || '';
        var _theirLeaderInternal = window.theirLeaderData || '';
        var _myBaseInternal      = window.myBaseData      || '';
        var _myResourcesInternal = window.myResourcesData || '';
        var _turnPlayerInternal  = window.TurnPlayerData  || '';
        var _phaseInternal       = window.CurrentPhaseData || '';
        Object.defineProperty(window, 'myLeaderData', {
            configurable: true,
            get: function () { return _myLeaderInternal; },
            set: function (v) { _myLeaderInternal = v; applyLeaderDeployedClass('myLeaderSlot', v); }
        });
        Object.defineProperty(window, 'theirLeaderData', {
            configurable: true,
            get: function () { return _theirLeaderInternal; },
            set: function (v) { _theirLeaderInternal = v; applyLeaderDeployedClass('theirLeaderSlot', v); }
        });
        Object.defineProperty(window, 'myBaseData', {
            configurable: true,
            get: function () { return _myBaseInternal; },
            set: function (v) { _myBaseInternal = v; }
        });
        Object.defineProperty(window, 'myResourcesData', {
            configurable: true,
            get: function () { return _myResourcesInternal; },
            set: function (v) { _myResourcesInternal = v; }
        });
        // The OPPONENT resource count badge (swuTheirResCount) otherwise refreshes ONLY via a
        // MutationObserver on the hidden theirResourcesSlot. But the opponent's resources are masked
        // (face-down '-') and collapsed by CardID, so their rendered markup is frequently byte-identical
        // across turns — ReplaceRenderedZoneHTML then skips the DOM update, the observer never fires, and
        // the count goes stale ("opponent resources not updating", while their OWN client — which is
        // data-driven — looks fine). Recompute the count straight from the data on every write, the way
        // parseResCountFromData already counts masked entries. (The observer stays as a harmless backup.)
        var _theirResourcesInternal = window.theirResourcesData || '';
        Object.defineProperty(window, 'theirResourcesData', {
            configurable: true,
            get: function () { return _theirResourcesInternal; },
            set: function (v) {
                _theirResourcesInternal = v;
                if (typeof updateResCounterFromData === 'function') {
                    updateResCounterFromData('theirResourcesData', 'swuTheirResCount');
                }
            }
        });
        Object.defineProperty(window, 'TurnPlayerData', {
            configurable: true,
            get: function () { return _turnPlayerInternal; },
            set: function (v) {
                var _wasMine = swuIsMyTurnValue(_turnPlayerInternal);
                _turnPlayerInternal = v;
                // The turn can move without any opponent mini-board changing, so the strips are not
                // necessarily re-rendered — repaint the active-seat marker from here too.
                if (typeof swuTwHighlightActiveSeat === 'function') swuTwHighlightActiveSeat();
                // Desktop 1v1 board's turn pointer (GameLayout.php defines it; absent on every other layout).
                if (typeof window.swuUpdateTurnPointer === 'function') window.swuUpdateTurnPointer();
                // ...and the tab indicators, for the same reason. swuOnTurnMaybeChanged is edge-
                // triggered on the was/is pair: the board polls continuously and re-assigns this
                // property with an UNCHANGED value on most ticks, so a level check would re-fire the
                // chime every few seconds for as long as it stayed your turn.
                swuOnTurnMaybeChanged(_wasMine, swuIsMyTurnValue(v));
            }
        });
        Object.defineProperty(window, 'CurrentPhaseData', {
            configurable: true,
            get: function () { return _phaseInternal; },
            set: function (v) { _phaseInternal = v; }
        });
        var _resGlowRafPending = false;
        var _myActionsInternal = {};
        Object.defineProperty(window, 'myActionsData', {
            configurable: true,
            get: function () { return _myActionsInternal; },
            set: function (v) {
                _myActionsInternal = (typeof v === 'string') ? (function(){ try { return JSON.parse(v); } catch(e) { return {}; } }()) : (v || {});
                refreshActionGlows();
                if (!_resGlowRafPending) {
                    _resGlowRafPending = true;
                    requestAnimationFrame(function() {
                        _resGlowRafPending = false;
                        refreshResourceCardGlows();
                        refreshDiscardCardGlows();
                        refreshUnitActionGlows();
                    });
                }
            }
        });
    })();

    // Re-render the game log whenever NextTurnRender assigns GameLogData.
    (function () {
        var _gameLogInternal = '';
        Object.defineProperty(window, 'GameLogData', {
            configurable: true,
            get: function () { return _gameLogInternal; },
            set: function (v) {
                _gameLogInternal = v || '';
                if (window.swuRenderGameLog) window.swuRenderGameLog();
            }
        });
    })();

    // ── Match-aware end-game menu ─────────────────────────────────────────────
    // The root SharedUI/MainMenu.php pointer renders whatever Sites/<ActiveSite>/ is set (SWUSim here);
    // there is NO MainMenu.php at the TCGEngine root, so the old './MainMenu.php' fallback 404'd.
    // ── One click, one action (owner, 2026-11-04) ──
    // A button that LEAVES the page fires once: a second click while the page is going does nothing (it used to post a
    // second leave / a second "returned to the lobby" line, or start a second navigation that aborts the first). A button
    // behind a confirm opens ONE dialog; Cancel re-arms it. Request buttons (Rematch, Quick Rematch, Request again) and
    // toggles (Bo1/Bo3) are deliberately not guarded — pressing them again is meaningful.
    function SWULeavePage() { if (window._swuLeavingPage) return false; window._swuLeavingPage = true; return true; }
    var _swuConfirmOnce = {};
    function SWUConfirmOnce(key, message, onConfirm, opts) {
        if (_swuConfirmOnce[key] || window._swuLeavingPage) return;
        _swuConfirmOnce[key] = 'asking';
        StyledConfirm(message, opts || {}).then(function (ok) {
            if (!ok) { delete _swuConfirmOnce[key]; return; }
            _swuConfirmOnce[key] = 'done';
            onConfirm();
        });
    }
    function SWUGoMainMenu() { if (!SWULeavePage()) return; SWUAnnounceLeave(); window.location.href = window.SWUMainMenuUrl || './SharedUI/MainMenu.php'; }
    // Tell the table this seat left, so whoever is still on the end-game screen knows whether chatting is
    // still worth it (owner request 2026-10-10). A BEACON, because the page is navigating away in the same
    // tick and an ordinary request would be cancelled. The server composes the text and dedupes per seat.
    function SWUAnnounceLeave() {
        var seat = parseInt(window.SWU_VIEWER_SEAT, 10);
        if (!(seat >= 1)) return;                          // spectators don't announce
        var gnEl = document.getElementById('gameName'), akEl = document.getElementById('authKey');
        if (!gnEl || !gnEl.value) return;
        var f = new FormData();
        f.append('gameName', gnEl.value);
        f.append('playerID', String(seat));
        f.append('authKey', akEl ? akEl.value : '');
        try {
            if (navigator.sendBeacon && navigator.sendBeacon('./SWUSim/AnnounceLeave.php', f)) return;
            fetch('./SWUSim/AnnounceLeave.php', { method: 'POST', body: f, keepalive: true }).catch(function(){});
        } catch (e) {}
    }
    function SWUReportBug() {
      // Close the gear settings overlay first — it sits at a much higher z-index than the shared bug
      // report modal (z-index 3001), so leaving it open renders the modal BEHIND it. Harmless no-op
      // for the end-of-game callers (the gear menu isn't open there).
      if (typeof swuCloseSettings === 'function') swuCloseSettings();
      if (typeof openBugReportModal === 'function') openBugReportModal();
    }
    // These are defined inside this IIFE but are also invoked from a LATER top-level <script> block
    // (SWUGearConcede) and from inline gear-menu onclick handlers — both resolve against global scope.
    // Without these window exports, `onclick="SWUReportBug()"` throws "SWUReportBug is not defined" and
    // SWUGearConcede's `typeof SWUGoMainMenu === 'function'` is false (so Return-to-Main-Menu never navigates).
    window.SWUGoMainMenu = SWUGoMainMenu;
    window.SWUReportBug  = SWUReportBug;
    // Block the current opponent. Server resolves who the opponent is and whether to forfeit
    // (an in-progress Bo3 set). The blocked player is never told — privacy invariant.
    function SWUBlockOpponent(opts) {
        opts = opts || {};
        var msg = opts.liveBo3
            ? "Block this player? You won't be able to play the next game in this set with them, and you'll be granted the loss."
            : "Block this player? You won't be matched with them again.";
        SWUConfirm(msg, function() {
            var gnEl = document.getElementById('gameName');
            var gn = gnEl ? gnEl.value : '';
            var x = new XMLHttpRequest();
            x.open('POST', '/TCGEngine/SWUSim/BlockedUsers.php', true);
            x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            x.onreadystatechange = function() {
                if (x.readyState === 4) {
                    var r = {}; try { r = JSON.parse(x.responseText); } catch (e) {}
                    if (r && r.forfeited) { SWUGoMainMenu(); }
                }
            };
            x.send('action=blockOpponent&gameName=' + encodeURIComponent(gn));
        }, { confirmLabel: 'Block', danger: true });
    }
    // A one-time report token. randomUUID needs a secure context; any 8-64 [A-Za-z0-9-] token works, so fall back to hex.
    function SWUNewReportToken() {
        return (window.crypto && typeof window.crypto.randomUUID === 'function') ? window.crypto.randomUUID()
            : (Date.now().toString(16) + Math.random().toString(16).slice(2) + Math.random().toString(16).slice(2));
    }
    // The Report half of Report/Block Player: one report per reporter per match, so a second report in the same
    // match comes back as a follow-up (SWUSim/SubmitPlayerReport.php). cb gets the endpoint's {success, message}.
    // ⚠ The caller keeps `tok` until the server confirms — a retry after a lost response must send the SAME token,
    // or it lands as a follow-up and burns one of the three (the bug-report modal keeps its token the same way).
    function SWUSubmitPlayerReport(note, tok, cb) {
        var gnEl = document.getElementById('gameName');
        var gn = gnEl ? gnEl.value : '';
        var x = new XMLHttpRequest();
        x.open('POST', '/TCGEngine/SWUSim/SubmitPlayerReport.php', true);
        x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        x.onreadystatechange = function() {
            if (x.readyState !== 4) return;
            var r = null; try { r = JSON.parse(x.responseText); } catch (e) {}
            cb(r && typeof r === 'object' ? r : { success: false, message: 'The report could not be sent. Please try again.' });
        };
        x.send('gameName=' + encodeURIComponent(gn) + '&note=' + encodeURIComponent(note) + '&clientToken=' + encodeURIComponent(tok));
    }
    // Collapsible "Report/Block Player" widget: collapsed header → expand shows the opponent's username and three
    // choices — Block (exactly the old Block button), Report, Report & Block. The two report choices open a short
    // note form; Report & Block files the report first, then runs the normal block (with its confirm).
    // Returns null when there's no logged-in opponent (the same rule for reporting as for blocking).
    function SWUBuildBlockPlayerWidget(opts) {
        opts = opts || {};
        var viewerSeat = window.SWU_VIEWER_SEAT;
        if (viewerSeat !== 1 && viewerSeat !== 2) {
            var pf = document.getElementById('playerID');
            viewerSeat = pf ? parseInt(pf.value || '', 10) : NaN;
        }
        if (viewerSeat !== 1 && viewerSeat !== 2) return null; // spectator / not seated
        // Only logged-in users may block (the server also enforces this).
        var myName = window.SWU_SEAT_USERNAMES ? window.SWU_SEAT_USERNAMES[String(viewerSeat)] : null;
        if (!myName) return null; // viewer not logged in → can't block
        var oppSeat = (viewerSeat === 1) ? 2 : 1;
        var oppName = window.SWU_SEAT_USERNAMES ? window.SWU_SEAT_USERNAMES[String(oppSeat)] : null;
        if (!oppName) return null; // opponent anonymous / unknown → nothing to block
        // Report is 1v1 only (the server refuses a 3-4 seat table too). At a Twin Suns table the widget stays exactly
        // the old Block Player — Block's behaviour must not change here.
        var canReport = Object.keys(window.SWU_SEAT_DISPLAY_NAMES || {}).length <= 2;
        var title = canReport ? 'Report/Block Player' : 'Block Player';
        var wrap = document.createElement('div'); wrap.className = 'swu-blockplayer';
        var head = document.createElement('button'); head.type = 'button';
        head.className = 'swu-blockplayer-head'; head.textContent = title + ' ▸';
        var body = document.createElement('div'); body.className = 'swu-blockplayer-body'; body.style.display = 'none';
        var nameEl = document.createElement('span'); nameEl.className = 'swu-blockplayer-name'; nameEl.textContent = oppName;
        var actions = document.createElement('div'); actions.className = 'swu-blockplayer-actions';
        var mkBtn = function(label, extraCls) {
            var b = document.createElement('button'); b.type = 'button';
            b.className = 'swu-blockplayer-btn' + (extraCls ? ' ' + extraCls : ''); b.textContent = label;
            actions.appendChild(b); return b;
        };
        var btn = mkBtn('Block');
        var reportBtn = canReport ? mkBtn('Report', 'swu-reportplayer-btn') : document.createElement('button');
        var bothBtn = canReport ? mkBtn('Report & Block', 'swu-reportplayer-btn') : document.createElement('button');
        btn.onclick = function() { SWUBlockOpponent({ liveBo3: !!opts.liveBo3 }); wrap.style.display = 'none'; };
        // The note form, shared by Report and Report & Block. mode remembers which one opened it.
        var form = document.createElement('div'); form.className = 'swu-report-form'; form.style.display = 'none';
        var note = document.createElement('textarea'); note.className = 'swu-report-note';
        note.maxLength = 1000; note.setAttribute('maxlength', '1000'); note.placeholder = 'What happened?'; note.rows = 3;
        var submit = document.createElement('button'); submit.type = 'button';
        submit.className = 'swu-blockplayer-btn swu-report-submit'; submit.textContent = 'Submit';
        var msg = document.createElement('div'); msg.className = 'swu-report-msg'; msg.setAttribute('role', 'status');
        form.appendChild(note); form.appendChild(submit);
        var mode = 'report';
        var formToken = null;   // one per report: kept across retries, replaced only after the server accepts
        var openForm = function(m) { mode = m; form.style.display = 'flex'; msg.textContent = ''; if (!formToken) formToken = SWUNewReportToken(); note.focus(); };
        reportBtn.onclick = function() { openForm('report'); };
        bothBtn.onclick = function() { openForm('both'); };
        submit.onclick = function() {
            submit.disabled = true; msg.textContent = 'Sending…';
            if (!formToken) formToken = SWUNewReportToken();
            SWUSubmitPlayerReport(note.value, formToken, function(r) {
                msg.textContent = r.message || (r.success ? 'Reported. A moderator will review it.' : 'The report could not be sent. Please try again.');
                if (!r.success) { submit.disabled = false; return; }
                formToken = null;
                form.style.display = 'none'; note.value = ''; submit.disabled = false;
                if (mode === 'both') SWUBlockOpponent({ liveBo3: !!opts.liveBo3 });
            });
        };
        head.onclick = function() {
            var open = body.style.display !== 'none';
            body.style.display = open ? 'none' : 'flex';
            head.textContent = title + (open ? ' ▸' : ' ▾');
        };
        body.appendChild(nameEl); body.appendChild(actions); body.appendChild(form); body.appendChild(msg);
        wrap.appendChild(head); wrap.appendChild(body);
        return wrap;
    }
    window.SWUBuildBlockPlayerWidget = SWUBuildBlockPlayerWidget;
    function SWUGoSideboard(info) {
        if (!SWULeavePage()) return;
        var pid = document.getElementById('playerID').value;
        var ak = document.getElementById('authKey').value;
        if (!info || !info.matchId) { window.location.reload(); return; }
        var u = new URL(window.location.origin + window.location.pathname.replace(/NextTurn\.php$/, 'SWUSim/Sideboard.php'));
        u.searchParams.set('matchId', info.matchId);
        u.searchParams.set('playerID', pid);
        u.searchParams.set('authKey', ak);
        window.location.replace(u.toString());
    }
    // Convert-to-Bo3 button label/disabled for the current mutual-confirmation state.
    // Same click handler in every enabled state (input 10012 both requests and accepts).
    function SWUConvertButtonState(info) {
        var mine = info && info.convertRequestedByMe, opp = info && info.convertRequestedByOpp;
        if (mine && !opp) return { label:'Waiting on opponent to confirm…', disabled:true };
        if (opp && !mine) return { label:'Confirm Convert to Best of 3', disabled:false };
        return { label:'Convert to Best of 3', disabled:false };
    }
    function SWUUpdateConvertButton(info) {
        var btn = document.getElementById('swu-convert-btn');
        if (!btn) return;
        var cv = SWUConvertButtonState(info);
        btn.textContent = cv.label;
        btn.disabled = !!cv.disabled;
    }
    // ── Twin Suns table rematch ──────────────────────────────────────────────────────────────────────
    // tr = EndGameInfo.tableRematch: {mine, quick:{votes,needed,blocked}, room:{…}, left, names, starting, result}.
    function SWUTableRematchButtonState(tr, kind) {
        var v = tr[kind] || { votes: [], needed: [], blocked: false };
        var base = kind === 'quick' ? 'Quick Rematch' : 'Rematch';
        if (tr.starting || tr.result) return { label: (tr.mine === kind || (tr.result && tr.result.kind === kind)) ? 'Starting…' : base, disabled: true };
        if (v.blocked) {
            var who = (tr.left || []).map(function (s) { return (tr.names || {})[s] || ('Player ' + s); });
            return { label: base + (kind === 'quick' && who.length ? ' — ' + who.join(', ') + ' left' : ''), disabled: true };
        }
        var tally = ' (' + v.votes.length + '/' + v.needed.length + ')';
        return { label: (tr.mine === kind ? '✓ ' : '') + base + tally, disabled: false, pressed: tr.mine === kind };
    }
    // "Waiting for …" under the buttons: who the vote you are in still needs.
    function SWUTableRematchStatus(tr) {
        if (tr.result && tr.result.kind === 'room' && tr.result.joinInvite) return 'Your table started a new room.';
        if (tr.starting || tr.result) return 'Starting the rematch…';
        if (!tr.mine) return 'Rematch needs everyone at the table to agree.';
        var v = tr[tr.mine] || { votes: [], needed: [] };
        var waiting = v.needed.filter(function (s) { return v.votes.indexOf(s) === -1; })
                              .map(function (s) { return (tr.names || {})[s] || ('Player ' + s); });
        return waiting.length ? 'Waiting for ' + waiting.join(', ') : 'Starting the rematch…';
    }
    function SWUUpdateTableRematch(info) {
        var tr = info && info.tableRematch;
        if (!tr) return;
        if (tr.result && SWUTableRematchFollow(tr.result)) return;
        ['quick', 'room'].forEach(function (kind) {
            var btn = document.getElementById(kind === 'quick' ? 'swu-tr-quick' : 'swu-tr-room');
            if (!btn) return;
            var st = SWUTableRematchButtonState(tr, kind);
            btn.textContent = st.label;
            btn.disabled = !!st.disabled;
            btn.setAttribute('aria-pressed', st.pressed ? 'true' : 'false');
        });
        var row = document.getElementById('game-over-buttons');
        var line = document.getElementById('swu-tr-status');
        if (!line && row) {
            line = document.createElement('div');
            line.id = 'swu-tr-status';
            line.className = 'swu-tr-status';
            // INSIDE the buttons row: any other overlay child is forced into the buttons grid area (see the
            // #game-over-overlay > *:not(...) rule) and would sit on top of the buttons.
            row.appendChild(line);
        }
        if (line) {
            line.textContent = SWUTableRematchStatus(tr);
            if (tr.result && tr.result.kind === 'room' && tr.result.joinInvite) {
                var join = document.createElement('button');
                join.className = 'btn';
                join.id = 'swu-tr-join';
                join.textContent = 'Join their room';
                join.onclick = function () { window.location.href = './SharedUI/WaitingRoom.php?invite=' + encodeURIComponent(tr.result.joinInvite); };
                line.appendChild(document.createTextNode(' '));
                line.appendChild(join);
            }
        }
    }
    // Move this page to the rematch. Returns true when it navigates.
    function SWUTableRematchFollow(res) {
        if (window._swuTableRematchGone) return true;
        var pid = document.getElementById('playerID').value;
        var ak = document.getElementById('authKey').value;
        if (res.kind === 'quick' && res.gameName) {
            window._swuTableRematchGone = true;
            // Same seat, same key (the rematch match keeps every seat's key) — the cookie keeps a later rejoin working.
            try { document.cookie = 'lastAuthKey=' + encodeURIComponent(ak) + '; max-age=' + (30*24*60*60) + '; path=/; SameSite=Lax'; } catch (e) {}
            window.location = './NextTurn.php?gameName=' + encodeURIComponent(res.gameName) + '&playerID=' + encodeURIComponent(pid) + '&folderPath=SWUSim';
            return true;
        }
        if (res.kind === 'room' && res.lobbyID && res.authKey) {
            window._swuTableRematchGone = true;
            // The waiting room reads its seat key from localStorage (never the URL) — the same handoff the menu uses.
            try { localStorage.setItem('tcg:lobbyAuth:' + res.lobbyID, JSON.stringify({ authKey: res.authKey, ts: Date.now() })); } catch (e) {}
            window.location = './SharedUI/WaitingRoom.php?lobby=' + encodeURIComponent(res.lobbyID);
            return true;
        }
        return false;
    }
    function SWUTableRematchVote(kind) {
        var f = new FormData();
        f.append('gameName', document.getElementById('gameName').value);
        f.append('playerID', document.getElementById('playerID').value);
        f.append('authKey', document.getElementById('authKey').value);
        f.append('choice', kind);
        fetch('./SWUSim/TableRematchVote.php', { method: 'POST', body: f })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (j && j.tableRematch) SWUUpdateTableRematch({ tableRematch: j.tableRematch });
                if (j && !j.success && j.message && typeof StyledAlert === 'function') StyledAlert(j.message);
            }).catch(function () {});
    }
    // ── 1v1 end screen: Return to Lobby / Requeue, and Rematch / Quick Rematch / Convert as requests ────────────────
    // docs/superpowers/specs/2026-10-30-persistent-lobby-rematch-design.md. The state is EndGameInfo.endScreen
    // ({incoming, outgoing, declined, opponentWent, kinds, result}); every write goes through SWUSim/EndScreenAction.php.
    var SWU_END_KIND_LABEL = { rematch: 'Rematch', quick: 'Quick Rematch', convert: 'Convert to Best of 3' };
    var SWU_END_KIND_BTN = { rematch: 'swu-end-rematch', quick: 'swu-end-quick', convert: 'swu-end-convert' };
    // The opponent in a sentence: their username, else "Player N" — the game log's rule (AnnounceLeave.php); the
    // match's "Guest PN" placeholder reads oddly mid-sentence.
    function SWUEndOppName(info) {
        var pid = parseInt(document.getElementById('playerID').value, 10);
        var opp = pid === 1 ? 2 : 1;
        var n = info && info.winnerNames && info.winnerNames[String(opp)];
        return (typeof n === 'string' && n !== '' && n !== 'Guest P' + opp) ? n : 'Player ' + opp;
    }
    function SWUEndScreenPost(action, extra) {
        var f = new FormData();
        f.append('gameName', document.getElementById('gameName').value);
        f.append('playerID', document.getElementById('playerID').value);
        f.append('authKey', document.getElementById('authKey').value);
        f.append('action', action);
        Object.keys(extra || {}).forEach(function (k) { f.append(k, extra[k]); });
        return fetch('./SWUSim/EndScreenAction.php', { method: 'POST', body: f }).then(function (r) { return r.json(); });
    }
    function SWUEndStatus(text) {
        var row = document.getElementById('game-over-buttons');
        var line = document.getElementById('swu-end-status');
        if (!line && row) {
            line = document.createElement('div');
            line.id = 'swu-end-status';
            line.className = 'swu-tr-status';   // the Twin Suns status line's look; INSIDE the buttons row (grid areas)
            row.appendChild(line);
        }
        if (line) { line.textContent = text || ''; line.style.display = text ? '' : 'none'; }
    }
    // An action's answer: follow a room hand-off, else refresh from the endScreen it carries, and say any refusal.
    function SWUEndHandle(j, info) {
        if (!j) return;
        if (j.go && j.go.kind === 'room') { SWUTableRematchFollow({ kind: 'room', lobbyID: j.go.lobbyID, authKey: j.go.authKey }); return; }
        if (j.endScreen) SWUUpdateEndScreen({ endScreen: j.endScreen, winnerNames: info && info.winnerNames, origin: info && info.origin, seriesOver: true });
        if (!j.success && j.message) SWUEndStatus(j.message);
    }
    function SWUEndRequest(kind, info) {
        var extra = { kind: kind };
        if (kind === 'quick') extra.bestOf = String(window._swuEndQuickBestOf);
        SWUEndScreenPost('request', extra).then(function (j) { SWUEndHandle(j, info); }).catch(function () { SWUEndStatus('Could not reach the server — try again.'); });
    }
    function SWUEndScreenButtons(info) {
        var b = [];
        // The Quick Rematch length starts at the length just played (after a Bo3, Bo3 — as it always has); a rebuild of
        // this same menu keeps whatever the player picked since.
        if (window._swuEndQuickBestOf !== 1 && window._swuEndQuickBestOf !== 3) window._swuEndQuickBestOf = info.bestOf === 3 ? 3 : 1;
        if (info.origin === 'room') {
            b.push({ id: 'swu-end-lobby', label: 'Return to Lobby', onClick: function (ev) {
                var btn = ev && ev.currentTarget; if (btn) btn.disabled = true;
                // Stays disabled when it leads into the room: re-enabled only if the return did not happen.
                SWUEndScreenPost('lobby').then(function (j) { if (btn && !(j && j.go)) btn.disabled = false; SWUEndHandle(j, info); })
                    .catch(function () { if (btn) btn.disabled = false; SWUEndStatus('Could not reach the server — try again.'); });
            } });
        } else if (info.origin === 'public' && info.requeue) {
            b.push({ id: 'swu-end-requeue', label: 'Requeue', onClick: function (ev) { SWUEndRequeue(info, ev && ev.currentTarget); } });
        }
        if (!info.rated) {
            b.push({ id: SWU_END_KIND_BTN.rematch, label: SWU_END_KIND_LABEL.rematch, onClick: function () { SWUEndRequest('rematch', info); } });
            b.push({ id: SWU_END_KIND_BTN.quick, label: SWU_END_KIND_LABEL.quick, onClick: function () { SWUEndRequest('quick', info); } });
            // The Quick Rematch length (call 12): the requester picks it, and the pop-up states it.
            b.push({ id: 'swu-bestof-btn', label: 'Bo' + window._swuEndQuickBestOf, onClick: function (ev) {
                window._swuEndQuickBestOf = window._swuEndQuickBestOf === 3 ? 1 : 3; ev.target.textContent = 'Bo' + window._swuEndQuickBestOf; } });
            b.push({ id: SWU_END_KIND_BTN.convert, label: SWU_END_KIND_LABEL.convert, onClick: function () { SWUEndRequest('convert', info); } });
        }
        b.push({ label: 'Return to Main Menu', onClick: SWUGoMainMenu });
        // Draw the request state once the row exists (ShowGameOver builds it from these specs).
        setTimeout(function () { SWUUpdateEndScreen(info); }, 0);
        return b;
    }
    // Requeue: rejoin the public queue this match came from, with this seat's deck. A refusal (the rated queue's
    // abandon cooldown, a deck no longer legal) stays on the end screen and says why (call 9).
    function SWUEndRequeue(info, btn) {
        if (window._swuRequeueing) return;
        window._swuRequeueing = true;
        if (btn) { btn.disabled = true; btn.textContent = 'Requeueing…'; }
        var rq = info.requeue || {};
        var f = new FormData();
        f.append('rootName', 'SWUSim');
        f.append('format', rq.format || 'premier');
        f.append('queueType', rq.queueType || 'bo1');
        f.append('deckLink', rq.deckLink || '');
        f.append('preconstructedDeck', '');
        f.append('game_type', '');
        var undo = function (msg) { window._swuRequeueing = false; if (btn) { btn.disabled = false; btn.textContent = 'Requeue'; } SWUEndStatus(msg); };
        fetch('./APIs/Lobbies/JoinQueue.php', { method: 'POST', body: f })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j || !j.success) { undo((j && j.message) || 'Could not join the queue.'); return; }
                SWUEndScreenPost('requeue').catch(function () {}).then(function () {
                    if (j.ready && j.gameName) {
                        try { document.cookie = 'lastAuthKey=' + encodeURIComponent(j.authKey) + '; max-age=' + (30*24*60*60) + '; path=/; SameSite=Lax'; } catch (e) {}
                        window.location = './NextTurn.php?gameName=' + encodeURIComponent(j.gameName) + '&playerID=' + encodeURIComponent(j.playerID) + '&folderPath=SWUSim';
                        return;
                    }
                    // Still waiting: the main menu owns the waiting pop-up and its poll; hand the seat over.
                    try {
                        sessionStorage.setItem('swu:queueWait', JSON.stringify({ lobbyID: j.lobbyID, playerID: j.playerID, authKey: j.authKey,
                            submission: { deckLink: rq.deckLink || '', gameType: '', preconstructedDeck: '', format: rq.format || 'premier', queueType: rq.queueType || 'bo1' } }));
                    } catch (e) {}
                    window.location.href = window.SWUMainMenuUrl || './SharedUI/MainMenu.php';
                });
            })
            .catch(function () { undo('Could not reach the server — try again.'); });
    }
    // The opponent's request, as a pop-up — shown once per request id.
    function SWUShowEndRequestPopup(incoming, info) {
        window._swuEndReqShown = window._swuEndReqShown || {};
        if (window._swuEndReqShown[incoming.id]) return;
        window._swuEndReqShown[incoming.id] = true;
        var old = document.getElementById('swu-end-request-modal');
        if (old) old.remove();
        var opp = SWUEndOppName(info);
        var title = incoming.kind === 'quick' ? opp + ' wants a Quick Rematch, Best of ' + (incoming.bestOf === 3 ? 3 : 1)
                  : incoming.kind === 'convert' ? opp + ' wants to convert to Best of 3'
                  : opp + ' wants a rematch';
        var acceptLabel = incoming.kind !== 'rematch' ? 'Accept'
                        : (info.origin === 'room' ? 'Accept and Return to Lobby' : 'Accept and Go to Lobby');
        var overlay = document.createElement('div');
        overlay.id = 'swu-end-request-modal';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,0.55);z-index:10050;display:flex;align-items:center;justify-content:center;padding:16px;box-sizing:border-box;';
        var modal = document.createElement('div');
        modal.style.cssText = 'background:var(--surface-raised,#0D1B2A);border:1px solid var(--border,transparent);padding:28px 24px;border-radius:var(--radius,10px);box-shadow:0 0 24px #0009;backdrop-filter:blur(10px) saturate(110%);-webkit-backdrop-filter:blur(10px) saturate(110%);text-align:center;width:min(100%,420px);box-sizing:border-box;';
        var msg = document.createElement('div');
        msg.style.cssText = 'font-size:17px;color:var(--text,#fff);margin-bottom:20px;';
        msg.textContent = title;
        var row = document.createElement('div');
        row.style.cssText = 'display:flex;flex-wrap:wrap;gap:10px;justify-content:center;';
        var answer = function (accept) {
            overlay.remove();
            SWUEndScreenPost('answer', { id: incoming.id, accept: accept ? '1' : '0' }).then(function (j) { SWUEndHandle(j, info); })
                .catch(function () { SWUEndStatus('Could not reach the server — try again.'); });
        };
        var yes = document.createElement('button');
        yes.className = 'btn btn-primary';
        yes.textContent = acceptLabel;
        yes.onclick = function () { answer(true); };
        var no = document.createElement('button');
        no.className = 'btn';
        no.textContent = 'Decline';
        no.onclick = function () { answer(false); };
        row.appendChild(yes); row.appendChild(no);
        modal.appendChild(msg); modal.appendChild(row);
        overlay.appendChild(modal);
        document.body.appendChild(overlay);
        try { yes.focus(); } catch (e) {}
    }
    // Draw the request state onto the end screen: which request buttons show and their labels, the status line, the
    // pop-up for a new request, and following an agreed Rematch into the room.
    function SWUUpdateEndScreen(info) {
        var es = info && info.endScreen;
        if (!es) return;
        if (es.result && es.result.kind === 'room' && es.result.authKey) { SWUTableRematchFollow(es.result); return; }
        var kinds = es.kinds || [];
        Object.keys(SWU_END_KIND_BTN).forEach(function (kind) {
            var btn = document.getElementById(SWU_END_KIND_BTN[kind]);
            if (!btn) return;
            btn.style.display = kinds.indexOf(kind) === -1 ? 'none' : '';
            var mine = es.outgoing && es.outgoing.kind === kind;
            btn.disabled = !!(mine && es.outgoing.repeatIn > 0);
            btn.textContent = !mine ? SWU_END_KIND_LABEL[kind]
                            : (es.outgoing.repeatIn > 0 ? SWU_END_KIND_LABEL[kind] + ' requested…' : 'Request again');
        });
        var bo = document.getElementById('swu-bestof-btn');
        if (bo) bo.style.display = kinds.indexOf('quick') === -1 ? 'none' : '';
        if (es.incoming && kinds.length) SWUShowEndRequestPopup(es.incoming, info);
        else { var stale = document.getElementById('swu-end-request-modal'); if (stale && !es.incoming) stale.remove(); }
        var opp = SWUEndOppName(info);
        var went = { lobby: ' returned to the lobby.', requeue: ' requeued.', menu: ' returned to the menu.', gone: ' left.' }[es.opponentWent];
        SWUEndStatus(went ? opp + went
            : (es.result && es.result.kind === 'failed') ? (es.result.message || 'That could not start — try again.')
            : es.declined ? opp + ' declined.'
            : es.outgoing ? 'Waiting for ' + opp + ' to answer…'
            : '');
    }

    // While the end-game menu is open and the match is still convertible, poll for the opponent's
    // convert request so the button updates without an alert. Once both confirm, the match leaves
    // the convertible state (→ Bo3 sideboarding): rebuild the menu so it shows the Bo3 options.
    function SWUStartEndGamePoll(gn, pid, ak) {
        if (window._swuEndGamePollTimer) return;
        window._swuEndGamePollTimer = setInterval(function () {
            if (!document.getElementById('game-over-overlay')) {
                clearInterval(window._swuEndGamePollTimer); window._swuEndGamePollTimer = null; return;
            }
            // poll=1: no stats table (only the first load draws it, and it is most of the payload).
            fetch('./SWUSim/EndGameInfo.php?gameName=' + encodeURIComponent(gn) + '&playerID=' + encodeURIComponent(pid) + '&authKey=' + encodeURIComponent(ak) + '&poll=1')
                .then(function(r){ return r.json(); }).then(function(info){
                    if (!info || !info.isMatch) return;
                    // Between games of a live Bo3: wait for the series to end, then redraw as the finished match. Checked
                    // first — mid-series, the 1v1 branch below would read "not over" as an accepted Convert and rebuild forever.
                    if (window._swuEndMenuLiveSeries) {
                        if (info.seriesOver) SWURebuildEndMenuForFinishedSeries();
                        return;
                    }
                    if (info.tableRematch) { if (!info.isSpectator) SWUUpdateTableRematch(info); return; }   // Twin Suns: the table vote
                    if (info.endScreen) {
                        // 1v1: requests, pop-ups, where the opponent went. An accepted Convert turns the match back into a
                        // live Bo3 (series no longer over): rebuild the menu for it, as below.
                        if (!info.seriesOver) {
                            clearInterval(window._swuEndGamePollTimer); window._swuEndGamePollTimer = null;
                            var ov1 = document.getElementById('game-over-overlay'); if (ov1) ov1.remove();
                            var md = document.getElementById('swu-end-request-modal'); if (md) md.remove();
                            if (typeof SWUShowEndGameMenu === 'function') SWUShowEndGameMenu();
                            return;
                        }
                        SWUUpdateEndScreen(info);
                        return;
                    }
                    if (!info.convertible) { // both confirmed → rebuild for the new (Bo3) match shape
                        clearInterval(window._swuEndGamePollTimer); window._swuEndGamePollTimer = null;
                        var ov = document.getElementById('game-over-overlay'); if (ov) ov.remove();
                        if (typeof SWUShowEndGameMenu === 'function') SWUShowEndGameMenu();
                        return;
                    }
                    SWUUpdateConvertButton(info);
                }).catch(function(){});
        }, 2500);
    }
    // The between-games menu of a live Bo3 when the series ends under it (a forfeit, by either seat): its buttons were
    // "Go to Next Game" / "Forfeit", which no longer apply. Redraw it from the finished match.
    function SWURebuildEndMenuForFinishedSeries() {
        window._swuEndMenuLiveSeries = false;
        if (window._swuEndGamePollTimer) { clearInterval(window._swuEndGamePollTimer); window._swuEndGamePollTimer = null; }
        var ov = document.getElementById('game-over-overlay'); if (ov) ov.remove();
        if (typeof SWUShowEndGameMenu === 'function') SWUShowEndGameMenu();
    }
    function SWUGoHighGroundRoom(info) {
        if (!SWULeavePage()) return;   // the button and the auto-return timer both lead here
        window.location.replace('SharedUI/WaitingRoom.php?lobby=' + encodeURIComponent(info.roomId));
    }
    function SWUHighGroundAutoReturn(info) {
        if (window._swuHgReturnArmed) return;
        window._swuHgReturnArmed = true;
        setTimeout(function () { SWUGoHighGroundRoom(info); }, 8000);
    }
    function SWUBuildEndGameButtons(info) {
        var b = [];
        var mid = info && info.isMatch;
        var bestOf = info ? info.bestOf : 1;
        var seriesOver = info ? info.seriesOver : true;
        var spectator = info ? info.isSpectator : false;
        var multiSeat = !!(info && info.seatCount > 2);
        // SWUSim High Ground: a hill match ends back in its room — one way out, for players and watchers alike, and it goes
        // by itself after a few seconds (spec: "everyone returns to the room automatically"). Mid-Bo3, players still
        // sideboard as usual below; watchers simply wait for the next game.
        if (info && info.origin === 'highground' && !info.roomId) { try { info.roomId = localStorage.getItem('tcg:hg:lastRoom') || ''; } catch (e) {} }
        if (info && info.origin === 'highground' && info.roomId && (seriesOver || spectator)) {
            if (seriesOver) SWUHighGroundAutoReturn(info);
            b.push({label:'Back to the room', onClick:function(){ SWUGoHighGroundRoom(info); }});
            b.push({label:'Report Bug', onClick: SWUReportBug});
            return b;
        }
        // SWUSim Limited: the event's match also ends back in its room, where the result is shown. Mid-Bo3, players go on
        // to the between-games builder below (Sideboard.php sends a Limited match there).
        if (info && info.origin === 'limited' && info.roomId && seriesOver && !spectator) {
            SWUHighGroundAutoReturn(info);
            b.push({label:'Back to the room', onClick:function(){ SWUGoHighGroundRoom(info); }});
            b.push({label:'Report Bug', onClick: SWUReportBug});
            return b;
        }
        if (spectator || !mid) {
            b.push({label:'Return to Main Menu', onClick: SWUGoMainMenu});
            // Arenabot (spec 2026-09-23 §3): one click into a fresh game with the same two decks, the
            // same Play Style and the same card pool — how a 100-game data session is survivable.
            //
            // ⚠ This REPLACES 'Quick Rematch' here, which cannot work for a local-mode game: mode 10013
            // needs SWUReadMatchRef() to find a match, and an Arenabot/Goldfish/Hotseat game sets
            // isGoldfish so JoinQueue never creates one — the button was always answering "Rematch
            // unavailable." We re-POST the original creation inputs to JoinQueue.php instead, reusing
            // the whole validated path (deck resolution, format legality, card pool).
            if (!mid && !spectator && !multiSeat && info && info.rematch) {
                b.push({label:'Rematch', onClick:function(ev){
                    // One click, one game. Creating the game takes the server seconds, and a second click in
                    // that window created a SECOND game (owner report 2026-10-08, prod 2372 + 2373, 4s apart).
                    // The window flag also covers a rebuilt overlay; failure leaves the page, so no unlock.
                    if (window._swuRematchStarting) return;
                    window._swuRematchStarting = true;
                    var btn = ev && ev.currentTarget;
                    if (btn) { btn.disabled = true; btn.textContent = 'Starting rematch…'; }
                    var f = new FormData();
                    f.append('rootName', 'SWUSim');
                    f.append('format',    info.rematch.format);
                    f.append('queueType', 'bo1');
                    f.append('deckLink',  info.rematch.deckLink);
                    f.append('deckLink2', info.rematch.deckLink2);
                    f.append('botStyle',  info.rematch.botStyle);
                    f.append('cardPool',  info.rematch.cardPool);
                    if (info.rematch.scenarioId) f.append('scenarioId', info.rematch.scenarioId);   // Scenarios: the server re-supplies the decks
                    fetch('./APIs/Lobbies/JoinQueue.php', {method:'POST', body:f})
                      .then(function(r){ return r.json(); })
                      .then(function(j){
                          if (j && j.success && j.gameName) {
                              // Same navigation the waiting room uses (SharedUI/Render/WaitingRoom.php:764):
                              // NextTurn.php with folderPath, and the auth key in the lastAuthKey COOKIE —
                              // not in the URL.
                              try {
                                  document.cookie = 'lastAuthKey=' + encodeURIComponent(j.authKey)
                                      + '; max-age=' + (30*24*60*60) + '; path=/; SameSite=Lax';
                              } catch (e) {}
                              window.location = './NextTurn.php?gameName=' + encodeURIComponent(j.gameName)
                                  + '&playerID=' + encodeURIComponent(j.playerID)
                                  + '&folderPath=SWUSim';
                          } else { SWUGoMainMenu(); }
                      })
                      .catch(function(){ SWUGoMainMenu(); });
                }});
            } else if (!mid && !spectator && !multiSeat) {
                b.push({label:'Quick Rematch', onClick:function(){ SubmitInput('10013','&inputText=1'); }});
            }
            b.push({label:'Report Bug', onClick: SWUReportBug});
            return b;
        }
        // Twin Suns (>2 seats): every rematch/sideboard/convert flow below is built for a PAIR of
        // seats, so none of them apply. Every seat still gets Main Menu + Report Bug, in the usual
        // place — losing seats need the exit and the bug button just as much as the winner does.
        if (multiSeat) {
            // Twin Suns rematch (spec docs/superpowers/specs/2026-10-20-twinsuns-rematch-design.md): a table-wide
            // unanimous vote, one choice per player. Labels/disabled/tally are filled by SWUUpdateTableRematch from
            // the same EndGameInfo payload the end-screen poll keeps refreshing.
            if (info.tableRematch && seriesOver) {
                var trv = SWUTableRematchButtonState(info.tableRematch, 'quick');
                var trr = SWUTableRematchButtonState(info.tableRematch, 'room');
                b.push({id:'swu-tr-quick', label: trv.label, disabled: trv.disabled, onClick:function(){ SWUTableRematchVote('quick'); }});
                b.push({id:'swu-tr-room',  label: trr.label, disabled: trr.disabled, onClick:function(){ SWUTableRematchVote('room'); }});
            }
            b.push({label:'Return to Main Menu', onClick: SWUGoMainMenu});
            b.push({label:'Report Bug', onClick: SWUReportBug});
            return b;
        }
        // (Block Player moved to a collapsible widget below the game-over stats — see SWUShowEndGameMenu.)
        // Full-rematch (10016) both agreed: a NEW match is sideboarding (EndGameInfo followed the
        // Sideboard.json pointer and set info.matchId to it). Steer straight to its sideboard — the
        // completed-match buttons don't apply anymore.
        if (info.sideboardPending) {
            b.push({label:'Go to Next Game', onClick:function(){ SWUGoSideboard(info); }});
            b.push({label:'Return to Main Menu', onClick: SWUGoMainMenu});
            b.push({label:'Report Bug', onClick: SWUReportBug});
            return b;
        }
        if (bestOf === 3 && !seriesOver) {
            b.push({label:'Return to Main Menu', onClick:function(){ SWUConfirmOnce('leave', 'Leave now? This forfeits the best-of-3.', function(){ SubmitInput('10007',''); SWUGoMainMenu(); }, { confirmLabel: 'Leave', danger: true }); }});
            b.push({label:'Go to Next Game', onClick:function(){ SWUGoSideboard(info); }});
            // The same dialog as Core's confirmConcedeMatch, opened once (that one opens a new dialog per click).
            b.push({label:'Forfeit Best of 3', onClick:function(){
                var pid = parseInt((document.getElementById('playerID') || {}).value || '', 10);
                if (pid !== 1 && pid !== 2) return;
                SWUConfirmOnce('forfeit', 'Concede the whole match? This forfeits the entire series.', function(){ SubmitInput('10007', ''); },
                               { title: 'Concede match', danger: true, confirmLabel: 'Concede' });
            }});
        } else if (seriesOver && info.origin) {
            // A finished 1v1 match (persistent lobby, docs/superpowers/specs/2026-10-30-persistent-lobby-rematch-design.md):
            // Return to Lobby (a room's match) or Requeue (a public match); Rematch / Quick Rematch / Convert are requests
            // the opponent accepts on a pop-up. Which of those three show follows info.endScreen.kinds (SWUUpdateEndScreen).
            SWUEndScreenButtons(info).forEach(function (x) { b.push(x); });
        } else if (bestOf === 1 && seriesOver) {
            b.push({label:'Return to Main Menu', onClick: SWUGoMainMenu});
            // Meta Premier (rated): no rematch — players re-queue. The server refuses these too.
            if (!info.rated) {
                b.push({label:'Quick Rematch', onClick:function(){ SubmitInput('10013','&inputText=1'); }});
                b.push({label:'Rematch', onClick:function(){ SubmitInput('10016','&inputText=1'); }});
            }
            if (info.convertible) {
                var cv = SWUConvertButtonState(info); // {label, disabled}
                b.push({id:'swu-convert-btn', label:cv.label, disabled:cv.disabled,
                        onClick:function(){ if(typeof confirmConvertToBo3==='function') confirmConvertToBo3(); }});
            }
        } else if (seriesOver) {
            // Bo3 finished — rematch with a Bo1/Bo3 toggle.
            var fmt = { v: 3 };
            b.push({label:'Return to Main Menu', onClick: SWUGoMainMenu});
            if (!info.rated) {   // Meta Premier (rated): no rematch — players re-queue
                b.push({label:'Quick Rematch', onClick:function(){ SubmitInput('10013','&inputText=' + fmt.v); }});
                b.push({id:'swu-rematch-btn', label:'Rematch', onClick:function(){ SubmitInput('10016','&inputText=' + fmt.v); }});
                b.push({id:'swu-bestof-btn', label:'Bo3', onClick:function(ev){ fmt.v = (fmt.v===3?1:3); ev.target.textContent = 'Bo' + fmt.v; }});
            }
        } else {
            b.push({label:'Return to Main Menu', onClick: SWUGoMainMenu});
        }
        b.push({label:'Report Bug', onClick: SWUReportBug});
        return b;
    }
    // The winner the client already knows locally (GAMEOVER_WINNER), independent of the match layer.
    function SWULocalGameWinner() {
        try { var v = JSON.parse(window.DecisionQueueVariablesData || '{}');
              return (v && v.GAMEOVER_WINNER) ? parseInt(v.GAMEOVER_WINNER, 10) : 0; }
        catch (e) { return 0; }
    }
    // The full winner SET from the gamestate (GAMEOVER_WINNERS, a concat of seats like "24"). Twin
    // Suns can end in a shared victory (CR 12.7.3), so "who won" is a list, not a seat.
    function SWULocalGameWinners() {
        var out = [];
        try {
            var v = JSON.parse(window.DecisionQueueVariablesData || '{}');
            var raw = (v && v.GAMEOVER_WINNERS) ? String(v.GAMEOVER_WINNERS) : '';
            for (var i = 0; i < raw.length; i++) {
                var s = parseInt(raw.charAt(i), 10);
                if (s >= 1 && s <= 4 && out.indexOf(s) === -1) out.push(s);
            }
        } catch (e) { /* fall through to the scalar */ }
        if (!out.length) { var w = SWULocalGameWinner(); if (w > 0) out.push(w); }
        return out.sort(function (a, b) { return a - b; });
    }
    // "Winner(s): Drixx, Player 3" — names the winning seats under the You Won / You Lost title.
    // A logged-in player shows their public username (from EndGameInfo); anyone else is "Player N".
    // Returned as plain text: the caller must NOT inject it as HTML.
    //
    // Only shown when naming the winner adds information: more than two seats (Twin Suns, where
    // "You Lost" leaves three players with no idea who took it) or a shared victory. In a normal
    // 1v1 the title already says everything, so the line would be pure noise.
    function SWUWinnersLine(seats, nameMap, seatCount) {
        if (!seats || !seats.length) return '';
        if (seats.length < 2 && !(seatCount > 2)) return '';
        var names = seats.map(function (s) {
            var n = nameMap && nameMap[String(s)];
            return (typeof n === 'string' && n !== '') ? n : ('Player ' + s);
        });
        return 'Winner(s): ' + names.join(', ');
    }
    // A spectator won nothing and lost nothing (owner, 2026-11-04: spectators read "You Lost"): the title names who won —
    // "Drixx Won", "Drixx & Player 3 Won" for a shared victory. Plain text, like the winners line.
    function SWUSpectatorWinTitle(seats, nameMap) {
        if (!seats || !seats.length) return '';
        return seats.map(function (s) {
            var n = nameMap && nameMap[String(s)];
            return (typeof n === 'string' && n !== '') ? n : ('Player ' + s);
        }).join(' & ') + ' Won';
    }
    // ShowGameOver (Core, shared by every sim) only knows "You Won!" / "You Lost" / "Draw": a spectator's title is set on
    // the overlay it drew, in the win colours. No-op without a title (a draw keeps "Draw").
    function SWUApplySpectatorTitle(text) {
        var ov = document.getElementById('game-over-overlay'), t = document.getElementById('game-over-title');
        if (!ov || !t || !text || ov.classList.contains('draw')) return;
        t.textContent = text;
        ov.classList.remove('lost'); ov.classList.add('won');
    }
    function SWUIsSpectatorSeat(pid) { var n = parseInt(pid, 10); return !(n >= 1 && n <= 4); }
    // A match menu that must be redrawn and whose data did not come back: retry shortly rather than draw the no-match
    // overlay — for up to 30s from the first failure, ONE retry pending at a time (the board's own poll asks too, about
    // every second, so a count of attempts ran out in a few seconds). Returns whether the caller should stand down.
    function SWURetryMatchMenu() {
        if (!window._swuEndMenuWasMatch) return false;
        var now = Date.now();
        if (!window._swuEndMenuFailedAt) window._swuEndMenuFailedAt = now;
        if (now - window._swuEndMenuFailedAt > 30000) return false;   // give up: show what the board knows
        if (!window._swuEndMenuRetryPending) {
            window._swuEndMenuRetryPending = true;
            setTimeout(function () { window._swuEndMenuRetryPending = false; SWUShowEndGameMenu(); }, 1500);
        }
        return true;
    }
    function SWUShowEndGameMenu() {
        if (document.getElementById('game-over-overlay')) return;
        var gn = document.getElementById('gameName').value;
        var pid = document.getElementById('playerID').value;
        var ak = document.getElementById('authKey').value;
        fetch('./SWUSim/EndGameInfo.php?gameName=' + encodeURIComponent(gn) + '&playerID=' + encodeURIComponent(pid) + '&authKey=' + encodeURIComponent(ak))
            .then(function(r){ return r.json(); }).then(function(info){
                // This board already drew a MATCH menu, so "no match" now is a read that failed, not a fact: a redraw (a
                // forfeit between games) must not fall back to the plain overlay and its lone Return to Menu. Ask again.
                if ((!info || !info.isMatch) && SWURetryMatchMenu()) return;
                // Non-match game (schema-test harness / goldfish): no match layer behind it, so
                // EndGameInfo returns {isMatch:false} with no didWin. Show the plain overlay using the
                // locally-known winner — not a match menu whose buttons (Rematch / Next Game) don't apply.
                if (!info || !info.isMatch) {
                    var ws = SWULocalGameWinners();
                    // ⚠ This branch passes NULL buttons, which is why SWUBuildEndGameButtons' own
                    // `!mid` arm was unreachable dead code — and why nobody noticed its 'Quick Rematch'
                    // could never work here (mode 10013 needs a match record; a local-mode game has
                    // none). An Arenabot game DOES have something to offer, so build the buttons when
                    // EndGameInfo handed back rematch inputs, and keep the previous null for every
                    // other local mode (goldfish / hotseat / harness), whose behaviour is unchanged.
                    var localBtns = (info && info.rematch) ? SWUBuildEndGameButtons(info) : null;
                    // No match layer ⇒ goldfish / harness game, always 2 seats: no winners line. -1 = a drawn game.
                    ShowGameOver(SWULocalGameWinner() === -1 ? 'draw' : ws.indexOf(parseInt(pid, 10)) !== -1, window.SWUMainMenuUrl || null, '',
                                 localBtns, SWUWinnersLine(ws, null, 2));
                    if (SWUIsSpectatorSeat(pid)) SWUApplySpectatorTitle(SWUSpectatorWinTitle(ws, null));
                    return;
                }
                // Prefer the match record's winner set; fall back to the gamestate's if this record
                // predates it. Naming the winners matters most in Twin Suns, where three of the four
                // seats see "You Lost" and nothing else would say who took it.
                window._swuEndMenuWasMatch = true; window._swuEndMenuFailedAt = 0;
                var winners = (info.winners && info.winners.length) ? info.winners : SWULocalGameWinners();
                // A draw is knowable from the board alone (GAMEOVER_WINNER -1): the match record can lag the gamestate by
                // one request, and without this both players would read "You Lost" in that gap.
                var isDraw = !!info.isDraw || SWULocalGameWinner() === -1;
                // A drawn MATCH whose last game was decided (Bo3 D-W-L): the title is that game's result, so say what the
                // series came to — since draws, winning the last game no longer means winning the match.
                var subtitle = (info.matchDraw && !isDraw && info.wins)
                    ? 'The match is a draw (' + (info.wins['1'] || 0) + '–' + (info.wins['2'] || 0) + ')'
                    : SWUWinnersLine(winners, info.winnerNames, info.seatCount);
                var didWin = !!info.didWin;
                // A FORFEITED match reads as the match's result: after a forfeit between games, the last game's winner
                // can be the very seat that forfeited.
                if (info.seriesOver && info.concededBy) {
                    isDraw = false;
                    didWin = !info.isSpectator && info.matchWinner === parseInt(pid, 10);
                    subtitle = ((info.winnerNames || {})[info.concededBy] || ('Player ' + info.concededBy)) + ' forfeited the match';
                }
                // A spectator: "<winner> Won" — the match's winner after a forfeit, else this game's — and no winners line under
                // a title that already names them.
                var specTitle = '';
                if (info.isSpectator && !isDraw) {
                    specTitle = SWUSpectatorWinTitle((info.seriesOver && info.concededBy && info.matchWinner) ? [info.matchWinner] : winners, info.winnerNames);
                    if (subtitle === SWUWinnersLine(winners, info.winnerNames, info.seatCount)) subtitle = '';
                }
                // Responses overlap — the board asks again on every poll while the first is in flight, so the menu may
                // already be up. A live-series menu is redrawn if the series has ended since; otherwise it stands, flag and all.
                var drawn = !!document.getElementById('game-over-overlay');
                if (drawn && window._swuEndMenuLiveSeries && info.seriesOver) { SWURebuildEndMenuForFinishedSeries(); return; }
                ShowGameOver(isDraw ? 'draw' : didWin, window.SWUMainMenuUrl || null, info.statsHtml || '',
                             SWUBuildEndGameButtons(info), subtitle);
                SWUApplySpectatorTitle(specTitle);
                // Between games of a live 2-seat Bo3, only the end of the series changes this menu (a forfeit, by either
                // seat): SWUEnterSideboardOrMenu and the poll below watch for it.
                if (!drawn) window._swuEndMenuLiveSeries = !!(info.bestOf === 3 && !info.seriesOver && !info.isSpectator && info.seatCount <= 2);
                var goOv = document.getElementById('game-over-overlay');
                if (goOv && info.seatCount > 2) goOv.classList.add('swu-table');   // 3-4 seat layout fixes (CSS above)
                // Collapsible Block Player, placed below the stats panel.
                var goStats = document.getElementById('game-over-stats');
                if (goStats) {
                    // Dedupe first: this append runs even when ShowGameOver early-returned on an
                    // existing overlay, so two concurrent rebuilds (the convert poll removing the
                    // overlay + NextTurn.php's GAMEOVER_WINNER detector both firing in that gap)
                    // would otherwise stack a second widget in the same stats box.
                    var existingBw = goStats.querySelector('.swu-blockplayer');
                    if (existingBw) existingBw.remove();
                    var bw = SWUBuildBlockPlayerWidget({ liveBo3: (info.bestOf === 3 && info.matchState !== 'complete') });
                    // Inside the stats box, right below the stats table (not pushed to the panel bottom).
                    if (bw) goStats.appendChild(bw);
                    // Gamestate bookmarks, below the Block Player widget. Same dedupe discipline as the
                    // widgets around it: this block runs even when ShowGameOver early-returned on an
                    // existing overlay, so two concurrent rebuilds (the convert poll removing the
                    // overlay + NextTurn.php's GAMEOVER_WINNER detector firing in that gap) would
                    // otherwise stack a second panel in the same stats box.
                    var existingBm = goStats.querySelector('#swuEndGameBookmarks');
                    if (existingBm) existingBm.remove();
                    // Heading + capped scroller, mirroring the settings pane. The heading is a SIBLING
                    // of the mount, not a child: the renderer replaces the mount's contents wholesale.
                    var bmBox = document.createElement('div');
                    bmBox.id = 'swuEndGameBookmarks';
                    bmBox.style.marginTop = '10px';
                    var bmHead = document.createElement('div');
                    bmHead.className = 'swu-settings-section-title';
                    bmHead.textContent = 'Gamestate Bookmarks';
                    var bmWrap = document.createElement('div');
                    bmWrap.id = 'swuEndGameBookmarksMount';
                    bmWrap.className = 'swu-bm-scroll';
                    bmBox.appendChild(bmHead); bmBox.appendChild(bmWrap);
                    goStats.appendChild(bmBox);
                    // Async: BookmarksInfo.php hides the panel itself in a public game (isPrivate:false),
                    // and this mount is not #swuBookmarksMount, so it never touches the settings section.
                    swuRenderBookmarksPanel(bmWrap);
                    // SWUStats submission banner — shown once the match completes (SWUSubmitMatchResults ran).
                    var existingSt = goStats.querySelector('.swu-stats-status');
                    if (existingSt) existingSt.remove();
                    var stMap = {
                        success:       ['Game sent to SWUStats successfully!', '#7CFC9E'],
                        submitted_without_owner: ['Game sent to SWUStats (deck-owner stats were not recorded)', '#F0B429'],
                        skipped_early: ['Game not sent to SWUStats due to ending before Round 2', '#F0B429'],
                        skipped_multiplayer: ['Multiplayer games are not sent to SWUStats', '#F0B429'],
                        skipped_draw:  ['Drawn games are not sent to SWUStats', '#F0B429'],
                        skipped_limited: ['Limited games are not recorded.', '#F0B429'],
                        skipped_alternate: ['Alternate formats are not recorded.', '#F0B429'],
                        failed:        ['Game failed to send to SWUStats', '#E06666']
                    };
                    var st = stMap[info.statsStatus];
                    if (st) {
                        var sd = document.createElement('div');
                        sd.className = 'swu-stats-status';
                        sd.textContent = st[0];
                        sd.style.cssText = 'margin:0 0 10px;font-size:13px;font-weight:700;color:' + st[1] + ';';
                        goStats.insertBefore(sd, goStats.firstChild);
                    }
                }
                // 1v1: the poll is the end-screen heartbeat and carries the opponent's requests (EndGameInfo.endScreen).
                if (info.convertible || (info.endScreen && info.seriesOver) || window._swuEndMenuLiveSeries) SWUStartEndGamePoll(gn, pid, ak);
                // Twin Suns: keep the table vote live (tally, Quick blocked, the result) — and the poll IS this seat's
                // end-screen heartbeat, so a seat that closes the tab goes quiet.
                // Spectators have no vote and no seat to move: they follow a Quick rematch through MATCHADVANCE like
                // any game advance, and are never shown a Rematch room.
                if (info.tableRematch && info.seriesOver && !info.isSpectator) { SWUUpdateTableRematch(info); SWUStartEndGamePoll(gn, pid, ak); }
            }).catch(function(){
                if (SWURetryMatchMenu()) return;   // a match menu being redrawn: ask again, don't downgrade it
                var ws = SWULocalGameWinners();
                ShowGameOver(SWULocalGameWinner() === -1 ? 'draw' : ws.indexOf(parseInt(pid, 10)) !== -1, window.SWUMainMenuUrl || null, '',
                             null, SWUWinnersLine(ws, null, 2));
                if (SWUIsSpectatorSeat(pid)) SWUApplySpectatorTitle(SWUSpectatorWinTitle(ws, null));
            });
    }
    window.SWUShowEndGameMenu = SWUShowEndGameMenu;
    // Called on a 1236SIDEBOARD poll. Normally shows/keeps the end-game menu (its "Go to Next Game"
    // navigates to the sideboard). BUT after a FULL rematch (10016) both agreed and a NEW match is
    // sideboarding — the completed-match overlay is already up, so SWUShowEndGameMenu would no-op and
    // strand the player. EndGameInfo flags that case (sideboardPending, matchId = the new match); go
    // straight there, since both already opted in.
    function SWUEnterSideboardOrMenu() {
        var gnEl = document.getElementById('gameName');
        var pidEl = document.getElementById('playerID');
        var akEl = document.getElementById('authKey');
        var gn = gnEl ? gnEl.value : '', pid = pidEl ? pidEl.value : '', ak = akEl ? akEl.value : '';
        if (pid !== '1' && pid !== '2') { SWUShowEndGameMenu(); return; } // spectators just follow the menu
        fetch('./SWUSim/EndGameInfo.php?gameName=' + encodeURIComponent(gn) + '&playerID=' + encodeURIComponent(pid) + '&authKey=' + encodeURIComponent(ak))
            .then(function(r){ return r.json(); })
            .then(function(info){
                if (info && info.sideboardPending && info.matchId) { SWUGoSideboard(info); return; }
                // The series ended under the between-games menu (a forfeit, by either seat): redraw it as the finished match.
                if (info && info.seriesOver && window._swuEndMenuLiveSeries && document.getElementById('game-over-overlay')) { SWURebuildEndMenuForFinishedSeries(); return; }
                SWUShowEndGameMenu();
            })
            .catch(function(){ SWUShowEndGameMenu(); });
    }
    window.SWUEnterSideboardOrMenu = SWUEnterSideboardOrMenu;

    // Intercept FlashMessageData before NextTurnRender consumes it.
    // A "GAMEOVER:"/"MATCHOVER:" flash opens the match-aware end-game menu (falls back to the banner).
    var _flashInternal = '';
    Object.defineProperty(window, 'FlashMessageData', {
        configurable: true,
        get: function () { return _flashInternal; },
        set: function (v) {
            if (typeof v === 'string' && (v.indexOf('MATCHOVER:') === 0 || v.indexOf('GAMEOVER:') === 0)) {
                // Sticky, because the flash is consumed here and never seen again — the phase line has
                // to keep reading END for the rest of the session.
                window.swuGameHasEnded = true;
                if (typeof SWUShowEndGameMenu === 'function') SWUShowEndGameMenu();
                else showGameOverBanner(v.indexOf('MATCHOVER:') === 0 ? v.slice(10) : v.slice(9));
                _flashInternal = '';
            } else {
                _flashInternal = v;
            }
        }
    });

    // End-game stats (mobile): tap a TRUNCATED card-name cell to reveal its full name in a
    // bubble; the next tap ANYWHERE (the bubble or outside it) dismisses it. Delegated on the
    // document so it works whenever the overlay exists, and inert on desktop (cells aren't
    // truncated there, so the scrollWidth check short-circuits).
    (function () {
        var tip = null;
        function closeTip() { if (tip) { if (tip.parentNode) tip.parentNode.removeChild(tip); tip = null; } }
        document.addEventListener('click', function (ev) {
            if (tip) { closeTip(); return; }   // a bubble is open → ANY tap dismisses it
            var t = ev.target;
            var cell = (t && t.closest) ? t.closest('#game-over-stats td:first-child') : null;
            if (!cell) return;
            if (cell.scrollWidth <= cell.clientWidth + 1) return;   // not actually truncated
            var full = (cell.textContent || '').trim();
            if (!full) return;
            tip = document.createElement('div');
            tip.className = 'swu-stat-tip';
            tip.textContent = full;
            document.body.appendChild(tip);
            var r = cell.getBoundingClientRect();
            var tw = tip.offsetWidth, th = tip.offsetHeight, m = 6;
            var left = Math.min(Math.max(m, r.left), window.innerWidth - tw - m);
            var top = r.bottom + m;
            if (top + th > window.innerHeight - m) top = Math.max(m, r.top - th - m);
            tip.style.left = left + 'px';
            tip.style.top = top + 'px';
        }, false);
        window.addEventListener('resize', closeTip);
    })();

    if (document.readyState==='loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(<?php echo intval($playerID); ?>, <?php echo isset($viewerPerspective) ? intval($viewerPerspective) : 0; ?>);
</script>

<script>
// ── SWU mulligan hand preview ─────────────────────────────────────────────────
// The shared ShowYesNoDecisionPopup (Core/UILibraries) renders the mulligan prompt
// as a fixed full-screen overlay that blocks scrolling to the board, so on mobile
// the player can't see the hand they're deciding whether to mulligan. Wrap it to
// inject the freshly-drawn hand thumbnails at the top of the modal panel, above the
// prompt. Gated to the mulligan decision (Param 'mulligan'); every other YESNO is
// untouched. UILibraries loads in NextTurn.php's <head>, so the original is defined
// by the time this inline body script runs.
(function () {
    var _origShowYesNo = window.ShowYesNoDecisionPopup;
    if (typeof _origShowYesNo !== 'function') return;

    function isMulligan(decision) {
        if (!decision) return false;
        if (decision.Param === 'mulligan') return true;
        return !!(decision.Tooltip && /mulligan/i.test(decision.Tooltip));
    }

    // Build a thumbnail row from the current hand (window.myHandData: "<|>"-joined
    // entries, each a space-separated token list whose first token is the CardID).
    // Each thumbnail is wrapped in a hover target wired to the SAME zoomed preview the board
    // uses (ShowCardDetail reads the inner IMG's src) — so a mulligan card can be previewed
    // instead of being stuck as a small thumbnail. This row is shown IN the bright modal panel
    // (desktop + mobile), which also sidesteps the board hand being dimmed/blocked by the modal's
    // full-screen backdrop (the "cards too dark / can't hover during mulligan" report).
    function buildHandRow() {
        var raw = (typeof window.myHandData === 'string') ? window.myHandData.trim() : '';
        if (!raw) return null;
        var row = document.createElement('div');
        row.className = 'swu-mulligan-hand';
        var entries = raw.split('<|>');
        var rendered = 0;
        for (var i = 0; i < entries.length; i++) {
            var cardID = (entries[i] || '').trim().split(' ')[0];
            if (!cardID || cardID === '-') continue;
            var cell = document.createElement('span');   // hover target (ShowCardDetail looks up its inner IMG)
            cell.className = 'swu-mulligan-card';
            var img = document.createElement('img');
            img.loading = 'lazy';
            img.alt = cardID;
            // Mock (preview) cards store their art as concat/mock_<CardID>.webp — resolve the image id the
            // same way the board does (jsInclude.js), else unreleased-set mock cards 404 and don't render.
            img.src = '/TCGEngine/AppCore/SWU/Images/concat/' + (typeof resolveCardImageID === 'function' ? resolveCardImageID(cardID) : cardID) + '.webp';
            cell.appendChild(img);
            cell.onmouseover = function (e) { if (typeof window.ShowCardDetail === 'function') ShowCardDetail(e, this); };
            cell.onmouseout  = function ()  { if (typeof window.HideCardDetail === 'function') HideCardDetail(); };
            row.appendChild(cell);
            rendered++;
        }
        return rendered > 0 ? row : null;
    }

    // The cross-player trigger-order choice (CR 7.6.10 — the active player picks which player
    // resolves simultaneous triggered abilities first) is a plain YESNO whose "Yes/No" buttons say
    // nothing about WHICH player. Relabel them (YES = your abilities first, NO = opponent's first —
    // see SWU_TRIGGER_ORDER_CHOICE) and clarify the prompt. Submit values are untouched.
    function isTriggerOrder(decision) {
        return !!(decision && decision.Tooltip && /Resolve_Which_Player_First/i.test(decision.Tooltip));
    }

    window.ShowYesNoDecisionPopup = function (decision, onSubmit) {
        _origShowYesNo(decision, onSubmit);
        if (isTriggerOrder(decision)) {
            // Keep the prompt CENTERED. Mark the overlay so the effect stack stays visible while
            // choosing (see _esShouldShow), and lift the stack ABOVE the dark backdrop + pin it just
            // above the centered prompt (class .swu-es-order-front) so it's bright and uncovered while
            // the rest of the board stays dimmed behind the backdrop.
            var overlay = document.getElementById('yesno-decision-modal');
            if (overlay) overlay.setAttribute('data-swu-order', '1');
            // Lift the stack out of the board's (transformed) stacking context up to <body> so its
            // high z-index actually clears the body-level backdrop — otherwise it stays dimmed. No
            // re-render happens while waiting for the answer, so temporarily reparenting is safe.
            var slot = document.getElementById('EffectStackSlot');
            if (slot) {
                if (slot.parentNode && slot.parentNode !== document.body) {
                    slot._swuOrigParent = slot.parentNode;
                    slot._swuOrigNext = slot.nextSibling;
                    document.body.appendChild(slot);
                }
                slot.classList.add('swu-es-order-front');
            }
            var tm = document.querySelector('#yesno-decision-modal > div');
            if (tm) {
                var prompt = tm.firstElementChild;
                if (prompt) prompt.textContent = "Resolve whose abilities first?";
                var btns = tm.querySelectorAll('button');
                if (btns.length >= 2) {
                    btns[0].textContent = "Yours";  // YES → active player first
                    btns[1].textContent = "Theirs"; // NO  → opponent first
                    // On answer, the overlay is removed by the original handler; drop the stack back to
                    // its normal layer/position and re-run visibility so it hides (no pop-up during the
                    // auto-resolution that follows).
                    [btns[0], btns[1]].forEach(function(b) {
                        var orig = b.onclick;
                        b.onclick = function(ev) {
                            if (orig) orig.call(this, ev);
                            var s = document.getElementById('EffectStackSlot');
                            if (s) {
                                s.classList.remove('swu-es-order-front');
                                if (s._swuOrigParent) { // put it back where it lived on the board
                                    if (s._swuOrigNext && s._swuOrigNext.parentNode === s._swuOrigParent) s._swuOrigParent.insertBefore(s, s._swuOrigNext);
                                    else s._swuOrigParent.appendChild(s);
                                    s._swuOrigParent = null; s._swuOrigNext = null;
                                }
                            }
                            if (typeof window.UpdateEffectStackVisibility === 'function') window.UpdateEffectStackVisibility();
                        };
                    });
                }
            }
            if (typeof window.UpdateEffectStackVisibility === 'function') window.UpdateEffectStackVisibility();
            return;
        }
        if (!isMulligan(decision)) return;
        // Mark the overlay so the CSS centers the panel on the game area (excluding the chat sidebar).
        var mulOverlay = document.getElementById('yesno-decision-modal');
        if (mulOverlay) mulOverlay.setAttribute('data-swu-mulligan', '1');
        // Show the hoverable hand row IN the modal panel on BOTH desktop and mobile. On desktop the board
        // hand is technically present behind the modal, but the modal's full-screen rgba(0,0,0,0.5) backdrop
        // dims it AND intercepts its hover events — so the in-panel row is what makes the hand bright and
        // previewable during mulligan (the reported "cards too dark / can't hover" fix).
        var modal = document.querySelector('#yesno-decision-modal > div');
        if (!modal) return;
        var row = buildHandRow();
        if (row) modal.insertBefore(row, modal.firstChild);
    };
})();
</script>

<script>
// ── SWU Undo UI helpers ───────────────────────────────────────────────────────
// Mirrors the SERVER decoder _parseSWUVars() (GameLogic.php) — the DQ-variable map has TWO encodings
// and a reader that understands only one silently returns nothing.
//
// SetSWUVar json_encode()s the whole map, and GetNextTurn echoes $gDecisionQueueVariables verbatim, so
// in any live game this payload is JSON. This function previously parsed ONLY the legacy pipe form
// ("k=v|k=v"), so every lookup returned '' — which silently disabled the entire undo consent UI: the
// "Request Undo" label, the opponent's undo-request popup, and the block prompt were all unreachable.
// Try JSON first, then fall back to the legacy pipe form for old gamestates.
window.GetSWUDQVar = window.GetSWUDQVar || function(key, def) {
    var fallback = (def !== undefined ? def : '');
    var d = typeof window.DecisionQueueVariablesData === 'string'
        ? window.DecisionQueueVariablesData.trim() : '';
    if (d === '') return fallback;
    if (d.charAt(0) === '{') {
        try {
            var o = JSON.parse(d);
            if (o && Object.prototype.hasOwnProperty.call(o, key)) {
                var v = o[key];
                // StoreVariable() shares this map and can park arrays/objects in it — never hand one back.
                return (v === null || typeof v === 'object') ? fallback : String(v);
            }
            return fallback;
        } catch (e) { /* malformed JSON — fall through to the legacy parse */ }
    }
    var pairs = d.split('|');
    for (var i = 0; i < pairs.length; i++) {
        var eq = pairs[i].indexOf('=');
        if (eq !== -1 && pairs[i].slice(0, eq) === key) return pairs[i].slice(eq + 1); // first occurrence wins
    }
    return fallback;
};

function swuShowUndoRequestPopup(fromPlayerID) {
    var existing = document.getElementById('swu-undo-request-modal');
    if (existing) return; // already showing
    var overlay = document.createElement('div');
    overlay.id = 'swu-undo-request-modal';
    overlay.style.cssText = 'position:fixed;top:0;left:0;width:100vw;height:100vh;background:rgba(0,0,0,0.55);z-index:9000;display:flex;align-items:center;justify-content:center;';
    var modal = document.createElement('div');
    modal.style.cssText = 'background:var(--surface-raised,#0D1B2A);border:1px solid var(--border,transparent);padding:32px 28px;border-radius:var(--radius,10px);box-shadow:0 0 24px #0009;backdrop-filter:blur(10px) saturate(110%);-webkit-backdrop-filter:blur(10px) saturate(110%);text-align:center;min-width:320px;font-family:\'Orbitron\',sans-serif;';
    var msg = document.createElement('div');
    msg.style.cssText = 'font-size:16px;color:var(--text,#fff);margin-bottom:8px;';
    msg.textContent = 'Player ' + fromPlayerID + ' requested to undo their last action.';
    var sub = document.createElement('div');
    sub.style.cssText = 'font-size:12px;color:var(--text-muted,rgba(255,255,255,0.55));margin-bottom:24px;';
    sub.textContent = '(They revealed hidden card information.)';
    var allowBtn = document.createElement('button');
    allowBtn.textContent = 'Allow';
    allowBtn.style.cssText = 'margin:0 12px 0 0;padding:8px 24px;font-size:16px;background:var(--success,#28a745);color:var(--on-success,#fff);border:none;border-radius:var(--radius,5px);cursor:pointer;';
    allowBtn.onclick = function() { overlay.remove(); SubmitInput(10008, ''); };
    var denyBtn = document.createElement('button');
    denyBtn.textContent = 'Deny';
    denyBtn.style.cssText = 'padding:8px 24px;font-size:16px;background:var(--danger,#dc3545);color:var(--on-danger,#fff);border:none;border-radius:var(--radius,5px);cursor:pointer;';
    denyBtn.onclick = function() { overlay.remove(); SubmitInput(10009, ''); };
    modal.appendChild(msg);
    modal.appendChild(sub);
    modal.appendChild(allowBtn);
    modal.appendChild(denyBtn);
    overlay.appendChild(modal);
    document.body.appendChild(overlay);
}

function swuShowBlockPromptPopup(targetPlayerID) {
    var existing = document.getElementById('swu-block-prompt-modal');
    if (existing) return;
    var overlay = document.createElement('div');
    overlay.id = 'swu-block-prompt-modal';
    overlay.style.cssText = 'position:fixed;top:0;left:0;width:100vw;height:100vh;background:rgba(0,0,0,0.55);z-index:9001;display:flex;align-items:center;justify-content:center;';
    var modal = document.createElement('div');
    modal.style.cssText = 'background:var(--surface-raised,#0D1B2A);border:1px solid var(--border,transparent);padding:32px 28px;border-radius:var(--radius,10px);box-shadow:0 0 24px #0009;backdrop-filter:blur(10px) saturate(110%);-webkit-backdrop-filter:blur(10px) saturate(110%);text-align:center;min-width:320px;font-family:\'Orbitron\',sans-serif;';
    var msg = document.createElement('div');
    msg.style.cssText = 'font-size:16px;color:var(--text,#fff);margin-bottom:8px;';
    msg.textContent = 'Player ' + targetPlayerID + ' has had undo requests denied multiple times.';
    var sub = document.createElement('div');
    sub.style.cssText = 'font-size:12px;color:var(--text-muted,rgba(255,255,255,0.55));margin-bottom:24px;';
    sub.textContent = 'Block all future undo requests from them?';
    var blockBtn = document.createElement('button');
    blockBtn.textContent = 'Block';
    blockBtn.style.cssText = 'margin:0 12px 0 0;padding:8px 24px;font-size:16px;background:var(--danger,#dc3545);color:var(--on-danger,#fff);border:none;border-radius:var(--radius,5px);cursor:pointer;';
    blockBtn.onclick = function() { overlay.remove(); SubmitInput(10010, ''); };
    var keepBtn = document.createElement('button');
    keepBtn.textContent = 'Keep Allowing';
    keepBtn.style.cssText = 'padding:8px 24px;font-size:16px;background:var(--surface-sunken,#6c757d);color:var(--text,#fff);border:none;border-radius:var(--radius,5px);cursor:pointer;';
    keepBtn.onclick = function() { overlay.remove(); SubmitInput(10011, ''); };
    modal.appendChild(msg);
    modal.appendChild(sub);
    modal.appendChild(blockBtn);
    modal.appendChild(keepBtn);
    overlay.appendChild(modal);
    document.body.appendChild(overlay);
}

// ── Undo split-button menu ────────────────────────────────────────────────────
// Menu contents by lobby type:
//   private (any seat count) : Undo Phase + Bookmark Gamestate
//   public, 2 seats          : Undo Phase only (fires the existing request/approve flow)
//   public, >2 seats         : no caret at all
// That last row is deliberate. The undo CONSENT layer is hardcoded to 2 seats in three remaining
// places (swuUpdateUndoUI's otherPlayer, SWUApproveUndo, and EngineActionRunner case 10010), so a
// seat-3 request in a public Twin Suns game can never be approved by anyone. Undo Phase ALWAYS
// requests in public, so offering it there would turn that latent gap into a visible dead end.
// Gating the caret keeps it unreachable.
function swuToggleUndoMenu(ev) {
    if (ev) ev.stopPropagation();
    var menu = document.getElementById('swuUndoMenu');
    var btn = document.getElementById('swuUndoMenuBtn');
    if (!menu) return;
    // Mount to <body> before showing. #swuSidebar sets overflow:hidden, which CLIPS an
    // absolutely-positioned descendant — the menu rendered with its left edge cut off. Same escape
    // hatch swuOpenSettings uses for the settings overlay. Idempotent across re-opens.
    if (menu.parentNode !== document.body) document.body.appendChild(menu);
    var open = menu.classList.toggle('is-open');
    if (open && btn) {
        // Right-align to the caret, clamped into the viewport so it can never render off-screen.
        var r = btn.getBoundingClientRect();
        menu.style.top = Math.round(r.bottom + 4) + 'px';
        var w = menu.offsetWidth || 200;
        menu.style.left = Math.round(Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8))) + 'px';
    }
    if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
}

function swuCloseUndoMenu() {
    var menu = document.getElementById('swuUndoMenu');
    var btn = document.getElementById('swuUndoMenuBtn');
    if (menu) menu.classList.remove('is-open');
    if (btn) btn.setAttribute('aria-expanded', 'false');
}
document.addEventListener('click', function (e) {
    var split = document.getElementById('swuUndoSplit');
    var menu = document.getElementById('swuUndoMenu');
    // The menu lives on <body> once opened, so it is NOT inside #swuUndoSplit any more — it needs its
    // own containment test or a click on the menu's own padding would dismiss it.
    if (split && !split.contains(e.target) && !(menu && menu.contains(e.target))) swuCloseUndoMenu();
});
document.addEventListener('keydown', function (e) { if (e.key === 'Escape') swuCloseUndoMenu(); });

function swuUndoPhase() {
    swuCloseUndoMenu();
    // undoKind rides the QUERY STRING (SubmitEngineInput appends params to the URL) and ProcessInput
    // reads $_GET — an earlier $_POST read here is why Undo Phase was unreachable.
    SubmitInput(10004, 'undoKind=phase');
}

function swuPromptBookmark() {
    swuCloseUndoMenu();
    // StyledPrompt is PROMISE-based (see Core/UILibraries*.js and SharedUI/Render/DeckLibrary.php):
    // StyledPrompt(message, {title, initial, confirmLabel}).then(value). It resolves to null on cancel.
    // Native window.prompt is forbidden by this repo's native-dialog lint.
    StyledPrompt('Name this bookmark (optional):',
                 { title: 'Bookmark Gamestate', initial: '', confirmLabel: 'Save' })
        .then(function (label) {
            if (label === null || label === undefined) return;   // cancelled
            SubmitInput(10018, 'inputText=' + encodeURIComponent(label));
        });
}

// ── Gamestate bookmarks panel ─────────────────────────────────────────────────
// ONE renderer, two mounts: the gear settings overlay and the end-game menu. Bookmarks must stay
// reachable after the game ends — that is when players most want to try a different line.
function swuRenderBookmarksPanel(mount) {
    if (!mount) return;
    var gn = FormInputValue('gameName');
    var pid = FormInputValue('playerID');
    var ak = FormInputValue('authKey');
    fetch('./SWUSim/BookmarksInfo.php?gameName=' + encodeURIComponent(gn)
        + '&playerID=' + encodeURIComponent(pid) + '&authKey=' + encodeURIComponent(ak))
        .then(function (r) { return r.json(); })
        .then(function (info) {
            // The heading-bearing box for whichever mount we were handed. Both must be hidden wholesale
            // in a public game — otherwise a "Gamestate Bookmarks" heading sits there with nothing
            // under it.
            var hostBox = (mount.id === 'swuBookmarksMount')
                ? document.getElementById('swuBookmarksSection')
                : document.getElementById('swuEndGameBookmarks');
            // Show by CLEARING the inline display, not by setting 'block': the settings pane is
            // `display:flex` in the stylesheet (fixed title, scrolling body), and an inline
            // display:block outranks that — which un-flexed the pane and let the list grow past the
            // column instead of scrolling inside it.
            if (!info || !info.isPrivate) { if (hostBox) hostBox.style.display = 'none'; return; }
            if (hostBox) hostBox.style.display = '';

            var list = Array.isArray(info.bookmarks) ? info.bookmarks : [];
            // No collapsible: each mount already carries its own "Gamestate Bookmarks" heading, and a
            // nested summary repeating it read as duplication. The list is rendered flat and its
            // container scrolls.
            var d = document.createDocumentFragment();

            // The count lives on the heading now that the summary is gone. Absent on the end-game
            // mount, which builds its own heading — guarded rather than assumed.
            var countEl = document.getElementById('swuBookmarksCount');
            if (countEl) countEl.textContent = list.length ? '(' + list.length + ')' : '';

            if (list.length === 0) {
                var e = document.createElement('div');
                e.className = 'swu-bm-empty';
                e.textContent = 'No bookmarks yet. Use Undo ▾ → Bookmark Gamestate.';
                d.appendChild(e);
            }
            list.forEach(function (bm) {
                var row = document.createElement('div'); row.className = 'swu-bm-row';
                var meta = document.createElement('div'); meta.className = 'swu-bm-meta';
                // textContent, never innerHTML — the label is player-supplied free text.
                meta.textContent = 'Round ' + bm.round + ' · ' + bm.phase + ' · Player ' + bm.seat;
                if (bm.label) {
                    var lab = document.createElement('span'); lab.className = 'swu-bm-label';
                    lab.textContent = bm.label; lab.title = bm.label;
                    meta.appendChild(lab);
                }
                var btn = document.createElement('button');
                btn.className = 'swu-bm-load'; btn.type = 'button'; btn.textContent = 'Load Gamestate';
                btn.onclick = function () { SubmitInput(10019, 'buttonInput=' + encodeURIComponent(bm.id)); };
                row.appendChild(meta); row.appendChild(btn);
                d.appendChild(row);
            });

            mount.innerHTML = '';
            mount.appendChild(d);
        })
        .catch(function (err) { if (window.console && console.error) console.error(err); });
}

// Called from swuUpdateUndoUI on every render, so the menu tracks the live lobby facts.
function swuUpdateUndoMenuVisibility() {
    var split = document.getElementById('swuUndoSplit');
    if (!split) return;
    // Stamped from SWUGameIsPrivate, which counts one-player modes (goldfish/hotseat) as private —
    // they are private lobbies by construction and have no opponent to coordinate with.
    var isPrivate = GetSWUDQVar('GAME_IS_PRIVATE') === 'true';
    var seats = parseInt(GetSWUDQVar('GAME_SEAT_COUNT') || '2', 10);
    if (isNaN(seats)) seats = 2;

    var showPhase = isPrivate || seats <= 2;
    var showBookmark = isPrivate;
    var showCaret = showPhase || showBookmark;

    // Toggle a CLASS, not an inline style. The menu-item rule carries `display: block !important` (to
    // beat components.css's `button:not(.btn):not(.switch)`), and !important also beats a
    // non-important inline style — so `el.style.display='none'` here silently did nothing and the
    // Bookmark item stayed visible in public lobbies.
    var pi = document.getElementById('swuUndoPhaseItem');
    var bi = document.getElementById('swuBookmarkItem');
    if (pi) pi.classList.toggle('is-hidden', !showPhase);
    if (bi) bi.classList.toggle('is-hidden', !showBookmark);

    split.classList.toggle('is-split', showCaret);
    if (!showCaret) swuCloseUndoMenu();
}

function swuUpdateUndoUI(myPlayerID) {
    var btn = document.getElementById('swuUndoBtn');
    if (!btn) return;

    // The undo stack lives in SEAT 1's Versions zone, but window.myVersionsData is the VIEWER'S OWN
    // zone — so this used to be permanently empty for player 2 and the button was simply never drawn
    // for them (measured live: seat 1 saw it, seat 2 got display:none, same game, same moment).
    // UNDO_AVAILABLE is stamped server-side from the cursor, so it is seat-independent and also correct
    // above two seats, where a viewer may render neither slot holding seat 1.
    // The myVersionsData read stays as a FALLBACK so a game that was already in flight before this
    // shipped still shows the button to seat 1 until its next action re-stamps the var.
    var undoVar = GetSWUDQVar('UNDO_AVAILABLE');
    var hasVersion = undoVar !== ''
        ? undoVar === 'true'
        : (typeof window.myVersionsData === 'string' && window.myVersionsData.trim() !== '');
    // The label follows the reveal flag in PUBLIC games only. A private game asks just when an undo would rewind an
    // opponent's move (SWUUndoNeedsConsent), which the client cannot see from here, so it stays "Undo" and the server's
    // "Undo requested" message says when a request went out. GAME_IS_PRIVATE already counts one-player modes.
    var undoIsFree = GetSWUDQVar('GAME_IS_PRIVATE') === 'true';
    var requiresConsent = !undoIsFree && GetSWUDQVar('UNDO_REQUIRES_CONSENT') === 'true';
    var isBlocked = GetSWUDQVar('UNDO_BLOCKED_' + myPlayerID) === 'true';

    btn.style.display = hasVersion ? 'inline-block' : 'none';
    // The split wrapper follows the Undo button's own gate, or an empty control floats in the header.
    // '' (not 'inline-flex') so the .is-split rule stays in charge of whether the caret shows at all.
    var undoSplit = document.getElementById('swuUndoSplit');
    if (undoSplit) undoSplit.style.display = hasVersion ? '' : 'none';
    swuUpdateUndoMenuVisibility();
    btn.textContent = requiresConsent ? 'Request Undo' : 'Undo';
    btn.disabled = isBlocked;
    btn.title = isBlocked ? 'Your opponent has blocked undo requests.' : '';

    // Undo request popup: show to EVERY opponent of PENDING_UNDO_FROM.
    // ⚠ OWNER RULING 2026-09-26: the request goes to all opponents and the first Allow or Deny settles
    // it — it is not a vote. `otherPlayer = myPlayerID === 1 ? 2 : 1` asked exactly one seat, so above
    // two seats a request from seat 3 was shown to nobody (and a request from seat 1 was shown only to
    // seat 2, leaving seats 3 and 4 unable to answer a request they never saw).
    // Mirrors the server's OpponentsOf(): not me, and — in a team game — not my teammate, whose answer
    // the server would refuse anyway. swuTeamOf() returns the seat itself outside a team game, so this
    // is "every other live seat" in Twin Suns and byte-identical to the old behaviour at two seats.
    var pendingFrom = GetSWUDQVar('PENDING_UNDO_FROM');
    var requesterSeat = pendingFrom !== '' ? parseInt(pendingFrom, 10) : 0;
    var iMayAnswer = requesterSeat >= 1 && requesterSeat !== myPlayerID
        && (typeof window.swuTeamOf !== 'function'
            || window.swuTeamOf(requesterSeat) !== window.swuTeamOf(myPlayerID));
    if (iMayAnswer) {
        swuShowUndoRequestPopup(requesterSeat);
    } else {
        var reqModal = document.getElementById('swu-undo-request-modal');
        if (reqModal) reqModal.remove();
    }

    // Block prompt popup: show to every opponent of PENDING_BLOCK_PROMPT_FOR (the same audience as the request popup).
    var pendingBlock = GetSWUDQVar('PENDING_BLOCK_PROMPT_FOR');
    var blockSeat = pendingBlock !== '' ? parseInt(pendingBlock, 10) : 0;
    if (blockSeat >= 1 && blockSeat !== myPlayerID
        && (typeof window.swuTeamOf !== 'function' || window.swuTeamOf(blockSeat) !== window.swuTeamOf(myPlayerID))) {
        swuShowBlockPromptPopup(blockSeat);
    } else {
        var blkModal = document.getElementById('swu-block-prompt-modal');
        if (blkModal) blkModal.remove();
    }
}
</script>

<script>
// ── Leader / Base use landscape (wide) aspect ratio ───────────────────────────
window.RenderCardHTML = function(cardNumber, folder, maxHeight, action, showHover,
    overlay, borderColor, counters, actionDataOverride, id, rotate,
    lifeCounters, defCounters, atkCounters, controller, restriction,
    isBroken, onChain, isFrozen, gem, landscape, epicActionUsed,
    heatmapFunction, heatmapColorMap, mzId, overlayTypes, overlayDescriptorsJSON, hasForce) {
    // Force landscape ratio for leader and base zone cards. p1..p4 = the multiplayer table's second column (SWURenderSeatPair names
    // its zones by seat: p3Leader-0) — without it those leaders and bases came out as small portrait cards (owner, 2026-11-22).
    if (mzId && /^(my|their|p[1-4])(Leader|Base)-/.test(mzId)) {
        landscape = 1;
    }
    var html = Card(cardNumber, folder, maxHeight, action, showHover,
        overlay, borderColor, counters, actionDataOverride, id, rotate,
        lifeCounters, defCounters, atkCounters, controller, restriction,
        isBroken, onChain, isFrozen, gem, landscape, epicActionUsed,
        heatmapFunction, heatmapColorMap, mzId, overlayTypes, overlayDescriptorsJSON, hasForce);
    // Paint a face-down card with its owner's cosmetic back from the start. Every board update rebuilds
    // these <img>s; when they were born as the generic CardBack.webp and ApplyCosmeticCardBacks swapped
    // the src a frame later, WebKit painted each card back BLANK for a frame on every update — the
    // opponent's hand and both decks flickered whenever anything happened (bug report P-4).
    // data-cos-back is the swap's own idempotency mark, so the fallback sweep leaves these alone.
    if (cardNumber === 'CardBack' && mzId && typeof SwuCosmeticCardBackFor === 'function') {
        var backOwner = /^my/.test(mzId) ? 'my' : (/^their/.test(mzId) ? 'their' : '');
        // The multiplayer table's second column names its zones by seat (p3Hand-0): that seat's back.
        var backSeat = backOwner ? 0 : +((/^p(\d)/.exec(mzId) || [])[1] || 0);
        var back = backOwner ? SwuCosmeticCardBackFor(backOwner) : (backSeat ? SwuCosmeticCardBackForSeat(backSeat) : '');
        if (back) {
            back = String(back).replace(/'/g, '%27');
            html = html.replace(/src='[^']*CardBack\.webp'/, "src='" + back + "' data-cos-back='" + back + "'");
        }
    }
    return html;
};
</script>

<script>
// ── Cosmetics (Feature C): apply the viewer's window.SWU_COSMETICS to the board ──────
function ApplyCosmeticBackground() {
  try {
    var c = window.SWU_COSMETICS; if (!c || !c.background) return;
    // Set a CSS var the board rules reference, preserving their gradient layers.
    // One var covers both layouts (desktop .swu-board-bg and mobile #swuMobileRoot);
    // SWU_COSMETICS.background is already the correct (mobile/desktop) variant.
    document.documentElement.style.setProperty('--swu-cos-board', "url('" + c.background + "')");
  } catch (e) {}
}
if (document.readyState !== 'loading') ApplyCosmeticBackground();
else document.addEventListener('DOMContentLoaded', ApplyCosmeticBackground);

// The cosmetic back for one side of the board ('my' | 'their'), or '' when there is none.
// Twin Suns: card backs are per-seat and viewable by all — resolve each side to the CURRENT view's
// seat. 2-player (no swuView) falls back to the legacy my/their fields → byte-identical.
function SwuCosmeticCardBackFor(owner) {
  var c = window.SWU_COSMETICS; if (!c) return '';
  var myBack = c.myCardBack, theirBack = c.theirCardBack;
  if (c.seats && window.swuView) {
    myBack    = (c.seats[window.swuView.viewSeat] || {}).cardback || myBack;
    theirBack = (c.seats[window.swuView.oppSeat]  || {}).cardback || theirBack;
  }
  return (owner === 'my' ? myBack : (owner === 'their' ? theirBack : '')) || '';
}
// The back for a SEAT (the multiplayer table's second column names its zones p{n}…): that seat's own back when the game carries
// per-seat cosmetics, else the viewer's back for the viewer's seat and the opponent back for everyone else.
function SwuCosmeticCardBackForSeat(seat) {
  var c = window.SWU_COSMETICS; if (!c) return '';
  var own = c.seats && c.seats[seat] && c.seats[seat].cardback;
  if (own) return own;
  var me = window.swuView ? window.swuView.viewSeat : 0;
  return (+seat === +me ? c.myCardBack : c.theirCardBack) || '';
}

// Card backs: rewrite each face-down CardBack image to its OWNING side's back.
// RenderCardHTML already paints board card backs with the cosmetic back (see there); this sweep is the
// fallback for anything rendered through another path.
function ApplyCosmeticCardBacks() {
  if (!window.SWU_COSMETICS) return;
  var imgs = document.querySelectorAll("img[src*='/concat/CardBack.webp'], img[src$='CardBack.webp']");
  for (var i = 0; i < imgs.length; i++) {
    var img = imgs[i];
    var owner = img.closest("[id^='my']") ? 'my' : (img.closest("[id^='their']") ? 'their' : null);
    var seatEl = owner ? null : img.closest("[id^='p']");
    var seat = seatEl ? +((/^p(\d)[A-Z]/.exec(seatEl.id) || [])[1] || 0) : 0;
    if (!owner && !seat) continue;
    var back = owner ? SwuCosmeticCardBackFor(owner) : SwuCosmeticCardBackForSeat(seat);
    if (back && img.getAttribute('data-cos-back') !== back) {
      img.src = back;
      img.setAttribute('data-cos-back', back);   // idempotent guard (prevents observer loops)
    }
  }
}
// Re-apply ALL cosmetics together. Background + playmats are CSS-based and were applied once;
// the game re-renders the board via AJAX, so we re-apply all three on every board mutation
// (and on load) — same resilience the card backs already had. All three are idempotent.
function ApplyAllCosmetics() {
  ApplyCosmeticBackground();   // hoisted
  ApplyCosmeticPlaymats();     // hoisted
  ApplyCosmeticCardBacks();
}
(function () {
  function start() {
    ApplyAllCosmetics();
    if (!window.MutationObserver) return;
    var pending = false;
    var obs = new MutationObserver(function () {
      if (pending) return; pending = true;
      requestAnimationFrame(function () { pending = false; ApplyAllCosmetics(); });
    });
    obs.observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState !== 'loading') start();
  else document.addEventListener('DOMContentLoaded', start);
  window.addEventListener('load', ApplyAllCosmetics);
})();

// THE one reader of the viewer's "Show playmats" setting. Every surface that paints a mat must go
// through this — a second inline read is how the Twin Suns preview tiles ended up ignoring the toggle
// entirely (they were painted by swuRenderHomeStrips, which never consulted it).
function swuShowPlaymats() {
  if (!window.TCGSettings || typeof window.TCGSettings.get !== 'function') return true;
  return window.TCGSettings.get('ShowPlaymats', { rootName: 'SWUSim', type: 'boolean', defaultValue: true }) !== false;
}
window.swuShowPlaymats = swuShowPlaymats;

// Twin Suns home preview TILES: paint each opponent tile's per-seat mat IN PLACE (no innerHTML), so
// this can be driven from both triggers without wiping the target chips / active-turn classes the
// tiles carry. Seats are read off data-seat, so it works for any live seat set.
// Clearing falls back to the tile's own CSS panel background (--swu-surface), which is the correct
// "playmats off" look — the tile is still a readable panel, just without keyart.
function swuPaintHomeStripPlaymats() {
  try {
    var c = window.SWU_COSMETICS || {};
    var show = swuShowPlaymats();
    var TINT = 'rgba(10,10,10,0.72)';
    var strips = document.querySelectorAll('#swuHomeStrips .swu-home-strip[data-seat]');
    for (var i = 0; i < strips.length; i++) {
      var el   = strips[i];
      var seat = el.getAttribute('data-seat');
      var pm   = (c.seats && (c.seats[seat] || {}).playmat) || '';
      if (show && pm) {
        el.style.backgroundImage    = 'linear-gradient(' + TINT + ',' + TINT + "), url('" + pm + "')";
        el.style.backgroundSize     = 'cover';
        el.style.backgroundPosition = 'center';
        el.classList.add('has-playmat');
      } else {
        // Clear the INLINE declaration so the .swu-home-strip:not(.has-playmat) stylesheet rule takes
        // over and washes the whole tile — an inline 'none' would beat it.
        el.style.backgroundImage    = '';
        el.style.backgroundSize     = '';
        el.style.backgroundPosition = '';
        el.classList.remove('has-playmat');
      }
    }
  } catch (e) {}
}
window.swuPaintHomeStripPlaymats = swuPaintHomeStripPlaymats;

// Per-side playmats (desktop): paint each side's mat, honoring the viewer's Show-playmats toggle.
function ApplyCosmeticPlaymats() {
  try {
    var c = window.SWU_COSMETICS; if (!c) return;
    var show = swuShowPlaymats();
    // Transparent-black tint layered OVER the mat art (and under the arena HUD wash),
    // so the mat reads darker/uniform behind the cards. Layered into the same
    // background as the mat image → it only shows where a mat is set. Tune the alpha.
    var TINT = 'rgba(10,10,10,0.67)';
    var matBg = function (asset) { return "linear-gradient(" + TINT + "," + TINT + "), url('" + asset + "')"; };
    // Twin Suns: playmats are per-seat and viewable by all — the two board sides reflect the CURRENT
    // view's seats (bottom = viewSeat, top = oppSeat), so switching views shows the right seats' mats.
    // 2-player (no swuView) falls back to the legacy my/their fields → byte-identical.
    var myPlaymat = c.myPlaymat, theirPlaymat = c.theirPlaymat;
    if (c.seats && window.swuView) {
      myPlaymat    = (c.seats[window.swuView.viewSeat] || {}).playmat || myPlaymat;
      theirPlaymat = (c.seats[window.swuView.oppSeat]  || {}).playmat || theirPlaymat;
    }
    var top = document.querySelector('.swu-playmat-top');   // opponent side (desktop)
    var bot = document.querySelector('.swu-playmat-bot');   // my side (desktop)
    function paint(el, asset) {
      if (!el) return;
      if (show && asset) { el.style.backgroundImage = matBg(asset); el.style.display = 'block'; }
      else { el.style.display = 'none'; }
    }
    paint(bot, myPlaymat);
    paint(top, theirPlaymat);

    // Mobile: no dedicated playmat divs — the per-side mat backs each player's arena
    // row directly (cover/center = inner slice). Toggle .has-playmat for the overlay.
    var mMine   = document.querySelector('.swu-m-arena-row.is-mine');
    var mTheirs = document.querySelector('.swu-m-arena-row.is-theirs');
    function paintRow(el, asset) {
      if (!el) return;
      if (show && asset) { el.style.backgroundImage = matBg(asset); el.classList.add('has-playmat'); }
      else { el.style.backgroundImage = ''; el.classList.remove('has-playmat'); }
    }
    paintRow(mMine, myPlaymat);
    paintRow(mTheirs, theirPlaymat);

    // Twin Suns preview tiles ride the SAME apply path as the board halves. Without this a cosmetics
    // change (the 6s poller) or a toggle flip repainted the board and left the tiles stale until the
    // next unrelated board mutation happened to re-render them.
    swuPaintHomeStripPlaymats();
  } catch (e) {}
}
if (document.readyState !== 'loading') ApplyCosmeticPlaymats();
else document.addEventListener('DOMContentLoaded', ApplyCosmeticPlaymats);
window.ApplyCosmeticPlaymats = ApplyCosmeticPlaymats;   // re-callable when the toggle changes

// ── Live cosmetics poller: pick up opponent (or cross-device) cosmetic changes without a
// reload. Polls CosmeticsLive.php every 6s (paused when the tab is hidden); on any diff it
// swaps window.SWU_COSMETICS and re-applies. Idempotent apply funcs make repeats free.
(function () {
  function appBase(){ var p=location.pathname, i=p.indexOf('/TCGEngine/'); return i>=0?p.slice(0,i+11):'/TCGEngine/'; }
  function val(id){ var el=document.getElementById(id); return el ? el.value : ''; }
  var last = JSON.stringify(window.SWU_COSMETICS || {});
  function poll() {
    if (document.hidden) return;
    var gn = val('gameName'); if (!gn) return;
    var vp = val('viewerPerspective') || '1';
    var ak = val('authKey');   // carries the test sentinel so dev-tool seat overrides stay applied
    var url = appBase()+'SWUSim/CosmeticsLive.php?gameName='+encodeURIComponent(gn)+'&viewerPerspective='+encodeURIComponent(vp)+'&authKey='+encodeURIComponent(ak);
    var x = new XMLHttpRequest(); x.open('GET', url, true);
    x.onload = function () {
      if (x.status < 200 || x.status >= 300) return;
      var next; try { next = JSON.parse(x.responseText); } catch (e) { return; }
      if (!next || typeof next !== 'object' || Array.isArray(next)) return;
      // Empty payload ({}) = no session / no cosmetics — treat as "no change".
      if (!('background' in next) && !('myCardBack' in next) && !('theirCardBack' in next)) return;
      var s = JSON.stringify(next);
      if (s === last) return;
      last = s;
      window.SWU_COSMETICS = next;
      if (typeof ApplyAllCosmetics === 'function') ApplyAllCosmetics();
    };
    x.onerror = function () {};   // swallow blips; next tick retries
    x.send();
  }
  setInterval(poll, 6000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
})();
</script>

<!-- ── In-game Settings hub (gear menu) ─────────────────────────────────────── -->
<style>
  .swu-header-right { display: flex; align-items: center; gap: 8px; }
  /* ── Phase line, under the Round number ───────────────────────────────────────────────────────────
     Community ask (2026-08-31): players read the regroup phase as "the start of the next turn" rather
     than as a phase of its own, so the round structure — action phase ⇄ regroup phase — is invisible.
     The Round counter stays; this names the phase you are actually in, right beneath it.
     ⚠ NOT COLOUR-ONLY. The line always prints the phase NAME (and the regroup sub-step), so the accent
     is reinforcement, not the signal — it reads correctly in greyscale and to a colour-blind player.
     Sized off the existing .swu-round-label scale so it sits under the number without growing the
     header; `white-space: nowrap` because "REGROUP PHASE · Resource" must not wrap into the Undo
     button's row. */
  /* ⚠ ITS OWN FULL-WIDTH ROW, NOT A THIRD LINE IN THE ROUND COLUMN. #swuSidebarHeader is a
     space-between flex row, so a nowrap line inside its left column widens that column and shoves the
     Undo/gear cluster off the panel — measured: at "Regroup Phase · Resource" the buttons left the
     screen entirely and the text still clipped. On its own row the longest label fits with room spare. */
  .swu-phase-line { display: flex; align-items: center; gap: 6px;
    flex: 0 0 auto; padding: 7px 14px; border-bottom: 1px solid var(--swu-border);
    font: 700 10px/1 var(--swu-font-label); letter-spacing: 0.16em; text-transform: uppercase;
    white-space: nowrap; color: rgba(255,255,255,0.55); }
  /* Twin Suns house rules chip + its tap-to-open list (updateHouseRulesChip). Green like the waiting room's light. */
  .swu-hr-chip { appearance: none; -webkit-appearance: none; margin: 0; cursor: pointer; white-space: nowrap;
    padding: 3px 7px; border: 1px solid rgba(61,220,132,0.55); border-radius: 3px;
    background: rgba(61,220,132,0.12); color: #7fe8ad;
    font: 700 9px/1 var(--swu-font-label); letter-spacing: 0.14em; text-transform: uppercase; }
  .swu-hr-chip:hover, .swu-hr-chip[aria-expanded="true"] { background: rgba(61,220,132,0.22); }
  .swu-hr-pop { position: absolute; z-index: 60; top: calc(100% + 6px); right: 0; min-width: 180px;
    display: flex; flex-direction: column; gap: 4px; padding: 8px 10px; border-radius: 6px;
    border: 1px solid rgba(61,220,132,0.45); background: rgba(10,16,24,0.96); box-shadow: 0 6px 18px rgba(0,0,0,0.55);
    font: 500 12px/1.3 var(--swu-font-ui); color: rgba(255,255,255,0.9); white-space: nowrap; }
  .swu-hr-pop[hidden], .swu-hr-wrap[hidden] { display: none; }
  .swu-hr-pop-title { font: 700 9px/1 var(--swu-font-label); letter-spacing: 0.16em; text-transform: uppercase;
    color: #7fe8ad; margin-bottom: 2px; }
  .swu-phase-dot { width: 6px; height: 6px; border-radius: 50%; flex: 0 0 auto;
    background: currentColor; box-shadow: 0 0 6px currentColor; }
  .swu-phase-line[data-phase-kind="start"]   { color: rgba(255,255,255,0.62); }
  .swu-phase-line[data-phase-kind="action"]  { color: #d8ab34; }
  .swu-phase-line[data-phase-kind="regroup"] { color: #6fb6e8; }
  .swu-phase-line[data-phase-kind="end"]     { color: rgba(255,255,255,0.62); }
  .swu-gear-btn { background: transparent; border: 0; color: var(--accent); font-size: 40px;
    line-height: 1; cursor: pointer; padding: 2px 4px; filter: drop-shadow(0 0 4px var(--glow));
    transition: transform 140ms ease, color 140ms ease; }
  .swu-gear-btn:hover { color: #fff; transform: rotate(40deg); }
  .swu-settings-overlay { position: fixed; inset: 0; z-index: 10001; display: flex;
    align-items: center; justify-content: center; background: var(--overlay-scrim);
    backdrop-filter: blur(4px); -webkit-backdrop-filter: blur(4px); }
  /* The shared StyledConfirm/StyledAlert overlay (.sd-overlay, z-index 10000 in Core/StyledDialog.js) must
     sit ABOVE the gear settings overlay (10001) so a Concede / Return-to-Main-Menu confirmation opened FROM
     the settings menu appears on top of it, not behind. Both mount at <body>, so a plain z-index bump orders
     them (same stacking context — consistent across Chromium/Firefox/WebKit). */
  .sd-overlay { z-index: 10010 !important; }
  /* The shared bug-report modal (#bugReportOverlay, z-index 3001 in UILibraries) sits far below SWUSim's
     HUD overlays — the "Waiting for the other player" turn-miasma pill (4999), the mulligan modal (5000),
     the settings overlay (10001) — so it opened BEHIND them (e.g. the waiting pill covered it during a
     mulligan). Lift it above everything so Report Bug is always usable. */
  #bugReportOverlay { z-index: 10011 !important; }
  .swu-settings-panel { width: min(94vw, 640px); background: var(--surface-raised);
    border: 1px solid var(--border); border-radius: 12px;
    box-shadow: 0 18px 50px rgba(0,0,0,0.6); color: var(--text); overflow: hidden;
    display: flex; flex-direction: column; max-height: 88vh; }
  /* Two columns — settings left, hotkeys right — so the hotkey list can grow downward without
     pushing Cosmetics/Match/Report off the bottom. Single column by default and widened by the
     media query below: that way the narrow case needs no override, so a phone (where this same
     overlay is the mobile layout's menu too) gets the stacked panel by default rather than by
     undoing a desktop rule. Column order follows DOM order when stacked: settings, then hotkeys. */
  .swu-settings-body { display: grid; grid-template-columns: minmax(0, 1fr); overflow-y: auto; }
  .swu-settings-col { min-width: 0; }
  .swu-settings-col--keys { border-top: 1px solid var(--border); }
  @media (min-width: 620px) {
    /* Slightly wider left column: it holds the cosmetic <select>s, whose option text is far longer
       than a hotkey label. */
    .swu-settings-body { grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr); }
    /* Side by side, the divider between them is vertical, not horizontal. */
    .swu-settings-col--keys { border-top: 0; border-left: 1px solid var(--border); }
    /* Right column splits into two independently-scrolling halves: Hotkeys on top, Gamestate
       Bookmarks below, so a long bookmark list never pushes the hotkey reference off the panel.
       max-height is an EXPLICIT vh, not a percentage: a % height does not resolve against a
       flex/grid-STRETCHED parent in Firefox and WebKit, so a 50%/50% split silently collapses
       there. 88vh is the panel cap; the head is ~46px, hence ~76vh of body to divide.
       min-height:0 on the panes is what actually lets a flex child scroll instead of growing. */
    .swu-settings-col--keys { display: flex; flex-direction: column; max-height: 76vh; }
    /* The pane is the flex track; its BODY is the scroller, so the title stays put. min-height:0 on
       both is what lets a flex child shrink and scroll rather than growing to fit its content. */
    .swu-settings-pane { flex: 1 1 0; min-height: 0; display: flex; flex-direction: column; }
    .swu-settings-pane > .swu-settings-pane-body { flex: 1 1 auto; min-height: 0; overflow-y: auto; }
  }
  /* Stacked (narrow / mobile) keeps both panes in normal flow — the whole body already scrolls, and
     nesting scrollers inside it on a phone makes the list hard to reach. */
  .swu-settings-pane + .swu-settings-pane { border-top: 1px solid var(--border); }
  /* ── Fonts: ONE family for the whole menu ────────────────────────────────────────────────
     Nothing on the board sets a font-family on <body> — every element opts in explicitly — and this
     panel never did. So its rows, section titles and head fell through to the UA default, which is a
     SERIF, while the <select>s took the UA widget font and the .btn/<kbd> took --font-display /
     --swu-font-label. Four faces in one 640px panel.
     The panel now declares the board's UI face and everything inside inherits it; hierarchy is carried
     by size, weight, tracking and case, which the titles and key chips already have. Every rule below
     that used to name its own family now says `inherit` so there is exactly one place to change it.
     ⚠ Form controls do NOT inherit font in ANY engine — Chromium, Firefox and WebKit all reset
     <select>/<button>/<input> to a UA font — so the explicit opt-in is required, not belt-and-braces.
     ⚠ The button selector is deliberately (0,3,1): components.css's `button:not(.btn):not(.switch)`
     is (0,2,1) and button.css's `.btn { font-family: var(--font-display) }` is (0,1,0); a plain
     `.swu-settings-panel button` would only TIE the first and win on source order. */
  .swu-settings-panel { font-family: var(--swu-font-ui, "Aptos","Segoe UI Variable","Trebuchet MS",sans-serif); }
  .swu-settings-panel select, .swu-settings-panel input { font: inherit; }
  .swu-settings-panel .btn,
  .swu-settings-panel button:not(.btn):not(.switch) { font-family: inherit; }
  .swu-settings-head { display: flex; align-items: center; justify-content: space-between;
    padding: 14px 16px; border-bottom: 1px solid var(--border);
    /* Longhands, not the `font` shorthand: `inherit` is not a legal shorthand COMPONENT, so
       `font: 700 16px/1 inherit` is dropped whole — taking the size and weight with it. */
    font-weight: 700; font-size: 16px; line-height: 1;
    color: var(--accent-strong); letter-spacing: 0.02em; }
  .swu-settings-close { background: transparent; border: 0; color: var(--text-muted); font-size: 16px; cursor: pointer; }
  .swu-settings-close:hover { color: #fff; }
  .swu-settings-section { padding: 14px 16px; }
  .swu-settings-section-title { font-size: 12px; text-transform: uppercase; letter-spacing: 0.05em;
    color: var(--accent); margin-bottom: 8px; }
  .swu-settings-row { display: flex; align-items: center; justify-content: space-between;
    gap: 12px; padding: 6px 0; font-size: 14px; cursor: pointer; }
  .swu-settings-row input[type=checkbox] { width: 16px; height: 16px; cursor: pointer; }
  .swu-settings-row--stack { flex-direction: column; align-items: stretch; gap: 4px; cursor: default; }
  .swu-settings-row--stack > span { font-size: 12px; color: var(--accent); }
  .swu-gear-cos { width: 100%; padding: 7px 9px; border-radius: 7px; cursor: pointer;
    background: var(--surface-raised, rgba(8,15,25,0.6)); color: var(--text, #e8d5a8);
    border: 1px solid var(--border, rgba(255,255,255,0.14)); }
  /* Hotkeys list — a reference row, not a control, so no pointer affordance. The key chip keeps the
     same look the on-board <kbd> hints had, just relocated into the menu. */
  .swu-hotkey-row { cursor: default; }
  .swu-hotkey-key { flex: 0 0 auto; display: inline-block; min-width: 22px; text-align: center;
    background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18); border-radius: 4px;
    padding: 2px 7px; color: var(--text, #e8d5a8);
    /* font-family is NOT optional here: <kbd> carries a UA default of `monospace` in Chromium,
       Firefox AND WebKit, so simply omitting the family leaves the key caps in a third face. */
    font-family: inherit; font-weight: 600; font-size: 12px; line-height: 1.35; letter-spacing: 0.06em; }
  /* Gamestate bookmarks. No collapsible — every mount carries its own heading, so a nested summary
     just repeated it. Every <button> here carries !important: components.css's
     `button:not(.btn):not(.switch)` is (0,2,1) and outranks a plain class. */
  /* End-game mount only. The settings pane gets its height from the split column instead.
     Carries the family for that mount: inside the panel these rows inherit it, but the game-over
     overlay sets no font-family either, so without this they render in the UA serif there. */
  .swu-bm-scroll { max-height: 220px; overflow-y: auto;
    font-family: var(--swu-font-ui, "Aptos","Segoe UI Variable","Trebuchet MS",sans-serif); }
  .swu-bm-row { display: flex; align-items: center; justify-content: space-between; gap: 8px;
    padding: 6px 0; border-top: 1px solid var(--border); }
  .swu-bm-meta { min-width: 0; font-size: 12px; color: rgba(255,255,255,0.82); }
  .swu-bm-label { display: block; font-size: 11px; color: var(--text-muted);
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .swu-bm-load { flex: 0 0 auto; font-family: inherit !important; background: rgba(200,151,30,0.15) !important;
    color: rgba(200,151,30,0.95) !important; border: 1px solid rgba(200,151,30,0.35) !important;
    border-radius: 4px !important; font-size: 11px !important; padding: 5px 9px !important;
    cursor: pointer !important; }
  .swu-bm-load:hover { background: rgba(200,151,30,0.28) !important; }
  .swu-bm-empty { font-size: 12px; color: var(--text-muted); padding: 6px 0; }
  .swu-settings-link { display: inline-block; margin-top: 8px; color: var(--accent); font-size: 13px; text-decoration: none; }
  .swu-settings-link:hover { text-decoration: underline; }
  /* font-size is explicit because .btn sets none, leaving the UA <button> default — which is
     13.33px in Chromium/Firefox but 11px in WebKit, so Concede / Return / Report Bug rendered two
     sizes across engines inside the same menu. */
  .swu-settings-action { display: block; width: 100%; margin: 6px 0 0; font-size: 13px; }
  /* Collapsible Report/Block Player widget (shared by the gear menu + game-over overlay) */
  .swu-blockplayer { margin: 8px auto 0; max-width: 360px; text-align: left;
    font-family: var(--swu-font-ui, "Aptos","Segoe UI Variable","Trebuchet MS",sans-serif); }
  .swu-blockplayer-head { display: block; width: 100%; padding: 6px 0; background: transparent; border: 0;
    color: rgba(140,210,255,0.7); font-family: inherit; font-weight: 700; font-size: 12px; line-height: 1;
    text-transform: uppercase; letter-spacing: 0.05em; cursor: pointer; text-align: left; }
  .swu-blockplayer-head:hover { color: #cfe6fb; }
  .swu-blockplayer-body { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 12px;
    margin-top: 6px; padding: 8px 12px; background: rgba(8,15,25,0.5);
    border: 1px solid rgba(255,255,255,0.12); border-radius: 7px; }
  .swu-blockplayer-name { color: #f0e6c8; font-size: 14px; font-weight: 600; overflow: hidden;
    text-overflow: ellipsis; white-space: nowrap; }
  .swu-blockplayer-btn { flex: 0 0 auto; padding: 7px 16px; background: rgba(180,40,55,0.22);
    border: 1px solid rgba(220,80,95,0.6); border-radius: 6px; color: #ffd7dc;
    font-family: inherit; font-weight: 700; font-size: 13px; line-height: 1; cursor: pointer; }
  .swu-blockplayer-btn:hover { background: rgba(200,50,65,0.4); }
  .swu-blockplayer-actions { display: flex; flex-wrap: wrap; gap: 6px; }
  /* Report is not a block: amber, so the destructive red stays on Block alone. */
  .swu-reportplayer-btn { background: rgba(190,140,40,0.18); border-color: rgba(230,180,80,0.6); color: #ffe9b8; }
  .swu-reportplayer-btn:hover { background: rgba(210,160,50,0.34); }
  .swu-report-form { flex: 1 1 100%; display: flex; flex-direction: column; align-items: flex-end; gap: 6px; }
  .swu-report-note { box-sizing: border-box; width: 100%; min-height: 64px; resize: vertical; padding: 6px 8px;
    background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.18); border-radius: 6px; color: #f0e6c8;
    font-family: inherit; font-size: 13px; line-height: 1.35; }
  .swu-report-msg { flex: 1 1 100%; color: #cfe6fb; font-size: 13px; }
  .swu-report-msg:empty { display: none; }
  /* Sits inside the stats box, directly under the stats table. */
  #game-over-stats .swu-blockplayer { margin-top: 10px; padding-top: 10px; border-top: 1px solid rgba(255,255,255,0.12); }
  /* SWUConfirm now delegates to the shared StyledDialog (which self-injects its themed CSS);
     its bespoke .swu-confirm-* styles were removed. */
</style>
<?php
  require_once __DIR__ . '/../../Database/ConnectionManager.php';   // GetLocalMySQLConnection (used by LoadUserCosmetics)
  require_once __DIR__ . '/../../Database/functions.inc.php';
  require_once __DIR__ . '/../Cosmetics/Catalog.php';
  $swuGearUid = function_exists('LoggedInUser') ? LoggedInUser() : '';
  $swuGearCos = ($swuGearUid !== '' && $swuGearUid !== null) ? LoadUserCosmetics($swuGearUid) : null;
  // Mute: the ACCOUNT-level answer, or null when there is none (guest, or a logged-in account that
  // has never set it). null is load-bearing — it is what tells the client a browser-side choice is
  // eligible for promotion onto the account. See PlayerSettings.php.
  require_once __DIR__ . '/../PlayerSettings.php';
  $swuGearMute   = SWUSimAccountMuted($swuGearUid);
  // Card language (localized card art): the ACCOUNT value, or null when there is none. Same null
  // contract as mute: null is what lets a browser-side choice be promoted onto the account.
  $swuGearCardLang = SWUSimAccountCardLanguage($swuGearUid);
  // Turn off health bars: the ACCOUNT value, or null (guest / never set) — same null contract as mute.
  $swuGearHideHB = SWUSimAccountHideHealthBars($swuGearUid);
  // "Home Panels Layout" (owner 2026-11-22): offered where there is something to switch — a 3/4-player game that is not 1v1 Always
  // Two, on a desktop/tablet (phones always get the Home panels). Pre-checked from the server's own reading of the choice
  // (SWUTableHomePanelsPreferred: this browser's cookie, else the account), since that is what picked this page's layout.
  $swuGearHomePanelsRow = function_exists('SWUTableHomePanelsPreferred') && in_array(count(GetSeatOrderArray()), [3, 4], true)
      && !(function_exists('SWUAlwaysTwoSharedSeat') && SWUAlwaysTwoSharedSeat()) && !(function_exists('SWUSimIsMobileRequest') && SWUSimIsMobileRequest());
  $swuGearHomePanelsOn = $swuGearHomePanelsRow && SWUTableHomePanelsPreferred();
  $swuGearLogged = ($swuGearUid !== '' && $swuGearUid !== null && intval($swuGearUid) > 0);

  // Seat -> public username, for every seat whose player is LOGGED IN.
  // ⚠ THIS IS A PRODUCER FOR TWO EXISTING CONSUMERS THAT NEVER HAD ONE: chat labels
  // (Core/jsInclude.js _ChatPlayerLabel) and SWUBuildBlockPlayerWidget above. Until now nothing in
  // the repo assigned window.SWU_SEAT_USERNAMES, so chat always fell back to "P1"/"P2" and the
  // Block Player widget returned null for everybody (it bails when the viewer has no name).
  // ⚠ ONLY REAL USERNAMES GO IN. MatchSeatDisplayNames substitutes "Guest PN" for an anonymous seat,
  // and both consumers read a MISSING entry as "this seat is not logged in" — publishing the
  // fallback would label a guest as an account and offer a Block button that cannot work. So the
  // seat list is gated on userId > 0 rather than on the display string.
  $swuSeatNames = [];
  // Every seat's DISPLAY name, guests included ("Guest PN") — for UI that just labels a seat (the player picker).
  // Kept apart from $swuSeatNames because that map's missing entries MEAN "not logged in".
  $swuSeatDisplayNames = [];
  require_once __DIR__ . '/../MatchFlow.php';
  if (isset($gameName) && function_exists('SWUReadMatchRef') && function_exists('MatchSeatDisplayNames')) {
      $swuRef = SWUReadMatchRef($gameName);
      $swuMatch = ($swuRef !== null && !empty($swuRef['matchId'])) ? SWUReadMatch($swuRef['matchId']) : null;
      if (is_array($swuMatch) && !empty($swuMatch['players'])) {
          $swuNames = MatchSeatDisplayNames($swuMatch);
          foreach ($swuNames as $swuSeat => $swuName) $swuSeatDisplayNames[strval($swuSeat)] = strval($swuName);
          foreach ($swuMatch['players'] as $swuSeatKey => $swuPlayer) {
              $swuSeat = intval($swuSeatKey);
              if ($swuSeat < 1 || intval($swuPlayer['userId'] ?? 0) <= 0) continue;   // guest seat
              $swuName = strval($swuNames[$swuSeat] ?? '');
              if ($swuName !== '') $swuSeatNames[strval($swuSeat)] = $swuName;
          }
      }
  }
  // A bot seat has no account, so MatchSeatDisplayNames calls it "Guest P2". Name it for what it is — in the log
  // and the player picker. DISPLAY names only: it is not an account (no Block button, not in $swuSeatNames).
  if (function_exists('GetSWUBotPlayers')) {
      foreach (GetSWUBotPlayers() as $swuBotSeat) {
          if (intval($swuBotSeat) >= 1) $swuSeatDisplayNames[strval(intval($swuBotSeat))] = SWUBotSeatDisplayName(intval($swuBotSeat));
      }
  }
  // MATCHLESS games (goldfish / hotseat) never create a match record — SWUReadMatchRef returns null
  // above, so the loop cannot name anyone and chat would read "P1" for a logged-in player asking why
  // their own name is missing. Same fallback shape SWUBuildCosmeticsPayload already uses for these
  // modes: prefer the match snapshot, else resolve the LOGGED-IN VIEWER from their own session.
  // ⚠ Only the viewer's OWN seat can be filled this way. In goldfish seat 2 is a dummy and in hotseat
  //   it is the same physical person on the same browser — neither is a known account, so they stay
  //   anonymous and keep reading "P2". That also keeps the Block Player widget correctly hidden in
  //   these modes: it needs BOTH names, and there is nobody to block.
  if (empty($swuSeatNames) && $swuGearLogged && intval($playerID) >= 1) {
      require_once __DIR__ . '/../../Core/MatchHistory.php';
      $swuSelfConn = function_exists('GetLocalMySQLConnection') ? GetLocalMySQLConnection() : null;
      if ($swuSelfConn) {
          $swuSelfName = MatchHistoryUsername($swuSelfConn, $swuGearUid);
          $swuSelfConn->close();
          if ($swuSelfName !== null && $swuSelfName !== '') $swuSeatNames[strval(intval($playerID))] = $swuSelfName;
      }
  }
?>
<script>
  window.SWU_LOGGED_IN   = <?= $swuGearLogged ? 'true' : 'false' ?>;
  window.SWU_ACCOUNT_MUTE = <?= $swuGearMute === null ? 'null' : ($swuGearMute ? 'true' : 'false') ?>;
  window.SWU_ACCOUNT_CARD_LANGUAGE = <?= $swuGearCardLang === null ? 'null' : json_encode($swuGearCardLang) ?>;
  window.SWU_ACCOUNT_HIDE_HEALTH_BARS = <?= $swuGearHideHB === null ? 'null' : ($swuGearHideHB ? 'true' : 'false') ?>;
  // Always an object (never undefined) so a consumer can index it without a guard. Empty = a game
  // in which nobody is logged in, or one played outside the match system.
  window.SWU_SEAT_USERNAMES = <?= json_encode((object)$swuSeatNames, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  // Seat -> display name for EVERY seat of a match game ("Guest PN" for a guest); empty outside the match system.
  window.SWU_SEAT_DISPLAY_NAMES = <?= json_encode((object)$swuSeatDisplayNames, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  window.SWU_VIEWER_SEAT = <?= intval($playerID) ?>;   // 0 for a spectator ('S')
  // Chat names read "username (PN)" at a multiplayer table (owner request 2026-09-22); 1v1 keeps the bare name.
  window.CHAT_SEAT_SUFFIX = <?= (function_exists('GetSeatOrderArray') && count(GetSeatOrderArray()) >= 3) ? 'true' : 'false' ?>;
  <?php
    // Whisper chat (spec 2026-09-17-swusim-twinsuns-whisper-chat-design.md). Other seats come from SeatOrder,
    // NOT LiveSeats, so eliminated players stay whisperable. Empty for spectators and < 3-seat games.
    $swuWhisperSeats = [];
    $swuWhisperViewer = ctype_digit(strval($playerID)) ? intval($playerID) : 0;
    if ($swuWhisperViewer > 0 && function_exists('GetSeatOrderArray')) {
        $swuWhisperAll = GetSeatOrderArray();
        if (count($swuWhisperAll) >= 3) {
            foreach ($swuWhisperAll as $swuWhisperSeat) {
                if ($swuWhisperSeat !== $swuWhisperViewer) $swuWhisperSeats[] = $swuWhisperSeat;
            }
        }
    }
    $swuWhisperTeam = function_exists('SWUIsTeamGame') && SWUIsTeamGame();
  ?>
  window.SWU_WHISPER = <?= json_encode(['seats' => $swuWhisperSeats, 'team' => $swuWhisperTeam]) ?>;
  (function () {
    var cfg = window.SWU_WHISPER || { seats: [], team: false };
    if (!cfg.seats || cfg.seats.length === 0) return;
    var viewer = parseInt(window.SWU_VIEWER_SEAT, 10) || 0;
    function seatName(s) { return (typeof _ChatPlayerLabel === 'function') ? _ChatPlayerLabel({ playerID: s, playerLabel: 'P' + s }) : 'P' + s; }
    function build() {
      var controls = document.getElementById('chatWidgetControls');
      var input = document.getElementById('chatText');
      if (!controls || !input || document.getElementById('swuWhisperRow')) return;   // muted chat has no input
      var row = document.createElement('div');
      row.id = 'swuWhisperRow';
      row.className = 'swu-whisper-row';
      var boxes = [];
      function addBox(text, seats) {
        var lab = document.createElement('label');
        var cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.setAttribute('data-seats', seats.join(','));
        cb.addEventListener('change', function () { lab.classList.toggle('is-on', cb.checked); refresh(); });
        lab.appendChild(cb);
        lab.appendChild(document.createTextNode(text));
        row.appendChild(lab);
        boxes.push({ cb: cb, seats: seats });
      }
      if (cfg.team) {
        // Team Suns: seat parity (1,3 red · 2,4 blue) — same rule as SWUTeamOf / ChatWhisperPolicy.
        var mates = cfg.seats.filter(function (s) { return (s % 2) === (viewer % 2); });
        if (mates.length === 0) return;
        addBox('Team only', mates);
      } else {
        var head = document.createElement('span');
        head.className = 'swu-whisper-head';
        head.textContent = 'Whisper:';
        row.appendChild(head);
        cfg.seats.forEach(function (s) { addBox(seatName(s), [s]); });
      }
      function selected() {
        var seen = {};
        boxes.forEach(function (b) { if (b.cb.checked) b.seats.forEach(function (s) { seen[s] = true; }); });
        return Object.keys(seen).map(function (s) { return parseInt(s, 10); }).sort(function (a, b) { return a - b; });
      }
      function refresh() {
        var t = selected();
        row.classList.toggle('is-active', t.length > 0);
        if (input.disabled) return;                       // leave the "Chat disabled" placeholder alone
        input.placeholder = t.length > 0 ? 'Whisper to ' + t.map(seatName).join(', ') + '…' : 'Message...';
        input.title = '';
      }
      window.TCGChatWhisperTargets = selected;
      // (the kick-vote overlay is set up further down, in its own IIFE)
      controls.parentNode.insertBefore(row, controls);   // sticky: nothing clears the boxes after a send
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', build);
    else build();
  })();

  // ── Inactivity clock + kick vote (spec 2026-09-17-swusim-inactivity-timer-and-kick-design.md) ──
  // The prompt is deliberately NOT a decision-queue entry: AllQueuesEmpty() scans every seat, so a DQ
  // prompt would freeze the table AND block the stalled player from acting — and acting is exactly how
  // they cancel the vote. So it is a fixed-position overlay OUTSIDE the zone containers (ClearSelectionMode
  // removes decision modals on EVERY board update; this survives) kept alive by an idempotent ensure()
  // on a light interval, the same pattern as swuEnsureEndGameToggle.
  (function () {
    var state = null;          // last presence payload
    var localDeadline = 0;     // ms epoch, for smooth local ticking between polls
    var HOST_ID = 'swuKickVote';

    window.TCGPresenceSink = function (presence) {
      if (!presence || typeof presence !== 'object') { state = null; render(); return; }
      if (typeof NotePresenceVersion === 'function') NotePresenceVersion(presence.v);
      state = presence;
      localDeadline = (presence.onClock && presence.onClock.remaining >= 0)
        ? Date.now() + (parseInt(presence.onClock.remaining, 10) * 1000) : 0;
      render();
    };

    function host() {
      var el = document.getElementById(HOST_ID);
      if (el) return el;
      el = document.createElement('div');
      el.id = HOST_ID;
      el.className = 'swu-kick-host';
      document.body.appendChild(el);
      return el;
    }

    function secondsLeft() {
      if (!localDeadline) return null;
      return Math.max(0, Math.round((localDeadline - Date.now()) / 1000));
    }

    function render() {
      var el = host();
      if (!state) { el.innerHTML = ''; el.classList.remove('is-open'); return; }
      var vote = state.vote;
      var clock = state.onClock;
      var viewer = parseInt(window.SWU_VIEWER_SEAT, 10) || 0;
      var html = '';

      // The waiting line: who the game is waiting on, and how long they have left.
      if (clock && clock.seat) {
        var left = secondsLeft();
        var mine = (parseInt(clock.seat, 10) === viewer);
        // The target is warned in their last 20s (SWU_CLOCK_WARN_SECONDS); everyone else sees the quiet
        // waiting line a little earlier (30s), so a stall is visible BEFORE any prompt appears.
        var showFrom = mine ? 20 : 30;
        if (left !== null && (clock.warn || left <= showFrom || vote)) {
          html += '<div class="swu-kick-clock' + (mine ? ' is-you' : '') + '">'
                + (mine ? 'You have <b>' + left + 's</b> to act — the other players can vote to remove you'
                        : 'Waiting for <b>' + escapeName(clock.name) + '</b> — ' + left + 's')
                + '</div>';
        }
      }

      // The vote prompt: only for seats allowed to vote on this target.
      if (vote && vote.canVote) {
        var title = (vote.reason === 'disconnect')
          ? '<b>' + escapeName(vote.name) + '</b> disconnected. Kick them?'
          : 'Kick <b>' + escapeName(vote.name) + '</b>?';
        var tally = (vote.needed > 1)
          ? '<div class="swu-kick-tally">' + (vote.yes || []).length + ' of ' + vote.needed + ' votes</div>' : '';
        html += '<div class="swu-kick-prompt" role="dialog" aria-live="polite">'
              + '<div class="swu-kick-title">' + title + '</div>' + tally
              + '<div class="swu-kick-actions">'
              + (vote.youVoted
                  ? '<span class="swu-kick-voted">You voted to kick — waiting for the others</span>'
                  : '<button id="swuKickYes" type="button" class="swu-kick-yes">Kick ' + escapeName(vote.name) + '</button>')
              + '<button id="swuKickWait" type="button" class="swu-kick-wait">Wait another '
              + (parseInt(vote.waitSeconds, 10) || 20) + ' seconds</button>'
              + '</div></div>';
      }

      el.innerHTML = html;
      el.classList.toggle('is-open', html !== '');
      var yes = document.getElementById('swuKickYes');
      if (yes) yes.onclick = function () { SubmitInput(10021, '&cardID=' + encodeURIComponent(state.vote.target)); };
      var wait = document.getElementById('swuKickWait');
      if (wait) wait.onclick = function () { SubmitInput(10022, '&cardID=' + encodeURIComponent(state.vote.target)); };
    }

    function escapeName(n) {
      return String(n == null ? '' : n).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    // Tick locally so the countdown moves between polls, and re-assert the overlay if a re-render
    // removed it (belt and braces: it lives outside the zone containers, but the board can be rebuilt).
    window.setInterval(function () { if (state) render(); }, 1000);
    window.swuKickVoteState = function () { return state; };   // read by the cross-browser probe
  })();
</script>
<div id="swuSettingsOverlay" class="swu-settings-overlay" style="display:none;" onclick="if(event.target===this)swuCloseSettings()">
  <div class="swu-settings-panel" role="dialog" aria-modal="true">
    <div class="swu-settings-head"><span>Settings</span>
      <button class="swu-settings-close" onclick="swuCloseSettings()" aria-label="Close">&#10005;</button></div>
    <?php
      // Hotkeys — the board used to carry a <kbd> chip beside Pass / Take Initiative and a hint strip
      // at the midline. Those were permanent furniture for something you learn once, so they were
      // removed and the shortcuts live here instead.
      //
      // Keep this list in step with the handlers: Space / I / W are the keydown listeners further up
      // this file, U is Core/UILibraries' shared Hotkeys(), Esc is the overlay's own listener.
      // Deliberately NOT listed: S (SubmitInput 10005) is a legacy dev save-snapshot that answers
      // "Versions are created automatically when a game result is recorded" once the asset-versioning
      // adapter is on — a live key, but not one to advertise to players.
      $swuHotkeys = [
        // Keep labels short: the column is ~half the panel, so a long one wraps to two lines.
        ['Space', 'Pass / decline a prompt'],
        ['I',     'Take / keep the initiative'],
        ['U',     'Undo'],
      ];
      if (function_exists('SWUGameMode') && SWUGameMode() === 'hotseat') {
        $swuHotkeys[] = ['W', 'Switch player'];
      }
      $swuHotkeys[] = ['Esc', 'Close this menu'];
    ?>
    <!-- Two columns: settings on the left, the (growing) hotkey reference on the right. Collapses to
         a single column on a narrow viewport — see .swu-settings-body. -->
    <div class="swu-settings-body">
    <div class="swu-settings-col swu-settings-col--main">
    <div class="swu-settings-section">
      <div class="swu-settings-section-title">Cosmetics</div>
      <label class="swu-settings-row"><span>Show playmats</span>
        <input type="checkbox" id="swuSetShowPlaymats"></label>
      <label class="swu-settings-row"><span>Mute sounds</span>
        <input type="checkbox" id="swuSetMuteSounds"></label>
      <label class="swu-settings-row"><span>Card language</span>
        <select id="swuSetCardLanguage">
          <option value="en">English</option>
          <option value="es">Español</option>
          <option value="it">Italiano</option>
          <option value="fr">Français</option>
        </select></label>
      <label class="swu-settings-row"><span>Card motion</span>
        <input type="checkbox" id="swuSetCardMotion"></label>
      <label class="swu-settings-row" title="Stops the arena frame and turn indicator from pulsing. Lowers CPU/GPU use on slower computers."><span>Reduce board animations</span>
        <input type="checkbox" id="swuSetReduceBoardAnim"></label>
      <label class="swu-settings-row"><span>Turn off health bars</span>
        <input type="checkbox" id="swuSetHideHealthBars"></label>
      <?php if ($swuGearHomePanelsRow): ?>
      <label class="swu-settings-row" title="3–4 player games: show the Home panels instead of the table. Reloads the board."><span>Home Panels Layout</span>
        <input type="checkbox" id="swuSetHomePanels"<?= $swuGearHomePanelsOn ? ' checked' : '' ?>></label>
      <?php endif; ?>
      <?php if ($swuGearCos !== null): ?>
        <label class="swu-settings-row swu-settings-row--stack"><span>Background</span>
          <?= SWUCosmeticSelectHtml('background', $swuGearCos['background']['id'], 'swu-gear-cos') ?></label>
        <label class="swu-settings-row swu-settings-row--stack"><span>Card back</span>
          <?= SWUCosmeticSelectHtml('cardback', $swuGearCos['cardback']['id'], 'swu-gear-cos') ?></label>
        <label class="swu-settings-row swu-settings-row--stack"><span>Playmat</span>
          <?= SWUCosmeticSelectHtml('playmat', $swuGearCos['playmat']['id'], 'swu-gear-cos') ?></label>
      <?php endif; ?>
    </div>
    <div class="swu-settings-section" id="swuSettingsMatchSection" style="display:none; border-top:1px solid var(--border);">
      <div class="swu-settings-section-title">Match</div>
      <button class="btn btn-danger swu-settings-action" onclick="SWUGearConcede(false)">Concede Game</button>
      <!-- Bo3 only. Hidden by default and revealed by swuOpenSettings once EndGameInfo confirms a LIVE
           best-of-3, so a Bo1 player never sees a control that cannot apply to them. Conceding the
           series is a separate, explicitly-labelled button rather than a hidden escalation of
           "Concede": before this, ANY concede in a live Bo3 forfeited the whole match with no way to
           give up just the current game. -->
      <button class="btn btn-danger swu-settings-action" id="swuGearForfeitMatch" style="display:none;"
              onclick="SWUGearForfeitMatch()">Forfeit Match</button>
      <button class="btn btn-primary swu-settings-action" onclick="SWUGearConcede(true)">Return to Main Menu</button>
      <!-- The floating utility bar has carried a Copy Spectator Link button for a while, but nobody
           finds it there — the gear menu is where players look for "share this game". Same handler,
           so there is one implementation and one link format. Hidden for spectators (a spectator
           must not be able to mint links into a private game) and revealed by swuOpenSettings. -->
      <button class="btn swu-settings-action" id="swuGearCopySpectate" style="display:none;"
              onclick="SWUGearCopySpectatorLink()">Copy Spectator Link</button>
      <div id="swuSettingsBlockMount"></div>
    </div>
    <!-- The spectator's way out. The Match section above is player-only (its Return to Main Menu routes
         through SWUGearConcede, which refuses a non-seat), so without this a spectator had no exit in the
         gear menu at all. Plain navigation: a spectator has nothing to concede and announces nothing.
         Revealed by swuOpenSettings for non-players only. -->
    <div class="swu-settings-section" id="swuSettingsSpectatorSection" style="display:none; border-top:1px solid var(--border);">
      <div class="swu-settings-section-title">Spectating</div>
      <button class="btn btn-primary swu-settings-action" onclick="swuCloseSettings(); SWUGoMainMenu();">Return to Main Menu</button>
    </div>
    <div class="swu-settings-section" style="border-top:1px solid var(--border);">
      <div class="swu-settings-section-title">Report</div>
      <button class="btn swu-settings-action" onclick="SWUReportBug()">Report Bug</button>
    </div>
    </div><!-- /col--main -->
    <div class="swu-settings-col swu-settings-col--keys">
    <!-- Each pane keeps its title FIXED and scrolls only its body: the panes are short (they split the
         column), so a title inside the scroller would slide out of view and leave an unlabelled list. -->
    <div class="swu-settings-section swu-settings-pane">
      <div class="swu-settings-section-title">Hotkeys</div>
      <div class="swu-settings-pane-body">
      <?php foreach ($swuHotkeys as [$swuKey, $swuWhat]): ?>
        <div class="swu-settings-row swu-hotkey-row"><span><?= htmlspecialchars($swuWhat, ENT_QUOTES) ?></span>
          <kbd class="swu-hotkey-key"><?= htmlspecialchars($swuKey, ENT_QUOTES) ?></kbd></div>
      <?php endforeach; ?>
      </div>
    </div>
    <!-- Bottom half of the right column. Hidden entirely in a public lobby, in which case Hotkeys
         takes the whole column back (a display:none flex item claims no space). -->
    <div class="swu-settings-section swu-settings-pane" id="swuBookmarksSection" style="display:none;">
      <div class="swu-settings-section-title">Gamestate Bookmarks <span id="swuBookmarksCount"></span></div>
      <div class="swu-settings-pane-body" id="swuBookmarksMount"></div>
    </div>
    </div><!-- /col--keys -->
    </div><!-- /swu-settings-body -->
  </div>
</div>
<script>
  function swuOpenSettings() {
    var ov = document.getElementById('swuSettingsOverlay'); if (!ov) return;
    // Move the overlay to <body> so its z-index (10001) competes in the top-level stacking
    // context — otherwise the board's transformed wrapper traps it below the body-level
    // turn-miasma "Waiting for the other player" pill (z 4999). Idempotent across re-opens.
    if (ov.parentNode !== document.body) document.body.appendChild(ov);
    var t = document.getElementById('swuSetShowPlaymats');
    if (t && typeof window.swuShowPlaymats === 'function') t.checked = window.swuShowPlaymats();
    // The one checkbox shows the EFFECTIVE answer (browser choice, else account default) — there is
    // deliberately no "following your profile" hint: the box itself is the mute status.
    var m = document.getElementById('swuSetMuteSounds');
    if (m && typeof window.swuSoundsMuted === 'function') m.checked = window.swuSoundsMuted();
    // Card language shows the EFFECTIVE value (browser choice, else account, else English), like mute.
    var cl = document.getElementById('swuSetCardLanguage');
    if (cl && window.SWUCardI18n) cl.value = window.SWUCardI18n.effectiveLanguage();
    // Card motion (zone slides + attack lunge). Read through TCGCardMotion.isEnabled rather than
    // TCGSettings directly: its default honours prefers-reduced-motion, so a player who has asked the
    // OS for reduced motion sees this unchecked without ever having touched it.
    // Turn off health bars shows the EFFECTIVE value (browser choice, else account), like mute.
    var hhb = document.getElementById('swuSetHideHealthBars');
    if (hhb && typeof window.swuHealthBarsHidden === 'function') hhb.checked = window.swuHealthBarsHidden();
    var cm = document.getElementById('swuSetCardMotion');
    if (cm && window.TCGCardMotion) cm.checked = window.TCGCardMotion.isEnabled('SWUSim');
    // Reduce board animations: EFFECTIVE value (browser choice, else the OS reduced-motion preference).
    var rba = document.getElementById('swuSetReduceBoardAnim');
    if (rba && typeof window.swuBoardAnimationsReduced === 'function') rba.checked = window.swuBoardAnimationsReduced();
    // Match actions are player-only (hidden for spectators / non-players).
    var ms = document.getElementById('swuSettingsMatchSection');
    if (ms) {
      var pf = document.getElementById('playerID');
      var pid = pf ? parseInt(pf.value || '', 10) : NaN;
      var isPlayer = swuViewerIsSeatedPlayer(pid);
      ms.style.display = isPlayer ? 'block' : 'none';
      // Spectators get their own Return to Main Menu — except in the SWU-PGN replay viewer, which adds
      // its own "Replay" section with one (SwuPgnViewerClient.js addMenuExit); never show two.
      var ss = document.getElementById('swuSettingsSpectatorSection');
      if (ss) ss.style.display = (!isPlayer && !document.getElementById('swupgnSettingsSection')) ? 'block' : 'none';
      // Copy Spectator Link: seated players only. A PRIVATE game needs the per-game spectator key to
      // exist (it rides in the link); a PUBLIC game needs no key, so the button is simply available.
      var cs = document.getElementById('swuGearCopySpectate');
      if (cs) {
        var keyEl = document.getElementById('spectatorAuthKey');
        var privEl = document.getElementById('privateSpectatorAuthRequired');
        var isPriv = !!(privEl && privEl.value === '1');
        var hasKey = !!(keyEl && keyEl.value);
        cs.style.display = (isPlayer && (isPriv ? hasKey : true)) ? '' : 'none';
      }
      // Reveal "Forfeit Match" only in a LIVE best-of-3. Asked here rather than trusted from a global:
      // ⚠ window.SWU_MATCH_BESTOF is READ below for the Block widget but is never SET anywhere in the
      // codebase — a consumer with no producer, so that liveBo3 flag is permanently false. This fetch
      // is the only real source, so it also populates the global (correct from the next open onward).
      var fm = document.getElementById('swuGearForfeitMatch');
      if (fm) {
        fm.style.display = 'none';
        if (isPlayer) {
          var gnEl2 = document.getElementById('gameName'), akEl2 = document.getElementById('authKey');
          fetch('./SWUSim/EndGameInfo.php?gameName=' + encodeURIComponent(gnEl2 ? gnEl2.value : '')
                + '&playerID=' + encodeURIComponent(pid)
                + '&authKey=' + encodeURIComponent(akEl2 ? akEl2.value : ''))
            .then(function(r){ return r.json(); })
            .then(function(info){
              if (info && info.bestOf) window.SWU_MATCH_BESTOF = info.bestOf;
              if (info && info.isMatch && info.bestOf === 3 && info.matchState !== 'complete') {
                fm.style.display = '';
              }
            })
            .catch(function(){ /* leave it hidden — never offer an action we could not confirm */ });
        }
      }
      // (Re)build the collapsible Block Player widget for the current opponent.
      var bm = document.getElementById('swuSettingsBlockMount');
      if (bm) {
        bm.innerHTML = '';
        if (isPlayer && typeof SWUBuildBlockPlayerWidget === 'function') {
          var w = SWUBuildBlockPlayerWidget({ liveBo3: (window.SWU_MATCH_BESTOF === 3) });
          if (w) bm.appendChild(w);
        }
      }
    }
    // Gamestate bookmarks. Rendered on every open so the list is current; the renderer hides its own
    // section in a public game (BookmarksInfo.php answers isPrivate:false there).
    swuRenderBookmarksPanel(document.getElementById('swuBookmarksMount'));
    ov.style.display = 'flex';
  }
  function swuCloseSettings() { var ov = document.getElementById('swuSettingsOverlay'); if (ov) ov.style.display = 'none'; }
  // SWUConfirm is now a thin shim over the shared StyledDialog primitive — the bespoke modal
  // and its CSS were removed. Callback-style signature preserved so existing call sites are unchanged.
  function SWUConfirm(message, onConfirm, opts) {
    StyledConfirm(message, opts || {}).then(function(ok) { if (ok && typeof onConfirm === 'function') onConfirm(); });
  }
  window.SWUConfirm = SWUConfirm;
  // Does the viewer hold a SEAT in this game (as opposed to spectating)?
  //
  // ⚠ This deliberately does NOT ask "is it seat 1 or 2". A SPECTATOR is seat 0 — window.SWU_VIEWER_SEAT
  // is 0 for 'S' — so the seat-1-or-2 test never distinguished spectators from players in the first
  // place; it encoded "this game has two seats", which stopped being true with Twin Suns. It hid the
  // whole gear-menu Match section from seats 3 and 4, so they had no Concede and no Return to Main Menu.
  //
  // SeatOrderData/LiveSeatsData are digit strings ("1234"). A game that ships neither predates Twin Suns
  // and is two-seat, hence the fallback.
  function swuViewerIsSeatedPlayer(pid) {
    if (!(pid >= 1)) return false;                       // 0 / NaN = spectator
    var order = String(window.SeatOrderData || window.LiveSeatsData || '').trim();
    if (!order.length) return pid <= 2;
    return order.indexOf(String(pid)) !== -1;
  }
  window.swuViewerIsSeatedPlayer = swuViewerIsSeatedPlayer;

  // Concede from the gear menu. Live Bo3 forfeits the whole match (10007); otherwise the game (10006).
  function SWUGearConcede(goHome) {
    var pf = document.getElementById('playerID');
    var pid = pf ? parseInt(pf.value || '', 10) : NaN;
    if (!swuViewerIsSeatedPlayer(pid)) return; // spectators can't concede
    // 1P practice (goldfish): there is no opponent to concede to, so "Return to Main Menu" (goHome)
    // just closes the solo game and leaves — no concede confirm prompt. "Concede" (goHome=false) still
    // prompts. The server re-checks the mode, so this is inert outside goldfish.
    if (goHome && window.SWUIsGoldfish) {
      SubmitInput('10006', '');       // end the solo game
      swuCloseSettings();
      if (typeof SWUGoMainMenu === 'function') SWUGoMainMenu();
      return;
    }
    var gnEl = document.getElementById('gameName');
    var akEl = document.getElementById('authKey');
    var gn = gnEl ? gnEl.value : '';
    var ak = akEl ? akEl.value : '';
    function act(liveBo3) {
      var msg = liveBo3
        ? 'Concede the whole match? This forfeits the entire series.'
        : 'Concede this game? This will immediately count as a loss for you.';
      SWUConfirm(msg, function() {
        SubmitInput(liveBo3 ? '10007' : '10006', '');
        swuCloseSettings();
        if (goHome && typeof SWUGoMainMenu === 'function') SWUGoMainMenu();
      }, { confirmLabel: 'Concede', danger: true });
    }
    // ⚠ "Concede" IS NOW ALWAYS THE CURRENT GAME. This used to derive liveBo3 from EndGameInfo and
    // silently escalate to a whole-match forfeit (10007) in any live Bo3 — so a player who wanted to
    // give up one game had no way to do it, and the only concede available forfeited the series.
    // Forfeiting the series is now its own explicitly-labelled button (SWUGearForfeitMatch).
    // "Return to Main Menu" (goHome) still asks first, because LEAVING a live series is a forfeit —
    // that path keeps the original behaviour and its own confirm wording.
    if (!goHome) { act(false); return; }
    fetch('./SWUSim/EndGameInfo.php?gameName=' + encodeURIComponent(gn) + '&playerID=' + encodeURIComponent(pid) + '&authKey=' + encodeURIComponent(ak))
      .then(function(r){ return r.json(); })
      .then(function(info){ act(!!(info && info.isMatch && info.bestOf === 3 && info.matchState !== 'complete')); })
      .catch(function(){ act(false); }); // fall back to single-game concede on any error
  }
  window.SWUGearConcede = SWUGearConcede;

  // Forfeit the whole series (10007). Only reachable from the Bo3-only button that swuOpenSettings
  // reveals, and it re-confirms against EndGameInfo before sending — a stale button must never be able
  // to forfeit a match that has already finished, and on any error we degrade to doing NOTHING rather
  // than to the destructive action.
  function SWUGearForfeitMatch() {
    var pf = document.getElementById('playerID');
    var pid = pf ? parseInt(pf.value || '', 10) : NaN;
    if (!swuViewerIsSeatedPlayer(pid)) return;
    var gnEl = document.getElementById('gameName'), akEl = document.getElementById('authKey');
    var gn = gnEl ? gnEl.value : '', ak = akEl ? akEl.value : '';
    fetch('./SWUSim/EndGameInfo.php?gameName=' + encodeURIComponent(gn) + '&playerID=' + encodeURIComponent(pid) + '&authKey=' + encodeURIComponent(ak))
      .then(function(r){ return r.json(); })
      .then(function(info){
        if (!(info && info.isMatch && info.bestOf === 3 && info.matchState !== 'complete')) return;
        SWUConfirm('Concede the whole match? This forfeits the entire series.', function() {
          SubmitInput('10007', '');
          swuCloseSettings();
        }, { confirmLabel: 'Forfeit Match', danger: true });
      })
      .catch(function(){ /* no confirmation of a live series -> do nothing */ });
  }
  window.SWUGearForfeitMatch = SWUGearForfeitMatch;

  // Delegates to the shared UILibraries implementation so the link format lives in exactly one place.
  // The copy must happen in the CLICK's own turn — WebKit drops clipboard permission across an await —
  // so this calls straight through rather than fetching anything first.
  function SWUGearCopySpectatorLink() {
    if (typeof copySpectateLink === 'function') { copySpectateLink(); swuCloseSettings(); return; }
    if (typeof window.copySpectateLink === 'function') { window.copySpectateLink(); swuCloseSettings(); return; }
    if (typeof showFlashMessage === 'function') showFlashMessage('Spectator link is unavailable on this page.', 4000);
  }
  window.SWUGearCopySpectatorLink = SWUGearCopySpectatorLink;
  document.addEventListener('change', function (e) {
    if (e.target && e.target.id === 'swuSetMuteSounds') {
      // Writes BOTH layers: this browser always, and the account too when signed in, so the gear
      // menu and the Profile toggle can never disagree after a change.
      if (typeof window.swuSetSoundsMuted === 'function') window.swuSetSoundsMuted(e.target.checked);
      return;
    }
    if (e.target && e.target.id === 'swuSetCardLanguage') {
      // Writes this browser and (when signed in) the account, then re-points every card image on screen.
      if (window.SWUCardI18n) window.SWUCardI18n.setLanguage(e.target.value);
      return;
    }
    if (e.target && e.target.id === 'swuSetShowPlaymats') {
      if (window.TCGSettings) window.TCGSettings.set('ShowPlaymats', e.target.checked, { rootName:'SWUSim', type:'boolean' });
      if (typeof window.ApplyCosmeticPlaymats === 'function') window.ApplyCosmeticPlaymats();
      return;
    }
    if (e.target && e.target.id === 'swuSetHomePanels') {
      // The layout is chosen server-side, so this saves the choice and reloads the board in the other layout.
      if (typeof window.swuSetHomePanels === 'function') window.swuSetHomePanels(e.target.checked);
      return;
    }
    if (e.target && e.target.id === 'swuSetHideHealthBars') {
      // Writes this browser and (when signed in) the account, then shows/hides every bar at once.
      if (typeof window.swuSetHealthBarsHidden === 'function') window.swuSetHealthBarsHidden(e.target.checked);
      return;
    }
    if (e.target && e.target.id === 'swuSetCardMotion') {
      if (window.TCGSettings) window.TCGSettings.set('EnableCardMotion', e.target.checked, { rootName:'SWUSim', type:'boolean' });
      return;
    }
    if (e.target && e.target.id === 'swuSetReduceBoardAnim') {
      if (window.TCGSettings) window.TCGSettings.set('ReduceBoardAnimations', e.target.checked, { rootName:'SWUSim', type:'boolean' });
      if (typeof window.swuApplyBoardAnimationPref === 'function') window.swuApplyBoardAnimationPref();
      return;
    }
    var sel = e.target && e.target.closest ? e.target.closest('.swu-gear-cos') : null;
    if (sel) {
      var slot = sel.getAttribute('data-slot');
      var opt = sel.options[sel.selectedIndex];
      var asset = opt ? (opt.getAttribute('data-asset') || '') : '';
      // Instant local apply for the picker's own view.
      var c = window.SWU_COSMETICS = window.SWU_COSMETICS || {};
      if (slot === 'background') c.background = asset;
      else if (slot === 'cardback') c.myCardBack = asset;
      else if (slot === 'playmat') c.myPlaymat = asset;
      if (typeof ApplyAllCosmetics === 'function') ApplyAllCosmetics();
      // Persist to profile + patch the live match snapshot (opponent picks it up via the poller).
      function appBase(){ var p=location.pathname, i=p.indexOf('/TCGEngine/'); return i>=0?p.slice(0,i+11):'/TCGEngine/'; }
      var gnEl = document.getElementById('gameName');
      var gn = gnEl ? gnEl.value : '';
      var x = new XMLHttpRequest();
      x.open('POST', appBase()+'SWUSim/Cosmetics.php', true);
      x.setRequestHeader('Content-Type','application/x-www-form-urlencoded');
      x.send('action=set&slot='+encodeURIComponent(slot)+'&choiceId='+encodeURIComponent(sel.value)+'&gameName='+encodeURIComponent(gn));
    }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') swuCloseSettings(); });
</script>

