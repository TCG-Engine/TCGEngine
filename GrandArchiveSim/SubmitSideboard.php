<?php
// Accept one seat's sideboarded deck (material / main / sideboard, as card-id arrays from the card-image
// editor) for a match's sideboard step; when both seats are in, spawn the next game (loser first).
// The player only REARRANGES their registered cards between zones — we enforce that the submitted pool
// matches their original deck's pool exactly, then run GA's structural legality check.
header('Content-Type: application/json');
include_once __DIR__ . '/../Core/NetworkingLibraries.php';
include_once __DIR__ . '/../Core/HTTPLibraries.php';
include_once __DIR__ . '/../Core/CoreZoneModifiers.php';
include_once __DIR__ . '/CreateGame.php';            // GASetupGame + card dictionaries (spawn runtime)
include_once __DIR__ . '/../Core/Match/MatchFlow.php'; // shared Match model + spawn
include_once __DIR__ . '/MatchHooks.php';            // registers GA hooks (+ DeckImport → GAValidateResolvedDeck)

$matchId = isset($_POST['matchId']) ? preg_replace('/[^A-Za-z0-9_]/', '', $_POST['matchId']) : '';
$seat    = intval($_POST['playerID'] ?? $_POST['seat'] ?? 0);
$authKey = strval($_POST['authKey'] ?? '');

$m = MatchRead('GrandArchiveSim', $matchId);
if (!is_array($m)) { echo json_encode(['success' => false, 'message' => 'Match not found.']); exit; }
if ($seat !== 1 && $seat !== 2) { echo json_encode(['success' => false, 'message' => 'Invalid seat.']); exit; }

// Auth: the match stores each seat's authKey.
$expected = strval($m['players'][strval($seat)]['authKey'] ?? '');
if ($expected === '' || !hash_equals($expected, $authKey)) { echo json_encode(['success' => false, 'message' => 'Auth failed.']); exit; }
if (($m['state'] ?? '') !== 'sideboarding') {
    // The other seat may have submitted and spawned the next game while this client was polling.
    if (($m['state'] ?? '') === 'in_progress' && !empty($m['games'])) {
        $latest = $m['games'][count($m['games']) - 1]['gameName'] ?? '';
        if ($latest !== '') {
            echo json_encode([
                'success'      => true,
                'message'      => '',
                'bothReady'    => true,
                'waiting'      => false,
                'nextGameName' => strval($latest),
            ]);
            exit;
        }
    }
    echo json_encode(['success' => false, 'message' => 'Not in sideboarding.']); exit;
}

// The card-image editor posts three JSON arrays of card ids.
$material  = json_decode($_POST['material']  ?? '[]', true);
$mainDeck  = json_decode($_POST['mainDeck']  ?? '[]', true);
$song = json_decode($_POST['song'] ?? '[]', true);
$sideboard = json_decode($_POST['sideboard'] ?? '[]', true);
if (!is_array($material) || !is_array($mainDeck) || !is_array($sideboard) || !is_array($song)) {
    echo json_encode(['success' => false, 'message' => 'Malformed deck submission.']); exit;
}
$material  = array_values(array_map('strval', $material));
$mainDeck  = array_values(array_map('strval', $mainDeck));
$song = array_values(array_map('strval', $song));
$sideboard = array_values(array_map('strval', $sideboard));

// Pool integrity: you may only REARRANGE your registered cards — the combined multiset must be unchanged.
$orig = $m['players'][strval($seat)]['originalDeck'] ?? [];
$origPool = array_merge($orig['material'] ?? [], $orig['mainDeck'] ?? [], $orig['sideboard'] ?? [], $orig['song'] ?? []);
$subPool  = array_merge($material, $mainDeck, $sideboard, $song);
sort($origPool); sort($subPool);
if ($origPool !== $subPool) {
    echo json_encode(['success' => false, 'message' => 'Sideboarded deck must use exactly your registered cards.']); exit;
}

$resolved = ['success' => true, 'message' => '', 'material' => $material, 'mainDeck' => $mainDeck,
             'sideboard' => $sideboard, 'song' => $song, 'unresolved' => []];
$vr = GAValidateResolvedDeck($resolved, strval($m['format'] ?? 'standard'));
if (empty($vr['success'])) { echo json_encode(['success' => false, 'message' => $vr['message'] ?? 'Illegal deck.']); exit; }

MatchSubmitSideboardDeck('GrandArchiveSim', $matchId, $seat, $resolved);
$next = MatchMaybeSpawnAfterSideboard('GrandArchiveSim', $matchId);   // spawns + clears sideboard state when both are in
$m = MatchRead('GrandArchiveSim', $matchId);
$bothReady = (!empty($next)) || (is_array($m) && MatchSideboardBothReady($m));

echo json_encode([
    'success'      => true,
    'message'      => '',
    'bothReady'    => $bothReady,
    'waiting'      => !$bothReady,
    'nextGameName' => $next ?: null,
]);
