# Discard_ReturnsASameCostUnitToItsOwnersHand
#// COVERAGE: offer=Offer_PoolIsEverySameCostNonLeaderUnit (both arenas, friendly and enemy, N+1) + the discard pick itself (the whole hand is offered — no pre-filtering by a match)
#//           decline=Decline_NothingDiscardedNothingReturned (and the empty-hand case NoCardInHand_NoPrompt) · "If you do" = DiscardHappensEvenWhenNothingMatches_NothingReturned (the gate is the discard, not the existence of a target)
#//           boundary=Offer_PoolIsEverySameCostNonLeaderUnit (cost N included, N-1 and N+1 excluded — Vanguard c1 / Ezra c3 / Consular c4 around a cost-2 discard) · value-class=DiscardAnEventNotAUnit (the discarded card's TYPE is irrelevant) + LeaderUnit_SameCost_IsNotOffered
#//           scope=EzraHimselfIsLegal (he is "a non-leader unit") · control=Control_StolenUnitReturnsToItsOWNERsHand (owner ≠ controller) · protection=EnemyProtectedUnit_ReturnIsRefused_UnitStays + OwnProtectedUnit_BouncesNormally ("can't be returned by ENEMY card abilities" — via the shared funnel)
#//           reqboundary=Boundary_DiscardAndReturnAcrossRequestBoundaries · modes=2P + TeamSuns_TeammatesUnitIsInThePool ("a non-leader unit" = anyone's) + FFA_FarSeatUnitReturnsToItsOwnersHand
#//           dispatch=N/A (one When Played registry entry; hand/discard/Smuggle plays all fire it) · cost payment=generic play pipeline · TwinSuns "owner's hand" = SEAT of the owner, covered by the FFA section
#// SKY_210 Ezra Bridger - Follow the Light (Ground 3/4, cost 3, Cunning+Heroism, unique, Force/Jedi/New Republic/Spectre) — "When Played: You may discard a card from your hand. If you do, return a non-leader unit that costs
#// the same as the discarded card to its owner's hand." Baseline: P1 plays Ezra (SKY_210), discards SOR_095 (cost 2); P2's SEC_080 (cost 2) is the only cost-2 unit → it returns to P2's hand.

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SOR_095}
P1OnlyActions: true
WithP2GroundArena: SEC_080:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-0

## EXPECT
P1DISCARDCOUNT:1
P2GROUNDARENACOUNT:0
P2HANDCOUNT:1
P2HANDCARD:0:SEC_080
P1GROUNDARENAUNIT:0:CARDID:SKY_210
P1NODECISION

---

# Decline_NothingDiscardedNothingReturned
#// The discard is optional: declining ("-") leaves the card in hand, discards nothing and returns nothing — P2's SEC_080 stays on the board.

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SOR_095}
P1OnlyActions: true
WithP2GroundArena: SEC_080:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:-

## EXPECT
P1HANDCOUNT:1
P1DISCARDCOUNT:0
P2GROUNDARENACOUNT:1
P2HANDCOUNT:0
P1NODECISION

---

# NoCardInHand_NoPrompt
#// Ezra is the only card in hand → nothing to discard, so no prompt at all and nothing returned (P2's SEC_080 stays).

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210}
P1OnlyActions: true
WithP2GroundArena: SEC_080:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1NODECISION
P2GROUNDARENACOUNT:1
P1DISCARDCOUNT:0

---

# DiscardHappensEvenWhenNothingMatches_NothingReturned
#// "If you do" gates the RETURN on the discard, not the other way round: P1 discards SHD_182 Bravado (cost 5) although no cost-5 unit exists. The card IS discarded, nothing returns, no prompt dangles.

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SHD_182}
P1OnlyActions: true
WithP2GroundArena: [SEC_080:1:0 SOR_046:1:0]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-0

## EXPECT
P1DISCARDCOUNT:1
P2GROUNDARENACOUNT:2
P2HANDCOUNT:0
P1NODECISION

---

# Offer_PoolIsEverySameCostNonLeaderUnit
#// OFFER for the return. P1 discards SOR_095 (cost 2). Cost-2 non-leader units: P1's own SOR_095 on board (friendly), P2's SEC_080 and P2's SPACE SOR_237 (both arenas, friendly AND enemy).
#// Excluded around the boundary: SOR_108 Vanguard (cost 1), Ezra himself (cost 3), SOR_046 (cost 4).

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SOR_095}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: [SEC_080:1:0 SOR_108:1:0 SOR_046:1:0]
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-0

## EXPECT
P1SELECTABLEEXACT:myGroundArena-0&theirGroundArena-0&theirSpaceArena-0

---

# Offer_TheWholeHandIsDiscardable
#// OFFER for the discard: with Ezra played, P1's hand is SOR_095 and SOR_073 — BOTH are offered, regardless of whether a same-cost unit exists for either (P2 has only a cost-2 SEC_080 and a cost-1 SOR_108).

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SOR_095,SOR_073}
P1OnlyActions: true
WithP2GroundArena: [SEC_080:1:0 SOR_108:1:0]

## WHEN
- P1>PlayHand:0

## EXPECT
P1SELECTABLEEXACT:myHand-0&myHand-1

---

# SecondHandCardDrivesTheCost
#// The cost comes from the card actually DISCARDED, not the first card in hand: P1 discards the second card (SOR_073, cost 1) and only P2's cost-1 SOR_108 returns; the cost-2 SEC_080 stays and SOR_095 stays in hand.

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SOR_095,SOR_073}
P1OnlyActions: true
WithP2GroundArena: [SEC_080:1:0 SOR_108:1:0]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-1

