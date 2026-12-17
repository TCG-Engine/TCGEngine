#!/usr/bin/env python3
"""
build.py — THE TABLE, live mocks: Desktop and Mobile × 2P Premier, 3P and 4P multiplayer.

⚠ MOCKUP GENERATOR, NOT SHIPPED UI.

The six mocks the owner asked for (v12, 2026-12-14), one page, one switcher:

    Desktop 2P  — Premier, 1v1. No Plan / Blast (those counters only exist with 3+ seats).
    Desktop 3P  — Twin Suns 3P: the two opponents across the top, your board across the bottom.
    Desktop 4P  — Twin Suns 4P: the 2 × 2 table, clockwise from you (you bottom-left).
    Mobile 2P / 3P / 4P — the same, on a 390 × 844 phone.

Seating and arena orientation follow the owner-approved multiplayer-table spec
(docs/superpowers/specs/2026-11-21-swusim-multiplayer-table-design.md): bases on the inside corners,
GROUND arenas inside, SPACE outside; in 3P your board keeps space left / ground right. Twin Suns boards
carry TWO leaders. Every 3P / 4P mock has a live "Home tiles" toggle — the player option the spec calls
"Home Panels Layout" — and phones start on Home tiles, as today (owner, 2026-11-22).

The 2P state is the fixture behind the reference screenshot (SWUSim/Tests/Visual/MobileLayout_FullBoard.md).
The two extra seats, the second leaders, Credits and resource cards are DEMONSTRATION VALUES.

    python3 build.py     # writes ./index.html
    http://localhost:3400/TCGEngine/DevTools/ui-harness/mockups/gameboard-depth/
"""

import html
import json
import pathlib

IMG = "/TCGEngine/AppCore/SWU/Images/WebpImages"       # whole cards, 450×628 / 628×450
SQ = "/TCGEngine/AppCore/SWU/Images/concat"            # the SQUARE 450×450 renderings
BACKS = "/TCGEngine/Assets/CardBacks/SWUSim"           # every one of them square
BOARDS = "/TCGEngine/Assets/Boards/SWUSim"             # the `background` cosmetic (the viewer's own)
MATS = "/TCGEngine/Assets/Playmats/SWUSim"             # the `playmat` cosmetic, PER SEAT

ME, THEM, P3, P4 = "me", "them", "p3", "p4"

# ── THE SEATS ──────────────────────────────────────────────────────────────────────────────────────
# `leaders` holds two: a 2P mock shows the first, a Twin Suns mock shows both. `cls` is the seat's
# colour in the log, the toast and the flyout.
SEATS = {
    ME: dict(
        name="ninintcg", kind="You", cls="s1", cardback="force-fam", mat="darth-plagueis",
        leaders=[("JTL_006", "Darth Vader"), ("SHD_005", "Hondo Ohnaka")],
        base=("SEC_025", "Amnesty Housing"), base_hp=30, base_dmg=16, base_aspect="Cunning",
        res_avail=3, res_total=5, credits=3,
        deck=38, discard_list=["JTL_125", "JTL_125"], purged=["SOR_150"],   # purged: DEMONSTRATION VALUE
        resources=["JTL_130", "JTL_120", "JTL_190", "JTL_220", "ASH_095"],
        initiative=True,
    ),
    THEM: dict(
        name="Arenabot Alpha", kind="Opponent", cls="s2", cardback="default", mat="overwhelming-barrage",
        leaders=[("JTL_012", "Luke Skywalker"), ("SOR_009", "Leia Organa")],
        base=("JTL_024", "Data Vault"), base_hp=33, base_dmg=23, base_aspect="Command",
        res_avail=5, res_total=5, credits=1,
        deck=42, discard_list=["JTL_175", "JTL_125", "JTL_125"], purged=[], resources=None,
        initiative=False,
    ),
    P3: dict(
        name="Arenabot Beta", kind="Opponent", cls="s3", cardback="golden-squadron", mat="jtl-key-art",
        leaders=[("TWI_004", "Yoda"), ("LOF_004", "Kanan Jarrus")],
        base=("SOR_020", "Capital City"), base_hp=30, base_dmg=9, base_aspect="Vigilance",
        res_avail=4, res_total=6, credits=0,
        deck=40, discard_list=["SHD_181"], purged=[], resources=None,
        initiative=False,
    ),
    P4: dict(
        name="Arenabot Gamma", kind="Opponent", cls="s4", cardback="mythic-force", mat="twi-key-art",
        leaders=[("TWI_009", "Maul"), ("LOF_010", "Third Sister")],
        base=("SOR_028", "Jedha City"), base_hp=25, base_dmg=4, base_aspect="Cunning",
        res_avail=2, res_total=5, credits=2,
        deck=44, discard_list=["SOR_092", "JTL_175"], purged=[], resources=None,
        initiative=False,
    ),
}


def unit(cid, name, pow_, hp, dmg=0, subs=(), shield=False, exhausted=False):
    """`subs` are attachment CARDS, banded below the unit as the live board stacks them. Shield is a
    marker on the art, because it is a state rather than a card."""
    return dict(id=cid, name=name, pow=pow_, hp=hp, dmg=dmg, subs=list(subs), shield=shield, exhausted=exhausted)


XP = "SOR_T01"   # Experience — a token upgrade, so it bands below like any other attachment
HAND = ["LOF_091", "JTL_096", "JTL_102", "JTL_125", "JTL_175", "ASH_095", "SOR_237", "LOF_102"]

