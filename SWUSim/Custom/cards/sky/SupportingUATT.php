<?php
// SKY_049
// Cost 5 - Supporting UA-TT - [Vigilance,Villainy] - Power 4 - HP 7
// Text: When Played: Heal up to 5 damage from among friendly units.

// SKY_049 Supporting UA-TT (PREVIEW) — When Played: heal up to 5 damage from among FRIENDLY units.
//
// A DIVIDED heal: one pool of 5 points the player assigns across any number of damaged friendly units
// (MZSPLITASSIGN "up to" mode — per-target cap = that unit's current damage, partial submit allowed, so the
// soft pass is an amount of zero and the player is never forced to heal). Same shape as SHD_054 Midnight
// Repairs / SEC_065 Nala Se; the pools differ:
//   · FRIENDLY units only — `SWUFriendlyUnits()` is the TEAM (a Team Suns teammate's unit is friendly, an
//     opponent's is not). UA-TT herself is a friendly unit (she is in the pool, but enters undamaged so she
//     never appears in it — nothing excludes her by name, per "friendly units" not "other").
//   · UNITS only — bases are not units, so a damaged base is never offered (SOR_052 / SHD_054's
//     "and/or bases" wording is absent here).
//   · A leader UNIT is a unit (`AnyUnitFilter` includes it); a token unit is too.
// Nothing damaged → no decision at all (nothing to heal, nothing to ask).
$whenPlayedAbilities["SKY_049:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);   // the MZSPLITASSIGN pool is validated under this frame
    $specs = [];
    foreach (SWUFriendlyUnits() as $mz) {
        $o = GetZoneObject($mz);
        if (SWUObjGone($o)) continue;
        $dmg = intval($o->Damage ?? 0);
        if ($dmg > 0) $specs[] = "{$mz}:{$dmg}";
    }
    if (empty($specs)) return;
    DecisionQueueController::AddDecision(intval($player), "MZSPLITASSIGN", "5|" . implode("&", $specs) . "|UPTO", 1,
        tooltip: "Heal_up_to_5_damage_among_friendly_units");
    DecisionQueueController::AddDecision(intval($player), "CUSTOM", "SKY_049#0", 1);
};

// Apply each assignment. OnHealUnit clamps at 0 damage (an over-assign is lost, never redistributed) and fires
// the heal animation. A unit that left play between the offer and the answer is skipped.
$customDQHandlers["SKY_049#0"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    if (SWUDecisionDeclined($lastDecision)) return;
    foreach (explode(',', (string)$lastDecision) as $pair) {
        $pp = explode(':', $pair);
        if (count($pp) < 2) continue;
        $mz = trim($pp[0]); $amt = intval($pp[1]);
        if ($amt <= 0) continue;
        $o = GetZoneObject($mz);
        if (SWUObjGone($o)) continue;
        OnHealUnit(intval($player), $mz, $amt);
    }
};
