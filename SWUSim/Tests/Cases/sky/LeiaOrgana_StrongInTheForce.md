# WhenPlayed_InheritForce_ReturnsAnEnemyUnitToItsOwnersHand
#// SKY_215 Leia — "When Played: You may inherit Force (purge another Force card from your discard pile). If you do, return a
#// non-leader unit to its owner's hand." The bounced ENEMY unit goes to ITS owner's hand, not P1's.

## GIVEN
CommonSetup: yyw/rrk/{myResources:5;handCardIds:SKY_215}
P1OnlyActions: true
WithP1Discard: SOR_061
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P1PURGEDUNIT:0:CARDID:SOR_061
P2GROUNDARENACOUNT:0
P2HANDCOUNT:1
P1HANDCOUNT:0

---

# WhenPlayed_InheritForce_PayoffPool_NonLeaderUnitsOnlyIncludingLeiaHerself
#// The payoff pool is every non-leader unit on either side — Leia herself included, the enemy's deployed leader unit excluded.

## GIVEN
CommonSetup: yyw/rrk/{myResources:5;handCardIds:SKY_215;theirLeader:SOR_010:1:1}
P1OnlyActions: true
WithP1Discard: SOR_061
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1SELECTABLEEXACT:myGroundArena-0&theirGroundArena-0

---

# WhenPlayed_InheritForce_CanReturnLeiaHerself
## GIVEN
CommonSetup: yyw/rrk/{myResources:5;handCardIds:SKY_215}
P1OnlyActions: true
WithP1Discard: SOR_061
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1GROUNDARENACOUNT:0
P1HANDCOUNT:1
P2GROUNDARENACOUNT:1

---

# TwinSuns_FarSeatUnitCanBeReturned
#// Twin Suns: the payoff pool spans every seat — a seat-3 unit goes back to ITS owner's (seat 3's) hand.

## GIVEN
CommonSetup3P: yyw/rrk/rrk
SkipPreGame: true
WithActivePlayer: 1
WithP1Resources: 5
WithP1Hand: SKY_215
WithP1Discard: SOR_061
WithP3GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:p3GroundArena-0

## EXPECT
P3GROUNDARENACOUNT:0
P3HANDCOUNT:1
