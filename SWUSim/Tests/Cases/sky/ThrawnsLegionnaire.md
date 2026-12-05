# WhenDefeated_InheritTrooper_PurgesAnotherAndReturnsThisToHand
#// SKY_044 — "When Defeated: You may inherit Trooper (purge another Trooper card from your discard pile). If you do, return this
#// unit from your discard pile to your hand." P2's Consular Security Force defeats it; the Marine (idx 0) is the OTHER Trooper.

## GIVEN
CommonSetup: bbk/rrk
WithActivePlayer: 2
WithP1GroundArena: SKY_044:1:0
WithP1Discard: SOR_095
WithP2GroundArena: SOR_046:1:0

## WHEN
- P2>AttackGroundArena:0:0
- P1>Pass
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1PURGEDCOUNT:1
P1PURGEDUNIT:0:CARDID:SOR_095
P1HANDCOUNT:1
P1HANDCARD:0:SKY_044
P1DISCARDCOUNT:0

---

# WhenDefeated_PoolExcludesTheLegionnaireItself
#// REVIEW FOCUS 5 — "ANOTHER Trooper": the Legionnaire is itself a Trooper and is already in the discard pile (idx 1) when
#// this resolves; only the OTHER Trooper (idx 0) is offered.

## GIVEN
CommonSetup: bbk/rrk
WithActivePlayer: 2
WithP1GroundArena: SKY_044:1:0
WithP1Discard: SOR_095
WithP2GroundArena: SOR_046:1:0

## WHEN
- P2>AttackGroundArena:0:0
- P1>Pass

## EXPECT
P1SELECTABLEEXACT:myDiscard-0

---

# WhenDefeated_OnlySelfInDiscard_NoPrompt
#// REVIEW FOCUS 5 — nothing else to purge → no prompt and it is NOT returned (the payoff needs the purge).

## GIVEN
CommonSetup: bbk/rrk
WithActivePlayer: 2
WithP1GroundArena: SKY_044:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P2>AttackGroundArena:0:0
- P1>Pass

## EXPECT
P1NODECISION
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:SKY_044
P1HANDCOUNT:0
P1PURGEDCOUNT:0

---

# WhenDefeated_OtherDiscardCardIsNotATrooper_NoPrompt
## GIVEN
CommonSetup: bbk/rrk
WithActivePlayer: 2
WithP1GroundArena: SKY_044:1:0
WithP1Discard: SOR_207
WithP2GroundArena: SOR_046:1:0

## WHEN
- P2>AttackGroundArena:0:0
- P1>Pass

## EXPECT
P1NODECISION
P1DISCARDCOUNT:2
P1HANDCOUNT:0

---

# WhenDefeated_Decline_StaysInTheDiscardPile
## GIVEN
CommonSetup: bbk/rrk
WithActivePlayer: 2
WithP1GroundArena: SKY_044:1:0
WithP1Discard: SOR_095
WithP2GroundArena: SOR_046:1:0

## WHEN
- P2>AttackGroundArena:0:0
- P1>Pass
- P1>AnswerDecision:-

## EXPECT
P1PURGEDCOUNT:0
P1DISCARDCOUNT:2
P1HANDCOUNT:0

---

# WhenDefeated_ThisCardIsTheLatestEntry_NotAnEarlierCopy
#// A SECOND Legionnaire already sitting in the discard pile is a different card: the one that returns to hand is the copy that
#// JUST died (the last entry), and the earlier copy — also a Trooper, so itself a legal purge — stays unless it is the pick.

## GIVEN
CommonSetup: bbk/rrk
WithActivePlayer: 2
WithP1GroundArena: SKY_044:1:0
WithP1Discard: [SKY_044 SOR_095]
WithP2GroundArena: SOR_046:1:0

## WHEN
- P2>AttackGroundArena:0:0
- P1>Pass
- P1>AnswerDecision:myDiscard-1

## EXPECT
P1PURGEDUNIT:0:CARDID:SOR_095
P1HANDCARD:0:SKY_044
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:SKY_044

---

# WhenDefeated_TwoCopiesDieTogether_EachFindsItsOwnDiscardEntry
#// FINAL REVIEW #1 — two Legionnaires defeated by ONE effect (Superlaser Blast) while two other Troopers sit in the discard. Each
#// copy's When Defeated must find ITS OWN entry (never a frozen raw index, which collides between the two copies and goes stale
#// across a request boundary): both Legionnaires end in hand and both Troopers are purged.

## GIVEN
CommonSetup: bbk/bbk/{theirResources:8;theirhandCardIds:SOR_043}
WithActivePlayer: 2
P2OnlyActions: true
WithP1GroundArena: [SKY_044:1:0 SKY_044:1:0]
WithP1Discard: [SOR_095 SEC_080]

## WHEN
- P2>PlayHand:0
- P1>Pass
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:myDiscard-1

## EXPECT
P1PURGEDCOUNT:2
P1HANDCOUNT:2
P1DISCARDCOUNT:0
