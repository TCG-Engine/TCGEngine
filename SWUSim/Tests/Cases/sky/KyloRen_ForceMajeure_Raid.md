# RaidAttacker_Accept_DealsRemainingHPOnly
#// Bug report P-76: "Kylo's ability on Grand Inquisitor's attack deals 5 instead of 8 - the Raid is ignored". NOT A BUG.
#// Raid is +X POWER while attacking (CR 8.8.a), and Kylo deals damage equal to remaining HP INSTEAD OF power, so
#// Raid has nothing to add to. A damaged IC27_103 (3 power, 6 HP, 1 damage, Raid 3) deals 5, not 8.
## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: IC27_103:1:1

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:YES

## EXPECT
P2BASEDMG:5

---

# Control_Decline_DealsPowerPlusRaid
#// The pair: declining deals power 3 + Raid 3 = 6, so the Raid is live on this unit.
## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: IC27_103:1:1

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:NO

## EXPECT
P2BASEDMG:6

---

# Prompt_ShowsBothDamageNumbers
#// The prompt shows what each answer deals: remaining HP 5, or power 3 + Raid 3 = 6. Left pending so it can be read.
## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: IC27_103:1:1

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1DECISIONNUMBERS:5,6

---

# Prompt_CountsADefenderModifier
#// SEC_042 Cassian Andor: "While this unit is defending, the attacker gets -2/-0." It lowers the power
#// number only: damage by remaining HP is not power.
## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: IC27_103:1:1
WithP2GroundArena: SEC_042:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1DECISIONNUMBERS:5,4

---

# Prompt_ReadingItDoesNotUseUpTheRaidOrDamage
#// Reading the numbers changes nothing: declining still deals 6.
## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: IC27_103:1:1

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:NO

## EXPECT
P2BASEDMG:6

---

# DefenderPenalty_DoesNotLowerHPDamage
#// Ruling 2026-12-23 (owner): a change to POWER never changes damage dealt from remaining HP. SOR_071 Electrostaff:
#// "While attached unit is defending, the attacker gets -1/-0." Accepting deals the remaining HP, 4.
## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: IC27_103:1:2
WithP2GroundArena: SOR_046:1:0
WithP2GroundArenaUpgrade: 0:SOR_071

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4

---

# Control_DefenderPenalty_LowersPowerDamage
#// The pair: declining deals by power, 3 + Raid 3 - 1 = 5.
## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: IC27_103:1:2
WithP2GroundArena: SOR_046:1:0
WithP2GroundArenaUpgrade: 0:SOR_071

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:NO

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:5

---

# BasePenalty_DoesNotLowerHPDamage
#// ASH_054 Pointless to Resist: "-3/-0 while attacking a base." By power 6 - 3 = 3; by HP still 5.
## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: IC27_103:1:1
WithP1GroundArenaUpgrade: 0:ASH_054

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:YES

## EXPECT
P2BASEDMG:5

---

# BonusForThisAttack_DoesNotRaiseHPDamage
#// SOR_220 Surprise Strike: "+3/+0 for this attack." By power 3 + 3 + Raid 3 = 9; by HP still 5.
## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: IC27_103:1:1
WithP1Hand: SOR_220
WithP1Resources: 6

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:YES

## EXPECT
P2BASEDMG:5

---

# DealtAfterTheDefender_UsesHPLeftThen
#// IC27_142 Greedo deals after the defender: SOR_063 hits him for 2 first (3 HP -> 1), so by HP he deals 1.
## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: IC27_142:1:0
WithP2GroundArena: SOR_063:1:0

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:YES

## EXPECT
P1NODECISION
P2GROUNDARENAUNIT:0:DAMAGE:1
P1GROUNDARENAUNIT:0:DAMAGE:2

---

# BabuFrik_BasePenaltyDoesNotLowerHPDamage
#// LOF_206 Babu Frik is the same replacement ("damage equal to its remaining HP instead of its power"), so the same
#// ruling holds: the Droid SOR_188 (1/3) under ASH_054 (-3/-0 while attacking a base) still deals 3.
## GIVEN
CommonSetup: bbk/bbk/{
  myLeader:JTL_001;
  theirBase:SOR_021
}
SkipPreGame: true
P1OnlyActions: true
WithP1GroundArena: LOF_206:1:0
WithP1GroundArena: SOR_188:1:0
WithP1GroundArenaUpgrade: 1:ASH_054
## WHEN
- P1>UseUnitAbility:myGroundArena-0
- P1>AnswerDecision:myGroundArena-1
## EXPECT
P2BASEDMG:3
