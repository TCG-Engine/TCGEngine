<?php
// SKY_058
// Cost 2 - Anakin Skywalker - Small Fry - [Vigilance,Heroism] - Power 2 - HP 3
// Text: When Played: If you control another Unique unit, give an Experience token to this unit.

// SKY_058 Anakin Skywalker (Small Fry) (PREVIEW) — When Played: if you control ANOTHER Unique unit, give an
// Experience token to this unit. Mandatory (no "you may"); checked when the ability RESOLVES.
//   · "you control" → the CONTROLLER's own arenas (a stolen unit counts, a teammate's does not — "you control"
//     is self-only in Team Suns, unlike "friendly").
//   · "another" → by UniqueID, never by CardID/title (a second copy of the same unique card is "another").
//   · "Unique unit" → a UNIT (arena object): an undeployed leader is not a unit, but a DEPLOYED leader unit is,
//     and every leader is unique. A TWI_116 Clone copy is "not unique" by its own text, even while it carries
//     the copied card's CardID — the same skip the uniqueness rule uses (SWUEnforceUniqueness) — so it never
//     counts. Tokens are non-unique by data.
$whenPlayedAbilities["SKY_058:0"] = function($player, $mzID) {
    global $playerID, $uniqueData; $playerID = intval($player);
    $self = GetZoneObject($mzID);
    if (SWUObjGone($self)) return;
    $selfUID = SWUObjUID($self, 0);
    $gate = false;
    foreach (['myGroundArena', 'mySpaceArena'] as $zone) {
        foreach (ZoneSearch($zone, AnyUnitFilter) as $mz) {
            $o = GetZoneObject($mz);
            if (SWUObjGone($o)) continue;
            if (intval($o->UniqueID ?? -1) === $selfUID) continue;              // "another"
            if (!empty($o->IsClone)) continue;                                  // a Clone copy is not unique
            if (!empty($uniqueData[$o->CardID ?? ''])) { $gate = true; break 2; }
        }
    }
    if ($gate) DoGiveExperienceToken(intval($player), $mzID);
};
