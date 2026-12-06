# PlayFromDiscard_OnAUnitNamedKyloRen_PaysItsCost
#// COVERAGE: offer=HostPool_OnlyUnitsNamedKyloRen_EitherSide_AndTheEntryIsOffered (the Action's own host pool, N+1) + ActionEntry_EnabledOnlyWhileAKyloRenIsInPlay (the discard menu entry)
#//           decline=N/A (structural: the Action is a player-initiated play from the discard menu — not playing it IS declining; no prompt exists to refuse)
#//           negative=NoKyloRenInPlay_ActionUnavailable + NearMissName_KylosTieSilencerIsNotKyloRen (not named Kylo Ren / a Vehicle) + Unaffordable_… (greyed) · boundary=Boundary_ExactlyOneResource_Plays vs Unaffordable_NoResources_Greyed
#//           scope=FromHand_NoHostRestriction (the "on a unit named Kylo Ren" belongs to the ACTION; the plain play attaches to any non-Vehicle unit) + AttachRule_PoolExcludesVehicles
#//           value-class=KyloRenLeaderUnitDeployed_Counts (a deployed leader unit named Kylo Ren) + Kylo_EitherSide (an ENEMY Kylo Ren is a legal host) · stats=the +0/+2 is asserted in the baseline
#//           reqboundary=Boundary_HostPickSurvivesARequestBoundary (the restriction rides the pending host pick) · dispatch=discard Action (here) vs hand play (FromHand_…) — the discard play also pays full cost, nothing free
#//           control-change=N/A (the helmet is in YOUR discard pile and the live grant reads the viewer's board; a host's controller doesn't matter) · modes=2P (no player reference besides "your discard pile"; Kylo Ren on either side is a legal host)
#// SKY_250 Kylo Ren's Helmet - Reforged (Upgrade, cost 1, +0/+2, Villainy, unique, Item/Armor) — "Attach to a non-Vehicle unit. Action: Play this upgrade from your discard pile (paying its cost) on a unit named Kylo Ren."
#// P1's discard pile holds the Helmet; P1 controls Kylo Ren (LOF_229, 2/3) and a SOR_095. Playing it from the discard has one legal host (Kylo): it attaches (2/5), P1 pays 1 (3 of 4 resources left).

## GIVEN
CommonSetup: bbk/rrk/{myResources:4;discardCardIds:SKY_250}
P1OnlyActions: true
WithP1GroundArena: [LOF_229:1:0 SOR_095:1:0]

## WHEN
- P1>PlayFromDiscard:0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:LOF_229
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1GROUNDARENAUNIT:0:UPGRADE:0:CARDID:SKY_250
P1GROUNDARENAUNIT:0:POWER:2
P1GROUNDARENAUNIT:0:HP:5
P1GROUNDARENAUNIT:1:UPGRADECOUNT:0
P1DISCARDCOUNT:0
P1RESAVAILABLE:3
P1NODECISION

---

# ActionEntry_EnabledOnlyWhileAKyloRenIsInPlay
#// The discard-menu entry: with a Kylo Ren in play the Helmet shows its own Action (SKY_250.0), enabled.

## GIVEN
CommonSetup: bbk/rrk/{myResources:4;discardCardIds:SKY_250}
P1OnlyActions: true
WithP1GroundArena: LOF_229:1:0

## WHEN

## EXPECT
P1ACTIONENTRIES:myDiscard-0:EXACT:SKY_250.0
P1ACTIONENTRIES:myDiscard-0:ENABLED:SKY_250.0

---

# NoKyloRenInPlay_ActionUnavailable
#// The negative that proves the name gate: P1 and P2 control units, none named Kylo Ren. The Action is not offered and PlayFromDiscard is a full no-op (Helmet stays in the discard pile, nothing attached, no resources spent).

## GIVEN
CommonSetup: bbk/rrk/{myResources:4;discardCardIds:SKY_250}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayFromDiscard:0

## EXPECT
P1ACTIONENTRIES:myDiscard-0:NOT:SKY_250.0
P1DISCARDCOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P2GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1RESAVAILABLE:4
P1NODECISION

---

# NearMissName_KylosTieSilencerIsNotKyloRen
#// The only other "Kylo…" unit, IC27_063 Kylo's TIE Silencer (P1's space unit), does not qualify — it is not named Kylo Ren AND it is a Vehicle (never a legal host). STRUCTURAL: no non-Vehicle unit has a title that merely starts with "Kylo", so the exact-name test and the Vehicle rule can't be told apart here (a prefix-match mutant is equivalent); the section pins the outcome.

