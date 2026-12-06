# WhenPlayed_ControlAnotherUnique_GivesExperienceToThisUnit
#// COVERAGE: offer=N/A (structural: a self-targeted token — nothing is chosen anywhere on the card) · decline=N/A (structural: no "you may", the token is mandatory)
#//           boundary=OnlyUnitOnBoard_NoToken (zero others) vs WhenPlayed_ControlAnotherUnique (one other) vs TwoOtherUniques_StillOneToken (two others) — the gate is "at least one", not a count
#//           control=Control_StolenUniqueCounts + Control_MyUniqueStolenByEnemy_NoToken ("you control" follows the CONTROLLER) · reqboundary=Boundary_TokenSurvivesARequestBoundary (no decision exists to cross; the token is the only state written)
#//           modes=2P,TeamSuns (text says "you control": self-only — a TEAMMATE's unique unit must NOT count, TeamSuns_TeammatesUniqueUnitDoesNotCount) · TwinSuns=N/A (no player reference)
#//           dispatch=N/A (one When Played registry entry; no Piloting/Smuggle/upgrade route) · valueclass=deployed leader unit / token unit / Clone copy / space arena below
#// SKY_058 Anakin Skywalker - Small Fry (2/3, Vigilance+Heroism, cost 2) — "When Played: If you control another Unique unit, give an Experience
#// token to this unit." P1 controls the unique SOR_049 Obi-Wan → Anakin (ground idx1) gets the token: UPGRADECOUNT 1, 3/4.

## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
P1OnlyActions: true
WithP1Hand: SKY_058
WithP1GroundArena: SOR_049:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:SKY_058
P1GROUNDARENAUNIT:1:UPGRADECOUNT:1
P1GROUNDARENAUNIT:1:POWER:3
P1GROUNDARENAUNIT:1:HP:4
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1NODECISION

---

# OnlyUnitOnBoard_NoToken_EvenThoughTheUndeployedLeaderIsUnique
#// "ANOTHER Unique unit": Anakin himself never counts, and P1's undeployed leader is unique but is not a UNIT. Nothing else is in play →
#// no token (2/3, no upgrades).

## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
P1OnlyActions: true
WithP1Hand: SKY_058

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SKY_058
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1GROUNDARENAUNIT:0:POWER:2
P1GROUNDARENAUNIT:0:HP:3
P1NODECISION

---

# NonUniqueFriendlyUnits_NoToken
#// The "Unique" gate is load-bearing: a non-unique printed unit (SOR_095) and a TOKEN unit (TWI_T01 Battle Droid) are both friendly units but
#// neither is Unique → no token.

## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
P1OnlyActions: true
WithP1Hand: SKY_058
WithP1GroundArena: SOR_095:1:0
WithP1GroundArena: TWI_T01:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:2:CARDID:SKY_058
P1GROUNDARENAUNIT:2:UPGRADECOUNT:0
P1NODECISION

---

# EnemyUniqueUnit_DoesNotCount_YouControl
#// "If YOU control": an ENEMY unique unit (SOR_049 on P2's side) is not enough.

## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
P1OnlyActions: true
WithP1Hand: SKY_058
WithP2GroundArena: SOR_049:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SKY_058
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1NODECISION

---

# UniqueUnitInTheSpaceArena_Counts
#// The check spans BOTH arenas: the only other unique unit is SOR_193 Millennium Falcon in the SPACE arena.

## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
P1OnlyActions: true
WithP1Hand: SKY_058
WithP1SpaceArena: SOR_193:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SKY_058
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1GROUNDARENAUNIT:0:POWER:3
P1NODECISION

---

# DeployedLeaderUnit_CountsAsAUniqueUnit
#// Every leader is unique, and a DEPLOYED leader is a unit: P1's deployed Luke (SOR_005, ground idx0) is the only other unique unit.

## GIVEN
CommonSetup: bbw/rrk/{myResources:2;myLeader:SOR_005:1:1:1}
P1OnlyActions: true
WithP1Hand: SKY_058

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SOR_005
P1GROUNDARENAUNIT:1:CARDID:SKY_058
P1GROUNDARENAUNIT:1:UPGRADECOUNT:1
P1NODECISION

---

# TwoOtherUniques_StillOneToken
#// "If you control another Unique unit" is a gate, not a count: two other unique units give exactly ONE token.

## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
P1OnlyActions: true
WithP1Hand: SKY_058
WithP1GroundArena: SOR_049:1:0
WithP1SpaceArena: SOR_193:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:SKY_058
P1GROUNDARENAUNIT:1:UPGRADECOUNT:1
P1GROUNDARENAUNIT:1:POWER:3
P1NODECISION

---

# Control_StolenUniqueCounts
#// "You control" follows the CONTROLLER, not the owner: P2's SOR_049 sits in P1's arena under P1's control → it counts.

## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
P1OnlyActions: true
WithP1Hand: SKY_058
WithP1GroundArenaControlled: SOR_049:2

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:SKY_058
P1GROUNDARENAUNIT:1:UPGRADECOUNT:1
P1NODECISION

---

# Control_MyUniqueStolenByEnemy_NoToken
#// The mirror: P1 OWNS the unique SOR_049 but P2 controls it (it sits in P2's arena). P1 controls no unique unit → no token.

## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
P1OnlyActions: true
WithP1Hand: SKY_058
WithP2GroundArenaControlled: SOR_049:1

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SKY_058
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1NODECISION

---

# CloneCopyOfAUniqueUnit_IsNotUnique_NoToken
#// TWI_116 Clone: "enter play as a copy … except it gains the Clone trait and is NOT UNIQUE". P1 plays a Clone copying P2's unique SHD_028
#// Doctor Pershing; the Clone carries Pershing's CardID (unique by data) but is not unique, so P1 controls NO Unique unit → Anakin gets no
#// token. (Clone costs 7 +2 off-aspect Command, Anakin 2 → 11 resources.)

## GIVEN
CommonSetup: bbw/rrk/{myResources:11}
P1OnlyActions: true
WithP1Hand: TWI_116
WithP1Hand: SKY_058
WithP2GroundArena: SHD_028:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirGroundArena-0
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SHD_028
P1GROUNDARENAUNIT:0:HASTRAIT:Clone
P1GROUNDARENAUNIT:1:CARDID:SKY_058
P1GROUNDARENAUNIT:1:UPGRADECOUNT:0
P1NODECISION

---

# Boundary_TokenSurvivesARequestBoundary
#// The token is the only state the ability writes. A fresh process after the play must still see it on Anakin (3/4, one upgrade).

## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
P1OnlyActions: true
WithP1Hand: SKY_058
WithP1GroundArena: SOR_049:1:0

## WHEN
- P1>PlayHand:0
- P1>SimulateRequestBoundary

## EXPECT
P1GROUNDARENAUNIT:1:UPGRADECOUNT:1
P1GROUNDARENAUNIT:1:POWER:3
P1GROUNDARENAUNIT:1:HP:4

---

# TeamSuns_TeammatesUniqueUnitDoesNotCount
#// Text says "you control", NOT "friendly": in Team Suns a TEAMMATE's unique unit (seat 3's SOR_049) is not P1's. P1 controls only a
#// non-unique SOR_095 → no token. (Seat 1 pays 2; seat 3 only needs a board.)

## GIVEN
CommonSetup: bbw/rrk/{myResources:2}
SkipPreGame: true
WithTeams: true
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1Hand: SKY_058
WithP1GroundArena: SOR_095:1:0
WithP3GroundArena: SOR_049:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:SKY_058
P1GROUNDARENAUNIT:1:UPGRADECOUNT:0
P1NODECISION
