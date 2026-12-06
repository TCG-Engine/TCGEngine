<?php
// SKY_053
// Cost 2 - Kylo Ren's Lightsaber - Watch Your Fingers - [Vigilance,Villainy] - Upgrade +0/+3
// Text: Attach to a non-Vehicle unit. / Attached unit gains: "While defending, you may have this unit deal combat damage equal to its remaining HP instead of its power."

// SKY_053 Kylo Ren's Lightsaber (PREVIEW). Three pieces, all outside this file:
//   · "Attach to a non-Vehicle unit" — SWUGetUpgradeValidTargets (GameLogic.php, the SKY_167 group): any non-Vehicle unit, friendly or enemy;
//   · the +0/+3 — generic upgrade stats from the card data;
//   · the granted ability — an optional replacement of the host's COUNTER-damage while it defends: the defender's controller is asked
//     once per attack at the combat commit (Sky053DefendOffer / _SWUOfferCombatPreventions, CombatLogic.php); YES stamps the attack-duration
//     'SKY_053' marker; both combat resolvers (single defender: SWUCombatDamage, Darth Maul's two defenders: _SWUMaulDoubleCombat) then
//     deal the host's REMAINING HP (current HP − damage, read when the damage is dealt) instead of its power.
// This file holds the DQ continuation: the answer arrives as YES/NO for the defender's controller.
$customDQHandlers["SKY_053_DEFEND"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    if (!_SWUHmw185Accepted($lastDecision)) return;              // declined: the ordinary counter-damage
    $mz = SWUFindMzByUID(intval($parts[0] ?? 0));
    if ($mz === null) return;
    if (!_SWUSky053Granted(GetZoneObject($mz))) return;
    AddTurnEffect($mz, 'SKY_053');
};
