# VISUAL CHECK — the Purged pile sits to the RIGHT of Deck and Discard, on both sides of the board

Visual-only schema (Tests/Visual/ is not scanned by the regression endpoint). Driven by
DevTools/ui-harness/swusim-purged-pile-xbrowser.mjs (Chromium + Firefox + WebKit, desktop + phone); can also be loaded by hand
in the Test Schema Editor and opened as **P1**.

## WHAT TO LOOK AT

* Each side's pile row reads **Deck · Discard · Purged**, left to right, with Purged outermost.
* Both Discard and Purged hold a card on both sides (the crop shows the most recently added card of each pile).
* Clicking a Purged pile opens a popup listing every purged card (P1 has two).
* Nothing overflows the viewport or crowds the hand strip.

## GIVEN
CommonSetup: bbw/rrk/{myResources:4}
WithP1Discard: SOR_095
WithP1Purged: [SOR_046 SOR_095]
WithP2Discard: SOR_128
WithP2Purged: SEC_080
WithP1GroundArena: SOR_095:1:0
