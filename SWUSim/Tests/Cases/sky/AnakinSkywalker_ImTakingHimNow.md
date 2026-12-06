# WhenPlayed_BothModesOffered_EvenWithOneEnemy
#// COVERAGE: offer=BothModesOffered_EvenWithOneEnemy (mode menu tooltip) + SingleMode_OffersEveryEnemyUnitInBothArenas (target pool) · decline=N/A (structural: "Choose one" is mandatory — no "may")
#//           boundary=EachMode_TwoDamageIsLethalToTwoHP_NotToThree (2 HP dies / 3 HP survives at 2) + SingleMode five vs each-mode two on the SAME board (modes discriminated, not just one)
#//           no-valid-target=NoEnemyUnits_NoMenuNoEffect (both modes need an enemy unit, so no menu at all) · control=Control_StolenUnitIsFriendly_ControlledByEnemyIsEnemy (controller, not owner)
#//           interaction=Shield (single + each) · Ty Yorrick (single +1; each: ONE question, +1 to EACH) · Overwhelm (printed keyword: Overwhelm_PrintedKeywordSpillsOnAnAttack)
#//           reqboundary=Boundary_ModeAndTargetAcrossRequestBoundaries · modes=2P + TeamSuns_EnemyMeansOpponentsOnly + FFA_EachModeReachesEveryOpposingSeat (text says "enemy")
#//           dispatch=N/A (When Played on a unit: hand/discard/Smuggle plays all fire the one registry entry; no Piloting) · cost payment=generic play pipeline, nothing card-specific
#// SKY_154 Anakin Skywalker - I'm Taking Him Now! (Ground 7/5, cost 6, Aggression+Aggression+Heroism, unique, Force/Jedi/Republic) — "Overwhelm / When Played: Choose one: Either deal 5 damage to an enemy unit
#// or deal 2 damage to each enemy unit." One enemy unit on the board: the menu still opens (5 to it vs 2 to it are different modes) — answering is covered in the next sections.

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1DECISIONTOOLTIP:Choose_one__5_damage_to_an_enemy_unit_or_2_damage_to_each_enemy_unit

---

# SingleMode_Deals5_ToTheChosenEnemyOnly
#// Mode 1 on a board with two enemy units: SOR_046 (3/7) takes exactly 5, SEC_080 (3/3) is untouched, and Anakin himself is unhurt.

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP2GroundArena: [SOR_046:1:0 SEC_080:1:0]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal5ToOne
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENAUNIT:0:CARDID:SOR_046
P2GROUNDARENAUNIT:0:DAMAGE:5
P2GROUNDARENAUNIT:1:DAMAGE:0
P1GROUNDARENAUNIT:0:CARDID:SKY_154
P1GROUNDARENAUNIT:0:DAMAGE:0
P1NODECISION

---

# SingleMode_OffersEveryEnemyUnitInBothArenas_NoFriendlies
#// OFFER for mode 1: "an ENEMY unit" — both arenas, and never a friendly (P1's SOR_095 and Anakin are excluded). Left pending: two ground enemies and one space enemy.

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: [SOR_046:1:0 SEC_080:1:0]
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal5ToOne

## EXPECT
P1SELECTABLEEXACT:theirGroundArena-0&theirGroundArena-1&theirSpaceArena-0

---

# SingleMode_ShieldedTarget_AbsorbsAll
#// Ability damage is preventable: a Shield on the chosen SOR_046 absorbs the whole 5 — no damage, Shield spent.

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP2GroundArena: SOR_046:1:0
WithP2GroundArenaUpgrade: 0:SOR_T02

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal5ToOne

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:0
P2GROUNDARENAUNIT:0:SHIELDCOUNT:0

---

# SingleMode_LethalHit_Defeats_AndAbilityDamageSpillsNothingToTheBase
#// Five damage on SOR_128 (3/1) defeats it. Overwhelm is an ATTACK keyword — an ability's overkill never reaches the base (P2BASEDMG:0).

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal5ToOne

