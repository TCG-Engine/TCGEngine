<?php
// SKY_154
// Cost 6 - Anakin Skywalker - I'm Taking Him Now! - [Aggression,Aggression,Heroism] - Power 7 - HP 5
// Text: Overwhelm / When Played: Choose one: Either deal 5 damage to an enemy unit or deal 2 damage to each enemy unit.

// SKY_154 Anakin Skywalker (PREVIEW) — Overwhelm (printed keyword, generated) + When Played, a MANDATORY "Choose one":
//   Deal5ToOne  — deal 5 damage to an enemy unit (one pick);
//   Deal2ToEach — deal 2 damage to each enemy unit (ONE simultaneous event).
// "Enemy" = a unit another team's seat CONTROLS (the controller, not the owner; teammates excluded in Team Suns),
// in either arena. Both modes need at least one enemy unit, so with none there is nothing to choose and no menu is
// raised (the house rule: a mode that can do nothing is not offered). With ≥1 enemy BOTH modes always do something,
// so the menu is always two options.
// The damage's source is Anakin himself (CR 18.2b — the card whose ability deals it; no unit is named as the dealer).
// Nothing currently reads that for Anakin (not Underworld/Creature), so it is threaded for correctness and is not
// observable in a test. His UniqueID token rides the continuation across the request boundary.
$whenPlayedAbilities["SKY_154:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);
    if (empty(SWUAllUnits('their'))) return;                  // no enemy unit → neither mode can do anything
    DecisionQueueController::AddDecision(intval($player), 'OPTIONCHOOSE', 'Deal5ToOne&Deal2ToEach', 1,
        tooltip: 'Choose_one__5_damage_to_an_enemy_unit_or_2_damage_to_each_enemy_unit');
    DecisionQueueController::AddDecision(intval($player), 'CUSTOM', 'SKY_154#0|' . _SWUEncodeDamageSource((string)$mzID), 1);
};

// Mode chosen. parts[0] = Anakin's source token.
$customDQHandlers["SKY_154#0"] = function($player, $parts, $lastDecision) {
    if (SWUDecisionDeclined($lastDecision)) return;
    global $playerID; $playerID = intval($player);
    $srcTok = (string)($parts[0] ?? '');
    if ($lastDecision === 'Deal5ToOne') {
        SWUOfferUnitTarget(intval($player), '', [
            'continuation' => 'DEAL_UNIT_DAMAGE', 'amount' => 5, 'side' => 'their',
            'source' => _SWUDecodeDamageSource($srcTok) ?? '',
            'prompt' => 'Deal_5_damage_to_an_enemy_unit',
        ]);
        return;
    }
    // Deal2ToEach. HMW_185 Ty Yorrick is a SOURCE-side replacement on a friendly ability's damage; the simultaneous
    // funnel never offers him, so ask ONCE here (owner ruling 2026-10-07: one question, +1 to EACH enemy unit).
    $ty = _SWUHmw185Decider(intval($player));
    if ($ty > 0 && !empty(SWUAllUnits('their'))) { _SWUHmw185Defer($ty, 'SKY_154#1|' . intval($player) . '|' . $srcTok); return; }
    _SWUSky154Each(intval($player), 2, $srcTok);
};

// Resume after Ty's question. parts: dealer seat | source token.
$customDQHandlers["SKY_154#1"] = function($player, $parts, $lastDecision) {
    _SWUSky154Each(intval($parts[0] ?? 0), 2 + (_SWUHmw185Accepted($lastDecision) ? 1 : 0), (string)($parts[1] ?? ''));
};

// Deal $amt to EACH enemy unit as ONE simultaneous event (SWUDealSplitDamage: replacements first, then every share,
// then one defeat sweep). The pool is read NOW: `their*` is the opponent fan-out (every other seat, minus a teammate).
if (!function_exists('_SWUSky154Each')) {
    function _SWUSky154Each(int $player, int $amt, string $srcTok): void {
        global $playerID;
        if ($player <= 0 || $amt <= 0) return;
        $playerID = $player;
        $assign = [];
        foreach (SWUAllUnits('their') as $mz) {
            $o = GetZoneObject($mz);
            if ($o !== null && empty($o->removed)) $assign[] = $mz . ':' . $amt;
        }
        if (!empty($assign)) SWUDealSplitDamage($player, implode(',', $assign), $srcTok);
    }
}
