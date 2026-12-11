<?php
// scratch probe (delete after use): list undo stack of a game; optionally load ordinal N into the game and write it.
error_reporting(E_ALL & ~E_DEPRECATED); ini_set('display_errors','1');
chdir(dirname(__DIR__, 2));
foreach (['ConvertMzIDToAbsolute'=>'string','QueueDamageAnimation'=>'void','QueueRestoreAnimation'=>'void','QueuePreventedDamageAnimation'=>'void','QueueShieldBreakAnimation'=>'void'] as $f=>$t) {}
if (!function_exists('ConvertMzIDToAbsolute')) { function ConvertMzIDToAbsolute($m, $p): string { return ''; } }
if (!function_exists('QueueDamageAnimation')) { function QueueDamageAnimation($t, $a): void {} }
if (!function_exists('QueueRestoreAnimation')) { function QueueRestoreAnimation($t, $a): void {} }
if (!function_exists('QueuePreventedDamageAnimation')) { function QueuePreventedDamageAnimation($t): void {} }
if (!function_exists('QueueShieldBreakAnimation')) { function QueueShieldBreakAnimation($t): void {} }
foreach (['DeterministicRNG','CoreZoneModifiers','GameAuth'] as $f) include_once "./Core/$f.php";
include_once './SWUSim/ZoneClasses.php'; include_once './SWUSim/ZoneAccessors.php';
include_once './SWUSim/GeneratedCode/GeneratedCardDictionaries.php'; include_once './SWUSim/GamestateParser.php';
global $gameName, $playerID;
$gameName = $argv[1]; $GLOBALS['gameName'] = $gameName; $playerID = 1;
ParseGamestate('./SWUSim/');
$n = UndoStackCount();
if (!isset($argv[2])) {
  for ($i = 0; $i < $n; $i++) { $r = UndoRecordParse(UndoStackRead($i)); echo "$i\tseat{$r['seat']}\t{$r['phase']}\t{$r['boundary']}\t{$r['name']}\n"; }
  exit;
}
$ok = LoadUndoSnapshot(intval($argv[2])); echo $ok ? "loaded\n" : "FAILED\n"; if ($ok) WriteGamestate('./SWUSim/');
