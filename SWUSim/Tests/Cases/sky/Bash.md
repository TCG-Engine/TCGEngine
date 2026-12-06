# Baseline_DealsItsRemainingHP_ExhaustedDealerStillWorks
#// COVERAGE: offer=Offer_DealerPoolExcludesLoneUnitInItsArena (step 1) + Offer_TargetPoolIsSameArena_IncludesFriendlies_ExcludesDealer (step 2)
#//           decline=N/A (structural: an event with no "may" — the no-legal-dealer case is NoOtherUnit_NoPromptNoEffect instead)
#//           quantity=DamagedDealer_RemainingNotPrintedHP / HPUpgradeCounts_RemainingIsCurrentHP (remaining HP ≠ power ≠ printed HP, each discriminated) + zero-adjacent boundary OneRemaining_DealsOne
#//           control=Control_StolenUnitIsAFriendlyDealer (controller, not owner, makes it "friendly") · reqboundary=Boundary_TargetPickSurvivesARequestBoundary
#//           interaction=ShieldedTarget_AbsorbsAll + Gorian is the dealer (bypass) / non-Underworld control + Ty Yorrick accepted/declined · valueclass=DeployedLeaderUnit_IsADealer
#//           modes=2P + TeamSuns_TeammatesUnitIsAFriendlyDealer / TeamSuns_TargetPoolHasEveryoneButTheDealer (text says "friendly") + FFA_FarSeatUnitsAreInThePool ("another unit in its arena" = any seat)
#//           dispatch=N/A (an event: one When Played registry entry, no Piloting/Smuggle route) · cost payment=generic play pipeline, nothing card-specific
#// SKY_139 Bash (Event, Command, Tactic, cost 3) — "A friendly unit deals damage equal to its remaining HP to another unit in its arena."
#// Baseline: P1's lone SOR_095 (3/3, EXHAUSTED — readiness is irrelevant to an ability's damage) is the only friendly and P2's SOR_046 (3/7) the only other
#// unit in the arena, so both picks auto-resolve: 3 damage lands on SOR_046 and the event goes to the discard pile.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArena: SOR_095:0:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P2GROUNDARENAUNIT:0:CARDID:SOR_046
P2GROUNDARENAUNIT:0:DAMAGE:3
P1GROUNDARENAUNIT:0:DAMAGE:0
P1DISCARDCOUNT:1
P1NODECISION

---

# DamagedDealer_RemainingNotPrintedHP
#// "REMAINING HP" is HP minus damage, not the printed HP and not the power. SOR_164 Wampa (4/5) carries 2 damage → remaining 3, so SOR_046 (3/7) takes
#// exactly 3 (printed HP would be 5, power 4). The dealer is not hurt by dealing.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArena: SOR_164:1:2
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:3
P1GROUNDARENAUNIT:0:DAMAGE:2

---

# OneRemaining_DealsOne
#// Boundary on the amount, the smallest a unit in play can have: SOR_095 (3/3) with 2 damage has 1 remaining HP, so it deals exactly 1 (not 0, not its 3 power).

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:2
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:1
P1GROUNDARENAUNIT:0:DAMAGE:2

---

# HPUpgradeCounts_RemainingIsCurrentHP
#// Remaining HP reads the CURRENT HP: SOR_164 Wampa (4/5) with an Experience token is 5/6, so it deals 6 to SOR_046 (3/7) — neither its 5 power nor its printed 5 HP.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArena: SOR_164:1:0
WithP1GroundArenaUpgrade: 0:SOR_T01
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:POWER:5
P1GROUNDARENAUNIT:0:HP:6
P2GROUNDARENAUNIT:0:DAMAGE:6

---

# Offer_DealerPoolExcludesLoneUnitInItsArena
#// OFFER for step 1. A friendly unit with NO other unit in its arena can't deal damage to anything, so it is not offered (the zero-effect-selection rule, as
#// Breach / Focus Fire). P1 has two ground units and a lone space unit (SOR_193, nothing else in space): only the two ground units are legal dealers.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArena: [SOR_095:1:0 SEC_080:1:0]
WithP1SpaceArena: SOR_193:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1SELECTABLEEXACT:myGroundArena-0&myGroundArena-1

