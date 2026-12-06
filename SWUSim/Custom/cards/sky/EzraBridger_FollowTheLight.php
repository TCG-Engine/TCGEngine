<?php
// SKY_210
// Cost 3 - Ezra Bridger - Follow the Light - [Cunning,Heroism] - Power 3 - HP 4
// Text: When Played: You may discard a card from your hand. If you do, return a non-leader unit that costs the same as the discarded card to its owner's hand.

// SKY_210 Ezra Bridger (PREVIEW) — When Played: you MAY discard a card from your hand; IF YOU DO, return a non-leader
// unit that costs the same as the discarded card to its owner's hand.
//   · the "you may" is the DISCARD (SWUQueueMayChooseTarget over the whole hand — no pre-filter by whether a matching
//     unit exists: you may discard even when nothing can come back; "if you do" gates the RETURN on the discard);
//   · "costs the same" = PRINTED cost (CardCost), read from the discarded card BEFORE it leaves the hand, compared with
//     each unit's printed cost — the discarded card's type (unit/event/upgrade) is irrelevant;
//   · the return is MANDATORY once discarded: any NON-LEADER unit (friendly, enemy, teammate, either arena — and Ezra
//     himself, who is already in play) with that cost, via the shared BOUNCE_UNIT funnel, so it goes to the unit's
//     OWNER's hand (a stolen unit returns to its owner) and the "can't be returned to hand by enemy card abilities"
//     protections (SEC_061, JTL_103, LOF_073) apply. No match → nothing returns; the discard still happened.
$whenPlayedAbilities["SKY_210:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);
    $hand = [];
    foreach (ZoneSearch("myHand", null) as $mz) {
        $o = GetZoneObject($mz);
        if ($o !== null && empty($o->removed)) $hand[] = $mz;
    }
    if (empty($hand)) return;
    SWUQueueMayChooseTarget(intval($player), $hand, "Discard_a_card_to_return_a_unit_of_the_same_cost?", "Choose_a_card_to_discard", "SKY_210#0");
};

$customDQHandlers["SKY_210#0"] = function($player, $parts, $lastDecision) {
    global $playerID; $playerID = intval($player);
    if (SWUDecisionDeclined($lastDecision) || !str_contains((string)$lastDecision, '-')) return;   // declined: no discard, no return
    $card = GetZoneObject((string)$lastDecision);
    if (SWUObjGone($card)) return;
    $cost = intval(CardCost($card->CardID ?? ''));    // printed cost, read before the card leaves the hand
    DoDiscardCard(intval($player), (string)$lastDecision);
    SWUOfferUnitTarget(intval($player), '', [
        'continuation' => 'BOUNCE_UNIT', 'nonLeader' => true,
        'extraFilter'  => fn($o) => intval(CardCost($o->CardID ?? '')) === $cost,
        'prompt'       => "Return_a_non-leader_unit_that_costs_{$cost}_to_its_owner's_hand",
    ]);
};