## GIVEN
CommonSetup: bbk/rrk/{myResources:4;discardCardIds:SKY_250}
P1OnlyActions: true
WithP1SpaceArena: IC27_063:1:0

## WHEN
- P1>PlayFromDiscard:0

## EXPECT
P1ACTIONENTRIES:myDiscard-0:NOT:SKY_250.0
P1DISCARDCOUNT:1
P1RESAVAILABLE:4

---

# HostPool_OnlyUnitsNamedKyloRen_EitherSide
#// OFFER for the Action's host pick: Kylo Ren units on BOTH sides are legal hosts (the text has no "friendly" — P1's LOF_229 and P2's SHD_141 Killing the Past), while P1's SOR_095 and P2's SOR_046 are not. Two legal hosts keep the pick open.

## GIVEN
CommonSetup: bbk/rrk/{myResources:4;discardCardIds:SKY_250}
P1OnlyActions: true
WithP1GroundArena: [LOF_229:1:0 SOR_095:1:0]
WithP2GroundArena: [SHD_141:1:0 SOR_046:1:0]

## WHEN
- P1>PlayFromDiscard:0

## EXPECT
P1SELECTABLEEXACT:myGroundArena-0&theirGroundArena-0

---

# EnemyKyloRen_IsAHost_AndTheUpgradeAttachesThere
#// The only Kylo Ren is the ENEMY's (P2's SHD_141, 6/7): it auto-picks as the host and the Helmet attaches to the enemy unit (P1 pays 1).

## GIVEN
CommonSetup: bbk/rrk/{myResources:4;discardCardIds:SKY_250}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SHD_141:1:0

## WHEN
- P1>PlayFromDiscard:0
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENAUNIT:0:UPGRADECOUNT:1
P2GROUNDARENAUNIT:0:HP:9
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1RESAVAILABLE:3

---

# KyloRenLeaderUnitDeployed_Counts
#// A deployed LEADER unit is "a unit named Kylo Ren" (P1's Kylo Ren LOF_001 deployed, ground idx 0): the Action is available and the Helmet attaches to it (the leader unit is the lone legal host).

## GIVEN
CommonSetup: bbk/rrk/{myResources:4;discardCardIds:SKY_250;myLeader:LOF_001:1:1:1}
P1OnlyActions: true

## WHEN
- P1>PlayFromDiscard:0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:LOF_001
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1RESAVAILABLE:3

---

# Boundary_ExactlyOneResource_Plays
#// The cost is the card's own 1 (paying its cost): with exactly 1 ready resource the Action is playable, 0 left.

## GIVEN
CommonSetup: bbk/rrk/{myResources:1;discardCardIds:SKY_250}
P1OnlyActions: true
WithP1GroundArena: LOF_229:1:0

## WHEN
- P1>PlayFromDiscard:0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1RESAVAILABLE:0

---

# Unaffordable_NoResources_Greyed
#// The pair: with 0 resources the entry is shown but DISABLED, and PlayFromDiscard does nothing (Helmet stays in the discard pile).

## GIVEN
CommonSetup: bbk/rrk/{myResources:0;discardCardIds:SKY_250}
P1OnlyActions: true
WithP1GroundArena: LOF_229:1:0

## WHEN
- P1>PlayFromDiscard:0

## EXPECT
P1ACTIONENTRIES:myDiscard-0:DISABLED:SKY_250.0
P1DISCARDCOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0

---

# FromHand_NoHostRestriction
#// The "on a unit named Kylo Ren" belongs to the ACTION, not the card: played from HAND the Helmet attaches to any non-Vehicle unit. P1's SOR_095 and P2's SOR_046 are both legal hosts (neither is Kylo Ren); P1's space SOR_237 (a Vehicle) is not.

## GIVEN
CommonSetup: bbk/rrk/{myResources:4;handCardIds:SKY_250}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1SpaceArena: SOR_237:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1SELECTABLEEXACT:myGroundArena-0&theirGroundArena-0

---

# Boundary_HostPickSurvivesARequestBoundary
#// The Kylo-only host pick is a pending decision: a fresh process between the discard play and the answer still only accepts the Kylo hosts, and the answered host (P2's SHD_141) gets the Helmet.

## GIVEN
CommonSetup: bbk/rrk/{myResources:4;discardCardIds:SKY_250}
P1OnlyActions: true
WithP1GroundArena: [LOF_229:1:0 SOR_095:1:0]
WithP2GroundArena: [SHD_141:1:0 SOR_046:1:0]

## WHEN
- P1>PlayFromDiscard:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1RESAVAILABLE:3
