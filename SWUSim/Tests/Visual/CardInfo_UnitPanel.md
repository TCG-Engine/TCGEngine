# VISUAL CHECK — the docked card-info panel (hover / long-press) on a real board
#
# Driven by DevTools/ui-harness/swusim-card-info-xbrowser.mjs (Chromium + Firefox + WebKit, desktop + phone).
# Load by hand in the Test Schema Editor to eyeball it.
#
# P1 ground arena (left → right):
#   0 SOR_003  printed Sentinel + Grit                      -> panel lists Sentinel AND Grit
#   1 SOR_009  printed Raid 1                                -> panel lists "Raid 1" with its meaning
#   2 SOR_095  vanilla, SENTINEL granted by LOF_003          -> Sentinel listed "from <LOF_003's title>"
#   3 SOR_003  Sentinel SUPPRESSED by SOR_140 (a turn effect)-> Grit only; NO Sentinel row; "Loses Sentinel" under Lasting effects
#   4 SOR_095  vanilla                                       -> no Keywords section
#   5 SOR_095  vanilla + a Shield upgrade                    -> NOTHING extra: an attached card is visible on the board
#   6 SOR_095  +2/+2 from SOR_092 Overwhelming Barrage       -> Lasting effects: "+2/+2 from Overwhelming Barrage · Until end of phase"
# P2 ground arena: two units (the far / opposite side of the board).
#
# What to look at: the panel docks on the half of the screen OPPOSITE the hovered card, stays put while the
# cursor moves over the card, and never covers it or leaves the viewport.

## GIVEN
CommonSetup: bbw/rrk/{myResources:5; theirResources:5}
WithGamePhase: ActionPhase
WithActivePlayer: 1
WithP1GroundArena: [SOR_003:1:0 SOR_009:1:0 SOR_095:1:0:SENTINEL^LOF_003 SOR_003:1:0:SOR_140 SOR_095:1:0 SOR_095:1:0 SOR_095:1:0:SOR_092-2-2]
WithP1GroundArenaUpgrade: [5:SOR_T02]
WithP2GroundArena: [SOR_095:1:0 SOR_009:1:0]

## WHEN

## EXPECT
TURNPLAYER:1
