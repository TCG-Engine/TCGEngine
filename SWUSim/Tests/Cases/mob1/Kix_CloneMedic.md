# WhenPlayed_Heal2_FromADamagedFriendlyUnit
#// COVERAGE: offer=WhenPlayed_Pool_DamagedFriendlyOnly_ExcludesEnemyUndamagedAndSelf / OnAttack_SelfExcluded · decline=WhenPlayed_Decline_NothingHealed / OnAttack_Decline
#//           boundary=HealMax2_Of3Damage / HealOnly1_Of1Damage_ClampNoAmountPrompt · control=N/A (the heal reads only the TARGET's own Damage; no owner-scoped
#//           zone, and a stolen Kix would still heal "another friendly unit" of its new controller — nothing seat-relative beyond the Team Suns pool, covered below)
#//           reqboundary=WhenPlayed_ReqBoundary_TargetThenAmount · modes=2P,TeamSuns (text says "friendly") · TwinSuns=N/A (no player reference: "friendly" is the team, "another" a unit)
#// MOB1_001 Kix — SCENARIO-ONLY custom card (no official data, no ruling). "When Played/On Attack: You may heal up (sic) up to 2 damage from
#// another friendly unit." Shape = TWI_044 Kashyyyk Defender / JTL_071 CR90: MAY-choose a damaged unit, then an amount 1..2 when 2 are healable.
#// Fixtures: SOR_095 Battlefield Marine 3/3, SOR_046 Consular Security Force 3/7, SOR_128 Death Star Stormtrooper (enemy).

## GIVEN
CommonSetup: bbw/rrk/{myResources:6;handCardIds:MOB1_001}
P1OnlyActions: true
WithP1GroundArena: SOR_046:1:3

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:2

## EXPECT
P1GROUNDARENACOUNT:2
P1GROUNDARENAUNIT:1:CARDID:MOB1_001
P1GROUNDARENAUNIT:0:DAMAGE:1
P1NODECISION

---

# WhenPlayed_HealLess_AmountOne
## GIVEN
CommonSetup: bbw/rrk/{myResources:6;handCardIds:MOB1_001}
P1OnlyActions: true
WithP1GroundArena: SOR_046:1:3

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:1

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:2

---

# WhenPlayed_TargetHasOnlyOneDamage_HealsItDirectly_NoAmountPrompt
#// Clamp: "up to 2" on a unit with 1 damage heals exactly 1 (never negative) and raises no pointless amount prompt.
## GIVEN
CommonSetup: bbw/rrk/{myResources:6;handCardIds:MOB1_001}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:1

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:0
P1NODECISION

---

# WhenPlayed_Heals_ExactlyTwo_OfTwoDamage_BoundaryPair
#// Boundary pair with the 3-damage section: 2 damage and a heal-2 leaves 0 (the cap is "up to 2", not "up to damage-1").
## GIVEN
CommonSetup: bbw/rrk/{myResources:6;handCardIds:MOB1_001}
P1OnlyActions: true
WithP1GroundArena: SOR_046:1:2

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:2

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:0

---

---

# WhenPlayed_Decline_NothingHealed
## GIVEN
CommonSetup: bbw/rrk/{myResources:6;handCardIds:MOB1_001}
P1OnlyActions: true
WithP1GroundArena: SOR_046:1:3

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:-

## EXPECT
P1GROUNDARENACOUNT:2
P1GROUNDARENAUNIT:0:DAMAGE:3
P1NODECISION

---

# WhenPlayed_NoDamagedFriendlyUnit_NoPrompt_EnemyDamageIsNotOffered
#// Only an ENEMY unit is damaged: "friendly" excludes it, so there is nothing to heal and no prompt at all.
## GIVEN
CommonSetup: bbw/rrk/{myResources:6;handCardIds:MOB1_001}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_095:1:2

## WHEN
- P1>PlayHand:0

## EXPECT
P1NODECISION
P2GROUNDARENAUNIT:0:DAMAGE:2

---

# WhenPlayed_Pool_DamagedFriendlyUnitsOnly
#// Pool discrimination: two damaged friendly units (ground + space) are offered; an UNDAMAGED friendly unit, a DAMAGED ENEMY unit and Kix
#// herself are not. Two legal targets so the pick does not auto-resolve.
## GIVEN
CommonSetup: bbw/rrk/{myResources:6;handCardIds:MOB1_001}
P1OnlyActions: true
WithP1GroundArena: [SOR_095:1:2 SOR_046:1:0]
WithP1SpaceArena: SOR_237:1:1
WithP2GroundArena: SOR_095:1:2

