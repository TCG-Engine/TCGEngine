# Front_AttackWithAUnit_DealsRemainingHPNotPower
#// SKY_003 Kylo Ren - Force Majeure (Leader, Ground 3/7, cost 6, [Vigilance,Villainy], Force/First Order/Official)
#// FRONT: "Action [1 resource, Exhaust]: Attack with a unit. For this attack, it deals combat damage equal to its remaining HP instead of its power." · Epic: deploy at 6+ resources.
#// DEPLOYED: "While a friendly unit is attacking, you may have it deal combat damage equal to its remaining HP instead of its power."
#//
#// COVERAGE (FRONT): offer=Front_Offer_UnitsThatCanAttackNow · decline=N/A ("Attack with a unit" carries no "may"; the no-attacker case is Front_NoUnitCanAttack_CostPaid_ActionResolvesToNothing)
#//   quantity=Front_RemainingHPNotPrintedHP (a damaged attacker deals what is LEFT) + Front_ZeroPowerAttacker_DealsItsHP + Front_AttacksTheBase_UsesRemainingHP · duration=Front_TheReplacementIsForThisAttackOnly
#//   cost=Front_CannotPay_NoResource_LeaderStaysReady vs Front_ACreditPaysTheResource · reqboundary=Front_RequestBoundary_TwoAttackers_TurnPassesOnce · control=N/A (a leader cannot be taken; "a unit" = a unit you control)
#// COVERAGE (DEPLOYED): offer=Deployed_OfferRaisedForEachFriendlyAttack (tooltip, pending) · decline=Deployed_Decline_DealsPower (pair of Deployed_Accept_…) · quantity=Deployed_Accept_… (4 vs 2 power) + Deployed_KyloHimselfAttacks
#//   negative=Deployed_OnlyFriendlyAttackers_AnEnemyAttackIsNotOffered + Deployed_FrontSideOnly_NoOffer (undeployed) + Deployed_LostAbilities_NoOffer
#//   epic=Deployed_Epic_BlockedAtFiveResources vs Deployed_Epic_DeploysAtSixResources · reqboundary=Deployed_AnswerSurvivesARequestBoundary · dispatch=single-defender resolver (most) + Deployed_Maul_TwoDefenders (Darth Maul's two-defender resolver)
#//   modes=2P + TeamSuns_TeammatesAttack_KyloControllerDecides ("friendly" = the team, "you" = Kylo's controller) · TwinSuns=N/A (no opponent reference)
#//
#// The positive: P1's ready SOR_063 (2/4) attacks P2's SOR_046 (3/7) with the front Action: it deals its REMAINING HP (4), not its power (2). The action paid 1 resource and exhausted the leader.
## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003;myResources:1}
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4
P1LEADER:EXHAUSTED
P1RESAVAILABLE:0
P1GROUNDARENAUNIT:0:EXHAUSTED

---

# Front_RemainingHPNotPrintedHP
#// "REMAINING" HP: P1's SEC_080 (3/3) carries 1 damage → 2 remaining. It attacks the 3/7 SOR_046 and deals 2 (not its 3 power, not its 3 max HP).

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003;myResources:1}
P1OnlyActions: true
WithP1GroundArena: SEC_080:1:1
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:2

---

# Front_ZeroPowerAttacker_DealsItsHP
#// A 0-power attacker is the point of the replacement: SHD_028 Doctor Pershing (0/5) attacks SOR_046 and deals its 5 remaining HP.

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003;myResources:1}
P1OnlyActions: true
WithP1GroundArena: SHD_028:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:5

---

# Front_AttacksTheBase_UsesRemainingHP
#// The replacement is "combat damage", so it also applies to a BASE attack: SOR_063 (2/4) attacks P2's empty board (the base target auto-resolves) and deals 4 to the base.

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003;myResources:1}
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0

## WHEN
- P1>UseLeaderAbility

## EXPECT
P2BASEDMG:4
P1LEADER:EXHAUSTED

---

# Front_TheReplacementIsForThisAttackOnly
#// "For this attack": once it ends the unit is back to power. After the action's attack, P1 attacks AGAIN with a second ready unit (SOR_063 #2, an ordinary attack with no marker) and deals its power 2, not 4. The first attacker is exhausted, so
#// it can't be reused; the section pins that the marker does not leak onto the next attack.

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003;myResources:1}
P1OnlyActions: true
WithP1GroundArena: [SOR_063:1:0 SOR_063:1:0]
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:theirGroundArena-0
- P1>AttackGroundArena:1:0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:6

