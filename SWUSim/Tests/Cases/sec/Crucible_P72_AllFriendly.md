# WhenDefeated_EveryOtherFriendlyUnitGetsOne_MixedArenas
#// P-72 (game 15303): Crucible's When Defeated gave tokens to only SOME units. Mirror the reported board:
#//   P1 space: Crucible, Dooku's Solar Sailer (TS26_38), two Swarming Vulture Droids (JTL_256); ground: Rune Haako (TWI_031).

## GIVEN
CommonSetup: ggk/bbk
WithActivePlayer: 2
WithP1SpaceArena: SEC_119:1:0
WithP1SpaceArena: TS26_38:1:0
WithP1SpaceArena: JTL_256:1:0
WithP1SpaceArena: JTL_256:1:0
WithP1GroundArena: TWI_031:1:0
WithP2Resources: 3
WithP2Hand: SOR_041

## WHEN
- P2>PlayHand:0
- P1>AnswerDecision:mySpaceArena-0

## EXPECT
P1SPACEARENACOUNT:3
P1SPACEARENAUNIT:0:UPGRADECOUNT:1
P1SPACEARENAUNIT:1:UPGRADECOUNT:1
P1SPACEARENAUNIT:2:UPGRADECOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1

---

# FourSeats_P4Crucible_DefeatedByAttack
#// Same board but on seat 4 of a 4-seat game, killed in combat by P1 (as reported).

## GIVEN
CommonSetup4P: ggk/bbk/bbk/bbk
WithSeatOrder: 1234
WithLiveSeats: 1234
WithGamePhase: ActionPhase
WithInitiativePlayer: 1
WithActivePlayer: 1
WithP4SpaceArena: SEC_119:1:4
WithP4SpaceArena: TS26_38:1:0
WithP4SpaceArena: JTL_256:1:0
WithP4SpaceArena: JTL_256:1:0
WithP4GroundArena: TWI_031:1:0
WithP1SpaceArena: SOR_208:1:0

## WHEN
- P1>AttackSpaceArena:0:p4SpaceArena-0
- P4>Pass

## EXPECT
P4SPACEARENACOUNT:3
P4SPACEARENAUNIT:0:UPGRADECOUNT:1
P4SPACEARENAUNIT:1:UPGRADECOUNT:1
P4SPACEARENAUNIT:2:UPGRADECOUNT:1
P4GROUNDARENAUNIT:0:UPGRADECOUNT:1

---

# FourSeats_TwoCrucibles_TheSurvivorSlidesIntoTheSlotAndStillGetsOne
#// The vacated slot is refilled by the OTHER Crucible. A "is the unit in this slot a Crucible?" guard alone would
#// still read it as self and skip it; only the UID captured at defeat time tells them apart.

## GIVEN
CommonSetup4P: ggk/bbk/bbk/bbk
WithSeatOrder: 1234
WithLiveSeats: 1234
WithGamePhase: ActionPhase
WithInitiativePlayer: 1
WithActivePlayer: 1
WithP4SpaceArena: SEC_119:1:4
WithP4SpaceArena: SEC_119:1:0
WithP4SpaceArena: JTL_256:1:0
WithP1SpaceArena: SOR_208:1:0

## WHEN
- P1>AttackSpaceArena:0:p4SpaceArena-0
- P4>Pass

## EXPECT
P4SPACEARENAUNIT:0:CARDID:SEC_119
P4SPACEARENAUNIT:0:UPGRADECOUNT:1
P4SPACEARENAUNIT:1:UPGRADECOUNT:1
