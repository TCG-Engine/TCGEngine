<?php
// RUN VIA CLI:
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 -d xdebug.mode=off DevTools/tdd-regression/test_swusim_noop_hash_telemetry.php
//
// IC27 meta baseline v2 (2026-12-11): ONE game of 4,505 never ended (Lando Blue Naboo vs Ahsoka Nabat Village, seed tb003). The bot kept
// picking an action the engine rejects (a hand play that does nothing); ProcessBotControllerStep() is meant to notice "nothing changed" through
// SWUBotComparableGamestateHash() and retry another candidate, but the bot's own LOOKAHEAD bumps the per-game telemetry counters on every step
// (it simulates plays; SWUTelemetryBumpCard/Turn are not rolled back), and the telemetry JSON is the LAST line of the gamestate, outside the
// schema blocks the hash masks — so the hash moved on every step, the rejected action was never excluded, and the game spun to its 3,000-step
// cap (10 MB of state, ~400 identical decisions). Masked once ONLY the telemetry line differed: identical hashes.
//
// Contract pinned here: the comparable hash ignores telemetry (a bookkeeping counter, never game state), and still moves on a real change.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING & ~E_NOTICE);
chdir(dirname(__DIR__, 2));
$ROOT = getcwd();
require_once $ROOT . '/Core/EngineActionRunner.php';
EngineLoadRootRuntime('SWUSim');
require_once $ROOT . '/SWUSim/CreateGame.php';
require_once $ROOT . '/SWUSim/BotController.php';

class _NoopHashPlayer {
    private $seat; private $key;
    public function __construct($seat) { $this->seat = $seat; $this->key = 'k' . $seat . uniqid(); }
    public function getGamePlayerID() { return $this->seat; }
    public function setGamePlayerID($s) { $this->seat = $s; }
    public function getAuthKey() { return $this->key; }
    public function getDeckLink() { return ''; }
    public function getPreconstructedDeck() { return ''; }
    public function getUserId() { return null; }
}

$fails = 0;
$check = function ($ok, $msg) use (&$fails) { echo ($ok ? 'PASS' : 'FAIL') . ": $msg\n"; if (!$ok) $fails++; };
$main = array_fill(0, 50, 'SOR_095');
$deck = fn(string $leader) => ['success' => true, 'leader' => $leader, 'base' => 'SOR_024', 'mainDeck' => $main, 'sideboard' => []];

$l = new stdClass();
$l->format = 'premier'; $l->isPrivate = true; $l->queueType = 'bo1';
$l->players = [new _NoopHashPlayer(1), new _NoopHashPlayer(2)];
ob_start();
$g = SWUSetupGame($l, ['forcedFirstPlayer' => 1, 'resolvedDecks' => [1 => $deck('SOR_014'), 2 => $deck('SOR_014')]]);
ob_end_clean();
global $gameName, $playerID;
$gameName = $g; $playerID = 1;
ParseGamestate($ROOT . '/SWUSim/');
$write = function () use ($ROOT) { ob_start(); WriteGamestate($ROOT . '/SWUSim/'); ob_end_clean(); };

$write();
$h0 = SWUBotComparableGamestateHash($g);
$check(is_string($h0) && $h0 !== '', 'the comparable hash is computed for a live game');

// The lookahead's side effects: telemetry counters move (a card "played", damage, resources) while the board is untouched.
SWUTelemetryBumpCard(2, 'SOR_095', 'played', 2);
SWUTelemetryBumpTurn(2, 'damageDealt', 8);
SWUTelemetryBumpTurn(2, 'resourcesUsed', 4);
$write();
$h1 = SWUBotComparableGamestateHash($g);
$check($h1 === $h0, 'telemetry counters moving alone does NOT move the comparable hash (a rejected action must look like a no-op)');

// Control: a real change to the board must still be seen, or the mask swallowed too much.
$base = &GetBase(1);
$base[0]->Damage = intval($base[0]->Damage ?? 0) + 3;
$write();
$h2 = SWUBotComparableGamestateHash($g);
$check($h2 !== $h1, 'a real change (3 damage on a base) still moves the hash');

array_map('unlink', glob("$ROOT/SWUSim/Games/$g/*") ?: []); @rmdir("$ROOT/SWUSim/Games/$g");
echo $fails === 0 ? "\nALL PASS\n" : "\n$fails FAILED\n";
exit($fails === 0 ? 0 : 1);