---

# Front_Offer_UnitsThatCanAttackNow
#// The attacker pick is left PENDING. Offered: the ready SOR_063 and the ready X-Wing (space). Excluded: the exhausted SEC_080, the ready LOF_044 (can never attack) and P2's unit (not yours).

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003;myResources:1}
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0
WithP1GroundArena: SEC_080:0:0
WithP1GroundArena: LOF_044:1:0
WithP1SpaceArena: SOR_237:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>UseLeaderAbility

## EXPECT
P1HASDECISION
P1SELECTABLEEXACT:myGroundArena-0&mySpaceArena-0
P1LEADER:EXHAUSTED
P1RESAVAILABLE:0

---

# Front_NoUnitCanAttack_CostPaid_ActionResolvesToNothing
#// The only unit is exhausted, so nothing can attack. The cost changes game state, so the action is still usable: the resource is spent, the leader exhausts, nothing is offered and the turn passes exactly once. (No P1OnlyActions — it would blind TURNPLAYER.)

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003;myResources:1}
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: SOR_063:0:0

## WHEN
- P1>UseLeaderAbility

## EXPECT
P1LEADER:EXHAUSTED
P1RESAVAILABLE:0
P1NODECISION
TURNPLAYER:2
NOEXTRAACTION

---

# Front_CannotPay_NoResource_LeaderStaysReady
#// The [1 resource] is a cost: with nothing to pay it the action is unavailable — the leader stays ready and nothing attacks.

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003;myResources:0}
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0

## WHEN
- P1>UseLeaderAbility

## EXPECT
P1LEADER:READY
P2BASEDMG:0
P1GROUNDARENAUNIT:0:READY
P1NODECISION

---

# Front_ACreditPaysTheResource
#// A Credit token pays an ability's resource cost: 0 ready resources + 1 Credit, and the action resolves (the SOR_063 attacks the base for 4).

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003;myResources:0}
P1OnlyActions: true
WithP1Credits: 1
WithP1GroundArena: SOR_063:1:0

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myTempZone-0

## EXPECT
P1CREDITCOUNT:0
P2BASEDMG:4
P1LEADER:EXHAUSTED

---

# Front_RequestBoundary_TwoAttackers_TurnPassesOnce
#// Two legal attackers, so the pick is a real prompt; the answer arrives in a later request. The second unit (SOR_063) attacks the base for 4 remaining HP, the first stays ready, and the turn passes exactly once.

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003;myResources:1}
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: [SOR_095:1:0 SOR_063:1:0]

## WHEN
- P1>UseLeaderAbility
- P1>SimulateRequestBoundary
- P1>AnswerDecision:myGroundArena-1

## EXPECT
P2BASEDMG:4
P1GROUNDARENAUNIT:0:READY
P1GROUNDARENAUNIT:1:EXHAUSTED
TURNPLAYER:2
NOEXTRAACTION

---

# Deployed_Accept_FriendlyAttackerDealsRemainingHP
#// DEPLOYED side: P1's Kylo Ren is deployed (ground idx 1, after the native units). P1's SOR_063 (idx 0, 2/4) attacks P2's SOR_046 (3/7); P1 is asked and accepts: it deals its remaining 4 HP instead of its 2 power.

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4
P1GROUNDARENAUNIT:1:CARDID:SKY_003
P1GROUNDARENAUNIT:0:CARDID:SOR_063

---

# Deployed_Decline_DealsPower
#// The pair: P1 declines — the SOR_063 deals its ordinary 2 power.

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:NO

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:2

---

# Deployed_OfferRaisedForEachFriendlyAttack
#// OFFER cell: a friendly unit attacking raises the question for Kylo's controller before combat damage — left pending so the question itself is inspectable (the defender is still undamaged).

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1DECISIONTOOLTIP:Have_this_unit_deal_combat_damage_equal_to_its_remaining_HP_instead_of_its_power?
P2GROUNDARENAUNIT:0:DAMAGE:0

---

# Deployed_KyloHimselfAttacks_IsAFriendlyUnitToo
#// "A friendly unit" includes the deployed leader himself: Kylo (3/7, ground idx 0) attacks SOR_046 (3/7) and, accepted, deals his remaining 7 — defeating it (his power 3 would not).

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENACOUNT:0