BOARD = {
    THEM: dict(space=[unit("ASH_159", "Alphabet Squadron U-Wing", 5, 6), unit("ASH_109", "T-6 Shuttle 1974", 2, 6, dmg=2)],
               ground=[unit("LAW_145", "R2-D2", 3, 5, dmg=1, subs=[XP]),
                       unit("ASH_155", "Grogu", 5, 7, dmg=5, subs=["LOF_102"], shield=True)],
               hand=5),
    ME: dict(space=[unit("ASH_095", "Remnant Interceptor", 4, 4, subs=[XP]), unit("JTL_T01", "TIE Fighter", 1, 1, shield=True),
                    unit("JTL_T01", "TIE Fighter", 1, 1), unit("ASH_241", "Marrok's Fiend Fighter", 7, 8, dmg=2, subs=["JTL_189"])],
             ground=[unit("TWI_T01", "Battle Droid", 1, 1, exhausted=(i in (2, 3))) for i in range(7)],
             hand=HAND),
    P3: dict(space=[unit("SHD_060", "HWK-290 Freighter", 2, 5), unit("JTL_050", "Phantom II", 3, 3, dmg=1)],
             ground=[unit("SOR_046", "Consular Security Force", 3, 7, dmg=2), unit("TWI_105", "Steadfast Senator", 0, 4, exhausted=True)],
             hand=4),
    P4: dict(space=[unit("TWI_160", "Vanguard Droid Bomber", 2, 2), unit("LOF_131", "Strikeship", 0, 3)],
             ground=[unit("SOR_128", "Death Star Stormtrooper", 3, 1), unit("SOR_128", "Death Star Stormtrooper", 3, 1, exhausted=True)],
             hand=6),
}

ROUND, PHASE = 1, "Action"

# ── THE MOCKS ──────────────────────────────────────────────────────────────────────────────────────
# Opponents in seating order. Twin Suns sits clockwise from you: 3P [P2][P3] / [you];
# 4P [P2][P3] / [you][P4].
MOCKS = [
    dict(key="desk-2p", device="desk", mode="2p", label="Desktop · 2P Premier", fmt="Premier", opps=[THEM]),
    dict(key="desk-3p", device="desk", mode="3p", label="Desktop · 3P", fmt="Twin Suns · 3 players", opps=[THEM, P3]),
    dict(key="desk-4p", device="desk", mode="4p", label="Desktop · 4P", fmt="Twin Suns · 4 players", opps=[THEM, P3, P4]),
    dict(key="mob-2p", device="phone", mode="2p", label="Mobile · 2P Premier", fmt="Premier", opps=[THEM]),
    dict(key="mob-3p", device="phone", mode="3p", label="Mobile · 3P", fmt="Twin Suns · 3 players", opps=[THEM, P3]),
    dict(key="mob-4p", device="phone", mode="4p", label="Mobile · 4P", fmt="Twin Suns · 4 players", opps=[THEM, P3, P4]),
    # 2v2 (Team Suns / 4P Always Two): you + your teammate (P4) at the bottom, the other pair across the top.
    dict(key="desk-2v2", device="desk", mode="4p", team=True, label="Desktop · 2v2", fmt="Team Suns · 2 v 2", opps=[THEM, P3, P4]),
    dict(key="mob-2v2", device="phone", mode="4p", team=True, label="Mobile · 2v2", fmt="Team Suns · 2 v 2", opps=[THEM, P3, P4]),
]
TEAMMATE = P4   # in a 2v2 mock

SVG_SHIELD = ('<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" '
              'stroke-linejoin="round"><path d="M8 1.6 13.4 3.6v4.2c0 3.1-2.2 5.4-5.4 6.6'
              '-3.2-1.2-5.4-3.5-5.4-6.6V3.6Z"/></svg>')
SVG_GEAR = ('<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true">'
            '<circle cx="10" cy="10" r="6.3" stroke-width="3" stroke-dasharray="2.45 2.5"/>'
            '<circle cx="10" cy="10" r="4.7" stroke-width="1.6"/>'
            '<circle cx="10" cy="10" r="1.7" stroke-width="1.5"/></svg>')
SVG_CHAT = ('<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" '
            'stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">'
            '<path d="M5 3h12v9l-2 2H9.5L5.5 17v-3H3V5Z"/><path d="M6.5 7.2h7M6.5 10h4.5"/></svg>')
SVG_DOCK = ('<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" '
            'stroke-linejoin="round" aria-hidden="true"><path d="M3 4h14v12H3Z"/><path d="M12.5 4v12"/></svg>')
SVG_CLOSE = ('<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" '
             'stroke-linecap="round" aria-hidden="true"><path d="M5.5 5.5l9 9M14.5 5.5l-9 9"/></svg>')
SVG_ZOOM = ('<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" '
            'aria-hidden="true"><circle cx="8.5" cy="8.5" r="5"/><path d="m12.5 12.5 4 4M6.5 8.5h4M8.5 6.5v4"/></svg>')
SVG_BACK = ('<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" '
            'stroke-linejoin="round" aria-hidden="true"><path d="M8 5 3 10l5 5M3.5 10H17"/></svg>')
SVG_CARET = '<svg viewBox="0 0 10 10" aria-hidden="true"><path d="M2 3.5h6L5 7Z" fill="currentColor"/></svg>'


def e(s):
    return html.escape(str(s), quote=True)


def art(cid, alt=""):
    """The whole card. Leaders and bases only — they are landscape and are shown entire."""
    return f'<img src="{IMG}/{cid}.webp" alt="{e(alt)}" loading="lazy" decoding="async">'


def sq(cid, alt=""):
    """The SQUARE rendering from concat/: the card with its rules box removed, 450 × 450, its printed
    power and HP gems at fixed bottom corners, so the live counters sit exactly ON them."""
    return f'<img src="{SQ}/{cid}.webp" alt="{e(alt)}" loading="lazy" decoding="async">'


def back(seat, alt="Card back"):
    """A seat's card back is a cosmetic it chose, so its deck and its hand both wear it."""
    return f'<img src="{BACKS}/{SEATS[seat]["cardback"]}.webp" alt="{e(alt)}" loading="lazy" decoding="async">'


def mat(seat):
    return f'<span class="mat" style="--mat:url(&quot;{MATS}/{SEATS[seat]["mat"]}.webp&quot;)"></span>'


def nlead(mode):
    return 1 if mode == "2p" else 2


# ── UNITS ──────────────────────────────────────────────────────────────────────────────────────────