## EXPECT
P2GROUNDARENACOUNT:1
P2GROUNDARENAUNIT:0:CARDID:SEC_080
P2HANDCARD:0:SOR_108
P1HANDCOUNT:1
P1HANDCARD:0:SOR_095
P1DISCARDCOUNT:1

---

# LeaderUnit_SameCost_IsNotOffered
#// "A NON-LEADER unit": P1's deployed Luke (SOR_005, cost 6) matches a discarded cost-6 card (SOR_224 Change of Heart) but is a leader unit and is excluded; P2's SKY_149 and SKY_154 (both cost 6) are the pool.

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SOR_224;myLeader:SOR_005:1:1:1}
P1OnlyActions: true
WithP2GroundArena: [SKY_149:1:0 SKY_154:1:0]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-0

## EXPECT
P1SELECTABLEEXACT:theirGroundArena-0&theirGroundArena-1

---

# DiscardAnEventNotAUnit_CostIsWhatMatters
#// The discarded card's TYPE is irrelevant, only its cost: P1 discards SOR_073 Moment of Peace (an EVENT, cost 1) and P2's SOR_108 Vanguard Infantry (cost 1) returns to P2's hand.

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SOR_073}
P1OnlyActions: true
WithP2GroundArena: [SOR_108:1:0 SEC_080:1:0]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-0

## EXPECT
P1DISCARDCOUNT:1
P2GROUNDARENACOUNT:1
P2GROUNDARENAUNIT:0:CARDID:SEC_080
P2HANDCARD:0:SOR_108

---

# EzraHimselfIsLegal_ReturnsToHisOwnersHand
#// Ezra is "a non-leader unit" like any other: P1 discards SOR_063 (cost 3) and the only cost-3 unit is EZRA (cost 3), who returns to P1's hand. (The discard and the return both happen.)

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SOR_063}
P1OnlyActions: true

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-0

## EXPECT
P1GROUNDARENACOUNT:0
P1DISCARDCOUNT:1
P1HANDCOUNT:1
P1HANDCARD:0:SKY_210

---

# Control_StolenUnitReturnsToItsOWNERsHand
#// "To ITS OWNER's hand": P2 owns this SEC_080 but P1 controls it (it sits in P1's arena). Discarding a cost-2 card returns it to P2's hand — not P1's.

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SOR_095}
P1OnlyActions: true
WithP1GroundArenaControlled: SEC_080:2

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-0

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SKY_210
P2HANDCOUNT:1
P2HANDCARD:0:SEC_080
P1HANDCOUNT:0

---

# EnemyProtectedUnit_ReturnIsRefused_UnitStays
#// JTL_103 Chewbacca (cost 5) "can't be defeated or returned to hand by enemy card abilities". P1 discards SHD_182 Bravado (cost 5); Chewbacca is the only cost-5 unit, so the return auto-picks him — and the
#// shared bounce funnel REFUSES it: he stays on P2's board, P2's hand stays empty. (The discard itself still happened.)

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SHD_182}
P1OnlyActions: true
WithP2GroundArena: JTL_103:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-0

## EXPECT
P1DISCARDCOUNT:1
P2GROUNDARENACOUNT:1
P2GROUNDARENAUNIT:0:CARDID:JTL_103
P2HANDCOUNT:0

---

# OwnProtectedUnit_BouncesNormally
#// The protection is against ENEMY abilities only: the same Chewbacca under P1's own control returns to P1's hand when Ezra's return picks him.

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SHD_182}
P1OnlyActions: true
WithP1GroundArena: JTL_103:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-0

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SKY_210
P1HANDCARD:0:JTL_103
---

# Boundary_DiscardAndReturnAcrossRequestBoundaries
#// Every pick survives a fresh process: after the play, after the discard answer (two cost-2 enemy units pending: SEC_080 and SOR_237 space), the target answer still returns exactly the chosen one.

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SOR_095}
P1OnlyActions: true
WithP2GroundArena: SEC_080:1:0
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>PlayHand:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:myHand-0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:theirSpaceArena-0

## EXPECT
P2SPACEARENACOUNT:0
P2GROUNDARENACOUNT:1
P2HANDCARD:0:SOR_237

---

# TeamSuns_TeammatesUnitIsInThePool
#// "A non-leader unit" is anyone's: in Team Suns the TEAMMATE's cost-2 unit (seat 3's SEC_080) is a legal return alongside the opponent's (seat 2's SOR_095).

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SOR_095}
SkipPreGame: true
WithTeams: true
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP2GroundArena: SOR_095:1:0
WithP3GroundArena: SEC_080:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-0

## EXPECT
SEATCOUNT:4
P1SELECTABLEEXACT:p2GroundArena-0&p3GroundArena-0

---

# FFA_FarSeatUnitReturnsToItsOwnersHand
#// "Its OWNER's hand" in a four-seat game: seat 4's cost-2 SEC_080 is the only match; it returns to SEAT 4's hand (not seat 2's or P1's).

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_210,SOR_095}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP4GroundArena: SEC_080:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-0

## EXPECT
SEATCOUNT:4
P4GROUNDARENACOUNT:0
P4HANDCOUNT:1
P4HANDCARD:0:SEC_080
P2HANDCOUNT:0
