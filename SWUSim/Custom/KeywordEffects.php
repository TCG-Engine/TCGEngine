<?php
// A "granting" upgrade must be ACTIVE to grant. `_SWUUnitHasUpgrade` only asks whether the upgrade is
// physically attached, which is right for "is this unit upgraded?" questions but WRONG for every
// "attached unit gains <keyword>" grant: a BLANKED upgrade (SEC_046 Galen Erso naming it, LOF_202 Mind
// Trick, SEC_054 Exiled from the Force) grants nothing. Same rule the friendly-unit grant loops already
// apply to a blanked granting UNIT. Kept separate from `_SWUUnitHasUpgrade` because that helper has ~74
// call sites, many of which legitimately want "attached at all" regardless of blanking.
function _SWUUnitHasActiveUpgrade(object $unit, string $upgradeCardID): bool {
    // Iterate via GetUpgradesOnUnit (not the raw Subcards array) so every entry is a normalized OBJECT —
    // raw Subcards can hold plain arrays, and an array entry would silently bypass the LostAbilities check.
    foreach (GetUpgradesOnUnit($unit) as $sub) {
        if (($sub->CardID ?? '') !== $upgradeCardID || !empty($sub->removed)) continue;
        if (LostAbilities($sub)) continue;   // blanked → grants nothing
        return true;
    }
    return false;
}

// KeywordEffects.php
// Conditional and passively-granted keyword logic for SWUSim.
//
// Each HasConditionalKeyword_X($obj) / GetConditionalKeyword_X_Value($obj) is
// called as the 4th check inside the generated HasKeyword_X / GetKeyword_X_Value
// functions (GeneratedKeywordCode.php).  Add new card cases here as sets are
// implemented — never edit the generated file directly.

// ═════════════════════════════════════════════════════════════════════════════
// KEYWORD SUPPRESSION ("this unit loses <keyword> for this phase")
// A suppressor card tags the target with a TurnEffect equal to its own CardID. That
// bare CardID doubles as the Active Effects UI source (no suffix to parse). The
// generated HasKeyword_X functions call SWUKeywordSuppressed first, so suppression
// overrides innate/granted/conditional keywords. Naturally tiny — "X loses <kw>" is rare.
// ═════════════════════════════════════════════════════════════════════════════

$keywordSuppressors = [
    'SOR_140' => ['SENTINEL'],   // SpecForce Soldier — a unit loses Sentinel for this phase
    'JTL_077' => ['SABOTEUR'],   // In the Heat of Battle — each unit loses Saboteur for this phase
    'LOF_209' => ['HIDDEN'],     // Tusken Tracker — each enemy unit loses Hidden for this phase
    'SEC_185' => ['*'],          // TIE/ln Fighter — a ground unit loses ALL keywords (can't gain) this phase
    'HMW_221' => ['SENTINEL'],   // Teeka — mode 2 of her When Played: a unit loses Sentinel for this phase
];

// Bot-decision memo hook (perf, 2026-10-13): while a bot decision is scoring a FIXED board (SWUBotMemo, BotEvaluator.php)
// these pure board reads are cached per unit; anywhere else — every engine and web path — they compute fresh. Keyed on the
// unit's UniqueID (+ CardID), never on PHP object identity, which a lookahead restore can reuse.
function _SWUEngineMemo(string $key, callable $compute) {
    return function_exists('SWUBotMemo') ? SWUBotMemo($key, $compute) : $compute();
}

function SWUKeywordSuppressed($obj, string $keyword): bool {
    $uid = is_object($obj) ? intval($obj->UniqueID ?? 0) : 0;
    if ($uid <= 0) return _SWUKeywordSuppressedNow($obj, $keyword);
    $key = 'kwsup|' . $uid . '|' . strval($obj->CardID ?? '') . '|' . $keyword;
    if (!empty($GLOBALS['SWUBotMemoFast'])) return $GLOBALS['SWUBotMemo'][$key] ?? SWUBotMemoStore($key, _SWUKeywordSuppressedNow($obj, $keyword));
    if (!empty($GLOBALS['SWUBotMemoVerify'])) return _SWUEngineMemo($key, fn() => _SWUKeywordSuppressedNow($obj, $keyword));   // verify mode: the legacy path carries the hit check
    return _SWUKeywordSuppressedNow($obj, $keyword);
}
function _SWUKeywordSuppressedNow($obj, string $keyword): bool {
    global $keywordSuppressors;
    // ── Explicit "loses <keyword>" effects are checked FIRST. They strip a keyword no matter where it
    // came from, so they also take away the Grit that SEC_054 Exiled from the Force hands back — the
    // Exiled exception below is only meant to survive Exiled's OWN blanking, not an external strip
    // (SEC_185 Screeching TIE Fighter: "it loses its keywords (and can't gain keywords) for this phase").
    if (!empty($obj->TurnEffects)) {
        foreach ($obj->TurnEffects as $te) {
            if (!isset($keywordSuppressors[$te])) continue;
            if (in_array('*', $keywordSuppressors[$te], true)
                || in_array($keyword, $keywordSuppressors[$te], true)) return true;   // '*' = all keywords
        }
    }
    // SEC_054 Exiled from the Force — "loses all abilities EXCEPT for Grit." Grit survives the ability
    // loss (and is re-granted via HasConditionalKeyword_Grit), so never suppress GRIT for a SEC_054 host.
    // …but only while Exiled is the ONLY thing blanking it. If a SECOND effect (SEC_046 Galen, LOF_202
    // Mind Trick, SEC_038 Condemn, SHD_072 Imprisoned, a phase marker…) also blanks the unit, that effect
    // removes ALL abilities with no Grit exception, so Grit goes too.
    if ($keyword === 'GRIT' && is_object($obj) && _SWUUnitHasUpgrade($obj, 'SEC_054')
            && !LostAbilities($obj, 'SEC_054')) return false;
    // A unit that has lost all abilities has NO keyword — innate, granted, or gained.
    if (LostAbilities($obj)) return true;
    // ASH_040 Poe Dameron — "All units lose Sentinel." Field-presence: while any Poe is in play (either
    // player), every unit's Sentinel is suppressed.
    if ($keyword === 'SENTINEL' && is_object($obj)
        && (_SWUCountUnitsWithCardID(1, 'ASH_040') > 0 || _SWUCountUnitsWithCardID(2, 'ASH_040') > 0)) return true;
    // ASH_030 Marrok — "While this unit is upgraded, he loses Sentinel (and gains Saboteur)."
    if ($keyword === 'SENTINEL' && is_object($obj) && ($obj->CardID ?? '') === 'ASH_030' && _SWUIsUpgraded($obj)) return true;
    // ASH_068 Domesticated Loth-Cat — "Enemy units lose Ambush and Support." Field-presence suppression:
    // a unit's AMBUSH/SUPPORT is suppressed while an OPPONENT controls a Loth-Cat.
    if (($keyword === 'AMBUSH' || $keyword === 'SUPPORT') && is_object($obj)) {
        // ⚠ ANY opponent's Loth-Cat suppresses — was GetOpponent(), i.e. one seat and NULL above seat 2.
        foreach (OpponentsOf(intval($obj->Controller ?? 0)) as $loth_opp) {
            if (_SWUCountActiveUnitsWithCardID($loth_opp, 'ASH_068') > 0) return true;
        }
    }
    return false;   // the explicit $keywordSuppressors pass already ran at the top of this function
}

// CR: a unit that "loses all abilities" has none and CAN'T gain abilities — this gates innate,
// granted, AND would-be-gained abilities at every ability surface (keywords via SWUKeywordSuppressed,
// triggered abilities at their fire points, activated abilities, and constant passives it provides).
// Sources (extend this list as more "lose abilities" cards land):
//   • SOR_138 Force Lightning — TurnEffect "SOR_138" on the chosen unit (this phase).
//   • SHD_072 (upgrade) — "Attached unit loses its current abilities and can't gain abilities."
// TWI_255 Brain Invaders — true while ANY player controls a Brain Invaders (TWI_255) in play. Its
// constant ability makes each leader lose all abilities except epic actions, so leader ability loss is
// checked field-wide. Printed Ground, but scan both arenas in case it's moved.
function _SWUBrainInvadersInPlay(): bool {
    foreach (GetLiveSeatsArray() as $p) {
        foreach (array_merge(GetGroundArena($p), GetSpaceArena($p)) as $u) {
            if ($u !== null && empty($u->removed) && ($u->CardID ?? '') === 'TWI_255') return true;
        }
    }
    return false;
}

// $ignoreUpgradeCardID: skip ONE attached upgrade when deciding whether the unit is blanked. Used to ask
// "is this unit blanked by something OTHER than <this upgrade>?" — SEC_054 Exiled from the Force needs it,
// because its own blanking spares Grit while a SECOND blanking source must take Grit away too. Without the
// parameter that question is circular (Exiled would always see itself and answer "yes, blanked").
function LostAbilities($obj, string $ignoreUpgradeCardID = ''): bool {
    if ($obj === null) return false;
    $uid = is_object($obj) ? intval($obj->UniqueID ?? 0) : 0;
    if ($uid <= 0) return _SWULostAbilitiesNow($obj, $ignoreUpgradeCardID);
    $key = 'lost|' . $uid . '|' . strval($obj->CardID ?? '') . '|' . $ignoreUpgradeCardID;
    if (!empty($GLOBALS['SWUBotMemoFast'])) return $GLOBALS['SWUBotMemo'][$key] ?? SWUBotMemoStore($key, _SWULostAbilitiesNow($obj, $ignoreUpgradeCardID));
    if (!empty($GLOBALS['SWUBotMemoVerify'])) return _SWUEngineMemo($key, fn() => _SWULostAbilitiesNow($obj, $ignoreUpgradeCardID));   // verify mode: the legacy path carries the hit check
    return _SWULostAbilitiesNow($obj, $ignoreUpgradeCardID);
}
function _SWULostAbilitiesNow($obj, string $ignoreUpgradeCardID = ''): bool {
    // TWI_255 Brain Invaders — "Each leader loses all abilities except for epic actions and can't gain
    // abilities." A deployed leader UNIT loses all its abilities/keywords while a Brain Invaders is in
    // play (epic actions aren't dispatched through the ability handlers this gates, so deploy survives).
    if (IsLeaderUnit($obj) && _SWUBrainInvadersInPlay()) return true;
    if (!empty($obj->TurnEffects) && in_array('SOR_138', $obj->TurnEffects, true)) return true;
    if (!empty($obj->TurnEffects) && in_array('JTL_244', $obj->TurnEffects, true)) return true; // There Is No Escape
    if (!empty($obj->TurnEffects) && in_array('JTL_018', $obj->TurnEffects, true)) return true; // Kazuda Xiono
    if (!empty($obj->TurnEffects) && in_array('SEC_038', $obj->TurnEffects, true)) return true; // Condemn — loses all other abilities while attacking
    if (!empty($obj->TurnEffects) && in_array('SEC_157_DEF', $obj->TurnEffects, true)) return true; // One Way Out — defender loses all abilities for this attack
    if (!empty($obj->TurnEffects) && in_array('LAW_132', $obj->TurnEffects, true)) return true; // The Tree Remembers — loses all abilities this phase
    foreach (GetUpgradesOnUnit($obj) as $u) {
        $uCid = $u->CardID ?? '';
        if ($ignoreUpgradeCardID !== '' && $uCid === $ignoreUpgradeCardID) continue;
        if ($uCid === 'SHD_072') return true;
        // SEC_054 Exiled from the Force — "loses all abilities except for Grit." Full ability loss here;
        // the Grit exception is handled in SWUKeywordSuppressed (GRIT survives + is re-granted).
        if ($uCid === 'SEC_054') return true;
    }
    // SEC_046 Galen Erso — a non-leader card owned by Galen's opponent, whose name Galen named, loses
    // all abilities while Galen is in play. (An in-play arena object always has Owner set.)
    if (_SWUGalenSuppressesCard(intval($obj->Owner ?? $obj->Controller ?? 0), $obj->CardID ?? '')) return true;
    return false;
}

// After a "loses all abilities" effect is applied to a unit, a unit that was surviving with no
// remaining HP PURELY because of one of its own abilities (SEC_012 Cassian's "while you have the
// initiative, isn't defeated by having no remaining HP") loses that protection and must be defeated
// by the state-based no-remaining-HP check. Call this right after applying any whole-unit
// LOSE_ABILITIES marker. Only ever fires for a unit already at 0 remaining HP — a rare state — so it
// is inert for the common case.
function _SWUCheckDefeatAfterAbilityLoss(string $mzID): void {
    global $playerID;
    $o = GetZoneObject($mzID);
    if (SWUObjGone($o)) return;
    $hp = ObjectCurrentHP($o);
    if ($hp > 0 && intval($o->Damage ?? 0) >= $hp && !SWUImmuneToHpDefeat($o)) {
        // $mzID is in the CURRENT perspective ($playerID) — defeat under that same perspective so the
        // zone resolves to the right arena (SWUDefeatUnit resets $playerID to its first arg).
        SWUDefeatUnit(intval($playerID), $mzID, false, true); // SBA no-remaining-HP after ability loss
    }
}

// SEC_046 Galen Erso — true if $cardID, owned by $owner, is a NON-LEADER card whose title an OPPOSING
// in-play Galen named (so it loses all abilities AND can't gain abilities). Works for cards NOT in play
// (by CardID + owner) — used at every ability surface that keys on a card title rather than an object.
function _SWUGalenSuppressesCard(int $owner, string $cardID): bool {
    if ($owner <= 0 || $cardID === '') return false;
    $key = "galen|$owner|$cardID";
    if (!empty($GLOBALS['SWUBotMemoFast'])) return $GLOBALS['SWUBotMemo'][$key] ?? SWUBotMemoStore($key, _SWUGalenSuppressesCardNow($owner, $cardID));
    if (!empty($GLOBALS['SWUBotMemoVerify'])) return _SWUEngineMemo($key, fn() => _SWUGalenSuppressesCardNow($owner, $cardID));   // verify mode: the legacy path carries the hit check
    return _SWUGalenSuppressesCardNow($owner, $cardID);
}
function _SWUGalenSuppressesCardNow(int $owner, string $cardID): bool {
    if (CardType($cardID) === 'Leader') return false;             // "non-leader card" — excludes leaders
    $title = str_replace(' ', '_', (string)(CardTitle($cardID) ?? ''));
    return $title !== '' && _SWUGalenNames($owner, $title);
}

