<?php
// SKY_212
// Cost 3 - Luke Skywalker - See You Around, Kid - [Cunning,Heroism] - Power 1 - HP 3 - Force, Jedi
// Text: Bolster 2 / When Played: Choose an arena. Exhaust each other unit in that arena. / When the regroup phase starts: Defeat this unit.

// Bolster 2 is a printed value keyword (generated; the trigger lives in GameLogic.php — SWUCollectBolsterTriggers).
// "When the regroup phase starts: Defeat this unit." is the 'SKY212' item in GameLogic's regroup-start window
// (_SWURegroupStartTriggerItems / _SWURegroupStartResolve), where it is ORDERED with the other regroup-start abilities.
// When Played: choose Ground or Space; exhaust every OTHER unit in that arena on EVERY side (friendly, enemy, far seats) —
// Luke himself is excluded by UID ("each OTHER unit").
$whenPlayedAbilities["SKY_212:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);
    $uid = SWUObjUID(GetZoneObject($mzID), 0);
    DecisionQueueController::AddDecision(intval($player), "OPTIONCHOOSE", "Ground&Space", 1, tooltip: "Choose_an_arena");
    DecisionQueueController::AddDecision(intval($player), "CUSTOM", "SKY_212#0|{$uid}", 1);
};
$customDQHandlers["SKY_212#0"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    $self  = intval($parts[0] ?? 0);
    $arena = ($lastDecision === 'Space') ? 'Space' : 'Ground';
    foreach (SWUAllUnits(null, $arena) as $mz) {
        $o = GetZoneObject($mz);
        if (SWUObjGone($o) || intval($o->UniqueID ?? 0) === $self) continue;
        OnExhaustCard(intval($player), $mz);
    }
};
