<?php
// SKY_206
// Cost 2 - Aayla Secura - Let It Guide You - [Cunning,Heroism] - Power 3 - HP 3
// Text: On Attack: The next Jedi unit you play this phase enters play ready.

// SKY_206 Aayla Secura (PREVIEW) — On Attack: the next Jedi unit you play this phase enters play ready.
// Arms the SWU_SKY206_READY flag for the CONTROLLER ("you play" — a stolen Aayla arms the thief's seat). It is
// SPENT by the next Jedi UNIT the controller plays, on ANY play route (hand, own-discard replay, Smuggle), in
// _SWUPlayedUnitEntry — the one entry-bookkeeping function every played unit passes through — and cleared at the
// regroup ("this phase"). A non-Jedi play leaves it armed; deploys, token creation and rescues are not plays and
// never reach it. A flag, not a count: arming twice before a Jedi is played still readies exactly one unit.
$onAttackAbilities["SKY_206:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);
    if (GlobalEffectCount(intval($player), 'SWU_SKY206_READY') <= 0) AddGlobalEffects(intval($player), 'SWU_SKY206_READY');
};
