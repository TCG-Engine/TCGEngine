# Inherit_Offer_OnlyJediOrMandalorianCards
#// SKY_035 Grogu (Child of Two Worlds) — "When Played: You may inherit Jedi or Mandalorian. If you inherit Jedi, deal 2 damage to
#// a unit and 2 damage to a base. If you inherit Mandalorian, give an Experience token to this unit and to another friendly unit."
#// Preview card: no official ruling exists. USER RULING (2026-12-29): you pick ONE payoff — a card with BOTH traits (ASH_208
#// Sabine Wren) asks "Jedi or Mandalorian?" and gives only that one. A JUDGE CLARIFICATION IS PENDING; if it says both, the
#// BothTraits_* sections are the ones to rewrite.
#// COVERAGE: offer=Inherit_Offer_* / Jedi_UnitOffer_* / Jedi_BaseOffer_* / Mandalorian_Offer_OtherFriendliesOnly
#//           decline=Decline_NothingPurged_NothingHappens (the two payoffs carry no "may": they are mandatory once a card is purged)
#//           boundary=Mandalorian_NoOtherFriendly_GroguStillGetsOne / Jedi_OnlyGrogu_HitsHimself (the zero-other-unit edges; no numeric threshold)
#//           control=N/A (structural: the discard pile is the caster's own and the only ability is a When Played)
#//           reqboundary=RequestBoundary_Jedi / RequestBoundary_BothTraits
#//           modes=2P,TwinSuns ("a unit" / "a base" reach far seats),TeamSuns ("another friendly unit")
#// Fixtures: SOR_049 Obi-Wan (Jedi unit) · TWI_250 (Jedi event) · SOR_142 Sabine (Mandalorian unit) · SHD_069 Foundling
#// (Mandalorian upgrade) · ASH_208 Sabine (both) · SOR_095 (neither).

## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: [SOR_095 SOR_049 SOR_142 TWI_250 SHD_069 ASH_208]

## WHEN
- P1>PlayHand:0

## EXPECT
P1SELECTABLEEXACT:myDiscard-1&myDiscard-2&myDiscard-3&myDiscard-4&myDiscard-5

---

# Inherit_Offer_ATraitTheEnemyStrippedIsNotOffered
#// HMW_108 The First Legion: "Enemy cards, including those not in play, lose that trait for this phase." After the opponent names
#// Jedi, the Jedi card in my discard pile is not a Jedi card, so only the Mandalorian one can be inherited.
## GIVEN
CommonSetup: grw/grk/{myResources:2;handCardIds:SKY_035}
WithActivePlayer: 2
WithP2GroundArena: HMW_108:1:0
WithP1Discard: [SOR_049 SOR_142]

## WHEN
- P2>AttackGroundArena:0:BASE
- P2>AnswerDecision:Jedi
- P1>PlayHand:0

## EXPECT
P1SELECTABLEEXACT:myDiscard-1

---

# Decline_NothingPurged_NothingHappens
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: [SOR_049 SOR_142]
WithP1GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:-

## EXPECT
P1NODECISION
P1PURGEDCOUNT:0
P1DISCARDCOUNT:2
P1BASEDMG:0
P2BASEDMG:0
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1GROUNDARENAUNIT:1:CARDID:SKY_035
P1GROUNDARENAUNIT:1:UPGRADECOUNT:0
P1GROUNDARENAUNIT:1:DAMAGE:0

---

# NoJediOrMandalorianInDiscard_NoPrompt
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: SOR_095
WithP1GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1NODECISION
P1PURGEDCOUNT:0
P1DISCARDCOUNT:1
P1GROUNDARENACOUNT:2
P1GROUNDARENAUNIT:1:UPGRADECOUNT:0
P1RESAVAILABLE:0

---

# Jedi_TwoToAUnitAndTwoToABase_NoExperience
#// A Mandalorian card stays in the pile as the control: inheriting Jedi gives no Experience.
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: [SOR_049 SOR_142]
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:theirGroundArena-0
- P1>AnswerDecision:theirBase-0

## EXPECT
P1NODECISION
P1PURGEDCOUNT:1
P1PURGEDUNIT:0:CARDID:SOR_049
P1DISCARDCOUNT:1
P2GROUNDARENAUNIT:0:DAMAGE:2
P2BASEDMG:2
P1BASEDMG:0
P1GROUNDARENAUNIT:0:DAMAGE:0
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1GROUNDARENAUNIT:1:UPGRADECOUNT:0

---

# Jedi_UnitOffer_EveryUnitIncludingFriendlyAndGrogu
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: SOR_049
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:0
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1SELECTABLEEXACT:myGroundArena-0&myGroundArena-1&theirGroundArena-0&theirSpaceArena-0

