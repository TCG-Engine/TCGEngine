# WhileDefending_Accept_DealsRemainingHPInsteadOfPower
#// COVERAGE: offer=Offer_RaisedAtTheDefenseCommit (tooltip, left pending) · decline=WhileDefending_Decline_DealsPower (the pair of this section) · "may" is the DEFENDER's controller = Defender_ControllerDecides + FFA_FarSeatDefender
#//           quantity=RemainingNotMax_DamagedDefenderDealsWhatIsLeft + ZeroPowerDefender_StillDealsItsHP + (here: 7 remaining vs 2 power) — remaining HP is read when the damage is dealt: Shoot First recompute section
#//           negative=NoUpgrade_NoOffer + OnlyWhileDefending_NoOfferWhenAttacking + LostAbilities_NoOffer · attach rule=Attach_PoolExcludesVehicles + stats=Attach_AddsZeroPowerThreeHP
#//           dispatch=single-defender resolver (here) + Shoot First order (ShootFirst_…) + Darth Maul's TWO-defender resolver (Maul_TwoDefenders_…)
#//           reqboundary=Boundary_AnswerSurvivesARequestBoundary (the choice rides a marker written by the continuation) · modes=2P + FFA_FarSeatDefender (decision goes to the defender's controller's seat) · Team Suns/Twin Suns player refs=N/A ("you" = the host's controller, same path)
#//           control-change=Defender_ControllerDecides (the enemy unit carrying the saber: ITS controller answers)
#// SKY_053 Kylo Ren's Lightsaber - Watch Your Fingers (Upgrade, cost 2, +0/+3, Vigilance+Villainy, unique, Item/Weapon/Lightsaber) — "Attach to a non-Vehicle unit. Attached unit gains: 'While defending, you may have this unit deal combat damage
#// equal to its remaining HP instead of its power.'" P1's SOR_063 (2/4) carries it (so 2/7); P2's SOR_046 (3/7) attacks it. P1 accepts: SOR_063 deals its 7 remaining HP (it takes 3 first, simultaneously) and defeats the attacker.

## GIVEN
CommonSetup: bbk/rrw
WithP1GroundArena: SOR_063:1:0
WithP1GroundArenaUpgrade: 0:SKY_053
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>Pass
- P2>AttackGroundArena:0:0
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:0:DAMAGE:3
P1GROUNDARENAUNIT:0:HP:7
P1NODECISION

---

# WhileDefending_Decline_DealsPower
#// The pair: declining ("NO") leaves the ordinary counter-damage — SOR_063's power 2 on the attacker (SOR_046 survives with 2 damage).

## GIVEN
CommonSetup: bbk/rrw
WithP1GroundArena: SOR_063:1:0
WithP1GroundArenaUpgrade: 0:SKY_053
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>Pass
- P2>AttackGroundArena:0:0
- P1>AnswerDecision:NO

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:2
P1GROUNDARENAUNIT:0:DAMAGE:3
P1NODECISION

---

# Offer_RaisedAtTheDefenseCommit
#// OFFER cell: when the saber's host is attacked the defender's controller (P1) is asked, before combat damage — left pending so the question itself is inspectable.

## GIVEN
CommonSetup: bbk/rrw
WithP1GroundArena: SOR_063:1:0
WithP1GroundArenaUpgrade: 0:SKY_053
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>Pass
- P2>AttackGroundArena:0:0

## EXPECT
P1DECISIONTOOLTIP:Deal_combat_damage_equal_to_remaining_HP_instead_of_power?
P2GROUNDARENAUNIT:0:DAMAGE:0

---

# RemainingNotMax_DamagedDefenderDealsWhatIsLeft
#// "REMAINING" HP: the host carries 3 damage already (SOR_063 + saber = 2/7, 3 damage → 4 remaining). Measured before the attacker's 3 lands, so it deals 4 — not 7 (max HP), not 2 (power). It survives (3 + 3 = 6 < 7).

