<?php
require __DIR__.'/test-ga-cbl-automatons.php';
$before=$checks;
foreach([1,2] as $seat) {
    foreach([0,1,4,7] as $count) {
        autoReset($seat); GetPlayerChampion($seat)->CardID='H7UiwwSLS5';
        for($i=0;$i<$count;++$i) AddSong($seat,'REWb9iR49h',FaceUp:1);
        AddSong($seat,'REWb9iR49h',FaceUp:0);
        $removed=AddSong($seat,'REWb9iR49h',FaceUp:1);$removed->Remove();
        AddSong(3-$seat,'REWb9iR49h',FaceUp:1);
        $ally=autoField($seat,'361DSoqbyL');$other=autoField($seat,'BoQUtdry1C');
        autoCheck(GAStaticProperty($seat,'power',$ally)===$count,'Bandmate counts only own live face-up Songs');
        autoCheck(GAStaticProperty($seat,'power',$other)===0,'Bandmate does not buff other allies');
        autoCheck(HasIntercept($ally) && HasVigor($ally),'Bandmate retains printed keywords');
        AddTurnEffect($ally->GetMzID(),'NO_ABILITIES');
        autoCheck(GAStaticProperty($seat,'power',$ally)===0,'Suppression removes Bandmate scaling');
        $ally->TurnEffects=[];GetPlayerChampion($seat)->CardID='sPBk7xPbXw';
        autoCheck(GAStaticProperty($seat,'power',$ally)===0,'Bandmate needs Casella bonus');
        $target=GetPlayerChampion(3-$seat);
        DecisionQueueController::StoreVariable('activationTargets',json_encode(['unit'=>[GATargetIdentity($target->GetMzID())]]));
        $cardActivatedAbilities['Kd9AmInH9T:0']($seat);
        autoCheck($target->Damage===3*$count,'Oratorio scales damage with own live face-up Songs');
        autoCheck(DealDamageCallCount($seat)===$count,'Oratorio deals separate three-damage instances');
    }
    foreach(['SPELLSHROUD','OMNISHROUD'] as $protection) {
        autoReset($seat);AddSong($seat,'REWb9iR49h',FaceUp:1);$target=GetPlayerChampion(3-$seat);
        DecisionQueueController::StoreVariable('activationTargets',json_encode(['unit'=>[GATargetIdentity($target->GetMzID())]]));
        AddTurnEffect($target->GetMzID(),$protection);$cardActivatedAbilities['Kd9AmInH9T:0']($seat);
        autoCheck($target->Damage===0,'Oratorio respects gained '.$protection);
    }
    autoReset($seat);for($i=0;$i<3;++$i)AddSong($seat,'REWb9iR49h',FaceUp:1);
    $target=GetPlayerChampion(3-$seat);AddTurnEffect($target->GetMzID(),'PREVENT_ALL_4');
    DecisionQueueController::StoreVariable('activationTargets',json_encode(['unit'=>[GATargetIdentity($target->GetMzID())]]));
    $cardActivatedAbilities['Kd9AmInH9T:0']($seat);autoCheck($target->Damage===5,'Oratorio consumes prevention across hits');
    foreach([true,false] as $bonus) {
        autoReset($seat);$champ=GetPlayerChampion($seat);
        ApplyPersistentOverride($champ->GetMzID(),['classes'=>$bonus?CardClasses('ds9br6ZmO2'):'NONE']);
        autoCheck(IsClassBonusActive($seat,CardClasses('ds9br6ZmO2'))===$bonus,'Surgeblade class setup');
        $weapon=autoField($seat,'ds9br6ZmO2');$weapon->Counters=[];
        for($i=0;$i<12;++$i) {
            $previous=GetCounterCount($weapon,'static');DecisionQueueController::StoreVariable('mzID',$weapon->GetMzID());
            $enterAbilities['ds9br6ZmO2:0']($seat);$delta=GetCounterCount($weapon,'static')-$previous;
            autoCheck($bonus?($delta>=1 && $delta<=6):$delta===0,'Surgeblade adds one D6 only with class bonus');
        }
    }
}
echo 'CBL Song scaling: '.($checks-$before)." checks passed.\n";
