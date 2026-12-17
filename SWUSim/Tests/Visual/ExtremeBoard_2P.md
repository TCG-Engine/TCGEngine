# VISUAL CHECK — ExtremeBoard_2P: both seats at the extreme, to stress the 2P DESKTOP board layout
#
# Visual-only schema (Tests/Visual/ is NOT scanned by the regression endpoint, so nothing here is asserted
# automatically beyond the EXPECT counts when the schema is loaded). Load and open as P1:
#   GN=$(curl -s -X POST http://localhost:3400/TCGEngine/SWUSim/TestSchemaSetup.php --data-urlencode "schema@SWUSim/Tests/Visual/ExtremeBoard_2P.md" | grep -o '"gameName":[0-9]*' | grep -o '[0-9]*')
#   open "http://localhost:3400/TCGEngine/NextTurn.php?folderPath=SWUSim&gameName=$GN&playerID=1&authKey=testschema"
#
# BOTH seats get: 11 cards in hand · 10 Battle Droid tokens (ground) + 12 X-Wing tokens (space), about half
# exhausted · 2 big units per arena carrying 10 damage (ground: Mythosaur + Krayt Dragon, printed HP 10, an
# Experience token each makes them 11 HP; space: Executor + Annihilator, printed HP 12) · upgrade strips
# (Experience / Shield / Yoda's Lightsaber) · the Force · 22 Credits · 15 resources · Deck 30, Discard 15,
# Purge 4 · a Fortify upgrade and a captive ("Arrested") under each base · initiative held by P2.
#   ⚠ WithInitiativePlayer: 1 flips it: P1 gold chip, P2 outlined.
#
# WHAT TO LOOK AT (desktop, 900x600 up to 1920x1080)
#   • The hand of 11 against the merged [name][chip] ···· [pips N/N RESOURCES][credits] line: they must not overlap.
#   • The piles row with two-digit counts (Deck 30, Discard 15): badges inside their cards, no clipping.
#   • The 4-per-row arena cap + zoom with THREE rows (10 droids + 2 big = 12 ground, 12 X-Wings + 2 big = 14 space):
#     exactly 4 per row, the arena scrolls, nothing crosses the midline.
#   • Upgrade strips under cards, two-digit damage badges (10), exhausted rotation bleed at the row edges.
#   • The Credits line width (22 Credits + 15 resources) against the hand and the centre lane.
#   • Base tabs (FORTIFIED / ARRESTED) and the deployed leader + epic-used marks in the centre lane.
#
# NOT EXPRESSIBLE / DECISIONS
#   • Leader epic used AND a deployed leader are one state: a deployed leader has used its epic action, so both
#     seats' leaders are given as deployed (ready, deployed, epic used) in the CommonSetup leader spec.
#   • A LONG player name: no 2P schema directive sets a display name, so that item is NOT covered here.
#   • Fortification count is 1 and Arrest count is 1 per base, as asked (the 2P base tabs read FORTIFIED 1 / ARRESTED 1).
#   • Base captives are flags drained at RegroupPhaseStart: they show only before the regroup phase.

## GIVEN
CommonSetup: yyk/rrk/{myLeader:SOR_016:1:1:1; theirLeader:SOR_009:1:1:1; myBaseEpicUsed:true; theirBaseEpicUsed:true}
SkipPreGame: true
WithActivePlayer: 1
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithP1Hand: LOF_091 JTL_096 JTL_102 JTL_125 JTL_175 SOR_128 SOR_095 SOR_046 SOR_031 SOR_032 SOR_033
WithP1GroundArena: [LOF_073:1:10 SHD_172:1:10 TWI_T01:1:0 TWI_T01:0:0 TWI_T01:1:0 TWI_T01:0:0 TWI_T01:1:0 TWI_T01:0:0 TWI_T01:1:0 TWI_T01:0:0 TWI_T01:1:0 TWI_T01:0:0]
WithP1SpaceArena: [JTL_090:1:10 JTL_041:1:10 JTL_T02:1:0 JTL_T02:0:0 JTL_T02:1:0 JTL_T02:0:0 JTL_T02:1:0 JTL_T02:0:0 JTL_T02:1:0 JTL_T02:0:0 JTL_T02:1:0 JTL_T02:0:0 JTL_T02:1:0 JTL_T02:0:0]
WithP1GroundArenaUpgrade: 0:SOR_T01
WithP1GroundArenaUpgrade: 0:SOR_T02
WithP1GroundArenaUpgrade: 0:LOF_102
WithP1GroundArenaUpgrade: 1:SOR_T01
WithP1GroundArenaUpgrade: 2:SOR_T02
WithP1GroundArenaUpgrade: 3:SOR_T01
WithP1SpaceArenaUpgrade: 0:SOR_T02
WithP1SpaceArenaUpgrade: 0:SOR_T01
WithP1SpaceArenaUpgrade: 1:SOR_T01
WithP1SpaceArenaUpgrade: 2:SOR_T02
WithP1SpaceArenaUpgrade: 3:SOR_T01
WithP1Force: true
WithP1Credits: 22
WithP1Resources: 15
WithP1Deck: [SOR_095 SOR_046 SOR_128 SOR_143 SOR_157 SOR_031 SOR_032 SOR_033 SOR_034 SOR_035 SOR_095 SOR_046 SOR_128 SOR_143 SOR_157 SOR_031 SOR_032 SOR_033 SOR_034 SOR_035 SOR_095 SOR_046 SOR_128 SOR_143 SOR_157 SOR_031 SOR_032 SOR_033 SOR_034 SOR_035]
WithP1Discard: [JTL_125 SOR_128 SOR_095 SOR_046 SOR_031 JTL_125 SOR_128 SOR_095 SOR_046 SOR_031 JTL_125 SOR_128 SOR_095 SOR_046 SOR_031]
WithP1Purged: [SOR_095 SOR_128 SOR_046 SOR_031]
WithP1BaseUpgrade: HMW_081
WithP1BaseCaptive: SOR_095

