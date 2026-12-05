<?php
// SKY_067
// Cost 8 - Luke Skywalker - Like My Father Before Me - [Vigilance,Heroism] - Power 6 - HP 7 - Force, Jedi, Rebel
// Text: Restore 5 / When Played: You may inherit Jedi. If you do, defeat a non-leader unit.

// Restore 5 is a printed keyword (generated). When Played: an optional Inherit Jedi (purge a Jedi card from YOUR discard pile)
// whose "If you do" payoff defeats ANY non-leader unit on either side — Luke himself included, deployed leader units excluded.
$whenPlayedAbilities["SKY_067:0"] = function($player, $mzID) {
    SWUQueueInherit(intval($player), 'Jedi', 'SKY_067#DEFEAT');
};
$customDQHandlers["SKY_067#DEFEAT"] = function($player, $parts, $lastDecision) {
    SWUOfferUnitTarget(intval($player), '', [
        'continuation' => 'DEFEAT_UNIT', 'nonLeader' => true, 'prompt' => 'Defeat_a_non-leader_unit',
    ]);
};
