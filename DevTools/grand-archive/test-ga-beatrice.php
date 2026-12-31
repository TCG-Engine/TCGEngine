<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks=0;
function beatriceCheck($ok,$label) { global $checks; if(!$ok) throw new RuntimeException($label); ++$checks; }
function beatriceClear($stack=true) { foreach([1,2] as $p) { $q=&GetDecisionQueue($p); $q=[]; } if($stack) { $s=&GetEffectStack(); $s=[]; } }
function beatriceReset($seat,$id='pLR4sC9lLq',$lineage=[]) {
    global $playerID;
    InitializeGamestate(); $playerID=$seat; SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    AddField($seat,$id,Owner:$seat,Controller:$seat,Subcards:$lineage);
    AddField(3-$seat,'LMyKyVC2O9',Owner:3-$seat,Controller:3-$seat);
    beatriceClear();
    for($i=0;$i<12;++$i) AddDeck($seat,'ddv1au7t9m');
}
function beatriceAnswer($seat,$type,$answer) { $dq=new DecisionQueueController(); beatriceCheck($dq->NextDecision($seat)->Type===$type,'Expected '.$type); $dq->PopDecision($seat); $dq->ExecuteStaticMethods($seat,$answer); }
function beatriceLive($cards) { return count(array_filter($cards,fn($c)=>!$c->removed)); }
foreach([1,2] as $seat) {
    foreach([0,1,2] as $amount) {
        beatriceReset($seat); AddHand($seat,'8NlodaRGjB'); AddMemory($seat,'uYtifa65aO');
        $enterAbilities['pLR4sC9lLq:0']($seat);
        beatriceAnswer($seat,'MZMULTICHOOSE',$amount===0?'-':($amount===1?'myHand-0':'myHand-0&myMemory-0'));
        beatriceCheck(count(GACompiledChoices($seat))===$amount,'L1 compiles selected count');
        beatriceCheck(beatriceLive(GetMemory($seat))===($amount===2?2:1+$amount),'L1 draws only for compiled cards');
    }
    beatriceReset($seat); AddHand($seat,'8NlodaRGjB');
    $enterAbilities['pLR4sC9lLq:0']($seat); GetHand($seat)[0]->Remove();
    beatriceAnswer($seat,'MZMULTICHOOSE','myHand-0');
    beatriceCheck(count(GetMemory($seat))===0,'L1 departed selection cannot draw');
    beatriceReset($seat,'H7UiwwSLS5',['pLR4sC9lLq']); AddHand($seat,'8NlodaRGjB');
    $enterAbilities['pLR4sC9lLq:0']($seat);
    beatriceCheck(count(GetDecisionQueue($seat))===0,'L1 Beatrice Bonus required');
    foreach(['38oEAzdP20','sPBk7xPbXw'] as $id) {
        beatriceReset($seat,$id,['pLR4sC9lLq']); AddHand($seat,'8NlodaRGjB');
        DecisionQueueController::StoreVariable('ResolvingEffectStack','YES');
        QueueEnterTriggeredAbility($seat,'myField-0');
        if($id==='38oEAzdP20') beatriceAnswer($seat,'MZMODAL','1');
        DecisionQueueController::ClearVariable('ResolvingEffectStack');
        beatriceCheck(count(array_filter(GetEffectStack(),fn($c)=>$c->CardID==='pLR4sC9lLq'))===1,'Level-up queues inherited L1 Enter once');
    }
    foreach([true,false] as $sacrifice) {
        beatriceReset($seat,'38oEAzdP20'); AddField($seat,'qzzadf9q1v',Owner:$seat,Controller:$seat); beatriceClear();
        $enterAbilities['38oEAzdP20:0']($seat);
        beatriceAnswer($seat,'MZMAYCHOOSE',$sacrifice?'myField-1':'PASS');
        beatriceCheck(beatriceLive(GetHand($seat))===($sacrifice?1:0),'L2 draw requires sacrifice');
        beatriceCheck((count(array_filter(GetField($seat),fn($c)=>!$c->removed && $c->CardID==='qzzadf9q1v'))===0)===$sacrifice,'Powercell sacrificed only when chosen');
    }
    beatriceReset($seat,'38oEAzdP20'); AddField($seat,'dmODHttWk6',Owner:$seat,Controller:$seat); beatriceClear();
    $enterAbilities['38oEAzdP20:0']($seat); beatriceAnswer($seat,'MZMAYCHOOSE','myField-1');
    beatriceCheck(beatriceLive(GetHand($seat))===1,'L2 can sacrifice Automaton ally');
    foreach([[],['38oEAzdP20']] as $lineage) {
        beatriceReset($seat,'sPBk7xPbXw',$lineage);
        $compiled=AddBanish($seat,'8NlodaRGjB',Counters:['_compiled'=>1]);
        for($i=0;$i<4;++$i) AddHand($seat,'ddv1au7t9m');
        beatriceCheck(GACanActivateCompiled($seat,$compiled,true)===!empty($lineage),'Inherited L2 grants fast activation');
        AddTurnEffect('myField-0','NO_ABILITIES');
        beatriceCheck(!GACanActivateCompiled($seat,$compiled,true),'Suppressed champion loses inherited fast grant');
    }
    foreach([0,1] as $existing) foreach([true,false] as $bonus) {
        beatriceReset($seat,$bonus?'pLR4sC9lLq':'H7UiwwSLS5'); AddHand($seat,'8NlodaRGjB');
        if($existing) AddBanish($seat,'uYtifa65aO',Counters:['_compiled'=>1]);
        $enterAbilities['gn2jOyevRY:0']($seat);
        if(!$existing && $bonus) { beatriceAnswer($seat,'MZMAYCHOOSE','myHand-0'); beatriceCheck(count(GetMemory($seat))===1,'CPU compiles and draws'); }
        else beatriceCheck(count(GetDecisionQueue($seat))===0 && count(GetMemory($seat))===0,'CPU requires bonus and no compiled cards');
    }
    foreach([4,5,6] as $before) {
        beatriceReset($seat,'sPBk7xPbXw');
        for($i=0;$i<$before;++$i) AddField($seat,'dmODHttWk6',Owner:$seat,Controller:$seat);
        AddField(3-$seat,'dmODHttWk6',Owner:3-$seat,Controller:3-$seat); beatriceClear();
        $activateAbilityAbilities['sPBk7xPbXw:0']($seat);
        $allies=array_values(array_filter(GetField($seat),fn($c)=>!$c->removed && $c->CardID==='dmODHttWk6'));
        beatriceCheck(count($allies)===$before+2,'Directive summons two Servitors');
        foreach($allies as $ally) beatriceCheck(GetCounterCount($ally,'buff')===($before>=5?1:0),'Seven Automaton threshold includes new tokens');
        beatriceCheck(GetCounterCount(GetField(3-$seat)[1],'buff')===0,'Opponent gets no buffs');
    }
    beatriceReset($seat,'sPBk7xPbXw');
    beatriceCheck(!CanActivateAbility($seat,'myField-0',0),'L3 cannot activate without costs');
    AddHand($seat,'ddv1au7t9m'); AddHand($seat,'ddv1au7t9m');
    AddBanish($seat,'8NlodaRGjB',Counters:['_compiled'=>1]);
    beatriceCheck(CanActivateAbility($seat,'myField-0',0),'L3 available with all costs');
    DoActivatedAbility($seat,'myField-0',0);
    beatriceCheck(GetField($seat)[0]->Status===1,'L3 rests before responses');
    for($i=0;$i<2;++$i) {
        $refs=array_values(array_filter(ZoneSearch('myHand'),fn($ref)=>!GetZoneObject($ref)->removed));
        beatriceAnswer($seat,'MZCHOOSE',$refs[0]);
    }
    beatriceAnswer($seat,'MZCHOOSE','myBanish-0');
    beatriceCheck(beatriceLive(GetBanish($seat))===0 && beatriceLive(GetGraveyard($seat))===1,'L3 pays compiled card into graveyard');
    beatriceCheck(beatriceLive(GetMemory($seat))===2,'L3 pays two reserve');
    beatriceClear(false); if(count(GetEffectStack())) ResolveTopOfEffectStack();
    beatriceCheck(count(array_filter(GetField($seat),fn($c)=>!$c->removed && $c->CardID==='dmODHttWk6'))===2,'L3 actual ability resolves');
    foreach([0,4,5] as $influence) {
        beatriceReset($seat);
        for($i=0;$i<$influence;++$i) AddHand($seat,'ddv1au7t9m');
        $cardActivatedAbilities['NAoHvCVul6:0']($seat);
        beatriceCheck(count(GetHand($seat))===$influence+($influence<=4?2:0),'Decompile influence threshold');
    }
    beatriceReset($seat,'sPBk7xPbXw',['LMyKyVC2O9']); $spell=AddHand($seat,'NAoHvCVul6');
    beatriceCheck(ActivationRefusedBeforeStart($seat,$spell),'Decompile needs compiled Program');
    AddBanish($seat,'ddv1au7t9m',Counters:['_compiled'=>1]);
    beatriceCheck(ActivationRefusedBeforeStart($seat,$spell),'Compiled non-Program cannot pay Decompile');
    AddBanish($seat,'8NlodaRGjB',Counters:['_compiled'=>1]);
    for($i=0;$i<4;++$i) AddHand($seat,'ddv1au7t9m');
    beatriceCheck(ActionMap('myHand-0')==='PLAY','Actual Decompile activation starts');
    beatriceAnswer($seat,'MZCHOOSE','myBanish-1');
    beatriceCheck(GetBanish($seat)[1]->removed,'Decompile pays Program before responses');
    beatriceCheck(!GetBanish($seat)[0]->removed,'Decompile leaves non-Program compiled');
    for($i=0;$i<2;++$i) {
        $refs=array_values(array_filter(ZoneSearch('myHand'),fn($ref)=>!GetZoneObject($ref)->removed));
        beatriceAnswer($seat,'MZCHOOSE',$refs[0]);
    }
    beatriceClear(false); if(count(GetEffectStack())) ResolveTopOfEffectStack();
    beatriceCheck(beatriceLive(GetHand($seat))===4 && beatriceLive(GetMemory($seat))===2,'Actual Decompile pays reserve and draws at influence four');
    foreach([0,1] as $order) {
        beatriceReset($seat,'38oEAzdP20',['pLR4sC9lLq']);
        AddHand($seat,'8NlodaRGjB'); AddField($seat,'qzzadf9q1v',Owner:$seat,Controller:$seat); beatriceClear();
        DecisionQueueController::StoreVariable('ResolvingEffectStack','YES');
        QueueEnterTriggeredAbility($seat,'myField-0');
        beatriceAnswer($seat,'MZMODAL',strval($order));
        DecisionQueueController::ClearVariable('ResolvingEffectStack');
        $entries=GetEffectStack(); $top=end($entries);
        beatriceCheck($top->CardID===($order===0?'pLR4sC9lLq':'38oEAzdP20'),'Player chooses which Enter resolves first');
        beatriceCheck($top->TriggerSourceUniqueID===GetPlayerChampion($seat)->UniqueID,'Ordered inherited triggers retain champion identity');
    }

    // Invalid payments must re-prompt before any response or resolution.
    beatriceReset($seat,'sPBk7xPbXw');
    AddBanish($seat,'8NlodaRGjB',Counters:['_compiled'=>1]);
    GAQueueCompiledCost($seat,false);
    beatriceAnswer($seat,'MZCHOOSE','PASS');
    beatriceCheck(GAIsCompiled(GetBanish($seat)[0]),'Declining mandatory payment preserves compiled card');
    beatriceAnswer($seat,'MZCHOOSE','myBanish-0');
    beatriceCheck(beatriceLive(GetGraveyard($seat))===1,'Retried payment succeeds');
    beatriceReset($seat,'pLR4sC9lLq');
    beatriceCheck(CanChampionLevelUpIntoCard($seat,'38oEAzdP20'),'Beatrice can level into L2');
    GetPlayerChampion($seat)->CardID='PGEOxsS9ns';
    beatriceCheck(!CanChampionLevelUpIntoCard($seat,'38oEAzdP20'),'Non-Beatrice cannot level into L2');
    GetPlayerChampion($seat)->CardID='AilaEbfFA9';
    beatriceCheck(!CanChampionLevelUpIntoCard($seat,'sPBk7xPbXw'),'Non-Beatrice cannot level into L3');
    beatriceReset($seat,'pLR4sC9lLq'); AddHand($seat,'8NlodaRGjB');
    AddMaterial($seat,'38oEAzdP20');
    DecisionQueueController::StoreVariable('ResolvingEffectStack','YES');
    DoMaterialize($seat,'myMaterial-0');
    beatriceAnswer($seat,'MZMODAL','1');
    DecisionQueueController::ClearVariable('ResolvingEffectStack');
    beatriceCheck(ChampionHasInLineage($seat,'pLR4sC9lLq') && GetPlayerChampion($seat)->CardID==='38oEAzdP20','Materializing preserves Beatrice lineage');
    beatriceCheck(count(array_filter(GetEffectStack(),fn($c)=>$c->CardID==='pLR4sC9lLq' && !$c->removed))===1,'Actual materialization queues inherited enter');
    beatriceClear(false);
    ResolveTopOfEffectStack(); // L2's own Enter has no sacrifice choices.
    if(count(GetDecisionQueue($seat))===0 && count(GetEffectStack())) ResolveTopOfEffectStack();
    beatriceAnswer($seat,'MZMULTICHOOSE','myHand-0');
    beatriceCheck(count(GACompiledChoices($seat))===1 && count(GetMemory($seat))===1,'Actual inherited Enter compiles and draws');
    foreach([true,false] as $bonus) {
        beatriceReset($seat,$bonus?'sPBk7xPbXw':'H7UiwwSLS5');
        $servitor=AddField($seat,'dmODHttWk6',Owner:$seat,Controller:$seat);
        $other=AddField($seat,'dmODHttWk6',Owner:$seat,Controller:$seat);
        AddField($seat,'L3BdN3gCiF',Owner:$seat,Controller:$seat); beatriceClear();
        $power=ObjectCurrentPower($servitor); $life=ObjectCurrentHP($servitor);
        CreateAllyLink($seat,'myField-3','myField-1');
        beatriceCheck(ObjectCurrentPower($servitor)===$power+($bonus?1:0),'Linked Servitor power bonus');
        beatriceCheck(ObjectCurrentHP($servitor)===$life+($bonus?1:0),'Linked Servitor life bonus');
        beatriceCheck(ObjectCurrentPower($other)===$power,'Servitor does not grant other tokens stats');
        GetField($seat)[3]->Remove();
        beatriceCheck(ObjectCurrentPower($servitor)===$power && ObjectCurrentHP($servitor)===$life,'Servitor bonus ends when link leaves');
    }
}
echo "Beatrice: $checks checks passed\n";
