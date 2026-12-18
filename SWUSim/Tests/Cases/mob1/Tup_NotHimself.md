# WhenPlayed_Deals1ToEachOtherGroundUnit_BothSides_NotTup
#// COVERAGE: offer=N/A (nothing is chosen: both clauses are mandatory blasts over a fixed pool; the pool is proven behaviourally by the per-board damage assertions) ·
#//           decline=N/A (no "may", no choice) · boundary=OneHpUnitDies_NextUnitStillHit (the UID-snapshot guard) / WhenDefeated_Exactly2DamageKillsA2HpUnit ·
#//           control=N/A (damage reads the target's own board position only; no owner-scoped zone or take-control interaction) ·
#//           reqboundary=N/A (no decision, no state written across one — both clauses resolve inline) ·
#//           modes=2P,TeamSuns (the pool is the WHOLE table; a teammate's unit is hit — the my*+their* trap) · TwinSuns=N/A (no player reference: "each ground unit" is every unit)
#// MOB1_002 Tup — SCENARIO-ONLY custom card (no official data, no ruling). "When Played: Deal 1 damage to each other ground unit. When Defeated: Deal 2 damage
#// to each ground unit." Shapes: SHD_158 Wild Rancor (When Played) and LOF_235 HK-87 (When Defeated).
#// Fixtures: SOR_046 Consular Security Force 3/7 (survives), LAW_180 Inspired Recruit 3/1 (dies), LAW_124 Industrious Team 4/7, SOR_237 Alliance X-Wing (space).

## GIVEN
CommonSetup: rrw/bbk/{myResources:7;handCardIds:MOB1_002}
P1OnlyActions: true
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENACOUNT:2
P1GROUNDARENAUNIT:0:DAMAGE:1
P1GROUNDARENAUNIT:1:CARDID:MOB1_002
P1GROUNDARENAUNIT:1:DAMAGE:0
P2GROUNDARENAUNIT:0:DAMAGE:1
P1NODECISION

---

# WhenPlayed_SpaceUnitsAndBasesAreUntouched
## GIVEN
CommonSetup: rrw/bbk/{myResources:7;handCardIds:MOB1_002}
P1OnlyActions: true
WithP1SpaceArena: SOR_237:1:0
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1SPACEARENAUNIT:0:DAMAGE:0
P2SPACEARENAUNIT:0:DAMAGE:0
P1BASEDMG:0
P2BASEDMG:0

---

# WhenPlayed_DefeatedUnitDoesNotSkipTheNextOne
#// The UID-snapshot guard: the 1-HP unit dies and the arena compacts, yet the unit that slides into its slot still takes its damage.
## GIVEN
CommonSetup: rrw/bbk/{myResources:7;handCardIds:MOB1_002}
P1OnlyActions: true
WithP2GroundArena: [LAW_180:1:0 SOR_046:1:0 SOR_046:1:0]

## WHEN
- P1>PlayHand:0

## EXPECT
P2GROUNDARENACOUNT:2
P2GROUNDARENAUNIT:0:DAMAGE:1
P2GROUNDARENAUNIT:1:DAMAGE:1

---

# WhenPlayed_NothingElseOnTheBoard_ResolvesCleanly
## GIVEN
CommonSetup: rrw/bbk/{myResources:7;handCardIds:MOB1_002}
P1OnlyActions: true

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:DAMAGE:0
P1NODECISION

---

# WhenDefeated_Deals2ToEachGroundUnit_BothSides_TupIsGone
#// Tup attacks LAW_124 (4/7) and dies to its 4 counter damage. Her When Defeated then hits every REMAINING ground unit for 2: the friendly SOR_046 takes 2,
#// and the enemy LAW_124 — already carrying Tup's 4 combat damage — ends on 6 (< its 7 HP).
## GIVEN
CommonSetup: rrw/bbk/{myResources:2}
P1OnlyActions: true
WithP1GroundArena: [MOB1_002:1:0 SOR_046:1:0]
WithP2GroundArena: LAW_124:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SOR_046
P1GROUNDARENAUNIT:0:DAMAGE:2
P2GROUNDARENAUNIT:0:DAMAGE:6

---

# WhenDefeated_Exactly2DamageKillsATwoHpUnit_And1HpUnitsAlsoDie
#// Boundary pair on the amount: a 3/2 unit dies to exactly 2, a 3/7 survives it. (Friendly LAW_180 3/1 also dies — the blast is not enemy-only.)
## GIVEN
CommonSetup: rrw/bbk/{myResources:2}
P1OnlyActions: true
WithP1GroundArena: [MOB1_002:1:0 LAW_180:1:0]
WithP2GroundArena: [LAW_124:1:0 SOR_046:1:0]

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1GROUNDARENACOUNT:0
P2GROUNDARENAUNIT:1:DAMAGE:2

---

# WhenDefeated_SpaceUnitsUntouched
## GIVEN
CommonSetup: rrw/bbk/{myResources:2}
P1OnlyActions: true
WithP1GroundArena: MOB1_002:1:0
WithP1SpaceArena: SOR_237:1:0
WithP2GroundArena: LAW_124:1:0
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1SPACEARENAUNIT:0:DAMAGE:0
P2SPACEARENAUNIT:0:DAMAGE:0

---

# TeamSuns_WhenPlayed_HitsTheTeammatesAndEveryOpponentsGroundUnits
#// The unqualified pool is the WHOLE table: seat 3 (teammate) and seats 2/4 (opponents) all take 1; Tup herself none.
## GIVEN
CommonSetup: rrw/bbk/{myResources:7;handCardIds:MOB1_002}
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_046:1:0
WithP3GroundArena: SOR_046:1:0
WithP4GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
SEATCOUNT:4
P1GROUNDARENAUNIT:0:DAMAGE:1
P2GROUNDARENAUNIT:0:DAMAGE:1
P3GROUNDARENAUNIT:0:DAMAGE:1
P4GROUNDARENAUNIT:0:DAMAGE:1
P1GROUNDARENAUNIT:1:DAMAGE:0

---

# WhenPlayed_TurnPasses_AfterTheWholeAbility
## GIVEN
CommonSetup: rrw/bbk/{myResources:7;handCardIds:MOB1_002}
WithActivePlayer: 1
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:1
TURNPLAYER:2
NOEXTRAACTION
