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
#// SEC_042 Cassian Andor: "While this unit is defending, the attacker gets -2/-0." The numbers are what THIS
#// attack would deal to THIS defender, not the attacker's stats.
## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: IC27_103:1:1
WithP2GroundArena: SEC_042:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1DECISIONNUMBERS:3,4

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
