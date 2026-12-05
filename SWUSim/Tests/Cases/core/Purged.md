# Purged_MovesFromDiscard
#// The Purged zone (SKY, spec 2026-12-05) — SWUPurgeFromDiscard moves ONE discard entry to the owner's Purged pile,
#// leaving the rest of the discard in order, and logs it. `DevPurgeDiscard` is a TEST-ONLY WHEN command that opens an
#// action and calls the production function; the cards that purge for real (Inherit) arrive in later tasks.

## GIVEN
CommonSetup: bbw/rrk
WithP1Discard: [SOR_095 SOR_046]

## WHEN
- P1>DevPurgeDiscard:0

## EXPECT
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:SOR_046
P1PURGEDCOUNT:1
P1PURGEDUNIT:0:CARDID:SOR_095
P2PURGEDCOUNT:0
LOGCONTAINS:purges

---

# Purged_GivenDirective
#// `WithP{n}Purged` seeds the pile (fixtures for every later test that reads Purged), and seeding it does not touch the
#// discard pile.

## GIVEN
CommonSetup: bbw/rrk
WithP1Purged: SOR_095
WithP2Purged: [SOR_046 SEC_080]

## EXPECT
P1PURGEDCOUNT:1
P1DISCARDCOUNT:0
P2PURGEDCOUNT:2
P2PURGEDUNIT:1:CARDID:SEC_080

---

# Purged_OwnerKeepsIt_NotTheirDiscard
#// A card purged from P2's discard lands in P2's Purged, never P1's — and the order of the discard that is left is
#// preserved (purging the MIDDLE entry leaves the outer two in their original order).

## GIVEN
CommonSetup: bbw/rrk
WithP2Discard: [SOR_095 SOR_046 SEC_080]

## WHEN
- P2>DevPurgeDiscard:1

## EXPECT
P2PURGEDCOUNT:1
P2PURGEDUNIT:0:CARDID:SOR_046
P1PURGEDCOUNT:0
P2DISCARDCOUNT:2
P2DISCARDUNIT:0:CARDID:SOR_095
P2DISCARDUNIT:1:CARDID:SEC_080

---

# Purged_BadIndex_NoOp
#// An index past the end of the discard purges nothing and does not throw.

## GIVEN
CommonSetup: bbw/rrk
WithP1Discard: SOR_095

## WHEN
- P1>DevPurgeDiscard:5

## EXPECT
P1DISCARDCOUNT:1
P1PURGEDCOUNT:0

---

# Purged_UndoRestoresDiscard
#// REVIEW FOCUS 4 — the purge is inside an undoable action. Undo must put the card back in the discard pile AND empty
#// Purged (the zone is in the undo snapshot list — `Module: Versions=` in GameSchema.txt; without it undo restores a
#// board where the card is in NEITHER pile).

## GIVEN
CommonSetup: bbw/rrk
WithP1Discard: SOR_095

## WHEN
- P1>DevPurgeDiscard:0
- P1>Undo

## EXPECT
P1PURGEDCOUNT:0
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:SOR_095

---

# Purged_FarSeat
#// Twin Suns — seat 3 has its own Purged pile and a purge from its discard lands there.

## GIVEN
CommonSetup3P: bbk/bbk/bbk
SkipPreGame: true
WithActivePlayer: 3
WithP3Discard: SOR_128
WithP3Purged: SOR_095

## WHEN
- P3>DevPurgeDiscard:0

## EXPECT
P3PURGEDCOUNT:2
P3PURGEDUNIT:1:CARDID:SOR_128
P3DISCARDCOUNT:0
P1PURGEDCOUNT:0