// True if an OPPONENT of $targetOwner controls a Galen (still in play) that named $titleEnc (the encoded
// card title). Stale flags (Galen left play) are skipped lazily.
// ⚠ EVERY opponent, not OtherPlayer(): official ruling "Galen's ability affects each card owned by each
// opponent". OtherPlayer() answers 1 for every seat but seat 1, so at 3+ seats a seat-2 Galen never saw
// a seat-3 card. OpponentsOf() is [OtherPlayer] at two seats, so Premier is byte-identical.
function _SWUGalenNames(int $targetOwner, string $titleEnc): bool {
    foreach (OpponentsOf($targetOwner) as $opp) {
        $opp = intval($opp);
        foreach (GetGlobalEffects($opp) as $e) {
            $flag = (string)($e->CardID ?? '');
            if (strpos($flag, 'SWU_GALEN|') !== 0) continue;
            $parts = explode('|', $flag);
            if (!_SWUUnitInPlayWithUID($opp, intval($parts[1] ?? 0))) continue;   // Galen gone → ignore
            if (($parts[2] ?? '') === $titleEnc) return true;
        }
    }
    return false;
}

// ═════════════════════════════════════════════════════════════════════════════
// ZONE HELPERS
// These cover patterns used throughout keyword checks.  They rely on the SWUSim
// zone accessors (ZoneAccessors.php): GetGroundArena($p), GetSpaceArena($p),
// GetResources($p), GetZoneObject($mzID), and the card-dictionary helpers
// CardAspect(), CardType(), TraitContains().
// ═════════════════════════════════════════════════════════════════════════════

function OtherPlayer(int $player): int {
    return $player === 1 ? 2 : 1;
}

// EVERY unit controlled by ANY opponent of $ctrl, already filtered to non-removed.
//
// ⚠ THIS IS THE SEAM FOR "an enemy unit …" / "an opponent controls …" KEYWORD CONDITIONS. They were
// all written as GetUnitsInPlay(OtherPlayer($ctrl)), which is a TWO-SEAT read: OtherPlayer() answers 2
// for seat 1 and 1 for every other seat, so at three or four seats one opponent is checked and the
// rest are invisible. That shipped as a live bug — game 850132, where a Duchess's Champion never
// gained Sentinel because the only seat that met its condition was the one OtherPlayer() skips.
//
// OpponentsOf() is seat-count-aware AND team-aware, so every caller inherits both for free: in Team
// Suns a teammate is never an opponent, and their units can therefore never satisfy an "enemy" clause.
//
// ⚠ Existence vs COUNT. Most callers ask "is there an enemy unit that …" and just need the wider pool.
// SEC_171 Punishing One asks "for EACH damaged enemy unit" and SUMS — for it a one-seat read is wrong
// even when that seat has a qualifying unit, because the total is short rather than absent.
function _SWUAllEnemyUnits(int $ctrl): array {
    $out = [];
    if ($ctrl <= 0) return $out;
    foreach (OpponentsOf($ctrl) as $opp) {
        foreach (GetUnitsInPlay($opp) as $u) {
            if (empty($u->removed)) $out[] = $u;
        }
    }
    return $out;
}

// Returns all non-removed unit objects in one arena for a player.
// $arena is 'Ground' or 'Space'.
function GetUnitsInArena(int $player, string $arena): array {
    $zone = $arena === 'Ground' ? GetGroundArena($player) : GetSpaceArena($player);
    $units = [];
    foreach ($zone as $obj) {
        if (!isset($obj->removed) || !$obj->removed) $units[] = $obj;
    }
    return $units;
}

// Returns all non-removed units in both arenas for a player.
function GetUnitsInPlay(int $player): array {
    $key = 'uip|' . $player;
    if (!empty($GLOBALS['SWUBotMemoFast'])) return $GLOBALS['SWUBotMemo'][$key] ?? SWUBotMemoStore($key, array_merge(GetUnitsInArena($player, 'Ground'), GetUnitsInArena($player, 'Space')));
    if (!empty($GLOBALS['SWUBotMemoVerify'])) return _SWUEngineMemo($key, fn() => array_merge(GetUnitsInArena($player, 'Ground'), GetUnitsInArena($player, 'Space')));   // verify mode: the legacy path carries the hit check
    return array_merge(GetUnitsInArena($player, 'Ground'), GetUnitsInArena($player, 'Space'));
}

// Returns all non-removed, non-captive upgrade objects attached to a unit.
// Subcards may be PHP arrays (deserialized path) or stdClass objects (runtime-added path).
function GetUpgradesOnUnit($obj): array {
    if (!is_array($obj->Subcards ?? null)) return [];
    $result = [];
    foreach ($obj->Subcards as $sub) {
        if (is_array($sub)) {
            if (!empty($sub['IsCaptive']) || !empty($sub['removed'])) continue;
            $result[] = (object)$sub;
        } else {
            if (($sub->IsCaptive ?? false) || ($sub->removed ?? false)) continue;
            $result[] = $sub;
        }
    }
    return $result;
}

function IsLeaderUnit($obj): bool {
    $uid = is_object($obj) ? intval($obj->UniqueID ?? 0) : 0;
    if ($uid > 0) {   // per-decision memo (perf 2026-12-19; BotEvaluator.php SWUBotMemo): ~137k calls a game. Location is in the key: a hand card and an arena unit may share an id.
        $key = 'ldr|' . $uid . '|' . strval($obj->CardID ?? '') . '|' . strval($obj->Location ?? '');
        if (!empty($GLOBALS['SWUBotMemoFast'])) return $GLOBALS['SWUBotMemo'][$key] ?? SWUBotMemoStore($key, _SWUIsLeaderUnitNow($obj));
        if (!empty($GLOBALS['SWUBotMemoVerify'])) return _SWUEngineMemo($key, fn() => _SWUIsLeaderUnitNow($obj));
    }
    return _SWUIsLeaderUnitNow($obj);
}
function _SWUIsLeaderUnitNow($obj): bool {
    // ⚠ `?? ''` is load-bearing, not defensive noise. CardType() returns NULL for any id that is not
    // in $typeData — which includes the literal 'CardBack' entries an OPPONENT's hidden zones are
    // serialized as. strpos(null, ...) is deprecated in PHP 8, and because this runs during zone
    // rendering the warning was emitted straight INTO the response payload: an opponent's Hand zone
    // arrived as "<b>Deprecated</b>: strpos()…CardBack 0 -<|>…", i.e. the wire string a client parser
    // has to read. Observed on a live 3-seat board while adding the Hand counter.
    $type = CardType($obj->CardID ?? '') ?? '';
    // "Leader Unit" covers future API entries that distinguish the two sides.
    // "Leader" cards in an arena zone are deployed leaders acting as units.
    if (strpos($type, 'Leader Unit') !== false) return true;
    $loc = $obj->Location ?? '';
    if (strpos($type, 'Leader') !== false
        && ($loc === 'GroundArena' || $loc === 'SpaceArena')) return true;
    // Derived: a normal unit hosting a leader Pilot subcard from the conversion set
    // (CardLeaderCanDeployAsUpgrade) becomes a Leader Unit per the deployBox text
    // "Attached unit is a leader unit." (e.g. JTL_001 Asajj Ventress).
    // JTL_013 Poe Dameron does NOT use CardLeaderCanDeployAsUpgrade (its attach action
    // uses different text), so it is correctly excluded from this set.
    if (!empty($obj->Subcards) && is_array($obj->Subcards)) {
        foreach ($obj->Subcards as $sub) {
            $isRemoved = is_array($sub) ? !empty($sub['removed']) : !empty($sub->removed);
            if ($isRemoved) continue;
            $isPilot   = is_array($sub) ? ($sub['IsPilot'] ?? false) : ($sub->IsPilot ?? false);
            if (!$isPilot) continue;
            $subCardID = is_array($sub) ? ($sub['CardID'] ?? '') : ($sub->CardID ?? '');
            if (CardLeaderCanDeployAsUpgrade($subCardID)) return true;
        }
    }
    // ASH_135 The Darksaber — "Attached unit is a leader unit." Same derived-leader status as a leader
    // Pilot subcard above; the host stays a normal Unit for defeat/bounce/return (only its status reads
    // as a leader unit), mirroring the JTL_001 pattern.
    if (_SWUUnitHasActiveUpgrade($obj, 'ASH_135')) return true;
    return false;
}

// Returns true if any of $player's units in play has the given aspect,
// optionally excluding the unit with UniqueID $excludeUID (self-exclusion).
function PlayerHasUnitWithAspectInPlay(int $player, string $aspect, $excludeUID = null): bool {
    foreach (GetUnitsInPlay($player) as $u) {
        if ($excludeUID !== null && $u->UniqueID == $excludeUID) continue;
        $raw = CardAspect($u->CardID);
        if (!$raw) continue;
        if (in_array($aspect, array_map('trim', explode(',', $raw)))) return true;
    }
    return false;
}

// Returns true if any of $player's units in play has the given trait,
// optionally excluding the unit with UniqueID $excludeUID.
function PlayerHasUnitWithTraitInPlay(int $player, string $trait, $excludeUID = null): bool {
    foreach (GetUnitsInPlay($player) as $u) {
        if ($excludeUID !== null && $u->UniqueID == $excludeUID) continue;
        if (TraitContains($u, $trait)) return true;
    }
    return false;
}

// Coordinate (CR 15.a): a Coordinate ability is active "while you control 3 or
// more units" — counting ALL units the player controls, including the unit that
// carries the Coordinate ability itself (TWI_106: "including this one"). This is
// purely a unit-count condition; whether a unit *has* Coordinate is a separate
// question answered by HasKeyword_Coordinate.
function IsCoordinateActive(int $player): bool {
    return count(GetUnitsInPlay($player)) >= 3;
}

// Per-unit Coordinate indicator for the card counters (schema Virtual:
// CoordinateActive / CoordinateInactive). A unit that HAS Coordinate shows the
// "active" icon while its controller meets the 3-unit condition, and the "inactive"
// icon while it has the keyword but the condition isn't met (CR 15.c). A unit
// without Coordinate shows neither. Return 1/0 for the Image counters (ShowZero=false
// hides 0); the two are mutually exclusive so only one icon ever renders.
function ObjectCoordinateActive($obj): int {
    if (SwuPgnIsViewerGame()) return 0;   // replay viewer: nothing is derived
    if (!HasKeyword_Coordinate($obj)) return 0;
    $player = intval($obj->Controller ?? $obj->Owner ?? $obj->PlayerID ?? 0);
    return ($player > 0 && IsCoordinateActive($player)) ? 1 : 0;
}
function ObjectCoordinateInactive($obj): int {
    if (SwuPgnIsViewerGame()) return 0;   // replay viewer: nothing is derived
    if (!HasKeyword_Coordinate($obj)) return 0;
    $player = intval($obj->Controller ?? $obj->Owner ?? $obj->PlayerID ?? 0);
    return ($player > 0 && IsCoordinateActive($player)) ? 0 : 1;
}

// Per-unit Saboteur indicator for the card counter (schema Virtual: HasSaboteur). 1 when the
// unit has the Saboteur keyword (printed or granted; CR — ignores enemy Sentinels and defeats
// the defender's shields). Static keyword, no board-state condition. Returns 1/0 for the Image
// counter (ShowZero=false hides 0).
function ObjectHasSaboteur($obj): int {
    $v = SwuPgnViewerKeyword($obj, 'saboteur'); if ($v !== null) return $v;   // replay viewer: the file's stated keywords
    return ($obj !== null && isset($obj->CardID) && HasKeyword_Saboteur($obj)) ? 1 : 0;
}

// Per-unit Overwhelm indicator for the card counter (schema Virtual: HasOverwhelm). 1 when the
// unit has the Overwhelm keyword (printed or granted; CR — excess attack damage spills to the
// defending player's base). Static keyword, no board-state condition. Returns 1/0 for the Image
// counter (ShowZero=false hides 0).
function ObjectHasOverwhelm($obj): int {
    $v = SwuPgnViewerKeyword($obj, 'overwhelm'); if ($v !== null) return $v;   // replay viewer: the file's stated keywords
    return ($obj !== null && isset($obj->CardID) && HasKeyword_Overwhelm($obj)) ? 1 : 0;
}

// Per-unit Grit indicator for the card counter (schema Virtual: HasGrit). 1 when the unit has
// the Grit keyword (printed or granted; CR — gets +1/+1 for each damage on it). Shown whenever
// the unit has Grit, regardless of its current damage. Returns 1/0 (ShowZero=false hides 0).
function ObjectHasGrit($obj): int {
    $v = SwuPgnViewerKeyword($obj, 'grit'); if ($v !== null) return $v;   // replay viewer: the file's stated keywords
    return ($obj !== null && isset($obj->CardID) && HasKeyword_Grit($obj)) ? 1 : 0;
}

// Tech-wall overlay flag (schema Virtual: HasSentinel + Overlay rule). 1 when the unit has the
// Sentinel keyword (printed or granted). Returns 1/0 for the overlay rule (shown when == 1).
function ObjectHasSentinel($obj): int {
    $v = SwuPgnViewerKeyword($obj, 'sentinel'); if ($v !== null) return $v;   // replay viewer: the file's stated keywords
    return ($obj !== null && isset($obj->CardID) && HasKeyword_Sentinel($obj)) ? 1 : 0;
}

// Per-unit Hidden indicator for the card counter (schema Virtual: HasHidden). 1 whenever the unit
// has the Hidden keyword (printed or granted), REGARDLESS of whether it's currently unattackable.
// (The separate smoke overlay keeps its own unattackable-only logic — see ObjectHiddenUnattackable.)
function ObjectHasHidden($obj): int {
    $v = SwuPgnViewerKeyword($obj, 'hidden'); if ($v !== null) return $v;   // replay viewer: the file's stated keywords
    return ($obj !== null && isset($obj->CardID) && HasKeyword_Hidden($obj)) ? 1 : 0;
}

// Per-unit Ambush indicator for the card counter (schema Virtual: HasAmbush). 1 when the unit has
// the Ambush keyword (printed or granted). Returns 1/0 (ShowZero=false hides 0).
function ObjectHasAmbush($obj): int {
    $v = SwuPgnViewerKeyword($obj, 'ambush'); if ($v !== null) return $v;   // replay viewer: the file's stated keywords
    return ($obj !== null && isset($obj->CardID) && HasKeyword_Ambush($obj)) ? 1 : 0;
}

// Per-unit Bounty indicator for the card counter (schema Virtual: HasBounty). 1 when the unit has
// the Bounty keyword (printed, granted by an upgrade, or granted by an effect). Returns 1/0.
function ObjectHasBounty($obj): int {
    $v = SwuPgnViewerKeyword($obj, 'bounty'); if ($v !== null) return $v;   // replay viewer: the file's stated keywords
    return ($obj !== null && isset($obj->CardID) && HasKeyword_Bounty($obj)) ? 1 : 0;
}

