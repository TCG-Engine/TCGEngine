<?php
require __DIR__.'/test-ga-cbl-material.php';
$recollectBefore=$checks;
foreach([1,2] as $seat) {
    foreach([false,true] as $bonus) {
        spellSetup($seat,3,$bonus?'MAGE':'NONE');
        DecisionQueueController::StoreVariable('activationTargets',json_encode(['opponent'=>[['zone'=>'Player','seat'=>3-$seat]]]));
        $GLOBALS['declaredCardResolutionAbilities']['eUSeJkKtbc:0']($seat);
        autoCheck(autoLive(GetMemory($seat))===1,'Mindfrost draws into memory regardless of class');
        autoCheck(GACBLMindfrostAmount(3-$seat)===($bonus?2:0),'Mindfrost reduction requires class bonus');
    }
    foreach([0,1,2,3,5] as $count) {
        spellSetup($seat);SetTurnNumber(3);GACBLMindfrost($seat);
        for($i=0;$i<$count;++$i)AddMemory($seat,'ddv1au7t9m');
        RecollectionPhase();$expected=max(0,$count-2);
        if($expected>0)autoAnswer($seat,'MZMULTICHOOSE',implode('&',array_map(fn($i)=>'myMemory-'.$i,range(2,$count-1))));
        autoCheck(autoLive(GetHand($seat))===$expected && autoLive(GetMemory($seat))===min(2,$count),'Mindfrost lets player choose reduced recollection');
        autoCheck(GACBLMindfrostAmount($seat)===0,'Mindfrost consumed after next recollection');
        RecollectionPhase();autoCheck(autoLive(GetMemory($seat))===0,'Following recollection is unaffected');
    }
    foreach([false,true] as $secondSpirit) foreach([false,true] as $accept) {
        autoReset($seat);$field=&GetField($seat);$field=[];$deck=&GetDeck($seat);$deck=[];
        AddDeck($seat,'eCDeb9da5k');for($i=0;$i<8;++$i)AddDeck($seat,'ddv1au7t9m');
        AddMaterial($seat,'bYiOYA9lNN');if($secondSpirit)AddMaterial($seat,'aLsD1Newpr');
        $ref=PlacePregameStartingChampion($seat,'myMaterial-0');$champ=GetZoneObject($ref);
        Enter($seat,$ref);
        if(!$secondSpirit)autoAnswer($seat,'MZMAYCHOOSE',$accept?'myDeck-0':'-');
        autoCheck(autoLive(GetHand($seat))===6,'Spirit of Trials draws six after pregame choice');
        $trials=array_values(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID==='eCDeb9da5k'));
        autoCheck(count($trials)===intval(!$secondSpirit&&$accept),'Trials start requires sole Spirit and acceptance');
        autoCheck(empty($champ->Counters['cblStartingTrial']),'Trial setup permission consumed');
        if($trials)autoCheck(!in_array('ENTERED_THIS_TURN',$trials[0]->TurnEffects,true),'Starting Trial is not treated as entering this turn');
    }
}
echo 'CBL recollection and starting Trials: '.($checks-$recollectBefore)." additional checks passed.\n";
