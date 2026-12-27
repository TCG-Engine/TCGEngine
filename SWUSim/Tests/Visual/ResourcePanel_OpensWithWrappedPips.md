# VISUAL CHECK — ResourcePanel_OpensWithWrappedPips: clicking your resources opens the panel once the pips wrap (Petranaki P-86)
#
# Visual-only schema (Tests/Visual/ is NOT scanned by the regression endpoint). Harness: DevTools/ui-harness/swusim-resource-panel-click-xbrowser.mjs
#
# WHAT TO LOOK AT (2P desktop, 1366x768): your 10 resource pips do not fit beside "10/10 RESOURCES", so they wrap onto the second line.
#   • Click a pip, the number or the word: the RESOURCES panel opens and STAYS open; click it again and it closes.
#   • With the panel open, click the empty board: it closes.

## GIVEN
SkipPreGame: true
P1LeaderBase: JTL_006/SEC_025:6
P2LeaderBase: JTL_012/JTL_024:9
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1Resources: 10
WithP2Resources: 8
WithP1Hand: LOF_091 JTL_096 JTL_102 JTL_125
WithP2Hand: JTL_125 JTL_175
