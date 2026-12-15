# AttackEnds_PurgeAny_GivesExperience
#// COVERAGE: attack-end clause: positive=this section · decline=AttackEnds_Decline · no valid target=NoDiscardAnywhere_NoPrompt · offer=Offer_PoolIsEveryDiscardPile (N+1, both seats)
#//           dead unit=AttackEnds_DeadAttacker_PurgeStillOffered (CR 16.c) · own attack paths=AmbushAttack_AttackEnds · negative=AnotherUnitAttacks_OshaStaysSilent
#//           defense-end clause (the window the Advantage token's "attack or defense ends" uses; ruling 07/21/2026: same time as combat damage): positive=DefenseEnds_SurvivingDefender
#//           dead defender=DefenseEnds_DeadDefender_PurgeStillOffered · negative=BaseAttacked_NoDefenseEnd + AnotherUnitDefends_OshaStaysSilent
#//           purge = ANY discard pile: PurgeOpponentsCard_GoesToItsOwnersPurgedZone + modes=TeamSuns_PoolIncludesTeammateAndOpponents / FFA_FarSeatDiscardOffered
#//           control=Control_StolenOsha_ControllerResolves · reqboundary=Boundary_DefenseEndSurvivesARequestBoundary · Ambush = printed keyword (generated), exercised by AmbushAttack_AttackEnds
#// SKY_257 Osha (Ground 4/3, cost 4, Heroism, Force) — "Ambush / When Attack or Defense Ends: You may purge a card from a discard pile. If you do, give an Experience token to this unit."
#// Osha attacks P2's empty-board base and survives; P1 has Battlefield Marine in discard and P2 has a Death Star Stormtrooper in theirs. Purge P1's own card → one purged, Osha gets Experience (5/4).

## GIVEN
CommonSetup: yyw/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_257:1:0
WithP1Discard: SOR_095
WithP2Discard: SOR_128

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myDiscard-0

## EXPECT
P2BASEDMG:4
P1PURGEDCOUNT:1
P1PURGEDUNIT:0:CARDID:SOR_095
P1DISCARDCOUNT:0
P2DISCARDCOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1GROUNDARENAUNIT:0:POWER:5
P1NODECISION

---

# Offer_PoolIsEveryDiscardPile
#// OFFER cell (N+1): "a discard pile" is ANY pile — P1's two cards and P2's one are all offered (nothing else). Left pending.

## GIVEN
CommonSetup: yyw/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_257:1:0
WithP1Discard: [SOR_095 SOR_046]
WithP2Discard: SOR_128

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1HASDECISION
P1SELECTABLEEXACT:myDiscard-0&myDiscard-1&theirDiscard-0

---

# PurgeOpponentsCard_GoesToItsOwnersPurgedZone
#// Purging the OPPONENT's card: it is removed from P2's discard into P2's Purged zone (the card's owner's), P1's pile is untouched, and Osha still gets her Experience.

## GIVEN
CommonSetup: yyw/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_257:1:0
WithP1Discard: SOR_095
WithP2Discard: SOR_128

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:theirDiscard-0

## EXPECT
P2PURGEDCOUNT:1
P2PURGEDUNIT:0:CARDID:SOR_128
P2DISCARDCOUNT:0
P1PURGEDCOUNT:0
P1DISCARDCOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1

---

# AttackEnds_Decline
#// Declined ("-"): nothing is purged and Osha gets no Experience.

## GIVEN
CommonSetup: yyw/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_257:1:0
WithP1Discard: SOR_095
WithP2Discard: SOR_128

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:-

## EXPECT
P2BASEDMG:4
P1PURGEDCOUNT:0
P2PURGEDCOUNT:0
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1NODECISION

---

# NoDiscardAnywhere_NoPrompt
#// Both discard piles are empty: nothing to purge, so no prompt — the attack just resolves.

## GIVEN
CommonSetup: yyw/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_257:1:0

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P2BASEDMG:4
P1PURGEDCOUNT:0
P1NODECISION

---

# AttackEnds_DeadAttacker_PurgeStillOffered
#// CR 16.c: a "When Attack Ends" ability still triggers when its unit is defeated by combat damage. Osha (4/3) attacks P2's 3/1 and dies to the 3 counter-damage; the purge is STILL offered (it can deny the opponent a discard card), and with Osha gone no Experience lands.

## GIVEN
CommonSetup: yyw/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_257:1:0
WithP1Discard: SOR_095
WithP2GroundArena: SOR_128:1:0
WithP2Discard: SOR_046

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:theirDiscard-0

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENACOUNT:0
P2PURGEDCOUNT:1
P2PURGEDUNIT:0:CARDID:SOR_046
P1NODECISION