---

# Jedi_BaseOffer_EitherBase
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: SOR_049
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P1SELECTABLEEXACT:myBase-0&theirBase-0
#// One instruction: the unit has not taken its share yet.
P2GROUNDARENAUNIT:0:DAMAGE:0

---

# Jedi_MayHitYourOwnUnitAndOwnBase
#// A Jedi EVENT counts as a Jedi card (inherit reads the trait, not the card type).
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: TWI_250
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:myBase-0

## EXPECT
P1NODECISION
P1GROUNDARENAUNIT:0:DAMAGE:2
P2GROUNDARENAUNIT:0:DAMAGE:0
P1BASEDMG:2
P2BASEDMG:0

---

# Jedi_ShieldAbsorbsTheUnitDamage_BaseStillTakesTwo
#// "and", not "if you do": the base half does not depend on the unit taking damage.
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: SOR_049
WithP2GroundArena: SOR_046:1:0
WithP2GroundArenaUpgrade: 0:SOR_T02

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:theirGroundArena-0
- P1>AnswerDecision:theirBase-0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:0
P2GROUNDARENAUNIT:0:SHIELDCOUNT:0
P2BASEDMG:2

---

# Jedi_OnlyGrogu_HitsHimself
#// The damage is mandatory once a card is purged: with Grogu the only unit in play he takes it.
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: SOR_049

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:theirBase-0

## EXPECT
P1NODECISION
P1GROUNDARENAUNIT:0:CARDID:SKY_035
P1GROUNDARENAUNIT:0:DAMAGE:2
P2BASEDMG:2

---

# Jedi_LethalBaseDamage_GameEnds_NoFurtherPrompt
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035;theirBaseDamage:28}
P1OnlyActions: true
WithP1Discard: SOR_049
WithP1GroundArena: [SOR_095:1:0 SOR_046:1:0]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:myGroundArena-1
- P1>AnswerDecision:theirBase-0

## EXPECT
P1WIN
P1NODECISION
P2NODECISION

---

# Mandalorian_ExperienceToGroguAndOneOtherFriendly_NoDamage
#// A Jedi card stays in the pile as the control: inheriting Mandalorian deals no damage.
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: [SOR_049 SOR_142]
WithP1GroundArena: [SOR_095:1:0 SOR_046:1:0]
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-1
- P1>AnswerDecision:myGroundArena-1

## EXPECT
P1NODECISION
P1PURGEDCOUNT:1
P1PURGEDUNIT:0:CARDID:SOR_142
P1GROUNDARENAUNIT:2:CARDID:SKY_035
P1GROUNDARENAUNIT:2:UPGRADECOUNT:1
P1GROUNDARENAUNIT:2:POWER:3
P1GROUNDARENAUNIT:2:HP:5
P1GROUNDARENAUNIT:1:UPGRADECOUNT:1
P1GROUNDARENAUNIT:1:POWER:4
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P2GROUNDARENAUNIT:0:UPGRADECOUNT:0
P2GROUNDARENAUNIT:0:DAMAGE:0
P1BASEDMG:0
P2BASEDMG:0

---

# Mandalorian_Offer_OtherFriendliesOnly
#// Not Grogu ("another"), not the enemy unit ("friendly"). A Mandalorian UPGRADE counts as a Mandalorian card.
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: SHD_069
WithP1GroundArena: SOR_095:1:0
WithP1SpaceArena: SOR_237:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1SELECTABLEEXACT:myGroundArena-0&mySpaceArena-0

---

# Mandalorian_NoOtherFriendly_GroguStillGetsOne
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: SOR_142
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1NODECISION
P1GROUNDARENAUNIT:0:CARDID:SKY_035
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P2GROUNDARENAUNIT:0:UPGRADECOUNT:0

---

# BothTraits_AsksWhichOne
#// Sabine Wren is a Jedi AND a Mandalorian: purging her asks which one you inherited. Nothing has happened yet.
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: ASH_208
WithP1GroundArena: [SOR_095:1:0 SOR_046:1:0]
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1OPTIONHAS:Jedi
P1OPTIONHAS:Mandalorian
P1DECISIONTOOLTIP:Inherit_Jedi_or_Mandalorian?
P1PURGEDCOUNT:1
P1GROUNDARENAUNIT:2:UPGRADECOUNT:0
P2BASEDMG:0

---

# BothTraits_PickJedi_DamageOnly
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: ASH_208
WithP1GroundArena: [SOR_095:1:0 SOR_046:1:0]
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:Jedi
- P1>AnswerDecision:theirGroundArena-0
- P1>AnswerDecision:theirBase-0

