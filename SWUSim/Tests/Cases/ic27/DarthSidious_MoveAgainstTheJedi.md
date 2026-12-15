# RestoreThreeHeals_ThenDealsThreeToAnEnemyUnit
#// IC27_026 Darth Sidious (Move Against the Jedi) — 7 cost, 5/8, Vigilance+Villainy, Ground,
#//   Force/Separatist/Sith (unique). Restore 3 is printed (auto-wired).
#// Text: "When you heal damage from your base: Deal that much damage to an enemy unit."
#// His own Restore is the natural trigger. Base at 5 damage heals the full 3 (5 -> 2), so exactly 3
#// lands on the lone enemy unit.

## GIVEN
CommonSetup: bbk/bbk/{myBaseDamage:5}
P1OnlyActions: true
WithP1GroundArena: IC27_026:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1BASEDMG:2
P2BASEDMG:5
P2GROUNDARENAUNIT:0:CARDID:SOR_046
P2GROUNDARENAUNIT:0:DAMAGE:3

---

# BaseNearlyFull_HealsLess_SoDealsLess
#// THE CLAMP — the headline test. "That much" is the damage ACTUALLY healed, not the printed Restore
#// value. With only 1 damage on the base, Restore 3 heals 1 and the enemy unit takes 1, not 3.

## GIVEN
CommonSetup: bbk/bbk/{myBaseDamage:1}
P1OnlyActions: true
WithP1GroundArena: IC27_026:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1BASEDMG:0
P2GROUNDARENAUNIT:0:DAMAGE:1

---

# UndamagedBase_HealsNothing_DealsNothing
#// THE ZERO CASE: healing 0 is not "healing damage from your base", so nothing triggers at all.

## GIVEN
CommonSetup: bbk/bbk/{}
P1OnlyActions: true
WithP1GroundArena: IC27_026:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1BASEDMG:0
P2GROUNDARENAUNIT:0:DAMAGE:0
P1NODECISION

---

# EventHealsBase_AlsoTriggers
#// ANY heal from your base fires it, not only his own Restore (P-33 read it as "when you gain life").
#// LAW_133 Lost and Forgotten defeats the SEC_080 and heals 3 (5 -> 2); the surviving SOR_046 is then
#// the lone enemy unit, so the 3 auto-resolves onto it.

## GIVEN
CommonSetup: bbw/bgw/{myResources:6;myBaseDamage:5}
P1OnlyActions: true
WithP1GroundArena: IC27_026:1:0
WithP2GroundArena: SOR_046:1:0 SEC_080:1:0
WithP1Hand: LAW_133

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirGroundArena-1

## EXPECT
P1BASEDMG:2
P2GROUNDARENACOUNT:1
P2GROUNDARENAUNIT:0:CARDID:SOR_046
P2GROUNDARENAUNIT:0:DAMAGE:3

---

# NoEnemyUnit_HealStillHappens
#// NO-VALID-TARGET: the damage half fizzles cleanly with no enemy unit on the board, but the heal
#// (a separate keyword) still resolves — the two are not gated on each other.

## GIVEN
CommonSetup: bbk/bbk/{myBaseDamage:5}
P1OnlyActions: true
WithP1GroundArena: IC27_026:1:0

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1BASEDMG:2
P2BASEDMG:5
P1NODECISION

---

# ChoosesAmongMultipleEnemyUnits
#// With two enemy units this is a real choice, and only the chosen one takes the damage.
#// Both are chosen to SURVIVE 3 damage so the assertion reads a damage value rather than an
#// empty arena.

## GIVEN
CommonSetup: bbk/bbk/{myBaseDamage:5}
P1OnlyActions: true
WithP1GroundArena: IC27_026:1:0
WithP2GroundArena: SOR_046:1:0
WithP2SpaceArena: JTL_069:1:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:theirSpaceArena-0

## EXPECT
P1BASEDMG:2
P2GROUNDARENAUNIT:0:DAMAGE:0
P2SPACEARENAUNIT:0:CARDID:JTL_069
P2SPACEARENAUNIT:0:DAMAGE:3

