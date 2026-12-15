<?php
require __DIR__.'/test-ga-cbl-marked.php';
$nameCounterBefore=$checks;
foreach([1,2] as $seat) {
    foreach([0,1,2,3,7,8,9,15] as $count) {
        spellSetup($seat);$target=GetPlayerChampion(3-$seat);$target->Counters['training']=$count;$target->Counters['cblInternal']=20;$target->Damage=3;
        spellDeclare('champion',[$target->GetMzID()]);$GLOBALS['declaredCardResolutionAbilities']['sF079QJI40:0']($seat);
        if($count>0)autoAnswer($seat,'MZMODAL','0');
        autoCheck(GetCounterCount($target,'training')===$count-min(4,intdiv($count+1,2)),'Divulgence rounds up and caps removal at four');
        autoCheck($target->Damage===3 && $target->Counters['cblInternal']===20,'Divulgence leaves damage and engine metadata unchanged');
    }
    foreach([false,true] as $match) {
        spellSetup($seat);AddMemory(3-$seat,'NDdFzKqwsu');AddMemory(3-$seat,'NDdFzKqwsu');AddMemory(3-$seat,'k7Lc23hZnf');
        DecisionQueueController::StoreVariable('activationTargets',json_encode(['opponent'=>[['zone'=>'Player','seat'=>3-$seat,'uid'=>-1*(3-$seat)]]]));$GLOBALS['declaredCardResolutionAbilities']['h48CEGOqKY:0']($seat);
        autoAnswer($seat,'NAMECARD',CardName($match?'NDdFzKqwsu':'ddv1au7t9m'));
        if($match)autoAnswer(3-$seat,'MZCHOOSE','myMemory-1');
        autoCheck(autoLive(GetMemory(3-$seat))===($match?2:3),'Extraction discards exactly one matching memory card');
        autoCheck(autoLive(GetGraveyard(3-$seat))===intval($match),'Extraction discard goes to opponent graveyard');
        autoCheck(autoLive(GetMemory($seat))===0,'Extraction never affects caster memory');
    }
    autoCheck(!GACBLBasicNameValid(CardName('xKLIYc08Ba')),'Extraction rejects advanced element names');
}
echo 'CBL names and counters: '.($checks-$nameCounterBefore)." additional checks passed.\n";
