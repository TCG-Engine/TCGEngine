# OnAttack_AttackingAUnit_DoublesPower_AndOverwhelmUsesTheDoubledNumber
#// COVERAGE: offer=N/A (structural: nothing is chosen — the doubling is automatic, the defender is picked by the attack itself) · decline=N/A (structural: no "you may")
#//           boundary=AttackingTheBase_NoDouble vs AttackingAUnit (unit vs base is the only gate; no numeric threshold) · control=Control_StolenMaceStillDoubles
#//           reqboundary=AttackTargetChosenAcrossARequestBoundary · duration=DoubledPower_IsBackToPrintedAfterTheAttack + SecondAttackThisPhase_DoublesOnceNotTwice
#//           modes=2P only (no player reference, no friendly/enemy wording); FFA_AttackingAFarSeatUnit_Doubles pins the far-seat frame anyway
#//           dispatch=N/A (printed On Attack, one registry entry; Support lends it but the text says "his")
#//           stacking=N/A (structural: SWU_ATK_DOUBLE is a FLAG — SWUCombatDamage doubles once and strips every copy, so arming it twice still gives x2; verified by mutation, which stays green by design)
#// SKY_165 Mace Windu — Double Whammy (4/8, Overwhelm) — "On Attack: If this unit is attacking a unit, double his power for this attack."
#// Mace (4) attacks P2's SOR_046 (3/7). Doubled he deals 8: the defender dies (a 4-power hit would leave it alive at 3 damage), Overwhelm
#// spills 8-7 = 1 to P2's base, and the 3-power counter lands on Mace.

## GIVEN
CommonSetup: rrw/bbk
SkipPreGame: true
P1OnlyActions: true
WithP1GroundArena: SKY_165:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENACOUNT:0
P2BASEDMG:1
P1GROUNDARENAUNIT:0:CARDID:SKY_165
P1GROUNDARENAUNIT:0:DAMAGE:3
P1NODECISION

---

# AttackingTheBase_NoDouble
#// The gate: "if this unit is attacking a UNIT". Attacking the base deals the printed 4, not 8.

## GIVEN
CommonSetup: rrw/bbk
SkipPreGame: true
P1OnlyActions: true
WithP1GroundArena: SKY_165:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P2BASEDMG:4
P2GROUNDARENAUNIT:0:DAMAGE:0
P1GROUNDARENAUNIT:0:DAMAGE:0
P1NODECISION

---

# DoubledPower_IsBackToPrintedAfterTheAttack
#// "For THIS attack": after the combat Mace reads 4 power again (not 8) — a permanent buff would pass every damage assertion and fail only here.

## GIVEN
CommonSetup: rrw/bbk
SkipPreGame: true
P1OnlyActions: true
WithP1GroundArena: SKY_165:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1GROUNDARENAUNIT:0:POWER:4
P1GROUNDARENAUNIT:0:EXHAUSTED
P1NODECISION

---

# Doubling_IsMultiplicativeLast_ExperienceTokenIsDoubledToo
#// Quantity discrimination: "double HIS power" is (4 + 1 Experience) × 2 = 10, not 4×2 + 1 = 9. Against SOR_046 (7 HP) the excess is 3, not 2.

## GIVEN
CommonSetup: rrw/bbk
SkipPreGame: true
P1OnlyActions: true
WithP1GroundArena: SKY_165:1:0
WithP1GroundArenaUpgrade: 0:SOR_T01
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENACOUNT:0
P2BASEDMG:3
P1NODECISION

---

# SecondAttackThisPhase_DoublesOnceNotTwice
#// The marker is consumed with the attack: Mace kills one SOR_046 (excess 1), P1 plays SHD_182 Bravado (3 resources after the defeat discount) to
#// ready him, and he kills the second (excess 1 again) — total base damage 2. A marker that lingered into the second attack would double twice
#// (16 power, excess 9).

## GIVEN
CommonSetup: rrw/bbk/{myResources:3}
SkipPreGame: true
P1OnlyActions: true
WithP1Hand: SHD_182
WithP1GroundArena: SKY_165:1:0
WithP2GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENACOUNT:0
P2BASEDMG:2
P1GROUNDARENAUNIT:0:DAMAGE:6
P1NODECISION

---

# LosesAllAbilities_NoDouble_AndNoOverwhelm
#// A unit under SOR_138's "loses all abilities for this phase" has no On Attack (and no Overwhelm): Mace hits SOR_046 for the printed 4 — it
#// survives with 4 damage and nothing spills to the base. (The On Attack collector gates on LostAbilities, so this holds structurally.)

## GIVEN
CommonSetup: rrw/bbk
SkipPreGame: true
P1OnlyActions: true
WithP1GroundArena: SKY_165:1:0:SOR_138
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4
P2BASEDMG:0
P1NODECISION

---

# Control_StolenMaceStillDoubles
#// The doubling is on the unit, not the seat: P2's Mace under P1's control (it sits in P1's arena) doubles when P1 attacks with it.

## GIVEN
CommonSetup: rrw/bbk
SkipPreGame: true
P1OnlyActions: true
WithP1GroundArenaControlled: SKY_165:2:1
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENACOUNT:0
P2BASEDMG:1
P1NODECISION

---

# AttackTargetChosenAcrossARequestBoundary
#// With two legal defenders the attack target is a real decision (declaring the attack without one leaves it pending). A fresh process between
#// declaring the attack and choosing the target must still double: Mace attacks the second SOR_046 (idx1) and kills it with excess 1; the first
#// is untouched.

## GIVEN
CommonSetup: rrw/bbk
SkipPreGame: true
P1OnlyActions: true
WithP1GroundArena: SKY_165:1:0
WithP2GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:theirGroundArena-1

## EXPECT
P2GROUNDARENACOUNT:1
P2GROUNDARENAUNIT:0:DAMAGE:0
P2BASEDMG:1
P1NODECISION

---

# FFA_AttackingAFarSeatUnit_Doubles
#// Four-seat free-for-all: the defender is SEAT 3's unit (a far-seat mzID, `p3GroundArena-0`) — the "is it a unit?" check must read it in the
#// attacker's frame, not assume `theirGroundArena`. Doubled: 8 kills the 7-HP unit and 1 spills to seat 3's base.

## GIVEN
CommonSetup: rrw/bbk
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SKY_165:1:0
WithP3GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:p3GroundArena-0

## EXPECT
SEATCOUNT:4
P3GROUNDARENACOUNT:0
P3BASEDMG:1