WithP2Hand: JTL_125 SOR_128 SOR_046 SOR_095 SOR_031 SOR_032 SOR_033 SOR_034 SOR_035 JTL_096 JTL_102
WithP2GroundArena: [LOF_073:1:10 SHD_172:1:10 TWI_T01:1:0 TWI_T01:0:0 TWI_T01:1:0 TWI_T01:0:0 TWI_T01:1:0 TWI_T01:0:0 TWI_T01:1:0 TWI_T01:0:0 TWI_T01:1:0 TWI_T01:0:0]
WithP2SpaceArena: [JTL_090:1:10 JTL_041:1:10 JTL_T02:1:0 JTL_T02:0:0 JTL_T02:1:0 JTL_T02:0:0 JTL_T02:1:0 JTL_T02:0:0 JTL_T02:1:0 JTL_T02:0:0 JTL_T02:1:0 JTL_T02:0:0 JTL_T02:1:0 JTL_T02:0:0]
WithP2GroundArenaUpgrade: 0:SOR_T01
WithP2GroundArenaUpgrade: 0:SOR_T02
WithP2GroundArenaUpgrade: 0:LOF_102
WithP2GroundArenaUpgrade: 1:SOR_T01
WithP2GroundArenaUpgrade: 2:SOR_T02
WithP2GroundArenaUpgrade: 3:SOR_T01
WithP2SpaceArenaUpgrade: 0:SOR_T02
WithP2SpaceArenaUpgrade: 0:SOR_T01
WithP2SpaceArenaUpgrade: 1:SOR_T01
WithP2SpaceArenaUpgrade: 2:SOR_T02
WithP2SpaceArenaUpgrade: 3:SOR_T01
WithP2Force: true
WithP2Credits: 22
WithP2Resources: 15
WithP2Deck: [SOR_095 SOR_046 SOR_128 SOR_143 SOR_157 SOR_031 SOR_032 SOR_033 SOR_034 SOR_035 SOR_095 SOR_046 SOR_128 SOR_143 SOR_157 SOR_031 SOR_032 SOR_033 SOR_034 SOR_035 SOR_095 SOR_046 SOR_128 SOR_143 SOR_157 SOR_031 SOR_032 SOR_033 SOR_034 SOR_035]
WithP2Discard: [JTL_125 SOR_128 SOR_095 SOR_046 SOR_031 JTL_125 SOR_128 SOR_095 SOR_046 SOR_031 JTL_125 SOR_128 SOR_095 SOR_046 SOR_031]
WithP2Purged: [SOR_095 SOR_128 SOR_046 SOR_031]
WithP2BaseUpgrade: HMW_081
WithP2BaseCaptive: SOR_095

## WHEN

## EXPECT
P1HANDCOUNT:11
P2HANDCOUNT:11
P1GROUNDARENACOUNT:12
P2GROUNDARENACOUNT:12
P1SPACEARENACOUNT:14
P2SPACEARENACOUNT:14
P1DECKCOUNT:30
P2DECKCOUNT:30
P1DISCARDCOUNT:15
P2DISCARDCOUNT:15
P1BASEUPGRADECOUNT:1
P2BASEUPGRADECOUNT:1
P1BASECAPTIVECOUNT:1
P2BASECAPTIVECOUNT:1
P1HASFORCE
P2HASFORCE