// Per-unit Raid indicator for the card counter (schema Virtual: HasRaid). 1 when the unit has the
// Raid keyword (printed or granted; CR — gets +X power while attacking). Raid is a VALUED keyword,
// but the badge is presence-only like Exploit's: the icon says "this unit has Raid", and the live
// power bonus is already visible in the CurrentPower counter while attacking. Returns 1/0
// (ShowZero=false hides 0). HasKeyword_Raid routes through SWUKeywordSuppressed, so a blanked unit
// (LostAbilities) correctly shows nothing.
function ObjectHasRaid($obj): int {
    $v = SwuPgnViewerKeyword($obj, 'raid'); if ($v !== null) return $v;   // replay viewer: the file's stated keywords
    return ($obj !== null && isset($obj->CardID) && HasKeyword_Raid($obj)) ? 1 : 0;
}

// Per-unit Restore indicator for the card counter (schema Virtual: HasRestore). 1 when the unit has
// the Restore keyword (printed or granted; CR — heals X damage from its controller's base on
// attack). Presence-only for the same reason as Raid above. Returns 1/0 (ShowZero=false hides 0).
function ObjectHasRestore($obj): int {
    $v = SwuPgnViewerKeyword($obj, 'restore'); if ($v !== null) return $v;   // replay viewer: the file's stated keywords
    return ($obj !== null && isset($obj->CardID) && HasKeyword_Restore($obj)) ? 1 : 0;
}

// Smoke-overlay flag (schema Virtual: HiddenUnattackable + Overlay rule). 1 while a unit is
// unattackable because of Hidden: it has the Hidden keyword AND entered play this phase
// (SWU_PLAYED_UNIT_{uid}, set on a real play and cleared at RegroupPhaseStart). Mirrors
// _SWUHiddenBlocksAttack so the overlay is shown exactly while the unit can't be attacked,
// and vanishes once the phase ends and the flag clears. Self-contained (no CombatLogic dep).
function ObjectHiddenUnattackable($obj): int {
    if (SwuPgnIsViewerGame()) return 0;   // replay viewer: nothing is derived
    if ($obj === null || !HasKeyword_Hidden($obj)) return 0;
    // ⚠ MUST MATCH _SWUHiddenBlocksAttack EXACTLY — the overlay claiming protection the attack gate
    // does not grant (or the reverse) is worse than no overlay. Same flag, same reason: CR 18.a is
    // played/DEPLOYED/created, and SWU_PLAYED_UNIT_ only ever means played (bug #1025/#1026).
    return GlobalEffectCount(intval($obj->Controller ?? 0), 'SWU_ENTERED_PHASE_' . intval($obj->UniqueID ?? 0)) > 0 ? 1 : 0;
}

// Thin wrapper so callers can write HasInitiative() without worrying about the
// intentional typo in the GA-inherited PlayerHasIniative().
function HasInitiative(int $player): bool {
    return PlayerHasIniative($player);
}

// ═════════════════════════════════════════════════════════════════════════════
// LOF_105 Oppo Rancisis — keyword-mirroring helpers
// "This unit gains <KW> while another friendly unit has <KW>." Other LOF_105 copies are EXCLUDED from the
// "another unit has it" check so two Rancisis can't mutually mirror into an infinite recursion.
// ═════════════════════════════════════════════════════════════════════════════
function _SWUUnitHasKeyword($u, string $kw): bool {
    switch ($kw) {
        case 'AMBUSH':     return HasKeyword_Ambush($u);
        case 'GRIT':       return HasKeyword_Grit($u);
        case 'HIDDEN':     return HasKeyword_Hidden($u);
        case 'OVERWHELM':  return HasKeyword_Overwhelm($u);
        case 'SABOTEUR':   return HasKeyword_Saboteur($u);
        case 'SENTINEL':   return HasKeyword_Sentinel($u);
        case 'SHIELDED':   return HasKeyword_Shielded($u);
        case 'RAID':       return HasKeyword_Raid($u);
        case 'RESTORE':    return HasKeyword_Restore($u);
        case 'BOUNTY':     return HasKeyword_Bounty($u);
        case 'COORDINATE': return HasKeyword_Coordinate($u);
    }
    return false;
}

// ═════════════════════════════════════════════════════════════════════════════
// JTL_053 The Ghost — "Each other friendly Spectre unit gains this unit's keywords."
// A friendly Spectre (NOT The Ghost itself) gains keyword K while a friendly in-play The Ghost has K.
// The Ghost is excluded as a recipient, so HasKeyword_K($ghost) never re-enters the share branch for the
// simple case.
// ═════════════════════════════════════════════════════════════════════════════
function _SWUGhostSharesKeyword($obj, string $kw): bool {
    static $inProgress = [];
    if (($obj->CardID ?? '') === 'JTL_053') return false;   // The Ghost is not its own recipient
    if (!HasTrait($obj->CardID ?? '', 'Spectre')) return false;
    $ctrl = intval($obj->Controller ?? 0);
    if ($ctrl <= 0) return false;
    $guard = intval($obj->UniqueID ?? 0) . '|' . $kw;
    if (isset($inProgress[$guard])) return false;
    $inProgress[$guard] = true;
    $has = false;
    foreach (GetUnitsInPlay($ctrl) as $u) {
        if (($u->CardID ?? '') === 'JTL_053' && empty($u->removed) && _SWUUnitHasKeyword($u, $kw)) { $has = true; break; }
    }
    unset($inProgress[$guard]);
    return $has;
}

// Value-keyword variant (Raid / Restore): the additive value a friendly Spectre gains from a friendly
// The Ghost that has keyword $kw. Same recipient + re-entrancy rules as _SWUGhostSharesKeyword.
function _SWUGhostSharesKeywordValue($obj, string $kw): int {
    static $inProgress = [];
    if (($obj->CardID ?? '') === 'JTL_053') return 0;
    if (!HasTrait($obj->CardID ?? '', 'Spectre')) return 0;
    $ctrl = intval($obj->Controller ?? 0);
    if ($ctrl <= 0) return 0;
    $guard = intval($obj->UniqueID ?? 0) . '|' . $kw;
    if (isset($inProgress[$guard])) return 0;
    $inProgress[$guard] = true;
    $best = 0;
    foreach (GetUnitsInPlay($ctrl) as $u) {
        if (($u->CardID ?? '') === 'JTL_053' && empty($u->removed)) {
            $v = ($kw === 'RAID') ? intval(GetKeyword_Raid_Value($u)) : intval(GetKeyword_Restore_Value($u));
            if ($v > $best) $best = $v;
        }
    }
    unset($inProgress[$guard]);
    return $best;
}
function _SWUMirrorAnotherFriendlyHasKeyword($obj, string $kw): bool {
    $self = intval($obj->UniqueID ?? -1);
    foreach (GetUnitsInPlay(intval($obj->Controller ?? 0)) as $u) {
        if (intval($u->UniqueID ?? -2) === $self) continue;
        if (($u->CardID ?? '') === 'LOF_105') continue;  // exclude other Rancisis (no mutual mirror)
        if (_SWUUnitHasKeyword($u, $kw)) return true;
    }
    return false;
}

// ═════════════════════════════════════════════════════════════════════════════
// AMBUSH
// ═════════════════════════════════════════════════════════════════════════════
// GENERIC KEYWORD GRANTERS
// ═════════════════════════════════════════════════════════════════════════════
// Three cards grant MANY keywords rather than one, so each used to be a duplicated line inside every
// applicable reader (20 copies). Their keyword sets are card-text facts and live here as data.
//   ASH_008 Moff Gideon (deployed): Ambush, Grit, Hidden, Overwhelm, Saboteur, Sentinel, Shielded, Support
//   JTL_047 Admiral Yularen:        "Choose Grit, Restore 1, Sentinel, or Shielded"
//   JTL_053 The Ghost:              "gains this unit's keywords" — unbounded, so no allow-list
// ⚠ BOOLEAN readers only. A GetConditionalKeyword_*_Value function ACCUMULATES an int and has its own
// additive helper (_SWUGhostSharesKeywordValue); a `return true` in one breaks the accumulation.
// ⚠ Call only from readers that already consulted one of the three — adding it elsewhere invents behavior.
//
// ORDERING RULE for every HasConditionalKeyword_* reader: the self-conditional `switch ($obj->CardID)`
// goes LAST. Its cases return an expression, so a card whose own condition is false would otherwise
// short-circuit the reader and lose grants from upgrades, auras and leaders. `return false` there means
// "no SELF grant", not "no keyword at all".
function _SWUGenericKeywordGrants($obj, string $kw): bool {
    // ASH_008 Moff Gideon — printed list. Maps the keyword token to the generated $<Keyword>_Cards
    // global the helper reads by variable-variable.
    static $gideon = [
        'AMBUSH' => 'Ambush_Cards', 'GRIT' => 'Grit_Cards', 'HIDDEN' => 'Hidden_Cards',
        'OVERWHELM' => 'Overwhelm_Cards', 'SABOTEUR' => 'Saboteur_Cards',
        'SENTINEL' => 'Sentinel_Cards', 'SHIELDED' => 'Shielded_Cards', 'SUPPORT' => 'Support_Cards',
    ];
    if (isset($gideon[$kw]) && _SWUAsh008GrantsKeyword($obj, $gideon[$kw])) return true;

    // JTL_047 Admiral Yularen — the four choosable keywords.
    static $yularen = ['GRIT' => 1, 'RESTORE' => 1, 'SENTINEL' => 1, 'SHIELDED' => 1];
    if (isset($yularen[$kw]) && _SWUYularenGrants($obj, $kw)) return true;

    // JTL_053 The Ghost — shares whatever keywords it actually has, so no allow-list.
    // ⚠ SUPPORT is excluded to preserve today's behavior EXACTLY: the Ghost line was never in
    // HasConditionalKeyword_Support. By RAW it arguably should be (Gideon can grant the Ghost Support,
    // which the Ghost would then share with friendly Spectres) — but that interaction is untested and
    // Support's reader is structurally unlike the others, so changing it belongs in its own pass with
    // its own guard, not smuggled into a refactor. Logged as an open question.
    if ($kw !== 'SUPPORT' && _SWUGhostSharesKeyword($obj, $kw)) return true;

    return false;
}

// ═════════════════════════════════════════════════════════════════════════════

// ASH_008 Moff Gideon (DEPLOYED leader unit) — "This unit gains <keyword> if there is an Imperial unit with
// <keyword> in your discard pile." One constant ability per keyword (Ambush/Grit/Hidden/Overwhelm/Saboteur/
// Sentinel/Shielded/Support). $keywordCardsGlobal is the innate-keyword lookup array name (e.g. 'Sentinel_Cards');
// a discard card is a printed-keyword source (not in play), so the innate array is the correct check.
function _SWUAsh008GrantsKeyword($obj, string $keywordCardsGlobal): bool {
    if (($obj->CardID ?? '') !== 'ASH_008') return false;   // only the deployed Moff Gideon leader unit
    $ctrl = intval($obj->Controller ?? 0);
    if ($ctrl <= 0) return false;
    global $$keywordCardsGlobal;
    $cards = $$keywordCardsGlobal ?? [];
    foreach (GetDiscard($ctrl) ?? [] as $d) {
        if (!empty($d->removed)) continue;
        $cid = $d->CardID ?? '';
        if ($cid === '' || strpos(CardType($cid) ?? '', 'Unit') === false) continue;
        if (!HasTrait($cid, 'Imperial')) continue;
        if (isset($cards[$cid])) return true;
    }
    return false;
}

function HasConditionalKeyword_Ambush($obj) {
    // Generic granters (ASH_008 Moff Gideon / JTL_047 Yularen / JTL_053 The Ghost) — see
    // _SWUGenericKeywordGrants: each card's keyword SET lives there as data.
    if (_SWUGenericKeywordGrants($obj, 'AMBUSH')) return true;

    $ctrl = intval($obj->Controller ?? 0);

    // ═══ A. GRANTED BY ANOTHER CARD ═══════════════════════════════════════════════════════════════
    // The recipient can be ANY unit, so these cannot be expressed as cases on $obj->CardID — that is
    // the whole reason this half is an if-chain and section B is a switch. Keyed by the GRANTER.

    // A1 — by another UNIT IN PLAY (auras and enablers).
    // SHD_188 4-LOM: each friendly unit NAMED Zuckuss gains Ambush. Matched by TITLE, not CardID —
    // another reason this rule can never become a switch case.
    if (SWUObjectTitle($obj) === 'Zuckuss' && _SWUCountUnitsWithCardID($ctrl, 'SHD_188') > 0) return true;
    foreach (GetUnitsInPlay($obj->Controller) as $u) {
        if ($u->UniqueID === $obj->UniqueID) continue;
        switch ($u->CardID) {
            case 'SOR_079': // Admiral Piett — friendly units costing 6+ gain Ambush
                if (intval(CardCost($obj->CardID)) >= 6 && strpos(CardType($obj->CardID), 'Unit') !== false) return true;
                break;
            case 'SOR_100': // Wedge Antilles — friendly Vehicle units gain Ambush
                if (TraitContains($obj, 'Vehicle')) return true;
                break;
            case 'IC27_067': // Darth Vader (Useless to Resist) — "Each other friendly unit gains Ambush."
                // No trait/cost/arena qualifier, so every other friendly unit qualifies — including
                // token units and deployed leader units. "other" is the UniqueID self-skip above.
                return true;
        }
    }

    // ═══ B. SELF-CONDITIONAL — the card grants ITSELF Ambush while some condition holds ════════════
    // Keyed by the RECIPIENT, so all of these are switch cases. Two sub-families:
    //   B1 — the condition reads OTHER UNITS IN PLAY
    //   B2 — the condition reads a CURRENT EFFECT / game state (a phase flag, the Force, a count)
    switch ($obj->CardID) {

        // ── B1: depends on other units in play ────────────────────────────────────────────────────
        case 'SOR_114': // Escort Skiff — while you control another COMMAND unit.
                        // (Shipped keyed on Cunning — wrong aspect — since the set was built.)
            return PlayerHasUnitWithAspectInPlay($obj->Controller, 'Command', $obj->UniqueID);
        case 'SOR_249': // Frontier AT-RT — while you control a Vehicle unit
            return PlayerHasUnitWithTraitInPlay($obj->Controller, 'Vehicle', $obj->UniqueID);
        case 'HMW_131': // Soaring Can-Cell — while you control a Kashyyyk base (the CONTROLLER's base)
            return _SWUControlsBaseWithTrait($ctrl, 'Kashyyyk');
        case 'TWI_081': // Droid Commando — while you control a Separatist unit
            return PlayerHasUnitWithTraitInPlay($obj->Controller, 'Separatist', $obj->UniqueID);
        case 'TWI_194': // Ahsoka Tano — "while you control fewer units than AN opponent (including
                        // this unit)". ANY ONE opponent above you satisfies it, so compare against the
                        // LARGEST opponent rather than a single hardcoded seat.
            $mine194 = count(GetUnitsInPlay($obj->Controller));
            foreach (OpponentsOf(intval($obj->Controller)) as $opp194) {
                if ($mine194 < count(GetUnitsInPlay($opp194))) return true;
            }
            return false;
        case 'LOF_118': // Terentatek — "while AN opponent controls a Force unit": any one of them.
            foreach (OpponentsOf(intval($ctrl)) as $opp118) {
                if (PlayerHasUnitWithTraitInPlay($opp118, 'Force')) return true;
            }
            return false;
        case 'ASH_113': // Mandalorian Flagship — while you control a leader unit
            foreach (GetUnitsInPlay($ctrl) as $u) {
                if (empty($u->removed) && IsLeaderUnit($u)) return true;
            }
            return false;
        case 'ASH_098': // AT-ST Raider — while you control another NON-UNIQUE unit
            foreach (GetUnitsInPlay($ctrl) as $u) {
                if (empty($u->removed) && intval($u->UniqueID ?? 0) !== intval($obj->UniqueID ?? 0)
                    && !CardUnique($u->CardID ?? '')) return true;
            }
            return false;
        case 'HMW_257': // Ewok Archers — while you control another unit that costs 3 or less
                        // (token units cost 0, so they qualify)
            foreach (GetUnitsInPlay($ctrl) as $u) {
                if (empty($u->removed) && intval($u->UniqueID ?? 0) !== intval($obj->UniqueID ?? 0)
                    && intval(CardCost($u->CardID ?? '')) <= 3) return true;
            }
            return false;
        case 'LOF_105': // Mirror — while another friendly unit has Ambush.
                        // ⚠ RECURSIVE: re-enters the keyword readers, which is why the helper carries
                        // its own re-entrancy guard. Do not "simplify" it into a plain scan.
            return _SWUMirrorAnotherFriendlyHasKeyword($obj, 'AMBUSH');

        // ── B2: depends on a current effect / game state ──────────────────────────────────────────
        case 'TWI_106': // Coruscant Guard — while Coordinate is active
            return IsCoordinateActive($obj->Controller);
        case 'LOF_231': // Darth Tyranus — while the Force is with you
            return PlayerHasTheForce($ctrl);
        case 'HMW_118': // Ryyk Blademaster — while you control 6 or more resources.
                        // "Control" counts EVERY resource, ready or exhausted (not availability), so
                        // paying this unit's own 4-cost out of exactly 6 still satisfies the gate.
                        // SWUResourceCount already excludes Credit tokens (CR 3.13).
            return SWUResourceCount($ctrl) >= 6;
        case 'TS26_75': // Jango Fett — while an enemy unit has attacked your base THIS PHASE
            return GlobalEffectCount($ctrl, 'SWU_BASE_ATTACKED') > 0;
        case 'SHD_204': // Millennium Falcon — "If you PLAY this unit from your HAND, it gains Ambush."
                        // The per-UID hand-source flag is stamped in ActivateCard before entry triggers
                        // collect, and cleared each round; smuggle/discard/deck plays never set it.
                        // It must live in durable game state, not call context — production re-reads
                        // keywords in a fresh process on every request.
            return GlobalEffectCount($ctrl, 'SWU_PLAYED_FROM_HAND_' . intval($obj->UniqueID ?? 0)) > 0;
    }

    return false;
}

