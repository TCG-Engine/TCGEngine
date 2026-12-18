<?php
// MOB1_002  (scenario-only custom card)
// Cost 5 - Tup - Not Himself - [Aggression,Heroism] - Power 4 - HP 4 - Republic, Clone, Trooper
// Text: When Played: Deal 1 damage to each other ground unit. / When Defeated: Deal 2 damage to each ground unit.

// Both clauses hit EVERY ground unit on the table, friendly and enemy (no "friendly"/"enemy" qualifier). Built on the proven
// shapes: SHD_158 Wild Rancor (When Played, "each OTHER ground unit") and LOF_235 HK-87 (When Defeated, "each ground unit").
// UID SNAPSHOT first, then re-find each unit before dealing — a defeat compacts the arena, and walking slots directly skips the
// unit that slides into a slot already passed. The UNQUALIFIED pool is the WHOLE table (`teamGroundArena` + `theirGroundArena`),
// so a Team Suns teammate's units are hit too. When Defeated: Tup has already left play, so "each ground unit" is every
// remaining ground unit.
function _SWUMob1TupBlast(int $player, int $amount, int $excludeUID): void {
    global $playerID; $playerID = $player;
    $uids = [];
    foreach (['teamGroundArena', 'theirGroundArena'] as $z) {
        foreach (ZoneSearch($z, AnyUnitFilter) as $mz) {
            $o = GetZoneObject($mz);
            if ($o !== null && empty($o->removed) && intval($o->UniqueID ?? -1) !== $excludeUID) $uids[] = intval($o->UniqueID);
        }
    }
    foreach ($uids as $uid) {
        $playerID = $player;
        $mz = SWUFindMzByUID($uid);
        if ($mz !== null) SWUDealDamageToUnit($mz, $amount, $player);
    }
}
$whenPlayedAbilities["MOB1_002:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);
    _SWUMob1TupBlast(intval($player), 1, SWUObjUID(GetZoneObject($mzID), -2));   // "other": exclude Tup by UID
};
$whenDefeatedAbilities["MOB1_002:0"] = function($player, $mzID) {
    _SWUMob1TupBlast(intval($player), 2, -2);
};
