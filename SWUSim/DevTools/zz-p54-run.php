<?php
error_reporting(E_ALL & ~E_DEPRECATED); ini_set('display_errors','1'); chdir(dirname(__DIR__, 2));
if (!function_exists('ConvertMzIDToAbsolute')) { function ConvertMzIDToAbsolute($m, $p): string { return ''; } }
if (!function_exists('QueueDamageAnimation')) { function QueueDamageAnimation($t, $a): void {} }
if (!function_exists('QueueRestoreAnimation')) { function QueueRestoreAnimation($t, $a): void {} }
if (!function_exists('QueuePreventedDamageAnimation')) { function QueuePreventedDamageAnimation($t): void {} }
if (!function_exists('QueueShieldBreakAnimation')) { function QueueShieldBreakAnimation($t): void {} }
foreach (['DeterministicRNG','CoreZoneModifiers','GameAuth'] as $f) include_once "./Core/$f.php";
include_once './SWUSim/ZoneClasses.php'; include_once './SWUSim/ZoneAccessors.php';
include_once './SWUSim/GeneratedCode/GeneratedCardDictionaries.php'; include_once './SWUSim/GamestateParser.php';
global $gameName, $playerID; $gameName = $argv[1]; $GLOBALS['gameName'] = $gameName; $playerID = 1;
ParseGamestate('./SWUSim/');
echo "TurnPlayer=".GetTurnPlayer()."\n";
foreach (GetHand(1) as $i=>$o) if ($o) echo "P1 hand[$i] {$o->CardID}\n";
foreach ([1] as $p) foreach (GetGroundArena($p) as $i=>$o) if ($o) echo "P1 ground[$i] {$o->CardID} st{$o->Status} sub=".json_encode($o->Subcards)."\n";
echo "P1 base dmg: ".GetBase(1)[0]->Damage."\n";
function dumpState($label) {
  echo "---- $label\n";
  foreach (GetDecisionQueue(1) as $d) if (empty($d->removed)) { echo "  DQ P1: {$d->Type} [".substr($d->Param,0,160)."] tip={$d->Tooltip}\n"; break; }
  foreach ([1,2,3,4] as $p) if ($p!=2 || true) foreach (GetGroundArena($p) as $i=>$o) if ($o && $p==1) echo "  P1 ground[$i] {$o->CardID} st{$o->Status} dmg{$o->Damage} sub=".json_encode(array_map(fn($s)=>$s['CardID']??'?', (array)$o->Subcards))."\n";
  echo "  P1 base dmg: ".GetBase(1)[0]->Damage."\n";
}
$playerID = 1; $GLOBALS['playerID']=1;
ob_start(); if (function_exists('_SWUOpenAction')) _SWUOpenAction(); SWUUnitAction(1, 'myGroundArena-1', ''); $dq = new DecisionQueueController(); $dq->ExecuteStaticMethods(1, '-'); ob_end_clean();
dumpState('after Fennec action');
foreach (array_slice($argv, 2) as $ans) {
  ob_start(); $dq = new DecisionQueueController(); $dq->PopDecision(1); $dq->ExecuteStaticMethods(1, $ans); if (function_exists('SWUFlushDeferredReplacements')) SWUFlushDeferredReplacements(); ob_end_clean();
  dumpState("after answer $ans");
}
