# VISUAL CHECK — Twin Suns: every seat's home tile carries a Purged chip next to its Discard chip

Visual-only schema. Driven by DevTools/ui-harness/swusim-purged-pile-xbrowser.mjs; or load by hand and open as **P1**.

## WHAT TO LOOK AT

* The P2 and P3 tiles each show **Discard** and **Purged** chips; P3's Purged reads 2, P2's reads 1.
* Clicking a Purged chip opens that seat's Purged popup (public information, like the Discard chip).
* ⚠ The tile's other numbers (Res, Hand, Deck, units) are unchanged by adding the zone: the client reads each seat's
  payload block by FIXED POSITION, and a new per-seat zone shifts every later position (block stride 31 → 32).

## GIVEN
CommonSetup3P: bbk/bbk/bbk
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_128:1:0
WithP3GroundArena: SOR_046:1:0
WithP2Discard: SOR_128
WithP2Purged: SEC_080
WithP3Discard: [SOR_095 SOR_128 SOR_046]
WithP3Purged: [SOR_095 SOR_128]
