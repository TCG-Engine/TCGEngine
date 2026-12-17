# WinScenario_Minus10_BaseSurvivesZero
#// Scenarios winScenario baseDamageAtLeast + suppressBaseDefeat: seat 2's base (Echo Base, 30 HP) is NOT defeated at 0 remaining HP.
#// 29 damage + a 3-power Marine = 32 → past 30, still no winner.
## GIVEN
CommonSetup: grw/grw/{theirBaseDamage:29}
SkipPreGame: true
WithScenarioDir: scenarios/fixtures
WithScenario: win-minus10
WithP1GroundArena: SOR_095:1:0
WithInitiativePlayer: 1
WithInitiativeClaimed: false
## WHEN
- P1>AttackGroundArena:0:BASE
## EXPECT
P2BASEMAXHP:30
P2BASEDMG:32
NOWINNER

---

# WinScenario_Minus10_WinsAtHpPlusTen
#// 37 + 3 = 40 = HP 30 + 10 → seat 1 wins.
## GIVEN
CommonSetup: grw/grw/{theirBaseDamage:37}
SkipPreGame: true
WithScenarioDir: scenarios/fixtures
WithScenario: win-minus10
WithP1GroundArena: SOR_095:1:0
WithInitiativePlayer: 1
WithInitiativeClaimed: false
## WHEN
- P1>AttackGroundArena:0:BASE
## EXPECT
P2BASEDMG:40
P1WIN

---

# WinScenario_Minus10_JustShortOfTheLineDoesNotWin
#// 36 + 3 = 39 < 40: one short, the game goes on.
## GIVEN
CommonSetup: grw/grw/{theirBaseDamage:36}
SkipPreGame: true
WithScenarioDir: scenarios/fixtures
WithScenario: win-minus10
WithP1GroundArena: SOR_095:1:0
WithInitiativePlayer: 1
WithInitiativeClaimed: false
## WHEN
- P1>AttackGroundArena:0:BASE
## EXPECT
P2BASEDMG:39
NOWINNER

---

# WinScenario_SuppressionIsPerSeat
#// Only seat 2's base is protected. Seat 1's base (29 damage) is hit by seat 2's Marine for 3 → defeated as usual → seat 2 wins.
## GIVEN
CommonSetup: grw/grw/{myBaseDamage:29}
SkipPreGame: true
WithScenarioDir: scenarios/fixtures
WithScenario: win-minus10
WithP2GroundArena: SOR_095:1:0
WithActivePlayer: 2
WithInitiativePlayer: 2
WithInitiativeClaimed: false
## WHEN
- P2>AttackGroundArena:0:BASE
## EXPECT
P2WIN

---

# WinScenario_OwnBaseDefeated_TheOwnerWins
#// "Kill your own base": seat 1's base (29 damage) is hit by seat 2's Marine → defeated → SEAT 1 wins (the normal rule would give it to seat 2).
## GIVEN
CommonSetup: grw/grw/{myBaseDamage:29}
SkipPreGame: true
WithScenarioDir: scenarios/fixtures
WithScenario: win-own-base
WithP2GroundArena: SOR_095:1:0
WithActivePlayer: 2
WithInitiativePlayer: 2
WithInitiativeClaimed: false
## WHEN
- P2>AttackGroundArena:0:BASE
## EXPECT
P1WIN

---

# WinScenario_OwnBaseDefeated_ControlWithoutAScenarioSeat2Wins
#// Control: the same board with no scenario → the ordinary rule, seat 2 wins.
## GIVEN
CommonSetup: grw/grw/{myBaseDamage:29}
SkipPreGame: true
WithP2GroundArena: SOR_095:1:0
WithActivePlayer: 2
WithInitiativePlayer: 2
WithInitiativeClaimed: false
## WHEN
- P2>AttackGroundArena:0:BASE
## EXPECT
P2WIN

---

# WinScenario_ControlsABigUnit_WinsAtRegroup
#// "Summon one big creature": seat 1 controls Darth Vader (cost 7 ≥ 7). Checked at the start of regroup (and after every action).
## GIVEN
CommonSetup: grw/grw
SkipPreGame: true
P1OnlyActions: true
WithScenarioDir: scenarios/fixtures
WithScenario: win-big-unit
WithP1GroundArena: SOR_087:1:0
## WHEN
- P1>Pass
## EXPECT
P1WIN

---

# WinScenario_ControlsABigUnit_ACheapUnitDoesNot
#// Control: a 2-cost Marine is not a 7-cost unit — no winner.
## GIVEN
CommonSetup: grw/grw
SkipPreGame: true
P1OnlyActions: true
WithScenarioDir: scenarios/fixtures
WithScenario: win-big-unit
WithP1GroundArena: SOR_095:1:0
## WHEN
- P1>Pass
## EXPECT
NOWINNER

---

# WinScenario_ControlsANamedUnit_Wins
#// controlsUnit by card id: a Battlefield Marine wins here.
## GIVEN
CommonSetup: grw/grw
SkipPreGame: true
P1OnlyActions: true
WithScenarioDir: scenarios/fixtures
WithScenario: win-named-unit
WithP1GroundArena: SOR_095:1:0
## WHEN
- P1>Pass
## EXPECT
P1WIN

---

# WinScenario_BothConditionsMetAtOnce_IsADraw
#// Both seats satisfy their own condition in the same check → a DRAW, never "seat 1 by loop order".
## GIVEN
CommonSetup: grw/grw
SkipPreGame: true
P1OnlyActions: true
WithScenarioDir: scenarios/fixtures
WithScenario: win-both
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_095:1:0
## WHEN
- P1>Pass
## EXPECT
DRAW

---

# WinScenario_ControlsANamedUnit_WinsTheMomentItIsPlayed
#// The win is decided at the END OF THE ACTION that puts the unit into play (SWUAfterAction), not only at regroup: seat 1 plays a
#// Battlefield Marine from hand (2 resources) and wins immediately.
## GIVEN
CommonSetup: grw/grw/{myResources:2;myhandCardIds:SOR_095}
SkipPreGame: true
WithScenarioDir: scenarios/fixtures
WithScenario: win-play-marine
WithInitiativePlayer: 1
WithInitiativeClaimed: false
## WHEN
- P1>PlayHand:0
## EXPECT
P1GROUNDCOUNT:1
P1WIN
