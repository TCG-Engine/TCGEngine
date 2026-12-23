# VISUAL CHECK — Hand_Fan_16Cards_2P: the fanned full-card hand (2P desktop) with 16 cards in each hand
#
# Visual-only schema (Tests/Visual/ is NOT scanned by the regression endpoint). Load and open as P1:
#   GN=$(curl -s -X POST http://localhost:3400/TCGEngine/SWUSim/TestSchemaSetup.php --data-urlencode "schema@SWUSim/Tests/Visual/Hand_Fan_16Cards_2P.md" | grep -o '"gameName":[0-9]*' | grep -o '[0-9]*')
#   open "http://localhost:3400/TCGEngine/NextTurn.php?folderPath=SWUSim&gameName=$GN&playerID=1&authKey=testschema"
#
# 16 cards: past the fan's readable minimum at small windows — at 900x600 the hand SCROLLS and the right arrow shows (left arrow after scrolling); at 1366x768 it still fits (fallback boundary is ~18 there).
#
# WHAT TO LOOK AT (desktop; try 900x600, 1366x768, 1728x932, 1920x1080, 2560x1440)
#   • FULL cards (portrait art, not square crops) fanned in an arc at the bottom, ~35% tucked below the window edge (knobs: html.swu-hand-fan in GameLayout.php #swuHandFanCss).
#   • HOVER one card: it lifts clear of the edge, straightens and grows ~12%, comes to the FRONT, its neighbours part. The pop should be smooth — no jump when the pointer
#     moves card to card or leaves the hand (the z-index drop is held until the card has settled).
#   • Click a card's visible slice — the card plays/selects (the slot's empty headroom over the arena must NOT eat clicks: clicking the arena just above the fan hits the arena).
#   • The fan clears the left band cluster (credits / name / resources / piles) and the right action buttons at every size.
#   • The opponent's hand is the row of card backs under the top bar (not fanned).
#   • Scroll arrows appear ONLY when the fan can't keep each card >= 28% visible (see the line above).
#
# No WHEN steps — the initial GIVEN state is the whole check.

## GIVEN
SkipPreGame: true
P1LeaderBase: JTL_006/SEC_025:6
P2LeaderBase: JTL_012/JTL_024:9
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1Resources: 8
WithP2Resources: 8

WithP1Hand: LOF_091 JTL_096 JTL_102 JTL_125 JTL_175 SOR_128 SOR_095 SOR_046 SOR_031 SOR_032 SOR_033 SOR_034 SOR_035 SOR_143 SOR_157 SOR_040
WithP2Hand: JTL_125 JTL_175 SOR_128 SOR_095 SOR_046 SOR_031 SOR_032 SOR_033 SOR_034 SOR_035 SOR_143 SOR_157 SOR_040 SOR_050 SOR_052 SOR_060

WithP1GroundArena: [SOR_032:1:0 SOR_033:1:2]
WithP1SpaceArena: [SOR_031:1:0]
WithP2GroundArena: [SOR_034:1:0 SOR_035:1:2]
WithP2SpaceArena: [SOR_050:1:0]

## WHEN

## EXPECT
P1HANDCOUNT:16
P2HANDCOUNT:16
