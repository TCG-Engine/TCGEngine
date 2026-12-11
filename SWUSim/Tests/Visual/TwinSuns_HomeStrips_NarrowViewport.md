# VISUAL CHECK — Twin Suns HOME view: every opponent strip must stay REACHABLE on a narrow window
#
# Visual-only schema (Tests/Visual/ is not scanned by the regression endpoint). Driven by
# DevTools/ui-harness/swusim-home-strips-fit-xbrowser.mjs in Chromium, Firefox and WebKit.
#
# WHY THIS EXISTS — Petranaki P-55 / P-56 (game 13209, 4-seat Twin Suns): "ST-149 would not let me take the
# Experience token" / "not allowing player to take control of token upgrade". The engine and the picker are
# correct; the token sat on Doctor Evazan, the FIRST tile of the FIRST opponent strip, and on a window narrower
# than the three strips need (~1,260px of board beside the chat/log sidebar, i.e. a viewport under ~1,450px —
# a laptop, or an iPad Pro 11" in landscape) that tile was off the LEFT edge of the screen.
#
# ROOT CAUSE — `.swu-home-strips` is a flex row with `justify-content: center` and no overflow handling. Each
# strip has a content-driven minimum width (~440px: leaders, base, effects, Zoom In), so three of them need more
# room than the board area has; centring splits the overflow EQUALLY between the two edges, and the LEFT half is
# at negative x — where no scrollbar can ever reach it. Measured on game 13209 as P3: strip 1 at -157..280 at
# 1194px, its Doctor Evazan tile at -135..-41. Every seat that lands in the first strip is affected, not one seat.
#
# WHAT TO LOOK AT — on a ~1,200px-wide window, home view as P1:
#   • The first strip starts at the board's LEFT edge (never off-screen); if the three strips do not fit, the row
#     scrolls sideways and the last strip's Zoom In is reachable by scrolling right.
#   • On a wide window (>= ~1,500px) nothing moves: the strips fill the row exactly as before, no scrollbar.
#   • During a target prompt (play ST-149 and let it offer P4's tokens) every glowing tile can be clicked.
#   • Cross-browser: Chromium, Firefox AND WebKit.

## GIVEN
#// Twin Suns decks run TWO leaders that must share a force-side (all Villainy here): P1 = Darth Vader
#// (IBH_053) + Kylo Ren (SHD_011); P2 = Moff Gideon (SHD_007) + Bossk (SHD_010).
CommonSetup: rrk/bbw/{myLeader:IBH_053; myLeader2:SHD_011; theirLeader:SHD_007; theirLeader2:SHD_010}
WithSeatOrder: 1234
WithGamePhase: ActionPhase
WithActivePlayer: 1
WithP1Resources: 3

WithP1GroundArena: [SOR_032:1:0 SOR_033:1:2]
WithP1SpaceArena:  [SOR_031:1:0 SOR_040:1:3]
WithP2GroundArena: [SOR_034:1:0 SOR_035:1:2]
WithP2SpaceArena:  [SOR_050:1:0 SOR_052:1:3]
WithP3GroundArena: [SOR_036:1:0 SOR_037:1:2]
WithP3SpaceArena:  [SOR_060:1:0 SOR_066:1:3]
WithP3Base: SOR_026:5
WithP3Leader:  SHD_014
WithP3Leader2: SHD_015
WithP4GroundArena: [SOR_038:1:0 SOR_039:1:2]
WithP4SpaceArena:  [SOR_086:1:0 SOR_089:1:3]
WithP4Base: SOR_026:8
#// P3/P4 each run two same-side (Villainy) leaders: P3 = Cad Bane + Aphra, P4 = Maul + Pre Vizsla.
WithP4Leader:  TWI_009
WithP4Leader2: TWI_010

## WHEN

## EXPECT
SEATCOUNT:4
P1GROUNDARENACOUNT:2
P1SPACEARENACOUNT:2
P3LEADERCOUNT:2
P4LEADERCOUNT:2