---

# Deployed_Accept_AttackingABase_UsesRemainingHP
#// The replacement also applies to a base attack: accepted, SOR_063 (2/4) deals 4 to P2's base (no other target, so the attack auto-resolves).

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:YES

## EXPECT
P2BASEDMG:4

---

# Deployed_OnlyFriendlyAttackers_AnEnemyAttackIsNotOffered
#// "While a FRIENDLY unit is attacking": when P2's SOR_046 attacks P1's SOR_063 no question is raised for P1 — P2's unit deals its power 3 normally (SOR_063 damage 3).

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
WithP1GroundArena: SOR_063:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>Pass
- P2>AttackGroundArena:0:0

## EXPECT
P1NODECISION
P1GROUNDARENAUNIT:0:DAMAGE:3

---

# Deployed_FrontSideOnly_NoOffer
#// The passive belongs to the DEPLOYED side: with Kylo undeployed (front side) a friendly attack raises no question — SOR_063 attacks and deals its power 2.

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003}
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1NODECISION
P2GROUNDARENAUNIT:0:DAMAGE:2

---

# Deployed_LostAbilities_NoOffer
#// A deployed Kylo that has lost all abilities no longer has the passive. P1 plays SOR_138 Force Lightning on its OWN deployed Kylo ("loses all abilities for this phase"), then attacks with SOR_063: no question is raised and it deals
#// its power 2. (Force Lightning costs 3 here: Aggression is off-aspect for the Vigilance/Villainy fixture.)

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1;myResources:3;handCardIds:SOR_138}
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-1
- P1>AttackGroundArena:0:0

## EXPECT
P1NODECISION
P2GROUNDARENAUNIT:0:DAMAGE:2
---

# Deployed_AnswerSurvivesARequestBoundary
#// The YES rides an attack-duration marker written by the continuation: a fresh process between the question and the answer, and the attack still deals 4.

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: SOR_063:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4

---

# Deployed_Maul_TwoDefenders_FriendlyMaulMayDealRemainingHP
#// The two-defender resolver: P1's Darth Maul (TWI_135, 5/6 — attacks 2 units) attacks P2's two SOR_046 (3/7). Kylo's offer is accepted: Maul deals his 6 remaining HP to EACH defender, not his 5 power (damage 6 on each; 5 each without it).

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
P1OnlyActions: true
WithP1GroundArena: TWI_135:1:0
WithP2GroundArena: [SOR_046:1:0 SOR_046:1:0]

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:Units
- P1>AnswerDecision:theirGroundArena-0&theirGroundArena-1
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:6
P2GROUNDARENAUNIT:1:DAMAGE:6
---

# TeamSuns_TeammatesAttack_KyloControllerDecides
#// Text: "While a FRIENDLY unit is attacking, YOU may…" — the team's unit, the Kylo controller's choice. P1 (Kylo deployed) has a teammate in seat 3 whose SOR_063 attacks P2's SOR_046: the question goes to P1 (seat 3 is not asked), and
#// P1's YES makes the teammate's unit deal its remaining 4.

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003:1:1:1}
SkipPreGame: true
WithTeams: true
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 3
WithInitiativeClaimed: true
WithActivePlayer: 3
WithP3GroundArena: SOR_063:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P3>AttackGroundArena:0:p2GroundArena-0
- P1>AnswerDecision:YES

## EXPECT
SEATCOUNT:4
P2GROUNDARENAUNIT:0:DAMAGE:4

---

# Deployed_Epic_BlockedAtFiveResources
#// The boundary of "If you control 6 or more resources": at 5 the leader does not deploy.

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003;myResources:5}
P1OnlyActions: true

## WHEN
- P1>DeployLeader

## EXPECT
P1LEADER:NOTDEPLOYED

---

# Deployed_Epic_DeploysAtSixResources
#// The other half of the pair: at exactly 6 resources the Epic Action deploys the leader — a 3/7 ground leader unit.

## GIVEN
CommonSetup: bbk/rrk/{myLeader:SKY_003;myResources:6}
P1OnlyActions: true

## WHEN
- P1>DeployLeader

## EXPECT
P1LEADER:DEPLOYED
P1GROUNDARENAUNIT:0:CARDID:SKY_003
P1GROUNDARENAUNIT:0:POWER:3
P1GROUNDARENAUNIT:0:HP:7