def render_unit(u, cw):
    """Square concat art, attachments banded below, and the board's three shipped counters. Power and
    HP are single resolved totals (ObjectPowerBadgeValue / ObjectHPBadgeValue): never base plus +N."""
    cls = "u is-exhausted" if u["exhausted"] else "u"
    n = len(u["subs"])
    subs = ""
    if n:
        subs = ('<span class="u__subs">'
                + "".join(f'<span class="sub" style="--b:{(n - 1 - i) * 17}px">{sq(c, "Attachment")}</span>'
                          for i, c in enumerate(u["subs"])) + "</span>")
    marks = (f'<span class="umarks"><span class="umark umark--shield" title="Shield">{SVG_SHIELD}</span></span>'
             if u["shield"] else "")
    dmg = f'<span class="dmg">{u["dmg"]}</span>' if u["dmg"] else ""
    return (f'<span class="{cls}" style="--cw:{cw}px;--subs:{n}" data-card="{u["id"]}" title="{e(u["name"])}">'
            f'<span class="cardw">{sq(u["id"], u["name"])}{marks}{dmg}'
            f'<span class="ct ct--pw">{u["pow"]}</span><span class="ct ct--hp">{u["hp"]}</span></span>{subs}</span>')


def field(seat, arena, cw):
    units = BOARD[seat][arena]
    return (f'<div class="field field--{arena}" data-arena="{arena.title()}">'
            + "".join(render_unit(u, cw) for u in units) + "</div>")


# ── SEAT PIECES ────────────────────────────────────────────────────────────────────────────────────

def initiative(seat):
    return ('<span class="init">Initiative</span>' if SEATS[seat]["initiative"]
            else '<span class="init init--ghost">No initiative</span>')


def who(seat):
    return f'<span class="band__who"><span class="who__n">{e(SEATS[seat]["name"])}</span>{initiative(seat)}</span>'


def pips(seat):
    """Resources in steel, Credits in gold. Clicking opens the resource popup."""
    s = SEATS[seat]
    res = "".join(f'<i class="{"on" if i < s["res_avail"] else ""}"></i>' for i in range(s["res_total"]))
    cred = '<i class="on"></i>' * s["credits"]
    tip = "View your resources" if seat == ME else f"{s['name']}'s resources (face down)"
    return (f'<span class="meters" data-pop="resources" data-seat="{seat}" role="button" tabindex="0" title="{e(tip)}">'
            f'<span class="pips"><span class="pips__row">{res}</span>'
            f'<span class="pips__n"><b>{s["res_avail"]}</b>/{s["res_total"]} Resources</span></span>'
            f'<span class="pips pips--credit"><span class="pips__row">{cred}</span>'
            f'<span class="pips__n"><b>{s["credits"]}</b> {"Credit" if s["credits"] == 1 else "Credits"}</span></span></span>')


def pile(label, inner, count, kind, seat):
    """The pile IS its card: no label; the count badge sits ON the card, centred, 6px off its bottom.
    An EMPTY pile keeps its slot (an outline and a 0), so the three piles never shift."""
    empty = " pile__img--empty" if not inner else ""
    return (f'<span class="pile pile--{kind}" data-pop="{kind}" data-seat="{seat}" role="button" tabindex="0" '
            f'title="{e(label)}" aria-label="{e(label)}, {count} cards">'
            f'<span class="pile__img{empty}">{inner}<span class="pile__n">{count}</span></span></span>')


def piles(seat):
    """Purge · Discard · Deck, left to right (owner, v13)."""
    s = SEATS[seat]
    pur = s["purged"]
    return (f'<span class="piles">'
            f'{pile("Purged", sq(pur[0], "Top of purged") if pur else "", len(pur), "purge", seat)}'
            f'{pile("Discard", sq(s["discard_list"][0], "Top of discard"), len(s["discard_list"]), "discard", seat)}'
            f'{pile("Deck", back(seat, "Deck"), s["deck"], "deck", seat)}</span>')


