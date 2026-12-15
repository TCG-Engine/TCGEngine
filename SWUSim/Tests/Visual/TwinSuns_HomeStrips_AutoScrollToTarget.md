# VISUAL CHECK — Twin Suns HOME view: a target prompt scrolls the strip row to the FIRST legal target
#
# Visual-only schema (Tests/Visual/ is not scanned by the regression endpoint). Driven by
# DevTools/ui-harness/swusim-home-strips-autoscroll-xbrowser.mjs in Chromium, Firefox and WebKit.
#
# WHY THIS EXISTS — follow-up to Petranaki P-55 / P-56 (see TwinSuns_HomeStrips_NarrowViewport.md). Making the
# strip row scrollable stopped the first opponent being unreachable, but on a narrow window the legal target can
# still sit in a strip that is scrolled out of view, and the player has no cue to scroll. When a decision offers
# preview-tile targets the row now brings the FIRST glowing tile (document order = strip order, then arena order)
# into view by itself.
#
# THE BOARD — P1 (you) plays ST-149 and resolves its When Played, leaving the token offer pending. The ONLY tokens are
# two Experience tokens on P4's unit, so the only glowing tile is in the LAST strip — off-screen on a ~1,100px window.
#
# WHAT TO LOOK AT (1,100px wide window, home view as P1):
#   • On arrival the row has scrolled sideways and P4's strip (with its glowing Doctor-style tile) is in view.
#   • Scroll back by hand: the row STAYS where you put it through the next polls — it scrolls once per prompt.
#   • Open P4's tile, pick a token: the NEXT prompt (the destination unit) scrolls to ITS first glowing tile again.
#   • Wide window (1,700px): nothing scrolls; no scrollbar.
#   • A prompt whose first target is already in view does not move the row.
#   • Cross-browser: Chromium, Firefox AND WebKit.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:IBH_053; myLeader2:SHD_011; theirLeader:SHD_007; theirLeader2:SHD_010; myResources:6}
WithSeatOrder: 1234
WithGamePhase: ActionPhase
WithActivePlayer: 1
WithP1Resources: 6
WithP1Hand: [JTL_242]
WithP1GroundArena: [SOR_095:1:0]
WithP2GroundArena: [SOR_046:1:0]
WithP3GroundArena: [SOR_050:1:0]
WithP3Base: SOR_026:0
WithP3Leader:  SHD_014
WithP3Leader2: SHD_015
WithP4GroundArena: [SOR_108:1:0]
WithP4GroundArenaUpgrade: [0:SOR_T01 0:SOR_T01]
WithP4Base: SOR_026:0
WithP4Leader:  TWI_009
WithP4Leader2: TWI_010

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-0

## EXPECT
SEATCOUNT:4
P1HASDECISION
P4GROUNDARENAUNIT:0:UPGRADECOUNT:2