// JTL_047 Admiral Yularen — "While this unit is in play, each friendly Vehicle unit gains the chosen
// keyword." The choice is stored as SWU_YULAREN_{sourceUID}_{kw} on the CONTROLLER's GlobalEffects, so
// this reader has to find the SOURCE by UID.
//
// ⚠ Two defects fixed 2026-08-27, both measured, and both the SAME shape already fixed on TWI_110 Huyang
// and LOF_191 BD-1 — this was the third member of that family:
//   • Do NOT filter the source scan to CardID === 'JTL_047'. The key is written by whichever unit's When
//     Played resolved, and TS26_34 Fives enters play "with the When Played abilities of another unit", so
//     a copied Yularen writes SWU_YULAREN_{FIVES_uid}_{kw} — never scanned, so the Vehicle gained nothing.
//     ⚠ The existing Clone_CopyOfYularenAlsoGrants section did NOT cover this and made it look covered: a
//     TWI_116 Clone enters play AS a JTL_047, so it passes a CardID filter. A Fives copy does not.
//   • Do NOT hardcode seats 1-2. GetGroundArena(1)/(2) only — a Yularen at seat 3 or 4 granted nothing to
//     anybody (Twin Suns two-seat hardcode family). Loop every live seat instead.
// The key is self-authenticating (only JTL_047#0, or a copy of it, ever writes it) and is already read
// against the Vehicle's own controller, so scanning every in-play unit by UID is correct and sufficient.
function _SWUYularenGrants($obj, string $kw): bool {
    if (!HasTrait($obj->CardID ?? '', 'Vehicle')) return false;
    $ctrl = intval($obj->Controller ?? 0);
    if ($ctrl <= 0) return false;
    for ($seat = 1; $seat <= SeatCountForGame(); $seat++) {
        foreach (array_merge(GetGroundArena($seat) ?? [], GetSpaceArena($seat) ?? []) as $u) {
            if (!empty($u->removed)) continue;
            if (GlobalEffectCount($ctrl, "SWU_YULAREN_" . intval($u->UniqueID ?? 0) . "_{$kw}") > 0) return true;
        }
    }
    return false;
}

function HasConditionalKeyword_Grit($obj) {
    // Generic granters (ASH_008 Moff Gideon / JTL_047 Yularen / JTL_053 The Ghost) — see
    // _SWUGenericKeywordGrants: each card's keyword SET lives there as data.
    if (_SWUGenericKeywordGrants($obj, 'GRIT')) return true;

    // SEC_054 grants Grit — but not when a SECOND blanking effect is also on the unit (see the matching
    // gate in SWUKeywordSuppressed). Otherwise the re-grant would hand Grit back after the other effect
    // stripped it.
    if (is_object($obj) && _SWUUnitHasUpgrade($obj, 'SEC_054')
            && !LostAbilities($obj, 'SEC_054')) return true;
    if (($obj->CardID ?? '') === 'LOF_105' && _SWUMirrorAnotherFriendlyHasKeyword($obj, 'GRIT')) return true;
    // JTL_150 Biggs Darklighter (pilot): if the attached unit is a Speeder, it gains Grit.
    if (_SWUUnitHasActiveUpgrade($obj, 'JTL_150') && HasTrait($obj->CardID ?? '', 'Speeder')) return true;
    // LOF_238 Darth Revan's Lightsabers: "If attached unit is a Sith, it gains Grit."
    if (_SWUUnitHasActiveUpgrade($obj, 'LOF_238') && HasTrait($obj->CardID ?? '', 'Sith')) return true;
    // HMW_191 Hunter's Instinct: "If attached unit is a Creature, it gains Grit." Object-aware trait read.
    if (_SWUUnitHasActiveUpgrade($obj, 'HMW_191') && TraitContains($obj, 'Creature')) return true;
    // HMW_006 Omega (deployed): "Other friendly Heroism units gain Grit." Team-wide, live, Omega-active —
    // see cards/hmw/Omega_CloseYourEyesAndFocus.php.
    if (function_exists('_SWUHmw006GrantsGrit') && _SWUHmw006GrantsGrit($obj)) return true;

    foreach (GetUnitsInPlay($obj->Controller) as $u) {
        if ($u->UniqueID === $obj->UniqueID) continue;
        switch ($u->CardID) {
            case 'SEC_088': // First Light — all friendly non-leader units gain Grit
            case 'SHD_036': // First Light (SHD reprint) — each other friendly non-leader unit gains Grit
                if (!IsLeaderUnit($obj)) return true;
                break;
        }
    }
    foreach (GetUpgradesOnUnit($obj) as $u) {
        switch ($u->CardID) {
            case 'JTL_001': // Asajj Ventress leader-pilot deployBox: "It gains Grit"
            case 'JTL_034': // Interceptor Ace (pilot) — "Attached unit gains Grit."
            case 'JTL_050': // Phantom II attached to The Ghost — "Attached unit ... gains Grit."
            case 'LAW_128': // Veiled Strength — "Attached unit gains Grit."
                return true;
        }
    }
    // Self-conditional cases LAST — see the ordering rule on _SWUGenericKeywordGrants.
    switch ($obj->CardID) {
        case 'TWI_050': // Luminara Unduli — while Coordinate is active
            return IsCoordinateActive($obj->Controller);
        case 'SEC_029': // Zam Wesell — while she has an upgrade attached
            return count(GetUpgradesOnUnit($obj)) > 0;
        case 'LOF_050': // Plo Koon — "While the Force is with you, this unit gains Grit."
            return PlayerHasTheForce(intval($obj->Controller ?? 0));
        case 'HMW_090': // Opee Sea Killer — "While you control a Naboo base, this unit gains Grit."
                        // "You" = the CONTROLLER (a stolen Opee reads the thief's base); the base is
                        // matched by TRAIT, so every Naboo printing counts.
            return _SWUControlsBaseWithTrait(intval($obj->Controller ?? 0), 'Naboo');
    }

    return false;
}

// ═════════════════════════════════════════════════════════════════════════════
// OVERWHELM
// ═════════════════════════════════════════════════════════════════════════════

// SEC_104 The Will of the People (upgrade) — attached unit gains: "While this unit is READY, each
// OTHER friendly unit gains Overwhelm, Raid 1, and Restore 1." True (for $obj) when a DIFFERENT friendly
// unit carries SEC_104 and is ready.
function _SWUSEC104AuraActive($obj): bool {
    $ctrl = intval($obj->Controller ?? 0);
    if ($ctrl <= 0) return false;
    foreach (GetUnitsInPlay($ctrl) as $u) {
        if (!empty($u->removed) || intval($u->UniqueID ?? 0) === intval($obj->UniqueID ?? 0)) continue;
        if (intval($u->Status ?? 0) === 1 && _SWUUnitHasActiveUpgrade($u, 'SEC_104')) return true;
    }
    return false;
}

// TS26_05 Savage Opress (front, undeployed) — "Each friendly unit with the most power among friendly
// units gains Overwhelm." Active only while the controller holds the undeployed Savage Opress leader.
function _SWUSavageFrontGrants($obj): bool {
    $ctrl = intval($obj->Controller ?? 0);
    if ($ctrl <= 0) return false;
    $undeployed = false;
    foreach (GetLeader($ctrl) as $l) {
        if (($l->CardID ?? '') === 'TS26_05' && empty($l->Deployed)) { $undeployed = true; break; }
    }
    if (!$undeployed) return false;
    $myPow = intval(ObjectCurrentPower($obj));
    $max = 0;
    foreach (GetUnitsInPlay($ctrl) as $u) { if (empty($u->removed)) $max = max($max, intval(ObjectCurrentPower($u))); }
    return $max >= 1 && $myPow === $max;
}

function HasConditionalKeyword_Overwhelm($obj) {
    // Generic granters (ASH_008 Moff Gideon / JTL_047 Yularen / JTL_053 The Ghost) — see
    // _SWUGenericKeywordGrants: each card's keyword SET lives there as data.
    if (_SWUGenericKeywordGrants($obj, 'OVERWHELM')) return true;

    // TWI_009 Maul (deployed) — "Each other friendly unit gains Overwhelm."
    if (($obj->CardID ?? '') !== 'TWI_009' && intval($obj->Controller ?? 0) > 0 && _SWULeaderDeployed(intval($obj->Controller), 'TWI_009')) return true;
    // TS26_05 Savage Opress (deployed) — "Each other friendly unit gains Overwhelm."
    if (($obj->CardID ?? '') !== 'TS26_05' && intval($obj->Controller ?? 0) > 0 && _SWULeaderDeployed(intval($obj->Controller), 'TS26_05')) return true;
    // TS26_05 Savage Opress (front, undeployed) — friendly unit with the most power gains Overwhelm.
    if (_SWUSavageFrontGrants($obj)) return true;
    // HMW_117 Chewbacca, Resourceful Wookiee — "While EACH resource you control is exhausted, this unit
    // gains Overwhelm." "Each" means ALL of them, so one ready resource switches it off — which is why
    // the ready count, not the exhausted count, is the thing to test.
    // Credit tokens are excluded by SWUResourceCount (CR 3.13), so a ready Credit does not block it.
    // ⚠ Vacuously TRUE while you control no resources at all (zero resources are all exhausted). That
    // is the plain reading of "each", and harmless — with no resources the Raid clause is also 0, so he
    // is a 0-power attacker either way — but it is a deliberate call, not an accident.
    // Identity, not CardID: ASH_230 Improvised Identity lends this clause to its host (see _SWUStatIdentities).
    if (in_array('HMW_117', _SWUStatIdentities($obj), true)) {
        $ctrl117 = intval($obj->Controller ?? 0);
        if ($ctrl117 > 0 && SWUResourceCount($ctrl117, true) === 0) return true;
    }
    // HMW_112 Military Academy (Fortify) — "Attached base gains: 'Friendly units gain Overwhelm.'"
    // Base-hosted and continuous: read live from the board, so it ends the moment the upgrade leaves.
    // "Friendly" is relative to the BASE's controller and spans the team (see the card file).
    if (function_exists('_SWUHmw112GrantsOverwhelm') && _SWUHmw112GrantsOverwhelm($obj)) return true;
    // SKY_098 General Hux (Malicious Compliance) — "While you control a First Order leader, this unit … gains
    // Overwhelm." (Lost abilities withhold every keyword upstream, in _SWUKeywordSuppressedNow.)
    if (_SWUStatIdentityCount($obj, 'SKY_098') > 0 && _SWUControlsFirstOrderLeader(intval($obj->Controller ?? 0))) return true;
    // IC27_101 General Hux — "Each other friendly First Order unit … gains Overwhelm." Team-wide (card file).
    if (function_exists('_SWUIc27101Count') && _SWUIc27101Count($obj) > 0) return true;
    if (_SWUUnitHasActiveUpgrade($obj, 'TWI_119')) return true;   // TWI_119 Nameless Valor — "Attached unit gains Overwhelm."
    if (_SWUUnitHasActiveUpgrade($obj, 'ASH_181')) return true;   // ASH_181 Mark My Words — "Attached unit gains Overwhelm."
    if (_SWUSEC104AuraActive($obj)) return true;   // SEC_104 aura
    // SEC_099 Naboo Royal Starship — each friendly LEADER unit gains Overwhelm.
    if (IsLeaderUnit($obj)) {
        foreach (GetUnitsInPlay(intval($obj->Controller ?? 0)) as $u) {
            if (empty($u->removed) && ($u->CardID ?? '') === 'SEC_099') return true;
        }
    }
    if (($obj->CardID ?? '') === 'LOF_105' && _SWUMirrorAnotherFriendlyHasKeyword($obj, 'OVERWHELM')) return true;

    // JTL_150 Biggs Darklighter (pilot): if the attached unit is a Fighter, it gains Overwhelm.
    if (_SWUUnitHasActiveUpgrade($obj, 'JTL_150') && HasTrait($obj->CardID ?? '', 'Fighter')) return true;
    foreach (GetUnitsInPlay($obj->Controller) as $u) {
        if ($u->UniqueID === $obj->UniqueID) continue;
        switch ($u->CardID) {
            case 'ASH_007': // Grand Admiral Sloane (deployed) — each OTHER friendly unit gains Overwhelm
                return true;
            case 'SHD_007': // Moff Gideon — units costing 3 or less gain Overwhelm while attacking
                if (intval(CardCost($obj->CardID)) <= 3) return true;
                break;
            case 'JTL_161': // Captain Tarkin — Vehicle units gain Overwhelm
                if (HasTrait($obj->CardID ?? '', 'Vehicle')) return true;
                break;
            case 'TWI_114': // Clone Commander Cody — each OTHER friendly unit gains Overwhelm while Coordinate active
                if (IsCoordinateActive(intval($obj->Controller ?? 0))) return true;
                break;
        }
    }
    foreach (GetUpgradesOnUnit($obj) as $u) {
        switch ($u->CardID) {
            case 'TWI_236': // Grievous's Wheel Bike — "Attached unit gains Overwhelm."
                return true;
        }
    }
    // Self-conditional cases LAST — see the ordering rule on _SWUGenericKeywordGrants.
    switch ($obj->CardID) {
        // SOR_130 / SHD_138: "while attacking a damaged/bounty unit" — combat-time only.
        // The combat resolver must re-check directly; return false here.
        case 'HMW_118': // Ryyk Blademaster — while you control 6 or more resources.
                        // "Control" counts EVERY resource, ready or exhausted; SWUResourceCount
                        // already excludes Credit tokens (CR 3.13). Twin of the Ambush case.
            return SWUResourceCount(intval($obj->Controller ?? 0)) >= 6;
        case 'SHD_169': // Clan Challengers — while upgraded
            return count(GetUpgradesOnUnit($obj)) > 0;
        case 'TWI_130': // Bo-Katan Kryze — while you have another Mandalorian unit
            return PlayerHasUnitWithTraitInPlay($obj->Controller, 'Mandalorian', $obj->UniqueID);
        case 'JTL_137': // Vonreg's TIE Interceptor — while it has 4 or more power
            return ObjectCurrentPower($obj) >= 4;
        case 'LOF_007': // Avar Kriss (deployed) — while the Force is with you, gains Overwhelm
            return intval($obj->Controller ?? 0) > 0 && PlayerHasTheForce(intval($obj->Controller));
    }

    return false;
}

