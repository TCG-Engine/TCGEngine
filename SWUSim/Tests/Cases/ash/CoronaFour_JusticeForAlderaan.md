# OnAttack_DebuffUnit
#// ASH_043 Corona Four (Space, 2/3, cost 2) — On Attack: you may give a unit -2/-0 for this phase. Corona
#// Four attacks P2's base and gives SEC_135 (4/3) -2/-0, dropping it to 2 power; the base takes 2.
## GIVEN
CommonSetup: byk/byk
WithP1SpaceArena: ASH_043:1:0
WithP2GroundArena: SEC_135:1:0
P1OnlyActions: true
## WHEN
- P1>AttackSpaceArena:0:BASE
- P1>AnswerDecision:theirGroundArena-0
## EXPECT
P2GROUNDARENAUNIT:0:POWER:2
P2BASEDMG:2

---

# WhenDefeated_DefeatZeroPower
#// ASH_043 Corona Four — When Defeated: you may defeat a non-leader unit with 0 power. Corona Four (1 HP)
#// attacks SOR_237 (2/3) and dies to the counter; its On Attack debuff is declined, then its When Defeated
#// defeats SOR_118 (a 0-power unit).
## GIVEN
CommonSetup: byk/byk
WithP1SpaceArena: ASH_043:1:2
WithP2SpaceArena: SOR_237:1:0
WithP2GroundArena: SOR_118:1:0
P1OnlyActions: true
## WHEN
- P1>AttackSpaceArena:0:0
- P1>AnswerDecision:-
- P1>AnswerDecision:theirGroundArena-0
## EXPECT
P1SPACEARENACOUNT:0
P2GROUNDARENACOUNT:0

---

# OnAttack_Passed
#// ASH_043 Corona Four — the On Attack -2/-0 is optional. Corona Four attacks P2's base and declines the
#// debuff, so SEC_135 keeps its 4 power and the base still takes 2.
## GIVEN
CommonSetup: byk/byk
WithP1SpaceArena: ASH_043:1:0
WithP2GroundArena: SEC_135:1:0
P1OnlyActions: true
## WHEN
- P1>AttackSpaceArena:0:BASE
- P1>AnswerDecision:-
## EXPECT
P2GROUNDARENAUNIT:0:POWER:4
P2BASEDMG:2

---

# WhenDefeated_OwnUnitIsTheOnlyZeroPowerTarget_CanBeDeclined
#// Petranaki P-46 (game 11674). "When Defeated: You MAY defeat a non-leader unit with 0 power." Corona Four dies attacking; the ONLY 0-power
#// unit on the board is the controller's own Spy token. The offer was queued without `may`, so a lone legal target auto-resolved and the
#// controller's own unit was defeated with no chance to decline (the bot "defeated its own unit"). The offer must be declinable.

## GIVEN
CommonSetup: byk/byk
WithP1SpaceArena: ASH_043:1:2
WithP1GroundArena: SEC_T01:1:0
WithP2SpaceArena: SOR_237:1:0
P1OnlyActions: true

## WHEN
- P1>AttackSpaceArena:0:0
- P1>AnswerDecision:-
- P1>AnswerDecision:-

## EXPECT
P1SPACEARENACOUNT:0
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SEC_T01
P1NODECISION

---

# WhenDefeated_OwnUnitIsTheOnlyZeroPowerTarget_CanStillBeTaken
#// The other half: the same lone own-unit target, accepted. Declinable must not mean "never offered" — answering with the unit defeats it.

## GIVEN
CommonSetup: byk/byk
WithP1SpaceArena: ASH_043:1:2
WithP1GroundArena: SEC_T01:1:0
WithP2SpaceArena: SOR_237:1:0
P1OnlyActions: true

## WHEN
- P1>AttackSpaceArena:0:0
- P1>AnswerDecision:-
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1SPACEARENACOUNT:0
P1GROUNDARENACOUNT:0
