# WhenPlayed_Ground_ExhaustsEveryOtherGroundUnit_BothSides
#// SKY_212 Luke — "When Played: Choose an arena. Exhaust each other unit in that arena." Ground: every OTHER ground unit on EVERY
#// side is exhausted (Luke himself is not "other"; space units are a different arena and stay ready).

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_212}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:0
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Ground

## EXPECT
P1GROUNDARENAUNIT:0:EXHAUSTED
P2GROUNDARENAUNIT:0:EXHAUSTED
P2SPACEARENAUNIT:0:READY

---

# WhenPlayed_Space_ExhaustsOnlySpaceUnits
## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_212}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:0
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Space

## EXPECT
P1GROUNDARENAUNIT:0:READY
P2GROUNDARENAUNIT:0:READY
P2SPACEARENAUNIT:0:EXHAUSTED

---

# RegroupStart_DefeatsLuke
#// "When the regroup phase starts: Defeat this unit." Luke (placed on the board by the fixture, no When Played) is defeated when
#// the action phase ends and the regroup phase starts.

## GIVEN
CommonSetup: yyw/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_212:1:0

## WHEN
- P1>Pass
- P1>ResourcePass
- P2>ResourcePass

## EXPECT
P1GROUNDARENACOUNT:0
P1DISCARDUNIT:0:CARDID:SKY_212
