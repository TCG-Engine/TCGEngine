<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$generator = file_get_contents('zzGameCodeGenerator.php');
$start = strpos($generator, 'function GenerateMacroParamRetrievalCode(');
$end = strpos($generator, 'function ListenerEventParamVariableName(', $start);
eval(substr($generator, $start, $end-$start));
require_once 'GrandArchiveSim/Custom/CodeGeneration.php';
$code = <<<'CODE'
$total = 0;
foreach ([1,2] as $n) {
    // Braces in strings must not end the synchronous block.
    $label = "}";
    foreach ([3,4] as $m) {
        $total += $n + $m;
    }
}
if($total > 0) Empower($player, $total, "test");
SetFlashMessage("continued_".$total);
CODE;
$prepared = GAPrepareEmpowerCode($code);
$handlers = [];
$compiled = TransformAwaitCode($prepared, 'TestEmpower', 'Test Empower', $handlers, [], true);
foreach ($handlers as $name=>$handler) {
    if($handler['kind'] === 'function') eval($handler['code']);
    else $customDQHandlers[$name] = eval('return function($player, $parts, $lastDecision) {'.$handler['code'].'};');
}
$ability = eval('return function($player) {'.$compiled.'};');
$checks = 0;
foreach ([false,true] as $casella) {
    InitializeGamestate(); $playerID = 1;
    $champ = AddField(1,$casella ? 'PGEOxsS9ns' : 'LMyKyVC2O9',Owner:1,Controller:1);
    AddField(2,'LMyKyVC2O9',Owner:2,Controller:2);
    foreach([1,2] as $p) { $q = &GetDecisionQueue($p); $q = []; }
    $champ->Counters = []; $champ->TurnEffects = [];
    SetFlashMessage('waiting'); $ability(1);
    if($casella) {
        if(GetFlashMessage() !== 'waiting') throw new RuntimeException('Continuation ran before choice');
        ++$checks;
        $dq = new DecisionQueueController();
        if($dq->NextDecision(1)->Type !== 'YESNO') throw new RuntimeException('No replacement prompt');
        ++$checks;
        $dq->PopDecision(1); $dq->ExecuteStaticMethods(1,'YES');
        if(GetCounterCount($champ,'aria') !== 20) throw new RuntimeException('Loop result lost at await');
        ++$checks;
    } else {
        if(!in_array('EMPOWER_PLUS_20',$champ->TurnEffects)) throw new RuntimeException('Ordinary empower changed');
        ++$checks;
    }
    if(GetFlashMessage() !== 'continued_20') throw new RuntimeException('Continuation locals lost');
    ++$checks;
}
// Reject an unsupported interactive foreach instead of emitting invalid PHP.
$handlers = [];
try {
    TransformAwaitCode("foreach ([1] as \$n) {\n await Empower(\$player, 1, \"test\");\n}", 'BadLoop', 'Bad loop', $handlers, [], true);
    throw new RuntimeException('Interactive foreach should fail compilation');
} catch(RuntimeException $error) {
    if(!str_contains($error->getMessage(),'Await inside foreach is unsupported')) throw $error;
    ++$checks;
}
echo "PASS: $checks Empower compiler checks\n";
