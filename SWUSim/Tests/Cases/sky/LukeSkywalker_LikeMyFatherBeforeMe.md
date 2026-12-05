# Restore5_IsOnTheUnit
#// SKY_067 Luke — Restore 5 (a printed value keyword).

## GIVEN
CommonSetup: bbw/rrk
WithP1GroundArena: SKY_067:1:0

## EXPECT
P1GROUNDARENAUNIT:0:KEYWORDVALUE:Restore:5

---

# WhenPlayed_InheritJedi_DefeatsANonLeaderUnit
#// "When Played: You may inherit Jedi. If you do, defeat a non-leader unit." Purge Obi-Wan (Jedi) from the discard, then the
#// pick offers every non-leader unit on EITHER side (Luke himself included) and NOT the enemy's deployed leader unit.
#// COVERAGE: offer=pool decline=WhenPlayed_Decline boundary=n/a control=n/a reqboundary=n/a modes=1v1

## GIVEN
CommonSetup: bbw/rrk/{myResources:8;handCardIds:SKY_067;theirLeader:SOR_010:1:1}
P1OnlyActions: true
WithP1Discard: SOR_049
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1PURGEDCOUNT:1
P1PURGEDUNIT:0:CARDID:SOR_049
P1DISCARDCOUNT:0
P1SELECTABLEEXACT:myGroundArena-0&theirGroundArena-0

---

# WhenPlayed_InheritJedi_Payoff_DefeatsTheChosenUnit
## GIVEN
CommonSetup: bbw/rrk/{myResources:8;handCardIds:SKY_067;theirLeader:SOR_010:1:1}
P1OnlyActions: true
WithP1Discard: SOR_049
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENACOUNT:1
P2GROUNDARENAUNIT:0:CARDID:SOR_010
P1GROUNDARENAUNIT:0:CARDID:SKY_067

---

# WhenPlayed_Decline_NothingPurgedNothingDefeated
## GIVEN
CommonSetup: bbw/rrk/{myResources:8;handCardIds:SKY_067}
P1OnlyActions: true
WithP1Discard: SOR_049
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:-

## EXPECT
P1PURGEDCOUNT:0
P1DISCARDCOUNT:1
P2GROUNDARENACOUNT:1

---

# WhenPlayed_ForceButNotJedi_IsNotEligible
#// TRAIT MATCH IS EXACT: Ezra Bridger (SOR_192) is Force but not Jedi, so Inherit Jedi finds nothing → no prompt.

## GIVEN
CommonSetup: bbw/rrk/{myResources:8;handCardIds:SKY_067}
P1OnlyActions: true
WithP1Discard: SOR_192
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1NODECISION
P1PURGEDCOUNT:0
P2GROUNDARENACOUNT:1
