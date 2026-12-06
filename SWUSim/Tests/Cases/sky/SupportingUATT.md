# WhenPlayed_HealsAcrossBothArenasAndSplitsOneArena
#// COVERAGE: offer=Offer_PoolIsDamagedFriendlyUnitsOnly · decline=SoftPass_ZeroLeavesEveryUnitDamaged (+ LoneDamagedTarget_StillPrompts_AndMayBeDeclined)
#//           boundary=Heal_FewerThanFive_UnassignedPointsAreLost + OverAssign_ClampsAtCurrentDamage (the pool total itself is pinned by the DECISIONPARAM "5|" in the offer section)
#//           control=Control_StolenUnitIsFriendly_AndHealable (friendly = CONTROLLER, owner is not consulted) · reqboundary=RequestBoundary_DistributionStillApplies
#//           modes=2P,TeamSuns (text says "friendly units": a teammate's unit is in the pool, an opponent's is not) · TwinSuns=N/A (no player reference; non-team seats share the 2P path)
#//           dispatch=N/A (When Played has ONE registry entry; SKY_049 has no Piloting/Smuggle/upgrade route) · tokens=N/A (pool uses AnyUnitFilter, no per-class gate)
#// SKY_049 Supporting UA-TT (4/7, Vigilance+Villainy, cost 5) — "When Played: Heal up to 5 damage from among friendly units."
#//
#// A DIVIDED heal. Damaged friendly units: ground idx0 (SOR_095, 2 damage), ground idx1 (SOR_046, 4 damage), space idx0
#// (SOR_237, 2 damage). P1 spreads the 5 points 2 / 1 / 2 across BOTH arenas → 0 / 3 / 0. UA-TT enters at ground idx2.
#// An enemy unit with 3 damage sits on the board and keeps all of it ("friendly" excludes it).

## GIVEN
CommonSetup: bbk/rrk/{myResources:5}
P1OnlyActions: true
WithP1Hand: SKY_049
WithP1GroundArena: SOR_095:1:2
WithP1GroundArena: SOR_046:1:4
WithP1SpaceArena: SOR_237:1:2
WithP2GroundArena: SOR_046:1:3

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0:2,myGroundArena-1:1,mySpaceArena-0:2

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:0
P1GROUNDARENAUNIT:1:DAMAGE:3
P1SPACEARENAUNIT:0:DAMAGE:0
P1GROUNDARENAUNIT:2:CARDID:SKY_049
P1GROUNDARENAUNIT:2:DAMAGE:0
P1GROUNDARENACOUNT:3
P2GROUNDARENAUNIT:0:DAMAGE:3
P1RESAVAILABLE:0
P1NODECISION

---

# Offer_PoolIsDamagedFriendlyUnitsOnly
#// The OFFER, not just the result. Board: ground idx0 damaged friendly (2), ground idx1 UNDAMAGED friendly (excluded — nothing to
#// heal), ground idx2 damaged friendly (4), space idx0 damaged friendly (1); an ENEMY unit with 3 damage and BOTH bases damaged by 5.
#// The pool is exactly the three damaged friendly UNITS, each capped at its own damage, with the 5-point total and the UPTO flag:
#// no enemy unit ("friendly"), no undamaged unit, and no base ("units" — SOR_052/SHD_054's "and/or bases" wording is absent).

## GIVEN
CommonSetup: bbk/rrk/{myResources:5;myBaseDamage:5;theirBaseDamage:5}
P1OnlyActions: true
WithP1Hand: SKY_049
WithP1GroundArena: SOR_095:1:2
WithP1GroundArena: SOR_095:1:0
WithP1GroundArena: SOR_046:1:4
WithP1SpaceArena: SOR_237:1:1
WithP2GroundArena: SOR_046:1:3

## WHEN
- P1>PlayHand:0

## EXPECT
P1HASDECISION
P1DECISIONTYPE:MZSPLITASSIGN
P1DECISIONTOOLTIP:Heal_up_to_5_damage_among_friendly_units
P1DECISIONPARAM:5|myGroundArena-0:2&myGroundArena-2:4&mySpaceArena-0:1|UPTO

