<?php
// scratch (delete after): php zz-p55-run.php <game> <seat> <cardID> [answers...] — play <cardID> from <seat>'s hand via ActionMap, print decisions & token upgrades.
error_reporting(E_ALL & ~E_DEPRECATED); ini_set('display_errors','1'); chdir(dirname(__DIR__, 2));
if (!function_exists('ConvertMzIDToAbsolute')) { function ConvertMzIDToAbsolute($m, $p): string { return ''; } }
if (!function_exists('QueueDamageAnimation')) { function QueueDamageAnimation($t, $a): void {} }
if (!function_exists('QueueRestoreAnimation')) { function QueueRestoreAnimation($t, $a): void {} }
if (!function_exists('QueuePreventedDamageAnimation')) { function QueuePreventedDamageAnimation($t): void {} }
if (!function_exists('QueueShieldBreakAnimation')) { function QueueShieldBreakAnimation($t): void {} }
foreach (['DeterministicRNG','CoreZoneModifiers','GameAuth'] as $f) include_once "./Core/$f.php";
include_once './SWUSim/ZoneClasses.php'; include_once './SWUSim/ZoneAccessors.php';
include_once './SWUSim/GeneratedCode/GeneratedCardDictionaries.php'; include_once './SWUSim/GamestateParser.php';
global $gameName, $playerID; $gameName = $argv[1]; $GLOBALS['gameName'] = $gameName;
$seat = intval($argv[2]); $cid = $argv[3];
ParseGamestate('./SWUSim/');
function board() {
  echo "  TurnPlayer=".GetTurnPlayer()."\n";
  foreach ([1,2,3,4] as $p) {
    foreach (['GetGroundArena'=>'G','GetSpaceArena'=>'S'] as $fn=>$a) foreach ($fn($p) as $i=>$o) if ($o && empty($o->removed)) {
      $subs = array_map(function($s){ $s=(array)$s; return ($s['CardID']??'?').'('.($s['Owner']??'?').'/'.($s['Controller']??'?').')'; }, (array)$o->Subcards);
      echo "  P$p $a$i {$o->CardID} st{$o->Status} dmg{$o->Damage} subs=".implode(',',$subs)."\n";
    }
  }
}
function dq() { foreach ([1,2,3,4] as $p) foreach (GetDecisionQueue($p) as $d) if (empty($d->removed)) { echo "  DQ P$p: {$d->Type} [".substr($d->Param,0,200)."] tip={$d->Tooltip}\n"; break; } }
echo "== before\n"; board();
$idx = null; foreach (GetHand($seat) as $i=>$o) if ($o && $o->CardID === $cid) { $idx = $i; break; }
if ($idx === null) { echo "card not in hand\n"; exit; }
$playerID = $seat; $GLOBALS['playerID'] = $seat;
ob_start(); if (function_exists('_SWUOpenAction')) _SWUOpenAction(); ActionMap("myHand-$idx"); $dq = new DecisionQueueController(); $dq->ExecuteStaticMethods($seat, '-'); ob_end_clean();
echo "== after play\n"; dq(); board();
foreach (array_slice($argv, 4) as $ans) {
  ob_start(); $dq = new DecisionQueueController(); $dq->PopDecision($seat); $dq->ExecuteStaticMethods($seat, $ans); if (function_exists('SWUFlushDeferredReplacements')) SWUFlushDeferredReplacements(); ob_end_clean();
  echo "== after answer $ans\n"; dq(); board();
}
