# TwinSuns_Gunship_GroundUnitOfAnotherOpponentOffered
#// Petranaki P-84: HMW_018 The Warrior plays SOR_212 Strafing Gunship ("This unit can attack units in the ground arena") with Ambush. The
#// Ambush target pool only read the unit's own arena, so P4's ground Typho was never offered and the attack auto-resolved into P3's shuttle.
#// P3's ASH_109 has Sentinel in SPACE, which restricts attacks on P3 only (CR 11.4.4); P4's ground unit stays legal.

## GIVEN
CommonSetup4P: yyw/bbk/bbk/bbk/{myLeader:HMW_018;myResources:10}
SkipPreGame: true
WithActivePlayer: 1
WithP1Hand: SOR_212
WithP3SpaceArena: ASH_109:1:0
WithP3GroundArena: SOR_095:1:0
WithP4GroundArena: SEC_098:1:0

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:YES

## EXPECT
P1SELECTABLEEXACT:p3SpaceArena-0&p4GroundArena-0

---

# Gunship_GroundAndSpaceOffered_NeverTheBase
#// Two players, no Sentinel in space: both arenas' units are offered and the base is not (Ambush attacks a UNIT, CR 5.9.a).

## GIVEN
CommonSetup: yyw/rrk/{myLeader:HMW_018;myResources:10}
P1OnlyActions: true
WithP1Hand: SOR_212
WithP2SpaceArena: SOR_237:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:YES

## EXPECT
P1SELECTABLEEXACT:theirSpaceArena-0&theirGroundArena-0

---

# Gunship_OnlyAGroundUnit_AmbushStillAttacks
#// No enemy space unit at all: the Ambush used to have no target. It now attacks the ground unit, whose counter is reduced by 2 (3 - 2 = 1).

## GIVEN
CommonSetup: yyw/rrk/{myLeader:HMW_018;myResources:10}
P1OnlyActions: true
WithP1Hand: SOR_212
WithP2GroundArena: SEC_080:1:0

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENACOUNT:0
P1SPACEARENAUNIT:0:DAMAGE:1

---

# Gunship_SpaceSentinelSameOpponent_OnlyTheSentinel
#// Control: with ONE opponent, their space Sentinel does force the attack ("must attack a Sentinel when they attack you"), so the ground
#// unit is off-limits and the Ambush resolves into the shuttle.

## GIVEN
CommonSetup: yyw/rrk/{myLeader:HMW_018;myResources:10}
P1OnlyActions: true
WithP1Hand: SOR_212
WithP2SpaceArena: ASH_109:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:YES

## EXPECT
P2SPACEARENAUNIT:0:DAMAGE:3
P2GROUNDARENAUNIT:0:DAMAGE:0

---

# Airspeeder_PrintedAmbush_ReachesSpace
#// JTL_259 Retrofitted Airspeeder has BOTH printed: "Ambush. This unit can attack space units."

## GIVEN
CommonSetup: yyw/rrk/{myResources:10}
P1OnlyActions: true
WithP1Hand: JTL_259
WithP2SpaceArena: SOR_237:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:YES

## EXPECT
P1SELECTABLEEXACT:theirGroundArena-0&theirSpaceArena-0

---

# SabineCantBeAttackedWhileExhausted_NotOffered
#// TWI_195 Sabine Wren: "While this unit is exhausted, she can't be attacked." An Ambush attack is an attack; only SOR_046 is legal, so it
#// auto-resolves there.

## GIVEN
CommonSetup: yyw/rrk/{myResources:10}
P1OnlyActions: true
WithP1Hand: JTL_259
WithP2GroundArena: TWI_195:0:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:0
P2GROUNDARENAUNIT:1:DAMAGE:3