---

# Heal_FewerThanFive_UnassignedPointsAreLost
#// "Up to 5" — the player may heal LESS. Assign only 1 of the 5 points; the other damaged unit is left alone and the
#// 4 unspent points are simply not used.

## GIVEN
CommonSetup: bbk/rrk/{myResources:5}
P1OnlyActions: true
WithP1Hand: SKY_049
WithP1GroundArena: SOR_095:1:2
WithP1GroundArena: SOR_046:1:4

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-1:1

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:2
P1GROUNDARENAUNIT:1:DAMAGE:3
P1NODECISION

---

# OverAssign_ClampsAtCurrentDamage
#// A unit cannot be healed past 0, and the overflow is NOT redistributed: all 5 points go onto the 2-damage SOR_095 → it heals 2
#// (the other 3 are lost) and the 4-damage SOR_046 keeps every point even though pool was left over.

## GIVEN
CommonSetup: bbk/rrk/{myResources:5}
P1OnlyActions: true
WithP1Hand: SKY_049
WithP1GroundArena: SOR_095:1:2
WithP1GroundArena: SOR_046:1:4

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0:5

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:0
P1GROUNDARENAUNIT:1:DAMAGE:4
P1NODECISION

---

# SoftPass_ZeroLeavesEveryUnitDamaged
#// "Heal UP TO 5" — an amount of zero is a legal resolution. Declining the distribution leaves every unit exactly as damaged as
#// it was, no decision stays pending, and UA-TT is on the board with her cost paid (the ability is optional, not the play).

## GIVEN
CommonSetup: bbk/rrk/{myResources:5}
P1OnlyActions: true
WithP1Hand: SKY_049
WithP1GroundArena: SOR_095:1:2
WithP1GroundArena: SOR_046:1:4

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:-

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:2
P1GROUNDARENAUNIT:1:DAMAGE:4
P1GROUNDARENAUNIT:2:CARDID:SKY_049
P1RESAVAILABLE:0
P1NODECISION

---

# LoneDamagedTarget_StillPrompts_AndMayBeDeclined
#// An optional distribution must NOT auto-resolve down to its one legal target — the AMOUNT is a real choice. Exactly one friendly
#// unit is damaged (an undamaged SOR_046 sits beside it): the decision is raised and left pending.

## GIVEN
CommonSetup: bbk/rrk/{myResources:5}
P1OnlyActions: true
WithP1Hand: SKY_049
WithP1GroundArena: SOR_095:1:2
WithP1GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1HASDECISION
P1DECISIONTYPE:MZSPLITASSIGN
P1GROUNDARENAUNIT:0:DAMAGE:2

---

# NothingFriendlyIsDamaged_NoDecision_EnemyAndBasesUntouched
#// The NEGATIVE of the "friendly" and "units" gates together: every friendly unit is undamaged, while an ENEMY unit (3 damage) and
#// BOTH bases (5 damage) are damaged. Nothing legal to heal → no prompt at all, and none of those three is healed.

## GIVEN
CommonSetup: bbk/rrk/{myResources:5;myBaseDamage:5;theirBaseDamage:5}
P1OnlyActions: true
WithP1Hand: SKY_049
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:3

## WHEN
- P1>PlayHand:0

## EXPECT
P1NODECISION
P1GROUNDARENAUNIT:1:CARDID:SKY_049
P2GROUNDARENAUNIT:0:DAMAGE:3
P1BASEDMG:5
P2BASEDMG:5

---

# LeaderUnit_IsAFriendlyUnit_AndIsHealed
#// A DEPLOYED leader is a unit: damaged leader unit at ground idx0 (3 damage) is offered and healed. (Luke under a Vigilance base
#// leaves the Villainy pip uncovered, so UA-TT costs 7 — 7 resources are seeded.)

## GIVEN
CommonSetup: bbk/rrk/{myResources:7;myLeader:SOR_005:1:1:1:3:0}
P1OnlyActions: true
WithP1Hand: SKY_049

