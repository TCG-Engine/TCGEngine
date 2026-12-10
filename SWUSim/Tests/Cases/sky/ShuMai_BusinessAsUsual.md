# InheritOnce_ThenDecline_ReadiesOneResource
#// COVERAGE: offer=Offer_PoolIsOwnSeparatistCardsOnly (N+1: two legal, a non-Separatist and the opponent's Separatist excluded) · decline=this section (accept once, then "-") + Decline_FirstOffer_NothingHappens
#//           quantity=InheritTwice_ReadiesTwo (3 exhausted resources, 2 Separatists: readies exactly 2 — not 1, not 3) + any-number loop=AcceptUntilThePoolIsEmpty / Loop_StopsWhenNoResourceIsLeftToReady
#//           no valid target=NoSeparatistInDiscard_NoPrompt + NoExhaustedResource_NoPrompt (house rule: an optional purge that can ready nothing is not offered — Asajj's precedent)
#//           negative=AnotherUnitAttacks_ShuMaiStaysSilent (On Attack is the attacker's own) · control=Control_StolenShuMai_UsesTheControllersDiscardAndResources
#//           reqboundary=Boundary_LoopSurvivesARequestBoundary · modes=2P only ("your discard / a resource" — self-only wording, no player reference to fan out)
#//           dispatch=On Attack (one path; any attack — base or unit — fires it)
#// SKY_194 Shu Mai (Ground 2/4, cost 2, Cunning+Villainy, Separatist/Official) — "On Attack: You may inherit Separatist any number of times. For each card inherited this way, ready a resource."
#// Shu Mai attacks P2's empty-board base; P1 has TWO Separatists in the discard (idx 0 and 2, a non-Separatist between them) and 3 exhausted resources.
#// Accept idx 0 → one resource readied; the next offer is declined — one card purged, one resource readied.

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_194:1:0
WithP1Discard: [TWI_180 SOR_095 TWI_229]
WithP1Resources: 3:SOR_095:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:-

## EXPECT
P2BASEDMG:2
P1PURGEDCOUNT:1
P1PURGEDUNIT:0:CARDID:TWI_180
P1DISCARDCOUNT:2
P1RESAVAILABLE:1
P1NODECISION

---

# Offer_PoolIsOwnSeparatistCardsOnly
#// OFFER cell: P1's discard = [Separatist, non-Separatist, Separatist]; P2's discard holds a Separatist too. Only P1's idx 0 and 2 are offered. Left pending.

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_194:1:0
WithP1Discard: [TWI_180 SOR_095 TWI_229]
WithP2Discard: TWI_031
WithP1Resources: 3:SOR_095:0

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1HASDECISION
P1SELECTABLEEXACT:myDiscard-0&myDiscard-2

---

# InheritTwice_ReadiesTwo
#// (Within one request a purged entry stays a tombstone, so the second offer is myDiscard-1; after a request boundary it would be myDiscard-0 — see the Boundary section.)
#// Quantity: "any number of times" with 3 exhausted resources and exactly 2 Separatists — accept both: 2 cards purged, exactly 2 resources readied, and no third offer (the pool is empty).

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_194:1:0
WithP1Discard: [TWI_180 TWI_229]
WithP1Resources: 3:SOR_095:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:myDiscard-1

## EXPECT
P1PURGEDCOUNT:2
P1DISCARDCOUNT:0
P1RESAVAILABLE:2
P1NODECISION

---

# Loop_StopsWhenNoResourceIsLeftToReady
#// Boundary of the loop: ONE exhausted resource but three Separatists. The first inherit readies it; with nothing left to ready the second offer is not made — one card purged, two stay in the discard, no prompt.

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_194:1:0
WithP1Discard: [TWI_180 TWI_229 TWI_031]
WithP1Resources: 1:SOR_095:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1PURGEDCOUNT:1
P1DISCARDCOUNT:2
P1RESAVAILABLE:1
P1NODECISION

---

# Decline_FirstOffer_NothingHappens
#// Declining the very first offer purges nothing and readies nothing; the discard is intact.

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_194:1:0
WithP1Discard: [TWI_180 TWI_229]
WithP1Resources: 2:SOR_095:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:-

## EXPECT
P2BASEDMG:2
P1PURGEDCOUNT:0
P1DISCARDCOUNT:2
P1RESAVAILABLE:0
P1NODECISION

---

# NoSeparatistInDiscard_NoPrompt
#// The only discard card is a non-Separatist: nothing to inherit, no prompt, the attack just resolves.

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_194:1:0
WithP1Discard: SOR_095
WithP1Resources: 2:SOR_095:0

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P2BASEDMG:2
P1PURGEDCOUNT:0
P1RESAVAILABLE:0
P1NODECISION

---

# NoExhaustedResource_NoPrompt
#// All resources already ready: the inherit could only purge for nothing, so it is not offered (Asajj's precedent) — the discard is untouched.

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_194:1:0
WithP1Discard: [TWI_180 TWI_229]
WithP1Resources: 2:SOR_095:1

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P2BASEDMG:2
P1PURGEDCOUNT:0
P1DISCARDCOUNT:2
P1NODECISION

---

# AnotherUnitAttacks_ShuMaiStaysSilent
#// "On Attack" is Shu Mai's OWN attack: a different friendly unit attacking (Shu Mai idle) raises no inherit offer.

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_194:1:0
WithP1GroundArena: SEC_080:1:0
WithP1Discard: [TWI_180 TWI_229]
WithP1Resources: 2:SOR_095:0

## WHEN
- P1>AttackGroundArena:1:BASE

## EXPECT
P2BASEDMG:3
P1PURGEDCOUNT:0
P1NODECISION

---

# Control_StolenShuMai_UsesTheControllersDiscardAndResources
#// Control change: P2 owns this Shu Mai, P1 controls her. "Your discard" / "a resource" are the CONTROLLER's: P1's Separatist is purged and P1's resource readied (P2's discard and resources are untouched).

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArenaControlled: SKY_194:2
WithP1Discard: TWI_180
WithP2Discard: TWI_229
WithP1Resources: 2:SOR_095:0
WithP2Resources: 2:SOR_095:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1PURGEDCOUNT:1
P2PURGEDCOUNT:0
P2DISCARDCOUNT:1
P1RESAVAILABLE:1
P2RESAVAILABLE:0
P1NODECISION

---

# Boundary_LoopSurvivesARequestBoundary
#// A fresh process after the first accept AND again before the second answer: the loop's next offer still exists and the second inherit still readies — final state 2 purged, 2 readied.

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_194:1:0
WithP1Discard: [TWI_180 TWI_229]
WithP1Resources: 3:SOR_095:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myDiscard-0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:myDiscard-0
- P1>SimulateRequestBoundary

## EXPECT
P1PURGEDCOUNT:2
P1RESAVAILABLE:2
P1NODECISION
