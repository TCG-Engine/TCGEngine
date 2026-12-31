<?php
chdir(dirname(__DIR__,2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks=0;
function chromCheck($ok,$label) { global $checks; if(!$ok) throw new RuntimeException($label); ++$checks; }
function chromClear() { foreach([1,2] as $p) { $q=&GetDecisionQueue($p); $q=[]; } $s=&GetEffectStack(); $s=[]; }
function chromReset($seat) {
    global $playerID;
    InitializeGamestate(); $playerID=$seat; SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach([1,2] as $p) AddField($p,'H7UiwwSLS5',Owner:$p,Controller:$p);
    chromClear();
    return AddHand($seat,'GyWSMnMM1Y');
}
function chromAnswer($seat,$answer) {
    $dq=new DecisionQueueController();
    chromCheck($dq->NextDecision($seat)->Type==='MZMAYCHOOSE','Optional non-target choice');
    $dq->PopDecision($seat); $dq->ExecuteStaticMethods($seat,$answer);
}
foreach([1,2] as $seat) {
    // Every supported non-exalted element, both sides; protection does not block Premiere.
    foreach(['NORM','FIRE','WATER','WIND','ARCANE','ASTRA','CRUX','EXIA','LUXEM','NEOS','TERA','UMBRA','EXALTED'] as $element) {
        chromReset($seat);
        $ally=AddField(3-$seat,'BoQUtdry1C',Owner:3-$seat,Controller:3-$seat);
        $ally->Counters['_overrides']['element']=$element;
        AddTurnEffect('theirField-1','OMNISHROUD'); chromClear();
        $premiereAbilities['GyWSMnMM1Y:0']($seat);
        if($element!=='EXALTED') chromAnswer($seat,'theirField-1');
        chromCheck(GetCounterCount($ally,'buff')===($element==='EXALTED'?0:1),'Element buff: '.$element);
        chromCheck(count(GetDecisionQueue($seat))===0,'No extra choice');
    }
    chromReset($seat);
    $ally=AddField($seat,'BoQUtdry1C',Owner:$seat,Controller:$seat);
    $ally->Counters['_overrides']['element']='NORM,FIRE,WATER,EXALTED'; chromClear();
    $premiereAbilities['GyWSMnMM1Y:0']($seat);
    chromAnswer($seat,'myField-1'); chromAnswer($seat,'-'); chromAnswer($seat,'myField-1');
    chromCheck(GetCounterCount($ally,'buff')===2,'Multi-element ally may receive multiple buffs; each optional');
    chromReset($seat);
    $ally=AddField($seat,'BoQUtdry1C',Owner:$seat,Controller:$seat); $ally->Remove(); chromClear();
    $premiereAbilities['GyWSMnMM1Y:0']($seat);
    chromCheck(count(GetDecisionQueue($seat))===0,'Removed ally excluded');

    foreach(['own','opponent','none','gone','protected','omnishroud'] as $case) {
        $source=chromReset($seat);
        $owner=$case==='own'?$seat:3-$seat; $ref=$case==='own'?'myField-1':'theirField-1';
        $ally=AddField($owner,'BoQUtdry1C',Owner:$owner,Controller:$owner); $ally->Counters['buff']=20; chromClear();
        $data=['ally'=>$case==='none'?[]:[GATargetIdentity($ref)]];
        $source->Counters['activationTargets']=json_encode($data);
        if($case==='gone') $ally->Remove();
        if($case==='protected') AddTurnEffect($ref,'SPELLSHROUD');
        if($case==='omnishroud') AddTurnEffect($ref,'OMNISHROUD');
        $specs=GAActivationTargetSpecs($seat,$source);
        chromCheck($specs[0]['min']===0 && $specs[0]['max']===1,'Zero or one ally target');
        if($case==='protected') chromCheck(in_array($ref,$specs[0]['targets']),'Skill target ignores spell protection');
        if($case==='omnishroud') chromCheck(!in_array($ref,$specs[0]['targets']),'Omnishroud also blocks Skill targets');
        DecisionQueueController::StoreVariable('mzID','myHand-0');
        DecisionQueueController::StoreVariable('activationTargets',json_encode($data));
        GASetTargetResolutionContext($seat,$source);
        $cardActivatedAbilities['GyWSMnMM1Y:0']($seat);
        $valid=in_array($case,['own','opponent','protected']);
        chromCheck(in_array('PREVENT_ALL_3',$ally->TurnEffects)===$valid,'Only live legal chosen ally gets prevention');
        if($valid) {
            DealDamage($seat,'GyWSMnMM1Y',$ref,2);
            chromCheck($ally->Damage===0 && in_array('PREVENT_ALL_1',$ally->TurnEffects),'Partial damage leaves one prevention');
            DealDamage($seat,'GyWSMnMM1Y',$ref,3);
            chromCheck($ally->Damage===2,'Remaining prevention stops only one damage');
            DealDamage($seat,'GyWSMnMM1Y',$ref,1);
            chromCheck($ally->Damage===3,'Consumed prevention does not recur');
        }
    }
    chromReset($seat);
    GetPlayerChampion($seat)->Counters['aria']=6;
    foreach([1,2] as $p) {
        AddHand($p,'KSPb0OSqiu');
        for($i=0;$i<5;++$i) AddHand($p,'ddv1au7t9m');
        SetShortcutPreferencesState($p,['holdPriority'=>true]);
    }
    $ally=AddField($seat,'BoQUtdry1C',Owner:$seat,Controller:$seat);
    $ally->Counters['_overrides']['element']='NORM'; chromClear();
    AddSong($seat,'GyWSMnMM1Y',FaceUp:0);
    chromCheck(GASingSong($seat,'mySong-0'),'Actual singing begins target declaration');
    chromAnswer($seat,'myField-1');
    $customDQHandlers['EffectStackOpportunity']($seat,[],'-');
    chromCheck(count(GetEffectStack())===2,'First singing stacks Premiere independently');
    foreach([1,2] as $p) { $q=&GetDecisionQueue($p); $q=[]; }
    ResolveTopOfEffectStack(); chromAnswer($seat,'myField-1');
    chromCheck(GetCounterCount($ally,'buff')===1,'Actual Premiere buffs chosen ally');
    foreach([1,2] as $p) { $q=&GetDecisionQueue($p); $q=[]; }
    ResolveTopOfEffectStack();
    chromCheck(in_array('PREVENT_ALL_3',$ally->TurnEffects),'Actual Song resolves separately declared prevention');
    chromCheck(GetCounterCount(GetPlayerChampion($seat),'aria')===4,'Singing pays two aria');
    chromCheck(GetSong($seat)[0]->FaceUp===1 && count(GetGraveyard($seat))===0,'Original revealed and copy disappears');
    foreach([1,2] as $p) { $q=&GetDecisionQueue($p); $q=[]; }
    GASingSong($seat,'mySong-0'); chromAnswer($seat,'-');
    $customDQHandlers['EffectStackOpportunity']($seat,[],'-');
    chromCheck(count(GetEffectStack())===1,'Repeat singing has no Premiere');

}
echo "PASS: $checks Chromatic checks\n";