---

# Offer_TargetPoolIsSameArena_IncludesFriendlies_ExcludesDealer
#// OFFER for step 2 ("ANOTHER unit in ITS arena"): the dealer is P1's SOR_095 (ground). The pool is every OTHER ground unit — P1's own SOR_063 AND P2's SOR_046 —
#// never the dealer itself and never the space unit (SOR_237) on P2's side. Two legal targets keep the pick from auto-resolving.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArena: [SOR_095:1:0 SOR_063:1:0]
WithP2GroundArena: SOR_046:1:0
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1SELECTABLEEXACT:myGroundArena-1&theirGroundArena-0

---

# FriendlyUnitIsALegalTarget_NoEnemyNeeded
#// "Another unit" is not "an enemy unit": with no enemy units at all, P1's two ground units are each a legal dealer for the other. P1 picks SOR_095 (dealer; remaining 3),
#// and the only other unit — its friendly SOR_046 — takes 3. (A Breach-style enemy-only pool would have no legal dealer here and fizzle.)

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArena: [SOR_095:1:0 SOR_046:1:0]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:SOR_046
P1GROUNDARENAUNIT:1:DAMAGE:3
P1GROUNDARENAUNIT:0:DAMAGE:0
P1NODECISION

---

# SpaceArena_HitsOnlySpaceUnits
#// The arena is the DEALER's: P1's lone friendly is SOR_237 (space, 2/3), so the target must be a space unit — P2's SOR_193 (3/4) takes 3, and P2's ground SOR_046 is untouched.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1SpaceArena: SOR_237:1:0
WithP2SpaceArena: SOR_193:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P2SPACEARENAUNIT:0:DAMAGE:3
P2GROUNDARENAUNIT:0:DAMAGE:0

---

# NoOtherUnit_NoPromptNoEffect
#// No valid target anywhere: P1's lone friendly (ground) shares its arena with nobody, and P2's only unit is in SPACE. No legal dealer → the event resolves as a clean
#// no-op (no dangling decision, no damage) and still goes to the discard pile.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1NODECISION
P1GROUNDARENAUNIT:0:DAMAGE:0
P2SPACEARENAUNIT:0:DAMAGE:0
P1DISCARDCOUNT:1

---

# ShieldedTarget_AbsorbsAll
#// Ability damage is preventable: a Shield on the target absorbs the whole instance (CR 8.31) — SOR_046 takes 0 and the Shield is spent.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:0
WithP2GroundArenaUpgrade: 0:SOR_T02

## WHEN
- P1>PlayHand:0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:0
P2GROUNDARENAUNIT:0:SHIELDCOUNT:0

---

# LethalHit_DefeatsTheTarget_NoOverwhelmExcessToTheBase
#// Remaining HP 5 from SOR_164 Wampa (HAS Overwhelm) kills SOR_128 (3/1). Bash is not an attack, so Overwhelm's excess never applies: P2's base takes nothing.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArena: SOR_164:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P2GROUNDARENACOUNT:0
P2BASEDMG:0
P1GROUNDARENAUNIT:0:DAMAGE:0

---

# GorianIsTheDealerSource_BypassesTheShield
#// The dealer is the damage SOURCE (CR 18.2a). With ASH_196 Gorian Shard's Corsair in play ("damage dealt by friendly Underworld cards is unpreventable"), SOR_247
#// Underworld Thug (2/3) deals its remaining 3 THROUGH a Shield on SOR_046: 3 damage, Shield intact. (Gorian is alone in space, so Thug is the only legal dealer.)

## GIVEN
CommonSetup: ggk/ggk/{myResources:12;handCardIds:SKY_139}
P1OnlyActions: true
WithP1SpaceArena: ASH_196:1:0
WithP1GroundArena: SOR_247:1:0
WithP2GroundArena: SOR_046:1:0
WithP2GroundArenaUpgrade: 0:SOR_T02

## WHEN
- P1>PlayHand:0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:3
P2GROUNDARENAUNIT:0:SHIELDCOUNT:1

---

# GorianInPlay_NonUnderworldDealer_ShieldHolds
#// CONTROL for the section above: Gorian in play but the dealer is SOR_095 (not Underworld) — the damage stays preventable and the Shield absorbs it.