## WHEN
- P1>PlayHand:0

## EXPECT
P1DECISIONPARAM:5|myGroundArena-0:3|UPTO

---

# LeaderUnit_HealAppliesToTheLeader
#// Resolution half of the section above: assign the 3 to the deployed leader.

## GIVEN
CommonSetup: bbk/rrk/{myResources:7;myLeader:SOR_005:1:1:1:3:0}
P1OnlyActions: true
WithP1Hand: SKY_049

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0:3

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:0
P1NODECISION

---

# Control_StolenUnitIsFriendly_AndHealable
#// "Friendly" follows the CONTROLLER, never the owner. P1 plays SOR_224 Change of Heart on P2's DAMAGED SOR_046 (3 damage; the harness
#// cannot seed damage on a controlled unit, so the steal is done for real and the damage rides across), then plays UA-TT. The stolen
#// unit (P1's ground idx0 now) is in the pool with its 3 damage; P2's OTHER damaged unit (2 damage) is not. Both play costs fit:
#// Change of Heart 6 + 2 (Cunning is off-aspect under bbk) = 8, UA-TT 5 → 13 resources.

## GIVEN
CommonSetup: bbk/rrk/{myResources:13}
P1OnlyActions: true
WithP1Hand: SOR_224
WithP1Hand: SKY_049
WithP2GroundArena: SOR_046:1:3
WithP2GroundArena: SOR_046:1:2

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirGroundArena-0
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SOR_046
P1DECISIONPARAM:5|myGroundArena-0:3|UPTO

---

# Control_StolenUnitHealApplies
#// Resolution half of the section above: the stolen unit is actually healed (3 → 0); P2's own damaged unit keeps its 2.

## GIVEN
CommonSetup: bbk/rrk/{myResources:13}
P1OnlyActions: true
WithP1Hand: SOR_224
WithP1Hand: SKY_049
WithP2GroundArena: SOR_046:1:3
WithP2GroundArena: SOR_046:1:2

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirGroundArena-0
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0:3

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:0
P2GROUNDARENAUNIT:0:DAMAGE:2
P1NODECISION

---

# RequestBoundary_DistributionStillApplies
#// The distribution is answered in a LATER request than the one that built it, so the pool, its caps and the 5-point total must
#// live in serialized state. Same board and answer as HealsAcrossBothArenasAndSplitsOneArena with a fresh process before the answer.

## GIVEN
CommonSetup: bbk/rrk/{myResources:5}
P1OnlyActions: true
WithP1Hand: SKY_049
WithP1GroundArena: SOR_095:1:2
WithP1GroundArena: SOR_046:1:4
WithP1SpaceArena: SOR_237:1:2

## WHEN
- P1>PlayHand:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:myGroundArena-0:2,myGroundArena-1:1,mySpaceArena-0:2

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:0
P1GROUNDARENAUNIT:1:DAMAGE:3
P1SPACEARENAUNIT:0:DAMAGE:0
P1NODECISION

---

# TeamSuns_TeammateUnitIsFriendly_OpponentsAreNot
#// "Friendly units" is the TEAM. Teams are seat parity: seat 1 + seat 3 against seats 2 + 4. P1 plays UA-TT; the teammate (seat 3)
#// has a damaged unit, and both opponents (seats 2 and 4) have damaged units too. The pool is P1's own damaged unit and the
#// TEAMMATE's — never an opponent's.
#// ⚠ Seat 1 pays 5 (CommonSetup dresses seats 1-2); seat 3 only needs a board.

## GIVEN
CommonSetup: bbk/rrk/{myResources:5}
SkipPreGame: true
WithTeams: true
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1Hand: SKY_049
WithP1GroundArena: SOR_095:1:2
WithP2GroundArena: SOR_046:1:3
WithP3GroundArena: SOR_046:1:4
WithP4GroundArena: SOR_046:1:5

## WHEN
- P1>PlayHand:0

## EXPECT
P1DECISIONPARAM:5|myGroundArena-0:2&p3GroundArena-0:4|UPTO
