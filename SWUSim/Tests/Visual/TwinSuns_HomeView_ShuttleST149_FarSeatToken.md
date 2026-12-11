# VISUAL CHECK — Twin Suns HOME view: Shuttle ST-149 taking a token off a FAR seat's unit
#
# Visual-only schema (Tests/Visual/ is not scanned by the regression endpoint). Driven by
# DevTools/ui-harness/swusim-st149-farseat-xbrowser.mjs in Chromium, Firefox and WebKit.
#
# WHY THIS EXISTS — Petranaki P-55 / P-56 (game 13209, 4-seat Twin Suns): "Not allowing Player to Take
# Control of Token Upgrade when Playing ST-149 Shuttle." The ENGINE half is clean at every seat pair
# (core-multiseat matrix, 16/16), so this is the CLIENT half: on the HOME view a far seat's unit exists only as a
# preview tile, and its tokens are a count badge that opens the attached-card panel.
#
# THE BOARD — P1 (you) plays ST-149 (JTL_242). Tokens sit on three different seats:
#   • P4's unit carries TWO identical EXPERIENCE tokens (the reported shape) → both offered, tile-only
#   • P3's unit carries a SHIELD token                                      → offered, tile-only
#   • P1's own unit carries an EXPERIENCE token                             → offered, a sliver on your half
#   • P2's unit is BARE: its tile must stay dark.
#
# WHAT TO LOOK AT: P3 and P4 tiles glow with the dashed subcard-host ring; P4's pill reads 2; clicking the
# tile opens "Attached Upgrades" with BOTH Experience entries pickable; picking one opens the DESTINATION
# prompt (every other unit), which must also be answerable from the tiles; the token then lands on the picked
# unit. No "Invalid selection." anywhere. Chromium + Firefox + WebKit.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:IBH_053; myLeader2:SHD_011; theirLeader:SHD_007; theirLeader2:SHD_010; myResources:6}
WithSeatOrder: 1234
WithGamePhase: ActionPhase
WithActivePlayer: 1
WithP1Resources: 6
WithP1Hand: [JTL_242]
WithP1GroundArena: [SOR_095:1:0]
WithP1GroundArenaUpgrade: [0:SOR_T01]
WithP2GroundArena: [SOR_046:1:0]
WithP3GroundArena: [SOR_050:1:0]
WithP3GroundArenaUpgrade: [0:SOR_T02]
WithP3Base: SOR_026:0
WithP3Leader:  SHD_014
WithP3Leader2: SHD_015
WithP4GroundArena: [SOR_108:1:0]
WithP4GroundArenaUpgrade: [0:SOR_T01 0:SOR_T01]
WithP4Base: SOR_026:0
WithP4Leader:  TWI_009
WithP4Leader2: TWI_010

## WHEN
#// Play the Shuttle, then resolve its When Played FIRST (it also has Shielded), leaving the token offer pending.
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-0

## EXPECT
SEATCOUNT:4
P1HASDECISION
P4GROUNDARENAUNIT:0:UPGRADECOUNT:2
P3GROUNDARENAUNIT:0:UPGRADECOUNT:1
P2GROUNDARENAUNIT:0:UPGRADECOUNT:0
