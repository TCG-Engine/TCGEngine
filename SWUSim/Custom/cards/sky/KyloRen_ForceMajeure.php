<?php
// SKY_003
// Cost 6 - Kylo Ren - Force Majeure - [Vigilance,Villainy] - Leader 3/7 - Force, First Order, Official
// Text: Action [1 resource, Exhaust]: Attack with a unit. For this attack, it deals combat damage equal to its remaining HP instead of its power.
// Epic Action: If you control 6 or more resources, deploy this leader.
// DeployText: While a friendly unit is attacking, you may have it deal combat damage equal to its remaining HP instead of its power.

// ── FRONT: Action [1 resource, Exhaust]: attack with a unit; for this attack it deals combat damage = remaining HP ───────────────
// The shape of IC27_004 Mace Windu's front Action: the [1 resource] is $leaderActionResourceCosts (checked before the exhaust, paid
// centrally — a Credit token can pay it); "attack with a unit" = a unit you CONTROL that can declare an attack right now
// (_SWUUnitCanAttackNow); with none, the paid action still resolves to nothing (CR 6.4.587.c). The replacement is the
// attack-duration SWU_HP_AS_DAMAGE marker (LOF_206 Babu Frik's), read by SWUCombatDamage AND Darth Maul's two-defender resolver
// at the moment the damage is dealt, and dropped when the attack ends. Mandatory — no "may" on this side.
$leaderActionResourceCosts["SKY_003"] = 1;

$leaderAbilities["SKY_003"] = function(int $player): void {
    global $playerID; $playerID = $player;
    $attackers = [];
    foreach (['myGroundArena' => 'GroundArena', 'mySpaceArena' => 'SpaceArena'] as $zone => $arena) {
        $arr = GetZone($zone);
        for ($i = 0; $i < count($arr); $i++) {
            if (_SWUUnitCanAttackNow($player, $arr[$i], $arena)) $attackers[] = "{$zone}-{$i}";
        }
    }
    if (empty($attackers)) { SWUAfterAction($player); return; }
    SWUQueueChooseTarget($player, $attackers, "Choose_a_unit_to_attack_with_(deals_damage_equal_to_its_remaining_HP)", "SKY_003#0");
};

$customDQHandlers["SKY_003#0"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    if (SWUDecisionDeclined($lastDecision) || SWUObjGone(GetZoneObject($lastDecision))) { SWUAfterAction(intval($player)); return; }
    AddTurnEffect($lastDecision, 'SWU_HP_AS_DAMAGE');   // deals damage = remaining HP this attack
    BeginSWUAttack(intval($player), $lastDecision);      // owns the action close
};

// ── DEPLOYED: "While a friendly unit is attacking, you may have it deal combat damage equal to its remaining HP instead of its power." ──
// Offered at the combat commit (Sky003AttackOffer, CombatLogic.php, inside _SWUOfferCombatPreventions — after every On Attack trigger,
// before damage) to KYLO'S controller ("you"), for every attack by a unit on his TEAM. YES stamps the same SWU_HP_AS_DAMAGE marker.
// This file holds the continuation: the answer arrives as YES/NO on the Kylo controller's seat; parts[0] = the attacker's UniqueID.
$customDQHandlers["SKY_003_ATTACK"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    if (!_SWUHmw185Accepted($lastDecision)) return;               // declined: the ordinary combat damage
    $mz = SWUFindMzByUID(intval($parts[0] ?? 0));
    if ($mz === null) return;
    $a = GetZoneObject($mz);
    if (SWUObjGone($a)) return;
    AddTurnEffect($mz, 'SWU_HP_AS_DAMAGE');
};
