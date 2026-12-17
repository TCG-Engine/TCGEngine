<?php
// A scenario game created through the REAL endpoint (APIs/Lobbies/JoinQueue.php over loopback), then opened and read back.
// Same method as DevTools/tdd-regression/test_swusim_botpractice_joinqueue_lobby.php, for the same reason: a parallel lobby
// built in-process would not exercise the lobby the endpoint actually builds.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off SWUSim/DevTools/tests/scenarios_endpoint_test.php
$ROOT = dirname(__DIR__, 3);
$URL = 'http://localhost/TCGEngine/APIs/Lobbies/JoinQueue.php';
$id = 'ep3-anakin-vs-dooku';
$checks = []; $created = [];
$note = function ($k, $v) use (&$checks) { $checks[$k] = ($v === true); };
function ScenPost(string $url, array $f): ?object {
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
        'content' => http_build_query($f), 'timeout' => 90, 'ignore_errors' => true]]);
    $raw = @file_get_contents($url, false, $ctx);
    $j = is_string($raw) ? json_decode($raw) : null;
    return is_object($j) ? $j : null;
}
// The state endpoint every game page polls. A fatal here blanks the whole board (2026-12-16: the Scenarios include chain loaded the card
// dictionary before GetNextTurn.php's own plain include of it — "Cannot redeclare CardTitle()" — and EVERY game, scenario or not, rendered
// an empty board). Nothing else in this test reads it, which is how that shipped.
function ScenPollState(string $game): string {
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 60, 'ignore_errors' => true]]);
    return strval(@file_get_contents('http://localhost/TCGEngine/SWUSim/GetNextTurn.php?gameName=' . urlencode($game) . '&playerID=1&viewerPerspective=1&opponentID=0&lastUpdate=0&authKey=', false, $ctx));
}
require_once $ROOT . '/Core/EngineActionRunner.php';
EngineLoadRootRuntime('SWUSim');
require_once $ROOT . '/SWUSim/CreateGame.php';
$swuDir = $ROOT . '/SWUSim/';
function ScenRead(string $swuDir, $name): array {
    global $gameName, $playerID; $gameName = $name; $playerID = 1; ParseGamestate($swuDir);
    $ids = function ($arr) { $o = []; foreach ((array)$arr as $c) if (empty($c->removed)) $o[] = strval($c->CardID ?? ''); return $o; };
    return ['scenario' => function_exists('SWUScenarioId') ? SWUScenarioId() : '?', 'pool' => SWUGameCardPool(), 'mode' => SWUGameMode(),
            'bots' => GetSWUBotPlayers(), 'leader1' => $ids(GetLeader(1)), 'leader2' => $ids(GetLeader(2)),
            'base1' => $ids(GetBase(1)), 'hand1' => count($ids(GetHand(1))), 'hand2' => count($ids(GetHand(2))),
            'queued' => count(GetDecisionQueue(1)) + count(GetDecisionQueue(2)), 'flash' => strval(GetFlashMessage())];
}

// A) a scenario game; the posted deckLink is JUNK and must be ignored (the server supplies both decks)
$a = ScenPost($URL, ['rootName' => 'SWUSim', 'format' => 'botpractice', 'queueType' => 'bo1', 'scenarioId' => $id,
                     'deckLink' => 'https://swudb.com/deck/ATTACKER', 'deckLink2' => 'junk', 'botStyle' => 'hyperaggro', 'cardPool' => 'premier']);
$note('A: success', is_object($a) && ($a->success ?? false) === true);
if (is_object($a) && !empty($a->gameName)) {
    $created[] = $a->gameName;
    $g = ScenRead($swuDir, $a->gameName);
    $note('A: SWUScenario recorded', $g['scenario'] === $id);
    $poll = ScenPollState($a->gameName);
    $note('A: the state endpoint (GetNextTurn) answers with data, not a fatal', $poll !== '' && stripos($poll, 'Fatal error') === false && stripos($poll, 'Cannot redeclare') === false);
    $note('A: still an Arenabot game with the bot on seat 2', $g['mode'] === 'botpractice' && $g['bots'] === [2]);
    $note('A: card pool is open (posted premier ignored)', $g['pool'] === 'open');
    $note('A: seat 1 is Anakin, seat 2 is Dooku (posted decks ignored)', $g['leader1'] === ['TWI_012'] && $g['leader2'] === ['TWI_005']);
    $note('A: pregame was queued (a 1v1 asks for the initiative choice before hands are drawn) and no deck failed to load',
          $g['queued'] > 0 && stripos($g['flash'], 'could not load') === false && stripos($g['flash'], 'no deck link') === false);
    $rm = @json_decode((string)@file_get_contents($swuDir . 'Games/' . $a->gameName . '/Rematch.json'), true);
    $note('A: Rematch.json carries the scenarioId', is_array($rm) && ($rm['scenarioId'] ?? '') === $id);
    $note('A: Rematch.json holds the bot style the scenario chose', is_array($rm) && ($rm['botStyle'] ?? '') === 'midrange');
}
// B) refusals — nothing is created
$b = ScenPost($URL, ['rootName' => 'SWUSim', 'format' => 'botpractice', 'queueType' => 'bo1', 'scenarioId' => 'nope', 'deckLink' => 'x']);
$note('B: unknown scenario refused', is_object($b) && ($b->success ?? true) === false);
$c = ScenPost($URL, ['rootName' => 'SWUSim', 'format' => 'premier', 'queueType' => 'bo1', 'scenarioId' => $id, 'deckLink' => 'x']);
$note('C: scenario on a non-Arenabot format refused', is_object($c) && ($c->success ?? true) === false);
// D) control: an ordinary Arenabot game is untouched
$deck = "Leader\n1 SOR_009\nBase\n1 SOR_022\nDeck\n" . implode("\n", array_map(fn($n) => '3 SOR_' . $n, ['095','098','240','239','243','116','113','108','124','123','127','103','120','121','237','225','228']));
$d = ScenPost($URL, ['rootName' => 'SWUSim', 'format' => 'botpractice', 'queueType' => 'bo1', 'deckLink' => $deck, 'deckLink2' => $deck]);
$note('D: control Arenabot game succeeds', is_object($d) && ($d->success ?? false) === true);
if (is_object($d) && !empty($d->gameName)) {
    $created[] = $d->gameName;
    $g = ScenRead($swuDir, $d->gameName);
    $note('D: control has NO scenario', $g['scenario'] === '');
    $poll = ScenPollState($d->gameName);
    $note('D: the state endpoint answers for an ORDINARY Arenabot game too', $poll !== '' && stripos($poll, 'Fatal error') === false && stripos($poll, 'Cannot redeclare') === false);
    $rm = @json_decode((string)@file_get_contents($swuDir . 'Games/' . $d->gameName . '/Rematch.json'), true);
    $note('D: control rematch has an empty scenarioId', is_array($rm) && ($rm['scenarioId'] ?? 'x') === '');
}
$rmTree = function ($d) use (&$rmTree) { foreach (glob($d . '/*') ?: [] as $f) { is_dir($f) ? $rmTree($f) : @unlink($f); } @rmdir($d); };
foreach ($created as $gn) { $dir = $swuDir . 'Games/' . $gn; if (is_dir($dir)) $rmTree($dir); }
$fails = array_keys(array_filter($checks, fn($v) => $v !== true));
if (empty($checks)) { echo "FAIL: no checks ran\n"; exit(1); }
if ($fails) { echo 'FAIL (' . count($fails) . '/' . count($checks) . "):\n"; foreach ($fails as $f) echo "  - $f\n"; exit(1); }
echo 'PASS (' . count($checks) . " checks)\n";
