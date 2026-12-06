<?php
// SKY_139
// Cost 3 - Bash - [Command] - Event - Traits: Tactic
// Text: A friendly unit deals damage equal to its remaining HP to another unit in its arena.

// SKY_139 Bash (PREVIEW) — two picks, because the SECOND pool depends on the FIRST (the target must share the
// dealer's arena). Same shape as HMW_114 Breach / LAW_168 Haymaker; the differences are the whole card:
//   · the TARGET is "another unit", NOT "an enemy unit" — a friendly unit (own or a Team Suns teammate's) and
//     every opposing seat's unit are all legal, only the dealer itself is excluded (by UniqueID);
//   · the amount is the dealer's REMAINING HP = current HP (upgrades/auras included) minus damage, read when the
//     damage is dealt, not printed HP and not power.
// Mandatory (no "may"); both picks are SWUQueueChooseTarget, which auto-resolves a lone legal choice.
//
// STEP 0 — choose the dealer: a FRIENDLY unit (SWUFriendlyUnits = the team) that has at least one OTHER unit in its
// arena. A dealer with nothing to hit is a zero-effect selection and is never offered (the Breach / Focus Fire
// rule). A unit in play always has ≥1 remaining HP, so there is no zero-amount exclusion.
$whenPlayedAbilities["SKY_139:0"] = function ($player, $mzID = '') {
    global $playerID; $playerID = intval($player);
    $dealers = [];
    foreach (SWUFriendlyUnits() as $mz) {
        $o = GetZoneObject($mz);
        if (SWUObjGone($o)) continue;
        $arena = (strpos((string)$mz, 'Space') !== false) ? 'Space' : 'Ground';
        if (count(SWUAllUnits(null, $arena)) < 2) continue;      // nobody else in its arena
        $dealers[] = $mz;
    }
    if (empty($dealers)) return;
    SWUQueueChooseTarget(intval($player), $dealers, 'Choose_a_friendly_unit_to_deal_damage_equal_to_its_remaining_HP', 'SKY_139#0');
};

// STEP 1 — the dealer is known; offer every OTHER unit in ITS arena (any controller, any seat). The dealer rides
// the continuation as a UniqueID token (an mzID would reindex across the request boundary).
$customDQHandlers["SKY_139#0"] = function ($player, $parts, $lastDecision) {
    if (SWUDecisionDeclined($lastDecision)) return;
    global $playerID; $playerID = intval($player);
    $dealer = GetZoneObject($lastDecision);
    if (SWUObjGone($dealer)) return;
    $dealerUID = intval($dealer->UniqueID ?? 0);
    $arena = (strpos((string)$lastDecision, 'Space') !== false) ? 'Space' : 'Ground';
    $pool = [];
    foreach (SWUAllUnits(null, $arena) as $mz) {
        $o = GetZoneObject($mz);
        if (SWUObjGone($o) || intval($o->UniqueID ?? 0) === $dealerUID) continue;   // "another"
        $pool[] = $mz;
    }
    if (empty($pool)) return;
    SWUQueueChooseTarget(intval($player), $pool, 'Choose_another_unit_in_its_arena_to_take_damage_equal_to_the_dealers_remaining_HP',
        'SKY_139#1|' . _SWUEncodeDamageSource((string)$lastDecision));
};

// STEP 2 — deal it. The remaining HP is read NOW (the moment the damage is dealt) from the dealer, and the dealer is
// the damage SOURCE (CR 18.2a) so Gorian's unpreventable, SEC_050, LOF_108 and HMW_185 Ty Yorrick read it. A dealer
// that is no longer in play deals nothing.
$customDQHandlers["SKY_139#1"] = function ($player, $parts, $lastDecision) {
    if (SWUDecisionDeclined($lastDecision)) return;
    global $playerID; $playerID = intval($player);
    $dealerMz = _SWUDecodeDamageSource((string)($parts[0] ?? ''));
    if ($dealerMz === null) return;
    $dealer = GetZoneObject($dealerMz);
    $target = GetZoneObject($lastDecision);
    if (SWUObjGone($dealer) || SWUObjGone($target)) return;
    $remaining = intval(ObjectCurrentHP($dealer)) - intval($dealer->Damage ?? 0);
    if ($remaining <= 0) return;
    SWUDealDamageToUnit((string)$lastDecision, $remaining, intval($player), $dealerMz);
};
