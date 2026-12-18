<?php
// SKY_107
// Cost 1 - Shmi Skywalker - Don't Look Back - [Command,Heroism] - Power 2 - HP 2 - Fringe
// Text: When Played: You may inherit Force. If you do, search the top 5 cards of your deck for a Force unit, reveal it, and draw it.
//       (Put the other cards on the bottom of your deck in a random order.)

// "You may inherit Force" = SWUQueueInherit (optional pick of a Force card from your OWN discard pile; no prompt at all when the
// pile holds none). The search is the "If you do" half and runs only after a card was actually purged. The search is the standard
// top-deck search: a Force UNIT (trait Force AND card type Unit — a Force event / upgrade is not a legal pick), up to one, revealed.
// A search that finds nothing still puts all five on the bottom (a search may come up empty); an empty deck needs no guard (DoTopDeckSearch no-ops — mutation-proved).
$whenPlayedAbilities["SKY_107:0"] = function($player, $mzID) {
    SWUQueueInherit(intval($player), 'Force', 'SKY_107#SEARCH');
};
$customDQHandlers["SKY_107#SEARCH"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    DoTopDeckSearch(intval($player), 5,
        fn($c) => strpos(CardType($c) ?? '', 'Unit') !== false && HasTrait($c, 'Force'), 1, 'Force units');
};
