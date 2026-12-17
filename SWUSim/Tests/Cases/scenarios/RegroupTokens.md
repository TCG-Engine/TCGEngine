# RegroupScenario_AddsTokensEachRegroup
#// Scenarios: regroupScenario addToken runs at the start of EVERY regroup phase. Seat 1 (the Republic) gets 1 Clone Trooper,
#// seat 2 (the bot) 2 Battle Droids. One regroup → 1 and 2.
## GIVEN
CommonSetup: yrw/grw
SkipPreGame: true
P1OnlyActions: true
WithScenarioDir: scenarios/fixtures
WithScenario: regroup-tokens
## WHEN
- P1>Pass
## EXPECT
P1GROUNDCOUNT:1
P1GROUNDARENAUNIT:0:CARDID:TWI_T02
P2GROUNDCOUNT:2
P2GROUNDARENAUNIT:0:CARDID:TWI_T01

---

# RegroupScenario_NotAGameWithoutAScenarioGetsNothing
#// Control: the same state with no WithScenario — a regroup adds no tokens.
## GIVEN
CommonSetup: yrw/grw
SkipPreGame: true
P1OnlyActions: true
## WHEN
- P1>Pass
## EXPECT
P1GROUNDCOUNT:0
P2GROUNDCOUNT:0

---

# RegroupScenario_SecondRegroupAddsAgain
#// Two regroups → 2 Clone Troopers and 4 Battle Droids: the step is per regroup, not once per game, and not twice per regroup.
#// Round rollover idiom (core/MultiSeat_RoundTransitionResets): both seats pass, then both decline the resource prompt.
## GIVEN
CommonSetup: yrw/grw
SkipPreGame: true
WithActivePlayer: 1
WithInitiativePlayer: 1
WithGamePhase: ActionPhase
WithScenarioDir: scenarios/fixtures
WithScenario: regroup-tokens
## WHEN
- P1>Pass
- P2>Pass
- P1>AnswerDecision:-
- P2>AnswerDecision:-
- P1>Pass
- P2>Pass
## EXPECT
PHASE:RES
P1GROUNDCOUNT:2
P2GROUNDCOUNT:4

---

# RegroupScenario_TokensSurviveASaveAndReloadOnce
#// Undo / reload: SaveVersion → LoadVersion (UndoCycle) reconstructs every zone. The scenario's tokens must come back exactly
#// once — not lost, not doubled — and the NEXT regroup must still add exactly one more set (2 Clones, 4 Droids).
#// (An Undo of the phase-ending pass itself is not offered: the round has already turned, so this is the reachable form.)
## GIVEN
CommonSetup: yrw/grw
SkipPreGame: true
WithActivePlayer: 1
WithInitiativePlayer: 1
WithGamePhase: ActionPhase
WithScenarioDir: scenarios/fixtures
WithScenario: regroup-tokens
## WHEN
- P1>Pass
- P2>Pass
- P1>AnswerDecision:-
- P2>AnswerDecision:-
- P1>UndoCycle
- P1>Pass
- P2>Pass
## EXPECT
PHASE:RES
P1GROUNDCOUNT:2
P2GROUNDCOUNT:4
