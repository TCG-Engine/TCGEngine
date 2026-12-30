<?php
// RUN VIA CLI:
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 -d xdebug.mode=off DevTools/tdd-regression/test_swusim_noop_hash_action_closed.php
//
// Self-play smoke run, 2026-12-30: Maz Kanata (HMW_002) and Osha (HMW_017) deployed, the opponent out of the round. Their deployed "Action:" has no cost, so with nothing playable it does
// nothing, closes the action, and the turn comes back to the same seat. The close stamps SWU_ACTION_CLOSED with the action's id, so that key moved on every attempt: the comparable hash
// moved, ProcessBotControllerStep() never saw a no-op, and the bot used the ability until the step cap (a live game would have hung). Fourth of this family, see
// test_swusim_noop_hash_uniqueid.php and test_swusim_noop_hash_telemetry.php.
//
// Contract pinned here: the action-close ledger (opened AND closed ids) is bookkeeping the comparable hash ignores; the turn passing, or any real change, still moves it.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING & ~E_NOTICE);
chdir(dirname(__DIR__, 2));
$ROOT = getcwd();
require_once $ROOT . '/Core/EngineActionRunner.php';
EngineLoadRootRuntime('SWUSim');
require_once $ROOT . '/SWUSim/CreateGame.php';
require_once $ROOT . '/SWUSim/BotController.php';

class _NoopClosedPlayer {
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
$l->players = [new _NoopClosedPlayer(1), new _NoopClosedPlayer(2)];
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

// What a free Action with nothing to do leaves behind when the turn comes straight back: a new action id, opened and closed.
SetSWUVar('SWU_ACTION_ID', '41'); SetSWUVar('SWU_ACTION_CLOSED', '41');
$write(); $h1 = SWUBotComparableGamestateHash($g);
SetSWUVar('SWU_ACTION_ID', '42'); SetSWUVar('SWU_ACTION_CLOSED', '42');
$write(); $h2 = SWUBotComparableGamestateHash($g);
$check(GetSWUVar('SWU_ACTION_CLOSED', '') === '42', 'the closed-action id really moved (the premise of this test)');
$check($h2 === $h1 && $h1 === $h0, 'an action that opened, did nothing and closed does NOT move the comparable hash');

// Controls: an action that really passed the turn, and a change to the board, must still be seen.
$seat = intval(GetTurnPlayer());
SetTurnPlayer(3 - $seat); $write(); $h3 = SWUBotComparableGamestateHash($g);
$check($h3 !== $h2, 'the turn passing still moves the hash');
SetTurnPlayer($seat);
$base = &GetBase(1);
$base[0]->Damage = intval($base[0]->Damage ?? 0) + 3;
$write();
$check(SWUBotComparableGamestateHash($g) !== $h2, 'a real change (3 damage on a base) still moves the hash');

array_map('unlink', glob("$ROOT/SWUSim/Games/$g/*") ?: []); @rmdir("$ROOT/SWUSim/Games/$g");
echo $fails === 0 ? "\nALL PASS\n" : "\n$fails FAILED\n";
exit($fails === 0 ? 0 : 1);
