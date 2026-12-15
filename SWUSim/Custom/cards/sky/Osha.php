<?php
// SKY_257
// Cost 4 - Osha - [Heroism] - Power 4 - HP 3 - Force
// Text: Ambush / When Attack or Defense Ends: You may purge a card from a discard pile. If you do, give an Experience token to this unit. (A purged card is removed from the game.)

// SKY_257 Osha (PREVIEW) — Ambush is the printed keyword (generated). ONE ability on two windows, registered once for each:
//   "When Attack Ends"  → $onAttackEndAbilities  (the generator maps "When Attack or Defense Ends:" to the attack-end stub)
//   "When Defense Ends" → $onDefenseEndAbilities (CombatLogic.php _SWUCollectDefenseEndTriggers — the defender's twin of Attack Ends).
// Timing for BOTH is the official Advantage ruling (07/21/2026): they trigger at the same time as combat damage, so a dead
// Osha (attacker, CR 16.c, or defender) still triggers; she then has no mzID ('').
// "A discard pile" = ANY pile — every live seat's (own, teammate's and opponents'). A purged card goes to its OWNER's Purged
// zone (SWUPurgeFromDiscard takes the owner seat). The purge is offered even when Osha is gone (it still denies a pile card);
// the "If you do" Experience only lands if she is still in play — it rides her UniqueID across the pick.
$oshaEnds = function($player, $mzID) { _SWUOshaOffer(intval($player), (string)$mzID); };
$onAttackEndAbilities["SKY_257:0"]  = $oshaEnds;
$onDefenseEndAbilities["SKY_257:0"] = $oshaEnds;

function _SWUOshaPool(int $viewer): array {
    $out = [];
    foreach (GetLiveSeatsArray() as $seat) {
        $seat = intval($seat);
        $d = GetDiscard($seat);
        for ($i = 0; $i < count($d); $i++) {
            if ($d[$i] === null || SWUObjGone($d[$i])) continue;
            $out[] = SWUSeatZone($viewer, $seat, 'Discard') . '-' . $i;
        }
    }
    return $out;
}

function _SWUOshaOffer(int $player, string $mzID): void {
    global $playerID; $playerID = $player;
    $pool = _SWUOshaPool($player);
    if (empty($pool)) return;                                   // nothing to purge anywhere → no prompt
    $self = ($mzID !== '') ? GetZoneObject($mzID) : null;
    $uid  = (!SWUObjGone($self)) ? intval($self->UniqueID ?? 0) : 0;
    $tip  = 'Purge_a_card_from_a_discard_pile?';
    SWUQueueMayChooseTarget($player, $pool, $tip, $tip, 'SKY_257#0|' . $uid);
}

// A card picked (or declined). parts[0] = Osha's UniqueID at the trigger (0 = she was already gone).
$customDQHandlers["SKY_257#0"] = function($player, $parts, $lastDecision) {
    if (SWUDecisionDeclined($lastDecision)) return;
    global $playerID; $playerID = intval($player);
    // Re-validate against the pool NOW (the answer is client input) and resolve the owner seat + raw index from the mzID.
    if (!in_array($lastDecision, _SWUOshaPool(intval($player)), true)) return;
    if (!preg_match('/-(\d+)$/', (string)$lastDecision, $m)) return;
    $owner = SWUMzOwner((string)$lastDecision, intval($player));
    if (SWUPurgeFromDiscard(intval($owner), intval($m[1]), 'Osha') === null) return;
    $uid = intval($parts[0] ?? 0);
    if ($uid <= 0) return;
    $mz = SWUFindMzByUID($uid);
    if ($mz !== null) DoGiveExperienceToken(intval($player), $mz);   // "If you do" — only if she is still in play
};
