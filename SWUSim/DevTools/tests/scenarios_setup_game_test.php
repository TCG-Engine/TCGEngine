<?php
// setupScenario inside a REAL game creation (SWUSetupGame): the steps run after the decks load and before the opening hands, so
// a card a step takes from the deck can never also be drawn. The schema harness cannot show this — it builds state from GIVEN and
// never runs CreateGame — so this builds the lobby by hand, the one in-process construction the endpoint test warns about, used
// here only because the fixture scenario lives outside the real Scenarios directory.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off SWUSim/DevTools/tests/scenarios_setup_game_test.php
$ROOT = dirname(__DIR__, 3);
chdir($ROOT);
require_once $ROOT . '/Core/EngineActionRunner.php';
EngineLoadRootRuntime('SWUSim');
require_once $ROOT . '/SWUSim/CreateGame.php';
require_once $ROOT . '/APIs/Lobbies/Classes/Player.php';
$GLOBALS['gSWUScenarioDir'] = $ROOT . '/SWUSim/Tests/Cases/scenarios/fixtures';
$fails = 0;
$check = function ($ok, $msg) use (&$fails) { echo ($ok ? 'PASS' : 'FAIL') . ": $msg\n"; if (!$ok) $fails++; };

$in = SWUScenarioJoinInputs('setup-game');
$lobby = new stdClass();
$lobby->numPlayers = 2; $lobby->maxPlayers = 2; $lobby->ready = true; $lobby->id = uniqid('botpractice_', true);
$lobby->rootName = 'SWUSim'; $lobby->format = 'botpractice'; $lobby->queueType = 'bo1'; $lobby->isPrivate = true; $lobby->casterMode = false;
$lobby->isGoldfish = true; $lobby->goldfishPlayers = []; $lobby->botPlayers = [2]; $lobby->botStyle = $in['botStyle']; $lobby->cardPool = 'open';
$lobby->scenarioId = 'setup-game'; $lobby->scenarioFirstPlayer = $in['firstPlayer'];
$lobby->players = [new Player(1, $in['deckLink'], '', 0), new Player(2, $in['deckLink2'], '', 0)];
// The CLI has no APCu, so the LAST step of SWUSetupGame (storing the seat auth keys) throws — after WriteGamestate has already
// written the game and stamped $lobby->gameName. The game on disk is what this test reads.
try { SWUSetupGame($lobby); } catch (RuntimeException $e) { if (strpos($e->getMessage(), 'APCu') === false) throw $e; }
$game = strval($lobby->gameName ?? '');

global $gameName, $playerID;
$gameName = $game; $playerID = 1; ParseGamestate($ROOT . '/SWUSim/');
$live = function ($z) { return array_values(array_filter((array)$z, fn($c) => empty($c->removed))); };
$count = function ($z, $id) use ($live) { return count(array_filter($live($z), fn($c) => strval($c->CardID) === $id)); };
$check(SWUScenarioId() === 'setup-game', 'the game records its scenario');
$check(count($live(GetGroundArena(1))) === 2 && $count(GetGroundArena(1), 'SOR_095') === 2, 'two Battlefield Marines are on seat 1\'s board');
$check(count($live(GetResources(1))) === 2, 'seat 1 starts with the 2 resources the scenario gave');
$check(count($live(GetHand(1))) === 6, 'the opening hand is still 6 cards (hand=' . count($live(GetHand(1))) . ')');
// conservation: 4 marines in the 20-card deck = 2 on the board + whatever is in hand/deck/resources — never more than 4
$total = $count(GetGroundArena(1), 'SOR_095') + $count(GetHand(1), 'SOR_095') + $count(GetDeck(1), 'SOR_095') + $count(GetResources(1), 'SOR_095');
$check($total === 4, "no Marine was duplicated: board+hand+deck+resources = $total (want 4)");
$check(count($live(GetHand(1))) + count($live(GetDeck(1))) + count($live(GetResources(1))) + count($live(GetGroundArena(1))) === 20, 'all 20 deck cards are accounted for');
$check(count($live(GetHand(2))) === 6 && count($live(GetGroundArena(2))) === 0, 'seat 2 (no steps) drew 6 and has an empty board');

$rm = function ($d) use (&$rm) { foreach (glob($d . '/*') ?: [] as $f) { is_dir($f) ? $rm($f) : @unlink($f); } @rmdir($d); };
$rm($ROOT . '/SWUSim/Games/' . $game);
echo $fails === 0 ? "\nALL PASS\n" : "\n$fails FAILED\n";
exit($fails === 0 ? 0 : 1);
