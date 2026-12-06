# Front_PlaysAUnit_ThenDiscardsAJediFromTheTop3
#// SKY_014 Rey - All The Jedi (Leader, Ground 5/8, cost 7, [Aggression,Heroism], Force/Jedi/Resistance)
#// FRONT: "Action [Exhaust]: Play a unit (paying its cost). If you do, search the top 3 cards of your deck for a Jedi card and discard it. (Put the other cards on the bottom of your deck in a random order.)" · Epic: deploy at 7+ resources.
#// DEPLOYED: "When Deployed: You may inherit Jedi. This unit uses the 'When Played' abilities of the inherited card as if she were just played. / On Attack: You may inherit Jedi. This unit uses the 'On Attack' abilities of the inherited card."
#//
#// COVERAGE (FRONT): offer=Front_Offer_AffordableHandUnitsOnly (pool, N+1) + the search pick itself · decline=Front_SoftPass_DeclinePlay_NoSearch ("If you do" gates the search) + Front_NoJediInTheTop3_NothingDiscarded
#//   boundary=Front_JediIs3rd_Found (here) vs Front_JediIs4th_NotFound (the "top 3" edge as a PAIR) · value-class=Front_AnyJediCard_AnEventCounts ("a Jedi CARD", any type)
#//   no-valid-target=Front_NoAffordableUnit_NothingPlayed_NoSearch · reqboundary=Front_RequestBoundary_SearchPickSurvives · rider=Front_PlayedUnitsWhenPlayedStillResolves
#//   cost=exhaust only (Front_Offer…: leader exhausted, resources untouched until the unit is paid) · control=N/A (a leader cannot be taken; "your hand/deck" are the controller's)
#// COVERAGE (DEPLOYED, When Deployed): offer=WhenDeployed_NoJediInDiscard_NoPrompt (pool) · decline=WhenDeployed_Decline_NothingPurged · payoff=WhenDeployed_InheritedWhenPlayed_RunsAsIfJustPlayed (Rey is "this unit")
#//   scope=WhenDeployed_OnlyWhenPlayedAbilitiesAreUsed (an On-Attack-only card does nothing) + WhenDeployed_AnEventHasNoWhenPlayedAbility (an inherited event does nothing) + WhenDeployed_TheConditionIsEvaluatedNow (LOF_145's initiative gate)
#//   reqboundary=WhenDeployed_AnswerSurvivesARequestBoundary · epic=Deployed_Epic_BlockedAtSix vs Deployed_Epic_DeploysAtSeven
#// COVERAGE (DEPLOYED, On Attack): offer=OnAttack_NoJediInDiscard_NoPrompt · decline=OnAttack_Decline_NothingPurged · payoff=OnAttack_InheritedOnAttack_IsUsed (+ OnAttack_InheritedAaylaOnAttack_ArmsTheNextJediReady)
#//   scope=OnAttack_OnlyOnAttackAbilitiesAreUsed (a When-Played-only card does nothing) · reqboundary=OnAttack_AnswerSurvivesARequestBoundary
#//   modes=2P (no player reference besides "you"/"your discard pile", no friendly/enemy wording) · lost-abilities=engine gate (a unit that lost all abilities fires no When Deployed / On Attack at all) · control-change=N/A (a leader unit cannot be taken)
#//
#// The positive: P1 (3 resources) uses Rey's front Action: plays LOF_144 Jedi Starfighter (cost 2) from hand, and the search of the top 3 (SOR_063, SOR_063, LOF_093 Gungi — a Jedi) finds Gungi as the THIRD card and discards it; the other two go to the bottom.
## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:3;handCardIds:LOF_144}
P1OnlyActions: true
WithP1Deck: [SOR_063 SOR_063 LOF_093 SOR_095 SOR_095]

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:LOF_093

## EXPECT
P1SPACEARENAUNIT:0:CARDID:LOF_144
P1LEADER:EXHAUSTED
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:LOF_093
P1DECKCOUNT:4
P1HANDCOUNT:0
P1NODECISION

---

# Front_Offer_AffordableHandUnitsOnly
#// OFFER for the play: with 3 resources the affordable units are LOF_144 (cost 2) and LOF_145 (cost 3); SOR_164 Wampa (cost 4) is unaffordable and SOR_073 Moment of Peace is an event — neither is offered.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:3;handCardIds:LOF_144,LOF_145,SOR_164,SOR_073}
P1OnlyActions: true

## WHEN
- P1>UseLeaderAbility

