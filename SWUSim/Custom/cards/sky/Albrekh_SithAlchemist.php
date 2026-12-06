<?php
// SKY_046
// Cost 4 - Albrekh - Sith Alchemist - [Vigilance,Villainy] - Power 3 - HP 5
// Text: When Played: Search the top 8 cards of your deck for an upgrade, reveal it, and draw it. The next copy of that card you play this phase costs [2 resources] less.

// SKY_046 Albrekh (PREVIEW) — When Played: the standard top-8 "search for an upgrade, reveal it, and draw it" (peek 8,
// one upgrade at most, may find none, the rest to the bottom in random order), THEN, for the card actually drawn:
// "the next COPY of that card you play this phase costs 2 less."
//   · "copy" = the same card by name (title + subtitle), so another printing of it counts and a different card does not;
//   · armed only for a card that was DRAWN — nothing found / nothing chosen arms nothing;
//   · a one-shot per-card charge: a $oneShotPlayCharges row (GameLogic) keyed by _SWUSky046Flag($card), so the cost peek and
//     the spend share one table across every play route; the discount floors at 0; the charge is spent by the first copy
//     played and cleared at the regroup ("this phase"). It also reaches the copy ALREADY in hand when Albrekh resolves.
$whenPlayedAbilities["SKY_046:0"] = function($player, $mzID = '') {
    global $playerID; $playerID = intval($player);
    if (empty(GetDeck(intval($player)))) return;
    _topDeckSearchBegin(intval($player), 8, fn($c) => strpos(CardType($c) ?? '', 'Upgrade') !== false,
        "count:1", "SKY_046#0", 'upgrades', 'Take');
};

// Finalize: draw (and reveal) the pick through the shared funnel, then arm the per-card charge for what was drawn.
$customDQHandlers["SKY_046#0"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    $allIDs = array_values(array_filter(explode(',', $parts[0] ?? '')));
    $drawn  = SWUFinishTopDeckSearch(intval($player), $allIDs, $lastDecision, 'bottom', true);
    foreach ($drawn as [$cardID, $handMz]) {
        $flag = _SWUSky046Flag($cardID);
        if ($flag !== '') AddGlobalEffects(intval($player), $flag);
    }
};
