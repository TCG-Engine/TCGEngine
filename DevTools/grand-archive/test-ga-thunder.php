<?php
chdir(dirname(__DIR__,2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks=0;
function thunderCheck($ok,$label) { global $checks; if(!$ok) throw new RuntimeException($label); ++$checks; }
function thunderClear() { foreach([1,2] as $p) { $q=&GetDecisionQueue($p); $q=[]; } }
function thunderReset($seat) {
    global $playerID;
    InitializeGamestate(); $playerID=$seat; SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach([1,2] as $p) {
        $c=AddField($p,'H7UiwwSLS5',Owner:$p,Controller:$p); $c->Counters['aria']=9;
        for($i=0;$i<8;++$i) AddDeck($p,'ddv1au7t9m');
    }
    thunderClear(); $s=&GetEffectStack(); $s=[];
}
function thunderAnswer($seat,$selection) {
    $dq=new DecisionQueueController();
    thunderCheck($dq->NextDecision($seat)->Type==='MZMULTICHOOSE','One multi-select prompt');
    $dq->PopDecision($seat); $dq->ExecuteStaticMethods($seat,$selection);
}
function thunderLive($zone) { return count(array_filter($zone,fn($c)=>!$c->removed)); }
foreach([1,2] as $seat) {
    foreach([0,1,3,5] as $memory) foreach([0,1,3] as $choose) {
        if($choose>$memory) continue;
        thunderReset($seat);
        for($i=0;$i<$memory;++$i) AddMemory($seat,'tDyrK0RjKr');
        $premiereAbilities['REWb9iR49h:0']($seat);
        $refs=[]; for($i=0;$i<$choose;++$i) $refs[]='myMemory-'.$i;
        if($memory) thunderAnswer($seat,$refs?implode('&',$refs):'-');
        else thunderCheck(count(GetDecisionQueue($seat))===0,'Empty memory skips prompt');
        thunderCheck(thunderLive(GetMemory($seat))===$memory-$choose,'Exactly chosen cards leave memory');
        thunderCheck(thunderLive(GetBanish($seat))===$choose,'Chosen cards enter banishment');
        thunderCheck(thunderLive(GetHand($seat))===$choose,'Draw matches actual banishments');
        thunderCheck(count(GetHand(3-$seat))===0,'Opponent does not draw');
    }
    thunderReset($seat); AddMemory($seat,'tDyrK0RjKr'); AddMemory($seat,'tDyrK0RjKr');
    $premiereAbilities['REWb9iR49h:0']($seat); GetMemory($seat)[0]->Remove();
    thunderAnswer($seat,'myMemory-0&myMemory-1');
    thunderCheck(count(GetHand($seat))===1,'Departed selection does not draw');

    foreach([0,3,4] as $songs) foreach([0,1,6,8] as $arcane) {
        thunderReset($seat);
        foreach(['REWb9iR49h','GyWSMnMM1Y','494zcdJQbw','B2M4UK3UB2'] as $i=>$id) AddSong($seat,$id,FaceUp:$i<$songs?1:0);
        for($i=0;$i<$arcane;++$i) AddBanish($seat,'tDyrK0RjKr');
        AddBanish($seat,'tDyrK0RjKr',Counters:['_sealFaceDown'=>1]);
        AddBanish($seat,'tDyrK0RjKr')->Remove();
        AddBanish($seat,'ddv1au7t9m'); AddBanish(3-$seat,'tDyrK0RjKr');
        $ally=AddField($seat,'BoQUtdry1C',Owner:$seat,Controller:$seat);
        $enemy=AddField(3-$seat,'BoQUtdry1C',Owner:3-$seat,Controller:3-$seat);
        thunderClear(); $stack=&GetEffectStack(); $stack=[];
        $before=ObjectCurrentPower($ally); $other=ObjectCurrentPower($enemy); $champ=ObjectCurrentPower(GetPlayerChampion($seat));
        $cardActivatedAbilities['REWb9iR49h:0']($seat);
        $bonus=$songs>=4?min(6,$arcane):0;
        thunderCheck(ObjectCurrentPower($ally)===$before+$bonus,'Finale threshold and capped visible arcane count');
        thunderCheck(ObjectCurrentPower($enemy)===$other && ObjectCurrentPower(GetPlayerChampion($seat))===$champ,'Only own allies gain power');
        $cardActivatedAbilities['REWb9iR49h:0']($seat);
        thunderCheck(ObjectCurrentPower($ally)===$before+2*$bonus,'Repeated Finale bonuses stack');
        $late=AddField($seat,'BoQUtdry1C',Owner:$seat,Controller:$seat);
        thunderCheck(ObjectCurrentPower($late)===$before,'Later entrants do not inherit bonus');
        ExpireEffects();
        thunderCheck(ObjectCurrentPower($ally)===$before,'Bonuses expire at end of turn');
    }
    thunderReset($seat);
    foreach([1,2] as $p) { AddHand($p,'KSPb0OSqiu'); for($i=0;$i<5;++$i) AddHand($p,'ddv1au7t9m'); SetShortcutPreferencesState($p,['holdPriority'=>true]); }
    foreach(['REWb9iR49h','GyWSMnMM1Y','494zcdJQbw','B2M4UK3UB2'] as $i=>$id) AddSong($seat,$id,FaceUp:$i===0?0:1);
    for($i=0;$i<3;++$i) AddMemory($seat,'tDyrK0RjKr');
    $ally=AddField($seat,'BoQUtdry1C',Owner:$seat,Controller:$seat); $before=ObjectCurrentPower($ally);
    thunderClear(); $s=&GetEffectStack(); $s=[];
    thunderCheck(GASingSong($seat,'mySong-0'),'Actual Song singing');
    $customDQHandlers['EffectStackOpportunity']($seat,[],'-');
    thunderCheck(count(GetEffectStack())===1 && (new DecisionQueueController())->NextDecision($seat)->Type==='MZMULTICHOOSE','Premiere resolves while original Song remains on stack');
    thunderAnswer($seat,'myMemory-0&myMemory-1&myMemory-2');
    thunderCheck(count(GetHand($seat))===9,'Premiere draws three');
    thunderClear(); ResolveTopOfEffectStack();
    thunderCheck(ObjectCurrentPower($ally)===$before+3,'Premiere arcane banishments fund Finale');
    thunderCheck(GetCounterCount(GetPlayerChampion($seat),'aria')===6,'Actual cost is three aria');
    thunderCheck(GetSong($seat)[0]->FaceUp===1 && count(GetGraveyard($seat))===0,'Original revealed; copy disappears');
    thunderClear(); GASingSong($seat,'mySong-0'); $customDQHandlers['EffectStackOpportunity']($seat,[],'-');
    thunderCheck(count(GetEffectStack())===0 && count(GetDecisionQueue($seat))===0,'Repeat resolves without Premiere choice');
    thunderCheck(ObjectCurrentPower($ally)===$before+6,'Repeated singing stacks actual Finale');
}
echo "PASS: $checks Let My Thunder Be Heard checks\n";