## EXPECT
P1SELECTABLEEXACT:myHand-0&myHand-1
P1LEADER:EXHAUSTED

---

# Front_SoftPass_DeclinePlay_NoSearch
#// "If you do": the play is a "may" here (as Lando JTL_003): declining it plays nothing and — the rider being gated on the play — searches nothing. The leader is still exhausted; hand and deck are untouched.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:3;handCardIds:LOF_144}
P1OnlyActions: true
WithP1Deck: [SOR_063 SOR_063 LOF_093 SOR_095]

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:-

## EXPECT
P1LEADER:EXHAUSTED
P1HANDCOUNT:1
P1DECKCOUNT:4
P1DISCARDCOUNT:0
P1NODECISION

---

# Front_NoJediInTheTop3_NothingDiscarded
#// The search may find nothing: no Jedi among the top 3 (a Jedi sits 4th). The unit is still played; the pick is empty, nothing is discarded, and all 3 peeked cards go back to the bottom (deck count unchanged).

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:3;handCardIds:LOF_144}
P1OnlyActions: true
WithP1Deck: [SOR_063 SOR_063 SOR_063 LOF_093 SOR_095]

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:

## EXPECT
P1SPACEARENAUNIT:0:CARDID:LOF_144
P1DISCARDCOUNT:0
P1DECKCOUNT:5

---

# Front_JediIs4th_NotFound_EvenIfPicked
#// The other half of the "top 3" edge: the Jedi (LOF_093) is the 4th card, so it is NOT in range — picking it anyway is not a legal pick: nothing is discarded and the deck is unchanged.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:3;handCardIds:LOF_144}
P1OnlyActions: true
WithP1Deck: [SOR_063 SOR_063 SOR_063 LOF_093 SOR_095]

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:LOF_093

## EXPECT
P1DISCARDCOUNT:0
P1DECKCOUNT:5

---

# Front_AnyJediCard_AnEventCounts
#// "A Jedi CARD" — not "unit": TWI_250 Sword and Shield Maneuver is a Jedi EVENT in the top 3 and is a legal discard (the unit fillers are not).

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:3;handCardIds:LOF_144}
P1OnlyActions: true
WithP1Deck: [SOR_063 TWI_250 SOR_063 SOR_095]

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:TWI_250

## EXPECT
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:TWI_250
P1DECKCOUNT:3

---

# Front_NonJediCardInTheTop3_IsNotALegalPick
#// The search is "for a JEDI card": the top 3 hold a Jedi (LOF_093) AND non-Jedi fillers; picking a filler (SOR_063) is not legal — nothing is discarded and the deck is unchanged.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:3;handCardIds:LOF_144}
P1OnlyActions: true
WithP1Deck: [SOR_063 LOF_093 SOR_095 SOR_095]

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:SOR_063

## EXPECT
P1DISCARDCOUNT:0
P1DECKCOUNT:4

---

# Front_NoAffordableUnit_NothingPlayed_NoSearch
#// No unit can be paid for (the only unit in hand costs 4, P1 has 3): the action resolves to nothing — the leader is exhausted (the cost), no play, so no search ("if you do"), no prompt.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:3;handCardIds:SOR_164}
P1OnlyActions: true
WithP1Deck: [SOR_063 LOF_093 SOR_063]

## WHEN
- P1>UseLeaderAbility

## EXPECT
P1LEADER:EXHAUSTED
P1HANDCOUNT:1
P1DECKCOUNT:3
P1DISCARDCOUNT:0
P1NODECISION

---

# Front_PlayedUnitsWhenPlayedStillResolves
#// The play is a real play: LOF_193 Youngling Padawan's When Played ("The Force is with you") creates P1's Force token (P1 pays its 2 plus the off-aspect surcharge — 5 resources).

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:5;handCardIds:LOF_193}
P1OnlyActions: true
WithP1Deck: [SOR_063 SOR_063 SOR_063]

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:LOF_193
P1HASFORCE

---

# Front_RequestBoundary_SearchPickSurvives
#// The peeked set lives in the gamestate: a boundary after the play (search pending) and again after the pick, and the Jedi is still discarded (not milled, not lost).

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:3;handCardIds:LOF_144}
P1OnlyActions: true
WithP1Deck: [SOR_063 SOR_063 LOF_093 SOR_095 SOR_095]

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:LOF_093
- P1>SimulateRequestBoundary

## EXPECT
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:LOF_093
P1DECKCOUNT:4

---

