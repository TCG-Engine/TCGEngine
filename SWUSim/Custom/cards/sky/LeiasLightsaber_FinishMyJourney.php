<?php
// SKY_219
// Cost 2 - Leia's Lightsaber - Finish My Journey - [Cunning, Heroism] - Upgrade Power 2 - Upgrade HP 1
// Text: Attach to a non-Vehicle unit. When Played: If attached unit is Rey or Leia Organa, you may attack with her. During this attack, she deals combat damage before the defending unit.

// SKY_219 Leia's Lightsaber (PREVIEW) — attach rule: the unqualified non-Vehicle group in SWUGetUpgradeValidTargets
// (any non-Vehicle unit, friendly OR enemy). When Played ($mzID = the HOST): if the host is titled Rey or Leia Organa
// (any printing; a deployed leader unit counts — it keeps its title), the saber's player MAY attack with her.
// "Attack with her" needs a unit the player CONTROLS and that is READY: on an enemy's or a teammate's Rey/Leia (a legal
// host) nothing is offered, and an exhausted host cannot attack. The host rides the YESNO as a UniqueID (no slot shift
// across a request boundary); it is re-checked (still in play, still ready, still controlled) when the answer comes.
// "During this attack she deals combat damage before the defending unit" = the engine's SHOOT_FIRST marker, which is
// an attack-duration turn effect (registry row), set just before the attack begins (as JTL_203 Han Solo does).
$whenPlayedAbilities["SKY_219:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);
    $host = GetZoneObject($mzID);
    if (SWUObjGone($host)) return;
    $title = SWUObjectTitle($host);
    if ($title !== 'Rey' && $title !== 'Leia Organa') return;
    if (intval($host->Controller ?? 0) !== intval($player)) return;   // can only attack with a unit you control
    if (intval($host->Status) !== 1) return;                          // an exhausted unit cannot attack
    DecisionQueueController::AddDecision($player, 'YESNO', '-', 1, tooltip: "Attack_with_her_(deals_combat_damage_first)?");
    DecisionQueueController::AddDecision($player, 'CUSTOM', 'SKY_219#0|' . intval($host->UniqueID ?? -1), 1);
};

$customDQHandlers["SKY_219#0"] = function($player, $parts, $lastDecision) {
    if ($lastDecision !== 'YES') return;
    global $playerID; $playerID = intval($player);
    $mz = SWUFindMzByUID(intval($parts[0] ?? -1));
    if ($mz === null || $mz === '') return;
    $obj = GetZoneObject($mz);
    // Defensive re-check — mutation-proven EQUIVALENT: the YESNO resolves straight after the offer, so nothing can change the
    // host's readiness/control in between (the offer-side guards above are the load-bearing ones).
    if (SWUObjGone($obj) || intval($obj->Status) !== 1 || intval($obj->Controller ?? 0) !== intval($player)) return;
    AddTurnEffect($mz, 'SHOOT_FIRST');   // for this attack (SWU_DUR_ATTACK registry row)
    BeginSWUAttack(intval($player), $mz);
};
