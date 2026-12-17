<?php
// SKY_021
// Tomb of Bane - Base - [Vigilance] - 28 HP - Moraband
// Text: When the first action phase starts: You may search the top 8 cards of your deck for a card and discard it. (Put the other cards on the bottom of your deck in a random order.)

// SKY_021 Tomb of Bane (PREVIEW) — fired by the shared first-action-phase hook `_SWUFirstActionPhaseBases()`.
// Two stages, deliberately: a YESNO ("may search") and THEN the search. A single search prompt with a "choose none"
// would let the player look at the 8 cards before deciding whether to search at all. And once they DO search, the
// search names no attribute ("for a card"), so CR v9.0 8.26.1 forbids coming up empty: the pick is mandatory
// (constraint "count:1:must", enforced server-side by _topDeckResolveFromIDs). No release sibling has the text
// (preview set: no official ruling), so this follows TWI_201 Aid from the Innocent's discard-and-bottom shape.
// An empty deck has nothing to search, so the YESNO is never raised (a fizzle-only optional is not offered).
// ASH_084 Arcana Star Map doubles the 8 inside _topDeckSearchBegin — nothing to do here.
function _SWUSky021FirstActionPhase(int $owner): void {
    global $playerID; $playerID = $owner;
    $live = 0;
    foreach (GetDeck($owner) as $c) { if (empty($c->removed)) { $live++; break; } }
    if ($live === 0) return;
    DecisionQueueController::AddDecision($owner, 'YESNO', '-', 1, tooltip: "Search_the_top_8_cards_of_your_deck_(Tomb_of_Bane)?");
    DecisionQueueController::AddDecision($owner, 'CUSTOM', 'SKY_021#0', 1);
}

$customDQHandlers["SKY_021#0"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    if ($lastDecision !== 'YES') return;             // declined — the deck is untouched
    _topDeckSearchBegin(intval($player), 8, fn($c) => true, "count:1:must", "SKY_021#1", 'cards', 'Discard');
};

// The pick is DISCARDED (From DECK); every other peeked card goes to the bottom in a random order.
$customDQHandlers["SKY_021#1"] = function($player, $parts, $lastDecision) {
    $allIDs   = array_values(array_filter(explode(',', $parts[0] ?? '')));
    $resolved = _topDeckResolveFromIDs($allIDs, $lastDecision ?? '');
    foreach ($resolved['drawn'] as $cardID) SWUAddToDiscard(intval($player), $cardID, 'DECK');
    DecisionQueueController::CleanupRemovedCards();
    _topDeckPutRemainingToBottom(intval($player), $resolved['remaining']);
};