---

# AmbushAttack_AttackEnds
#// Ambush path (the printed keyword): P1 plays Osha, her Ambush attacks P2's Leia (2/2), Osha survives (takes 2 of 3 HP) and her attack ends — the purge is offered and, taken, gives her an Experience token.

## GIVEN
CommonSetup: yyw/rrk/{myResources:8;handCardIds:SKY_257}
P1OnlyActions: true
WithP1Discard: SOR_095
WithP2GroundArena: SOR_189:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:YES
- P1>AnswerDecision:myDiscard-0

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:0:CARDID:SKY_257
P1GROUNDARENAUNIT:0:DAMAGE:2
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1PURGEDCOUNT:1

---

# AnotherUnitAttacks_OshaStaysSilent
#// "When ATTACK ends" is the attack of the unit carrying it: another friendly unit attacking (Osha idle) raises no purge offer.

## GIVEN
CommonSetup: yyw/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_257:1:0
WithP1GroundArena: SEC_080:1:0
WithP1Discard: SOR_095

## WHEN
- P1>AttackGroundArena:1:BASE

## EXPECT
P2BASEDMG:3
P1PURGEDCOUNT:0
P1NODECISION

---

# DefenseEnds_SurvivingDefender
#// The defense-end window: P2's Leia (2/2) attacks Osha (4/3). Leia dies, Osha survives on 2 damage and her DEFENSE ends — the purge is offered to P1 (her controller) and, taken, gives her an Experience token (5/4).

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 2
WithP1GroundArena: SKY_257:1:0
WithP1Discard: SOR_095
WithP2GroundArena: SOR_189:1:0

## WHEN
- P2>AttackGroundArena:0:0
- P1>Pass
- P1>AnswerDecision:myDiscard-0

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:0:DAMAGE:2
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1PURGEDCOUNT:1

---

# DefenseEnds_DeadDefender_PurgeStillOffered
#// Same timing as combat damage (ruling 07/21/2026): Osha dies defending (P2's 3/1 deals her 3 of 3 HP) and her "When Defense Ends" STILL triggers — the purge is offered to her controller, and with Osha gone no Experience lands.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 2
WithP1GroundArena: SKY_257:1:0
WithP1Discard: SOR_095
WithP2GroundArena: SOR_128:1:0

## WHEN
- P2>AttackGroundArena:0:0
- P1>Pass
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1GROUNDARENACOUNT:0
P2GROUNDARENACOUNT:0
P1PURGEDCOUNT:1
P1NODECISION

---

# BaseAttacked_NoDefenseEnd
#// A base has no "defense": P2 attacks P1's BASE while Osha stands idle — no purge offer.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 2
WithP1GroundArena: SKY_257:1:0
WithP1Discard: SOR_095
WithP2GroundArena: SOR_128:1:0

## WHEN
- P2>AttackGroundArena:0:BASE
- P1>Pass

## EXPECT
P1BASEDMG:3
P1PURGEDCOUNT:0
P1NODECISION

---

# AnotherUnitDefends_OshaStaysSilent
#// "Defense ends" is Osha's own defense: when a different friendly unit (SOR_046) is the defender, Osha raises no offer.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 2
WithP1GroundArena: SOR_046:1:0
WithP1GroundArena: SKY_257:1:0
WithP1Discard: SOR_095
WithP2GroundArena: SOR_128:1:0

## WHEN
- P2>AttackGroundArena:0:0
- P1>Pass

## EXPECT
P1PURGEDCOUNT:0
P1NODECISION

---

# Control_StolenOsha_ControllerResolves
#// Control change: P2 owns this Osha, P1 controls her. P1 (the controller) resolves the purge and the Experience lands on her; the token is P1's.

## GIVEN
CommonSetup: yyw/rrk
P1OnlyActions: true
WithP1GroundArenaControlled: SKY_257:2
WithP1Discard: SOR_095

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1PURGEDCOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1NODECISION

---

# Boundary_DefenseEndSurvivesARequestBoundary
#// A fresh process between the defense ending and the answer: the pending purge offer is intact and still gives the same unit its Experience.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 2
WithP1GroundArena: SKY_257:1:0
WithP1Discard: SOR_095
WithP2GroundArena: SOR_189:1:0

## WHEN
- P2>AttackGroundArena:0:0
- P1>Pass
- P1>SimulateRequestBoundary
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1PURGEDCOUNT:1

---

# TeamSuns_PoolIncludesTeammateAndOpponents
#// "A discard pile" = ANY pile: in Team Suns the pool is P1's, the teammate's (seat 3) AND both opponents'. Osha attacks seat 2's empty-board base; every seat has one card.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SKY_257:1:0
WithP1Discard: SOR_095
WithP2Discard: SOR_128
WithP3Discard: SOR_046
WithP4Discard: SOR_037

