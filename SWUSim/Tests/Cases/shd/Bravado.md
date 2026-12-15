# Discounted_EnemyDefeated
#// SHD_182 Bravado — discounted cost (3 instead of 5) when P1 defeated an enemy unit this phase.
#// P1 has exactly 3 resources — could NOT play Bravado at full cost 5, proving discount applied.

## GIVEN
CommonSetup: grw/grw/{myResources:3;handCardIds:SHD_182}
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_189:2:0

## WHEN
- P1>AttackGroundArena:0:0
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1RESAVAILABLE:0
P1GROUNDARENAUNIT:0:READY
P2GROUNDARENACOUNT:0

---

# Discounted_NotTriggered_NoKill
#// SHD_182 Bravado — full cost (5) when no enemy unit defeated this phase.
#// P1 has 5 resources. If discount were wrongly applied, P1RESAVAILABLE would be 2.

## GIVEN
CommonSetup: grw/grw/{myResources:5;handCardIds:SHD_182}
WithP2GroundArena: SOR_095:2:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P1RESAVAILABLE:0
P2GROUNDARENAUNIT:0:READY

---

# ReadyAUnit_OffersSpaceUnitsToo
#// SHD_182 Bravado — printed text is "Ready a unit." (NOT "ready a ground unit"): the pool is EVERY unit,
#// ground AND space, mine and the enemy's. The handler searched only the ground arenas, so an exhausted
#// space unit could never be readied (Petranaki P-51, game 11981: a teammate's Kylo's TIE Silencer).
#// P1 holds ground+space units; P2 holds ground+space units — all four are offered.

## GIVEN
CommonSetup: grw/grw/{myResources:5;handCardIds:SHD_182}
WithP1GroundArena: SOR_095:1:0
WithP1SpaceArena: SOR_237:0:0
WithP2GroundArena: SOR_189:1:0
WithP2SpaceArena: SOR_225:0:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1HASDECISION
P1SELECTABLEEXACT:myGroundArena-0&theirGroundArena-0&mySpaceArena-0&theirSpaceArena-0

---

# ReadyAUnit_ReadiesMyExhaustedSpaceUnit
#// The pick, not just the offer: my exhausted space unit is readied.

## GIVEN
CommonSetup: grw/grw/{myResources:5;handCardIds:SHD_182}
WithP1GroundArena: SOR_095:1:0
WithP1SpaceArena: SOR_237:0:0
WithP2GroundArena: SOR_189:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:mySpaceArena-0

## EXPECT
P1SPACEARENAUNIT:0:READY

---

# ReadyAUnit_ReadiesAnEnemyExhaustedSpaceUnit
#// "Ready a unit" has no side restriction either: an ENEMY exhausted space unit can be readied.

## GIVEN
CommonSetup: grw/grw/{myResources:5;handCardIds:SHD_182}
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_189:1:0
WithP2SpaceArena: SOR_225:0:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirSpaceArena-0

## EXPECT
P2SPACEARENAUNIT:0:READY
