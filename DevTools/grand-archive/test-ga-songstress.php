<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks = 0;
function incCheck($ok, $message) { global $checks; if(!$ok) throw new RuntimeException($message); ++$checks; }
function incClear() { foreach([1,2] as $seat) { $q = &GetDecisionQueue($seat); $q = []; } }
function incReset($caster) {
    global $playerID;
    InitializeGamestate(); $playerID = $caster; SetTurnPlayer($caster); SetCurrentPhase('MAIN');
    foreach([1,2] as $seat) {
        AddField($seat, 'LMyKyVC2O9', Owner:$seat, Controller:$seat);
        AddMaterial($seat, 'PGEOxsS9ns');
        AddMaterial($seat, 'gyk90s0hst');
        for($i=0;$i<10;++$i) AddDeck($seat, 'ddv1au7t9m');
    }
    incClear(); $stack = &GetEffectStack(); $stack = [];
}
foreach([1,2] as $caster) {
    foreach(['MAIN','MAT','AMAT'] as $phase) foreach([1,2] as $viewer) {
        incReset($caster);
        $cardActivatedAbilities['1mqYgiSXvU:0']($caster);
        incCheck(GlobalEffectCount($caster,'1mqYgiSXvU')===1,'Restriction does not need Casella');
        $opponent=3-$caster; $playerID=$viewer; SetTurnPlayer($opponent); SetCurrentPhase($phase);
        $champ=GetMaterial($opponent)[0]; $regalia=GetMaterial($opponent)[1];
        incCheck(!GAMaterialCanLeave($champ),'Opponent champion cannot leave in '.$phase);
        incCheck(GAMaterialCanLeave($champ,'MATERIALIZE'),'Materialization remains permitted');
        incCheck(GAMaterialCanLeave($regalia),'Regalia is unaffected');
        incCheck(GAMaterialCanLeave(GetMaterial($caster)[0]),'Caster champion is unaffected');
        incCheck(CardMemoryCost($champ)===intval(CardCost_memory($champ->CardID))+1,'Opponent champion costs one more');
        incCheck(CardMemoryCost($regalia)===intval(CardCost_memory($regalia->CardID)),'Regalia cost unchanged');
        incCheck(MZMove($opponent,'myMaterial-0','myBanish')===null && !$champ->removed,'Actual banish is vetoed');
        incCheck(MZMove($opponent,'myMaterial-0','myHand')===null && !$champ->removed,'Actual hand movement is vetoed');
        incCheck($champ->Remove()===false,'Direct removal is vetoed');
    }
    incReset($caster); $cardActivatedAbilities['1mqYgiSXvU:0']($caster);
    $opponent=3-$caster; $playerID=$opponent; SetTurnPlayer($opponent); SetCurrentPhase('MAT');
    incCheck(in_array('myMaterial-0',GetLegalMaterializeChoices($opponent),true),'Champion remains in materialize chooser');
    DoMaterialize($opponent,'myMaterial-0',false);
    incCheck(GetPlayerChampion($opponent)->CardID==='LMyKyVC2O9' && !GetMaterial($opponent)[0]->removed,'Effect-driven level up cannot bypass restriction');
    DoMaterialize($opponent,'myMaterial-0');
    incCheck(GetPlayerChampion($opponent)->CardID==='PGEOxsS9ns','Actual materialization levels up');
    incCheck(GAFindMaterialCard($opponent,'PGEOxsS9ns')===null,'Materialized champion leaves material deck');
    incCheck(($GLOBALS['gaMaterializingObject'] ?? null)===null,'Materialize exception is cleared');

    incReset($caster); $cardActivatedAbilities['1mqYgiSXvU:0']($caster);
    $cardActivatedAbilities['1mqYgiSXvU:0']($caster);
    SetTurnPlayer(3-$caster);
    incCheck(CardMemoryCost(GetMaterial(3-$caster)[0])===intval(CardCost_memory('PGEOxsS9ns'))+2,'Repeated Incantations stack surcharges');
    ExpireEffects(true); ExpireEffects(false);
    incCheck(GlobalEffectCount($caster,'1mqYgiSXvU')===2,'Effects survive end of turn for both seats');
    SetTurnNumber(2); WakeUpPhase();
    incCheck(GlobalEffectCount($caster,'1mqYgiSXvU')===2,'Opponent turn does not expire caster effect');
    incClear(); SetTurnPlayer($caster); WakeUpPhase();
    incCheck(GlobalEffectCount($caster,'1mqYgiSXvU')===0,'Caster next turn expires every copy');
    incCheck(GAMaterialCanLeave(GetMaterial(3-$caster)[0]),'Departure restriction expires');
    SetTurnPlayer(3-$caster);
    incCheck(CardMemoryCost(GetMaterial(3-$caster)[0])===intval(CardCost_memory('PGEOxsS9ns')),'Surcharge expires');

    // The normal payment handler must charge the surcharge before materialization.
    incReset($caster); $cardActivatedAbilities['1mqYgiSXvU:0']($caster);
    $opponent=3-$caster; $playerID=$opponent; SetTurnPlayer($opponent); SetCurrentPhase('MAT');
    $cost=intval(CardCost_memory('PGEOxsS9ns'))+1;
    for($i=0;$i<$cost;++$i) AddMemory($opponent,'ddv1au7t9m');
    $customDQHandlers['MATERIALIZE']($opponent,[],'myMaterial-0');
    incCheck(intval(DecisionQueueController::GetVariable('MemoryCost'))===$cost,'Payment handler includes surcharge');
    (new DecisionQueueController())->ExecuteStaticMethods($opponent,'-');
    incCheck(GetPlayerChampion($opponent)->CardID==='PGEOxsS9ns','Paid materialization succeeds through departure guard');
    incCheck(count(array_filter(GetMemory($opponent),fn($o)=>!$o->removed))===0,'All required memory is paid');
    incCheck(count(array_filter(GetBanish($opponent),fn($o)=>!$o->removed && $o->CardID==='ddv1au7t9m'))===$cost,'Surcharge reaches banish as payment');

    incReset($caster); $cardActivatedAbilities['1mqYgiSXvU:0']($caster);
    $opponent=3-$caster; $playerID=$opponent; SetTurnPlayer($opponent); SetCurrentPhase('MAIN');
    $magistrate=AddField($caster,'taug52u81v',Owner:$caster,Controller:$caster);
    $magistrate->TurnEffects=['IMBUED'];
    incCheck(!GAMaterialCanLeave(GetMaterial($opponent)[0],'MATERIALIZE'),'Materialization exception does not bypass Magistrate');
    DoMaterialize($opponent,'myMaterial-0');
    incCheck(GetPlayerChampion($opponent)->CardID==='LMyKyVC2O9','Independent material departure restrictions still apply');

    foreach(['-','mySong-0'] as $answer) {
        incReset($caster);
        $champ=GetPlayerChampion($caster); $champ->CardID='AilaEbfFA9'; $champ->Subcards=['PGEOxsS9ns','LMyKyVC2O9']; $champ->Counters['aria']=2;
        AddSong($caster,'KSPb0OSqiu',FaceUp:0);
        $cardActivatedAbilities['1mqYgiSXvU:0']($caster);
        $dq=new DecisionQueueController();
        incCheck($dq->NextDecision($caster)->Type==='MZMAYCHOOSE','Casella may sing after applying restriction');
        incCheck(GlobalEffectCount($caster,'1mqYgiSXvU')===1,'Restriction precedes singing');
        $dq->PopDecision($caster); $dq->ExecuteStaticMethods($caster,$answer);
        incCheck((DecisionQueueController::GetVariable('pendingTargetDeclaration')!==null)===($answer!=='-'),'Singing is optional');
    }
}
echo "PASS: $checks Songstress checks\n";
