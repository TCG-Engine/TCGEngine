# VISUAL CHECK — Twin Suns 4P table: every seat has a DIFFERENT playmat (whole-quadrant mats)
#
# Visual-only schema (Tests/Visual/ is NOT scanned by the regression endpoint). Load:
#   GN=$(curl -s -X POST .../SWUSim/TestSchemaSetup.php --data-urlencode "schema@<this file>" | grep -o '"gameName":[0-9]*' | grep -o '[0-9]*')
#   open "http://localhost:3400/TCGEngine/NextTurn.php?folderPath=SWUSim&gameName=$GN&playerID=1&authKey=testschema"
#   ⚠ authKey=testschema is REQUIRED: SWUCosmeticSeatOverrides() forces a DISTINCT playmat per seat in any >2-seat
#     test game (P1 lof / P2 jtl / P3 law / P4 shd  key art). Without it every seat resolves to an empty playmat and this check is vacuous.
#
# WHAT TO LOOK AT (desktop, window >= 900px wide; the table is the wide layout)
#   • Each seat's WHOLE quadrant — band, arena row, leader/base line (and, for the bottom seats, the footer) — sits inside
#     ONE rounded mat (24px radius, no border, no glow), and each mat carries ITS OWN seat's art, behind the dark tint.
#   • No two mats show the same art. A repeated image means the painter is reading a shared field, not seats[n].playmat.
#   • Mats are separated by a gap (the leader/base line grows 12px so neighbours part); art never bleeds into a neighbour.
#   • Gear menu → "Show playmats" UNCHECKED: every mat loses its art and shows the plain faint panel fill only; the mats'
#     shapes and spacing stay exactly the same (nothing shifts).
#   • Resize narrower than 900px: the mats disappear and the stacked table returns unchanged.
#   • Your pinned hand row and action cluster sit OUTSIDE your mat (4P) / inside it (3P bottom mat spans the width).
#
# No WHEN steps — the initial GIVEN state is the whole check.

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