def solved(n, hw, room):
    return 12 if n < 2 else max(12, -(-(n * hw - room) // (n - 1)))


def their_hand(seat, hw=104, room=520):
    """Face-down, the seat's own card back, with the count beside it. mock.js re-solves the overlap."""
    n = BOARD[seat]["hand"]
    cards = "".join(f'<span class="h">{back(seat, "Face-down card")}</span>' for _ in range(n))
    return (f'<span class="rhand" style="--hw:{hw}px;--ov:{solved(n, hw, room)}px" data-pop="theirhand" '
            f'data-seat="{seat}" role="button" tabindex="0" title="{e(SEATS[seat]["name"])}\'s hand (hidden)">{cards}'
            f'<span class="rhand__n">Hand <b>{n}</b></span></span>')


def their_hand_one(seat, hw=44):
    """4P / phone-4P (owner 2026-12-17): ONE card back, the count as a badge ON it (like the piles)."""
    n = BOARD[seat]["hand"]
    return (f'<span class="rhand rhand--one" style="--hw:{hw}px;--ov:0px" data-pop="theirhand" data-seat="{seat}" '
            f'role="button" tabindex="0" title="{e(SEATS[seat]["name"])}\'s hand (hidden), {n} cards">'
            f'<span class="h">{back(seat, "Face-down card")}<span class="pile__n">{n}</span></span></span>')


def hand(hw=132, room=800):
    """Your hand. Overlap is SOLVED from the track (mock.js), never less than 12px; cards overlap
    rightward so every card's cost pip and title start stay visible."""
    n = len(HAND)
    return (f'<div class="hand" style="--hw:{hw}px;--ov:{solved(n, hw, room)}px">'
            + "".join(f'<span class="h is-playable" data-card="{c}">{sq(c, "Hand card")}</span>' for c in HAND)
            + "</div>")


def actions(mode, cls="band__more"):
    """Initiative + Pass; Plan + Blast only with 3+ seats (the counters do not exist in 1v1) and, there,
    only while available (contextual, slot reserved)."""
    plan = mode != "2p"
    out = ('<button class="swu2-btn ch" type="button" data-act="takeinit" title="Take the initiative (I)">Initiative</button>'
           '<button class="swu2-btn swu2-btn--primary ch" type="button" data-act="pass" title="Pass (Space)">Pass</button>')
    if plan:
        # CONTEXTUAL (owner 2026-12-17): only when the action exists. The slot is RESERVED
        # (visibility, not display) so the band never shifts; the demo's "Plan / Blast" switch lights them.
        out += ('<button class="swu2-btn swu2-btn--chip ch plan-btn" type="button" title="Plan counter: draw 1, then put 1 on the bottom">Plan</button>'
                '<button class="swu2-btn swu2-btn--chip ch plan-btn" type="button" title="Blast counter: 1 damage to each enemy base">Blast</button>')
    return f'<span class="{cls}{" has-plan" if plan else ""}" aria-label="Actions">{out}</span>'


def band_me(mode, hw=132):
    """YOUR seat band (owner, v13):
        [ You  Resources  Credits                                              ]
        [ Name  Initiative     │ ──── hand ──── │ Initiative   Pass ]
        [ Purge  Discard  Deck │ ──── hand ──── │ Plan        Blast ]   (Plan / Blast: 3+ seats)"""
    return (f'<div class="band band--me"><span class="band__line"><span class="band__ind who__k">You</span>{pips(ME)}</span>'
            f'{who(ME)}{piles(ME)}{hand(hw)}{actions(mode)}</div>')


def band_opp(seat, hw=104):
    """An opponent's band, YOURS MIRRORED top to bottom: piles and hand against their edge, then name
    and initiative, then "Opponent", Resources and Credits on the line facing the table. Their actions
    column is empty (the HUD's slot in 2P)."""
    return (f'<div class="band band--them"><span class="band__line"><span class="band__ind who__k">Opponent</span>{pips(seat)}</span>'
            f'{who(seat)}{piles(seat)}{their_hand(seat, hw)}</div>')


def band_compact(seat, hw=48, single=False, team=False):
    """ONE line, for a 4P quadrant and for phones: name + initiative │ hand │ piles │ meters. Your
    compact band has no hand: yours gets its own row (desktop 4P) or your phone band."""
    mid = "" if seat == ME else (their_hand_one(seat, hw) if single else their_hand(seat, hw))
    ind = "You" if seat == ME else ("Teammate" if team and seat == TEAMMATE else "Opponent")
    return (f'<div class="band band--compact band--c-{"me" if seat == ME else "them"}">'
            f'<span class="band__ind who__k">{ind}</span>{who(seat)}{mid}{piles(seat)}'
            f'<span class="band__meters">{pips(seat)}</span></div>')


def band_phone_me(mode):
    """Your phone band: you + meters, name, the hand across the full width, then Purge / Discard /
    Deck beside the actions."""
    return (f'<div class="band band--pme"><span class="band__ind who__k">You</span>{who(ME)}'
            f'<span class="band__meters">{pips(ME)}</span>{hand(hw=64, room=260)}{piles(ME)}'
            f'{actions(mode, "band__more band__more--row")}</div>')


# ── LEADERS AND BASES ──────────────────────────────────────────────────────────────────────────────

ASPECT_FILL = {"Vigilance": "#3b7dd8", "Command": "#2e9e4f", "Aggression": "#c0392b", "Cunning": "#e2b13c", "": "#c9ced6"}


def hpbar(seat):
    """The live board's base health bar, as shipped (swuBaseHealthBar): 12px, the REMAINING share of
    printed HP in the base's aspect colour; no text — the damage is the disc on the base."""
    s = SEATS[seat]
    remain = s["base_hp"] - s["base_dmg"]
    pct = round(100 * remain / s["base_hp"], 2)
    col = ASPECT_FILL.get(s["base_aspect"], ASPECT_FILL[""])
    return (f'<span class="hb" style="--hb-c:{col}" title="Base HP {remain} of {s["base_hp"]}">'
            f'<span class="hb__rim"></span><span class="hb__plane"><span class="hb__fill" style="width:{pct}%"></span></span></span>')


def lbcard(cid, name, dmg=0):
    d = f'<span class="dmg dmg--base">{dmg}</span>' if dmg else ""
    return f'<span class="lbcard" data-card="{cid}" data-land="1" title="{e(name)}">{art(cid, name)}{d}</span>'


def leader_cards(seat, n):
    return "".join(lbcard(c, nm) for c, nm in SEATS[seat]["leaders"][:n])


def base_block(seat, bar_below):
    """The base with its bar on the MIDLINE side: below an opponent's base above the centre line,
    above yours below it. The Fortified / Arrested tab row sits on the far side (empty here)."""
    s = SEATS[seat]
    card = lbcard(s["base"][0], s["base"][1], s["base_dmg"])
    inner = (card + hpbar(seat)) if bar_below else (hpbar(seat) + card)
    return f'<span class="lbbase">{inner}<span class="ftabs"></span></span>'


def centre_col(seat, n, top):
    """2P-style centre column: theirs leaders → base → bar; yours bar → base → leaders."""
    if top:
        body = leader_cards(seat, n) + base_block(seat, True)
    else:
        body = base_block(seat, False) + leader_cards(seat, n)
    return f'<div class="lb{" lb--twin" if n > 1 else ""}">{body}</div>'


def lbrow(seat, order, top, n=2):
    """A Twin Suns leader/base ROW: leader · leader · base, base on the inside corner; or yours in 3P,
    leader · BASE · leader, base in the middle under the seam."""
    leads = SEATS[seat]["leaders"][:n]
    parts = []
    li = 0
    for k in order:
        if k == "B":
            parts.append(base_block(seat, top))
        else:
            c, nm = leads[li]
            li += 1
            parts.append(lbcard(c, nm))
    return f'<div class="lbrow lbrow--{"top" if top else "bot"}">{"".join(parts)}</div>'


def arenas(seat, ground_first, cw):
    """Space and ground side by side. Opponents and 4P boards: GROUND inside (toward the seam)."""
    a = [field(seat, "space", cw), field(seat, "ground", cw)]
    if ground_first:
        a.reverse()
    return f'<div class="arenas">{"".join(a)}</div>'


# ── HALVES (2P, and the Home-tiles views) ──────────────────────────────────────────────────────────

def far_half(seat, mode, cw=140, extra_cls="", attrs=""):
    n = nlead(mode)
    return (f'<div class="far{extra_cls}" data-area="{seat}"{attrs}>{mat(seat)}{band_opp(seat)}'
            f'<div class="row">{field(seat, "space", cw)}{centre_col(seat, n, True)}{field(seat, "ground", cw)}</div></div>')


def near_half(mode, cw=140):
    n = nlead(mode)
    return (f'<div class="near" data-area="{ME}">{mat(ME)}'
            f'<div class="row">{field(ME, "space", cw)}{centre_col(ME, n, False)}{field(ME, "ground", cw)}</div>'
            f'{band_me(mode)}</div>')


# ── HOME TILES (multiplayer, player option) ────────────────────────────────────────────────────────

def tile(seat, phone=False):
    """One opponent, compact: name + initiative + Zoom in; leaders and base; hand, piles, meters; and
    the two arenas as rows of small cards (desktop) or as counts (phone, as today)."""
    s = SEATS[seat]
    b = BOARD[seat]
    minis = leader_cards(seat, 2) + base_block(seat, True)
    if phone:
        arenas_ = (f'<span class="tile__counts"><span>Ground <b>{len(b["ground"])}</b></span>'
                   f'<span>Space <b>{len(b["space"])}</b></span></span>')
    else:
        arenas_ = f'<div class="tile__arenas">{field(seat, "space", 58)}{field(seat, "ground", 58)}</div>'
    return (f'<section class="tile" data-area="{seat}">{mat(seat)}'
            f'<header class="tile__head">{who(seat)}'
            f'<button class="swu2-btn swu2-btn--chip ch tile__zoom" type="button" data-act="zoom" data-seat="{seat}">'
            f'{SVG_ZOOM}<span>Zoom in</span></button></header>'
            f'<div class="tile__lb">{minis}</div>'
            f'<div class="tile__zones">{their_hand(seat, 30 if phone else 40)}{piles(seat)}'
            f'<span class="band__meters">{pips(seat)}</span></div>{arenas_}</section>')


def home_back():
    return (f'<button class="swu2-btn swu2-btn--chip ch zoomback" type="button" data-act="home">'
            f'{SVG_BACK}<span>Home</span></button>')


# ── OVERLAYS: HUD, toast, flyout, tray ─────────────────────────────────────────────────────────────

LAST_PLAYED = ("ASH_155", "Grogu", THEM)

TRAY_STREAM = [
    ("sys", "Round <em>1</em> — Action Phase"),
    ("act", ME, "plays <em>Marrok&rsquo;s Fiend Fighter</em> with <em>Hidden Agenda</em>"),
    ("act", THEM, "attacks <em>Marrok&rsquo;s Fiend Fighter</em> with <em>T-6 Shuttle 1974</em>"),
    ("act", ME, "creates <em>7 Battle Droid</em> tokens"),
    ("act", THEM, "plays <em>Grogu</em> and attaches <em>Yoda&rsquo;s Lightsaber</em>"),
    ("chat", ME, "gl hf"),
    ("act", ME, "attacks <em>Data Vault</em> with <em>Marrok&rsquo;s Fiend Fighter</em> for 7"),
    ("sys", "<em>Grogu</em> gains a Shield"),
    ("sys", "ninintcg passes the action"),
]
# What the Simulate buttons (and the page load) feed in, in turn, from the mock's opponents in turn.
SIM_PLAYS = [("JTL_175", "System Shock"), ("SOR_150", "Heroic Sacrifice"), ("ASH_155", "Grogu"), ("SOR_092", "Overwhelming Barrage")]
SIM_CHATS = ["good luck", "nice play", "that Grogu is a problem", "gg"]


def tray_stream():
    out = []
    for item in TRAY_STREAM:
        if item[0] == "sys":
            out.append(f'<p class="sys">{item[1]}</p>')
        else:
            s = SEATS[item[1]]
            if item[0] == "act":
                out.append(f'<p><b class="{s["cls"]}">{e(s["name"])}</b> {item[2]}</p>')
            else:
                out.append(f'<p class="say"><b class="{s["cls"]}">{e(s["name"])}</b><span>{e(item[2])}</span></p>')
    return "".join(out)


def hud(bar=False, fmt=""):
    """Round and phase; Undo + its menu; the gear; the chat button with its unread `.count` badge.
    2P desktop: a panel in the top-right corner, in the room their band leaves. Multiplayer desktop
    and every phone: a BAR across the top, because a half-width band cannot give up the corner."""
    cls = "hud hud--bar" if bar else "hud swu2-panel ch gl"
    mode = f'<span class="hud__fmt">{e(fmt)}</span>' if (bar and fmt) else ""
    return (f'<div class="{cls}">{mode}'
            f'<span class="hud__turn"><span class="hud__r">Round <b>{ROUND}</b></span>'
            f'<span class="turn__p">{e(PHASE)} phase</span></span>'
            f'<span class="hud__btns">'
            f'<span class="undo"><button class="swu2-btn swu2-btn--chip ch" type="button" data-act="undo">Undo</button>'
            f'<button class="swu2-btn swu2-btn--chip ch hud__icon" type="button" data-act="undomenu" '
            f'aria-label="More undo options" aria-haspopup="menu">{SVG_CARET}</button></span>'
            f'<button class="swu2-btn swu2-btn--chip ch hud__icon" type="button" data-act="settings" aria-label="Settings" '
            f'aria-haspopup="dialog">{SVG_GEAR}</button>'
            f'<span class="chatwrap"><button class="swu2-btn swu2-btn--chip ch hud__icon chatbtn" type="button" data-act="tray" '
            f'aria-label="Game log and chat" aria-expanded="false">{SVG_CHAT}</button>'
            f'<span class="count badge" aria-hidden="true" hidden>0</span></span></span></div>')


def toast():
    """An incoming chat line while the tray is shut. TEMPORARY: ~4s, a drain bar counts it down,
    hovering pauses it, clicking opens the tray. mock.js fills and fires it."""
    return ('<div class="toast swu2-panel ch gl" role="status" aria-live="polite" data-act="tray">'
            '<span class="toast__k">New message</span><span class="toast__m"></span><span class="timer"></span></div>')


def flyout():
    """An opponent's play, shown whole for ~2.5s beside THAT opponent's board, then gone."""
    return ('<div class="flyout" aria-hidden="true"><span class="flyout__k"><b></b> played<span class="timer"></span></span>'
            '<span class="flyout__card"><img alt="" decoding="async"></span></div>')


def tray(phone=False):
    cid, name, seat = LAST_PLAYED
    dock = ("" if phone else
            f'<button class="swu2-btn swu2-btn--chip ch" type="button" data-act="dock" title="Dock it as a column beside the board">'
            f'{SVG_DOCK}<span>Dock</span></button>')
    return (f'<aside class="tray swu2-panel ch gl" aria-label="Game log and chat">'
            f'<div class="panel__head"><h3 class="panel__title">Game log &amp; chat</h3>{dock}'
            f'<button class="swu2-btn swu2-btn--chip ch hud__icon" type="button" data-act="closetray" aria-label="Close">{SVG_CLOSE}</button></div>'
            f'<div class="tabs" role="tablist" aria-label="Show">'
            f'<button class="swu2-tab ch" type="button" role="tab" data-filter="all" aria-selected="true">All</button>'
            f'<button class="swu2-tab ch" type="button" role="tab" data-filter="chat" aria-selected="false" tabindex="-1">Chat</button>'
            f'<button class="swu2-tab ch" type="button" role="tab" data-filter="log" aria-selected="false" tabindex="-1">Log</button></div>'
            f'<div class="lastp" data-card="{cid}"><span class="lastp__img">{sq(cid, name)}</span>'
            f'<span class="lastp__t"><span class="lbl">Last played</span><b>{e(name)}</b>'
            f'<span class="lastp__by">by <i class="{SEATS[seat]["cls"]}">{e(SEATS[seat]["name"])}</i></span></span></div>'
            f'<div class="log tray__log" data-filter="all">{tray_stream()}</div>'
            f'<form class="chatbar"><span class="inwrap ch"><input class="input" placeholder="Message&hellip;" aria-label="Message" autocomplete="off"></span>'
            f'<button class="swu2-btn swu2-btn--chip ch" type="submit">Send</button></form></aside>')


# ── DESKTOP COMPOSERS ──────────────────────────────────────────────────────────────────────────────

def desk_2p():
    return (f'<div class="far-near">{far_half(THEM, "2p")}<div class="edge"></div>{near_half("2p")}</div>')


def desk_3p_table():
    """Twin Suns 3P, option B: [P2][P3] across the top, your board across the bottom.
        [ P2 space | P2 ground ][ P3 ground | P3 space ]
        [ P2 leaders ·    BASE ][ BASE    · P3 leaders ]
        ─────────────────────── centre line ─────────────────────
        [ leader          YOUR BASE          leader ]
        [ your SPACE        |        your GROUND    ]
        [ your band, full width                     ]"""
    cw = 104
    q2 = (f'<div class="q q--top q--tl" data-area="{THEM}">{mat(THEM)}{band_opp(THEM, 64)}'
          f'{arenas(THEM, False, cw)}{lbrow(THEM, "LLB", True)}</div>')
    q3 = (f'<div class="q q--top q--tr" data-area="{P3}">{mat(P3)}{band_opp(P3, 64)}'
          f'{arenas(P3, True, cw)}{lbrow(P3, "BLL", True)}</div>')
    me = (f'<div class="q q--me q--wide" data-area="{ME}">{mat(ME)}{lbrow(ME, "LBL", False)}'
          f'{arenas(ME, False, cw)}{band_me("3p")}</div>')
    return f'<div class="tbl tbl--3p">{q2}{q3}<div class="edge"></div>{me}</div>'


def desk_4p_table(team=False):
    """Twin Suns 4P, clockwise from you (spec): [P2][P3] / [you][P4]. Ground inside, space outside,
    bases on the inside corners. Each board has a one-line band in its quadrant; YOUR hand and actions
    get the full-width row along the bottom — half a quadrant is too narrow for a hand."""
    cw = 76
    q2 = (f'<div class="q q--top q--tl" data-area="{THEM}">{mat(THEM)}{band_compact(THEM, 52, True, team)}'
          f'{arenas(THEM, False, cw)}{lbrow(THEM, "LLB", True)}</div>')
    q3 = (f'<div class="q q--top q--tr" data-area="{P3}">{mat(P3)}{band_compact(P3, 52, True, team)}'
          f'{arenas(P3, True, cw)}{lbrow(P3, "BLL", True)}</div>')
    q1 = (f'<div class="q q--bot q--bl" data-area="{ME}">{mat(ME)}{lbrow(ME, "LLB", False)}'
          f'{arenas(ME, False, cw)}{band_compact(ME, 48, True, team)}</div>')
    q4 = (f'<div class="q q--bot q--br" data-area="{P4}">{mat(P4)}{lbrow(P4, "BLL", False)}'
          f'{arenas(P4, True, cw)}{band_compact(P4, 52, True, team)}</div>')
    handrow = f'<div class="handrow4">{hand()}{actions("4p", "band__more")}</div>'
    return f'<div class="tbl tbl--4p{" tbl--team" if team else ""}">{q2}{q3}<div class="edge"></div>{q1}{q4}{handrow}</div>'


def desk_home(mode, opps):
    """HOME TILES (the player's "Home Panels Layout"): the opponents as tiles across the top, your
    board below. Zoom in on a tile swaps the strip for that opponent's full half — a 1v1 matchup."""
    tiles = "".join(tile(o) for o in opps)
    zooms = "".join(far_half(o, mode, 124, " zoomv", f' data-zoom="{o}" hidden') for o in opps)
    return (f'<div class="homev far-near"><div class="homev__top"><div class="strip strip--{len(opps)}">{tiles}</div>'
            f'{zooms}{home_back()}</div><div class="edge"></div>{near_half(mode, 124)}</div>')


# ── PHONE COMPOSERS ────────────────────────────────────────────────────────────────────────────────

def pq(seat, mode, top, team=False):
    """A phone board: theirs band → arenas → leaders/base; yours leaders/base → arenas → your band."""
    n = nlead(mode)
    if top:
        order = "L" * n + "B"
        body = band_compact(seat, 36 if mode == "4p" else 28, mode == "4p", team) + arenas(seat, False, 52) + lbrow(seat, order, True, n)
    else:
        order = "B" + "L" * n
        body = lbrow(ME, order, False, n) + arenas(ME, False, 52) + band_phone_me(mode)
    return f'<div class="pq pq--{"top" if top else "me"}" data-area="{seat}">{mat(seat)}{body}</div>'


def phone_table(mode, opps, team=False):
    return (f'<div class="tbl ptbl">{"".join(pq(o, mode, True, team) for o in opps)}'
            f'<div class="edge"></div>{pq(ME, mode, False)}</div>')


def phone_home(mode, opps, team=False):
    tiles = "".join(tile(o, phone=True) for o in opps)
    zooms = "".join(pq(o, mode, True, team).replace('class="pq pq--top"', f'class="pq pq--top zoomv" data-zoom="{o}" hidden', 1)
                    for o in opps)
    return (f'<div class="homev phome"><div class="homev__top"><div class="pstrip">{tiles}</div>{zooms}{home_back()}</div>'
            f'<div class="edge"></div>{pq(ME, mode, False)}</div>')


# ── THE MOCK WRAPPER ───────────────────────────────────────────────────────────────────────────────

def simbar(m):
    opp = SEATS[m["opps"][0]]["name"] if len(m["opps"]) == 1 else "An opponent"
    home = ""
    if m["mode"] != "2p":
        on = m["device"] == "phone"     # phones start on Home tiles, as today
        k = m["key"]
        home = (f'<span class="simbar__home"><span class="lbl">Home tiles</span><span class="seg">'
                f'<input class="seg__in u-vh" type="radio" name="home-{k}" id="home-{k}-on" value="on" data-home="on"{" checked" if on else ""}>'
                f'<label class="seg__opt ch" for="home-{k}-on">On</label>'
                f'<input class="seg__in u-vh" type="radio" name="home-{k}" id="home-{k}-off" value="off" data-home="off"{"" if on else " checked"}>'
                f'<label class="seg__opt ch" for="home-{k}-off">Off</label></span></span>')
    # Whose turn it is, for the demo: the glowing pointer follows it (owner, v16).
    seats = [ME] + m["opps"]
    short = lambda k: "You" if k == ME else SEATS[k]["name"].replace("Arenabot ", "")
    turn = "".join(
        f'<input class="seg__in u-vh" type="radio" name="turn-{m["key"]}" id="turn-{m["key"]}-{k}" data-turn="{k}"{" checked" if k == ME else ""}>'
        f'<label class="seg__opt ch" for="turn-{m["key"]}-{k}">{e(short(k))}</label>' for k in seats)
    plan = ""
    if m["mode"] != "2p":
        k = m["key"]
        plan = (f'<span class="simbar__home"><span class="lbl">Plan / Blast available</span><span class="seg">'
                f'<input class="seg__in u-vh" type="radio" name="plan-{k}" id="plan-{k}-on" value="on" data-plan="on">'
                f'<label class="seg__opt ch" for="plan-{k}-on">On</label>'
                f'<input class="seg__in u-vh" type="radio" name="plan-{k}" id="plan-{k}-off" value="off" data-plan="off" checked>'
                f'<label class="seg__opt ch" for="plan-{k}-off">Off</label></span></span>')
    turnbar = f'<span class="simbar__turn"><span class="lbl">Turn</span><span class="seg">{turn}</span></span>'
    return (f'<div class="simbar"><span class="lbl">Simulate</span>'
            f'<button class="swu2-btn swu2-btn--chip ch" type="button" data-sim="play">{e(opp)} plays a card</button>'
            f'<button class="swu2-btn swu2-btn--chip ch" type="button" data-sim="chat">{e(opp)} sends a chat</button>'
            f'{home}{plan}{turnbar}</div>')


def mock(m):
    phone = m["device"] == "phone"
    mode, opps, team = m["mode"], m["opps"], m.get("team", False)
    bg = f' style="--board-art:url(&quot;{BOARDS}/jtl-starfield{"-mobile" if phone else ""}.webp&quot;)"'
    if mode == "2p":
        views = phone_table(mode, opps) if phone else desk_2p()
    elif phone:
        views = phone_table(mode, opps, team) + phone_home(mode, opps, team)
    else:
        views = (desk_3p_table() if mode == "3p" else desk_4p_table(team)) + desk_home(mode, opps)
    home_cls = " is-home" if (phone and mode != "2p") else ""
    cls = f'board board--tray board--{mode} board--{"phone" if phone else "desk"}{" board--mp" if mode != "2p" else ""}{" board--team" if team else ""}{home_cls}'
    if phone:
        inner = f'{hud(True)}<div class="ph-scroll">{views}</div>{toast()}{flyout()}{tray(True)}'
    else:
        inner = f'{views}{hud(mode != "2p", m["fmt"])}{toast()}{flyout()}{tray()}'
    return (f'<div class="mockwrap" id="{m["key"]}" data-mode="{mode}" data-device="{m["device"]}" '
            f'data-opps="{",".join(opps)}">{simbar(m)}'
            f'<div class="{cls}"{bg}>{inner}</div></div>')


def mock_data():
    def seat(k):
        s = SEATS[k]
        h = BOARD[k]["hand"]
        return dict(name=s["name"], cls=s["cls"], color=ASPECT_FILL.get(s["base_aspect"], ASPECT_FILL[""]), deck=s["deck"], discard=s["discard_list"], purged=s["purged"], resources=s["resources"],
                    res_total=s["res_total"], res_avail=s["res_avail"], credits=s["credits"],
                    hand=h if isinstance(h, int) else len(h), cardback=s["cardback"])
    return json.dumps(dict(img=IMG, sq=SQ, backs=BACKS, credit="LAW_T01", seats={k: seat(k) for k in SEATS},
                           plays=SIM_PLAYS, chats=SIM_CHATS))


NOTES = [
    ("kept", "Kept", "The v11 board, unchanged where it already worked: the seat bands, the top-right "
                     "panel, the tray, the temporary flyout and toast, the popups, the homepage look."),
    ("", "2P Premier", "No <em>Plan</em> / <em>Blast</em>: those counters only exist with three or more "
                       "seats. Your actions are Initiative and Pass."),
    ("", "3P", "Twin Suns, the owner-approved seating: both opponents across the top, clockwise, your board "
               "across the whole bottom. Opponents&rsquo; <em>ground</em> faces the middle; yours keeps "
               "space left, ground right. Two leaders per board; your base sits under the seam."),
    ("", "4P", "The 2 &times; 2 table, clockwise from you (you bottom-left, Arenabot Gamma bottom-right). "
               "Every board has a one-line band in its quadrant. <em>Your hand and actions get the "
               "full-width bottom row</em>: a quadrant is too narrow for a hand of eight."),
    ("", "Plan / Blast", "Contextual (ruled 2026-12-17): hidden unless the action is available, but their slot is "
                         "reserved so the band never shifts. The <em>Plan / Blast available</em> switch above "
                         "each 3P / 4P / 2v2 mock lights them."),
    ("", "4P hands", "An opponent&rsquo;s hand in 4P is one card back with its count badged on it, like the piles. "
                     "Your own hand keeps its full-width row and your mat stops above it."),
    ("", "2v2", "Team Suns / 4P Always Two: you and your teammate side by side at the bottom, the other pair "
                "across the top. Each mat wears a team rim; the bands read <em>Teammate</em> / <em>Opponent</em>."),
    ("", "Top bar", "In 3P / 4P the round, phase and menu buttons sit in a bar across the top instead of "
                    "the corner panel: a half-width band cannot give up the corner (the top-right "
                    "opponent&rsquo;s hand was left about 40px). The bar names the format on its left."),
    ("", "Initiative", "With three or four boards only the holder shows the <em>Initiative</em> chip; a "
                       "&ldquo;No initiative&rdquo; chip on every other board was noise. 2P desktop keeps both."),
    ("", "Home tiles", "Every 3P / 4P mock has the live toggle (above the board, and in Settings as "
                       "&ldquo;Home Panels Layout&rdquo;). On: opponents become tiles, your board sits "
                       "below; <em>Zoom in</em> opens a 1v1 matchup, <em>Home</em> goes back. Phones "
                       "start on Home tiles, as they do today."),
    ("", "Mobile", "A 390 &times; 844 phone: the panel becomes the top bar, the tray and popups become "
                   "sheets, the bands go one line per opponent, and your band stacks name, hand and "
                   "actions. The page scrolls where the table is taller than the screen."),
    ("", "Your band", "v13: &ldquo;You&rdquo;, Resources and Credits along the top; your name and the "
                      "initiative chip under them, with <em>Purge &middot; Discard &middot; Deck</em> below "
                      "that; the hand to their right across both lines; Initiative / Pass, then Plan / "
                      "Blast, at the end. Opponents&rsquo; bands are the mirror image. An empty pile keeps "
                      "its slot."),
    ("", "Turn pointer", "v16: a glowing triangle on the centre-line side of the active player&rsquo;s base, "
                         "in that base&rsquo;s colour, pointing at it. The <em>Turn</em> switch above each mock "
                         "moves it; your <em>Pass</em> hands the turn on clockwise. While it is not your turn "
                         "your Initiative and Pass dim."),
    ("", "Demo values", "The extra seats (Arenabot Beta, Arenabot Gamma), the second leaders, resource "
                        "cards and Credits are demonstration values; the 2P board is the "
                        "<em>MobileLayout_FullBoard</em> fixture."),
]


def main():
    notes = "".join(f'<li class="{c}"><b>{t}</b><span>{body}</span></li>' for c, t, body in NOTES)
    nav = "".join(f'<button class="swu2-tab ch" type="button" role="tab" data-show="{m["key"]}" '
                  f'aria-selected="{"true" if i == 0 else "false"}">{e(m["label"])}</button>'
                  for i, m in enumerate(MOCKS))
    mocks = "".join(mock(m) for m in MOCKS)
    doc = f"""<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>The Table &mdash; SWUSim gameboard live mocks</title>
<!-- ⚠ MOCKUP, NOT SHIPPED UI. Generated by build.py — edit that, not this file. -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@62..125,400..700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/TCGEngine/SharedUI/css/tokens.css">
<link rel="stylesheet" href="/TCGEngine/SharedUI/css/components.css">
<!-- The theme tokens, in the homepage's order: --btn-transform / --btn-tracking for the buttons. -->
<link rel="stylesheet" href="/TCGEngine/SharedUI/Themes/petranaki-hud.tokens.css">
<link rel="stylesheet" href="/TCGEngine/SharedUI/Sites/SWUSim/css/swusim-menu-2.css">
<link rel="stylesheet" href="/TCGEngine/SharedUI/Sites/SWUSim/css/petranaki-glass.css">
<link rel="stylesheet" href="./depth.css">
<script>window.MOCK = {mock_data()};</script>
<script src="./mock.js" defer></script>
</head>
<body>
<div class="home-header"></div>
<div class="page">
  <header class="masthead">
    <h1>The Table &mdash; live mocks</h1>
    <p>Eight live boards: desktop and mobile, for 2P Premier, 3P, 4P and 2v2. Everything is clickable: decks,
    discards, resource rows, hands, any card, the top-right panel, the tray. The <em>Simulate</em>
    buttons fire an opponent&rsquo;s play and a chat message; on load the board plays one of each.</p>
    <ul class="changes">{notes}</ul>
  </header>
  <nav class="mocknav"><div class="tabs" role="tablist" aria-label="Mock">{nav}</div></nav>
  {mocks}
</div>
</body>
</html>
"""
    out = pathlib.Path(__file__).with_name("index.html")
    out.write_text(doc, encoding="utf-8")
    print(f"wrote {out}  ({len(doc):,} bytes)")


if __name__ == "__main__":
    main()
