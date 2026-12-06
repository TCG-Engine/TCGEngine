<?php
// SKY_014
// Cost 7 - Rey - All The Jedi - [Aggression,Heroism] - Leader 5/8 - Force, Jedi, Resistance
// Text: Action [Exhaust]: Play a unit (paying its cost). If you do, search the top 3 cards of your deck for a Jedi card and discard it. (Put the other cards on the bottom of your deck in a random order.)
// Epic Action: If you control 7 or more resources, deploy this leader.
// DeployText: When Deployed: You may inherit Jedi. This unit uses the "When Played" abilities of the inherited card as if she were just played.
//             On Attack: You may inherit Jedi. This unit uses the "On Attack" abilities of the inherited card.

// ── FRONT: Action [Exhaust]: play a unit from hand (paying its cost); if you do, search the top 3 for a Jedi card and discard it ──
// Lando (JTL_003)'s shape: the "play" is a may-choice over the affordable hand units (a soft pass still exhausts the leader), the rider is
// queued FIRST (block 1) so it runs once the unit is on the board, and "if you do" = the play happened (a declined/impossible play searches
// nothing). The search is the shared top-N search with a DISCARD finalizer (ASH_230's shape): "a Jedi CARD" — any type; it may find none;
// the other cards go to the bottom in random order. "Play a unit" is a play from your hand (no other source is named).
$leaderAbilities["SKY_014"] = function(int $player): void {
    global $playerID; $playerID = $player;
    $targets = [];
    foreach (SWUHandPlayablesAtDiscount($player, ['Unit'], 0) as $mz) {
        $o = GetZoneObject($mz);
        if ($o !== null && empty($o->removed)) $targets[] = $mz;
    }
    if (empty($targets)) { SWUAfterAction($player); return; }          // no affordable unit → the action is spent, nothing to search for
    SWUQueueMayChooseTarget($player, $targets, "Play_a_unit_from_your_hand?", "Play_a_unit_from_your_hand", "SKY_014#0");
};

$customDQHandlers["SKY_014#0"] = function($player, $parts, $lastDecision) {
    if (SWUDecisionDeclined($lastDecision)) { SWUAfterAction(intval($player)); return; }
    global $playerID; $playerID = intval($player);
    DecisionQueueController::AddDecision($player, 'CUSTOM', 'SKY_014#1', 1);   // the "if you do" rider, after the unit is on the board
    ActivateCard(intval($player), $lastDecision, false, 0);
};

$customDQHandlers["SKY_014#1"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    if (empty(GetDeck(intval($player)))) return;
    _topDeckSearchBegin(intval($player), 3, fn($c) => HasTrait($c, 'Jedi'), "count:1", "SKY_014#2", 'Jedi cards', 'Discard');
};

// Finalize: the picked Jedi card (if any) is DISCARDED (from the deck); the rest of the peeked cards go to the bottom in random order.
$customDQHandlers["SKY_014#2"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    $allIDs   = array_values(array_filter(explode(',', $parts[0] ?? '')));
    $resolved = _topDeckResolveFromIDs($allIDs, $lastDecision ?? '');
    foreach ($resolved['drawn'] as $cardID) SWUAddToDiscard(intval($player), $cardID, 'DECK');
    _topDeckPutRemainingToBottom(intval($player), $resolved['remaining']);
};

// ── DEPLOYED: When Deployed / On Attack — "You may inherit Jedi. This unit uses the [When Played / On Attack] abilities of the inherited card" ──
// Inherit = SWUQueueInherit (purge a Jedi card from YOUR discard pile; the payoff runs only after a card was purged, with the purged card's
// ID in $GLOBALS['gInheritedCardID']). Rey then USES the inherited card's abilities WITH HERSELF AS THE UNIT ("this unit" = Rey):
//   · When Deployed → the card's "When Played" abilities "as if she were just played": OnWhenPlayed($player, $cardID, <Rey's mz>), every window
//     in order — only for a card that really HAS a printed "When Played" ability (a unit or upgrade; an EVENT has none — its text is just the
//     effect, the registry entry is an engine detail);
//   · On Attack → the card's "On Attack" ability, through the shared use-that-ability seam (SWUUseOnAttackAbility, as Enfys/Thrawn reuse) —
//     only a UNIT's own On Attack (an upgrade's quoted "On Attack" is text it GRANTS to a host, not an ability of the card).
// Rey's own When Deployed window is the leader's `$whenPlayedAbilities` entry (the engine's deploy window, as IC27_004 Mace Windu).
$whenPlayedAbilities["SKY_014:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);
    SWUQueueInherit(intval($player), 'Jedi', 'SKY_014#WD|' . SWUObjUID(GetZoneObject($mzID), 0));
};
$onAttackAbilities["SKY_014:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);
    SWUQueueInherit(intval($player), 'Jedi', 'SKY_014#OA|' . SWUObjUID(GetZoneObject($mzID), 0));
};

$customDQHandlers["SKY_014#WD"] = function($player, $parts, $lastDecision) {
    global $playerID, $whenPlayedAbilities; $playerID = intval($player);
    $cid = (string)($GLOBALS['gInheritedCardID'] ?? '');
    $mz  = SWUFindMzByUID(intval($parts[0] ?? 0));
    if ($cid === '' || $mz === null || SWUObjGone(GetZoneObject($mz))) return;
    if (strpos(CardType($cid) ?? '', 'Event') !== false) return;     // an event has no "When Played" ability
    if (!isset($whenPlayedAbilities["{$cid}:0"])) return;
    OnWhenPlayed(intval($player), $cid, $mz);
};
$customDQHandlers["SKY_014#OA"] = function($player, $parts, $lastDecision) {
    global $playerID, $onAttackAbilities; $playerID = intval($player);
    $cid = (string)($GLOBALS['gInheritedCardID'] ?? '');
    $mz  = SWUFindMzByUID(intval($parts[0] ?? 0));
    if ($cid === '' || $mz === null || SWUObjGone(GetZoneObject($mz))) return;
    if (strpos(CardType($cid) ?? '', 'Unit') === false || !isset($onAttackAbilities["{$cid}:0"])) return;
    SWUUseOnAttackAbility(intval($player), $cid, $mz, true);
};
