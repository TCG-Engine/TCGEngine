# ExhaustedAttackerWithNoTarget_StaysExhausted
#// The engine half of Petranaki P-89. An attack that finds no legal target undoes its exhaust; for an "even if it's exhausted" attack
#// the unit was ALREADY exhausted, and the undo readied it for free. JTL_123 Dogfight offers any unit; the only enemy is in the other arena.

## GIVEN
CommonSetup: ggw/bbk/{myResources:3}
P1OnlyActions: true
WithP1Hand: JTL_123
WithP1GroundArena: SOR_095:0:0
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:EXHAUSTED
P2BASEDMG:0
P1NODECISION

---

# ReadyAttackerWithNoTarget_StaysReady
#// Control: a unit that was READY before the fizzled attack is still ready after it.

## GIVEN
CommonSetup: ggw/bbk/{myResources:3}
P1OnlyActions: true
WithP1Hand: JTL_123
WithP1GroundArena: SOR_095:1:0
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:READY
P2BASEDMG:0