## GIVEN
CommonSetup: bbk/rrw
WithP1GroundArena: SOR_063:1:3
WithP1GroundArenaUpgrade: 0:SKY_053
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>Pass
- P2>AttackGroundArena:0:0
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4
P1GROUNDARENAUNIT:0:DAMAGE:6

---

# ZeroPowerDefender_StillDealsItsHP
#// A 0-power defender is the case the replacement exists for: SHD_028 Doctor Pershing (0/5) with the saber is 0/8 and deals its 8 remaining HP, defeating SOR_046 (7 HP).

## GIVEN
CommonSetup: bbk/rrw
WithP1GroundArena: SHD_028:1:0
WithP1GroundArenaUpgrade: 0:SKY_053
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>Pass
- P2>AttackGroundArena:0:0
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:0:DAMAGE:3

---

# NoUpgrade_NoOffer_OrdinaryCounterDamage
#// CONTROL: the same defender WITHOUT the saber is never asked anything and counters with its printed 2 power (SOR_046 takes 2).

## GIVEN
CommonSetup: bbk/rrw
WithP1GroundArena: SOR_063:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>Pass
- P2>AttackGroundArena:0:0

## EXPECT
P1NODECISION
P2GROUNDARENAUNIT:0:DAMAGE:2

---

# OnlyWhileDefending_NoOfferWhenAttacking
#// "WHILE DEFENDING": when the saber's host ATTACKS there is no offer and it deals its power — P1 attacks P2's SOR_046 with the 2/7 SOR_063 and deals 2 (not 7).

## GIVEN
CommonSetup: bbk/rrw
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0
WithP1GroundArenaUpgrade: 0:SKY_053
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1NODECISION
P2GROUNDARENAUNIT:0:DAMAGE:2

---

# Defender_ControllerDecides
#// The "you" is the host's CONTROLLER: here the saber sits on P2's SOR_063 and P1 attacks it with SOR_046; the question goes to P2, whose YES makes the host deal 7 — defeating P1's attacker.

## GIVEN
CommonSetup: bbk/rrw
P1OnlyActions: false
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_063:1:0
WithP2GroundArenaUpgrade: 0:SKY_053

## WHEN
- P1>AttackGroundArena:0:0
- P2>AnswerDecision:YES

## EXPECT
P1GROUNDARENACOUNT:0
P2GROUNDARENAUNIT:0:DAMAGE:3

---

# LostAbilities_NoOffer
#// The ability is GRANTED to the host, so a host that has lost all abilities (SOR_138 Force Lightning) doesn't have it: no offer, ordinary 2 damage.

## GIVEN
CommonSetup: bbk/rrw
WithP1GroundArena: SOR_063:1:0:SOR_138
WithP1GroundArenaUpgrade: 0:SKY_053
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>Pass
- P2>AttackGroundArena:0:0

## EXPECT
P1NODECISION
P2GROUNDARENAUNIT:0:DAMAGE:2

---

# ShootFirst_RemainingHPIsMeasuredWhenTheDamageIsDealt
#// Order matters for "remaining HP": LAW_219 Anakin's Podracer (3/2 with three Experience → 6/5) deals its combat damage BEFORE the defender (no other unit attacked this phase). The defender (SOR_063 + saber = 2/7) is down to 1
#// remaining HP when its turn comes, so it deals 1 — not the 7 it had before the first strike (which would defeat the 5-HP attacker).

## GIVEN
CommonSetup: bbk/rrw
WithP1GroundArena: SOR_063:1:0
WithP1GroundArenaUpgrade: 0:SKY_053
WithP2GroundArena: LAW_219:1:0
WithP2GroundArenaUpgrade: 0:SOR_T01
WithP2GroundArenaUpgrade: 0:SOR_T01
WithP2GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P1>Pass
- P2>AttackGroundArena:0:0
- P1>AnswerDecision:YES

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:6
P2GROUNDARENAUNIT:0:DAMAGE:1

