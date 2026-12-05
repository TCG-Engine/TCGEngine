<?php
// SKY_215
// Cost 5 - Leia Organa - Strong In the Force - [Cunning,Heroism] - Power 3 - HP 3 - Force
// Text: When Played: You may inherit Force (purge another Force card from your discard pile). If you do, return a non-leader unit to its owner's hand.

// "Another Force card": Leia is on the board (not in the discard) when this resolves, so no card needs excluding. The payoff is any
// non-leader unit on either side — Leia herself included — and it goes to ITS OWNER's hand (SWUBounceUnit).
$whenPlayedAbilities["SKY_215:0"] = function($player, $mzID) {
    SWUQueueInherit(intval($player), 'Force', 'SKY_215#BOUNCE');
};
$customDQHandlers["SKY_215#BOUNCE"] = function($player, $parts, $lastDecision) {
    SWUOfferUnitTarget(intval($player), '', [
        'continuation' => 'BOUNCE_UNIT', 'nonLeader' => true, 'prompt' => 'Return_a_non-leader_unit_to_its_owners_hand',
    ]);
};