// ═════════════════════════════════════════════════════════════════════════════
// SABOTEUR
// ═════════════════════════════════════════════════════════════════════════════

function HasConditionalKeyword_Saboteur($obj) {
    // Generic granters (ASH_008 Moff Gideon / JTL_047 Yularen / JTL_053 The Ghost) — see
    // _SWUGenericKeywordGrants: each card's keyword SET lives there as data.
    if (_SWUGenericKeywordGrants($obj, 'SABOTEUR')) return true;

    // TWI_010 Pre Vizsla (deployed) — "While you have 3 or more cards in your hand, this unit gains Saboteur."
    if (($obj->CardID ?? '') === 'TWI_010' && IsLeaderUnit($obj) && count(GetHand(intval($obj->Controller ?? 0))) >= 3) return true;
    // LAW_233 Galen Erso — "Enemy units gain Raid 1 and Saboteur." A unit gains it while ANY opponent of
    // its controller controls an ability-active LAW_233 (was OtherPlayer(): one seat, so a Galen on any
    // seat but 1 granted nothing to anybody above two seats).
    if (_SWUAnyOpponentControlsActive(intval($obj->Controller ?? 0), 'LAW_233')) return true;
    if (($obj->CardID ?? '') === 'LOF_105' && _SWUMirrorAnotherFriendlyHasKeyword($obj, 'SABOTEUR')) return true;
    // LOF_191 BD-1: the chosen unit gains Saboteur while the source is in play. A keyword does not stack,
    // so > 0 is the whole test — but it must go through the COUNT reader, because that is what scans the
    // link by source UID and therefore sees a BD-1 ability COPIED onto another unit (TS26_34 Fives).
    if (_SWULof191BuffCount($obj) > 0) return true;
    // IC27_160 Tantive IV — "Each other friendly Rebel unit gains Raid 2 and Saboteur." Team-wide (card file).
    if (function_exists('_SWUIc27160Count') && _SWUIc27160Count($obj) > 0) return true;
    // TWI_143 Jyn Erso — "While an enemy unit has been defeated this phase, this unit gains Saboteur."
    if (($obj->CardID ?? '') === 'TWI_143'
        && SWUEnemyUnitsDefeatedThisPhase(intval($obj->Controller ?? 0)) > 0) return true;
    // SHD_190 Zuckuss: each friendly unit named 4-LOM gains Saboteur.
    if (SWUObjectTitle($obj) === '4-LOM'
        && _SWUCountUnitsWithCardID(intval($obj->Controller ?? 0), 'SHD_190') > 0) return true;
    // SKY_149 Darth Vader (Fueled By Hate) — "While this unit has 10 or more power, he gains Saboteur." Reads the
    // unit's CURRENT power (the +2/+0 per Anakin, upgrades, auras — not attack-only bonuses). No lost-abilities
    // test here on purpose: _SWUKeywordSuppressedNow (HasKeyword_Saboteur's first line) already withholds EVERY
    // keyword from a unit that lost all abilities (pinned by DarthVader_FueledByHate.md::LostAbilities_PowerTen…).
    if (_SWUStatIdentityCount($obj, 'SKY_149') > 0 && ObjectCurrentPower($obj) >= 10) return true;
    // ASH_030 Marrok — "While this unit is upgraded, he loses Sentinel and gains Saboteur."
    if (($obj->CardID ?? '') === 'ASH_030' && _SWUIsUpgraded($obj)) return true;

    foreach (GetUpgradesOnUnit($obj) as $u) {
        switch ($u->CardID) {
            case 'SOR_166': // Infiltrator's Skill
            case 'LOF_215': // Ascension Cable
            case 'JTL_015': // Rio Durant deployed as a Pilot — "Attached unit … gains Saboteur"
                return true;
        }
    }
    // Self-conditional cases LAST — see the ordering rule on _SWUGenericKeywordGrants.
    switch ($obj->CardID) {
        case 'HMW_176': // Village Troublemaker — while you control an ENDOR base
            return _SWUControlsBaseWithTrait(intval($obj->Controller ?? 0), 'Endor');
        case 'TWI_243': // Republic Commando — while Coordinate is active
            return IsCoordinateActive($obj->Controller);
        case 'TWI_130': // Bo-Katan Kryze — while you have another Mandalorian unit
            return PlayerHasUnitWithTraitInPlay($obj->Controller, 'Mandalorian', $obj->UniqueID);
        case 'IC27_103': // Grand Inquisitor — while this unit is damaged (the Raid 3 half is in GetConditionalKeyword_Raid_Value)
            return function_exists('_SWUIc27103Active') && _SWUIc27103Active($obj);
    }

    return false;
}

// ═════════════════════════════════════════════════════════════════════════════
// SENTINEL
// ═════════════════════════════════════════════════════════════════════════════

// True if $player controls a Resistance card other than the unit with $selfUid — as a friendly unit
// (trait Resistance), an upgrade (trait Resistance, on any unit including self), or the leader (JTL_104).
function _SWUControlsAnotherResistance(int $player, int $selfUid): bool {
    if ($player <= 0) return false;
    foreach (GetLeader($player) as $l) {
        if (empty($l->removed) && HasTrait($l->CardID ?? '', 'Resistance')) return true;
    }
    foreach (GetUnitsInPlay($player) as $u) {
        if (intval($u->UniqueID ?? 0) !== $selfUid && HasTrait($u->CardID ?? '', 'Resistance')) return true;
        foreach (GetUpgradesOnUnit($u) as $up) {
            if (HasTrait($up->CardID ?? '', 'Resistance')) return true; // a Resistance upgrade is "another card"
        }
    }
    return false;
}

// Twin Suns house rule "Protected Leader" (spec 2026-12-14-twinsuns-protected-leader-design.md): while the rule is on,
// EVERY leader unit has Sentinel — a deployed leader, and a Vehicle a leader pilot is attached to (IsLeaderUnit: "Attached
// unit is a leader unit"). LIVE, not stamped at deploy, so it leaves with the pilot. It is granted here, below
// HasKeyword_Sentinel's suppression check, so "loses all abilities" / "loses Sentinel" / "can't gain" all still win.
// $gSWUProtectedLeaderIgnore lets SWUProtectedLeaderTokens ask "did it ALREADY have Sentinel" without this grant.
// ⚠ HOT PATH (every Sentinel lookup, bots included): GetSWUVar json-decodes the whole var blob, so a substring test on the
// raw blob screens out every game without the rule first. Off rules write nothing, so absent = off.
function SWUProtectedLeaderSentinel($obj): bool {
    global $gDecisionQueueVariables, $gSWUProtectedLeaderIgnore;
    if (!empty($gSWUProtectedLeaderIgnore)) return false;
    if (strpos((string)$gDecisionQueueVariables, 'HR_PROTECTEDLEADER') === false) return false;
    if (!function_exists('SWUHouseRule') || SWUHouseRule('protectedLeader') === null) return false;
    return is_object($obj) && empty($obj->removed) && IsLeaderUnit($obj);
}

