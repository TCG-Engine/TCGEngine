<?php
chdir(dirname(__DIR__,2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks=0;
function prestoCheck($ok,$message) { global $checks; if(!$ok) throw new RuntimeException($message); ++$checks; }
function prestoClear() { foreach([1,2] as $p) { $q=&GetDecisionQueue($p); $q=[]; } }
function prestoReset($seat,$casella=true) {
    global $playerID;
    InitializeGamestate(); $playerID=$seat; SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach([1,2] as $p) {
        $champ=AddField($p,$casella?'H7UiwwSLS5':'LMyKyVC2O9',Owner:$p,Controller:$p);
        $champ->Subcards=$casella?['AilaEbfFA9','PGEOxsS9ns','LMyKyVC2O9']:[];
        $champ->Counters=['aria'=>0];
        for($i=0;$i<10;++$i) AddDeck($p,'ddv1au7t9m');
    }
    prestoClear(); $stack=&GetEffectStack(); $stack=[];
    return AddHand($seat,'tDyrK0RjKr');
}
function prestoAnswer($seat,$type,$answer) {
    $dq=new DecisionQueueController();
    prestoCheck($dq->NextDecision($seat)->Type===$type,'Expected '.$type);
    $dq->PopDecision($seat); $dq->ExecuteStaticMethods($seat,$answer);
}
foreach([1,2] as $seat) {
    foreach([true,false] as $bonus) {
        $source=prestoReset($seat,$bonus);
        prestoCheck(CalculateActivationReserveCost($seat,$source)===($bonus?2:4),'Class bonus reduces reserve by two');
    }
    foreach(['none','own','opponent','left','reset','nonArcane','hidden'] as $case) {
        $source=prestoReset($seat);
        if($case!=='none') {
            $card=AddBanish($case==='opponent'?3-$seat:$seat,$case==='nonArcane'?'ddv1au7t9m':'tDyrK0RjKr',Counters:$case==='hidden'?['_sealFaceDown'=>1]:[]);
            if($case==='left') $card->Remove();
            if($case==='reset') SetMacroTurnIndex('{}');
        }
        $specs=GAActivationTargetSpecs($seat,$source);
        prestoCheck(count($specs)===(in_array($case,['own','left'])?2:1),'Banish event determines number of modes: '.$case);
    }
    // All nine ordered pairs, including repeated modes. Printed effect order still applies.
    foreach(['0','1','2'] as $first) foreach(['0','1','2'] as $second) {
        $source=prestoReset($seat);
        AddBanish($seat,'tDyrK0RjKr');
        $ally=AddField(3-$seat,'BoQUtdry1C',Owner:3-$seat,Controller:3-$seat);
        $ally->Counters['buff']=20;
        AddTurnEffect('theirField-1','SPELLSHROUD');
        prestoClear(); $stack=&GetEffectStack(); $stack=[];
        $data=['mode0'=>['mode'=>$first],'mode1'=>['mode'=>$second]];
        foreach([$first,$second] as $i=>$mode) if($mode==='0') $data['damage'.$i]=[GATargetIdentity('theirField-1')];
        $source->Counters['activationTargets']=json_encode($data);
        $specs=GAActivationTargetSpecs($seat,$source);
        prestoCheck(count($specs)===2+count(array_filter([$first,$second],fn($v)=>$v==='0')),'Independent damage target for each selected mode');
        foreach($specs as $spec) if($spec['kind']!=='mode') {
            prestoCheck($spec['min']===0 && in_array('theirField-1',$spec['targets']),'Skill can target spellshrouded ally, optionally');
        }
        DecisionQueueController::StoreVariable('mzID','myHand-0');
        DecisionQueueController::StoreVariable('activationTargets',json_encode($data));
        GASetTargetResolutionContext($seat,$source);
        $cardActivatedAbilities['tDyrK0RjKr:0']($seat);
        $empowers=count(array_filter([$first,$second],fn($v)=>$v==='1'));
        $draws=count(array_filter([$first,$second],fn($v)=>$v==='2'));
        $damages=count(array_filter([$first,$second],fn($v)=>$v==='0'));
        prestoCheck($ally->Damage===6*$damages,'Damage modes resolve first, including twice to same ally');
        if($empowers) prestoCheck(count(GetMemory($seat))===0,'Memory draw waits for Empower decisions');
        for($i=0;$i<$empowers;++$i) prestoAnswer($seat,'YESNO','YES');
        prestoCheck(GetCounterCount(GetPlayerChampion($seat),'aria')===4*$empowers,'Each selected Empower offers its own replacement');
        prestoCheck(count(GetMemory($seat))===$draws,'Each draw mode draws one into memory');
    }
    foreach([false,true] as $bonusMode) {
        $source=prestoReset($seat);
        if($bonusMode) AddBanish($seat,'tDyrK0RjKr');
        for($i=0;$i<4;++$i) AddHand($seat,'ddv1au7t9m');
        DoActivateCard($seat,'myHand-0');
        prestoAnswer($seat,'MZMODAL','2');
        if($bonusMode) prestoAnswer($seat,'MZMODAL','2');
        $stack=GetEffectStack();
        prestoCheck(count($stack)===1 && $stack[0]->CardID==='tDyrK0RjKr','Modal declarations lead to actual card activation');
        $declared=GADeclarationData($stack[0]);
        prestoCheck(($declared['mode0']['mode']??'')==='2','First mode saved on activation');
        prestoCheck(isset($declared['mode1'])===$bonusMode,'Only bonus activation declares second mode');
        if($bonusMode) prestoCheck($declared['mode1']['mode']==='2','Same mode may be declared twice');
    }
    $source=prestoReset($seat,false);
    DecisionQueueController::StoreVariable('mzID','myHand-0');
    DecisionQueueController::StoreVariable('activationTargets',json_encode(['mode0'=>['mode'=>'1']]));
    $cardActivatedAbilities['tDyrK0RjKr:0']($seat);
    prestoCheck(in_array('EMPOWER_PLUS_4',GetPlayerChampion($seat)->TurnEffects,true),'Non-Casella receives normal Empower 4');

    foreach(['noTarget','gone','partial'] as $case) {
        $source=prestoReset($seat); AddBanish($seat,'tDyrK0RjKr');
        $ally=AddField(3-$seat,'BoQUtdry1C',Owner:3-$seat,Controller:3-$seat);
        $other=AddField(3-$seat,'BoQUtdry1C',Owner:3-$seat,Controller:3-$seat); $other->Counters['buff']=10;
        prestoClear(); $stack=&GetEffectStack(); $stack=[];
        $data=['mode0'=>['mode'=>'0'],'mode1'=>['mode'=>$case==='partial'?'0':'2'],
            'damage0'=>$case==='noTarget'?[]:[GATargetIdentity('theirField-1')]];
        if($case==='partial') $data['damage1']=[GATargetIdentity('theirField-2')];
        if($case!=='noTarget') $ally->Remove();
        $source->Counters['activationTargets']=json_encode($data);
        DecisionQueueController::StoreVariable('mzID','myHand-0');
        DecisionQueueController::StoreVariable('activationTargets',json_encode($data));
        GASetTargetResolutionContext($seat,$source);
        $cardActivatedAbilities['tDyrK0RjKr:0']($seat);
        prestoCheck(count(GetMemory($seat))===($case==='noTarget'?1:0),'Zero chosen targets allows draw; all illegal targets fizzle');
        prestoCheck($other->Damage===($case==='partial'?6:0),'Remaining legal target still resolves');
    }
}
echo "PASS: $checks Prestissimo checks\n";
