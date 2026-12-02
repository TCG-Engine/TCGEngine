<?php
// Shared waiting-room page renderer.
//
// Every PRIVATE lobby for a non-localMode format lands here — 2-player private games and 3-4 player
// rooms alike. Public queues keep their quick-match popup on MainMenu, because a queue wait has no
// roster, no invite and no Start button; most of this page would be inert there.
//
// WHY A PAGE AND NOT A POPUP. The popup it replaces kept its state in a JS variable (_roomCtx), so a
// refresh lost the room even though the server-side lobby was alive in apcu for another 900 seconds.
// A page addressed by ?lobby=<id> survives refresh, back and tab-close for free — and it is the entry
// point a future "Return to Lobby" needs, which makes that an anchor tag rather than a mechanism.
//
// OPT-IN is the presence of a `waitingRoom` block in the sim's SiteDef. A sim without one still HAS
// this page — the generator emits the standard pages unconditionally, because teaching it about
// per-sim features is complexity it deliberately does not carry — so the gate lives here instead:
// no config, redirect to MainMenu.
//
// Everything sim-specific comes from the LobbyAdapter named in that block (routing predicate, seat
// model, deck validation, start gate) or from blocks the sim already has (deckLibrary). That is why
// opting in is one key.
require_once __DIR__ . '/../../Database/functions.inc.php';
require_once __DIR__ . '/DeckLibrary.php';
// The chat panel, for EVERY sim with a waiting room (owner, 2026-09-22: "both sims get it"). It is
// inert until the page's poll has resolved the lobbyID and this seat's authKey and calls attach().
require_once __DIR__ . '/ChatPanel.php';

// Returns null when the sim has not opted in. Null is a normal answer, not an error.
function WaitingRoomConfigFromSiteDef(array $def): ?array {
    $cfg = $def['waitingRoom'] ?? null;
    // A block with no adapter is a MISCONFIGURATION, not an opt-in: without it there is no routing
    // predicate and no deck validation, so the room would render and then fail later, less clearly.
    if (!is_array($cfg) || !is_string($cfg['adapter'] ?? null) || ($cfg['adapter'] ?? '') === '') return null;
    $cfg['rootName'] = $def['identity']['rootName'] ?? 'default';
    // The pre-seated state offers a deck picker driven by the sim's EXISTING deckLibrary config, so
    // opting in never restates it. Null for a sim that has no library — that state falls back to the
    // paste-a-deck-link box, which is also all a logged-out visitor gets.
    $cfg['deckLibrary'] = $def['deckLibrary'] ?? null;
    return $cfg;
}

function RenderWaitingRoom(array $def): void {
    $cfg = WaitingRoomConfigFromSiteDef($def);
    if ($cfg === null) {
        header('Location: /TCGEngine/SharedUI/MainMenu.php');
        return;
    }
    echo _WaitingRoomMarkup($cfg);
    echo _WaitingRoomScript($cfg);
}

// The saved-deck dropdown for the pre-seated state, or '' for a guest / a sim with no library.
// Guests are deliberately supported: JoinQueue lets someone join a private invite without an account,
// and they get the paste-a-deck-link box instead.
function _WaitingRoomDeckLibrary(array $cfg): string {
    if (!is_array($cfg['deckLibrary'] ?? null)) return '';
    $uid = intval($_SESSION['userid'] ?? 0);
    if ($uid <= 0) return '';
    if (!function_exists('RenderDeckLibrary')) return '';
    $lib = DeckLibraryConfigFromSiteDef(['deckLibrary' => $cfg['deckLibrary'],
                                         'identity'    => ['rootName' => $cfg['rootName']]]);
    $saved = RenderDeckLibrary($uid, $lib);
    // SWUSim only (SiteDef deckLibrary.swustatsTabs): a linked player picks from SWUStats or Saved
    // (docs/superpowers/specs/2026-10-10-petranaki-swustats-link-design.md §2). Everyone else: unchanged.
    if (empty($cfg['deckLibrary']['swustatsTabs'])) return $saved;
    require_once __DIR__ . '/../../SWUSim/SWUStatsLink.php';
    require_once __DIR__ . '/../../SWUSim/Custom/DeckSource.php';
    require_once __DIR__ . '/AssetVersion.php';
    if (!SWUStatsIsLinked($uid)) return $saved;
    $ss = '<select class="dl-select" data-source="swustats" disabled aria-label="SWUStats decks">'
        . '<option value="">Loading SWUStats decks…</option></select>'
        . '<div class="decksrc__msg deck-library-empty" hidden></div>';
    return SWUDeckSourceToggle('wr-lib', $ss, $saved)
         . '<script src="' . htmlspecialchars(_VersionAsset('/TCGEngine/SharedUI/js/swusim-deck-source.js'), ENT_QUOTES) . '"></script>';
}