function HasConditionalKeyword_Sentinel($obj) {
    if (SWUProtectedLeaderSentinel($obj)) return true;   // Twin Suns house rule "Protected Leader"
    // Generic granters (ASH_008 Moff Gideon / JTL_047 Yularen / JTL_053 The Ghost) — see
    // _SWUGenericKeywordGrants: each card's keyword SET lives there as data.
    if (_SWUGenericKeywordGrants($obj, 'SENTINEL')) return true;

    $ctrl = intval($obj->Controller ?? 0);
    $self = intval($obj->UniqueID ?? 0);

    // ═══ A. GRANTED BY AN UPGRADE ATTACHED TO THIS UNIT ═══════════════════════════════════════════
    // Keyed by the UPGRADE, so none of these can be a case on $obj->CardID — the host can be anything.
    if (_SWUUnitHasActiveUpgrade($obj, 'TWI_071')) return true;   // Unshakeable Will — "Attached unit gains Sentinel."
    if (_SWUUnitHasActiveUpgrade($obj, 'TS26_22')) return true;   // The Darksaber — same
    if (_SWUUnitHasActiveUpgrade($obj, 'JTL_058')) return true;   // Academy Graduate (pilot) — same
    if (_SWUUnitHasActiveUpgrade($obj, 'JTL_003')) return true;   // Lando Calrissian (leader deployed as a pilot) — same (Petranaki P-52)
    if (_SWUUnitHasActiveUpgrade($obj, 'ASH_198')) return true;   // Nowhere to Hide — same
    if (_SWUUnitHasActiveUpgrade($obj, 'SEC_071') && intval($obj->Status ?? 1) === 0) return true;   // only while the host is EXHAUSTED
    if (_SWUUnitHasActiveUpgrade($obj, 'ASH_066') && SWUObjectTitle($obj) === 'Luke Skywalker') return true;   // Luke's Jedi Lightsaber — only on Luke
    // LOF_261 Constructed Lightsaber — Sentinel only on a NON-Heroism, NON-Villainy host. (Its
    // Villainy→Raid 2 and Heroism→Restore 2 branches live in the Raid/Restore keyword functions.)
    if (_SWUUnitHasActiveUpgrade($obj, 'LOF_261') && _SWUIsNeutralCard($obj->CardID ?? '')) return true;
    // ⚠ These two are a SEPARATE loop on purpose: they read the raw subcards and do NOT gate on the
    // upgrade being active, unlike _SWUUnitHasActiveUpgrade above. Do not merge the two groups.
    foreach (GetUpgradesOnUnit($obj) as $u) {
        switch ($u->CardID) {
            case 'SOR_057': // Protector — "Attached unit gains Sentinel."
                return true;
            case 'JTL_109': { // Jarek Yeager (pilot) — while you control a ground unit AND a space unit
                $hasG = false; foreach (GetGroundArena($ctrl) as $g)  { if (empty($g->removed))  { $hasG = true; break; } }
                $hasS = false; foreach (GetSpaceArena($ctrl)  as $sp) { if (empty($sp->removed)) { $hasS = true; break; } }
                if ($hasG && $hasS) return true;
                break;
            }
        }
    }

    // ═══ B. GRANTED BY ANOTHER UNIT IN PLAY ═══════════════════════════════════════════════════════
    // Also keyed by the granter. The recursive share is deliberately LAST in this group — it re-enters
    // the keyword readers, so it is the most expensive check here.
    // ASH_007 Grand Admiral Sloane (deployed) — each OTHER friendly unit gains Sentinel.
    if ($ctrl > 0) {
        foreach (GetUnitsInPlay($ctrl) as $u) {
            if (empty($u->removed) && ($u->CardID ?? '') === 'ASH_007' && intval($u->UniqueID ?? -1) !== $self) return true;
        }
    }

    // ═══ C. SELF-CONDITIONAL — this card grants ITSELF Sentinel while a condition holds ════════════
    // Keyed by the RECIPIENT, so every one of these is a switch case.
    // Self-conditional cases LAST — see the ordering rule on _SWUGenericKeywordGrants.
    switch ($obj->CardID) {

        // ── C1: condition reads THIS unit's own state ────────────────────────────────────────────
        case 'TS26_50': // General Grievous — while undamaged
        case 'TS26_20': // 501st Veteran — while undamaged
        case 'SOR_048': // Vigilant Honor Guards — while undamaged
        case 'SEC_063': // Rotunda Senate Guards — while undamaged
            return intval($obj->Damage ?? 0) === 0;
        case 'ASH_243': // Darth Vader — while READY (he is also Shielded)
            return intval($obj->Status ?? 1) === 1;
        case 'LAW_105': // Cinta Kaz — while upgraded
        case 'SHD_034': // Supercommando Squad — while upgraded
        case 'SHD_247': // Protector of the Throne — while upgraded
        case 'JTL_053': // The Ghost — while upgraded
            return count(GetUpgradesOnUnit($obj)) > 0;

        // ── C2: condition reads OTHER units / the board ──────────────────────────────────────────
        case 'SOR_211': // Gamorrean Guards — while you control a Cunning unit
            return PlayerHasUnitWithAspectInPlay($obj->Controller, 'Cunning', $obj->UniqueID);
        case 'SHD_112': // Gamorrean Retainer — while you control a Command unit
            return PlayerHasUnitWithAspectInPlay($obj->Controller, 'Command', $obj->UniqueID);
        case 'SOR_082': // Emperor's Royal Guard — while you control an Official unit
            return PlayerHasUnitWithTraitInPlay($obj->Controller, 'Official');
        case 'TWI_043': // Outspoken Representative — while you control a Republic unit
            return PlayerHasUnitWithTraitInPlay($obj->Controller, 'Republic', $obj->UniqueID);
        case 'JTL_107': // Bunker Defender — while you control a Vehicle unit
            return PlayerHasUnitWithTraitInPlay($obj->Controller, 'Vehicle');
        case 'JTL_104': // Raddus — while you control ANOTHER Resistance card (unit, upgrade or leader)
            return _SWUControlsAnotherResistance($ctrl, $self);
        case 'ASH_079': // Koska Reeves — while you control a token unit
            foreach (GetUnitsInPlay($ctrl) as $u) {
                if (empty($u->removed) && strpos(CardType($u->CardID ?? '') ?? '', 'Token') !== false) return true;
            }
            return false;
        case 'ASH_120': // Warrior of Clan Kryze — while you control another EXHAUSTED unit
            foreach (GetUnitsInPlay($ctrl) as $u) {
                if (empty($u->removed) && intval($u->UniqueID ?? 0) !== $self && intval($u->Status ?? 1) === 0) return true;
            }
            return false;
        case 'ASH_078': // B-Wing Rearguard — while you control a ground unit
            foreach (GetGroundArena($ctrl) as $gu) {
                if (empty($gu->removed)) return true;
            }
            return false;
        case 'LOF_085': // Praetorian Guard — while you control a unit with 4 or more power
            foreach (GetUnitsInPlay($ctrl) as $u) {
                if (empty($u->removed) && intval(ObjectCurrentPower($u)) >= 4) return true;
            }
            return false;
        case 'ASH_049': // Shin Hati — while she is the ONLY friendly non-leader ground unit. She must
                        // herself BE a non-leader ground unit to qualify: once she becomes a leader unit
                        // (e.g. via ASH_135 The Darksaber) she no longer counts and loses Sentinel.
            if (IsLeaderUnit($obj)) return false;
            foreach (GetGroundArena($ctrl) as $u) {
                if (empty($u->removed) && !IsLeaderUnit($u) && intval($u->UniqueID ?? 0) !== $self) return false;
            }
            return true;
        case 'HMW_137': { // V-19 Skirmisher — while you control 3 or more units (itself included; seat only)
            $n137 = 0;
            foreach (GetUnitsInPlay($ctrl) as $u) { if (empty($u->removed)) $n137++; }
            return $n137 >= 3;
        }
        case 'HMW_259': // Pack Guardian — while this unit is ready
            return intval($obj->Status ?? 0) === 1;
        case 'HMW_142': // Wookiee Rangers — while you control another Wookiee unit OR a Kashyyyk base
            foreach (GetUnitsInPlay($ctrl) as $u) {
                if (empty($u->removed) && intval($u->UniqueID ?? 0) !== $self && TraitContains($u, 'Wookiee')) return true;
            }
            return _SWUControlsBaseWithTrait($ctrl, 'Kashyyyk');
        case 'SEC_079': // Corrupt Politician — while you control MORE units than an opponent
            if ($ctrl <= 0) return false;
            $mine = 0;   foreach (GetUnitsInPlay($ctrl) as $u)              { if (empty($u->removed)) $mine++; }
            // ANY ONE opponent below you satisfies it, so compare against the SMALLEST opponent
            // rather than a single hardcoded seat.
            foreach (OpponentsOf(intval($ctrl)) as $opp079) {
                $theirs = 0; foreach (GetUnitsInPlay($opp079) as $u) { if (empty($u->removed)) $theirs++; }
                if ($mine > $theirs) return true;
            }
            return false;
        case 'SHD_052': // Sugi — "while AN ENEMY UNIT is upgraded": every opponent's units.
            foreach (_SWUAllEnemyUnits(intval($obj->Controller)) as $u) {
                if (count(GetUpgradesOnUnit($u)) > 0) return true;
            }
            return false;

        // ── C3: condition reads a CURRENT EFFECT / game state ───────────────────────────────────
        case 'SOR_113': // Homestead Militia (SOR)
        case 'JTL_113': // Homestead Militia (JTL)
            // ⚠ SWUResourceCount, NOT count(GetResources()): a Credit token sits in the resource zone
            // but is NOT a resource (CR 3.13), and a raw count also includes `removed` tombstones —
            // either can push this gate over 6 and hand the unit a Sentinel it has not earned.
            // GameLogic.php carries this exact warning for the SHD_083/SOR_081 pair; this case block
            // (both Homestead printings) was one of three call sites that still missed it.
            return SWUResourceCount(intval($obj->Controller)) >= 6;
        case 'SOR_065': // Baze Malbus — while you have the initiative
            return HasInitiative($obj->Controller);
        case 'LOF_196': // Jedi Sentinel — while the Force is with you
            return PlayerHasTheForce($ctrl);
        case 'TWI_061': // Infantry of the 212th — while YOUR Coordinate is active
            return IsCoordinateActive($obj->Controller);
        case 'TWI_054': // Duchess's Champion — "While AN OPPONENT controls 3 or more units" (which is
                        // that opponent's Coordinate condition).
                        // ⚠ EVERY opponent, not OtherPlayer(). "An opponent" is satisfied by ANY one of
                        // them, and OtherPlayer() is a TWO-SEAT helper — it answers 2 for seat 1 and 1
                        // for every other seat, so at 3+ seats the far seat is invisible to it. Live
                        // (game 850132): P1's Champion never gained Sentinel while P3 sat on 4 units,
                        // because P2 — the only seat OtherPlayer() looks at — held 2.
                        // OpponentsOf() is the seat-count-aware list and is TEAM-AWARE for free: a Team
                        // Suns teammate is never an opponent, so their unit count cannot arm this.
                        // Same trap the Galen note at the top of this file describes.
            foreach (OpponentsOf(intval($obj->Controller)) as $opp054) {
                if (IsCoordinateActive($opp054)) return true;
            }
            return false;
        case 'HMW_074': { // Yord Fandar — while A BASE has 15 or more damage on it.
                          // ⚠ "a base" carries NO controller qualifier, so it means EITHER player's
                          // base — the same wording (and the same both-sides scan) as SOR_148 Guerilla
                          // Attack Pod's "If a base has 15 or more damage on it". Deliberately NOT the
                          // $ctrl-scoped read TWI_142 Anakin's Interceptor uses, whose text says
                          // "While YOUR base has 15 or more damage on it". Both readings are live in
                          // this engine, so scoping this one to the controller is the easy wrong answer.
                          // Recomputed on every read, so healing the base back under 15 removes it.
            foreach (GetLiveSeatsArray() as $p074) {
                foreach (GetBase($p074) as $b074) {
                    if (empty($b074->removed) && intval($b074->Damage ?? 0) >= 15) return true;
                }
            }
            return false;
        }
        case 'LOF_105': // Mirror — while another friendly unit has Sentinel.
                        // ⚠ RECURSIVE: re-enters the keyword readers; the helper carries its own
                        // re-entrancy guard. Do not "simplify" into a plain scan.
            return _SWUMirrorAnotherFriendlyHasKeyword($obj, 'SENTINEL');
    }

    return false;
}

function HasConditionalKeyword_Shielded($obj) {
    // Generic granters (ASH_008 Moff Gideon / JTL_047 Yularen / JTL_053 The Ghost) — see
    // _SWUGenericKeywordGrants: each card's keyword SET lives there as data.
    if (_SWUGenericKeywordGrants($obj, 'SHIELDED')) return true;

    if (($obj->CardID ?? '') === 'LOF_105' && _SWUMirrorAnotherFriendlyHasKeyword($obj, 'SHIELDED')) return true;
    switch ($obj->CardID) {
        case 'HMW_084': { // Gunga City Guard — while you control ANOTHER Gungan unit OR a Naboo base.
                          // Two independent enablers; "another" excludes itself by UniqueID (the Guard
                          // is itself a Gungan). TraitContains, not bare-CardID HasTrait, so a granted
                          // Gungan trait counts and a per-instance trait loss is honoured.
            $ctrl084 = intval($obj->Controller ?? 0);
            if ($ctrl084 <= 0) return false;
            if (_SWUControlsBaseWithTrait($ctrl084, 'Naboo')) return true;
            $self084 = intval($obj->UniqueID ?? 0);
            foreach (GetUnitsInPlay($ctrl084) as $u) {
                if (empty($u->removed) && intval($u->UniqueID ?? 0) !== $self084 && TraitContains($u, 'Gungan')) return true;
            }
            return false;
        }
        case 'SHD_212': // Privateer Scyk — while you have a Cunning unit
            return PlayerHasUnitWithAspectInPlay($obj->Controller, 'Cunning', $obj->UniqueID);
        case 'SHD_186': { // Hunter of the Haxion Brood — while opponent has a Bounty unit
            foreach (_SWUAllEnemyUnits(intval($obj->Controller)) as $u) {
                if (HasKeyword_Bounty($u)) return true;
            }
            return false;
        }
    }
    return false;
}

// ═════════════════════════════════════════════════════════════════════════════
// BOUNTY
// ═════════════════════════════════════════════════════════════════════════════

function HasConditionalKeyword_Bounty($obj) {
    // Generic granters (ASH_008 Moff Gideon / JTL_047 Yularen / JTL_053 The Ghost) — see
    // _SWUGenericKeywordGrants: each card's keyword SET lives there as data.
    if (_SWUGenericKeywordGrants($obj, 'BOUNTY')) return true;

    // Upgrade-granted Bounty — the attached unit gains a Bounty ability (the keyword shows the badge;
    // the custom reward is collected on defeat — see the granted-bounty snapshot in
    // CollectWhenDefeatedTriggers + SWUCollectBounty). Shared list: SWUBountyGrantUpgrades().
    foreach (GetUpgradesOnUnit($obj) as $u) {
        if (in_array($u->CardID, SWUBountyGrantUpgrades(), true)) return true;
    }
    // Self-conditional cases LAST — see the ordering rule on _SWUGenericKeywordGrants.
    switch ($obj->CardID) {
        case 'SHD_033': // Synara San — while exhausted (Status 0; 1 = ready)
        case 'SHD_165': // Unlicensed Headhunter — while exhausted
            return isset($obj->Status) && intval($obj->Status) === 0;
    }

    return false;
}

// The Bounty-granting upgrades ("Attached unit gains: 'Bounty — …'"). One list drives BOTH the
// badge (HasConditionalKeyword_Bounty above) and the defeat-time reward snapshot (the Subcards scan
// in CollectWhenDefeatedTriggers, GameLogic.php); each ID also needs its reward case in
// SWUCollectBounty. The snapshot param is uniformly "host was unique" (used by SHD_071/123/173).
function SWUBountyGrantUpgrades(): array {
    return ['SHD_068', 'SHD_071', 'SHD_123', 'SHD_125', 'SHD_173', 'SHD_176', 'SHD_221', 'SHD_222', 'SHD_226', 'SHD_261'];
}

// ═════════════════════════════════════════════════════════════════════════════
// SMUGGLE
// ═════════════════════════════════════════════════════════════════════════════

function HasConditionalKeyword_Smuggle($obj) {
    // SHD_248 Tech — "Each FRIENDLY resource gains Smuggle" while Tech is in a ground arena.
    //
    // ⚠ Resolve the RESOURCE'S OWN SEAT, not $obj->Controller. A resource does not reliably carry a
    // Controller: the generic move path (MZMove -> AddResources) and the test builder both omit it, so it
    // is frequently the literal '-'. GetGroundArena('-') then falls through its `default:` branch to
    // PLAYER 1's arena, so EVERY resource in the game answered "is there a Tech in play?" using P1's
    // board. That was wrong in BOTH directions and seat-asymmetric: P2's resources never gained the grant
    // even with P2's own Tech out, while P1's Tech handed Smuggle to the OPPONENT's resources (letting
    // SHD_114 Scanning Officer wipe a board it should not have touched).
    // PlayerID is the zone's owning seat and is always set. PlayerHasTechInPlay() is the same check,
    // already int-typed and controller-correct.
    $seat = intval($obj->PlayerID ?? 0);
    if ($seat <= 0) $seat = intval($obj->Controller ?? 0);
    if ($seat <= 0) return false;
    return PlayerHasTechInPlay($seat);
}

// ═════════════════════════════════════════════════════════════════════════════
// COORDINATE
// ═════════════════════════════════════════════════════════════════════════════

function HasConditionalKeyword_Coordinate($obj) {
    // Generic granters (ASH_008 Moff Gideon / JTL_047 Yularen / JTL_053 The Ghost) — see
    // _SWUGenericKeywordGrants: each card's keyword SET lives there as data.
    if (_SWUGenericKeywordGrants($obj, 'COORDINATE')) return true;

    foreach (GetUpgradesOnUnit($obj) as $u) {
        if ($u->CardID === 'TWI_051') return true; // For the Republic
    }
    return false;
}

// ═════════════════════════════════════════════════════════════════════════════
// PILOTING  /  HIDDEN  /  PLOT
// ═════════════════════════════════════════════════════════════════════════════

function HasConditionalKeyword_Piloting($obj) {
    return false;
}

function HasConditionalKeyword_Hidden($obj) {
    // Generic granters (ASH_008 Moff Gideon / JTL_047 Yularen / JTL_053 The Ghost) — see
    // _SWUGenericKeywordGrants: each card's keyword SET lives there as data.
    if (_SWUGenericKeywordGrants($obj, 'HIDDEN')) return true;

    if (($obj->CardID ?? '') === 'LOF_105' && _SWUMirrorAnotherFriendlyHasKeyword($obj, 'HIDDEN')) return true;
    if ($obj === null) return false;
    // HMW_162 Teebo — "Other friendly Ewok units gain Hidden." Granted to any EWOK unit whose controller
    // controls a Teebo other than itself. Teebo has Hidden innately, so he needs no self-grant; excluding
    // by UniqueID (not CardID) keeps a SECOND Teebo granting to the first, which is what "other" means.
    // TraitContains, not bare-CardID HasTrait, so a granted Ewok trait counts and a per-instance trait
    // loss is honoured. A Teebo that has lost all abilities stops granting (the grant is HIS ability).
    if (TraitContains($obj, 'Ewok')) {
        $ewokUid = intval($obj->UniqueID ?? -1);
        foreach (GetUnitsInPlay(intval($obj->Controller ?? 0)) as $u) {
            if (empty($u->removed) && ($u->CardID ?? '') === 'HMW_162'
                && intval($u->UniqueID ?? -2) !== $ewokUid && !LostAbilities($u)) return true;
        }
    }
    // ASH_177 Onyx Cinder — "Other friendly units gain Hidden." Granted to any unit whose controller
    // controls another Onyx Cinder. (Onyx Cinder itself has Hidden innately.)
    if (($obj->CardID ?? '') !== 'ASH_177') {
        $ash177Uid = intval($obj->UniqueID ?? -1);
        foreach (GetUnitsInPlay(intval($obj->Controller ?? 0)) as $u) {
            if (empty($u->removed) && ($u->CardID ?? '') === 'ASH_177' && intval($u->UniqueID ?? -2) !== $ash177Uid) return true;
        }
    }
    // LOF_132 Grand Inquisitor: "Other friendly Inquisitor units gain Hidden."
    if (HasTrait($obj->CardID ?? '', 'Inquisitor')) {
        $controller = intval($obj->Controller ?? 0);
        $selfUid    = intval($obj->UniqueID ?? -1);
        foreach (GetUnitsInPlay($controller) as $u) {
            if (empty($u->removed) && ($u->CardID ?? '') === 'LOF_132' && intval($u->UniqueID ?? -2) !== $selfUid) return true;
        }
    }
    // SEC_203 Tala Durith: "Each other friendly unit gains Hidden."
    $sec203Ctrl = intval($obj->Controller ?? 0);
    $sec203Self = intval($obj->UniqueID ?? -1);
    foreach (GetUnitsInPlay($sec203Ctrl) as $u) {
        if (empty($u->removed) && ($u->CardID ?? '') === 'SEC_203' && intval($u->UniqueID ?? -2) !== $sec203Self) return true;
    }
    // Self-conditional cases LAST — see the ordering rule on _SWUGenericKeywordGrants.
    switch ($obj->CardID) {
        case 'HMW_176': // Village Troublemaker — while you control an ENDOR base
            return _SWUControlsBaseWithTrait(intval($obj->Controller ?? 0), 'Endor');
        case 'HMW_104': // Garnac — while an opponent controls a Unique unit (see the card file)
            return function_exists('_SWUHmw104OpponentControlsUnique') && _SWUHmw104OpponentControlsUnique($obj);
    }

    return false;
}

