<?php
// SKY_035
// Cost 2 - Grogu - Child of Two Worlds - [Command,Aggression,Heroism] - Power 2 - HP 4 - Force
// Text: When Played: You may inherit Jedi or Mandalorian. If you inherit Jedi, deal 2 damage to a unit and 2 damage to a base.
//       If you inherit Mandalorian, give an Experience token to this unit and to another friendly unit.

// ONE purge, from the pool of Jedi OR Mandalorian cards ("Jedi/Mandalorian"), and ONE payoff: a card that is BOTH (Sabine Wren)
// asks which of the two you inherited (USER RULING 2026-12-29, like picking one of JTL_038 Corvus's two kinds of Pilot). A JUDGE
// CLARIFICATION IS PENDING on whether such a card gives both; no official ruling (preview set). Grogu rides as a UniqueID: the
// arena can reindex between steps.
$whenPlayedAbilities["SKY_035:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);
    $uid = SWUObjUID(GetZoneObject($mzID), 0);
    SWUQueueInherit(intval($player), 'Jedi/Mandalorian', "SKY_035#0|{$uid}");
};

// The "If you do" payoff, run inline by SWU_INHERIT_PICK, the only point where the purged card's ID is known.
$customDQHandlers["SKY_035#0"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    $uid   = intval($parts[0] ?? 0);
    $cid   = (string)($GLOBALS['gInheritedCardID'] ?? '');
    $jedi  = _SWUCardHasTrait(intval($player), $cid, 'Jedi');
    $mando = _SWUCardHasTrait(intval($player), $cid, 'Mandalorian');
    if ($jedi && $mando) {
        DecisionQueueController::AddDecision(intval($player), 'OPTIONCHOOSE', 'Jedi&Mandalorian', 1, tooltip: "Inherit_Jedi_or_Mandalorian?");
        DecisionQueueController::AddDecision(intval($player), 'CUSTOM', "SKY_035#1|{$uid}", 1);
        return;
    }
    _SWUSky035Payoff(intval($player), $uid, $jedi ? 'Jedi' : 'Mandalorian');
};

$customDQHandlers["SKY_035#1"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    _SWUSky035Payoff(intval($player), intval($parts[0] ?? 0), (string)$lastDecision === 'Jedi' ? 'Jedi' : 'Mandalorian');
};

// Jedi: "a unit" and "a base" are unqualified — any unit (Grogu included) and any base (your own included).
// Mandalorian: "this unit and another friendly unit" — Grogu still gets his when there is no other.
function _SWUSky035Payoff(int $player, int $uid, string $trait): void {
    if ($trait === 'Jedi') {
        SWUQueueChooseTarget($player, SWUAllUnits(), "Deal_2_damage_to_a_unit", "SKY_035#2|{$uid}");
        return;
    }
    $self = SWUFindMzByUID($uid);
    if ($self !== null) DoGiveExperienceToken($player, $self);
    SWUOfferUnitTarget($player, '', [
        'continuation' => 'GIVE_EXPERIENCE', 'side' => 'friendly', 'excludeUID' => $uid,
        'prompt' => "Give_an_Experience_token_to_another_friendly_unit",
    ]);
}

// Pick the unit, then the base, THEN deal both: "2 damage to a unit and 2 damage to a base" is one instruction.
$customDQHandlers["SKY_035#2"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    $target = SWUObjUID(GetZoneObject((string)$lastDecision), 0);
    SWUOfferBaseTarget(intval($player), [
        'continuation' => "SKY_035#3|" . intval($parts[0] ?? 0) . "|{$target}",
        'prompt'       => "Deal_2_damage_to_a_base",
    ]);
};

// Grogu is the source of both (the base half picks him up from the When Played dispatch's recorded damage source).
$customDQHandlers["SKY_035#3"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    $self = SWUFindMzByUID(intval($parts[0] ?? 0));
    $unit = SWUFindMzByUID(intval($parts[1] ?? 0));
    if ($unit !== null) SWUDealDamageToUnit($unit, 2, intval($player), $self);
    SWUDealDamageToBase(2, SWUMzOwner((string)$lastDecision, intval($player)), intval($player));
};