# WhenDeployed_InheritedWhenPlayed_RunsAsIfJustPlayed
#// DEPLOYED, When Deployed: Rey deploys (7 resources), P1 inherits LOF_193 Youngling Padawan from the discard pile — it is PURGED — and Rey uses its "When Played" ability as if she were just played: the Force token is created.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:7}
P1OnlyActions: true
WithP1Discard: LOF_193

## WHEN
- P1>DeployLeader
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SKY_014
P1PURGEDCOUNT:1
P1PURGEDUNIT:0:CARDID:LOF_193
P1DISCARDCOUNT:0
P1HASFORCE

---

# WhenDeployed_Decline_NothingPurged
#// "You MAY inherit": declining ("-") purges nothing and uses nothing — the Jedi stays in the discard pile and no Force token is created.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:7}
P1OnlyActions: true
WithP1Discard: LOF_193

## WHEN
- P1>DeployLeader
- P1>AnswerDecision:-

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SKY_014
P1PURGEDCOUNT:0
P1DISCARDCOUNT:1
P1NOFORCE

---

# WhenDeployed_NoJediInDiscard_NoPrompt
#// No Jedi card in the discard pile (a SOR_095 only): nothing to inherit, so no prompt at all and nothing happens.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:7}
P1OnlyActions: true
WithP1Discard: SOR_095

## WHEN
- P1>DeployLeader

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SKY_014
P1NODECISION
P1PURGEDCOUNT:0
P1DISCARDCOUNT:1

---

# WhenDeployed_OnlyWhenPlayedAbilitiesAreUsed
#// Scope: Rey uses the inherited card's "When Played" abilities and nothing else. SKY_206 Aayla Secura has only an On Attack ability ("the next Jedi unit you play this phase enters play ready"): inheriting it at deploy purges it but runs nothing, so a Jedi
#// (LOF_093) P1 plays afterwards enters EXHAUSTED.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:9;handCardIds:LOF_093}
P1OnlyActions: true
WithP1Discard: SKY_206

## WHEN
- P1>DeployLeader
- P1>AnswerDecision:myDiscard-0
- P1>PlayHand:0

## EXPECT
P1PURGEDCOUNT:1
P1GROUNDARENAUNIT:1:CARDID:LOF_093
P1GROUNDARENAUNIT:1:EXHAUSTED

---

# WhenDeployed_AnEventHasNoWhenPlayedAbility
#// An EVENT has no "When Played" ability (its text is just its effect — the engine's registry is an implementation detail): inheriting TWI_250 Sword and Shield Maneuver ("give each friendly Trooper unit Raid 1 …") purges it and runs nothing — P1's
#// SOR_095 (a Trooper) gets no Raid.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:7}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1Discard: TWI_250

## WHEN
- P1>DeployLeader
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1PURGEDCOUNT:1
P1GROUNDARENAUNIT:0:KEYWORDVALUE:Raid:0
P1NODECISION

---

# WhenDeployed_TheConditionIsEvaluatedNow_WithTheInitiative
#// The inherited ability resolves "as if she were just played", conditions read NOW: LOF_145 Jedi Knight's "If you have the initiative, deal 2 damage to an enemy ground unit" — P1 has the initiative, so P2's SOR_046 takes 2. (No P1OnlyActions: it would override the initiative holder.)

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:7}
WithInitiativePlayer: 1
WithActivePlayer: 1
WithP1Discard: LOF_145
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>DeployLeader
- P1>AnswerDecision:myDiscard-0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:2

---

# WhenDeployed_TheConditionIsEvaluatedNow_WithoutTheInitiative
#// The pair: P2 holds the initiative when Rey deploys, so the inherited ability's condition fails and P2's SOR_046 takes nothing. (The Jedi is still purged.)

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:7}
WithInitiativePlayer: 2
WithActivePlayer: 1
WithP1Discard: LOF_145
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>DeployLeader
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1PURGEDCOUNT:1
P2GROUNDARENAUNIT:0:DAMAGE:0

---

# WhenDeployed_AnswerSurvivesARequestBoundary
#// The inherit pick is a pending decision: a fresh process between the deploy and the answer, and again after it, still purges the Jedi and creates the Force token.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:7}
P1OnlyActions: true
WithP1Discard: LOF_193

## WHEN
- P1>DeployLeader
- P1>SimulateRequestBoundary
- P1>AnswerDecision:myDiscard-0
- P1>SimulateRequestBoundary

## EXPECT
P1PURGEDCOUNT:1
P1HASFORCE

---