function HasConditionalKeyword_Plot($obj) {
    return false;
}

// Fortify (HMW) — "Attach this to your base, not a unit." No card conditionally GAINS Fortify: it is
// printed on the upgrade itself and drives where the upgrade may attach (SWUGetUpgradeValidTargets).
// Required even so — the generated HasKeyword_Fortify() ends by delegating here, so its absence is a
// fatal the moment anything asks whether a card has the keyword.
function HasConditionalKeyword_Fortify($obj) {
    return false;
}

// Display flag for the resource-zone Plot icon (schema Virtual: HasPlot). 1 when a card
// in the resource zone has the Plot keyword (CR 19) — it can be played from resources when
// you deploy your leader. Returns 1/0 for the Image counter (ShowZero=false hides 0).
function ResourceHasPlot($obj): int {
    if ($obj === null || !isset($obj->CardID)) return 0;
    return HasKeyword_Plot($obj) ? 1 : 0;
}

// ═════════════════════════════════════════════════════════════════════════════
// SUPPORT  (ASH) — "When you play this unit, you may attack with another unit. It
// gains this unit's other abilities for this attack." Detection is innate-only for
// now; ASH_008 (granted Support via discard-pile condition) is handled separately
// if/when implemented. No card grants Support conditionally to a field unit yet.
// ═════════════════════════════════════════════════════════════════════════════
function HasConditionalKeyword_Support($obj) {
    // Generic granters (ASH_008 Moff Gideon / JTL_047 Yularen / JTL_053 The Ghost) — see
    // _SWUGenericKeywordGrants: each card's keyword SET lives there as data.
    if (_SWUGenericKeywordGrants($obj, 'SUPPORT')) return true;

    return false;
}

// ═════════════════════════════════════════════════════════════════════════════
// RAID  (value keyword)
// ═════════════════════════════════════════════════════════════════════════════

function GetConditionalKeyword_Raid_Value($obj) {
    $amount = 0;
    // HMW_001 Asajj Ventress — "for this attack replace any Raid it has or gains with Restore, or
    // vice versa". The PLAYER CHOOSES the direction (user ruling 2026-09-08); the delta subtracts the
    // replaced keyword and adds that much of the other. See the card file for the re-entrancy note.
    if (function_exists('_SWUHmw001SwapDelta')) $amount += _SWUHmw001SwapDelta($obj, 'RAID');
    $amount += _SWUGhostSharesKeywordValue($obj, 'RAID');   // JTL_053 The Ghost keyword share (additive)
    // TWI_169 Clone Cohort (upgrade) — "Attached unit gains Raid 2." Lives in the per-upgrade loop below,
    // which counts each attached copy (non-unique: two Cohorts = Raid 4, CR 7.5.8.b) and skips a blanked one.
    // TWI_164 Hevy — "Coordinate - Raid 2."
    if (($obj->CardID ?? '') === 'TWI_164' && IsCoordinateActive(intval($obj->Controller ?? 0))) $amount += 2;
    // TWI_196 Plo Koon — "Coordinate - Raid 3."
    if (($obj->CardID ?? '') === 'TWI_196' && IsCoordinateActive(intval($obj->Controller ?? 0))) $amount += 3;
    // TWI_180 Separatist Commando — "While you control another Separatist unit, this unit gains Raid 2."
    if (($obj->CardID ?? '') === 'TWI_180'
        && PlayerHasUnitWithTraitInPlay(intval($obj->Controller ?? 0), 'Separatist', $obj->UniqueID ?? null)) $amount += 2;
    // ASH_093 Captain Pellaeon — "While a leader unit has been defeated this phase, this unit gains Raid 3."
    if (($obj->CardID ?? '') === 'ASH_093' && GlobalEffectCount(intval($obj->Controller ?? 0), 'SWU_LEADER_DEFEATED_PHASE') > 0) $amount += 3;
    // HMW_117 Chewbacca, Resourceful Wookiee — "Raid 1 for each exhausted resource you control."
    // His printed power is 0, so this clause IS his damage. Counted via SWUResourceCount, never the raw
    // resource zone: a Credit token sits in that zone but is NOT a resource (CR 3.13), and counting the
    // zone would inflate the Raid value for every Credit the player is holding.
    // "You control" is the CONTROLLER — a Chewbacca under a take-control effect reads the new
    // controller's resources, not his owner's.
    // Counted per IDENTITY: ASH_230 Improvised Identity lends this clause to its host, and a lent copy on a
    // Chewbacca stacks with his own (Raid values add) — see _SWUStatIdentityCount.
    $n117 = _SWUStatIdentityCount($obj, 'HMW_117');
    if ($n117 > 0) {
        $ctrl117 = intval($obj->Controller ?? 0);
        if ($ctrl117 > 0) $amount += $n117 * (SWUResourceCount($ctrl117) - SWUResourceCount($ctrl117, true));
    }
    // HMW_212 The Chieftain — "This unit gains Raid 1 for each other friendly Tusken unit."
    // _SWUCountFriendlyTraitUnits excludes the source by UniqueID (she is herself a Tusken, so a count
    // that forgets that reads one too many) and uses TraitContains + GetUnitsInPlay, so a GRANTED Tusken
    // trait counts and a deployed leader unit counts as a unit.
    // HMW_138 Commander Gree — "While there are 3 or more Command aspect icons among friendly units (including
    // this one) and upgrades, this unit gains Raid 4." See cards/hmw/CommanderGree_OfThe41stEliteCorps.php.
    if (($obj->CardID ?? '') === 'HMW_138' && function_exists('_SWUHmw138CommandIcons')
        && _SWUHmw138CommandIcons(intval($obj->Controller ?? 0)) >= 3) $amount += 4;
    if (($obj->CardID ?? '') === 'HMW_212') {
        $amount += _SWUCountFriendlyTraitUnits(intval($obj->Controller ?? 0), 'Tusken', intval($obj->UniqueID ?? 0));
    }
    // ASH_105 Bo-Katan Kryze — "While you control another Mandalorian unit, this unit gains Raid 2."
    if (($obj->CardID ?? '') === 'ASH_105') {
        $selfUid105 = intval($obj->UniqueID ?? 0);
        foreach (GetUnitsInPlay(intval($obj->Controller ?? 0)) as $u) {
            if (empty($u->removed) && intval($u->UniqueID ?? 0) !== $selfUid105 && TraitContains($u, 'Mandalorian')) { $amount += 2; break; }
        }
    }
    if (_SWUSEC104AuraActive($obj)) $amount += 1;   // SEC_104 aura — Raid 1
    // IC27_160 Tantive IV — "Each other friendly Rebel unit gains Raid 2 …" Each Tantive on the team is its own
    // source, so the values add (CR 7.5.8.b). See the card file.
    if (function_exists('_SWUIc27160Count')) $amount += 2 * _SWUIc27160Count($obj);
    // HMW_126 Verdant Fortress (Fortify) — "Attached base gains: 'Friendly units gain Raid 1.'"
    // Base-hosted and continuous, read live. Numeric, so EACH copy on each friendly base (own + team)
    // adds its own Raid 1 (CR 7.5.8.b) — the difference from HMW_112's boolean Overwhelm. See the card file.
    if (function_exists('_SWUHmw126RaidGrant')) $amount += _SWUHmw126RaidGrant($obj);
    // LAW_233 Galen Erso — "Enemy units gain Raid 1 and Saboteur." (Raid half.) Each Galen is its own
    // source, so Raid STACKS (CR 7.5.8.b, user ruling 2026-09-10 — this used to be deliberately boolean).
    // Unique, so one per player: two only arise from two OPPONENTS (Twin Suns), where it is Raid 2.
    // The Saboteur half stays boolean — Saboteur does not stack.
    foreach (OpponentsOf(intval($obj->Controller ?? 0)) as $opp233) {
        $amount += _SWUCountActiveUnitsWithCardID(intval($opp233), 'LAW_233');
    }
    // SEC_140 Hondo Ohnaka — each OTHER friendly unit gains Raid 1.
    // SEC_099 Naboo Royal Starship — each friendly LEADER unit gains Raid 2.
    foreach (GetUnitsInPlay(intval($obj->Controller ?? 0)) as $u) {
        if (empty($u->removed) && intval($u->UniqueID ?? 0) !== intval($obj->UniqueID ?? 0) && ($u->CardID ?? '') === 'SEC_140') { $amount += 1; break; }
    }
    if (IsLeaderUnit($obj)) {
        foreach (GetUnitsInPlay(intval($obj->Controller ?? 0)) as $u) {
            if (empty($u->removed) && ($u->CardID ?? '') === 'SEC_099') { $amount += 2; break; }
        }
    }
    // SEC_201 Anakin Skywalker — Raid 2 while you control Padmé Amidala (leader or unit).
    if (($obj->CardID ?? '') === 'SEC_201' && _SWUControlsTitle(intval($obj->Controller ?? 0), ['Padmé Amidala'])) $amount += 2;
    // LOF_105 Oppo Rancisis — "gains Raid 2 while another friendly unit has Raid."
    if (($obj->CardID ?? '') === 'LOF_105' && _SWUMirrorAnotherFriendlyHasKeyword($obj, 'RAID')) $amount += 2;
    // SEC_155 Alexsandr Kallus — each OTHER friendly unique unit gains Raid 2 while you have the initiative.
    if (CardUnique($obj->CardID ?? '')) {
        $kctrl = intval($obj->Controller ?? 0);
        if ($kctrl > 0 && PlayerHasIniative($kctrl)) {
            foreach (GetUnitsInPlay($kctrl) as $ku) {
                if (!empty($ku->removed) || intval($ku->UniqueID ?? 0) === intval($obj->UniqueID ?? 0)) continue;
                if (($ku->CardID ?? '') === 'SEC_155') { $amount += 2; break; }
            }
        }
    }
    // SEC_010 Dedra Meero (deployed) — Raid 2 while you have more cards in hand than an opponent.
    // ⚠ MISSED BY THE FIRST PASS (found 2026-08-24 by the card-specific-rulings retro sweep). SEC_010's
    // FRONT side was converted, but this DEPLOYED gate lives in KeywordEffects.php and still asked one
    // seat — a leader is not done until BOTH sides clear independently (§5 checklist item 4).
    // OFFICIAL RULING (10/31/2025): "If there are multiple opponents, the controlling player chooses which
    // one will be 'an opponent.'" The gate is strictly beneficial and the chosen opponent is never
    // referenced again, so the controller's optimal choice is always "the opponent with the FEWEST cards"
    // — auto-resolved here rather than prompted (invariant I2: never raise a prompt whose answer is
    // forced). Prompting would add a click to every Raid recalculation, which happens constantly.
    // ⚠ NOTE THE DIRECTION: this is "MORE than an opponent", so it compares against the MINIMUM hand.
    // Its sibling LAW_083 is "FEWER than an opponent" and compares against the MAXIMUM. Getting the
    // quantifier backwards silently inverts the card.
    if (($obj->CardID ?? '') === 'SEC_010') {
        $dctrl = intval($obj->Controller ?? 0);
        if ($dctrl > 0) {
            $myH = 0; foreach (GetHand($dctrl) as $h) if (empty($h->removed)) $myH++;
            $minOpH = null;
            foreach (OpponentsOf($dctrl) as $dopp) {
                $c = 0; foreach (GetHand($dopp) as $h) if (empty($h->removed)) $c++;
                if ($minOpH === null || $c < $minOpH) $minOpH = $c;
            }
            if ($minOpH !== null && $myH > $minOpH) $amount += 2;
        }
    }
    switch ($obj->CardID) {
        case 'IC27_071': // Avar Kriss (For Light and Life) — "gains Raid 1 for each other friendly unit."
            // Additive on top of her PRINTED Raid 1 ($Raid_Cards), which GetKeyword_Raid_Value adds
            // before calling this — so alone she is Raid 1, with N other friendly units Raid 1+N.
            // Counted live on every read, so the total tracks units entering/leaving play.
            $selfUid071 = intval($obj->UniqueID ?? 0);
            foreach (GetUnitsInPlay(intval($obj->Controller ?? 0)) as $fu071) {
                if (empty($fu071->removed) && intval($fu071->UniqueID ?? 0) !== $selfUid071) $amount += 1;
            }
            break;
        case 'SEC_171': // Punishing One — Raid 1 for each damaged enemy unit
            // ⚠ COUNTS, so a one-seat read was SHORT rather than absent — see _SWUAllEnemyUnits.
            foreach (_SWUAllEnemyUnits(intval($obj->Controller ?? 0)) as $eu) {
                if (intval($eu->Damage ?? 0) > 0) $amount += 1;
            }
            break;
        case 'SEC_134': // Hunting Assassin Droid — Raid 2 while an enemy unit is damaged
            foreach (_SWUAllEnemyUnits(intval($obj->Controller ?? 0)) as $eu) {
                if (intval($eu->Damage ?? 0) > 0) { $amount += 2; break; }
            }
            break;
        case 'SEC_249': // High Command Councilor — Raid 2 while you control another Official unit
            foreach (GetUnitsInPlay(intval($obj->Controller ?? 0)) as $fu) {
                if (empty($fu->removed) && intval($fu->UniqueID ?? 0) !== intval($obj->UniqueID ?? 0)
                    && HasTrait($fu->CardID ?? '', 'Official')) { $amount += 2; break; }
            }
            break;
        case 'SOR_159': // Partisan Insurgent — Raid 2 while another Aggression unit in play
            if (PlayerHasUnitWithAspectInPlay($obj->Controller, 'Aggression', $obj->UniqueID)) $amount += 2;
            break;
        case 'SHD_168': // Hunting Nexu — Raid 2 while another Aggression unit in play
            if (PlayerHasUnitWithAspectInPlay($obj->Controller, 'Aggression', $obj->UniqueID)) $amount += 2;
            break;
        case 'SOR_131': // Fifth Brother — Raid equal to damage taken
            $amount += intval(isset($obj->Damage) ? $obj->Damage : 0);
            break;
        case 'IC27_103': // Grand Inquisitor — Raid 3 while this unit is damaged (Saboteur half: HasConditionalKeyword_Saboteur)
            if (function_exists('_SWUIc27103Active') && _SWUIc27103Active($obj)) $amount += 3;
            break;
        case 'LOF_162': // Hunting Nexu — Raid 2 while you control another Aggression unit
            if (PlayerHasUnitWithAspectInPlay($obj->Controller, 'Aggression', $obj->UniqueID)) $amount += 2;
            break;
        case 'LOF_212': // Life Wind Sage — Raid 2 while an enemy unit is exhausted
            foreach (_SWUAllEnemyUnits(intval($obj->Controller ?? 0)) as $eu) {
                if (intval($eu->Status ?? 0) !== 1) { $amount += 2; break; }
            }
            break;
        case 'SOR_188': // Chopper — Raid 1 while you control ANOTHER Spectre unit
            foreach (GetUnitsInPlay($obj->Controller) as $u) {
                if ($u->UniqueID === $obj->UniqueID) continue;
                if (HasTrait($u->CardID, 'Spectre')) { $amount += 1; break; }
            }
            break;
        case 'JTL_081': // First Order TIE Fighter — Raid 1 while you control a token unit
            foreach (GetUnitsInPlay($obj->Controller) as $u) {
                if (EffectiveCardType($u) === 'Token Unit') { $amount += 1; break; }
            }
            break;
        case 'JTL_137': // Vonreg's TIE Interceptor — Raid 1 while it has 6 or more power
            if (ObjectCurrentPower($obj) >= 6) $amount += 1;
            break;
        case 'JTL_257': // Flanking Fang Fighter — Raid 2 while you control ANOTHER Fighter unit
            foreach (GetUnitsInPlay($obj->Controller) as $u) {
                if ($u->UniqueID === $obj->UniqueID) continue;
                if (HasTrait($u->CardID, 'Fighter')) { $amount += 2; break; }
            }
            break;
    }
    foreach (GetUnitsInPlay($obj->Controller) as $u) {
        if ($u->UniqueID === $obj->UniqueID) continue;
        if (LostAbilities($u)) continue; // a blanked source (LOF_202 Mind Trick) can't grant keywords to allies
        switch ($u->CardID) {
            case 'SOR_012': // IG-88 Leader Unit — all other friendly units get +1 Raid
                $amount += 1;
                break;
            case 'SOR_144': // Red Three — each other friendly Heroism unit gains Raid 1
                if (strpos(CardAspect($obj->CardID) ?? '', 'Heroism') !== false) $amount += 1;
                break;
            case 'JTL_134': // General Hux — each other friendly First Order unit gains Raid 1
                if (HasTrait($obj->CardID, 'First Order')) $amount += 1;
                break;
        }
    }
    foreach (GetUpgradesOnUnit($obj) as $u) {
        // A BLANKED upgrade grants nothing (SEC_046 Galen Erso naming it, LOF_202 Mind Trick, …) —
        // same rule the friendly-unit grant loop already applies to a blanked granting UNIT.
        if (LostAbilities($u)) continue;
        switch ($u->CardID) {
            case 'JTL_211': // Independent Smuggler (pilot) — "Attached unit gains Raid 1."
                $amount += 1;
                break;
            case 'TWI_169': // Clone Cohort — "Attached unit gains Raid 2." (per copy)
            case 'HMW_190': // Enraged — "Attached unit gains Raid 2." (per copy; Raid stacks, CR 7.5.8.b)
                $amount += 2;
                break;
            case 'LOF_261': // Constructed Lightsaber — "If attached unit is a Villainy unit, it gains Raid 2."
                if (strpos(CardAspect($obj->CardID) ?? '', 'Villainy') !== false) $amount += 2;
                break;
        }
    }
    // LOF_169 Invasion Control Ship: "Friendly Droid units gain Raid 2." (field-source grant.)
    // NON-unique, so each ship is its own source and Raid stacks (CR 7.5.8.b, user ruling 2026-09-10):
    // two ships = Raid 4. Counted over ACTIVE copies, so a blanked ship (SEC_046 Galen, LOF_202) grants
    // nothing — the rule the friendly-unit grant loop above already applies.
    if (HasTrait($obj->CardID ?? '', 'Droid')) {
        $amount += 2 * _SWUCountActiveUnitsWithCardID(intval($obj->Controller ?? 0), 'LOF_169');
    }
    // HMW_007 Darth Vader, Might of the Empire — FRONT: "Friendly units that cost 3 or more gain
    // Raid 1." DEPLOYED: "OTHER friendly units that cost 3 or more gain Raid 1."
    // ONE check serves both sides: the leader-zone entry is present whether or not he is deployed, and
    // excluding his own CardID IS the deployed side's "Other" — the deployed side already has Raid 1
    // printed (generated $Raid_Cards['HMW_007']), so granting the aura to himself would stack him to
    // Raid 2. Undeployed he is not an arena unit, so the exclusion is a harmless no-op there.
    // "Cost 3 or more" is the PRINTED cost (COST is always printed), so a discount never moves a unit
    // across the line. "Friendly" is CONTROLLER-scoped, so a stolen unit is buffed by its new
    // controller's Vader and loses the buff when it changes hands.
    // Placed ABOVE the LOF_186 doubler so a doubled Raid includes this grant.
    if (($obj->CardID ?? '') !== 'HMW_007' && intval(CardCost($obj->CardID ?? '')) >= 3) {
        $vaderCtrl = intval($obj->Controller ?? 0);
        if ($vaderCtrl > 0) {
            foreach (GetLeader($vaderCtrl) as $vaderLeader) {
                if (empty($vaderLeader->removed) && ($vaderLeader->CardID ?? '') === 'HMW_007') { $amount += 1; break; }
            }
        }
    }
    // LOF_186 Marchion Ro — "Each friendly unit's Raid is doubled." Doubles the GRAND total. The generated
    // GetKeyword_Raid_Value computes base (printed + every TE grant + granted) then adds this conditional
    // amount, so to make the final value 2×(base + amount) the conditional must contribute (base + amount)
    // extra. ⚠ This MUST mirror the generated base exactly — it is ADDITIVE since the 2026-09-10 Raid
    // stacking ruling (it was max() before), and a stale max() here would under-double every stacked unit.
    if (_SWUCountUnitsWithCardID(intval($obj->Controller ?? 0), 'LOF_186') > 0) {
        global $Raid_Cards;
        $base = intval($Raid_Cards[$obj->CardID] ?? 0);
        $base += SWUTurnEffectKeywordValueSum($obj, 'RAID');
        if (HasGrantedKeyword($obj, 'RAID')) $base += 1;
        if ($base + $amount > 0) $amount += $base + $amount;
    }
    return $amount;
}

