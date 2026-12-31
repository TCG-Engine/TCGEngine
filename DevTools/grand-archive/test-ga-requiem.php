<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks = 0;
function requiemCheck($ok, $label) {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function requiemClear() {
    foreach ([1,2] as $p) { $q = &GetDecisionQueue($p); $q = []; }
}
function requiemReset($seat, $aria, $casella = true) {
    global $playerID;
    InitializeGamestate(); $playerID = $seat; SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach ([1,2] as $p) {
        $champ = AddField($p, $casella ? 'H7UiwwSLS5' : 'LMyKyVC2O9', Owner:$p, Controller:$p);
        $champ->Subcards = $casella ? ['PGEOxsS9ns','LMyKyVC2O9'] : [];
        $champ->Counters = ['aria'=>$aria]; $champ->TurnEffects = [];
        SetShortcutPreferencesState($p, ['holdPriority'=>true]);
        for ($i=0;$i<5;++$i) { AddDeck($p,'ddv1au7t9m'); AddHand($p,'ddv1au7t9m'); }
    }
    AddSong($seat,'B2M4UK3UB2',FaceUp:0);
    requiemClear(); $stack = &GetEffectStack(); $stack = [];
}
function requiemAnswer($seat, $answer) {
    $dq = new DecisionQueueController();
    requiemCheck($dq->NextDecision($seat)->Type === 'YESNO','Expected optional choice');
    $dq->PopDecision($seat); $dq->ExecuteStaticMethods($seat,$answer);
}
foreach ([1,2] as $seat) {
    foreach ([0,2,3,5] as $aria) foreach (['YES','NO'] as $answer) {
        requiemReset($seat,$aria);
        $cardActivatedAbilities['B2M4UK3UB2:0']($seat);
        if ($aria >= 3) requiemAnswer($seat,$answer);
        else requiemCheck(count(GetDecisionQueue($seat)) === 0,'Insufficient aria offers no payment');
        $paid = $aria >= 3 && $answer === 'YES';
        requiemCheck(GetCounterCount(GetPlayerChampion($seat),'aria') === $aria - ($paid ? 3 : 0),'Exactly three aria paid only when accepted');
        requiemCheck(count(GetMemory($seat)) === ($paid ? 1 : 0),'Draw depends on payment');
        requiemCheck(count(GetHand($seat)) === 5,'Card goes to memory, not hand');
        requiemCheck(GetCounterCount(GetPlayerChampion(3-$seat),'aria') === $aria && count(GetMemory(3-$seat)) === 0,'Opponent unaffected');
    }
    requiemReset($seat,3);
    $cardActivatedAbilities['B2M4UK3UB2:0']($seat);
    GetPlayerChampion($seat)->Counters['aria'] = 2;
    requiemAnswer($seat,'YES');
    requiemCheck(count(GetMemory($seat)) === 0 && GetCounterCount(GetPlayerChampion($seat),'aria') === 2,'Payment rechecks live aria after choice');

    foreach (['YES','NO'] as $answer) {
        requiemReset($seat,0);
        $premiereAbilities['B2M4UK3UB2:0']($seat);
        requiemAnswer($seat,$answer);
        requiemCheck(GetCounterCount(GetPlayerChampion($seat),'aria') === ($answer === 'YES' ? 2 : 0),'Premiere supports optional Casella replacement');
        requiemCheck(in_array('EMPOWER_PLUS_2',GetPlayerChampion($seat)->TurnEffects) === ($answer === 'NO'),'Declining replacement retains Empower');
    }
    requiemReset($seat,0,false);
    $premiereAbilities['B2M4UK3UB2:0']($seat);
    (new DecisionQueueController())->ExecuteStaticMethods($seat,'-');
    requiemCheck(in_array('EMPOWER_PLUS_2',GetPlayerChampion($seat)->TurnEffects),'Premiere works without Casella');

    // First singing pays one aria, then Premiere may supply the aria for resolution.
    requiemReset($seat,2);
    requiemCheck(GASingSong($seat,'mySong-0'),'Song can be sung');
    $customDQHandlers['EffectStackOpportunity']($seat,[],'-');
    requiemCheck(GetCounterCount(GetPlayerChampion($seat),'aria') === 1,'Activation pays one aria');
    requiemCheck(count(GetEffectStack()) === 2 && GetEffectStack()[1]->TriggerType === 'PREMIERE','First singing stacks independent Premiere');
    requiemClear(); ResolveTopOfEffectStack(); requiemAnswer($seat,'YES');
    requiemCheck(GetCounterCount(GetPlayerChampion($seat),'aria') === 3,'Premiere funds subsequent optional payment');
    requiemClear(); ResolveTopOfEffectStack(); requiemAnswer($seat,'YES');
    requiemCheck(GetCounterCount(GetPlayerChampion($seat),'aria') === 0 && count(GetMemory($seat)) === 1,'Actual Song resolves payment and draw');
    requiemCheck(count(GetSong($seat)) === 1 && GetSong($seat)[0]->FaceUp === 1,'Original Song remains revealed');
    requiemCheck(count(GetGraveyard($seat)) === 0,'Temporary Song does not enter graveyard');

    requiemReset($seat,5); GetSong($seat)[0]->FaceUp = 1;
    GASingSong($seat,'mySong-0'); $customDQHandlers['EffectStackOpportunity']($seat,[],'-');
    requiemCheck(count(GetEffectStack()) === 1,'Repeated singing does not repeat Premiere');
    requiemClear(); ResolveTopOfEffectStack(); requiemAnswer($seat,'YES');
    requiemCheck(GetCounterCount(GetPlayerChampion($seat),'aria') === 1 && count(GetMemory($seat)) === 1,'Repeated singing still offers optional payment');
}
echo "PASS: $checks Skyward Requiem checks\n";