---

# FriendlyUnitIsNotATarget
#// SCOPE: "an ENEMY unit" — with a friendly unit also on the board the damage must not be aimable at
#// it. Only the single enemy is eligible, so the choose auto-resolves onto it.

## GIVEN
CommonSetup: bbk/bbk/{myBaseDamage:5}
P1OnlyActions: true
WithP1GroundArena: IC27_026:1:0
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1BASEDMG:2
P1GROUNDARENAUNIT:1:CARDID:SOR_046
P1GROUNDARENAUNIT:1:DAMAGE:0
P2GROUNDARENAUNIT:0:DAMAGE:3

---

# FFA_OwnRestore_FarSeatEnemy_Triggers
#// P-68 repro (game 14266, 4 seats): enemy units sit ONLY on far seats (P3/P4). His own Restore 3 must still
#// deal 3 to an enemy unit there.

## GIVEN
CommonSetup: bbk/bbk/{myBaseDamage:5}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: IC27_026:1:0
WithP3GroundArena: SOR_046:1:0
WithP4GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:p2Base-0

## EXPECT
SEATCOUNT:4
P1BASEDMG:2
P1HASDECISION

---

# FFA_OwnRestore_ReactionResolvesBeforeCombatDamage
#// P-68 (game 14266, 4 seats): his own Restore is a BEGIN-ATTACK trigger, so "deal that much damage to an enemy unit"
#// is chosen and dealt BEFORE combat damage. It used to queue behind SWUCombatDamage: the defender died first and
#// the player was then asked to aim the 3 with a pool that still listed the corpse. Sidious (5 power) attacks P4's
#// SOR_128 (3/1): the prompt must be pending while the defender is STILL ALIVE and still a legal target.
#// Answering with P3's SOR_193 puts the 3 there; combat then kills the defender.

## GIVEN
CommonSetup: bbk/bbk/{myBaseDamage:5}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: IC27_026:1:0
WithP3SpaceArena: SOR_193:1:0
WithP3SpaceArena: JTL_069:1:0
WithP4GroundArena: SOR_128:1:0

## WHEN
- P1>AttackGroundArena:0:p4GroundArena-0

## EXPECT
SEATCOUNT:4
P1BASEDMG:2
P4GROUNDARENACOUNT:1
P1DECISIONTOOLTIP:Deal_3_damage_to_an_enemy_unit
P1SELECTABLEEXACT:p4GroundArena-0&p3SpaceArena-0&p3SpaceArena-1

---

# FFA_OwnRestore_AnswerThenCombatResolves
#// Same board, continued: the 3 lands on the chosen far-seat unit, THEN combat damage kills the defender.

## GIVEN
CommonSetup: bbk/bbk/{myBaseDamage:5}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: IC27_026:1:0
WithP3SpaceArena: SOR_193:1:0
WithP3SpaceArena: JTL_069:1:0
WithP4GroundArena: SOR_128:1:0

## WHEN
- P1>AttackGroundArena:0:p4GroundArena-0
- P1>AnswerDecision:p3SpaceArena-0

## EXPECT
P3SPACEARENAUNIT:0:CARDID:SOR_193
P3SPACEARENAUNIT:0:DAMAGE:3
P4GROUNDARENACOUNT:0
P1NODECISION

---

# FFA_OwnRestore_TheReactionMayFinishTheDefenderBeforeCombat
#// Because the 3 is dealt first it can KILL the defender outright: aimed at SOR_128 (1 HP), the defender dies to the
#// reaction and Sidious takes no counter-damage.

## GIVEN
CommonSetup: bbk/bbk/{myBaseDamage:5}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: IC27_026:1:0
WithP3SpaceArena: SOR_193:1:0
WithP4GroundArena: SOR_128:1:0

## WHEN
- P1>AttackGroundArena:0:p4GroundArena-0
- P1>AnswerDecision:p4GroundArena-0

## EXPECT
P4GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:0:DAMAGE:0
P1NODECISION