// The shell. Everything inside #wr-root is drawn by the script from the poll payload — the server
// renders no lobby state, because the page has to re-render on every poll anyway.
function _WaitingRoomStyles(): string {
    return <<<'CSS'
<style>
/* The panel is deliberately wide: this page's job is comparing four decks side by side, and the
   default card width made a 3-card identity strip feel cramped at half a column. */
.wr-panel { max-width: min(1600px, 96vw); margin: 0 auto; padding: 24px; border-radius: 12px; }

/* ALWAYS 2x2 — for 2-seat lobbies and 3-4 seat rooms alike.
   ⚠ NOT auto-fit. auto-fit divides the available width by the track floor, so on a wide panel a
   4-seat room silently becomes 1x4 rather than 2x2; it measured THREE columns at 900px before this.
   An explicit 2-track grid plus one media query is the only way to actually mean "2x2". */
.wr-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
@media (max-width: 760px) { .wr-grid { grid-template-columns: 1fr; } }

.wr-seat { border: 1px solid #ffffff1f; border-radius: 8px; padding: 12px; min-height: 110px; }
.wr-seat-empty { color: #aab6c4; }
.wr-seat-label { font-size: 14px; font-weight: 600; letter-spacing: .03em; color: #9fadbd; }
/* YOUR seat, marked with an INSET ring rather than a border or background: the team columns already
   set both of those inline (red/blue accents), so anything else here would be overridden in Team Suns
   or would fight the team tint. An inset shadow is untouched by either. */
.wr-seat-mine { box-shadow: inset 0 0 0 2px var(--success, #6fcf97); }
.wr-pill { display: inline-block; font-size: 11px; font-weight: 600; letter-spacing: .04em;
           padding: 2px 8px; border-radius: 999px; border: 1px solid currentColor; }
.wr-pill-ready    { color: #6fcf97; }
.wr-pill-notready { color: #d9a441; }
.wr-pill-baddeck  { color: #ff6b6b; }
/* Presence, not status: a seat nobody is watching. Grey rather than red because being away is not a
   fault — it is information the host reads before deciding whether to Remove. */
.wr-pill-away     { color: #8b97a5; }
/* A 1v1 room reopened after its match: this player has not come back from the end-game screen yet. Information, not a
   fault — the same quiet family as AWAY. It replaces the ready pill (they cannot be ready from there). */
.wr-pill-endscreen { color: #a9b4c2; }
/* Match length (SWUSim 1v1 rooms): the host's toggle, everyone else's read-only line. */
.wr-bestof { display: inline-flex; align-items: center; gap: 10px; }
.wr-bestof-lbl { font-size: 12px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: #9fadbd; }
.wr-bestof .seg { min-inline-size: 220px; }
.wr-seat-away     { opacity: .62; }
.wr-kick { margin-left: 6px; font-size: 11px; padding: 1px 6px; line-height: 1.6; }
/* Warm rather than destructive-red: casting a Yes is not final by itself (it takes 2 of 2 or 2 of
   3), so this should read as "raise your hand", not "delete". */
.wr-hostkick { border-color: #d9a441; color: #d9a441; }
.wr-hostkick:disabled { opacity: .55; }
.wr-seat-foot { display: flex; align-items: center; gap: 8px; margin-top: 6px; flex-wrap: wrap; }
/* An EXPLICIT shared height, not align-items:stretch. The input and the button have different
   intrinsic heights (the input carries a 1px border; the button carries none and draws its edge with
   absolutely-positioned pseudo-elements), so centring left the button 2px short and its midline 5px
   low — and switching to stretch was worse, blowing the button up to 59px against the input's 29.
   ⚠ Flex-stretch for equal heights is a documented trap in this codebase; a height chain is the
   reliable form and behaves the same in Chromium, Firefox and WebKit. */
.wr-deckbar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.wr-deckbar textarea,
.wr-deckbar .btn { height: 34px; box-sizing: border-box; line-height: 1; }
/* Ready sits beside the deck button, so it is part of this row's height chain too. */
#wr-ready-slot { display: inline-flex; align-items: center; flex: 0 0 auto; }
/* ⚠ margin:0 is the actual fix. A theme rule gives text inputs 10px top / 20px BOTTOM margin, so the
   flex line grew to the input's 64px margin box and centring the 34px button inside it put the button
   5px low — the misalignment looked like a height problem and was not. */
.wr-deckbar textarea { flex: 1 1 260px; min-width: 0; margin: 0; padding: 7px 10px; font-size: 15px;
                       resize: vertical; font-family: inherit; white-space: pre; overflow-x: auto; }
.wr-deckbar .btn { flex: 0 0 auto; display: inline-flex; align-items: center; }
.wr-savedeck { display: flex; align-items: center; gap: 6px; margin-top: 6px; font-size: 13px; color: #b6c2cf; cursor: pointer; width: fit-content; }
.wr-savedeck input { margin: 0; cursor: pointer; }

/* House Rules (Twin Suns — only rooms whose sim sends `houseRules` show it). A native <details>, so it collapses with
   no script; ⚠ the marker is hidden with BOTH list-style and ::-webkit-details-marker — Safari ignores the first.
   Scoped under #wr-root because the site theme gives bare text/number inputs a 10px/20px margin. */
#wr-root .wr-hr { margin-bottom: 16px; border: 1px solid #ffffff1f; border-radius: 8px; padding: 0 12px; }
#wr-root .wr-hr > summary { list-style: none; cursor: pointer; display: flex; align-items: center; gap: 10px;
                            min-height: 44px; font-weight: 600; }
#wr-root .wr-hr > summary::-webkit-details-marker { display: none; }
#wr-root .wr-hr > summary::before { content: ""; width: 7px; height: 7px; flex: none; margin: 0 2px;
                                    border-right: 2px solid currentColor; border-bottom: 2px solid currentColor;
                                    transform: rotate(-45deg); transition: transform .15s ease; }
#wr-root .wr-hr[open] > summary::before { transform: rotate(45deg); }
#wr-root .wr-hr-count { font-size: 12px; font-weight: 600; color: #3ddc84; }
#wr-root .wr-hr-note { font-size: 12px; color: #aab6c4; margin: 0 0 8px; }
#wr-root .wr-hr-rows { display: grid; gap: 6px; padding-bottom: 12px; }
#wr-root .wr-hr-row { display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 4px 10px;
                      border-radius: 6px; background: #ffffff08; }
#wr-root .wr-hr-row.is-locked { opacity: .5; }
#wr-root .wr-hr-main { display: flex; align-items: center; gap: 10px; flex: 1 1 auto; min-width: 0; margin: 0;
                       cursor: pointer; }
#wr-root .wr-hr-row.is-locked .wr-hr-main, #wr-root .wr-hr-main.is-readonly { cursor: default; }
#wr-root .wr-hr-main input[type=checkbox] { width: 20px; height: 20px; margin: 0; flex: none; }
#wr-root .wr-hr-text { display: flex; flex-direction: column; min-width: 0; }
#wr-root .wr-hr-label { font-size: 14px; font-weight: 600; }
#wr-root .wr-hr-desc { font-size: 12px; color: #9fadbd; }
#wr-root .wr-hr-value { width: 64px; height: 32px; flex: none; box-sizing: border-box; margin: 0; padding: 4px 6px;
                        font-size: 14px; text-align: center; }
#wr-root .wr-hr-tally { flex: none; min-width: 30px; text-align: right; font-size: 12px; color: #9fadbd;
                        font-variant-numeric: tabular-nums; }
/* The light. Dark until the rule is on; then green with a slow glow. */
#wr-root .wr-hr-dot { flex: none; width: 10px; height: 10px; border-radius: 50%; background: #ffffff24; }
#wr-root .wr-hr-row.is-active .wr-hr-dot { background: #3ddc84; box-shadow: 0 0 6px 2px rgba(61,220,132,.6);
                                           animation: wr-hr-glow 2.4s ease-in-out infinite; }
@keyframes wr-hr-glow { 50% { box-shadow: 0 0 11px 4px rgba(61,220,132,.85); } }
@media (prefers-reduced-motion: reduce) { #wr-root .wr-hr-row.is-active .wr-hr-dot { animation: none; } }

/* Leave sits away from the two buttons that COMMIT something, so the destructive action is never
   next to Start. Ready is yours (bottom left); Start is the host's (bottom right). */
.wr-head { display: flex; align-items: center; justify-content: space-between; gap: 12px;
           flex-wrap: wrap; margin-bottom: 12px; }

/* The action block: the left column STACKS (deck link, then Ready) while Start sits to the right,
   vertically CENTRED across both rows.
   ⚠ Centred, not stretched. Filling the column's height made Start a ~106px slab — visually louder
   than the whole rest of the panel. It stays prominent through padding and type size instead, which
   scales with the button rather than with however tall the left column happens to be. */
.wr-actions { display: flex; gap: 16px; align-items: stretch; margin: 16px 0 4px; }
.wr-actions-main { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column;
                   justify-content: center; gap: 12px; }
#wr-actions-right { display: flex; flex-direction: column; justify-content: center; flex: 0 0 auto; }
/* The deck bar is a secondary control — at full width it dominated the action block and competed
   with Start. Half the panel is plenty for a deck URL and keeps the row visually subordinate.
   ⚠ The percentage resolves against .wr-actions-main (the LEFT COLUMN), not the panel, and the
   column is the panel minus Start and the gap — so a literal 50% here measures ~44% of the panel.
   57% of the column lands on ~50% of the panel across the widths this page actually renders at. */
#wr-deck { max-width: 57%; }
@media (max-width: 760px) {
  .wr-actions { flex-direction: column; align-items: stretch; }
  #wr-deck { max-width: none; }   /* stacked layout needs the full width for a deck URL */
}

/* The status box sits under everything and answers "who is here, and what are we waiting for". */
.wr-status { display: flex; align-items: center; gap: 12px; margin-top: 12px; padding: 10px 14px;
             font-size: 13px; color: #aab6c4; border: 1px solid #ffffff14; border-radius: 8px;
             background: #ffffff08; }
.wr-count { display: inline-flex; align-items: center; gap: 6px; flex: none;
            font-weight: 600; font-size: 14px; color: var(--text, #f2ead7); }
/* people-icon.png is a solid BLACK glyph, so it needs inverting to read on a dark panel — the same
   treatment the menu gives refresh.svg. Without it the icon is an invisible smudge. */
.wr-count-icon { filter: invert(100%); opacity: .75; display: block; }

/* Start is the page's terminal action, so it is the biggest thing on it. --btn-pad is the shared
   button system's own sizing knob, so this scales the real component rather than fighting it. */
.wr-btn-start { --btn-pad: 13px 32px; font-size: 17px; letter-spacing: .05em; }
.wr-seat-who   { font-size: 15px; margin: 2px 0 4px; }

/* Tiles scale with the panel. aspect-ratio derives the height from the real 628x450 landscape card,
   so leaders and bases share one baseline without hardcoding a second number that can drift. */
.wr-strip { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 6px; margin: 6px 0; }
/* The ring lives on a WRAPPER, not on the img's own border: a border can only be one colour, and a
   dual-aspect leader needs two halves. The wrapper's background is a hard-stop gradient and its
   padding is the ring width, so N aspects split into N equal segments with no extra elements. */
.wr-cardwrap { display: block; flex: none; padding: 3px; border-radius: 7px; line-height: 0; }
.wr-card  { width: clamp(96px, 9vw, 172px); aspect-ratio: 628 / 450; box-sizing: border-box;
            object-fit: cover; object-position: center top; display: block; border-radius: 4px; }

/* Team columns: two side by side, wrapping to one on a narrow screen. */
.wr-teams   { display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-start; }
.wr-teamcol { flex: 1 1 340px; min-width: 0; }
.wr-teamhdr { font-weight: bold; margin-bottom: 8px; }
.wr-teamcol .wr-seat { margin-bottom: 10px; }

/* "Fill Seat with Bot" popup (a sim whose bot profiles carry a deck — SWUSim Twin Suns rooms). Its own wr- classes on
   purpose: the page's legacy and site stylesheets style bare .modal/.dialog names (see the class-namespace memory). */
.wr-botdlg-overlay { position: fixed; inset: 0; z-index: 10000; display: flex; align-items: center; justify-content: center;
                     background: rgba(0,0,0,.72); padding: 16px; box-sizing: border-box;
                     -webkit-backdrop-filter: blur(4px); backdrop-filter: blur(4px); }
.wr-botdlg { width: min(100%, 720px); max-height: calc(100vh - 32px); max-height: calc(100dvh - 32px); display: flex;
             flex-direction: column; box-sizing: border-box; color: var(--text, #fff);
             /* OPAQUE. Site themes use translucent "glass" surfaces (Petranaki: rgba(16,31,48,.72)), and a popup over the
                roster read the seats through itself. The theme tint is layered over a solid base instead. */
             background: linear-gradient(var(--surface-raised, #2b2f36), var(--surface-raised, #2b2f36)), #0b1622;
             border: 1px solid var(--border, #454545); border-radius: var(--radius, 5px); box-shadow: 0 18px 50px rgba(0,0,0,.5); }
.wr-botdlg-head { padding: 18px 20px 8px; font-weight: bold; font-size: 18px; text-transform: uppercase; letter-spacing: .06em; }
.wr-botdlg-body { padding: 4px 20px; overflow-y: auto; min-height: 0; }
/* Three ways to name the bot's deck, top to bottom: a pasted list, a saved deck, a pre-con. Exactly one is chosen at a
   time — picking in one clears the other two (the main menu's Twin Suns setup follows the same rule). */
.wr-botdlg-sec { margin: 0 0 14px; }
.wr-botdlg-lbl { display: block; margin: 0 0 6px; font-size: 12px; font-weight: bold; letter-spacing: .12em;
                 text-transform: uppercase; opacity: .8; }
.wr-botdlg-note { margin: -2px 0 6px; font-size: 13px; opacity: .7; }
.wr-botdlg-paste, .wr-botdlg-saved { width: 100%; box-sizing: border-box; margin: 0; font-size: 16px; /* 16px: no iOS zoom */
                   background: var(--surface-sunken, #394452); color: var(--text, #fff); border: 1px solid var(--border, #454545);
                   border-radius: var(--radius, 5px); padding: 8px; }
.wr-botdlg-paste { min-height: 64px; resize: vertical; }
.wr-botdlg-saved:disabled { opacity: .6; }
/* The pre-cons: a SUNKEN WELL of chamfered rows, the main menu's Twin Suns pre-con list (swusim-menu-2.css .pool/.pc__row)
   rebuilt in wr- classes — that stylesheet is not on this page, and its bare class names would collide here anyway.
   Each row's rim is the row's own background showing through a 1px inset ::before plane cut to the SAME chamfer, so
   the diagonal corners get a rim too (a border or inset shadow would leave them bare). */
.wr-botdlg-well { padding: 5px; background: rgba(4, 8, 13, .62); border: 1px solid rgba(120, 142, 172, .16);
                  border-radius: 3px; box-shadow: inset 0 2px 8px rgba(0, 0, 0, .45); }
.wr-botdlg-pcs { list-style: none; margin: 0; padding: 0; display: grid; gap: 5px;
                 max-height: clamp(150px, 42vh, 320px); overflow: hidden auto; overscroll-behavior: contain; }
.wr-botdlg-pc { display: grid; min-width: 0; }
.wr-botdlg-pcin { position: absolute; width: 1px; height: 1px; margin: -1px; padding: 0; border: 0; overflow: hidden;
                  clip: rect(0 0 0 0); clip-path: inset(50%); white-space: nowrap; }
.wr-botdlg-pcrow { --cut: 9px; --plane: #18222e; --rim: rgba(160, 182, 210, .22);
                   position: relative; isolation: isolate; display: grid; grid-template-columns: auto minmax(0, 1fr);
                   align-items: center; column-gap: 14px; padding: 8px 12px; cursor: pointer; background: var(--rim);
                   clip-path: polygon(var(--cut) 0, 100% 0, 100% calc(100% - var(--cut)), calc(100% - var(--cut)) 100%, 0 100%, 0 var(--cut)); }
.wr-botdlg-pcrow::before { content: ''; position: absolute; inset: 1px; z-index: -1; background: var(--plane);
                   clip-path: polygon(calc(var(--cut) - 1px) 0, 100% 0, 100% calc(100% - var(--cut) + 1px),
                                      calc(100% - var(--cut) + 1px) 100%, 0 100%, 0 calc(var(--cut) - 1px)); }
.wr-botdlg-pcrow:hover { --plane: #1e2a38; --rim: rgba(190, 210, 236, .42); }
.wr-botdlg-pcin:checked + .wr-botdlg-pcrow { --plane: #222a2c; --rim: rgba(226, 184, 92, .8); }
.wr-botdlg-pcin:focus-visible + .wr-botdlg-pcrow { --rim: #f0c96a; outline: none; }
/* Team Suns: a pre-con repeating a leader already on that team (disabled radio). */
.wr-botdlg-pc-off .wr-botdlg-pcrow, .wr-botdlg-pc-off .wr-botdlg-pcrow:hover { opacity: .45; cursor: not-allowed; --plane: #18222e; --rim: rgba(160, 182, 210, .22); }
.wr-botdlg-pccards { display: flex; align-items: center; gap: 3px; }
.wr-botdlg-pccards .wr-cardwrap { padding: 1px; border-radius: 3px; }
.wr-botdlg-pccards .wr-card { width: 44px; border-radius: 2px; }
.wr-botdlg-pccards .wr-cardwrap:last-child { margin-left: 5px; }
.wr-botdlg-pccards .wr-card-base { width: 36px; }
.wr-botdlg-pctext { display: grid; gap: 2px; min-width: 0; }
.wr-botdlg-pcname { font-weight: 600; font-size: 15px; line-height: 1.25; }
.wr-botdlg-pcmeta { font-size: 13px; line-height: 1.35; opacity: .72; }
.wr-botdlg-pcmeta b { font-weight: 600; }
/* Selection is never colour alone: a gold check comes on beside the name too. */
.wr-botdlg-mark { display: inline-block; width: 15px; height: 15px; margin-left: 7px; vertical-align: -2px;
                  color: #e2b85c; opacity: 0; transition: opacity 150ms ease; }
.wr-botdlg-mark svg { width: 100%; height: 100%; display: block; }
.wr-botdlg-pcin:checked + .wr-botdlg-pcrow .wr-botdlg-mark { opacity: 1; }
@media (max-width: 480px) {
  .wr-botdlg-pcrow { grid-template-columns: minmax(0, 1fr); row-gap: 6px; }
}
.wr-botdlg-err { color: #ff6b6b; font-size: 13px; min-height: 18px; padding: 4px 20px 0; }
.wr-botdlg-actions { display: flex; justify-content: flex-end; gap: 10px; padding: 12px 20px 18px; }
</style>
CSS;
}

// The saved-decks endpoint the "Save deck" checkbox posts to, or '' when the box is not offered.
function _WaitingRoomSaveEndpoint(array $cfg): string {
    if (empty($cfg['saveDeckOption']) || !is_array($cfg['deckLibrary'] ?? null)) return '';
    if (intval($_SESSION['userid'] ?? 0) <= 0) return '';
    if (($cfg['deckLibrary']['storage'] ?? 'account') !== 'account') return '';
    return (string)($cfg['deckLibrary']['endpoint'] ?? '');
}

function _WaitingRoomMarkup(array $cfg): string {
    $root = htmlspecialchars((string)$cfg['rootName'], ENT_QUOTES);
    $lib  = _WaitingRoomDeckLibrary($cfg);
    $libBlock = $lib === '' ? '' :
        '<div id="wr-deck-library" style="margin-bottom:8px;">' . $lib . '</div>';
    // "Save deck" is offered only where the sim opted in AND the viewer is signed in (a guest has no account to save
    // to, and gets no library either). Whether a given paste is saveable is decided server-side (SavedDecks.php).
    $saveBox = (_WaitingRoomSaveEndpoint($cfg) !== '')
        ? '<label id="wr-save-wrap" class="wr-savedeck"><input type="checkbox" id="wr-save-deck"> Save deck to my decks</label>'
        : '';
    // The second-deck box of a two-deck room (seatModel.decksPerSeat = 2) has no library — it is always a paste — so its
    // checkbox is never hidden by a library pick.
    $saveBox2 = (_WaitingRoomSaveEndpoint($cfg) !== '')
        ? '<label id="wr-save-wrap2" class="wr-savedeck"><input type="checkbox" id="wr-save-deck2"> Save second deck to my decks</label>'
        : '';
    $css = _WaitingRoomStyles();
    $compact = !empty($cfg['compact']);
    $headerInvite = $compact ? '<div id="wr-invite"></div>' : '';
    $belowHeaderInvite = $compact ? '' : '<div id="wr-invite" style="margin-bottom:16px;"></div>';
    $playerCount = <<<'HTML'
<span class="wr-count" title="Players in this lobby">
          <img class="wr-count-icon" src="/TCGEngine/Assets/Icons/people-icon.png" alt="Players" width="18" height="18">
          <span id="wr-count-n">-</span>
        </span>
HTML;
    $actionsRight = '<div id="wr-actions-right"></div>';
    if ($compact) $actionsRight = '<div class="wr-actions-end">' . $playerCount . $actionsRight . '</div>';
    $statusCount = $compact ? '' : $playerCount;
    $hintRole = $compact ? ' role="status"' : '';
    // Pinned LEFT, with the room itself in the remaining space. align-items:flex-start so the panel's
    // sticky positioning has something to stick within rather than being stretched to row height.
    $chat = RenderChatPanel(['mode' => 'chat', 'title' => 'CHAT', 'folderPath' => $cfg['rootName']]);
    // SWUSim Limited rooms draw their own panel into #lt-root (SWUSim/Limited/ui/limited-room.js). Other sims load nothing.
    $limitedJs = '';
    if ((string)$cfg['rootName'] === 'SWUSim') {
        require_once __DIR__ . '/AssetVersion.php';
        $limitedJs = '<script src="' . htmlspecialchars(_VersionAsset('/TCGEngine/SWUSim/Limited/ui/limited-room.js'), ENT_QUOTES) . '"></script>';
    }
    return <<<HTML
{$css}
<div class="wr-with-chat" style="display:flex; align-items:flex-start; gap:0;">
{$chat}
<div style="flex:1 1 auto; min-width:0;">
<div class="row-wrapper">
  <div class="card ga-glass-card wr-panel" style="color:var(--text);">
    <div id="wr-root" data-root-name="{$root}" data-state="loading">
      <div class="wr-head">
        <h2 id="wr-title" style="margin:0;">Lobby</h2>
        {$headerInvite}
        <div id="wr-head-actions"></div>
      </div>
      <div id="wr-state" style="margin-bottom:12px;"></div>
      {$belowHeaderInvite}
      <div id="hg-root"></div>
      <div id="lt-root"></div>
      <div id="wr-roster" style="margin-bottom:16px;"></div>
      <details id="wr-hr" class="wr-hr" style="display:none;">
        <summary class="wr-hr-sum"><span class="wr-hr-title">House Rules</span><span id="wr-hr-count" class="wr-hr-count"></span></summary>
        <div id="wr-hr-note" class="wr-hr-note"></div>
        <div id="wr-hr-rows" class="wr-hr-rows"></div>
      </details>
      <div class="wr-actions">
        <div class="wr-actions-main">
      <div id="wr-removed" style="display:none;margin:8px 0;padding:8px 10px;border-radius:6px;
           background:rgba(255,107,107,.12);color:#ff6b6b;font-size:13px;">
        You are no longer in this room. Load a deck below to rejoin.
      </div>
      <div id="wr-deck" style="display:none;">
        {$libBlock}
        <div class="wr-deckbar">
          <textarea id="wr-deck-input" rows="1" spellcheck="false"
                    placeholder="Paste a deck link or deck list"></textarea>
          <button id="wr-deck-btn" type="button" class="btn">Use this deck</button>
          <span id="wr-ready-slot"></span>
        </div>
        {$saveBox}
        <div id="wr-deck-msg" style="font-size:12px;margin-top:6px;"></div>
        <!-- A room whose adapter asks for TWO decks per seat (seatModel.decksPerSeat = 2 — SWUSim's 1v1 Always Two, one person
             playing two boards). Hidden in every other room. -->
        <div id="wr-deck2" style="display:none;margin-top:10px;">
          <div class="wr-deckbar">
            <textarea id="wr-deck2-input" rows="1" spellcheck="false"
                      placeholder="Second deck: paste a deck link or deck list (may be the same deck)"></textarea>
            <button id="wr-deck2-btn" type="button" class="btn">Use as second deck</button>
          </div>
          {$saveBox2}
          <div id="wr-deck2-msg" style="font-size:12px;margin-top:6px;"></div>
        </div>
      </div>
          <div id="wr-actions-left"></div>
        </div>
        {$actionsRight}
      </div>
      <div id="wr-status" class="wr-status">
        {$statusCount}
        <span id="wr-hint"{$hintRole}></span>
      </div>
    </div>
  </div>
</div>
</div>
</div>
{$limitedJs}
HTML;
}

// The page's whole behaviour. A NOWDOC (<<<'JS') so PHP never interpolates JavaScript $variables;
// the only server-injected values are prepended as JSON above it.
function _WaitingRoomScript(array $cfg): string {
    $boot = 'window.WR_ROOT_NAME = ' . json_encode((string)$cfg['rootName']) . ';';
    if (!empty($cfg['compact'])) $boot .= 'window.WR_COMPACT = true;';
    $saveEndpoint = _WaitingRoomSaveEndpoint($cfg);
    if ($saveEndpoint !== '') $boot .= 'window.WR_SAVE_ENDPOINT = ' . json_encode($saveEndpoint, JSON_UNESCAPED_SLASHES) . ';';
    $body = <<<'JS'
(function () {
  'use strict';

  // The authKey IS the seat — hash_equals on it authorises changing a deck or leaving. It is NEVER
  // put in the URL (history, referrers, screenshots) and never in a cookie (the server reads it from
  // a POST body, so a cookie buys nothing and costs CSRF surface). localStorage survives tab close,
  // which "only Leave releases the seat" requires.
  var KEY_PREFIX = 'tcg:lobbyAuth:';
  // A BACKSTOP, not a lifetime. This used to be 900000 "to match the apcu TTL", and loadKey deleted
  // the key the moment it was exceeded — but the server RENEWS the lobby's TTL on every poll while
  // the client's ts was written once, at join. Fifteen minutes after joining, the page therefore
  // started polling with no authKey, the server could no longer stamp the seat, and the ten-second
  // reaper deleted a player who was sitting right there watching it happen. `ts` now slides on every
  // recognised poll; this number only stops dead keys accumulating in localStorage forever.
  var LOBBY_KEY_BACKSTOP_MS = 86400000;   // 24h
  var POLL_MS = 1500;

  var ROOT = window.WR_ROOT_NAME;
  var compact = window.WR_COMPACT === true;
  var lobbyID = '', inviteCode = '', myPlayerID = 0, pollTimer = null, navigating = false;
  // Whether WE hold the host seat. Only the host is offered the Remove control, and removal is the
  // only way a seat leaves a private room now.
  var iAmHost = false;
  // Signature of what the roster last DREW. The poll fires every 1.5s and rendering rebuilds
  // #wr-roster with innerHTML, which destroys and recreates every <img> — so an idle lobby flickered
  // its card art once a second as the fresh elements repainted. Re-render only when something the
  // roster actually shows has changed.
  var lastSig = '';
  // A seat's first minute is protected from Remove (SWUSeatKickableIn). The roster sends `kickableIn` (seconds) on
  // every poll; it becomes a LOCAL deadline here and is kept OUT of the redraw signature — a number that falls every
  // poll would otherwise redraw the whole roster for a minute. tickKicks() updates the buttons in place.
  var kickDeadline = {};

  function appBase() { var p = location.pathname, i = p.indexOf('/TCGEngine/'); return i >= 0 ? p.slice(0, i + 11) : '/TCGEngine/'; }
  function qs(k) { return new URLSearchParams(location.search).get(k) || ''; }
  function el(id) { return document.getElementById(id); }
  function esc(t) { return String(t == null ? '' : t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }

  function loadKey(l) {
    try {
      var v = JSON.parse(localStorage.getItem(KEY_PREFIX + l) || 'null');
      if (!v || !v.authKey) return '';
      if (Date.now() - (v.ts || 0) > LOBBY_KEY_BACKSTOP_MS) { clearKey(l); return ''; }
      return v.authKey;
    } catch (e) { return ''; }
  }
  function saveKey(l, k) { try { localStorage.setItem(KEY_PREFIX + l, JSON.stringify({ authKey: k, ts: Date.now() })); } catch (e) {} }
  function clearKey(l) { try { localStorage.removeItem(KEY_PREFIX + l); } catch (e) {} }

  function setState(s) { var r = el('wr-root'); if (r) r.setAttribute('data-state', s); }

  function post(path, params, cb) {
    var x = new XMLHttpRequest();
    x.open('POST', appBase() + path, true);
    x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    x.onload = function () { var r = {}; try { r = JSON.parse(x.responseText); } catch (e) {} cb(r); };
    x.onerror = function () { cb({}); };
    x.send(params);
  }

  // ── Rendering ──────────────────────────────────────────────────────────────────────────────────
  // One identity thumbnail. A FIXED 64x46 box, never height:auto — leaders and bases are landscape
  // (628x450) so nothing real is cropped, but the box is what keeps the strip on one baseline if a
  // portrait card ever reaches it. The url is resolved SERVER-side by the sim's LobbyAdapter.
  // The identity ring, built from the card's colour list. ONE colour paints a smooth ring; several
  // split it into equal segments with hard stops (left-to-right), so a dual-aspect leader reads as
  // two halves and a single- or repeated-aspect one (DJ: Cunning,Cunning) stays smooth.
  // The page does not know what an "aspect" is — it just draws the colours the adapter sent.
  function ring(colors) {
    var cs = (colors && colors.length) ? colors : ['#4b5b6d'];
    if (cs.length === 1) return cs[0];
    var stops = cs.map(function (c, i) {
      return c + ' ' + (i * 100 / cs.length).toFixed(4) + '% ' + ((i + 1) * 100 / cs.length).toFixed(4) + '%';
    });
    return 'linear-gradient(90deg,' + stops.join(',') + ')';
  }
  function thumb(c) {
    // Geometry lives in the stylesheet so tiles scale with the panel; only the ring varies per card.
    return '<span class="wr-cardwrap" style="background:' + ring(c.colors) + ';">' +
           '<img class="wr-card' + (c.kind === 'base' ? ' wr-card-base' : '') + '"' +
           ' src="' + esc(c.url) + '" alt="' + esc(c.name) + '" title="' + esc(c.name) + '"' +
           ' decoding="async" onerror="this.parentNode.style.display=\'none\';">' +
           '</span>';
  }
  function strip(entry) {
    var cards = (entry && entry.identity && entry.identity.cards) || [];
    if (!cards.length) return '';
    return '<div class="wr-strip">' + cards.map(thumb).join('') + '</div>';
  }
  var botProfiles = {};
  var decksPerSeat = 1;   // seatModel.decksPerSeat, refreshed each render: 2 in a two-deck room (SWUSim 1v1 Always Two)
  function seatBody(entry, seatNo) {
    // No "(you)" here — the green ring on your own tile already says it, and repeating it in text
    // was two signals for one fact. It IS kept in the unassigned holding line below, where there is
    // no tile and therefore no ring to read it from.
    // THE NAME, not the seat number — the tile's own label already says "Seat N" right above this.
    //
    // ⚠ "Guest PN" IS COMPOSED HERE, from `seatNo` — the number this tile is DRAWING — and never from
    // entry.playerID. The two diverge as soon as anybody leaves: ids go 1, 3, 4 and the next joiner is
    // playerID 5 while sitting on the tile labelled "Seat 4", so a playerID would print "Guest P5"
    // under "Seat 4". seatNo is also the number they will actually hold in the game, because
    // StartRoom compacts ids in this same order. The server deliberately sends no guest string
    // (PollLobbyUpdates) — a username there means an ACCOUNT, and guests must stay distinguishable.
    //
    // esc() is applied by the caller, which matters here: this is the first user-controlled string
    // the roster renders.
    var bp = botProfiles[entry.botProfile] || {};
    var who = entry.botProfile
      ? (bp.deck ? (entry.username || 'Arenabot') + ' · ' + (bp.deckName || (bp.deck === 'paste' ? 'your decklist' : bp.name))   // SWUSim: the bot's own name
                 : ('P' + entry.playerID + ' · ' + (bp.name || 'Bot')))
      : (entry.username || ('Guest P' + seatNo)) + (entry.isHost ? ' (host)' : '');
    // deckOk, ready and away are THREE different facts. A legal deck you are still swapping is not a
    // deck you are ready to play, and a ready deck whose owner has closed their browser is not a
    // player. Away NEVER blocks Start — it is what the host reads before deciding to Remove.
    var pill = entry.onEndScreen ? '<span class="wr-pill wr-pill-endscreen">ON END-GAME SCREEN</span>'
             : !entry.deckOk ? '<span class="wr-pill wr-pill-baddeck">NO DECK</span>'
             : (decksPerSeat > 1 && !entry.botProfile && !entry.deckOk2) ? '<span class="wr-pill wr-pill-baddeck">NO SECOND DECK</span>'
             : entry.ready   ? '<span class="wr-pill wr-pill-ready">READY</span>'
                             : '<span class="wr-pill wr-pill-notready">NOT READY</span>';
    var away = entry.away ? '<span class="wr-pill wr-pill-away">AWAY</span>' : '';
    var deck = entry.deckOk ? '<span style="color:#6fcf97;font-size:12px;">deck ✓</span>'
                            : '<span style="color:#ff6b6b;font-size:12px;">deck missing/invalid</span>';
    var kickWait = kickWaitSecs(entry.playerID);
    var kick = (iAmHost && entry.playerID !== myPlayerID)
      ? '<button type="button" class="btn wr-kick" data-kick="' + entry.playerID + '"' +
        (kickWait > 0 ? ' disabled title="A player can be removed one minute after they join"' : '') + '>' +
        kickLabel(kickWait) + '</button>' : '';
    var label = '<div class="wr-seat-label">Seat ' + seatNo + '</div>';
    var description = bp.description ? '<span class="wr-seat-description" style="font-size:12px;">' + esc(bp.description) + '</span>' : '';
    if (compact) {
      return '<div class="wr-seat-heading">' + label +
             '<div class="wr-seat-who">' + esc(who) + '</div>' + pill + away + kick +
             '</div>' + strip(entry) + (decksPerSeat > 1 ? strip({ identity: entry.identity2 }) : '') + description;
    }
    if (entry.botProfile) deck = '<span style="font-size:12px;">' + esc(bp.description || '') + '</span>';
    return label +
           '<div class="wr-seat-who">' + esc(who) + kick + '</div>' + strip(entry) +
           (decksPerSeat > 1 ? strip({ identity: entry.identity2 }) : '') +
           '<div class="wr-seat-foot">' + pill + away + deck + '</div>';
  }
  function emptySeat(sn, inner) {
    return '<div class="wr-seat-label">Seat ' + sn + '</div><div style="font-size:13px;">' + inner + '</div>';
  }

  function renderRoster(d) {
    botProfiles = d.botProfiles || {};
    decksPerSeat = (d.seatModel && parseInt(d.seatModel.decksPerSeat, 10)) || 1;
    var host = el('wr-roster'); if (!host) return;
    var roster = d.roster || [];
    var model = d.seatModel || { maxPlayers: d.maxPlayers || 2, teams: null };
    var bySeat = {}, byId = {};
    roster.forEach(function (r) { if (r.seat) bySeat[r.seat] = r; byId[r.playerID] = r; });

    // TEAMS: two columns. Red holds seats 1,3; blue holds 2,4.
    //
    // ⚠ A seat is NULL until its player picks a team, so an unassigned player belongs to no column.
    // They are listed underneath instead — without that, the room's own creator sees four "open"
    // seats and no sign of themselves, which is exactly how this first shipped broken.
    if (model.teams) {
      // myDeckOk gates the team picker: you may not claim a team seat until you have brought a legal
      // deck. A viewer who is not in the roster at all has no deck by definition, so this also covers
      // the not-yet-joined case that the screenshot showed — four Join buttons offered to someone with
      // nothing to play.
      var myTeam = null, myDeckOk = false;
      roster.forEach(function (r) {
        if (r.playerID === myPlayerID) { myTeam = r.team; myDeckOk = !!r.deckOk; }
      });

      var cols = model.teams.map(function (team, ti) {
        var slots = ti === 0 ? [1, 3] : [2, 4];
        var accent = ti === 0 ? '#c0392b' : '#2d6fa8';
        var occupied = slots.filter(function (sn) { return bySeat[sn]; }).length;
        var cells = slots.map(function (sn) {
          var e = bySeat[sn];
          if (e) {
            return '<div class="wr-seat' + (e.playerID === myPlayerID ? ' wr-seat-mine' : '') +
                   (e.away ? ' wr-seat-away' : '') +
                   '" data-seat="' + sn + '" style="border-color:' + accent +
                   '55;background:' + accent + '18;">' + seatBody(e, sn) + '</div>';
          }
          // Joining picks the TEAM; the server assigns the lowest free seat of the pair, so the
          // button is per-team even though it is drawn per-slot.
          var full = occupied >= slots.length;
          var mine = (myTeam === team);
          var label;
          // The host may fill it with a bot ON THIS TEAM (owner 2026-10-12); the server seats it in the team's lowest free slot.
          var fill = (!full && iAmHost && d.state === 'open' && botsTakeDecks()) ? '<div style="margin-top:6px;">' + fillButton('', team) + '</div>' : '';
          if (full || mine) {
            label = '<div style="font-size:13px;">Open</div>';
          } else if (!myDeckOk) {
            // No deck yet — say WHY there is no button rather than showing a bare "Open" the viewer
            // cannot act on. The deck bar below is the way in; picking a team comes after.
            label = '<div style="font-size:12px;color:#8b97a5;">Load a deck to join</div>';
          } else {
            label = '<button class="btn wr-join-team" type="button" data-team="' + esc(team) + '" style="font-size:12px;">Join ' +
                    team.charAt(0).toUpperCase() + team.slice(1) + '</button>';
          }
          return '<div class="wr-seat wr-seat-empty" data-seat="' + sn + '" style="border-color:' + accent + '55;">' +
                 emptySeat(sn, label + fill) + '</div>';
        }).join('');
        return '<div class="wr-teamcol"><div class="wr-teamhdr" style="color:' + accent + ';">' +
               team.charAt(0).toUpperCase() + team.slice(1) + ' (' + occupied + '/' + slots.length + ')</div>' + cells + '</div>';
      }).join('');

      var unassigned = roster.filter(function (r) { return !r.seat; });
      var holding = unassigned.length
        ? '<div style="margin-top:4px;font-size:12px;color:#aab6c4;">Not on a team yet: ' +
          unassigned.map(function (r) {
            // No tile means no seat number to build a guest label from, so an unnamed seat stays "PN"
            // here. It is the one place that number is the only handle anyone has on this player.
            return esc((r.username || ('P' + r.playerID)) + (r.playerID === myPlayerID ? ' (you)' : ''));
          }).join(', ') + '</div>'
        : '';

      host.innerHTML = '<div class="wr-teams">' + cols + '</div>' + holding;
      Array.prototype.forEach.call(host.querySelectorAll('.wr-join-team'), function (btn) {
        btn.onclick = function () { doSetTeam(btn.getAttribute('data-team')); };
      });
      bindFills(host);
      bindKicks(host);
      return;
    }

    // FLAT (2-seat private lobbies AND Twin Suns): the same 2x2 grid shape as the team table, minus
    // the team headers and the picker. Geometry is .wr-grid in the stylesheet — an explicit 2-track
    // grid, so a wide panel cannot turn a 4-seat room into 1x4.
    // Match on playerID — .seat is null outside team games.
    // Positional, not indexed by playerID. Seat ids are unique but NOT dense — a room that lost seat
    // 2 and gained a joiner holds ids 1, 3, 4 — so indexing by id silently drops anyone whose id
    // exceeds maxPlayers, and used to collapse two players onto one tile when ids collided.
    var entries = roster.slice().sort(function (a, b) { return a.playerID - b.playerID; });
    var rows = [];
    for (var i = 0; i < (model.maxPlayers || 2); i++) {
      var e = model.fixedSeats ? bySeat[i + 1] : entries[i];
      rows.push('<div class="wr-seat' +
                (e ? ((e.playerID === myPlayerID ? ' wr-seat-mine' : '') + (e.away ? ' wr-seat-away' : ''))
                   : ' wr-seat-empty') +
                '" data-seat="' + (i + 1) + '">' +
                (e ? seatBody(e, i + 1) : emptySeat(i + 1, botPicker(d, i + 1))) + '</div>');
    }
    host.innerHTML = '<div class="wr-grid">' + rows.join('') + '</div>';
    bindKicks(host);
    bindFills(host);
    Array.prototype.forEach.call(host.querySelectorAll('.wr-add-bot'), function (button) {
      button.onclick = function () {
        var profile = button.parentNode.querySelector('select').value;
        button.disabled = true;
        post('APIs/Lobbies/AddBot.php', 'lobbyID=' + encodeURIComponent(lobbyID) +
          '&authKey=' + encodeURIComponent(loadKey(lobbyID)) + '&botProfile=' + encodeURIComponent(profile) +
          '&seat=' + encodeURIComponent(button.getAttribute('data-bot-seat')), function (r) {
            if (!r.success) el('wr-hint').textContent = r.message || 'Could not add bot.';
            button.disabled = false;
            lastSig = '';
          });
      };
    });
  }

  // Does this room's bot carry a deck (SWUSim Twin Suns: a pre-con or a pasted list)? Then an empty seat gets the
  // "Fill Seat with Bot" button and its popup; otherwise the original profile picker (FaB), unchanged.
  function botsTakeDecks() {
    return Object.keys(botProfiles).some(function (id) { return !!(botProfiles[id] && botProfiles[id].deck); });
  }
  // A public room waits a quiet minute before bots (the poll's botAddableIn, a duration → a local deadline, kept out
  // of the redraw signature exactly like a seat's kickableIn).
  var botAddDeadline = 0;
  function botWaitSecs() { return botAddDeadline ? Math.max(0, Math.ceil((botAddDeadline - Date.now()) / 1000)) : 0; }
  function fillLabel(wait) { return wait > 0 ? 'Fill Seat with Bot (' + wait + 's)' : 'Fill Seat with Bot'; }
  var FILL_WAIT_TITLE = 'In a public room, bots can be added once nobody new has joined for a while';
  function tickFill() {
    Array.prototype.forEach.call(document.querySelectorAll('.wr-fill-bot'), function (b) {
      var wait = botWaitSecs(), label = fillLabel(wait);
      if (b.textContent !== label) b.textContent = label;
      if (b.disabled !== (wait > 0)) b.disabled = wait > 0;
      if (wait > 0) b.title = FILL_WAIT_TITLE; else b.removeAttribute('title');
    });
  }
  setInterval(tickFill, 1000);

  // seat: the flat grid's seat number; team: a Team Suns column's 'red'|'blue' (the seat is the server's pick).
  function fillButton(seat, team) {
    var wait = botWaitSecs();
    return '<button type="button" class="btn wr-fill-bot" data-bot-seat="' + esc(seat) + '"' + (team ? ' data-bot-team="' + esc(team) + '"' : '') +
           (wait > 0 ? ' disabled title="' + FILL_WAIT_TITLE + '"' : '') + '>' + fillLabel(wait) + '</button>';
  }
  function bindFills(host) {
    Array.prototype.forEach.call(host.querySelectorAll('.wr-fill-bot'), function (button) {
      button.onclick = function () {
        if (botWaitSecs() <= 0) openFillBotDialog(button.getAttribute('data-bot-seat'), button.getAttribute('data-bot-team') || '');
      };
    });
  }
  function botPicker(d, seat) {
    var profiles = Object.keys(botProfiles);
    if (!iAmHost || d.state !== 'open' || !profiles.length) return 'Waiting…';
    if (botsTakeDecks()) return fillButton(seat, '');
    var select = '<select aria-label="Bot type">' + profiles.map(function (id) {
      return '<option value="' + esc(id) + '">' + esc(botProfiles[id].name) + '</option>';
    }).join('') + '</select>';
    var add = '<button type="button" class="btn wr-add-bot" data-bot-seat="' + seat + '">Add bot</button>';
    if (compact) return '<div class="wr-bot-picker">' + select + add + '</div>';
    return '<label>Bot ' + select + '</label> ' + add;
  }

  // The "Fill Seat with Bot" popup (owner Decision 3, SWUSim/docs/todo-twinsuns-fill-bot.md). Top to bottom: paste a
  // list, pick a saved deck, or pick a pre-con — one at a time, so choosing in one clears the other two. A pasted list
  // and a saved deck both ride the 'paste' profile; the server validates either exactly like a human's deck
  // (AddBot.php → validateDeck), so any refusal is shown here and the popup stays open to fix it.
  // Appended to <body>, so the 1.5s roster redraw never touches it.
  var BOTDLG_MARK = '<span class="wr-botdlg-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"' +
    ' stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 12.5 9.5 17.5 19.5 6.5"/></svg></span>';
  // "Leader · Leader / Base · 80 cards · singleton" — the main menu's pre-con meta line, from the profile's cards.
  function preconMeta(p) {
    var cards = p.cards || [], names = function (k) {
      return cards.filter(function (c) { return c.kind === k; }).map(function (c) { return esc(c.name); });
    };
    var meta = names('leader').join(' · '), base = names('base');
    if (base.length) meta += ' / ' + base.join(' · ');
    if (p.count) meta += ' · <b>' + Number(p.count) + ' cards</b> · singleton';
    return meta;
  }
  function openFillBotDialog(seat, team) {
    if (document.querySelector('.wr-botdlg-overlay')) return;
    var teamName = team ? team.charAt(0).toUpperCase() + team.slice(1) : '';
    // Team Suns: a pre-con repeating a leader already on this team cannot be added (team-wide unique leaders).
    var clashes = function (id) { return !!team && ((botProfiles[id] || {}).clashTeams || []).indexOf(team) >= 0; };
    var ids = Object.keys(botProfiles);
    var pasteId = ids.filter(function (id) { return (botProfiles[id] || {}).deck === 'paste'; })[0] || '';
    var preIds = ids.filter(function (id) { return (botProfiles[id] || {}).deck === 'precon'; });
    // The saved decks are the page's own library dropdown (rendered for a signed-in viewer), copied rather than
    // re-fetched — same options, same data-queue-input chosenDeck() already reads.
    var libSel = document.querySelector('#wr-deck-library .dl-select:not([data-source])');
    var ssSel = document.querySelector('#wr-deck-library .dl-select[data-source="swustats"]');
    var secs = '';
    if (pasteId) {
      secs += '<div class="wr-botdlg-sec"><label class="wr-botdlg-lbl" for="wr-botdlg-paste">Deck link or list</label>' +
        '<textarea id="wr-botdlg-paste" class="wr-botdlg-paste" spellcheck="false"' +
        ' placeholder="A swudb link, or the deck JSON / text export"></textarea></div>';
      var savedSel = '';
      if (libSel) {
        var has = libSel.options.length > 1;
        savedSel = '<select id="wr-botdlg-saved" class="wr-botdlg-saved"' + (has ? '' : ' disabled') + '>' +
          (has ? libSel.innerHTML : '<option value="">No saved decks yet</option>') + '</select>';
      }
      if (ssSel && window.SWUDeckSource) {
        // spec 2026-10-10 §2: the same SWUStats / Saved toggle as the page's own library
        var ssHas = ssSel.options.length > 1 && !ssSel.disabled;
        var ssInner = '<select id="wr-botdlg-ss" class="wr-botdlg-saved" data-source="swustats"' + (ssHas ? '' : ' disabled') + '>' +
          (ssHas ? ssSel.innerHTML : '<option value="">No SWUStats decks</option>') + '</select>';
        secs += '<div class="wr-botdlg-sec"><span class="wr-botdlg-lbl" id="wr-botdlg-decks-lbl">Decks</span>' +
          SWUDeckSource.toggleHtml('wr-botdlg', ssInner,
            savedSel || '<div class="deck-library-empty">No saved decks yet</div>', 'wr-botdlg-decks-lbl') + '</div>';
      } else if (libSel) {
        secs += '<div class="wr-botdlg-sec"><label class="wr-botdlg-lbl" for="wr-botdlg-saved">Saved Decks</label>' + savedSel + '</div>';
      }
    }
    if (preIds.length) {
      secs += '<div class="wr-botdlg-sec"><div class="wr-botdlg-lbl" id="wr-botdlg-pclbl">Pre-Cons</div>' +
        '<div class="wr-botdlg-note">' + preIds.length + ' pre-con' + (preIds.length === 1 ? '' : 's') +
        ', each a complete Twin Suns deck.</div>' +
        '<div class="wr-botdlg-well"><ul class="wr-botdlg-pcs" role="radiogroup" aria-labelledby="wr-botdlg-pclbl">' +
        preIds.map(function (id, i) {
          var p = botProfiles[id] || {}, rid = 'wr-botdlg-pc-' + i, clash = clashes(id);
          var first = preIds.filter(function (x) { return !clashes(x); })[0];
          return '<li class="wr-botdlg-pc' + (clash ? ' wr-botdlg-pc-off' : '') + '"><input class="wr-botdlg-pcin" type="radio" name="wr-botdlg-pick" id="' + rid + '"' +
            ' value="' + esc(id) + '"' + (id === first ? ' checked' : '') + (clash ? ' disabled' : '') + '>' +
            '<label class="wr-botdlg-pcrow" for="' + rid + '">' +
            '<span class="wr-botdlg-pccards">' + (p.cards || []).map(thumb).join('') + '</span>' +
            '<span class="wr-botdlg-pctext"><span class="wr-botdlg-pcname">' + esc(p.deckName || p.name) + BOTDLG_MARK + '</span>' +
            '<span class="wr-botdlg-pcmeta">' + (clash ? 'Team ' + esc(teamName) + ' already has this leader' : preconMeta(p)) + '</span></span></label></li>';
        }).join('') + '</ul></div></div>';
    }
    var o = document.createElement('div');
    o.className = 'wr-botdlg-overlay';
    o.innerHTML = '<div class="wr-botdlg" role="dialog" aria-modal="true" aria-labelledby="wr-botdlg-title">' +
      '<div class="wr-botdlg-head" id="wr-botdlg-title">' + (team ? 'Add a Bot to Team ' + esc(teamName) : 'Fill Seat ' + esc(seat) + ' with Bot') + '</div>' +
      '<div class="wr-botdlg-body">' + secs + '</div>' +
      '<div class="wr-botdlg-err" role="alert"></div>' +
      '<div class="wr-botdlg-actions"><button type="button" class="btn wr-botdlg-cancel">Cancel</button>' +
      '<button type="button" class="btn btn-primary wr-botdlg-add">Add Bot</button></div></div>';
    var close = function () { o.remove(); document.removeEventListener('keydown', onKey, true); };
    var onKey = function (e) { if (e.key === 'Escape') { e.preventDefault(); close(); } };
    var paste = o.querySelector('.wr-botdlg-paste');
    var savedSels = o.querySelectorAll('.wr-botdlg-saved');
    var activeSaved = function () {
      for (var i = 0; i < savedSels.length; i++) {
        var p = savedSels[i].closest('.decksrc__panel');
        if (!p || !p.hidden) return savedSels[i];
      }
      return null;
    };
    var resetSaved = function () { Array.prototype.forEach.call(savedSels, function (s) { s.selectedIndex = 0; }); };
    if (window.SWUDeckSource) SWUDeckSource.show(o.querySelector('[data-decksrc]'), SWUDeckSource.preferred());
    var radios = o.querySelectorAll('input[name=wr-botdlg-pick]');
    var clearRadios = function () { Array.prototype.forEach.call(radios, function (r) { r.checked = false; }); };
    if (paste) paste.addEventListener('input', function () {
      if (!paste.value.trim()) return;
      clearRadios(); resetSaved();
    });
    Array.prototype.forEach.call(savedSels, function (s) {
      s.addEventListener('change', function () {
        if (s.selectedIndex <= 0) return;
        clearRadios(); if (paste) paste.value = '';
      });
    });
    Array.prototype.forEach.call(radios, function (r) {
      r.addEventListener('change', function () { if (paste) paste.value = ''; resetSaved(); });
    });
    o.querySelector('.wr-botdlg-cancel').onclick = close;
    o.addEventListener('mousedown', function (e) { if (e.target === o) close(); });
    o.querySelector('.wr-botdlg-add').onclick = function () {
      var add = this, err = o.querySelector('.wr-botdlg-err');
      var profile = '', deck = '';
      var typed = paste ? paste.value.trim() : '';
      var saved = activeSaved();
      var savedOpt = saved && saved.selectedIndex > 0 ? saved.options[saved.selectedIndex] : null;
      var picked = o.querySelector('input[name=wr-botdlg-pick]:checked');
      if (typed) { profile = pasteId; deck = typed; }
      else if (savedOpt) { profile = pasteId; deck = savedOpt.getAttribute('data-queue-input') || savedOpt.getAttribute('data-id') || ''; }
      else if (picked) profile = picked.value;
      if (!profile || (profile === pasteId && !deck)) {
        err.textContent = 'Paste a deck, pick a saved deck, or choose a pre-con.'; return;
      }
      add.disabled = true; err.textContent = 'Checking the deck…';
      post('APIs/Lobbies/AddBot.php', 'lobbyID=' + encodeURIComponent(lobbyID) +
        '&authKey=' + encodeURIComponent(loadKey(lobbyID)) + '&botProfile=' + encodeURIComponent(profile) +
        '&botDeck=' + encodeURIComponent(deck) + (team ? '&team=' + encodeURIComponent(team) : '&seat=' + encodeURIComponent(seat)), function (r) {
          add.disabled = false;
          if (!r || !r.success) { err.textContent = (r && r.message) || 'Could not add the bot.'; return; }
          close();
          lastSig = '';   // the roster just changed
          if (typeof Toast === 'function') Toast(team ? 'Bot added to Team ' + teamName + '.' : 'Bot added to seat ' + seat + '.', { type: 'success' });
        });
    };
    document.addEventListener('keydown', onKey, true);
    document.body.appendChild(o);
    o.querySelector('.wr-botdlg-add').focus();
  }

  function renderInvite(d) {
    var host = el('wr-invite'); if (!host) return;
    if (!d.inviteCode) { host.innerHTML = ''; return; }
    var link = location.origin + appBase() + 'SharedUI/Sites/' + encodeURIComponent(ROOT) + '/WaitingRoom.php?invite=' + encodeURIComponent(d.inviteCode);
    // A PUBLIC room (Twin Suns only — nothing else has a public waiting room) shows the button alone.
    // The code is not a secret there: anyone can reach the room through matchmaking, so it is an
    // address, not a password, and printing 24 hex characters next to the button is noise. A PRIVATE
    // room keeps the code visible — there it IS the secret, and people read it out to each other.
    // Owner, 2026-09-26: "a strict copy link would be nice."
    // ⚠ d.isPrivate may be undefined when an older poll response is in flight; default to the
    // private presentation, which is the shape this page has always had.
    var isPublicRoom = d.isPrivate === false;
    var label = isPublicRoom ? 'Copy Link' : 'Copy Invite Link';
    var code = 'Invite: <strong>' + esc(d.inviteCode) + '</strong>';
    if (compact) code = '<span class="wr-invite-code">' + code + '</span>';
    host.innerHTML = (isPublicRoom ? '' : code + ' ') +
                     '<button id="wr-copy" type="button" class="btn"' +
                     (isPublicRoom || compact ? '' : ' style="margin-left:8px;"') + '>' + esc(label) + '</button>';
    el('wr-copy').onclick = function () {
      var b = el('wr-copy');
      // Never a native dialog — StyledDialog.js loads on every SiteDef site (Head.php) and provides
      // themed Toast/StyledPrompt. A window.prompt here would be an unthemed OS box mid-flow.
      // The fallback is a PROMPT rather than an alert on purpose: its input is selectable, so someone
      // whose clipboard was blocked can still copy the link by hand.
      var manual = function () {
        if (typeof StyledPrompt === 'function') {
          StyledPrompt('Your browser blocked the clipboard. Copy this ' + (isPublicRoom ? 'link' : 'invite link') + ':',
                       { title: isPublicRoom ? 'Room Link' : 'Invite Link', initial: link, confirmLabel: 'Done' });
        }
      };
      var copied = function () {
        b.textContent = 'Copied!';
        setTimeout(function () { b.textContent = label; }, 1200);
        if (typeof Toast === 'function') Toast((isPublicRoom ? 'Room' : 'Invite') + ' link copied.', { type: 'success' });
      };
      // WebKit needs the write inside the click turn, so nothing async may run before writeText.
      try {
        if (!navigator.clipboard || !navigator.clipboard.writeText) { manual(); return; }
        navigator.clipboard.writeText(link).then(copied, manual);
      } catch (e) { manual(); }
    };
  }

  // How many seats this room draws. One reader, so "4" in a message can never disagree with the grid.
  function seatCount(d) { return (d.seatModel && d.seatModel.maxPlayers) || d.maxPlayers || 2; }

  // A way back into matchmaking, so no refusal is a wall. Rendered only when the server says the
  // format is queueable (`canRequeue`), because a private room has no public queue to fall back to.
  function requeueButton(d, label) {
    if (!d || !d.canRequeue) return '';
    return ' <button id="wr-requeue" type="button" class="btn" style="font-size:12px;">' + esc(label) + '</button>';
  }
  function bindRequeue(d) {
    var b = el('wr-requeue'); if (!b) return;
    b.onclick = function () { doRequeue(d); };
  }

  // Queue for a DIFFERENT room in the same format, with the deck already chosen here. Going through
  // JoinQueue rather than bouncing to the main menu keeps the deck they just picked — being told "that
  // room is full" and then having to re-pick a deck on another page is the same dead end with extra
  // steps. The seat they are not sitting in needs no releasing, and LobbyReleaseOtherSeats handles the
  // case where they were.
  function doRequeue(d) {
    var deck = chosenDeck();
    var msg = el('wr-deck-msg');
    if (!deck) {
      if (msg) { msg.style.color = '#ff6b6b'; msg.textContent = 'Pick a deck first, then search for another room.'; }
      return;
    }
    var b = el('wr-requeue'); if (b) { b.disabled = true; b.textContent = 'Searching…'; }
    post('APIs/Lobbies/JoinQueue.php',
      'rootName=' + encodeURIComponent(ROOT) + '&format=' + encodeURIComponent(d.format || '') +
      '&queueType=' + encodeURIComponent((d.seatModel && d.seatModel.queueType) || 'bo1') +
      '&deckLink=' + encodeURIComponent(deck) + '&preconstructedDeck=&game_type=',
      function (r) {
        if (!r.success) {
          if (b) { b.disabled = false; b.textContent = 'Find another room'; }
          if (msg) { msg.style.color = '#ff6b6b'; msg.textContent = r.message || 'Could not find another room.'; }
          return;
        }
        navigating = true;
        if (r.authKey && r.lobbyID) saveKey(r.lobbyID, r.authKey);
        // A full page load, not an in-place swap: every piece of this page's state (lobbyID, myPlayerID,
        // inviteCode, lastSig, the poll timer) belongs to the room we are leaving.
        location.href = r.gameName
          ? appBase() + 'NextTurn.php?gameName=' + encodeURIComponent(r.gameName) +
            '&playerID=' + encodeURIComponent(r.playerID || 1) + '&folderPath=' + encodeURIComponent(ROOT)
          : location.pathname + '?lobby=' + encodeURIComponent(r.lobbyID || '');
      });
  }

  // Match length for the next match (SWUSim 1v1 rooms — the only rooms whose endpoint accepts it): the host gets the
  // menu's options toggle (.seg — swusim-menu-2.css styles it site-wide), everyone else reads the current value.
  function bestOfControl(d, isHost) {
    if (ROOT !== 'SWUSim' || seatCount(d) !== 2) return '';
    // A format that allows one length only (SWUSim 1v1 Always Two: Bo1) has nothing to choose.
    if (d.seatModel && Array.isArray(d.seatModel.queueTypes) && d.seatModel.queueTypes.length < 2) return '';
    var qt = (d.seatModel && d.seatModel.queueType) === 'bo3' ? 'bo3' : 'bo1';
    if (!isHost) return '<span class="wr-bestof"><span class="wr-bestof-lbl">Match</span><span id="wr-bestof-text">' +
                       (qt === 'bo3' ? 'Best of 3' : 'Best of 1') + '</span></span>';
    var opt = function (v, label) {
      return '<input class="seg__in u-vh" type="radio" name="wr-bestof" id="wr-bestof-' + v + '" value="' + v + '"' +
             (qt === v ? ' checked' : '') + '><label class="seg__opt ch" for="wr-bestof-' + v + '">' + label + '</label>';
    };
    return '<span class="wr-bestof"><span class="wr-bestof-lbl">Match</span><span class="seg" role="radiogroup" aria-label="Match length">' +
           opt('bo1', 'Best of 1') + opt('bo3', 'Best of 3') + '</span></span>';
  }
  function bindBestOf(isHost) {
    if (!isHost) return;
    Array.prototype.forEach.call(document.querySelectorAll('input[name="wr-bestof"]'), function (inp) {
      inp.onchange = function () {
        post('APIs/Lobbies/UpdateLobbyQueueType.php',
          'rootName=' + encodeURIComponent(ROOT) + '&lobbyID=' + encodeURIComponent(lobbyID) +
          '&authKey=' + encodeURIComponent(loadKey(lobbyID)) + '&queueType=' + encodeURIComponent(inp.value),
          function (r) { if (!r.success) el('wr-hint').textContent = r.message || 'Could not change the match length.'; lastSig = ''; });
      };
    });
  }

  function renderControls(d, seated) {
    var head = el('wr-head-actions'), left = el('wr-actions-left'), right = el('wr-actions-right');
    if (!head || !left || !right) return;
    var me = (d.roster || []).filter(function (r) { return r.playerID === myPlayerID; })[0];
    var isHost = !!(me && me.isHost);
    var full = (d.numPlayers || 0) >= seatCount(d);

    if (!seated) {
      // Nothing to leave yet, Start is not yours, and joining is ALREADY the deck bar's button —
      // a second "Join" beside it was two controls for one action. The deck bar keeps it, because
      // that is where the deck you are joining with is chosen.
      head.innerHTML = '';
      right.innerHTML = '';
      el('wr-ready-slot').innerHTML = '';   // nothing to ready until you hold a seat
      var jb = el('wr-deck-btn');
      if (jb) jb.disabled = full;
      // ⚠ A FULL ROOM IS NOT A DEAD END, and this is the whole point of the page staying live. The poll
      // keeps running, `full` is recomputed on every render, and the button re-enables itself the moment
      // somebody leaves — so the honest thing to say is that we are waiting, not that the door is shut.
      // "Lobby is full." was accurate and told them nothing about what to do with that.
      // ⚠ THE COUNT IS NOT REPEATED HERE. #wr-status draws it beside the people icon immediately to the
      // left of this sentence, and the blockers line already follows that rule for the same reason:
      // "4/4  This room is full (4/4)" reads as noise. The COUNT belongs to the icon; this line's job
      // is what it MEANS and what happens next. (The server's refusal message does name the numbers —
      // it is shown with no icon beside it.)
      el('wr-hint').textContent = compact ? '' : full
        ? 'This room is full. Waiting for a seat to open — you will be able to join as soon as one does.'
        : 'Pick a deck to take a seat.';
      // The spectator promise, and it is a PROMISE the server keeps: if the host starts before a seat
      // opens, PollLobbyUpdates answers `spectator` and the poll below sends playerID=S rather than
      // dropping them (owner, 2026-09-26). Only worth saying while they cannot act.
      left.innerHTML = '<div style="font-size:12px;color:#aab6c4;">' +
        (full ? 'You are not seated. If the game starts before a seat opens, you will watch as a spectator.'
              : 'You are not seated yet.') +
        '</div>' + requeueButton(d, 'Find another room');
      bindRequeue(d);
      return;
    }
    var blockers = d.blockers || [];
    var amReady = !!(me && me.ready);
    // Leave sits in the HEADER, deliberately far from Start: the destructive action should not be
    // adjacent to the one everyone is waiting on. Ready is yours (bottom left); Start is the host's
    // (bottom right). Both are always rendered so it is obvious which one belongs to you.
    head.innerHTML  = '<button id="wr-leave" type="button" class="btn">Leave</button>';
    head.insertAdjacentHTML('afterbegin', bestOfControl(d, isHost));   // the match length sits left of Leave
    bindBestOf(isHost);
    // Ready lives NEXT TO the deck button, not on its own row: loading a deck auto-readies you, so
    // the two are one thought — "this is my deck, and I'm good to go". #wr-actions-left is otherwise
    // empty, and is where the Kick Host vote lives once its window is open: a host who is present
    // but not starting the room, in a 3+ human room that has sat unchanged for
    // SWU_HOSTVOTE_ARM_AFTER, can be voted out by everyone else (same rule as the in-game kick
    // vote — 2 of 2 at three seats, 2 of 3 at four). The host never sees this button; there is
    // nobody to remove it FROM if there is no host, so it is host-relative rather than "not you".
    var hv = d.hostVote || {};
    left.innerHTML = (hv.open && !isHost)
      ? '<button id="wr-hostkick" type="button" class="btn wr-hostkick"' + (hv.canVote ? '' : ' disabled') + '>' +
        esc((hv.youVoted ? 'Voted to remove host' : 'Vote to remove host') + ' (' + hv.yesCount + '/' + hv.needed + ')') +
        '</button>'
      : '';
    el('wr-ready-slot').innerHTML =
      '<button id="wr-ready" type="button" class="btn"' + (me && me.deckOk ? '' : ' disabled') + '>' +
      (amReady ? 'Unready' : 'Ready') + '</button>';
    // Only the HOST can ever start, so only the host sees the button at all — a permanently disabled
    // control is noise for everyone else, and the hint line already tells them what is being waited on.
    // The host DOES keep seeing it while blocked: disabled-with-a-reason is the feedback that tells
    // them why they cannot start yet.
    // ⚠ The success skin is applied only while Start is LIVE. .btn-success wires the theme's
    // --success / --success-surface tokens, and .btn:disabled only dims (opacity .42, saturate .4) —
    // so keeping the class on a disabled button yields a washed-out GREEN, not the neutral grey a
    // disabled control should be. Dropping the class falls back to the default .btn skin.
    var canStart = isHost && !blockers.length;
    right.innerHTML = isHost
      ? '<button id="wr-start" type="button" class="btn wr-btn-start' +
          (canStart ? ' btn-success' : '') + '"' + (canStart ? '' : ' disabled') + '>Start Game</button>'
      : '';
    // ⚠ THE BLOCKERS SPEAK FOR THEMSELVES — do not append to them. A "share the room link to fill it
    // faster" nudge was tried here and cut (owner, 2026-09-27): the Copy Link button sits at the top of
    // this same page, so the line was telling people to use a control they were already looking at, in
    // the voice of a growth prompt. The seat-count icon and the empty tiles carry "you are early"
    // without anyone being told to do anything.
    // Each blocker is its own sentence; a bare one gets its full stop, so two never read as "ready.; Player 2".
    el('wr-hint').textContent = compact ? '' : blockers.length
      ? blockers.map(function (b) { return /[.!?]$/.test(b) ? b : b + '.'; }).join(' ')
      : (isHost ? 'Everyone is ready — press Start.' : 'Everyone is ready — waiting for the host.');
    el('wr-ready').onclick = function () { doSetReady(!amReady); };
    if (el('wr-start')) el('wr-start').onclick = doStart;   // absent for non-hosts
    if (el('wr-hostkick')) el('wr-hostkick').onclick = doVoteKickHost;
    el('wr-leave').onclick = doLeave;
  }

  // ── High Ground (SWUSim king-of-the-hill rooms) ───────────────────────────────────────────────────
  // docs/superpowers/specs/2026-10-30-swusim-high-ground-design.md. Drawn ONLY when the poll carries `highGround` (SWUSim
  // High Ground rooms); every other room renders exactly as before. People are named by lobby playerID — the poll never
  // sends anyone else's room key. Actions go to SWUSim/HighGroundAction.php.
  function hgPost(action, extra, cb) {
    post('SWUSim/HighGroundAction.php', 'lobbyID=' + encodeURIComponent(lobbyID) + '&authKey=' + encodeURIComponent(loadKey(lobbyID)) +
      '&action=' + encodeURIComponent(action) + (extra || ''), function (r) {
        if (!r.success) el('wr-hint').textContent = r.message || 'That didn’t work — try again.';
        lastSig = '';
        if (cb) cb(r);
      });
  }
  function hgWatchUrl(hg) {
    return appBase() + 'NextTurn.php?gameName=' + encodeURIComponent(hg.live.gameName) + '&playerID=S&authKey=' +
      encodeURIComponent(hg.watchKey || '') + '&folderPath=' + encodeURIComponent(ROOT);
  }
  function hgSeatUrl(hg) {
    return appBase() + 'NextTurn.php?gameName=' + encodeURIComponent(hg.live.gameName) + '&playerID=' + encodeURIComponent(hg.me.seat) +
      '&folderPath=' + encodeURIComponent(ROOT);
  }
  // A hill player is sent to their own board ONCE per game (then the room shows "Back to your game"), so coming back to
  // read the room or the chat during their own match never bounces them away again.
  function hgSendToGame(hg) {
    var flag = 'tcg:hg:went:' + hg.live.gameName;
    try { if (sessionStorage.getItem(flag)) return false; sessionStorage.setItem(flag, '1'); } catch (e) { return false; }
    hgSeatCookies();
    navigating = true;
    location.href = hgSeatUrl(hg);
    return true;
  }
  // The board reads the seat from lastAuthKey (same hand-off as the plain room's Start); a member's room key IS their seat key.
  function hgSeatCookies() {
    var k = loadKey(lobbyID);
    if (!k) return;
    document.cookie = 'tcgengine_' + ROOT.replace(/[^A-Za-z0-9_]/g, '') + '_lastAuthKey=' + encodeURIComponent(k) + '; max-age=' + (30*24*60*60) + '; path=' + appBase() + '; SameSite=Lax';
    try { document.cookie = 'lastAuthKey=' + encodeURIComponent(k) + '; max-age=' + (30*24*60*60) + '; path=/; SameSite=Lax'; } catch (e) {}
  }
  // Lets a member who is WATCHING chat from the board (SWUSim/Custom/ChatPolicy.php checks it). Strict: never sent cross-site.
  function hgMemberCookie() {
    var k = loadKey(lobbyID);
    if (k) document.cookie = 'tcg_hg_' + lobbyID.replace(/[^A-Za-z0-9_.]/g, '') + '=' + encodeURIComponent(k) + '; max-age=86400; path=/; SameSite=Strict';
  }
  // ── Limited (SWUSim Sealed rooms) ─────────────────────────────────────────────────────────────────────────────────
  // docs/superpowers/specs/2026-11-04-swusim-limited-sealed-draft-design.md. Drawn ONLY when the poll carries `limited`:
  // SWUSim/Limited/ui/limited-room.js renders #lt-root in place of the seat tiles and the deck bar (nobody brings a deck).
  // Actions go to SWUSim/LimitedAction.php; a seat is sent to its own board once per game, as in High Ground.
  var limitedRoom = false;
  function ltCtx() {
    return {
      appBase: appBase(), lobbyID: lobbyID,
      post: function (action, params, cb) {
        post('SWUSim/LimitedAction.php', 'lobbyID=' + encodeURIComponent(lobbyID) + '&authKey=' + encodeURIComponent(loadKey(lobbyID)) +
          '&action=' + encodeURIComponent(action) + (params ? '&' + params : ''), function (r) {
            if (!r.success && r.message) el('wr-hint').textContent = r.message;
            if (cb) cb(r);
          });
      },
      join: doJoin,
      backToGame: function (live) { ltGoToGame(live); }
    };
  }
  function ltGoToGame(live) {
    hgSeatCookies();   // the board reads the seat from lastAuthKey; a seat's room key IS its seat key
    navigating = true;
    location.href = appBase() + 'NextTurn.php?gameName=' + encodeURIComponent(live.gameName) + '&playerID=' + encodeURIComponent(live.seat) +
      '&folderPath=' + encodeURIComponent(ROOT);
  }
  function ltSendToGame(live) {
    var flag = 'tcg:lt:went:' + live.gameName;
    try { if (sessionStorage.getItem(flag)) return false; sessionStorage.setItem(flag, '1'); } catch (e) { return false; }
    ltGoToGame(live);
    return true;
  }
  function renderLimited(d) {
    var lt = d.limited, seated = !!lt.me;
    setState(seated ? 'seated' : 'notseated');
    el('wr-title').textContent = 'Limited';
    ['wr-roster', 'wr-hr', 'wr-deck', 'wr-removed'].forEach(function (id) { if (el(id)) el(id).style.display = 'none'; });
    el('wr-actions-left').innerHTML = '';
    el('wr-actions-right').innerHTML = '';
    el('wr-head-actions').innerHTML = seated ? '<button id="wr-leave" type="button" class="btn">Leave</button>' : '';
    // Once the event has started, leaving drops the seat for good (in Sealed, with two seats, it forfeits): ask first.
    if (el('wr-leave')) el('wr-leave').onclick = function () {
      if (lt.phase === 'setup' || lt.phase === 'done') { doLeave(); return; }
      var ask = lt.mode !== 'draft' ? 'Leave the event? You give up your seat and your opponent wins.'
        : lt.phase === 'drafting' ? 'Leave the draft? You give up your seat for good, and the rest of your picks are made for you.'
        : 'Leave the event? You give up your seat for good.';
      if (window.StyledConfirm) window.StyledConfirm(ask, { title: 'Leave the event', danger: true, confirmLabel: 'Leave' }).then(function (ok) { if (ok) doLeave(); });
      else if (window.confirm(ask)) doLeave();
    };
    el('wr-status').style.display = '';
    el('wr-count-n').textContent = lt.seats.filter(function (s) { return !s.dropped; }).length + (lt.mode === 'draft' ? '/8' : '/2');
    renderInvite(d);
    if (window.SWULimitedRenderRoom) window.SWULimitedRenderRoom(el('lt-root'), lt, ltCtx());
  }

  function hgName(hg, pid) {
    var m = (hg.members || []).filter(function (x) { return x.playerID === pid; })[0];
    return m ? m.name : '—';
  }
  function hgMember(hg, pid) { return (hg.members || []).filter(function (x) { return x.playerID === pid; })[0] || null; }
  function hgIdentity(m) { return m ? esc(((m.leaders || []).join(' / ') || '?') + ' · ' + (m.base || '?')) : ''; }
  function hgFormatName(f) { f = String(f || ''); return f ? f.charAt(0).toUpperCase() + f.slice(1) : ''; }

  function renderHighGround(d) {
    var hg = d.highGround, me = hg.me || null, myPid = me ? me.playerID : 0;
    var host = (hg.members || []).some(function (m) { return m.isHost && m.playerID === myPid; });
    // The host's way out for someone called up who walked away (spec: "moves them down the line or kicks them"): on the
    // hill banner and in the bleachers, where the line's own arrows can't reach. Never on yourself.
    var hgHostTools = function (pid) {
      if (!host || pid === myPid) return '';
      return '<span class="hg-row-ctl"><button type="button" class="btn hg-toback" data-pid="' + pid + '" title="Send to the back of the line">Back of line</button>' +
        '<button type="button" class="btn hg-kick" data-pid="' + pid + '" title="Remove from the room">✕</button></span>';
    };
    var root = el('hg-root');   // empty in every other room
    ['wr-roster', 'wr-hr'].forEach(function (id) { if (el(id)) el(id).style.display = 'none'; });
    el('wr-actions-left').innerHTML = '';
    el('wr-actions-right').innerHTML = '';
    el('wr-ready-slot').innerHTML = '';
    var t = el('wr-title'); t.textContent = 'High Ground'; t.classList.add('hg-title');
    el('wr-count-n').textContent = (hg.members || []).length + '/' + (hg.max || 16);
    // Top bar: format, the match length (host toggles it between matches), Leave.
    // The match length uses the SAME toggle as every other private lobby (bestOfControl): both lengths shown, the current
    // one selected; everyone else reads it. Locked while a match is on — it applies to the next one.
    var qt = hg.bestOf === 3 ? 'bo3' : 'bo1', bo = qt === 'bo3' ? 'Best of 3' : 'Best of 1';
    var boHtml = host
      ? '<span class="wr-bestof"><span class="wr-bestof-lbl">Match</span><span class="seg" role="radiogroup" aria-label="Match length">' +
        ['bo1', 'bo3'].map(function (v) {
          return '<input class="seg__in u-vh" type="radio" name="hg-bestof" id="hg-bestof-' + v + '" value="' + v + '"' +
            (qt === v ? ' checked' : '') + (hg.live ? ' disabled' : '') + '><label class="seg__opt ch" for="hg-bestof-' + v + '">' +
            (v === 'bo3' ? 'Best of 3' : 'Best of 1') + '</label>';
        }).join('') + '</span></span>'
      : '<span class="wr-bestof"><span class="wr-bestof-lbl">Match</span><span id="wr-bestof-text" class="hg-bestof-text">' + bo + '</span></span>';
    // The format sits on its own line under the title: the header row is exactly the plain room's (length + Leave), which
    // is what fits a phone.
    el('wr-state').innerHTML = '<span class="hg-format">' + esc(hgFormatName(d.format)) + '</span>';
    el('wr-head-actions').innerHTML = boHtml +
      (me ? '<button id="wr-leave" type="button" class="btn">Leave</button>' : '');

    // The hill banner: the match that's on, or the next one.
    var banner = '';
    if (hg.live) {
      var s = hg.live.score || {}, p = hg.live.players || [];
      banner = '<div class="hg-banner-live">On the hill now · Game ' + hg.live.gameNumber + ' of ' + hg.live.bestOf +
        ' · ' + (s['1'] || 0) + '–' + (s['2'] || 0) + '</div>' +
        '<div class="hg-vs"><span class="hg-who">' + esc(hgName(hg, p[0])) + '</span><span class="hg-vs-sep">vs</span>' +
        '<span class="hg-who">' + esc(hgName(hg, p[1])) + '</span></div>' +
        (me && me.onLiveMatch ? '<button id="hg-back" type="button" class="btn btn-success">Back to your game</button>'
                              : (me ? '<button id="hg-watch" type="button" class="btn btn-success">Watch live</button>' : ''));
    } else {
      var np = hg.nextPair || [];
      var side = function (pid, holder) {
        var m = hgMember(hg, pid);
        return '<div class="hg-contender">' + (holder ? '<span class="hg-holds">⛰ holds the hill</span>' : '') +
          '<span class="hg-who">' + esc(hgName(hg, pid)) + '</span><span class="hg-ident">' + hgIdentity(m) + '</span>' +
          '<span class="wr-pill ' + (m && m.ready ? 'hg-ready-on' : 'hg-ready-off') + '">' + (m && m.ready ? 'READY' : 'NOT READY') + '</span>' +
          hgHostTools(pid) + '</div>';
      };
      var holder = (hg.hill || []).length === 1 && np[0] === hg.hill[0];
      banner = '<div class="hg-banner-next">Next match</div>' + (np.length === 2
        ? '<div class="hg-vs">' + side(np[0], holder) + '<span class="hg-vs-sep">vs</span>' + side(np[1], false) + '</div>'
        : '<div class="hg-wait">Waiting for a challenger to join the line.</div>') +
        (hg.drawn ? '<div class="hg-note">That match was drawn — either of you may step down.</div>' : '');
    }
    // Host: Start next match (waits for both Ready) or End match (no result).
    var hostCtl = '';
    if (host && hg.live) {
      hostCtl = '<button id="hg-end" type="button" class="btn">End match</button><span id="hg-end-pick" class="hg-end-pick" hidden>' +
        'Who left? ' + (hg.live.players || []).map(function (pid) {
          return '<button type="button" class="btn hg-gone" data-pid="' + pid + '">' + esc(hgName(hg, pid)) + '</button>'; }).join('') + '</span>';
    } else if (host) {
      var np2 = hg.nextPair || [];
      var bothReady = np2.length === 2 && np2.every(function (pid) { var m = hgMember(hg, pid); return m && m.ready && m.deckOk; });
      hostCtl = '<button id="hg-start" type="button" class="btn wr-btn-start"' + (bothReady ? '' : ' disabled') +
        '>Start next match</button>';
    }
    // The line (host: ↑ ↓ ✕), the bleachers, and Tonight.
    var line = hg.line || [];
    var lineHtml = line.map(function (pid, i) {
      var m = hgMember(hg, pid), mine = pid === myPid;
      return '<li class="hg-line-row' + (mine ? ' hg-me' : '') + '" data-pid="' + pid + '"><span class="hg-pos">' + (i + 1) + '</span>' +
        '<span class="hg-name">' + esc(hgName(hg, pid)) + '</span>' + (mine ? ' <span class="hg-you">(you)</span>' : '') +
        '<span class="hg-ident">' + hgIdentity(m) + '</span>' +
        (host ? '<span class="hg-row-ctl"><button type="button" class="btn hg-up" title="Move up"' + (i === 0 ? ' disabled' : '') + '>↑</button>' +
                '<button type="button" class="btn hg-down" title="Move down"' + (i === line.length - 1 ? ' disabled' : '') + '>↓</button>' +
                (mine ? '' : '<button type="button" class="btn hg-kick" title="Remove from the room">✕</button>') + '</span>' : '') + '</li>';
    }).join('');
    var bleachers = (hg.bleachers || []).map(function (pid) {
      return '<li class="hg-bleacher' + (pid === myPid ? ' hg-me' : '') + '"><span class="hg-name">' + esc(hgName(hg, pid)) + '</span>' +
        (pid === myPid ? ' <span class="hg-you">(you)</span>' : '') + hgHostTools(pid) + '</li>';
    }).join('');
    var rows = (hg.tonight || []).map(function (r) {
      return '<tr><td class="hg-t-name">' + esc(r.name) + '</td><td class="hg-t-id">' + esc((r.leader || '?') + ' / ' + (r.base || '?')) +
        (r.deckName !== undefined ? '<span class="hg-t-deck">' + esc(r.deckName || 'Unnamed list') + '</span>' : '') + '</td>' +
        '<td class="hg-t-wld">' + r.w + '-' + r.l + '-' + r.d + '</td></tr>';
    }).join('');
    // My buttons.
    var mine = '';
    if (me) {
      var inNext = !hg.live && (hg.nextPair || []).indexOf(myPid) >= 0;
      var meM = hgMember(hg, myPid);
      if (inNext) mine += '<button id="hg-ready" type="button" class="btn' + (meM && meM.ready ? '' : ' btn-success') + '"' + (meM && meM.deckOk ? '' : ' disabled') + '>' + (meM && meM.ready ? 'Not ready' : 'Ready') + '</button>';
      if (me.canStepDown) mine += '<button id="hg-stepdown" type="button" class="btn">Step down</button>';
      mine += '<button id="hg-deck" type="button" class="btn">Change my deck</button>';
      if (me.where === 'bleachers') mine += '<button id="hg-joinline" type="button" class="btn">Join the line</button>';
      else if (!me.onLiveMatch) mine += '<button id="hg-tobleachers" type="button" class="btn">Go to the bleachers</button>';
    }
    root.innerHTML =
      '<section id="hg-banner" class="hg-banner">' + banner + '</section>' +
      (hostCtl ? '<div class="hg-hostctl">' + hostCtl + '</div>' : '') +
      '<div class="hg-cols">' +
        '<section class="hg-col"><h3 class="hg-h">The line</h3>' +
          (lineHtml ? '<ol id="hg-line" class="hg-line">' + lineHtml + '</ol>' : '<ol id="hg-line" class="hg-line"></ol><p class="hg-empty">Nobody is waiting.</p>') +
          '<p class="hg-rule">Winner stays; loser goes to the back.</p>' +
          '<h3 class="hg-h">Bleachers</h3>' + (bleachers ? '<ul id="hg-bleachers" class="hg-bleachers">' + bleachers + '</ul>' : '<p class="hg-empty">Nobody in the bleachers.</p>') +
        '</section>' +
        '<section class="hg-col"><h3 class="hg-h">Tonight</h3>' +
          '<table id="hg-tonight" class="hg-tonight"><thead><tr><th>Player</th><th>Leader / Base</th><th>W-L-D</th></tr></thead><tbody>' +
          (rows || '<tr class="hg-t-empty"><td colspan="3">No games yet.</td></tr>') + '</tbody></table>' +
        '</section>' +
      '</div>' +
      (mine ? '<div id="hg-mine" class="hg-mine">' + mine + '</div>' : '');

    // Wiring.
    var on = function (id, fn) { var b = el(id); if (b) b.onclick = fn; };
    on('wr-leave', doLeave);
    Array.prototype.forEach.call(document.querySelectorAll('input[name="hg-bestof"]'), function (inp) {
      inp.onchange = function () { hgPost('setBestOf', '&queueType=' + encodeURIComponent(inp.value)); };
    });
    on('hg-watch', function () { hgMemberCookie(); navigating = true; location.href = hgWatchUrl(hg); });
    on('hg-back', function () { hgSeatCookies(); navigating = true; location.href = hgSeatUrl(hg); });
    on('hg-start', function () { this.disabled = true; hgPost('start'); });
    on('hg-end', function () { var p = el('hg-end-pick'); if (p) p.hidden = !p.hidden; });
    Array.prototype.forEach.call(root.querySelectorAll('.hg-gone'), function (b) {
      b.onclick = function () { hgPost('endMatch', '&gonePlayerID=' + encodeURIComponent(b.getAttribute('data-pid'))); };
    });
    var move = function (pid, delta) {
      var order = line.slice(), i = order.indexOf(pid), j = i + delta;
      if (i < 0 || j < 0 || j >= order.length) return;
      order[i] = order[j]; order[j] = pid;
      hgPost('reorder', '&order=' + encodeURIComponent(order.join(',')));
    };
    var kickPid = function (pid, btn) {
      btn.disabled = true;
      post('APIs/Lobbies/KickSeat.php', 'lobbyID=' + encodeURIComponent(lobbyID) + '&authKey=' + encodeURIComponent(loadKey(lobbyID)) +
        '&targetPlayerID=' + encodeURIComponent(pid), function (r) {
          if (!r.success) { el('wr-hint').textContent = r.message || 'Could not remove that player.'; btn.disabled = false; }
          lastSig = '';
        });
    };
    Array.prototype.forEach.call(root.querySelectorAll('.hg-line-row'), function (row) {
      var pid = Number(row.getAttribute('data-pid'));
      var up = row.querySelector('.hg-up'), down = row.querySelector('.hg-down'), kick = row.querySelector('.hg-kick');
      if (up) up.onclick = function () { move(pid, -1); };
      if (down) down.onclick = function () { move(pid, 1); };
      if (kick) kick.onclick = function () { kickPid(pid, kick); };
    });
    Array.prototype.forEach.call(root.querySelectorAll('.hg-toback[data-pid]'), function (b) {
      b.onclick = function () { b.disabled = true; hgPost('sendToBack', '&targetPlayerID=' + encodeURIComponent(b.getAttribute('data-pid'))); };
    });
    Array.prototype.forEach.call(root.querySelectorAll('.hg-kick[data-pid]'), function (b) {
      b.onclick = function () { kickPid(Number(b.getAttribute('data-pid')), b); };
    });
    on('hg-ready', function () {
      var b = this; b.disabled = true;
      post('APIs/Lobbies/SetReady.php', 'lobbyID=' + encodeURIComponent(lobbyID) + '&authKey=' + encodeURIComponent(loadKey(lobbyID)) +
        '&ready=' + (meM && meM.ready ? '0' : '1'), function (r) {
          if (!r.success) { el('wr-hint').textContent = r.message || 'Could not change ready state.'; b.disabled = false; }
          lastSig = '';
        });
    });
    on('hg-stepdown', function () { hgPost('stepDown'); });
    on('hg-tobleachers', function () { hgPost('toBleachers'); });
    on('hg-joinline', function () { hgPost('joinLine'); });
    on('hg-deck', function () { var i = el('wr-deck-input'); if (i) { i.scrollIntoView({ block: 'center' }); i.focus(); } });
    // The hint line: what Start is waiting on, for everyone.
    var np3 = hg.nextPair || [];
    el('wr-hint').textContent = hg.live ? '' : (np3.length < 2 ? 'Two people need to be in line.'
      : np3.filter(function (pid) { var m = hgMember(hg, pid); return !(m && m.ready); }).map(function (pid) { return hgName(hg, pid); }).join(' and ')
          .replace(/^(.+)$/, 'Waiting for $1 to be Ready.'));
  }

  function render(d) {
    // Attach the chat panel ONCE, as soon as the poll has told us which lobby this is and we hold a
    // key for it. ⚠ The room poll runs every 1.5s forever; attaching per render would stack another
    // 2s chat poll on every tick.
    if (!window.__tcgChatAttached && lobbyID && window.TCGChatPanel) {
      window.__tcgChatAttached = true;
      window.TCGChatPanel.attach({
        scope: { lobbyID: lobbyID },
        playerID: myPlayerID || 1,
        authKey: loadKey(lobbyID) || '',
        folderPath: ROOT,
        canSend: !!d.canChat,
        cannotSendReason: d.cannotChatReason || ''
      });
    }
    // SWUSim High Ground: its own screen (line, hill, bleachers, Tonight) in place of the seat tiles and controls.
    if (d.highGround) {
      var hgSeated = !!d.highGround.me;
      setState(hgSeated ? 'seated' : 'notseated');
      el('wr-status').style.display = '';
      el('wr-deck').style.display = '';
      var hdb = el('wr-deck-btn');
      if (hdb) { hdb.textContent = hgSeated ? 'Change deck' : 'Join with this deck'; if (hgSeated) hdb.disabled = false; }
      renderInvite(d);
      renderHighGround(d);
      return;
    }
    // SWUSim Limited: its own panel (settings, seats, the build clock, the result) — no deck bar, no seat tiles.
    if (d.limited) {
      limitedRoom = true;
      document.body.classList.add('wr-limited');
      renderLimited(d);
      return;
    }
    var seated = !!(myPlayerID && (d.roster || []).some(function (r) { return r.playerID === myPlayerID; }));
    iAmHost = (d.roster || []).some(function (r) { return r.isHost && r.playerID === myPlayerID; });
    setState(seated ? 'seated' : 'notseated');
    el('wr-title').textContent = (d.seatModel && d.seatModel.teams) ? 'Team Room'
                               : (((d.seatModel && d.seatModel.maxPlayers) || 2) > 2 ? 'Room' : 'Private Lobby');
    el('wr-state').textContent = '';
    // Seats occupied vs seats available — the one number everyone in a lobby keeps checking.
    el('wr-status').style.display = '';
    el('wr-count-n').textContent = (d.numPlayers || 0) + '/' +
                                   ((d.seatModel && d.seatModel.maxPlayers) || d.maxPlayers || 2);
    // The deck panel stays available while seated — changing decks in the lobby is the point.
    el('wr-deck').style.display = '';
    var d2 = el('wr-deck2');
    if (d2) d2.style.display = (seated && d.seatModel && parseInt(d.seatModel.decksPerSeat, 10) > 1) ? '' : 'none';
    var db = el('wr-deck-btn');
    if (db) {
      db.textContent = seated ? 'Change deck' : 'Join with this deck';
      if (seated) db.disabled = false;   // the not-seated branch disables it when the lobby is full
    }
    renderInvite(d);
    renderRoster(d);
    renderHouseRules(d);
    renderControls(d, seated);
  }

  // The room cannot be reached. `d` carries the reason's context (canRequeue, format) when the poll
  // supplied one; a bare call keeps the old behaviour for the callers that have nothing to add.
  function renderGone(msg, d) {
    setState('gone');
    if (lobbyID) clearKey(lobbyID);
    el('wr-state').innerHTML = '<div style="color:#ff6b6b;">' + esc(msg || 'This lobby has ended.') + '</div>';
    el('wr-invite').innerHTML = '';
    el('wr-roster').innerHTML = '';
    el('wr-head-actions').innerHTML = '';
    el('wr-actions-right').innerHTML = '';
    el('wr-ready-slot').innerHTML = '';
    el('wr-status').style.display = 'none';   // no lobby, so no seat count to report
    // ⚠ THE DECK PICKER STAYS UP when there is a queue to fall back to, because the way out of this
    // page is "find me another room" and that needs a deck. Sending them to the main menu to re-pick
    // the deck they already chose is the same dead end with extra steps. The deck bar's own "Use this
    // deck" button is hidden: it would post against the room that just told us it is gone.
    var canRequeue = !!(d && d.canRequeue);
    var deckBtn = el('wr-deck-btn');
    if (deckBtn) deckBtn.style.display = canRequeue ? 'none' : '';
    el('wr-deck').style.display = canRequeue ? '' : 'none';
    // ⚠ NOT #wr-hint. It lives INSIDE #wr-status, which this function hides two lines down (there is no
    // lobby left to report a seat count for), so guidance written there is invisible — the first cut
    // put it there and the screenshot is what caught it. #wr-deck-msg sits directly under the deck bar,
    // which is where the next action is anyway.
    el('wr-hint').textContent = '';
    var goneMsg = el('wr-deck-msg');
    if (goneMsg) {
      goneMsg.style.color = '#aab6c4';
      goneMsg.textContent = canRequeue ? 'Pick a deck and search for another room.' : '';
    }
    el('wr-actions-left').innerHTML =
      '<a href="' + appBase() + 'SharedUI/MainMenu.php"><button type="button" class="btn">Back to menu</button></a>' +
      requeueButton(d, 'Find another room');
    bindRequeue(d);
  }

  // ── Actions ────────────────────────────────────────────────────────────────────────────────────
  // The chosen deck: a saved-library selection wins over the paste box, since picking from the list
  // is the more deliberate act.
  // SWUStats deck source (spec 2026-10-10 §2): with the toggle the library has TWO selects; the visible one counts.
  function activeLibSelect() {
    var all = document.querySelectorAll('#wr-deck-library .dl-select');
    for (var i = 0; i < all.length; i++) {
      var p = all[i].closest('.decksrc__panel');
      if (!p || !p.hidden) return all[i];
    }
    return null;   // only hidden-panel selects: the visible tab has no list, so there is no pick
  }
  function fillSWUStatsLibrary(res) {
    var sel = document.querySelector('#wr-deck-library .dl-select[data-source="swustats"]');
    if (!sel) return;
    var keep = sel.value, decks = res.decks || [];
    var opts = '<option value="">-- Select a SWUStats deck --</option>';
    decks.forEach(function (d) {
      opts += '<option value="' + esc(d.key) + '" data-id="' + esc(d.input) + '" data-queue-input="' + esc(d.input) +
              '" data-name="' + esc(d.name) + '">' + esc(d.name) + '</option>';
    });
    sel.innerHTML = opts;
    sel.disabled = !decks.length;
    if (keep) sel.value = keep;
    var msg = document.querySelector('#wr-deck-library .decksrc__msg');
    var state = window.SWUDeckSource.stateHtml(res);
    if (msg) { msg.innerHTML = state; msg.hidden = !state; }
  }
  if (window.SWUDeckSource && document.querySelector('#wr-deck-library [data-decksrc]')) {
    SWUDeckSource.load(false).then(fillSWUStatsLibrary);
    SWUDeckSource.onRefresh(fillSWUStatsLibrary);
  }

  function chosenDeck() {
    var sel = activeLibSelect();
    if (sel && sel.selectedIndex > 0) {
      var o = sel.options[sel.selectedIndex];
      var v = o.getAttribute('data-queue-input') || o.getAttribute('data-id') || '';
      if (v) return v;
    }
    var inp = el('wr-deck-input');
    return inp ? inp.value.trim() : '';
  }

  // ── "Save deck" checkbox ───────────────────────────────────────────────────────────────────────────
  // Only a PASTED deck is ever saved: a deck picked from the library is already saved, so the box hides then.
  // The save runs AFTER the join / deck change succeeded, and never gates it — a deck the server won't save
  // (a pasted list rather than a link) still plays, and the message says so.
  function saveBoxWanted() {
    var cb = el('wr-save-deck');
    var sel = activeLibSelect();
    return !!(cb && cb.checked && window.WR_SAVE_ENDPOINT && !(sel && sel.selectedIndex > 0));
  }
  function syncSaveBox() {
    var w = el('wr-save-wrap');
    if (!w) return;
    var sel = activeLibSelect();
    w.style.display = (sel && sel.selectedIndex > 0) ? 'none' : '';
  }
  // `okText` is the join's own success line; the save outcome is appended to it.
  // `msgId` / `cbId` default to the first deck's message line and checkbox; the second deck passes its own.
  function saveDeckAfter(deck, okText, msgId, cbId) {
    var m = el(msgId || 'wr-deck-msg');
    var x = new XMLHttpRequest();
    x.open('POST', appBase() + window.WR_SAVE_ENDPOINT, true);
    x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    var say = function (txt, bad) { if (!m) return; m.style.color = bad ? '#e6b450' : '#9ed9b4'; m.textContent = (okText ? okText + ' ' : '') + txt; };
    x.onload = function () {
      var r = {}; try { r = JSON.parse(x.responseText); } catch (e) {}
      if (r.success) {
        say('Saved to your decks.', false);
        var cb = el(cbId || 'wr-save-deck'); if (cb) cb.checked = false;   // one box, one save: a later paste is a new decision
      } else {
        say('Not saved: ' + (r.error === 'not_a_link' ? 'only deck links can be saved, not a pasted list.' : (r.error || 'unknown error')) , true);
      }
    };
    x.onerror = function () { say('Not saved: could not reach the server.', true); };
    x.send('action=save&deckInput=' + encodeURIComponent(deck));
  }

  function doJoin() {
    var deck = limitedRoom ? '' : chosenDeck();   // a Limited seat brings no deck: it builds one from its packs
    if (!deck && !limitedRoom) { el('wr-deck-msg').style.color = '#ff6b6b'; el('wr-deck-msg').textContent = 'Choose or paste a deck first.'; return; }
    // The deck bar's own button IS the join control — there is no separate #wr-join. Look it up
    // rather than assuming: this function also runs from the button's click handler.
    var btn = el('wr-deck-btn');
    if (btn) btn.disabled = true;
    // ⚠ PRESENT THE SEAT KEY WE ALREADY HOLD, if there is one. Without it the server cannot tell
    // that this browser is ALREADY sitting in the room and mints a second seat — which is exactly
    // what a guest hit when they signed in so they could chat and came back to the same invite URL
    // (reported 2026-09-26). Their seat carries userId NULL, so after signing in the account no
    // longer matches it and this key is the ONLY thing that can identify them. lobbyID is read from
    // the URL on boot, so it is known here on a return visit even before the first poll.
    var heldKey = lobbyID ? loadKey(lobbyID) : '';
    var wantSave = !limitedRoom && saveBoxWanted();
    post('APIs/Lobbies/JoinQueue.php',
      'rootName=' + encodeURIComponent(ROOT) + '&privateInviteCode=' + encodeURIComponent(inviteCode) +
      (heldKey ? '&authKey=' + encodeURIComponent(heldKey) : '') +
      '&deckLink=' + encodeURIComponent(deck) + '&preconstructedDeck=&game_type=',
      function (r) {
        if (!r.success) {
          if (btn) btn.disabled = false;
          el('wr-deck-msg').style.color = '#ff6b6b';
          el('wr-deck-msg').textContent = r.message || 'Unable to join.';
          if (limitedRoom) el('wr-hint').textContent = r.message || 'Unable to join.';   // the deck bar is hidden there
          return;
        }
        if (r.lobbyID) lobbyID = r.lobbyID;
        myPlayerID = r.playerID || 0;
        if (r.authKey) saveKey(lobbyID, r.authKey);
        rewriteUrl();
        if (pollTimer) { clearTimeout(pollTimer); pollTimer = null; }   // or every rejoin doubles the poll rate
        poll();
        if (wantSave) saveDeckAfter(deck, '');
      });
  }

  function doLeave() {
    var key = loadKey(lobbyID);
    if (pollTimer) { clearTimeout(pollTimer); pollTimer = null; }
    navigating = true;
    post('APIs/Lobbies/LeaveQueue.php',
      'rootName=' + encodeURIComponent(ROOT) + '&lobbyID=' + encodeURIComponent(lobbyID) +
      '&playerID=' + encodeURIComponent(myPlayerID) + '&authKey=' + encodeURIComponent(key),
      function () { clearKey(lobbyID); location.href = appBase() + 'SharedUI/MainMenu.php'; });
  }

  function doStart() {
    var sb = el('wr-start');
    if (sb) sb.disabled = true;
    post('APIs/Lobbies/StartRoom.php',
      'rootName=' + encodeURIComponent(ROOT) + '&lobbyID=' + encodeURIComponent(lobbyID) +
      '&playerID=' + encodeURIComponent(myPlayerID) + '&authKey=' + encodeURIComponent(loadKey(lobbyID)),
      function (r) {
        if (!r.success) {
          if (sb) sb.disabled = false;
          el('wr-hint').textContent = r.message || 'Could not start.';
        }
        // On success the poll sees gameName and navigates; nothing to do here.
      });
  }

  // Team Suns: pick a team. The server assigns the lowest free seat of that team's pair and
  // renumbers nothing — the next poll re-renders from the server, so there is no optimistic local
  // mutation to get out of step.
  function doSetTeam(team) {
    post('APIs/Lobbies/SetTeam.php',
      'lobbyID=' + encodeURIComponent(lobbyID) + '&playerID=' + encodeURIComponent(myPlayerID) +
      '&authKey=' + encodeURIComponent(loadKey(lobbyID)) + '&team=' + encodeURIComponent(team),
      function (r) { if (!r.success) el('wr-hint').textContent = r.message || 'Could not change team.'; });
  }

  // Ready is sent as an explicit value rather than a bare toggle, so a double-click cannot leave the
  // button and the seat disagreeing.
  // ── House Rules ─────────────────────────────────────────────────────────────────────────────────
  // Drawn from the poll's `houseRules` (Classes/HouseRules.php LobbyHouseRulesView); absent = no panel. The server
  // does the unreadying and the green lights, so the page only draws what it is told and posts clicks.
  var HR_OPEN_KEY = 'tcg:wrHouseRulesOpen';
  // hrEpoch counts house-rule writes that have COMPLETED; hrPending those still in flight. A poll records the epoch it
  // was sent at — if a write completed (or is still pending) since, its answer predates that write and is stale.
  var hrEpoch = 0, hrPending = 0, hrLatest = null, hrDeferred = false;
  function renderHouseRules(d) {
    var box = el('wr-hr');
    if (!box) return;
    var hr = d.houseRules;
    if (!hr || !hr.rows || !hr.rows.length) { box.style.display = 'none'; return; }
    box.style.display = '';
    // Never redraw under the host's cursor: a poll landing mid-edit would wipe the number being typed. Keep the
    // latest payload and draw it when the box loses focus — NOT by clearing lastSig, which rebuilt the whole room
    // (roster art and all) on every poll for as long as the cursor sat there.
    // A poll sent before your own click landed describes the room as it was: drawing it would flip your checkbox back.
    // Skip it, and clear lastSig so the next (fresh) poll redraws even if it happens to look identical.
    if (d._hrStale) { lastSig = ''; return; }
    hrLatest = d;
    var ae = document.activeElement;
    if (ae && box.contains(ae) && ae.classList && ae.classList.contains('wr-hr-value')) { hrDeferred = true; return; }
    hrDeferred = false;
    var lit = hr.rows.filter(function (r) { return r.active; }).length;
    el('wr-hr-count').textContent = lit ? (lit + ' active') : '';
    el('wr-hr-note').textContent = hr.private
      ? (hr.isHost ? 'You choose the house rules for this room.' : 'The host chooses the house rules for this room.')
      : ('A rule is on when ' + hr.needed + ' player' + (hr.needed === 1 ? '' : 's') + ' check it. ' +
         'Checking a rule sets you to not ready.' + (hr.isHost ? ' Changing a number sets everyone else to not ready.' : ''));
    var html = '';
    hr.rows.forEach(function (r) {
      var cls = 'wr-hr-row' + (r.active ? ' is-active' : '') + (r.locked ? ' is-locked' : '');
      var title = r.locked ? 'Cannot be combined with the active 4th-action rule' : '';
      html += '<div class="' + cls + '" data-rule="' + esc(r.id) + '"' + (title ? ' title="' + esc(title) + '"' : '') + '>' +
        '<label class="wr-hr-main' + (r.canVote ? '' : ' is-readonly') + '">' +
          '<input type="checkbox" class="wr-hr-check"' + ((hr.private ? r.active : r.mine) ? ' checked' : '') +
            (r.canVote ? '' : ' disabled') + ' aria-label="' + esc(r.label) + '">' +
          '<span class="wr-hr-text"><span class="wr-hr-label">' + esc(r.label) + '</span>' +
          '<span class="wr-hr-desc">' + esc(r.desc) + '</span></span>' +
        '</label>';
      if (r.value) {
        html += '<input type="number" class="wr-hr-value" inputmode="numeric" min="' + r.value.min + '" max="' + r.value.max +
          '" step="' + r.value.step + '" value="' + r.value.cur + '"' + (r.canEditValue ? '' : ' disabled') +
          ' aria-label="' + esc(r.label) + ' value"' + (r.canEditValue ? '' : ' title="Only the host can change this"') + '>';
      }
      if (!hr.private) html += '<span class="wr-hr-tally" title="Votes / needed">' + r.votes + '/' + hr.needed + '</span>';
      html += '<span class="wr-hr-dot" role="img" aria-label="' + (r.active ? 'Active' : 'Off') + '"></span></div>';
    });
    var rows = el('wr-hr-rows');
    rows.innerHTML = html;
    Array.prototype.forEach.call(rows.querySelectorAll('.wr-hr-row'), function (rowEl) {
      var id = rowEl.getAttribute('data-rule');
      var cb = rowEl.querySelector('.wr-hr-check');
      if (cb) cb.onchange = function () { doHouseRuleVote(id, cb.checked); };
      var num = rowEl.querySelector('.wr-hr-value');
      if (num) {
        num.onchange = function () {
          // A cleared (or non-numeric) box is not a value: put the current one back instead of sending 0, which
          // snapped to the minimum and unreadied everyone.
          if (isNaN(parseInt(num.value, 10))) { num.value = hrCurrentValue(id, num); return; }
          doHouseRuleValue(id, num.value);
        };
        num.onblur = function () {
          // WebKit fires no `change` for a number box that was cleared, so put the value back here as well.
          if (isNaN(parseInt(num.value, 10))) num.value = hrCurrentValue(id, num);
          setTimeout(function () { if (hrDeferred && hrLatest) renderHouseRules(hrLatest); }, 0);
        };
      }
    });
  }
  // The rule's value as the server last said it — hrLatest is kept current even while a redraw is deferred under the
  // cursor, so it is newer than the box's own default (the value it was last DRAWN with).
  function hrCurrentValue(id, num) {
    var rows = (hrLatest && hrLatest.houseRules && hrLatest.houseRules.rows) || [];
    for (var i = 0; i < rows.length; i++) if (rows[i].id === id && rows[i].value) return String(rows[i].value.cur);
    return num.defaultValue;
  }
  function hrWriteDone() { hrPending = Math.max(0, hrPending - 1); hrEpoch++; }
  function doHouseRuleVote(id, on) {
    hrPending++;
    post('APIs/Lobbies/UpdateHouseRules.php',
      'lobbyID=' + encodeURIComponent(lobbyID) + '&authKey=' + encodeURIComponent(loadKey(lobbyID)) +
      '&op=vote&rule=' + encodeURIComponent(id) + '&on=' + (on ? '1' : '0'),
      function (r) {
        hrWriteDone();
        if (!r.success) el('wr-hint').textContent = r.message || 'Could not record your vote.';
        lastSig = '';   // redraw from the server's answer, not the optimistic click
      });
  }
  function doHouseRuleValue(id, value) {
    var n = el('wr-hr-rows').querySelector('[data-rule="' + id + '"] .wr-hr-value');
    if (n) n.blur();
    hrPending++;
    post('APIs/Lobbies/UpdateHouseRules.php',
      'lobbyID=' + encodeURIComponent(lobbyID) + '&authKey=' + encodeURIComponent(loadKey(lobbyID)) +
      '&op=value&rule=' + encodeURIComponent(id) + '&value=' + encodeURIComponent(String(parseInt(value, 10) || 0)),
      function (r) {
        hrWriteDone();
        if (!r.success) el('wr-hint').textContent = r.message || 'Could not change the value.';
        lastSig = '';
      });
  }

  function doSetReady(want) {
    var b = el('wr-ready'); if (b) b.disabled = true;
    post('APIs/Lobbies/SetReady.php',
      'lobbyID=' + encodeURIComponent(lobbyID) + '&authKey=' + encodeURIComponent(loadKey(lobbyID)) +
      '&ready=' + (want ? '1' : '0'),
      function (r) {
        if (!r.success) { el('wr-hint').textContent = r.message || 'Could not change ready state.'; if (b) b.disabled = false; }
        lastSig = '';   // force the next poll to redraw the pill and the button
      });
  }

  // Cast (or re-affirm) a Yes vote to remove the host. Unlike doSetReady this has no local toggle —
  // a Yes cannot be retracted (same rule as the in-game kick vote) — so the button just disables
  // itself optimistically and waits for the next poll's r.hostVote to confirm the real tally.
  function doVoteKickHost() {
    var b = el('wr-hostkick'); if (b) b.disabled = true;
    post('APIs/Lobbies/VoteKickHost.php',
      'lobbyID=' + encodeURIComponent(lobbyID) + '&authKey=' + encodeURIComponent(loadKey(lobbyID)),
      function (r) {
        if (!r.success) { el('wr-hint').textContent = r.message || 'Could not record your vote.'; if (b) b.disabled = false; }
        lastSig = '';   // force the next poll to redraw the tally (or the roster, if it carried)
      });
  }

  // Remove a seat. Host-only and always deliberate: nothing removes a player automatically any more,
  // because the automatic version removed people who were still sitting in the room.
  function kickWaitSecs(pid) {
    var d = kickDeadline[pid];
    return d ? Math.max(0, Math.ceil((d - Date.now()) / 1000)) : 0;
  }
  function kickLabel(wait) { return wait > 0 ? 'Remove (' + wait + 's)' : 'Remove'; }
  function noteKickDeadlines(roster) {
    kickDeadline = {};
    (roster || []).forEach(function (e) {
      var k = Number(e && e.kickableIn) || 0;
      if (k > 0) kickDeadline[e.playerID] = Date.now() + k * 1000;
    });
  }
  function rosterForSig(roster) {
    return (roster || []).map(function (e) {
      var c = {}; for (var k in e) if (k !== 'kickableIn') c[k] = e[k]; return c;
    });
  }
  // In place, once a second: count down, and enable the button the moment the seat's first minute is up.
  function tickKicks() {
    Array.prototype.forEach.call(document.querySelectorAll('.wr-kick'), function (b) {
      if (b.getAttribute('data-busy')) return;   // a removal request is in flight
      var wait = kickWaitSecs(b.getAttribute('data-kick'));
      var label = kickLabel(wait);
      if (b.textContent !== label) b.textContent = label;
      if (b.disabled !== (wait > 0)) b.disabled = wait > 0;
      if (wait > 0) b.title = 'A player can be removed one minute after they join'; else b.removeAttribute('title');
    });
  }
  setInterval(tickKicks, 1000);

  function bindKicks(host) {
    Array.prototype.forEach.call(host.querySelectorAll('.wr-kick'), function (b) {
      b.onclick = function () {
        if (kickWaitSecs(b.getAttribute('data-kick')) > 0) return;
        b.disabled = true; b.setAttribute('data-busy', '1');
        post('APIs/Lobbies/KickSeat.php',
          'lobbyID=' + encodeURIComponent(lobbyID) + '&authKey=' + encodeURIComponent(loadKey(lobbyID)) +
          '&targetPlayerID=' + encodeURIComponent(b.getAttribute('data-kick')),
          function (r) {
            b.removeAttribute('data-busy');
            if (!r.success) { el('wr-hint').textContent = r.message || 'Could not remove that player.'; b.disabled = false; tickKicks(); }
            lastSig = '';   // the roster just changed; force a redraw
          });
      };
    });
  }

  // The second deck of a two-deck room: the same endpoint, slot 2.
  function doChangeDeck2() {
    var inp = el('wr-deck2-input');
    var deck = inp ? inp.value.trim() : '';
    if (!deck) return;
    var cb2 = el('wr-save-deck2');
    var wantSave = !!(cb2 && cb2.checked && window.WR_SAVE_ENDPOINT);
    post('APIs/Lobbies/UpdateLobbyDeck.php',
      'lobbyID=' + encodeURIComponent(lobbyID) + '&playerID=' + encodeURIComponent(myPlayerID) +
      '&authKey=' + encodeURIComponent(loadKey(lobbyID)) + '&deckLink=' + encodeURIComponent(deck) + '&deckSlot=2',
      function (r) {
        var m = el('wr-deck2-msg');
        m.style.color = r.deckOk ? '#9ed9b4' : '#ff6b6b';
        m.textContent = r.deckOk ? 'Second deck accepted.' : (r.message || 'Second deck rejected.');
        lastSig = '';
        if (r.deckOk && wantSave) saveDeckAfter(deck, 'Second deck accepted.', 'wr-deck2-msg', 'wr-save-deck2');
      });
  }

  function doChangeDeck() {
    var deck = chosenDeck();
    if (!deck) return;
    var wantSave = saveBoxWanted();
    post('APIs/Lobbies/UpdateLobbyDeck.php',
      'lobbyID=' + encodeURIComponent(lobbyID) + '&playerID=' + encodeURIComponent(myPlayerID) +
      '&authKey=' + encodeURIComponent(loadKey(lobbyID)) + '&deckLink=' + encodeURIComponent(deck),
      function (r) {
        var m = el('wr-deck-msg');
        m.style.color = r.deckOk ? '#9ed9b4' : '#ff6b6b';
        m.textContent = r.deckOk ? 'Deck accepted — you are ready.' : (r.message || 'Deck rejected.');
        lastSig = '';   // the roster's identity strip and ready pill both just changed
        if (r.deckOk && wantSave) saveDeckAfter(deck, 'Deck accepted — you are ready.');
      });
  }

  // ── Polling ────────────────────────────────────────────────────────────────────────────────────
  function rewriteUrl() {
    if (!lobbyID) return;
    try { history.replaceState(null, '', location.pathname + '?lobby=' + encodeURIComponent(lobbyID)); } catch (e) {}
  }

  function poll() {
    if (navigating) return;
    var key = loadKey(lobbyID);
    var params = 'rootName=' + encodeURIComponent(ROOT) +
                 '&lobbyID=' + encodeURIComponent(lobbyID) +
                 '&inviteCode=' + encodeURIComponent(inviteCode) +
                 '&playerID=' + encodeURIComponent(myPlayerID) +
                 '&authKey=' + encodeURIComponent(key);
    var sentEpoch = hrEpoch;
    post('APIs/Lobbies/PollLobbyUpdates.php', params, function (r) {
      if (navigating) return;
      // Stale for the House Rules panel if a rules write finished (or is still in flight) since this poll was sent.
      if (r && r.houseRules) r._hrStale = (sentEpoch !== hrEpoch) || hrPending > 0;
      if (r.gone) { renderGone(r.message, r); return; }

      if (r.lobbyID && r.lobbyID !== lobbyID) { lobbyID = r.lobbyID; rewriteUrl(); }
      // ADOPT the room's invite code from the payload. It is only ever read from ?invite= at boot,
      // but rewriteUrl() replaces that with ?lobby=<id> the moment you join — so every seat's page
      // ends up with an EMPTY inviteCode, and doJoin then posts an empty privateInviteCode, which
      // sends the request down JoinQueue's PUBLIC matchmaking path instead of back into this room.
      // Anyone who lost their seat and pressed "Join with this deck" was silently dumped into the
      // quick-match queue. The code is public information the page already renders in the invite box.
      if (r.inviteCode) inviteCode = r.inviteCode;

      // SWUSim High Ground: the room never "starts" — a member keeps the room cookie fresh (board chat), and the two on the
      // hill are sent to their own board once per game.
      if (r.highGround) {
        hgMemberCookie();
        try { localStorage.setItem('tcg:hg:lastRoom', lobbyID); } catch (e) {}   // where a board / end screen goes back to
        var hgMe = r.highGround.me, hgLive = r.highGround.live;
        if (hgMe && hgMe.onLiveMatch && hgLive && hgLive.state === 'in_progress' && hgSendToGame(r.highGround)) return;
      }
      // SWUSim Limited: the event's match started — each seat goes to its own board once per game.
      if (r.limited && r.limited.live && ltSendToGame(r.limited.live)) return;

      if (r.started && r.gameName) {
        // No match-found countdown: that popup celebrates an UNEXPECTED queue pairing. Here the host
        // pressed Start and everyone watched it happen.
        navigating = true;
        setState('started');
        // ⚠ A VIEWER WITH NO SEAT IS A SPECTATOR, NOT PLAYER 0. `r.playerID` is sent only for a seat the
        // server recognised, so anyone watching a room they had not joined fell back to myPlayerID —
        // which is 0 until you join — and was redirected to NextTurn.php?playerID=0. That is not a seat
        // and not 'S': NormalizeViewerIdentity returns an empty viewerID for it, so the board came up
        // broken instead of showing them the game they had been waiting for. The server now says which
        // of the two this is (`spectator`), because only it knows whether the authKey holds a seat.
        var spectating = !!r.spectator;
        el('wr-state').textContent = spectating
          ? (r.message || 'The game started without you — you are watching as a spectator.')
          : 'Starting…';
        el('wr-head-actions').innerHTML = '';
        el('wr-actions-left').innerHTML = '';
        el('wr-actions-right').innerHTML = '';
        el('wr-status').style.display = 'none';
        var seat = spectating ? 'S' : (r.playerID || myPlayerID);
        var k = loadKey(lobbyID);
        // Never for a spectator: lastAuthKey names a SEAT for a later rejoin, and they hold none.
        if (!spectating && k && ['1','2','3','4'].indexOf(String(seat)) >= 0) {
          // A parent-domain lastAuthKey or an old PHP session must not replace this room's key.
          // Keep the secret out of the URL and scope the handoff to this app and install path.
          document.cookie = 'tcgengine_' + ROOT.replace(/[^A-Za-z0-9_]/g, '') + '_lastAuthKey=' + encodeURIComponent(k) + '; max-age=' + (30*24*60*60) + '; path=' + appBase() + '; SameSite=Lax';
          try { document.cookie = 'lastAuthKey=' + encodeURIComponent(k) + '; max-age=' + (30*24*60*60) + '; path=/; SameSite=Lax'; } catch (e) {}
        }
        location.href = appBase() + 'NextTurn.php?gameName=' + encodeURIComponent(r.gameName) +
                        '&playerID=' + encodeURIComponent(seat) + '&folderPath=' + encodeURIComponent(ROOT);
        return;
      }

      if (r.success && r.isRoom) {
        // ⚠ ADOPT the seat the server reports. StartRoom renumbers seats (team rooms sort by picked
        // seat), so a captured playerID goes stale and the game rejects the browser as
        // "not authenticated as player N" — which is exactly what broke every non-host seat once.
        if (r.playerID) myPlayerID = r.playerID;
        // The server recognised this seat, so the key is live — restamp it. Without this the key
        // ages out on a fixed clock from the moment of joining, which is the whole bug: the page
        // then polls with no authKey and the server cannot tell it is still there.
        var live = loadKey(lobbyID);
        if (live) saveKey(lobbyID, live);
        // Being told you no longer hold a seat is information the page owes you. Silently swapping
        // the button back to "Join with this deck" is how the original reports read: people could
        // see they had dropped out but not why, so they rejoined and the cycle continued.
        el('wr-removed').style.display = r.removed ? '' : 'none';
        // Only the fields the roster renders go into the signature; myPlayerID is in it because
        // the own-seat ring and the Join/Start controls depend on which seat we are.
        // ⚠ r.hostVote MUST be here. It has no roster/blockers footprint of its own — the window
        // opening (or a fellow seat's Yes landing) changes nothing else in this array — so without
        // it the Kick Host button would only ever appear on a render some OTHER field's change
        // happened to trigger, rather than live as the timer elapses or votes come in.
        noteKickDeadlines(r.roster);
        var bw = Number(r.botAddableIn) || 0;
        botAddDeadline = bw > 0 ? Date.now() + bw * 1000 : 0;
        var sig = JSON.stringify([rosterForSig(r.roster), r.seatModel, r.botProfiles, r.houseRules, r.state, r.blockers, r.numPlayers, r.inviteCode, r.highGround, myPlayerID, !!r.removed, r.hostVote,
                                   r.limited ? Object.assign({}, r.limited, { buildEndsIn: null }) : null]);   // the panel ticks its own clock
        if (sig !== lastSig) { lastSig = sig; render(r); }
      }
      pollTimer = setTimeout(poll, POLL_MS);
    });
  }

  function boot() {
    lobbyID = qs('lobby');
    inviteCode = qs('invite');
    if (!lobbyID && !inviteCode) { renderGone('No lobby specified.'); return; }
    myPlayerID = 0;
    var hrBox = el('wr-hr');
    if (hrBox) {
      try { hrBox.open = localStorage.getItem(HR_OPEN_KEY) === '1'; } catch (e) {}
      hrBox.addEventListener('toggle', function () { try { localStorage.setItem(HR_OPEN_KEY, hrBox.open ? '1' : '0'); } catch (e) {} });
    }
    var btn = el('wr-deck-btn');
    if (btn) btn.onclick = function () { if (el('wr-root').getAttribute('data-state') === 'seated') doChangeDeck(); else doJoin(); };
    var libBox = el('wr-deck-library');
    if (libBox) { libBox.addEventListener('change', syncSaveBox); libBox.addEventListener('click', function () { setTimeout(syncSaveBox, 0); }); }
    syncSaveBox();
    var btn2 = el('wr-deck2-btn');
    if (btn2) btn2.onclick = doChangeDeck2;
    if (lobbyID) rewriteUrl();
    // A hidden tab's timers are throttled to about once a minute (and a locked phone's stop dead),
    // so the first thing to do on returning is re-register rather than wait out the throttled timer.
    document.addEventListener('visibilitychange', function () {
      if (document.hidden || navigating) return;
      if (pollTimer) { clearTimeout(pollTimer); pollTimer = null; }
      poll();
    });
    poll();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
JS;
    return "<script>\n" . $boot . "\n" . $body . "\n</script>\n";
}
