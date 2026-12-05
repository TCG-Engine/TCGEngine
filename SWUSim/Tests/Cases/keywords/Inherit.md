# Inherit_Accept_PurgesThePickedCardAndRunsThePayoff
#// INHERIT <trait> (SKY, spec 2026-12-05): "you may purge a <trait> card from your discard pile. If you do, <payoff>".
#// Exercised through SKY_215 Leia (inherit Force → return a non-leader unit to its owner's hand). The pick is a raw discard
#// index (`myDiscard-N`); the Trooper at index 0 is NOT a Force card, so it is not offered and stays put.
#// COVERAGE: offer=pool decline=Inherit_Decline boundary=n/a control=n/a reqboundary=n/a modes=1v1

## GIVEN
CommonSetup: yyw/rrk/{myResources:5;handCardIds:SKY_215}
P1OnlyActions: true
WithP1Discard: [SOR_095 SOR_192]
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-1
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:SOR_095
P1PURGEDCOUNT:1
P1PURGEDUNIT:0:CARDID:SOR_192
P2GROUNDARENACOUNT:0
LOGCONTAINS:purges

---

# Inherit_OfferedPool_IsOnlyOwnDiscardCardsWithTheTrait
#// The offered pool is exactly the player's OWN discard entries carrying the trait — the non-Force Trooper (idx 0) and the
#// OPPONENT's Force card are absent. (SELECTABLEEXACT is the only way to prove a card is NOT offered.)

## GIVEN
CommonSetup: yyw/rrk/{myResources:5;handCardIds:SKY_215}
P1OnlyActions: true
WithP1Discard: [SOR_095 SOR_192 SOR_131]
WithP2Discard: SOR_061

## WHEN
- P1>PlayHand:0

## EXPECT
P1SELECTABLEEXACT:myDiscard-1&myDiscard-2

---

# Inherit_Decline_NoPurgeNoPayoff
#// Declining ("-") purges nothing and the "If you do" payoff does not happen: the enemy unit stays put.

## GIVEN
CommonSetup: yyw/rrk/{myResources:5;handCardIds:SKY_215}
P1OnlyActions: true
WithP1Discard: [SOR_095 SOR_192]
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:-

## EXPECT
P1PURGEDCOUNT:0
P1DISCARDCOUNT:2
P2GROUNDARENACOUNT:1
P1NODECISION

---

# Inherit_NoCardWithTheTrait_NoPromptNoPayoff
#// Nothing in the discard carries the trait → no prompt at all (the offer is skipped, not shown empty) and no payoff.

## GIVEN
CommonSetup: yyw/rrk/{myResources:5;handCardIds:SKY_215}
P1OnlyActions: true
WithP1Discard: SOR_095
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1NODECISION
P1PURGEDCOUNT:0
P1DISCARDCOUNT:1
P2GROUNDARENACOUNT:1

---

# Inherit_OpponentsDiscardIsNotYours
#// "your discard pile": a Force card only in the OPPONENT's discard offers nothing.

## GIVEN
CommonSetup: yyw/rrk/{myResources:5;handCardIds:SKY_215}
P1OnlyActions: true
WithP2Discard: SOR_061
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1NODECISION
P2PURGEDCOUNT:0
P2DISCARDCOUNT:1
P2GROUNDARENACOUNT:1
