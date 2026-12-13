<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks = 0;
function casellaCheck($ok, $message) {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function casellaReset($seat, $id = 'AilaEbfFA9', $aria = 3) {
    global $playerID;
    InitializeGamestate(); $playerID = $seat;
    SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach ([1,2] as $p) {
        $champ = AddField($p, $id, Owner:$p, Controller:$p);
        $champ->Subcards = ['PGEOxsS9ns','LMyKyVC2O9'];
        $champ->Counters['aria'] = $aria; $champ->TurnEffects = [];
        for($i=0; $i<10; ++$i) AddDeck($p,'ddv1au7t9m');
        $q = &GetDecisionQueue($p); $q = [];
    }
    DecisionQueueController::StoreVariable('mzID','myField-0');
}
function casellaAnswer($seat, $answer) {
    $dq = new DecisionQueueController();
    casellaCheck($dq->NextDecision($seat)->Type === 'YESNO', 'Replacement is optional');
    $dq->PopDecision($seat); $dq->ExecuteStaticMethods($seat, $answer);
}
foreach ([1,2] as $seat) {
    foreach (['YES','NO','PASS'] as $answer) {
        casellaReset($seat);
        $observer = AddField($seat,'dOPqsWYMCQ',Owner:$seat,Controller:$seat);
        $enterAbilities['AilaEbfFA9:0']($seat);
        casellaCheck(count(GetHand($seat)) === 0, 'Level two draw waits for replacement');
        casellaCheck(GetCounterCount(GetPlayerChampion($seat),'aria') === 3, 'No counters before choice');
        // The actual generated continuation and replacement prompt must survive reload.
        $gameName = 'ga_casella_test_'.getmypid();
        $dir = 'GrandArchiveSim/Games/'.$gameName;
        if(!is_dir($dir)) mkdir($dir,0777,true);
        try {
            WriteGamestate('GrandArchiveSim/'); InitializeGamestate(); ParseGamestate('GrandArchiveSim/');
        } finally { @unlink($dir.'/Gamestate.txt'); @rmdir($dir); }
        casellaAnswer($seat,$answer);
        $champ = GetPlayerChampion($seat);
        casellaCheck(GetCounterCount($champ,'aria') === ($answer === 'YES' ? 5 : 3), 'Exactly the chosen replacement applied');
        casellaCheck(in_array('EMPOWER_PLUS_2',$champ->TurnEffects) === ($answer !== 'YES'), 'Replacement does not also empower: '.$answer.' '.json_encode($champ->TurnEffects));
        casellaCheck(GetCounterCount(GetField($seat)[1],'training') === ($answer === 'YES' ? 0 : 1), 'Replaced empowerment does not trigger empowerment listeners');
        casellaCheck(count(GetHand($seat)) === ($answer === 'YES' ? 1 : 0), 'Five-aria draw checks after choice');
        casellaCheck(GetCounterCount(GetPlayerChampion(3-$seat),'aria') === 3, 'Only controller gets counters');
    }
    casellaReset($seat,'PGEOxsS9ns',0);
    GetPlayerChampion($seat)->Subcards = ['LMyKyVC2O9'];
    $enterAbilities['PGEOxsS9ns:0']($seat); casellaAnswer($seat,'YES');
    casellaCheck(GetCounterCount(GetPlayerChampion($seat),'aria') === 2, 'Level one replaces its own Enter empowerment');

    casellaReset($seat);
    $cardActivatedAbilities['bo0n07e53e:0']($seat);
    casellaCheck(GetCounterCount(GetPlayerChampion($seat),'enlighten') === 0, 'Legacy card follow-up waits');
    casellaAnswer($seat,'YES');
    casellaCheck(GetCounterCount(GetPlayerChampion($seat),'enlighten') === 1, 'Legacy card resumes after replacement');

    casellaReset($seat);
    $handActivatedAbilityAbilities['pebu7agtcd:0']($seat);
    casellaCheck(count(GetHand($seat)) === 0, 'Native seasonal draw waits');
    casellaAnswer($seat,'NO');
    casellaCheck(count(GetHand($seat)) === 1, 'Native seasonal draw resumes');

    foreach (['missing-inherited','not-casella','suppressed','zero'] as $reason) {
        casellaReset($seat);
        $champ = GetPlayerChampion($seat);
        if($reason === 'missing-inherited') $champ->Subcards = [];
        if($reason === 'not-casella') $champ->CardID = 'LMyKyVC2O9';
        if($reason === 'suppressed') AddTurnEffect('myField-0','NO_ABILITIES');
        Empower($seat,$reason === 'zero' ? 0 : 2,'test');
        casellaCheck(count(GetDecisionQueue($seat)) === 0, 'No replacement prompt: '.$reason);
        casellaCheck(in_array('EMPOWER_PLUS_2',$champ->TurnEffects) === ($reason !== 'zero'), 'Ordinary Empower remains immediate: '.$reason);
    }
    casellaReset($seat,'PGEOxsS9ns');
    casellaCheck(CanMaterializeChampion($seat,'AilaEbfFA9'), 'Casella can level into her level two');
    GetPlayerChampion($seat)->CardID = 'DpHDGaX2Pn';
    casellaCheck(!CanMaterializeChampion($seat,'AilaEbfFA9'), 'Other champion cannot bypass Casella Lineage');
}
echo "PASS: $checks Casella checks\n";
