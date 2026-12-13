<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks = 0;
function sparkCheck($ok, $message) {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function sparkClearQueues() {
    foreach ([1,2] as $p) { $q = &GetDecisionQueue($p); $q = []; }
}
function sparkReset($seat) {
    global $playerID;
    InitializeGamestate(); $playerID = $seat;
    SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach ([1,2] as $p) {
        $champ = AddField($p,'H7UiwwSLS5',Owner:$p,Controller:$p);
        $champ->Counters['aria'] = 20; $champ->Subcards = ['LMyKyVC2O9'];
        SetShortcutPreferencesState($p,['holdPriority'=>true]);
        AddSong($p,'KSPb0OSqiu',FaceUp:0);
        AddHand($p,'KSPb0OSqiu');
        for ($i=0;$i<20;++$i) AddDeck($p,'ddv1au7t9m');
    }
    sparkClearQueues(); $stack = &GetEffectStack(); $stack = [];
}
function sparkDeclare($seat) {
    global $customDQHandlers;
    sparkCheck(GASingSong($seat,'mySong-0'), 'Re:Spark begins target declaration');
    $resume = array_values(array_filter(GetDecisionQueue($seat),fn($d)=>str_starts_with($d->Param,'GADeclareTarget|')))[0];
    $parts = explode('|',$resume->Param); array_shift($parts);
    $customDQHandlers['GADeclareTarget']($seat,$parts,'theirField-0');
    sparkClearQueues();
    $customDQHandlers['EffectStackOpportunity']($seat,[],'-');
}
foreach ([1,2] as $seat) {
    sparkReset($seat);
    sparkCheck(isset($premiereAbilities['KSPb0OSqiu:0']), 'Hosted Premiere compiled');
    sparkDeclare($seat);
    sparkCheck(count(GetEffectStack()) === 2 && GetEffectStack()[1]->TriggerType === 'PREMIERE', 'Authored first performance queues Premiere');
    sparkClearQueues(); ResolveTopOfEffectStack();
    sparkCheck(count(GetHand($seat)) === 2 && count(GetDeck($seat)) === 19, 'Premiere draws before discard');
    sparkCheck(count(GetEffectStack()) === 1 && GetPlayerChampion(3-$seat)->Damage === 0, 'Damage waits for discard');
    $dq = new DecisionQueueController();
    $choice = $dq->NextDecision($seat);
    sparkCheck($choice->Type === 'MZCHOOSE', 'Authored discard chooser reached');
    $dq->PopDecision($seat); $dq->ExecuteStaticMethods($seat,'myHand-1');
    sparkCheck(count(array_filter(GetHand($seat),fn($o)=>!$o->removed)) === 1, 'Premiere discards exactly one');
    sparkCheck(count(GetGraveyard($seat)) === 1 && GetGraveyard($seat)[0]->CardID === 'ddv1au7t9m', 'Chosen drawn card reaches graveyard');
    sparkClearQueues(); ResolveTopOfEffectStack();
    sparkCheck(GetPlayerChampion(3-$seat)->Damage === 3, 'First activation deals three damage including itself');
    sparkCheck(count(GetSong($seat)) === 1 && GetSong($seat)[0]->FaceUp === 1, 'Original remains face up');
    sparkCheck(count(GetGraveyard($seat)) === 1, 'Song copy does not enter graveyard');
    foreach ([4,5,5] as $damage) {
        $before = GetPlayerChampion(3-$seat)->Damage;
        sparkClearQueues(); sparkDeclare($seat);
        sparkCheck(count(GetEffectStack()) === 1, 'Repeat activation has no Premiere');
        sparkClearQueues(); ResolveTopOfEffectStack();
        sparkCheck(GetPlayerChampion(3-$seat)->Damage === $before+$damage, 'Repeated activation damage scales and caps at five');
    }

    sparkReset($seat); sparkDeclare($seat);
    NegateCardActivation(3-$seat,'EffectStack-0');
    sparkCheck(count(GetEffectStack()) === 1 && GetEffectStack()[0]->TriggerType === 'PREMIERE', 'Negated activation retains Premiere');
    NegateCardActivation(3-$seat,'EffectStack-0');
    sparkClearQueues(); sparkDeclare($seat);
    sparkClearQueues(); ResolveTopOfEffectStack();
    sparkCheck(GetPlayerChampion(3-$seat)->Damage === 4, 'Negated activation still counts for subsequent damage');
    sparkCheck(GetPlayerChampion($seat)->Damage === 0, 'Opposing seat is resolved correctly');
}
echo "PASS: $checks Re:Spark checks\n";