## EXPECT
P2GROUNDARENACOUNT:0
P2BASEDMG:0

---

# EachMode_Deals2ToEveryEnemy_BothArenas_FriendliesUntouched
#// Mode 2: every enemy unit in BOTH arenas takes exactly 2 (SOR_046, SEC_080, space SOR_193 3/4); P1's own SOR_095 and Anakin take nothing.

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: [SOR_046:1:0 SEC_080:1:0]
WithP2SpaceArena: SOR_193:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal2ToEach

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:2
P2GROUNDARENAUNIT:1:DAMAGE:2
P2SPACEARENAUNIT:0:DAMAGE:2
P1GROUNDARENAUNIT:0:DAMAGE:0
P1GROUNDARENAUNIT:1:CARDID:SKY_154
P1GROUNDARENAUNIT:1:DAMAGE:0
P1NODECISION

---

# EachMode_TwoDamageIsLethalToTwoHP_NotToThree
#// Boundary pair on the amount: SHD_110 Warzone Lieutenant (2/2, vanilla) is defeated by exactly 2, SEC_080 (3/3) survives at 2 damage. (A mode that dealt 5 would have killed both.)

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP2GroundArena: [SHD_110:1:0 SEC_080:1:0]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal2ToEach

## EXPECT
P2GROUNDARENACOUNT:1
P2GROUNDARENAUNIT:0:CARDID:SEC_080
P2GROUNDARENAUNIT:0:DAMAGE:2

---

# EachMode_ShieldAbsorbsOnlyThatUnitsShare
#// Per-unit prevention: SOR_046 carries a Shield (its share is absorbed, Shield spent); SEC_080 takes its 2.

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP2GroundArena: [SOR_046:1:0 SEC_080:1:0]
WithP2GroundArenaUpgrade: 0:SOR_T02

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal2ToEach

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:0
P2GROUNDARENAUNIT:0:SHIELDCOUNT:0
P2GROUNDARENAUNIT:1:DAMAGE:2

---

# NoEnemyUnits_NoMenuNoEffect
#// No valid target for EITHER mode (both need an enemy unit): the "Choose one" menu is not raised at all (a mode that can do nothing is not offered) and nothing dangles.
#// P1's own SOR_095 must be untouched; Anakin enters as a plain 7/5.

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1NODECISION
P1GROUNDARENAUNIT:1:CARDID:SKY_154
P1GROUNDARENAUNIT:1:POWER:7
P1GROUNDARENAUNIT:1:HP:5
P1GROUNDARENAUNIT:0:DAMAGE:0

---

# Overwhelm_PrintedKeywordSpillsOnAnAttack
#// The printed Overwhelm: a seated, ready Anakin (7/5) attacks P2's SOR_128 (3/1) and the excess 6 goes to P2's base.

## GIVEN
CommonSetup: rrw/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_154:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENACOUNT:0
P2BASEDMG:6

---

# TyYorrick_SingleMode_Accepted_AddsOne
#// HMW_185 Ty Yorrick: "If a friendly ability would deal damage, you may have that ability deal that much damage plus 1." Mode 1 with Ty accepted → 6 on SOR_046.

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP1GroundArena: HMW_185:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal5ToOne
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:6

---

# TyYorrick_EachMode_OneQuestion_PlusOneToEach
#// Owner ruling 2026-10-07 for "to each" abilities (Turbolaser Salvo / Caught in the Crossfire): ONE question for the whole instance, accepted → EACH enemy takes +1. Two enemies (SOR_046, and SOR_063 — 4 HP, so it survives 3), a single
#// YES: both take 3 (not one 3 and one 2, and no second prompt).

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP1GroundArena: HMW_185:1:0
WithP2GroundArena: [SOR_046:1:0 SOR_063:1:0]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal2ToEach
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:3
P2GROUNDARENAUNIT:1:DAMAGE:3
P1NODECISION

