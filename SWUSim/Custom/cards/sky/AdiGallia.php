<?php
// SKY_162
// Cost 5 - Adi Gallia - [Aggression, Heroism] - Power 3 - HP 6 - Force, Jedi, Republic
// Text: Raid 3 / Overwhelm / When Played: Give a friendly unit Raid 3 or Overwhelm for this phase.

// SKY_162 Adi Gallia (PREVIEW) — Raid 3 and Overwhelm are printed keywords (generated); When Played gives ONE friendly unit
// (Adi herself is a legal pick) either Raid 3 or Overwhelm for this phase.
// Order: the unit is picked first (the printed order — "Give a friendly unit …"), then a MANDATORY choose-one menu
// (OPTIONCHOOSE, 'Raid3' / 'Overwhelm' — single-token labels). Both options are always offered: Raid stacks additively
// (a unit with Raid 3 given Raid 3 has 6), and granting a keyword the unit already has is legal, just a no-op.
// "Friendly" spans the team (a Team Suns teammate's unit is a legal pick); 'friendly' degrades to own units outside a
// team game. The picked unit rides the menu as a UniqueID (an mzID would not survive a reindex / request boundary).
$whenPlayedAbilities["SKY_162:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);
    SWUOfferUnitTarget(intval($player), $mzID, [
        'continuation' => 'SKY_162#0', 'side' => 'friendly',
        'prompt' => 'Give_a_friendly_unit_Raid_3_or_Overwhelm_for_this_phase',
    ]);
};

// Unit picked → ask which keyword. $lastDecision = the picked unit's mzID.
$customDQHandlers["SKY_162#0"] = function($player, $parts, $lastDecision) {
    if (SWUDecisionDeclined($lastDecision)) return;
    global $playerID; $playerID = intval($player);
    $o = GetZoneObject($lastDecision);
    if ($o === null || !empty($o->removed)) return;
    $uid = intval($o->UniqueID ?? 0);
    if ($uid <= 0) return;
    DecisionQueueController::AddDecision(intval($player), 'OPTIONCHOOSE', 'Raid3&Overwhelm', 1,
        tooltip: 'Choose_one__Raid_3_or_Overwhelm');
    DecisionQueueController::AddDecision(intval($player), 'CUSTOM', 'SKY_162#1|' . $uid, 1);
};

// Keyword chosen. parts[0] = the picked unit's UniqueID.
$customDQHandlers["SKY_162#1"] = function($player, $parts, $lastDecision) {
    if (SWUDecisionDeclined($lastDecision)) return;
    global $playerID; $playerID = intval($player);
    $mz = SWUFindMzByUID(intval($parts[0] ?? 0));
    if ($mz === null) return;   // left play while the menu was open
    if ($lastDecision === 'Raid3') AddTurnEffect($mz, SWUMakeTurnEffect('RAID', [3], SWU_DUR_PHASE, 'SKY_162'));
    elseif ($lastDecision === 'Overwhelm') AddTurnEffect($mz, SWUMakeTurnEffect('OVERWHELM', [], SWU_DUR_PHASE, 'SKY_162'));
};
