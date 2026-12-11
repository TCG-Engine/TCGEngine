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
foreach ([1,2,3,4] as $p) {
  echo "== P$p\n";
  foreach (['GetGroundArena','GetSpaceArena','GetLeader','GetBase'] as $fn) {
    if (!function_exists($fn)) continue;
    foreach ($fn($p) as $i => $o) { if ($o === null) continue; echo "  $fn[$i] ".json_encode(array_intersect_key((array)$o, array_flip(['CardID','Status','Damage','Controller','Owner','Deployed','EpicActionUsed','TurnEffects','Subcards','UniqueID','removed']))),"\n"; }
  }
  echo "  resources: ".count(array_filter(GetResources($p), fn($o)=>$o!==null && empty($o->removed)))."\n";
}
if (isset($argv[2]) && $argv[2] === 'deploy') {
  $playerID = 4; $GLOBALS['playerID'] = 4;
  ob_start();
  if (function_exists('_SWUOpenAction')) _SWUOpenAction();
  SWUDeployLeader(4, 'Unit', '', 0);
  $dq = new DecisionQueueController(); $dq->ExecuteStaticMethods(4, '-');
  $out = ob_get_clean();
  echo "deploy output: ".substr($out,0,300)."\n";
  foreach ([1,2,3,4] as $p) { $q = function_exists('GetDecisionQueue') ? GetDecisionQueue($p) : null; echo "DQ P$p: ".json_encode($q)."\n"; }
  foreach ([1,2,3,4] as $p) { echo "P$p ground: "; foreach (GetGroundArena($p) as $o) if ($o!==null) echo $o->CardID."(st{$o->Status},dmg{$o->Damage},ctl{$o->Controller}) "; echo "\n"; }
}
if (isset($argv[2]) && $argv[2] === 'deploy') {
  foreach (GetZone('EffectStack') as $i => $o) echo "ES[$i] ".json_encode($o)."\n";
}
if (isset($argv[2]) && $argv[2] === 'deploy') {
  foreach (array_slice($argv, 3) as $ans) {
    echo "---- ANSWER P4: $ans\n";
    ob_start();
    $dq = new DecisionQueueController(); $dq->PopDecision(4); $dq->ExecuteStaticMethods(4, $ans);
    if (function_exists('SWUFlushDeferredReplacements')) SWUFlushDeferredReplacements();
    $o = ob_get_clean();
    foreach ([1,2,3,4] as $p) { foreach (GetDecisionQueue($p) as $d) if (empty($d->removed)) echo "  DQ P$p: {$d->Type} [".substr($d->Param,0,140)."] tip={$d->Tooltip}\n"; }
    foreach ([1,2,3,4] as $p) { echo "  P$p ground: "; foreach (GetGroundArena($p) as $q) if ($q!==null) echo $q->CardID."(st{$q->Status},dmg{$q->Damage},ctl{$q->Controller}) "; echo "\n"; }
    foreach (GetZone('EffectStack') as $i => $e) echo "  ES[$i] {$e->CardID} {$e->TriggerType} {$e->Params}\n";
  }
}
echo "#### pool\n";
$GLOBALS['playerID']=4; $playerID=4;
echo "SWUAllUnits nonleader: ".json_encode(array_values(SWUAllUnits(null,null,NonLeaderUnitFilter)))."\n";
echo "SWUAllUnits any: ".json_encode(array_values(SWUAllUnits()))."\n";
foreach ([2] as $p) foreach (GetSpaceArena($p) as $i=>$o) if ($o) { echo "P2 space[$i] ".$o->CardID." dmg ".$o->Damage."\n"; echo "ObjectIsLeader? ".(function_exists('ObjectIsLeader') ? var_export(ObjectIsLeader($o), true) : 'n/a')."\n"; }
