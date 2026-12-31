<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks = 0;
function c3Check($ok, $message) {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function c3Reset($seat) {
    global $playerID;
    InitializeGamestate(); $playerID = $seat;
    SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach ([1,2] as $p) {
        $champ = AddField($p,'H7UiwwSLS5',Owner:$p,Controller:$p);
        $champ->Subcards = ['AilaEbfFA9','PGEOxsS9ns','LMyKyVC2O9','ddv1au7t9m'];
        $champ->Counters = ['aria'=>10,'gaLineageUnplayed'=>[1,0,0,0]];
        $champ->Status = 2; $champ->Damage = 10;
        for($i=0;$i<3;++$i) AddHand($p,'ddv1au7t9m');
        AddHand($p,'KSPb0OSqiu');
        for($i=0;$i<10;++$i) AddDeck($p,'ddv1au7t9m');
        AddSong($p,'KSPb0OSqiu',FaceUp:0);
        SetShortcutPreferencesState($p,['holdPriority'=>true]);
        $q = &GetDecisionQueue($p); $q = [];
    }
    foreach ([1,2] as $p) { $q = &GetDecisionQueue($p); $q = []; }
    DecisionQueueController::StoreVariable('mzID','myField-0');
    $stack = &GetEffectStack(); $stack = [];
}
function c3Answer($seat,$type,$answer) {
    $dq = new DecisionQueueController();
    $choice = $dq->NextDecision($seat);
    c3Check($choice !== null && $choice->Type === $type,'Expected '.$type.'; got '.($choice->Type ?? 'none'));
    $dq->PopDecision($seat); $dq->ExecuteStaticMethods($seat,$answer);
    DecisionQueueController::CleanupRemovedCards();
}
function c3PayReserve($seat) {
    DoActivatedAbility($seat,'myField-0',0);
    for($i=0;$i<3;++$i) {
        c3Check(count(GetBanish($seat)) === 0,'Lineage banish waits for reserve payments');
        $handChoices = ZoneSearch('myHand');
        c3Answer($seat,'MZCHOOSE',$handChoices[0]);
    }
    c3Check(count(GetMemory($seat)) === 3,'Exactly three cards reserved');
    c3Check(GetCounterCount(GetPlayerChampion($seat),'aria') === 10,'Reserve cost does not spend aria');
}
foreach([1,2] as $seat) {
    c3Reset($seat);
    AddBanish($seat,'S1b09628tK');
    $hidden = AddBanish($seat,'S1b09628tK'); $hidden->Counters['_sealFaceDown'] = 1;
    $modified = AddBanish($seat,'ddv1au7t9m'); $modified->Counters['_overrides']['element'] = 'ARCANE,FIRE';
    AddBanish(3-$seat,'S1b09628tK');
    $enterAbilities['H7UiwwSLS5:0']($seat);
    c3Check(GetPlayerChampion($seat)->Damage === 8,'Recover counts own effective arcane cards, excluding face-down cards');
    c3Check(GetPlayerChampion(3-$seat)->Damage === 10,'Recovery only heals controller');

    c3Reset($seat);
    c3Check(CardActivateAbilityCount('H7UiwwSLS5') === 1,'Generated singing ability is exposed');
    c3Check(CanActivateAbility($seat,'myField-0',0),'Full cost is payable');
    c3Check(array_keys(GAInnerChampionCostChoices($seat,'myField-0')) === [0,1],'Spirit and non-champion attachments excluded');
    c3Check(GAInnerChampionCostChoices($seat,'theirField-0') === [],'Cannot pay with opponent lineage');
    c3PayReserve($seat);
    c3Answer($seat,'MZMODAL','99');
    c3Check(count(GetBanish($seat)) === 0,'Forged lineage choice pays nothing');
    c3Answer($seat,'MZMODAL','-');
    c3Check(count(GetBanish($seat)) === 0,'Mandatory lineage payment cannot be declined');
    // Reload while the actual lineage-cost decision is pending.
    $gameName = 'ga_casella3_test_'.getmypid(); $dir = 'GrandArchiveSim/Games/'.$gameName;
    if(!is_dir($dir)) mkdir($dir,0777,true);
    try { WriteGamestate('GrandArchiveSim/'); InitializeGamestate(); ParseGamestate('GrandArchiveSim/'); }
    finally { @unlink($dir.'/Gamestate.txt'); @rmdir($dir); }
    c3Answer($seat,'MZMODAL','1');
    c3Check(GetBanish($seat)[0]->CardID === 'PGEOxsS9ns','Selected inner champion is banished');
    c3Check(GetPlayerChampion($seat)->Subcards === ['AilaEbfFA9','LMyKyVC2O9','ddv1au7t9m'],'Exactly the selected lineage entry leaves');
    c3Check(GetPlayerChampion($seat)->Counters['gaLineageUnplayed'] === [1,0,0],'Lineage provenance stays aligned');
    c3Check(!GACanReplaceEmpower($seat),'Banishing level one removes inherited Empower replacement');
    c3Check(GetPlayerChampion($seat)->Status === 2,'Ability does not rest Casella');
    c3Answer($seat,'MZMAYCHOOSE','mySong-0');
    c3Check(DecisionQueueController::GetVariable('pendingTargetDeclaration') !== null,'Singing reaches real Song target declaration');
    c3Check(GetSong($seat)[0]->FaceUp === 0,'Song remains hidden until declaration completes');
    c3Answer($seat,'MZCHOOSE','theirField-0');
    c3Check(GetSong($seat)[0]->FaceUp === 1,'Paid Song reveals original');
    c3Check(GetCounterCount(GetPlayerChampion($seat),'aria') === 8,'Song activation additionally pays two aria');

    c3Reset($seat); GetPlayerChampion($seat)->Status = 1;
    c3Check(CanActivateAbility($seat,'myField-0',0),'Rested Casella may sing');
    c3PayReserve($seat); c3Answer($seat,'MZMODAL','0');
    c3Answer($seat,'MZMAYCHOOSE','-');
    c3Check(count(GetBanish($seat)) === 1 && count(GetMemory($seat)) === 3,'Declining singing does not refund activation costs');
    c3Check(GetSong($seat)[0]->FaceUp === 0,'Declining leaves Song face down');
    c3Check(GetPlayerChampion($seat)->Status === 1,'Rested state is unchanged');

    for($i=0;$i<3;++$i) AddHand($seat,'ddv1au7t9m');
    c3Check(CanActivateAbility($seat,'myField-0',0),'Ability may be used again with another champion and reserve payment');

    foreach(['reserve','lineage','suppression'] as $missing) {
        c3Reset($seat);
        if($missing === 'reserve') { $hand = &GetHand($seat); $hand = []; }
        elseif($missing === 'lineage') GetPlayerChampion($seat)->Subcards = ['LMyKyVC2O9','ddv1au7t9m'];
        else AddTurnEffect('myField-0','NO_ABILITIES');
        c3Check(!CanActivateAbility($seat,'myField-0',0),'Unavailable without '.$missing.' cost');
        DoActivatedAbility($seat,'myField-0',0);
        c3Check(count(GetDecisionQueue($seat)) === 0 && count(GetBanish($seat)) === 0,'Rejected activation has no costs or prompts');
    }
}
echo "PASS: $checks Casella level 3 checks\n";
