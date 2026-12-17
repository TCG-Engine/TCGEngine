<?php
// SKY_028
// Caretaker Village - Base - [Cunning] - 27 HP - Ahch-To
// Text: When the first action phase starts: Draw 2 cards, then discard 2 cards from your hand.

// SKY_028 Caretaker Village (PREVIEW) — fired by the shared first-action-phase hook `_SWUFirstActionPhaseBases()`.
// "Then" is NOT "if you do": the discard runs even when the draw came up short (an empty deck deals the
// deck-out damage and you still discard from what you hold). The discard is the player's CHOICE of 2 cards
// from their hand (any cards, including the ones just drawn); with 2 or fewer in hand there is no choice,
// so everything is discarded inline. Self-chosen, so it goes through DoDiscardCard (discard observers,
// per-phase counters) — never SWUAddToDiscard.
function _SWUSky028FirstActionPhase(int $owner): void {
    global $playerID; $playerID = $owner;
    DoDrawCard($owner, 2);
    DecisionQueueController::CleanupRemovedCards();
    $hand = array_values(ZoneSearch("myHand"));
    $n = min(2, count($hand));
    if ($n <= 0) return;
    if ($n === count($hand)) {                       // nothing to choose between — discard it all, highest index first
        $idx = array_map(fn($mz) => intval(substr($mz, strrpos($mz, '-') + 1)), $hand);
        rsort($idx);
        foreach ($idx as $i) DoDiscardCard($owner, "myHand-{$i}");
        DecisionQueueController::CleanupRemovedCards();
        return;
    }
    DecisionQueueController::AddDecision($owner, "MZMULTICHOOSE", "{$n}|{$n}|" . implode('&', $hand), 1,
        tooltip: "Discard_2_cards_from_your_hand_(Caretaker_Village)");
    DecisionQueueController::AddDecision($owner, "CUSTOM", "SKY_028#0|{$n}", 1);
}

// The chosen hand cards ($lastDecision, &-joined). The offered cap rides the CUSTOM's own Param ($parts[0]) and is
// re-clamped here — a scripted/forged answer naming more than the offered count must not discard extra cards.
$customDQHandlers["SKY_028#0"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    $cap = max(0, intval($parts[0] ?? 2));
    $picks = (SWUDecisionDeclined($lastDecision)) ? []
        : array_values(array_unique(array_filter(explode('&', $lastDecision), fn($s) => $s !== '' && $s !== '-' && $s !== 'PASS')));
    $idx = [];
    foreach ($picks as $mz) {
        $o = GetZoneObject($mz);
        if (SWUObjGone($o)) continue;
        $idx[] = intval(substr($mz, strrpos($mz, '-') + 1));
    }
    $idx = array_slice($idx, 0, $cap);
    rsort($idx);                                     // highest index first so a discard never shifts the next pick
    foreach ($idx as $i) DoDiscardCard(intval($player), "myHand-{$i}");
    DecisionQueueController::CleanupRemovedCards();
};
