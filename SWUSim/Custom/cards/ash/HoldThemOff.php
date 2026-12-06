<?php
// ASH_139
// Cost 4 - Hold Them Off - [Command]
// Text: Choose a friendly unit. That unit deals damage equal to its power divided as you choose among any number of units in its arena.

// ASH_139 Hold Them Off — the chosen friendly unit deals damage = its power, split among units in its
// arena (any number).
$customDQHandlers["ASH_139#0"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    if (!$lastDecision || !str_contains($lastDecision, '-')) return;
    $caster = intval($parts[0] ?? $player);
    $dealer = GetZoneObject($lastDecision);
    if (SWUObjGone($dealer)) return;
    $pow = intval(ObjectCurrentPower($dealer));
    if ($pow <= 0) return;
    $arena = strpos($lastDecision, 'SpaceArena') !== false ? 'Space' : 'Ground';
    // "any number of units in its arena" — EVERY unit in that arena on the whole table. ⚠ NOT my*+their*: in a team game `their*` is the
    // OPPONENT fan-out and leaves a TEAMMATE's units in neither list (they could never be assigned damage). SWUAllUnits() starts from
    // 'team', which degrades to 'my' outside a team game, so Premier is unchanged.
    $targets = [];
    foreach (SWUAllUnits(null, $arena) as $mz) {
        $o = GetZoneObject($mz);
        if ($o !== null && empty($o->removed)) $targets[] = $mz;
    }
    if (empty($targets)) return;
    // "THAT UNIT deals damage equal to its power" — the dealer is named, so it is the damage SOURCE
    // (CR 9.12). Threading it is what lets LOF_108 Malakili prevent a Creature dealer's share to a
    // friendly, ASH_196 make an Underworld dealer's shares unpreventable, and SEC_050 Vigil skip its
    // "by another card" +1 on a share it assigns to itself.
    SWUOfferSplitDamage(intval($caster), intval($pow), $targets,
        "Split_{$pow}_damage_among_units_in_the_arena", false, false, $lastDecision);
};

// When Played (event) — migrated from OnPlayEvent.
$whenPlayedAbilities["ASH_139:0"] = function($player, $mzID = '') {
    global $playerID; $playerID = intval($player);
    $friendly = SWUFriendlyUnits();
    if (empty($friendly)) return;
    SWUQueueChooseTarget(intval($player), $friendly, "Choose_a_friendly_unit_to_deal_its_power", "ASH_139#0|" . intval($player));
};