---

# TyYorrick_EachMode_Declined_DealsExactlyTwo
#// The pair of the section above: Ty declined → exactly 2 to each.

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP1GroundArena: HMW_185:1:0
WithP2GroundArena: [SOR_046:1:0 SEC_080:1:0]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal2ToEach
- P1>AnswerDecision:NO

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:2
P2GROUNDARENAUNIT:1:DAMAGE:2

---

# Control_StolenUnitIsFriendly_ControlledByEnemyIsEnemy
#// "Enemy" follows the CONTROLLER. P1 controls a unit P2 owns (SOR_046) — friendly, untouched by mode 2; P2 controls a unit P1 owns (SEC_080) — an enemy, it takes 2. P2's own SOR_063 too.

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP1GroundArenaControlled: SOR_046:2
WithP2GroundArenaControlled: SEC_080:1
WithP2GroundArena: SOR_063:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal2ToEach

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SOR_046
P1GROUNDARENAUNIT:0:DAMAGE:0
P2GROUNDARENAUNIT:0:CARDID:SOR_063
P2GROUNDARENAUNIT:0:DAMAGE:2
P2GROUNDARENAUNIT:1:CARDID:SEC_080
P2GROUNDARENAUNIT:1:DAMAGE:2

---

# Boundary_ModeAndTargetAcrossRequestBoundaries
#// Every pick survives a fresh process: the mode menu is answered after one boundary, the target after another, and Anakin's identity (the damage source token) rides the continuation —
#// SOR_046 still takes exactly 5.

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
P1OnlyActions: true
WithP2GroundArena: [SOR_046:1:0 SEC_080:1:0]

## WHEN
- P1>PlayHand:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:Deal5ToOne
- P1>SimulateRequestBoundary
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:5
P2GROUNDARENAUNIT:1:DAMAGE:0

---

# TeamSuns_EnemyMeansOpponentsOnly_SinglePool
#// Text says "enemy" (opponents), so a TEAMMATE's unit is not offered for mode 1: seat 3 is P1's teammate; seats 2 and 4 are opponents. Pool = the two opponents' units only.

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
SkipPreGame: true
WithTeams: true
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP2GroundArena: SOR_046:1:0
WithP3GroundArena: SEC_080:1:0
WithP4GroundArena: SOR_063:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal5ToOne

## EXPECT
SEATCOUNT:4
P1SELECTABLEEXACT:p2GroundArena-0&p4GroundArena-0

---

# TeamSuns_EachMode_HitsBothOpponents_NotTheTeammate
#// Mode 2 in Team Suns: both opponents' units (seats 2 and 4) take 2; the TEAMMATE's SEC_080 (seat 3) takes nothing.

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
SkipPreGame: true
WithTeams: true
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP2GroundArena: SOR_046:1:0
WithP3GroundArena: SEC_080:1:0
WithP4GroundArena: SOR_063:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal2ToEach

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:2
P4GROUNDARENAUNIT:0:DAMAGE:2
P3GROUNDARENAUNIT:0:DAMAGE:0

---

# FFA_EachModeReachesEveryOpposingSeat
#// Every-player-for-themselves: all three other seats are enemies. Mode 2 puts 2 on each of seat 2's, seat 3's and seat 4's units (a hand-rolled seat-2-only loop would miss two).

## GIVEN
CommonSetup: rrw/bbk/{myResources:8;handCardIds:SKY_154}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP2GroundArena: SOR_046:1:0
WithP3GroundArena: SEC_080:1:0
WithP4GroundArena: SOR_063:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Deal2ToEach

## EXPECT
SEATCOUNT:4
P2GROUNDARENAUNIT:0:DAMAGE:2
P3GROUNDARENAUNIT:0:DAMAGE:2
P4GROUNDARENAUNIT:0:DAMAGE:2
