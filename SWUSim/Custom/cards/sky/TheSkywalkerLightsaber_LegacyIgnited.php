<?php
// SKY_167
// Cost 4 - The Skywalker Lightsaber - Legacy Ignited - [Aggression,Heroism] - Upgrade Power 2 - Upgrade HP 2
// Text: Attach to a non-Vehicle unit. / When Played: You may inherit Jedi (purge a Jedi card from your discard pile). If you do, deal 4 damage to a unit.

// "Attach to a non-Vehicle unit" lives in SWUGetUpgradeValidTargets (GameLogic.php, the SKY_167 case). When Played (the host is $mzID):
// an optional Inherit Jedi; the payoff is 4 damage to ANY unit on either side (not a base).
$whenPlayedAbilities["SKY_167:0"] = function($player, $mzID) {
    SWUQueueInherit(intval($player), 'Jedi', 'SKY_167#DAMAGE');
};
$customDQHandlers["SKY_167#DAMAGE"] = function($player, $parts, $lastDecision) {
    SWUOfferUnitTarget(intval($player), '', [
        'continuation' => 'DEAL_TARGET', 'amount' => 4, 'prompt' => 'Deal_4_damage_to_a_unit',
    ]);
};