---

# Maul_TwoDefenders_EachDefenderMayDealItsRemainingHP
#// The two-defender resolver: P1's Darth Maul (5/6, attacks 2 units) hits P2's SHD_110 + saber (2/2 → 2/5) and SEC_080 (3/3) — neither has Sentinel (SOR_063 would restrict Maul to itself). P2 accepts for the saber host: it
#// counters with its remaining 5 HP (not 2) and SEC_080 with 3 — Maul takes 8 and is defeated, while both defenders die to Maul's 5 (a defeated defender still deals its damage). Printed counters 2 + 3 = 5 would leave Maul alive.

## GIVEN
CommonSetup: bbk/rrw
WithP1GroundArena: TWI_135:1:0
WithP2GroundArena: [SHD_110:1:0 SEC_080:1:0]
WithP2GroundArenaUpgrade: 0:SKY_053

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:Units
- P1>AnswerDecision:theirGroundArena-0&theirGroundArena-1
- P2>AnswerDecision:YES

## EXPECT
P1GROUNDARENACOUNT:0
P2GROUNDARENACOUNT:0

---

# Maul_TwoDefenders_Decline_PrintedCounters
#// The pair: P2 declines — printed counters 2 + 3 = 5 on Maul (6 HP), who survives with 5 damage.

## GIVEN
CommonSetup: bbk/rrw
WithP1GroundArena: TWI_135:1:0
WithP2GroundArena: [SHD_110:1:0 SEC_080:1:0]
WithP2GroundArenaUpgrade: 0:SKY_053

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:Units
- P1>AnswerDecision:theirGroundArena-0&theirGroundArena-1
- P2>AnswerDecision:NO

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:DAMAGE:5

---

# Boundary_AnswerSurvivesARequestBoundary
#// The YES rides a marker written by the continuation after the question: a fresh process between the question and the answer, and again before combat resolves, still deals the 7.

## GIVEN
CommonSetup: bbk/rrw
WithP1GroundArena: SOR_063:1:0
WithP1GroundArenaUpgrade: 0:SKY_053
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>Pass
- P2>AttackGroundArena:0:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:0:DAMAGE:3

---

# FFA_FarSeatDefender_ItsOwnControllerIsAsked
#// Four seats, every player for themselves: seat 4's SOR_063 + saber is attacked by P1's SOR_046; the question is seat 4's, and its YES makes the host deal 7, defeating the attacker.

## GIVEN
CommonSetup: bbk/rrw
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SOR_046:1:0
WithP4GroundArena: SOR_063:1:0
WithP4GroundArenaUpgrade: 0:SKY_053

## WHEN
- P1>AttackGroundArena:0:p4GroundArena-0
- P4>AnswerDecision:YES

## EXPECT
SEATCOUNT:4
P1GROUNDARENACOUNT:0
P4GROUNDARENAUNIT:0:DAMAGE:3

---

# Attach_PoolExcludesVehicles_AnyNonVehicleUnitIsLegal
#// "Attach to a non-Vehicle unit": no "friendly" qualifier, so P2's SOR_046 is a legal host as well as P1's SOR_063; P1's space SOR_237 (a Vehicle) is not. Pool = the two ground units.

## GIVEN
CommonSetup: bbk/rrw/{myResources:2;handCardIds:SKY_053}
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0
WithP1SpaceArena: SOR_237:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1SELECTABLEEXACT:myGroundArena-0&theirGroundArena-0

---

# Attach_AddsZeroPowerThreeHP
#// The printed upgrade stats: +0/+3 — SOR_063 (2/4) becomes 2/7 (power unchanged), costing 2 (0 resources left of 2).

## GIVEN
CommonSetup: bbk/rrw/{myResources:2;handCardIds:SKY_053}
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1GROUNDARENAUNIT:0:POWER:2
P1GROUNDARENAUNIT:0:HP:7
P1RESAVAILABLE:0
