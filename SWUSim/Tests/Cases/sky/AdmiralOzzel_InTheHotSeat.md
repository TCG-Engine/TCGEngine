# WhenDefeated_ExhaustsAnEnemyUnit
#// COVERAGE: offer=Offer_PoolIsEnemyUnitsOnly_EitherArena (N+1) · decline=N/A (structural: "Exhaust an enemy unit" is mandatory — no "may"; the no-target case is NoEnemyUnits_NoPromptNoEffect)
#//           dispatch=WhenDefeated_ByCombat (here) + WhenDefeated_ByBolsterDefeat_RouteTwo (the unit defeats ITSELF for Bolster — a real defeat, so the ability fires) · boundary=N/A (no numeric threshold)
#//           protection=ProtectedUnit_ExhaustIsRefused (can't be exhausted by enemy card abilities) · control=Control_StolenOzzel_ControllerResolves (When Defeated resolves for whoever controls him when he dies)
#//           reqboundary=Boundary_PickSurvivesARequestBoundary · modes=2P + TeamSuns_TeammatesUnitIsNotEnemy ("enemy") + FFA_FarSeatUnitIsEnemy · bolster=Printed_Bolster1_IsOnTheUnit (the keyword is built and covered by keywords/Bolster.md)
#// SKY_195 Admiral Ozzel - In The Hot Seat (Ground 4/3, cost 3, Cunning+Villainy, unique, Imperial/Official) — "Bolster 1 / When Defeated: Exhaust an enemy unit." P1's Ozzel attacks P2's SOR_046 (3/7), dies to the 3 counter-damage, and P2's only
#// enemy unit (SOR_046) is exhausted.

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_195:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1GROUNDARENACOUNT:0
P2GROUNDARENAUNIT:0:EXHAUSTED

---

# Printed_Bolster1_IsOnTheUnit
#// The printed Bolster 1 reads as a keyword value of 1.

## GIVEN
CommonSetup: yyk/rrk
WithP1GroundArena: SKY_195:1:0

## EXPECT
P1GROUNDARENAUNIT:0:KEYWORDVALUE:Bolster:1
P1GROUNDARENAUNIT:0:POWER:4
P1GROUNDARENAUNIT:0:HP:3

---

# Offer_PoolIsEnemyUnitsOnly_EitherArena
#// OFFER cell: when Ozzel dies, the pool is every ENEMY unit in BOTH arenas — P2's SOR_046 and SEC_080 (ground) and SOR_237 (space) — never P1's own SOR_095. Left pending.

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArena: [SKY_195:1:0 SOR_095:1:0]
WithP2GroundArena: [SOR_046:1:0 SEC_080:1:0]
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1SELECTABLEEXACT:theirGroundArena-0&theirGroundArena-1&theirSpaceArena-0

---

# WhenDefeated_ByBolsterDefeat_RouteTwo
#// The OTHER way Ozzel leaves play: Bolster. P1 plays SOR_095; Ozzel's Bolster 1 offer is accepted — he defeats himself (a real defeat), the SOR_095 gets 1 Experience, and the When Defeated exhausts P2's lone enemy unit (SOR_046).

## GIVEN
CommonSetup: yyk/rrk/{myResources:8;handCardIds:SOR_095}
P1OnlyActions: true
WithP1GroundArena: SKY_195:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:YES

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SOR_095
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P2GROUNDARENAUNIT:0:EXHAUSTED

---

# NoEnemyUnits_NoPromptNoEffect
#// No valid target: the Bolster defeat happens with P2 controlling no units at all — the When Defeated resolves to nothing, with no prompt dangling.

## GIVEN
CommonSetup: yyk/rrk/{myResources:8;handCardIds:SOR_095}
P1OnlyActions: true
WithP1GroundArena: SKY_195:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:YES

## EXPECT
P1GROUNDARENACOUNT:1
P1NODECISION

---

# ProtectedUnit_ExhaustIsRefused
#// "Can't be exhausted by enemy card abilities" (LOF_040 Kylo Ren's Lightsaber on a FORCE unit): P2's Gungi (LOF_093, Force) carries it. It is the lone enemy unit, so the exhaust auto-targets it — and is REFUSED: Gungi stays ready.

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_195:1:0
WithP2GroundArena: LOF_093:1:0
WithP2GroundArenaUpgrade: 0:LOF_040

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1GROUNDARENACOUNT:0
P2GROUNDARENAUNIT:0:READY

---

# Control_StolenOzzel_ControllerResolves
#// "Enemy" follows the CONTROLLER when he dies: P2 owns this Ozzel but P1 controls him. He attacks P2's SOR_046 and dies — the When Defeated resolves for P1, so it exhausts P2's unit (P2's), not one of P1's.

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArenaControlled: SKY_195:2
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:1:0

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:READY
P2GROUNDARENAUNIT:0:EXHAUSTED

---

# Boundary_PickSurvivesARequestBoundary
#// With two enemy units the pick is a real prompt; a fresh process between the defeat and the answer still exhausts exactly the chosen one (P2's SEC_080), not the other.

## GIVEN
CommonSetup: yyk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_195:1:0
WithP2GroundArena: [SOR_046:1:0 SEC_080:1:0]

## WHEN
- P1>AttackGroundArena:0:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:theirGroundArena-1

## EXPECT
P2GROUNDARENAUNIT:1:EXHAUSTED
P2GROUNDARENAUNIT:0:READY

---

# TeamSuns_TeammatesUnitIsNotEnemy
#// Text says "ENEMY": in Team Suns seat 3 is P1's TEAMMATE. When Ozzel dies the pool is the opponents' units only (seats 2 and 4) — the teammate's SOR_095 is not offered.

## GIVEN
CommonSetup: yyk/rrk
SkipPreGame: true
WithTeams: true
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SKY_195:1:0
WithP2GroundArena: SOR_046:1:0
WithP3GroundArena: SOR_095:1:0
WithP4GroundArena: SOR_063:1:0

## WHEN
- P1>AttackGroundArena:0:p2GroundArena-0

## EXPECT
SEATCOUNT:4
P1SELECTABLEEXACT:p2GroundArena-0&p4GroundArena-0

---

# FFA_FarSeatUnitIsEnemy
#// Every-player-for-themselves: every other seat is an enemy. Ozzel dies attacking seat 2's SOR_046; the exhaust pool is seat 2's, seat 3's and seat 4's units — pick seat 4's SOR_063 (far seat), which is exhausted.

## GIVEN
CommonSetup: yyk/rrk
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SKY_195:1:0
WithP2GroundArena: SOR_046:1:0
WithP3GroundArena: SOR_095:1:0
WithP4GroundArena: SOR_063:1:0

## WHEN
- P1>AttackGroundArena:0:p2GroundArena-0
- P1>AnswerDecision:p4GroundArena-0

## EXPECT
SEATCOUNT:4
P4GROUNDARENAUNIT:0:EXHAUSTED
P3GROUNDARENAUNIT:0:READY
P2GROUNDARENAUNIT:0:READY
