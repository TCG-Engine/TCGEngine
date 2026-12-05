<?php
// SKY_044
// Cost 2 - Thrawn's Legionnaire - [Vigilance,Villainy] - Power 3 - HP 2 - Imperial, Night, Undead, Trooper
// Text: When Defeated: You may inherit Trooper (purge another Trooper card from your discard pile). If you do, return this unit from your discard pile to your hand.

// "ANOTHER Trooper": the Legionnaire is itself a Trooper and is ALREADY in the discard pile when this resolves, so its own entry is
// excluded from the pool. "This unit" = the LAST live SKY_044 entry of the controller's discard that is a DEFEAT of THIS turn
// (From=PLAY, Turn=now): SWUAddToDiscard appends, so it is the copy that just died, not an older one already sitting there. A stolen copy
// went to its OWNER's discard, so the controller's pile has no fresh entry — no offer.
// ⚠ Found AGAIN at pick time and at return time (`_SWUInheritSelf_SKY044`), never carried as an index: tombstoned entries are compacted at
// save (so a frozen index goes stale across the pick), and two Legionnaires defeated together would claim the same entry. Each chain is
// pick → purge → return, run to completion, so "the last remaining fresh copy" is always the one whose trigger is resolving.
// ⚠ NOT read off $mzID: it arrives in the ATTACKER's frame ("theirGroundArena-0" when the opponent's attack killed it), so
// GetZoneObject($mzID) is the wrong unit here (the frame trap ASH_195 Helgait's tests document).
function _SWUInheritSelf_SKY044(int $player): int {
    global $gTurnNumber;
    $discard = GetDiscard($player);
    $self = -1;
    for ($i = 0; $i < count($discard); $i++) {
        $e = $discard[$i];
        if (SWUObjGone($e) || ($e->CardID ?? '') !== 'SKY_044') continue;
        if (($e->From ?? '') === 'PLAY' && intval($e->Turn ?? -1) === intval($gTurnNumber)) $self = $i;
    }
    return $self;
}
$whenDefeatedAbilities["SKY_044:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);
    if (_SWUInheritSelf_SKY044(intval($player)) < 0) return;
    SWUQueueInherit(intval($player), 'Trooper', 'SKY_044#RETURN', '_SWUInheritSelf_SKY044');
};
$customDQHandlers["SKY_044#RETURN"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    $idx = _SWUInheritSelf_SKY044(intval($player));
    if ($idx < 0) return;
    SWUReturnFromDiscardToHand(intval($player), "myDiscard-{$idx}");
};
