<?php
// SKY_027
// The Imperial Palace - Base - [Aggression] - 29 HP - Coruscant
// Text: When the first action phase starts: Each player draws a card.

// SKY_027 The Imperial Palace (PREVIEW) — a Base, so there is no play/entry window: it is fired by the shared
// first-action-phase hook `_SWUFirstActionPhaseBases()` (GameLogic.php, beside JTL_028 Nabat Village), once per
// game, after setup and before the initiative player's first action.
// "Each player" = EVERY live seat (Twin Suns / Team Suns included — a teammate is a player), one instruction,
// so a deck-out across several seats is ONE simultaneous base-damage event (the regroup draw's shape).
function _SWUSky027FirstActionPhase(int $owner): void {
    SWUSimultaneousBaseDamage(function () {
        foreach (GetLiveSeatsArray() as $seat) DoDrawCard(intval($seat), 1);
    });
}
