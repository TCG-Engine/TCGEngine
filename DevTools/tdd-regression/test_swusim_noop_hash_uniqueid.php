<?php
// RUN VIA CLI:
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 -d xdebug.mode=off DevTools/tdd-regression/test_swusim_noop_hash_uniqueid.php
//
// 500,000-game self-play run (2026-12-22): han-solo_jtl_green vs kazuda-xiono_jtl_blue (seed v0102, net on both seats) and kazuda vs greef-karga_ash_red_endor (v0304) replayed
// "play JTL_203 from hand" 2,980 times until the 3,000-step cap. With 4 ready resources the engine answers "Not enough ready resources (need 5)" and rejects the play, but the
// attempt first allocates a fresh unique ID (NextUniqueID), so the UniqueIDCounter block moved by one on EVERY attempt. That block was not masked, so SWUBotComparableGamestateHash()
// moved on every step, ProcessBotControllerStep() never saw a no-op, never excluded the rejected candidate, and re-chose it forever. (Third occurrence of this family: the replay
// log in 2026-10, the telemetry line in 2026-12-11 — see the sibling test_swusim_noop_hash_telemetry.php.) Only the dump of the looping game's state, block by block, showed it:
// the one non-masked difference between two consecutive steps was UniqueIDCounter 390 -> 391.
//
// Contract pinned here: the comparable hash ignores the unique-ID allocation counter (bookkeeping: a rejected action that only allocated an id changed nothing), and still
// moves on a real change.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING & ~E_NOTICE);
chdir(dirname(__DIR__, 2));
$ROOT = getcwd();
require_once $ROOT . '/Core/EngineActionRunner.php';
EngineLoadRootRuntime('SWUSim');
require_once $ROOT . '/SWUSim/CreateGame.php';
require_once $ROOT . '/SWUSim/BotController.php';

class _NoopUidPlayer {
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
$l->players = [new _NoopUidPlayer(1), new _NoopUidPlayer(2)];
ob_start();
$g = SWUSetupGame($l, ['forcedFirstPlayer' => 1, 'resolvedDecks' => [1 => $deck('SOR_014'), 2 => $deck('SOR_014')]]);
ob_end_clean();
global $gameName, $playerID;
$gameName = $g; $playerID = 1;
ParseGamestate($ROOT . '/SWUSim/');
$write = function () use ($ROOT) { ob_start(); WriteGamestate($ROOT . '/SWUSim/'); ob_end_clean(); };

$write();
$h0 = SWUBotComparableGamestateHash($g);
$c0 = intval(GetUniqueIDCounter());
$check(is_string($h0) && $h0 !== '', 'the comparable hash is computed for a live game');

// What a rejected play does: allocate an id (the play starts), then the engine refuses it. The board is untouched.
NextUniqueID(); NextUniqueID();
$write();
$check(intval(GetUniqueIDCounter()) === $c0 + 2, 'the unique-id counter really moved (the premise of this test)');
$h1 = SWUBotComparableGamestateHash($g);
$check($h1 === $h0, 'the unique-id counter moving alone does NOT move the comparable hash (a rejected action must look like a no-op)');

// Control: a real change to the board must still be seen, or the mask swallowed too much.
$base = &GetBase(1);
$base[0]->Damage = intval($base[0]->Damage ?? 0) + 3;
$write();
$h2 = SWUBotComparableGamestateHash($g);
$check($h2 !== $h1, 'a real change (3 damage on a base) still moves the hash');

array_map('unlink', glob("$ROOT/SWUSim/Games/$g/*") ?: []); @rmdir("$ROOT/SWUSim/Games/$g");
echo $fails === 0 ? "\nALL PASS\n" : "\n$fails FAILED\n";
exit($fails === 0 ? 0 : 1);