// ═════════════════════════════════════════════════════════════════════════════
// BOLSTER  (value keyword — SKY). No conditional grants yet; the generated GetKeyword_Bolster_Value adds this to the printed
// value + TurnEffect grants, so a future "gains Bolster N" card plugs in here or as a TurnEffect.
// ═════════════════════════════════════════════════════════════════════════════

function GetConditionalKeyword_Bolster_Value($obj) {
    return 0;
}

// ═════════════════════════════════════════════════════════════════════════════
// RESTORE  (value keyword)
// ═════════════════════════════════════════════════════════════════════════════

function GetConditionalKeyword_Restore_Value($obj) {
    $amount = 0;
    // HMW_001 Asajj Ventress — "for this attack replace any Raid it has or gains with Restore, or
    // vice versa". The PLAYER CHOOSES the direction (user ruling 2026-09-08); the delta subtracts the
    // replaced keyword and adds that much of the other. See the card file for the re-entrancy note.
    if (function_exists('_SWUHmw001SwapDelta')) $amount += _SWUHmw001SwapDelta($obj, 'RESTORE');
    $amount += _SWUGhostSharesKeywordValue($obj, 'RESTORE');   // JTL_053 The Ghost keyword share (additive)
    // ASH_114 Sabine's Lightsaber (upgrade) — "If attached unit is Sabine Wren or a Force unit, it gains Restore 2."
    if (_SWUUnitHasActiveUpgrade($obj, 'ASH_114')
        && (SWUObjectTitle($obj) === 'Sabine Wren' || TraitContains($obj, 'Force'))) $amount += 2;
    // ASH_122 Consortium StarViper — "While you have the initiative, this unit gains Restore 2."
    if (($obj->CardID ?? '') === 'ASH_122' && HasInitiative(intval($obj->Controller ?? 0))) $amount += 2;
    // ASH_057 Lothal E-Wing — "While an enemy unit is upgraded, this unit gains Restore 2."
    if (($obj->CardID ?? '') === 'ASH_057') {
        foreach (_SWUAllEnemyUnits(intval($obj->Controller ?? 0)) as $eu) {
            if (_SWUIsUpgraded($eu)) { $amount += 2; break; }
        }
    }
    // TWI_051 For The Republic — "Attached unit gains: 'Coordinate - Restore 2.'"
    if (_SWUUnitHasActiveUpgrade($obj, 'TWI_051') && IsCoordinateActive(intval($obj->Controller ?? 0))) $amount += 2;
    // TWI_062 Daughter of Dathomir — "While this unit is undamaged, it gains Restore 2."
    if (($obj->CardID ?? '') === 'TWI_062' && intval($obj->Damage ?? 0) === 0) $amount += 2;
    // IC27_037 Finn — "While this unit is upgraded, he gains Restore 2." Any non-captive upgrade, tokens included.
    if (($obj->CardID ?? '') === 'IC27_037' && _SWUIsUpgraded($obj)) $amount += 2;
    if (_SWUUnitHasActiveUpgrade($obj, 'TS26_37')) $amount += 1;  // TS26_37 Abandoned the Order — attached unit gains Restore 1
    // HMW_066 Carrion Spike — "For each upgrade on your base, this unit gets +1/+0 and GAINS RESTORE 1."
    // Restore N, not a flat Restore 1: the leading "For each" scopes both halves of the sentence (the
    // flat reading would be worded "gets +1/+0 for each upgrade on your base and gains Restore 1").
    // Same count and same controller-scoping as the +1/+0 half in ObjectCurrentPower — one helper feeds
    // both, so the stat and the keyword can never disagree about how many upgrades are on the base.
    if (($obj->CardID ?? '') === 'HMW_066') {
        $ctrl066 = intval($obj->Controller ?? 0);
        if ($ctrl066 > 0) $amount += SWUBaseUpgradeCount($ctrl066);
    }
    if (_SWUYularenGrants($obj, 'RESTORE')) $amount += 1;   // JTL_047 Yularen (Restore 1 to Vehicles)
    if (_SWUSEC104AuraActive($obj)) $amount += 1;           // SEC_104 aura — Restore 1
    // HMW_039 Mother Talzin — "Each other friendly unit gains Restore 1." Checked here rather than
    // as a case in the friendly-unit loop below because that loop is SELF-ONLY
    // (GetUnitsInPlay($obj->Controller)) and "friendly" spans the TEAM. See the card file's family
    // note: the textually identical SEC_047 / SOR_102 / TS26_40 are still self-only.
    if (function_exists('_SWUHmw039RestoreGrants')) $amount += _SWUHmw039RestoreGrants($obj);
    // IC27_013 Nute Gunray — "Each other friendly Separatist unit gains Restore 1." Same team-wide shape as
    // HMW_039, but a COUNT: each friendly Nute is a separate source, and Restore stacks (CR 7.9.b).
    if (function_exists('_SWUIc27013RestoreGrants')) $amount += _SWUIc27013RestoreGrants($obj);
    // LOF_105 Oppo Rancisis — "gains Restore 2 while another friendly unit has Restore."
    if (($obj->CardID ?? '') === 'LOF_105' && _SWUMirrorAnotherFriendlyHasKeyword($obj, 'RESTORE')) $amount += 2;
    switch ($obj->CardID) {
        case 'SOR_112': // Consortium Starviper — Restore 2 while you have initiative
            if (HasInitiative($obj->Controller)) $amount += 2;
            break;
        case 'SEC_116': // Nubian Star Skiff — Restore 2 while you control an Official unit
            foreach (GetUnitsInPlay(intval($obj->Controller ?? 0)) as $u) {
                if (empty($u->removed) && HasTrait($u->CardID ?? '', 'Official')) { $amount += 2; break; }
            }
            break;
    }
    foreach (GetUnitsInPlay($obj->Controller) as $u) {
        if ($u->UniqueID === $obj->UniqueID) continue;
        if (LostAbilities($u)) continue; // a blanked source (LOF_202 Mind Trick) can't grant keywords to allies
        switch ($u->CardID) {
            case 'SOR_102': // Home One — other friendly units get +1 Restore
                $amount += 1;
                break;
            case 'SEC_047': // Defiant — each other friendly unit gains Restore 1
                $amount += 1;
                break;
            case 'TS26_40': // Obi-Wan Kenobi — other friendly Republic units gain Restore 1
                if (TraitContains($obj, 'Republic')) $amount += 1;
                break;
        }
    }
    foreach (GetUpgradesOnUnit($obj) as $u) {
        // A BLANKED upgrade grants nothing (SEC_046 Galen Erso naming it, LOF_202 Mind Trick, …) —
        // same rule the friendly-unit grant loop already applies to a blanked granting UNIT.
        if (LostAbilities($u)) continue;
        switch ($u->CardID) {
            case 'LOF_053': // Heirloom Lightsaber — "If attached unit is a Force unit, it gains Restore 1."
                if (TraitContains($obj, 'Force')) $amount += 1;
                break;
            case 'SOR_070': // Devotion — +2 Restore
                $amount += 2;
                break;
            case 'JTL_045': // Hera Syndulla (pilot) — "Attached unit gains Restore 1."
                $amount += 1;
                break;
            case 'LOF_261': // Constructed Lightsaber — "If attached unit is a Heroism unit, it gains Restore 2."
                if (strpos(CardAspect($obj->CardID) ?? '', 'Heroism') !== false) $amount += 2;
                break;
        }
    }
    return $amount;
}

// ═════════════════════════════════════════════════════════════════════════════
// EXPLOIT  (value keyword)
// ═════════════════════════════════════════════════════════════════════════════

function GetConditionalKeyword_Exploit_Value($obj) {
    return 0;
}
