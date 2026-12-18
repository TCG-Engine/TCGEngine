<?php
// MOB1_001  (scenario-only custom card)
// Cost 4 - Kix - Clone Medic - [Vigilance,Heroism] - Power 3 - HP 4 - Republic, Clone, Trooper
// Text: When Played/On Attack: You may heal up up to 2 damage from another friendly unit.   (sic — "up up" is on the mock)

// "You may heal up to 2 damage from another friendly unit."
//  · FRIENDLY = the TEAM (`SWUFriendlyUnits()`): a Team Suns teammate's unit is a legal target, an opponent's is not.
//  · ANOTHER excludes Kix by UniqueID (never by CardID: a second Kix on the team is "another").
//  · A unit with no damage is not offered (a zero-effect selection must be unselectable), and with nothing damaged there is no
//    prompt at all. The target is a MAY-choose (declinable), then — only when 2 damage can be healed — an amount pick 1..2, so the
//    player may heal LESS than the maximum. Healing is clamped by OnHealUnit.
//  · One shared offer for both windows (When Played and On Attack).
function _SWUMob1KixOffer(int $player, $mzID): void {
    global $playerID; $playerID = $player;
    $self = GetZoneObject($mzID);
    $selfUID = SWUObjUID($self, 0);
    $targets = [];
    foreach (SWUFriendlyUnits() as $mz) {
        $o = GetZoneObject($mz);
        if (SWUObjGone($o)) continue;
        if (intval($o->UniqueID ?? -1) === $selfUID) continue;      // "another"
        if (intval($o->Damage ?? 0) <= 0) continue;                  // nothing to heal = not a selectable target
        $targets[] = $mz;
    }
    if (empty($targets)) return;
    SWUQueueMayChooseTarget($player, $targets, "Heal_up_to_2_damage_from_another_friendly_unit?",
        "Choose_a_friendly_unit_to_heal", "MOB1_001#0");
}
$whenPlayedAbilities["MOB1_001:0"] = function($player, $mzID) { _SWUMob1KixOffer(intval($player), $mzID); };
$onAttackAbilities["MOB1_001:0"]   = function($player, $mzID) { _SWUMob1KixOffer(intval($player), $mzID); };

// Chosen unit → cap = min(2, its damage). cap 1 heals directly (no pointless amount prompt); cap 2 offers 1..2.
$customDQHandlers["MOB1_001#0"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    if (SWUDecisionDeclined($lastDecision)) return;
    $mz = trim((string)$lastDecision);
    $o = GetZoneObject($mz);
    if (SWUObjGone($o)) return;
    $cap = intval($o->Damage ?? 0);   // 1 → heal it directly; ≥2 → the 1..2 amount prompt
    if ($cap <= 0) return;
    if ($cap === 1) { OnHealUnit(intval($player), $mz, 1); return; }
    // The unit is carried by UID: the answer arrives in a later request and the arena may have reindexed.
    DecisionQueueController::AddDecision(intval($player), 'OPTIONCHOOSE', '1&2', 1, tooltip: 'Heal_how_many_damage?');
    DecisionQueueController::AddDecision(intval($player), 'CUSTOM', 'MOB1_001#1|' . SWUObjUID($o, 0), 1);
};
$customDQHandlers["MOB1_001#1"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    $mz = SWUFindMzByUID(intval($parts[0] ?? 0));
    if ($mz === null) return;
    $o = GetZoneObject($mz);
    if (SWUObjGone($o)) return;
    // The OPTIONCHOOSE answer is validated server-side against the offered '1&2' (an out-of-range amount is refused), so no literal 2 is re-clamped here.
    $amt = max(0, min(intval($lastDecision), intval($o->Damage ?? 0)));
    if ($amt > 0) OnHealUnit(intval($player), $mz, $amt);
};
