# VISUAL CHECK — Hand_Fan_Table_4P_14Cards: the fanned full-card hand on the TABLE layout (4-player Twin Suns, a full 14-card hand (scroll fallback at narrow widths)), 14 cards
#
# Visual-only schema (Tests/Visual/ is NOT scanned by the regression endpoint). Load and open as P1 (authKey=testschema is REQUIRED for the per-seat playmats):
#   GN=$(curl -s -X POST http://localhost:3400/TCGEngine/SWUSim/TestSchemaSetup.php --data-urlencode "schema@SWUSim/Tests/Visual/Hand_Fan_Table_4P_14Cards.md" | grep -o '"gameName":[0-9]*' | grep -o '[0-9]*')
#   open "http://localhost:3400/TCGEngine/NextTurn.php?folderPath=SWUSim&gameName=$GN&playerID=1&authKey=testschema"
#
# WHAT TO LOOK AT (try 800x700, 900x700, 1366x768, 1728x1000, 1920x1080)
#   • YOUR hand = FULL portrait cards fanned in an arc, bottom tucked under the window edge (wide) / the hand row (narrow); knobs: html.swu-hand-fan in GameLayoutMobile.php #swuTableFanCss.
#   • HOVER a card: lifts, straightens, grows, comes to the FRONT over bands/text (never behind); neighbours part.
#   • The fan clears the Initiative/Pass/Blast/Plan cluster and your piles; arrows appear ONLY when each card can't keep 28% visible.
#   • Opponents' hands stay ONE card back + count.
#

## GIVEN
#// Twin Suns decks run TWO leaders of one side (Villainy): P1 = Vader + Kylo; P2 = Gideon + Bossk.
CommonSetup: rrk/bbw/{myLeader:IBH_053; myLeader2:SHD_011; theirLeader:SHD_007; theirLeader2:SHD_010}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithGamePhase: ActionPhase
WithActivePlayer: 1
WithP1Resources: 8
WithP1Hand: SOR_128 SOR_095 SOR_046 SOR_031 SOR_032 SOR_033 SOR_034 SOR_035 SOR_036 SOR_037 SOR_038 SOR_039 SOR_040 SOR_050
WithP1GroundArena: [SOR_032:1:0 SOR_033:1:2]
WithP1SpaceArena:  [SOR_031:1:0 SOR_040:1:3]
WithP2GroundArena: [SOR_034:1:0 SOR_035:1:2]
WithP2SpaceArena:  [SOR_050:1:0 SOR_052:1:3]
WithP2Hand: SOR_128 SOR_095 SOR_046 SOR_031 SOR_032 SOR_033 SOR_034 SOR_035 SOR_036 SOR_037 SOR_038 SOR_039 SOR_040 SOR_050
WithP3GroundArena: [SOR_036:1:0 SOR_037:1:2]
WithP3SpaceArena:  [SOR_060:1:0 SOR_066:1:3]
WithP3Base: SOR_026:5
WithP3Leader:  SHD_014
WithP3Leader2: SHD_015
WithP3Hand: SOR_128 SOR_095 SOR_046 SOR_031 SOR_032 SOR_033 SOR_034 SOR_035 SOR_036 SOR_037 SOR_038 SOR_039 SOR_040 SOR_050
WithP4GroundArena: [SOR_038:1:0 SOR_039:1:2]
WithP4SpaceArena:  [SOR_086:1:0 SOR_089:1:3]
WithP4Base: SOR_026:8
WithP4Leader:  TWI_009
WithP4Leader2: TWI_010
WithP4Hand: SOR_128 SOR_095 SOR_046 SOR_031 SOR_032 SOR_033 SOR_034 SOR_035 SOR_036 SOR_037 SOR_038 SOR_039 SOR_040 SOR_050

## WHEN

## EXPECT
SEATCOUNT:4
