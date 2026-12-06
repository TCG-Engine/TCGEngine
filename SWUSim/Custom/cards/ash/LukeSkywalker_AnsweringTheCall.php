<?php
// ASH_112
// Cost 6 - Luke Skywalker - Answering the Call - [Command,Heroism] - Power 5 - HP 5
// Text: Restore 1 / When Played: If you control at least 4 units, deal 3 damage to each enemy unit.

// ASH_112 Luke Skywalker — Restore 1 (keyword) + When Played: if you control at least 4 units, deal 3
// damage to each enemy unit.
$whenPlayedAbilities["ASH_112:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);
    $friendly = 0;
    foreach (GetUnitsInPlay(intval($player)) as $u) { if (empty($u->removed)) $friendly++; }
    if ($friendly < 4) return;
    // "Deal 3 damage to EACH enemy unit" is ONE simultaneous damage event, so it goes through
    // SWUDealSplitDamage — the shared simultaneous funnel — not a per-unit SWUDealDamageToUnit loop.
    //
    // ⚠ The loop this replaces defeated units INLINE as it walked the arena, which made the effect
    // order-dependent and froze game 1157594. P1 held SEC_101 Queen Amidala (Naboo, Official) behind two
    // SEC_T01 Spy tokens (Official) — the only units sharing a trait with her, and so the only legal cost
    // for her "you may defeat another friendly unit that shares a trait with this unit; if you do, prevent
    // that damage" replacement. The Spies sat EARLIER in the arena, so they were dealt 3 and defeated
    // before Amidala's own damage was processed; her replacement then had nothing to spend and the
    // resulting prompt was left unanswerable. With Amidala FIRST in the arena the very same board worked,
    // which is what made this look intermittent.
    //
    // Owner ruling (2026-09-23): all of this damage is dealt simultaneously, and defeats are not resolved
    // until after the "when this unit is damaged" reactions — so a Spy that has itself taken 3 is still on
    // the board and still a legal cost. SWUDealSplitDamage implements exactly that: it offers each
    // interactive replacement FIRST, then applies every surviving share together, then sweeps defeats in
    // one pass, then fires the damaged-observers. Targets are snapshotted by UniqueID inside it, so no
    // mzID can go stale as the board shifts.
    //
    // (An earlier version left the damage SOURCE empty — "threading it belongs with the sweep of the other 'damage to each' cards".
    // That sweep reached this card on 2026-12-06: the source is now Luke himself, below.)
    // HMW_185 Ty Yorrick — "If a friendly ability would deal damage, you may have that ability deal that much damage plus 1 instead." This
    // is a friendly ability's damage, but the simultaneous funnel never offers Ty, so ask him ONCE here (owner ruling 2026-10-07 for "to
    // each" abilities: one question, accepted → EACH enemy unit takes +1 — as JTL_131 Turbolaser Salvo / SKY_154 Anakin). The damage's
    // SOURCE is Luke himself (CR 18.2b — the card whose ability deals it; no unit is named as the dealer). Nothing reads that for him
    // today (not Underworld / Creature), so it is threaded for correctness, not observable in a test.
    $srcTok = _SWUEncodeDamageSource((string)$mzID);
    $ty = _SWUHmw185Decider(intval($player));
    if ($ty > 0 && !empty(SWUAllUnits('their'))) { _SWUHmw185Defer($ty, 'ASH_112#1|' . intval($player) . '|' . $srcTok); return; }
    _SWUAsh112Each(intval($player), 3, $srcTok);
};

// Resume after Ty's question. parts: dealer seat | source token.
$customDQHandlers["ASH_112#1"] = function($player, $parts, $lastDecision) {
    _SWUAsh112Each(intval($parts[0] ?? 0), 3 + (_SWUHmw185Accepted($lastDecision) ? 1 : 0), (string)($parts[1] ?? ''));
};

// Deal $amt to EACH enemy unit as ONE simultaneous event: `their*` is the opponent fan-out (every other seat, minus a Team Suns teammate).
if (!function_exists('_SWUAsh112Each')) {
    function _SWUAsh112Each(int $player, int $amt, string $srcTok): void {
        global $playerID;
        if ($player <= 0 || $amt <= 0) return;
        $playerID = $player;
        $assign = [];
        foreach (["theirGroundArena", "theirSpaceArena"] as $z) {
            foreach (ZoneSearch($z, AnyUnitFilter) as $mz) {
                $o = GetZoneObject($mz);
                if ($o !== null && empty($o->removed)) $assign[] = $mz . ':' . $amt;
            }
        }
        if (!empty($assign)) SWUDealSplitDamage($player, implode(',', $assign), $srcTok);
    }
}
