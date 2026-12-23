<?php
// RUN VIA CLI:
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 -d xdebug.mode=off DevTools/tdd-regression/test_swusim_combat_close_observer_resume.php
//
// 500,000-game self-play run (2026-12-22): 13 games (Boba Fett JTL vs Jabba SEC) stalled with "Cannot pass while effects are pending" — an orphan trigger and a never-released Plot
// window hold. A Plot-launched attack met Jabba's SEC_002 observer: the observer's own SWU_TRIGGER_RESUME|..|OBSERVER entry was still queued when combat damage resolved, so
// _SWUInTriggerResumeMode() said "a resume is pending, it will close the action" and _SWUCombatFinishAction skipped SWUAfterAction. But an OBSERVER resume never finalises (it returns
// by design — the damaging action owns the close), and the bare resume that would have closed had already stood down behind the queued COMBAT resume. Nobody closed the action.
//
// Contract pinned here: only a resume that can FINALISE the action counts as "the close is coming". OBSERVER / REGROUP / UNIQ* resumes never do.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING & ~E_NOTICE);
chdir(dirname(__DIR__, 2));
$ROOT = getcwd();
require_once $ROOT . '/Core/EngineActionRunner.php';
EngineLoadRootRuntime('SWUSim');
require_once $ROOT . '/SWUSim/CreateGame.php';

class _ObsPlayer {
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
$l->players = [new _ObsPlayer(1), new _ObsPlayer(2)];
ob_start();
$g = SWUSetupGame($l, ['forcedFirstPlayer' => 1, 'resolvedDecks' => [1 => $deck('SOR_014'), 2 => $deck('SOR_014')]]);
ob_end_clean();
global $gameName, $playerID;
$gameName = $g; $playerID = 1;
ParseGamestate($ROOT . '/SWUSim/');

// Start from empty queues so the probe sees only what it queues.
$clearDQ = function (int $p) { $q = &GetDecisionQueue($p); $q = []; };
foreach ([1, 2] as $p) $clearDQ($p);
$check(!_SWUInTriggerResumeMode(), 'baseline: no resume queued -> not in resume mode');

foreach (['OBSERVER||||1', 'REGROUP', 'UNIQINLINE', 'UNIQREGROUP'] as $cont) {
    $clearDQ(2);
    _SWUQueueOrchestration(2, "SWU_TRIGGER_RESUME|2|$cont", 20);
    $check(!_SWUCombatCloseIsOwedByAResume(), "a queued $cont resume never finalises, so combat must still close the action itself");
}
foreach (['', 'COMBAT|mySpaceArena-0|theirBase-0|9|1', 'MAULCOMBAT|a|b|9|1'] as $cont) {
    $clearDQ(2);
    _SWUQueueOrchestration(2, "SWU_TRIGGER_RESUME|1" . ($cont === '' ? '' : "|$cont"), 20);
    $check(_SWUCombatCloseIsOwedByAResume(), "a queued '" . ($cont === '' ? 'bare' : explode('|', $cont)[0]) . "' resume can finalise, so combat leaves the close to it");
}
$clearDQ(2);
_SWUQueueOrchestration(2, "SWU_TRIGGER_RESUME|2|OBSERVER||||1", 20);
_SWUQueueOrchestration(1, "SWU_TRIGGER_RESUME|1", 20);
$check(_SWUCombatCloseIsOwedByAResume(), 'an OBSERVER resume next to a bare resume: the bare one still owes the close');

echo $fails === 0 ? "ALL PASS\n" : "$fails FAILED\n";
exit($fails === 0 ? 0 : 1);