## EXPECT
P1NODECISION
P2GROUNDARENAUNIT:0:DAMAGE:2
P2BASEDMG:2
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1GROUNDARENAUNIT:1:UPGRADECOUNT:0
P1GROUNDARENAUNIT:2:UPGRADECOUNT:0

---

# BothTraits_PickMandalorian_ExperienceOnly
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: ASH_208
WithP1GroundArena: [SOR_095:1:0 SOR_046:1:0]
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:Mandalorian
- P1>AnswerDecision:myGroundArena-1

## EXPECT
P1NODECISION
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1GROUNDARENAUNIT:1:UPGRADECOUNT:1
P1GROUNDARENAUNIT:2:CARDID:SKY_035
P1GROUNDARENAUNIT:2:UPGRADECOUNT:1
P1GROUNDARENAUNIT:2:DAMAGE:0
P2GROUNDARENAUNIT:0:DAMAGE:0
P1BASEDMG:0
P2BASEDMG:0

---

# BothTraits_OneStrippedByTheEnemy_NoChoice
#// The First Legion names Jedi: my Sabine Wren is only a Mandalorian now, so there is nothing to choose between.
## GIVEN
CommonSetup: grw/grk/{myResources:2;handCardIds:SKY_035}
WithActivePlayer: 2
WithP2GroundArena: HMW_108:1:0
WithP1Discard: ASH_208

## WHEN
- P2>AttackGroundArena:0:BASE
- P2>AnswerDecision:Jedi
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1NODECISION
P1GROUNDARENAUNIT:0:CARDID:SKY_035
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1

---

# BolsterResolvedFirst_GroguStillFoundAfterTheBoardShifts
#// SKY_212 Luke (Bolster 2, a Jedi) is defeated by his own Bolster before Grogu's When Played resolves: Grogu slides from index 2
#// to 1, and Luke lands in the discard pile as a second inheritable card. Inheriting the Mandalorian still finds Grogu.
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: SOR_142
WithP1GroundArena: [SKY_212:1:0 SOR_095:1:0]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-1
- P1>AnswerDecision:YES
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1NODECISION
P1GROUNDARENACOUNT:2
P1GROUNDARENAUNIT:1:CARDID:SKY_035
P1GROUNDARENAUNIT:1:UPGRADECOUNT:3
P1GROUNDARENAUNIT:0:CARDID:SOR_095
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1

---

# RequestBoundary_Jedi
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: SOR_049
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:myDiscard-0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:theirGroundArena-0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:theirBase-0

## EXPECT
P1NODECISION
P2GROUNDARENAUNIT:0:DAMAGE:2
P2BASEDMG:2

---

# RequestBoundary_BothTraits
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
P1OnlyActions: true
WithP1Discard: ASH_208
WithP1GroundArena: [SOR_095:1:0 SOR_046:1:0]
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:myDiscard-0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:Mandalorian
- P1>SimulateRequestBoundary
- P1>AnswerDecision:myGroundArena-1

## EXPECT
P1NODECISION
P2GROUNDARENAUNIT:0:DAMAGE:0
P2BASEDMG:0
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1GROUNDARENAUNIT:1:UPGRADECOUNT:1
P1GROUNDARENAUNIT:2:CARDID:SKY_035
P1GROUNDARENAUNIT:2:UPGRADECOUNT:1

---

# TwinSuns_Jedi_FarSeatUnitAndFarSeatBase
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1Discard: SOR_049
WithP3GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:p3GroundArena-0
- P1>AnswerDecision:p4Base-0

## EXPECT
P3GROUNDARENAUNIT:0:DAMAGE:2
P4BASEDMG:2
P2BASEDMG:0
P3BASEDMG:0

---

# TeamSuns_Mandalorian_ATeammatesUnitIsFriendly
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1Discard: SOR_142
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:0
WithP3GroundArena: SOR_046:1:0
WithP4GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:p3GroundArena-0

## EXPECT
P3GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1GROUNDARENAUNIT:1:CARDID:SKY_035
P1GROUNDARENAUNIT:1:UPGRADECOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P2GROUNDARENAUNIT:0:UPGRADECOUNT:0
P4GROUNDARENAUNIT:0:UPGRADECOUNT:0

---

# TeamSuns_Mandalorian_Offer_TeamOnly
## GIVEN
CommonSetup: grw/rrk/{myResources:2;handCardIds:SKY_035}
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1Discard: SOR_142
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:0
WithP3GroundArena: SOR_046:1:0
WithP4GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1SELECTABLEEXACT:myGroundArena-0&p3GroundArena-0
