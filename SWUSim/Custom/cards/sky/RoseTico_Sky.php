<?php
// SKY_115
// Cost 5 - Rose Tico - [Command, Heroism] - Power 4 - HP 6 - Resistance
// Text: Bolster 2 / When Played/When Defeated: The next event played by each opponent this round loses all abilities.

// SKY_115 Rose Tico (PREVIEW) — Bolster 2 is the generated keyword. When Played AND When Defeated each ARM every opponent:
// that opponent's NEXT event played this round loses all abilities (the SOR_089 Relentless blanking: the event is still
// played, paid for and discarded; only its own effect is lost — see the $eventBlanked path in ActivateCard).
// Judgement calls (preview card, no official ruling):
//  * "each opponent" = OpponentsOf() — team-aware (a Team Suns teammate is NOT an opponent), every other seat in Twin Suns.
//  * The effect is stamped on the OPPONENT (a player-level flag tagged with the round number), not on Rose: it outlives her.
//  * "The NEXT event" = the next one played AFTER the effect exists, so Rose's own When Defeated, resolving inside an
//    event that killed her, does not blank that event. Several pending arms (When Played then When Defeated before any event)
//    all apply to the SAME next event — they are consumed together by it (each says "the next event", and that is one event).
//  * "This round": the flag carries the round number; an unused flag never matches a later round (and is swept at regroup).
//    Two independent expiry layers on purpose (mutation-checked: removing EITHER alone is green, removing BOTH reds
//    RoundExpiry_UnusedEffectLapsesAtRoundEnd): the round tag, and the RegroupPhaseStart prefix sweep in GameLogic.php. The tag
//    covers a flag armed AFTER that sweep ran (a When Defeated resolving later in the regroup).
$whenPlayedAbilities["SKY_115:0"]    = function($player, $mzID) { _SWUSky115Arm(intval($player)); };
$whenDefeatedAbilities["SKY_115:0"]  = function($player, $mzID) { _SWUSky115Arm(intval($player)); };

function _SWUSky115Flag(): string {
    global $gTurnNumber;
    return 'SWU_SKY115_BLANK_' . intval($gTurnNumber);
}

function _SWUSky115Arm(int $player): void {
    foreach (OpponentsOf($player) as $opp) {
        AddGlobalEffects(intval($opp), _SWUSky115Flag());
    }
}

// Called when $player plays an event: true when an armed flag for THIS round exists (all of them are consumed).
function _SWUSky115ConsumeForEvent(int $player): bool {
    $flag = _SWUSky115Flag();
    $zone = &GetGlobalEffects($player);
    $hit = false;
    for ($i = count($zone) - 1; $i >= 0; $i--) {
        if (($zone[$i]->CardID ?? '') === $flag) { $hit = true; array_splice($zone, $i, 1); }
    }
    return $hit;
}