## WHEN
- P1>PlayHand:0

## EXPECT
P1SELECTABLEEXACT:myGroundArena-0&mySpaceArena-0

---

# OnAttack_Heal2_FromAnotherFriendlyUnit
#// The On Attack half of "When Played/On Attack": Kix attacks the (empty-board) base and heals another friendly unit.
## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
P1OnlyActions: true
WithP1GroundArena: [MOB1_001:1:0 SOR_046:1:3]

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myGroundArena-1
- P1>AnswerDecision:2

## EXPECT
P1GROUNDARENAUNIT:1:DAMAGE:1
P2BASEDMG:3

---

# OnAttack_KixHerselfIsNotATarget_AnotherMeansAnother
#// Kix is the DAMAGED one: with a second damaged friendly unit present the pool is exactly that unit (and with only Kix damaged there is no prompt).
## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
P1OnlyActions: true
WithP1GroundArena: [MOB1_001:1:2 SOR_095:1:1 SOR_046:1:2]

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1SELECTABLEEXACT:myGroundArena-1&myGroundArena-2

---

# OnAttack_OnlyKixDamaged_NoPrompt
## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
P1OnlyActions: true
WithP1GroundArena: [MOB1_001:1:1 SOR_095:1:0]

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1NODECISION
P1GROUNDARENAUNIT:0:DAMAGE:1
P2BASEDMG:3

---

# OnAttack_Decline_NothingHealed
## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
P1OnlyActions: true
WithP1GroundArena: [MOB1_001:1:0 SOR_046:1:3]

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:-

## EXPECT
P1GROUNDARENAUNIT:1:DAMAGE:3
P1NODECISION

---

# WhenPlayed_ReqBoundary_TargetThenAmount
#// A request boundary between the target pick and the amount answer: the pending amount must still heal the SAME unit.
## GIVEN
CommonSetup: bbw/rrk/{myResources:6;handCardIds:MOB1_001}
P1OnlyActions: true
WithP1GroundArena: [SOR_046:1:3 SOR_046:1:3]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-1
- P1>SimulateRequestBoundary
- P1>AnswerDecision:2

## EXPECT
P1GROUNDARENAUNIT:1:DAMAGE:1
P1GROUNDARENAUNIT:0:DAMAGE:3

---

# TeamSuns_FriendlyPoolIncludesTeammate_NotTheOpponents
#// "Friendly" is the TEAM: seat 3's damaged unit is offered alongside P1's; the opposing seats' damaged units (2 and 4) are not. The heal lands on seat 3's unit.
## GIVEN
CommonSetup: bbw/rrk/{myResources:6;handCardIds:MOB1_001}
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:2
WithP2GroundArena: SOR_095:1:2
WithP3GroundArena: SOR_046:1:3
WithP4GroundArena: SOR_046:1:3

## WHEN
- P1>PlayHand:0

## EXPECT
SEATCOUNT:4
P1SELECTABLEEXACT:myGroundArena-0&p3GroundArena-0

---

# TeamSuns_HealLandsOnTheTeammatesUnit
## GIVEN
CommonSetup: bbw/rrk/{myResources:6;handCardIds:MOB1_001}
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:2
WithP2GroundArena: SOR_095:1:2
WithP3GroundArena: SOR_046:1:3
WithP4GroundArena: SOR_046:1:3

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:p3GroundArena-0
- P1>AnswerDecision:2

## EXPECT
SEATCOUNT:4
P3GROUNDARENAUNIT:0:DAMAGE:1
P1GROUNDARENAUNIT:0:DAMAGE:2
P2GROUNDARENAUNIT:0:DAMAGE:2
P4GROUNDARENAUNIT:0:DAMAGE:3

---

# WhenPlayed_TurnPasses_AfterTheWholeAbility
#// The ability closes the action exactly once (no P1OnlyActions: TURNPLAYER is observable).
## GIVEN
CommonSetup: bbw/rrk/{myResources:6;handCardIds:MOB1_001}
WithActivePlayer: 1
WithP1GroundArena: SOR_046:1:3

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:2

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:1
TURNPLAYER:2
NOEXTRAACTION