## WHEN
- P1>AttackGroundArena:0:P2B

## EXPECT
SEATCOUNT:4
P1SELECTABLEEXACT:myDiscard-0&p2Discard-0&p3Discard-0&p4Discard-0

---

# FFA_FarSeatDiscardCardPurgedToItsOwner
#// Every-player-for-themselves: the far seat's discard is purgeable too; the card goes to ITS OWNER's (seat 4's) Purged zone.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SKY_257:1:0
WithP4Discard: SOR_037

## WHEN
- P1>AttackGroundArena:0:P2B
- P1>AnswerDecision:p4Discard-0

## EXPECT
SEATCOUNT:4
P4PURGEDCOUNT:1
P4PURGEDUNIT:0:CARDID:SOR_037
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1

---

# DefenseEnds_ActivePlayerAttacksOsha
#// The other direction: the ACTIVE player (P1) attacks P2's Osha with Leia (2/2). Osha survives (2 of 3 HP), her defense ends, and P2 — the defender's controller, not the active player — gets the purge offer from its own pile.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: SOR_189:1:0
WithP2GroundArena: SKY_257:1:0
WithP2Discard: SOR_128

## WHEN
- P1>AttackGroundArena:0:0
- P2>Pass
- P2>AnswerDecision:myDiscard-0

## EXPECT
P1GROUNDARENACOUNT:0
P2GROUNDARENAUNIT:0:DAMAGE:2
P2GROUNDARENAUNIT:0:UPGRADECOUNT:1
P2PURGEDCOUNT:1

---

# DefenseEnds_ActivePlayerAttacksOsha_P1OnlyActions
#// HANG REGRESSION: the same fixture under P1OnlyActions (the opponent auto-passes). A lone defense-end trigger owned by the NON-active seat used to route through the entry-trigger flush, which queued the active player's turn-resume on the foreign queue and spun forever once that seat had an optional pick pending.
#// The other direction: the ACTIVE player (P1) attacks P2's Osha with Leia (2/2). Osha survives (2 of 3 HP), her defense ends, and P2 — the defender's controller, not the active player — gets the purge offer from its own pile.

## GIVEN
CommonSetup: yyw/rrk
P1OnlyActions: true
WithP1GroundArena: SOR_189:1:0
WithP2GroundArena: SKY_257:1:0
WithP2Discard: SOR_128

## WHEN
- P1>AttackGroundArena:0:0
- P2>Pass
- P2>AnswerDecision:myDiscard-0

## EXPECT
P1GROUNDARENACOUNT:0
P2GROUNDARENAUNIT:0:DAMAGE:2
P2GROUNDARENAUNIT:0:UPGRADECOUNT:1
P2PURGEDCOUNT:1

---

# DefenseEnds_OshaWithoutAbilities_NoTrigger
#// A defender that has LOST ALL ABILITIES fires nothing: P1's Force Lightning (SOR_138 — "a unit loses all abilities for this phase") blanks Osha, then P1's Leia attacks her. Osha survives on 2 damage, but there is no purge offer and no Experience.

## GIVEN
CommonSetup: yyw/rrk/{myResources:8;handCardIds:SOR_138}
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: SOR_189:1:0
WithP2GroundArena: SKY_257:1:0
WithP2Discard: SOR_128

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirGroundArena-0
- P2>Pass
- P1>AttackGroundArena:0:0
- P2>Pass

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:2
P2GROUNDARENAUNIT:0:UPGRADECOUNT:0
P2PURGEDCOUNT:0
P2NODECISION

---

# MaulTwoDefenders_OshaIsTheSecondDefender
#// Two-defender path (TWI_135 Darth Maul 5/6): P2's Leia (2/2) and Osha (4/3) BOTH defend; both die to Maul's 5 each (and Maul dies to the 6 counter-damage). Osha's "When Defense Ends" still triggers for her controller P2 — the purge is offered from P2's own pile.

## GIVEN
CommonSetup: rrk/ggw/{}
P1OnlyActions: true
WithP1GroundArena: TWI_135:1:0
WithP2GroundArena: [SOR_189:1:0 SKY_257:1:0]
WithP2Discard: SOR_128

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:Units
- P1>AnswerDecision:theirGroundArena-0&theirGroundArena-1
- P2>Pass
- P2>AnswerDecision:myDiscard-0

## EXPECT
P2GROUNDARENACOUNT:0
P2PURGEDCOUNT:1
P2PURGEDUNIT:0:CARDID:SOR_128
