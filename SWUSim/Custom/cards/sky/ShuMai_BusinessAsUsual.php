<?php
// SKY_194
// Cost 2 - Shu Mai - [Cunning, Villainy] - Power 2 - HP 4 - Separatist, Official
// Text: On Attack: You may inherit Separatist any number of times. For each card inherited this way, ready a resource.

// SKY_194 Shu Mai (PREVIEW) — On Attack: a LOOP of optional "inherit Separatist" offers (SWUQueueInherit: purge a Separatist
// card from your OWN discard); each purge readies ONE resource, then the next offer is queued. The loop ends when the player
// declines, the discard has no Separatist left, or there is no exhausted resource left to ready.
// ⚠ House rule (Asajj IC27_007's precedent; "no use-it-anyway prompts"): an offer is only made while a resource is EXHAUSTED —
// purging a card that could ready nothing is never made available. Without that gate the loop would keep asking after the
// last resource is ready.
// "Your discard / a resource" are the CONTROLLER's (a stolen Shu Mai works on the thief's discard and resources).
$onAttackAbilities["SKY_194:0"] = function($player, $mzID) {
    _SWUSky194Offer(intval($player));
};

function _SWUSky194Offer(int $player): void {
    global $playerID; $playerID = $player;
    $exhausted = 0;
    foreach (GetResources($player) as $r) {
        if (empty($r->removed) && intval($r->Status ?? 1) === 0) $exhausted++;
    }
    if ($exhausted <= 0) return;
    SWUQueueInherit($player, 'Separatist', 'SKY_194#PAY');   // returns false (no prompt) when no Separatist is in the discard
}

// Payoff, run inline once a card was purged ($lastDecision = 'INHERITED'): ready a resource, then offer the next inherit.
$customDQHandlers["SKY_194#PAY"] = function($player, $parts, $lastDecision) {
    SWUReadyResources(intval($player), 1);
    _SWUSky194Offer(intval($player));
};