# OnAttack_InheritedOnAttack_IsUsed
#// DEPLOYED, On Attack: P1's deployed Rey (ground idx 0) attacks P2's base; P1 inherits LOF_144 Jedi Starfighter ("On Attack: You may deal 1 damage to a space unit") — purged — and Rey uses it: P1 picks P2's space SOR_237, which takes 1.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014:1:1:1}
P1OnlyActions: true
WithP1Discard: LOF_144
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:theirSpaceArena-0

## EXPECT
P1PURGEDCOUNT:1
P1PURGEDUNIT:0:CARDID:LOF_144
P1DISCARDCOUNT:0
P2SPACEARENAUNIT:0:DAMAGE:1

---

# OnAttack_InheritedAaylaOnAttack_ArmsTheNextJediReady
#// A second observable inherited On Attack: SKY_206 Aayla's "the next Jedi unit you play this phase enters play ready" — Rey attacks, inherits Aayla, and the LOF_093 Jedi P1 plays afterwards enters READY (without the inherit it would enter exhausted, as in
#// WhenDeployed_OnlyWhenPlayedAbilitiesAreUsed).

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014:1:1:1;myResources:9;handCardIds:LOF_093}
P1OnlyActions: true
WithP1Discard: SKY_206

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myDiscard-0
- P1>PlayHand:0

## EXPECT
P1PURGEDCOUNT:1
P1GROUNDARENAUNIT:1:CARDID:LOF_093
P1GROUNDARENAUNIT:1:READY

---

# OnAttack_AnUpgradeHasNoOnAttackAbilityOfItsOwn
#// An UPGRADE's quoted "On Attack" is text it GRANTS to its host, not an ability of the card: LOF_052 Jedi Trials ("attached unit gains: 'On Attack: Give an Experience token…'") inherited on attack is purged but runs nothing — no Experience token appears.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014:1:1:1}
P1OnlyActions: true
WithP1Discard: LOF_052

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1PURGEDCOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1NODECISION

---

# OnAttack_Decline_NothingPurged
#// Declining the inherit on attack: nothing purged, nothing used — the Starfighter stays in the discard pile and P2's space unit is untouched.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014:1:1:1}
P1OnlyActions: true
WithP1Discard: LOF_144
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:-

## EXPECT
P1PURGEDCOUNT:0
P1DISCARDCOUNT:1
P2SPACEARENAUNIT:0:DAMAGE:0

---

# OnAttack_NoJediInDiscard_NoPrompt
#// No Jedi card in the discard pile: no prompt; Rey's attack just resolves (the base takes her 5 power).

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014:1:1:1}
P1OnlyActions: true
WithP1Discard: SOR_095

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1NODECISION
P2BASEDMG:5
P1DISCARDCOUNT:1

---

# OnAttack_OnlyOnAttackAbilitiesAreUsed
#// Scope: the On Attack half uses On Attack abilities only. LOF_193 Youngling Padawan has only a When Played ability: inheriting it on attack purges it but creates no Force token.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014:1:1:1}
P1OnlyActions: true
WithP1Discard: LOF_193

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1PURGEDCOUNT:1
P1NOFORCE

---

# OnAttack_AnswerSurvivesARequestBoundary
#// A fresh process between the attack's inherit question and the answer, and again before the borrowed ability's own pick, still delivers the 1 damage.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014:1:1:1}
P1OnlyActions: true
WithP1Discard: LOF_144
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>SimulateRequestBoundary
- P1>AnswerDecision:myDiscard-0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:theirSpaceArena-0

## EXPECT
P2SPACEARENAUNIT:0:DAMAGE:1

---

# Deployed_Epic_BlockedAtSixResources
#// The boundary of "If you control 7 or more resources": at 6 the leader does not deploy.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:6}
P1OnlyActions: true
WithP1Discard: LOF_193

## WHEN
- P1>DeployLeader

## EXPECT
P1LEADER:NOTDEPLOYED
P1PURGEDCOUNT:0

---

# Deployed_Epic_DeploysAtSevenResources
#// The other half of the pair: at exactly 7 resources the Epic Action deploys Rey — a 5/8 ground leader unit.

## GIVEN
CommonSetup: rrw/bbk/{myLeader:SKY_014;myResources:7}
P1OnlyActions: true

## WHEN
- P1>DeployLeader

## EXPECT
P1LEADER:DEPLOYED
P1GROUNDARENAUNIT:0:CARDID:SKY_014
P1GROUNDARENAUNIT:0:POWER:5
P1GROUNDARENAUNIT:0:HP:8
