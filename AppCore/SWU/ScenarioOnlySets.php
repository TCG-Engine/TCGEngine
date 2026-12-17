<?php
// Sets whose cards exist ONLY for Scenarios (SWUSim/Scenarios): Mobyus1's custom cards, "MOB1". They never release, so they are NOT in
// PreviewSets.php, never in AllSets.php, never in a format's legalSets, and invisible to SWUDeck. Spec:
// docs/superpowers/specs/2026-12-17-swusim-mock-builder-image-reader-design.md.
//
// ⚠ Pure data + tiny helpers: loaded by validation, the card-merge and the tools. NO include of the card dictionary or DeckImport here.

function SWUScenarioOnlySets(): array {
    return ['MOB1'];
}

// "MOB1_001" → true. Matches the set code EXACTLY (before the first underscore), so MOB10_001 / XMOB1_001 are not scenario-only.
function SWUIsScenarioOnlyCard(string $cardID): bool {
    $p = strpos($cardID, '_');
    if ($p === false) return false;
    return in_array(substr($cardID, 0, $p), SWUScenarioOnlySets(), true);
}

// The scenario-only ids in $cardIDs, in order (duplicates kept as given).
function SWUScenarioOnlyCards(array $cardIDs): array {
    return array_values(array_filter(array_map('strval', $cardIDs), 'SWUIsScenarioOnlyCard'));
}

// Per-request switch: a SCENARIO game's decks are injected by the server from a validated scenario file, so they may hold scenario-only
// cards. Everything else (any user-supplied deck) leaves it off. JoinQueue turns it on only inside its scenario branch.
function SWUScenarioOnlyTrust(?bool $set = null): bool {
    static $trusted = false;
    if ($set !== null) $trusted = $set;
    return $trusted;
}