## GIVEN
CommonSetup: ggk/ggk/{myResources:12;handCardIds:SKY_139}
P1OnlyActions: true
WithP1SpaceArena: ASH_196:1:0
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:0
WithP2GroundArenaUpgrade: 0:SOR_T02

## WHEN
- P1>PlayHand:0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:0
P2GROUNDARENAUNIT:0:SHIELDCOUNT:0

---

# TyYorrick_Accepted_AddsOneDamage
#// HMW_185 Ty Yorrick: "If a friendly ability would deal damage, you may have that ability deal that much damage plus 1." Bash is a friendly ability. Ty (4/5, the only friendly)
#// is the dealer with 5 remaining: accepted → 6 on SOR_046.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArena: HMW_185:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:6

---

# TyYorrick_Declined_DealsRemainingHPExactly
#// The pair of the section above: Ty declined → exactly the 5 remaining HP.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArena: HMW_185:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:NO

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:5

---

# Boundary_TargetPickSurvivesARequestBoundary
#// The dealer rides into the target step's continuation. P1's lone SOR_095 auto-picks as the dealer; the target pick (SOR_046 / SEC_080) is left pending across a fresh process, and
#// answering it afterwards must still deal the dealer's 3 and credit the right dealer.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: [SOR_046:1:0 SEC_080:1:0]

## WHEN
- P1>PlayHand:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENAUNIT:0:CARDID:SOR_046
P2GROUNDARENAUNIT:0:DAMAGE:3
P2GROUNDARENAUNIT:1:DAMAGE:0

---

# Control_StolenUnitIsAFriendlyDealer
#// "Friendly" follows the CONTROLLER: P2 owns this SOR_046 but P1 controls it (it sits in P1's arena), so it is P1's lone friendly dealer and deals its full 7 remaining HP to
#// P2's SOR_095 (3/3), which is defeated.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
P1OnlyActions: true
WithP1GroundArenaControlled: SOR_046:2
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:0:CARDID:SOR_046

---

# DeployedLeaderUnit_IsADealer
#// A deployed leader is a unit: P1's deployed Luke (SOR_005, 4/7) is the lone friendly dealer and deals 7 remaining HP to P2's SOR_046 (3/7), defeating it.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139;myLeader:SOR_005:1:1:1}
P1OnlyActions: true
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SOR_005
P2GROUNDARENACOUNT:0

---

# TeamSuns_TeammatesUnitIsAFriendlyDealer
#// Text says "friendly" (the TEAM), so in Team Suns a TEAMMATE's unit can be the dealer. P1 controls nothing; teammate seat 3's SOR_095 (3/3) is the only friendly unit and deals
#// 3 to P2's SOR_046.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
SkipPreGame: true
WithTeams: true
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP3GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
SEATCOUNT:4
P2GROUNDARENAUNIT:0:DAMAGE:3
P3GROUNDARENAUNIT:0:DAMAGE:0

---

# TeamSuns_TargetPoolHasEveryoneButTheDealer
#// "Another unit in its arena" spans the whole table, teammates and opponents alike. P1's SOR_095 is the dealer; seat 3 (teammate), seat 2 and seat 4 (opponents) each have
#// a ground unit — every one of them is in the target pool, the dealer is not. (P1 and the teammate are both friendly dealers, so the dealer pick comes first.)

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
SkipPreGame: true
WithTeams: true
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:0
WithP3GroundArena: SEC_080:1:0
WithP4GroundArena: SOR_063:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1SELECTABLEEXACT:p2GroundArena-0&p3GroundArena-0&p4GroundArena-0

---

# FFA_FarSeatUnitsAreInThePool
#// Every-player-for-themselves (no teams): the target pool is every other ground unit on the table. P1's SOR_095 deals 3; seats 3 and 4 hold the only other units, and the pick of
#// the far seat-4 unit (SOR_046) lands there — not on seat 2 or 3.

## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:SKY_139}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0
WithP3GroundArena: SEC_080:1:0
WithP4GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:p4GroundArena-0

## EXPECT
SEATCOUNT:4
P4GROUNDARENAUNIT:0:DAMAGE:3
P3GROUNDARENAUNIT:0:DAMAGE:0
