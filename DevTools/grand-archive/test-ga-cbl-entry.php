<?php
require __DIR__.'/test-ga-cbl-finalpair.php';
$entryBefore=$checks;
foreach([1,2] as $seat) {
    foreach([false,true] as $shroud) {
        spellSetup($seat);$target=GetPlayerChampion(3-$seat);
        if($shroud)AddTurnEffect($target->GetMzID(),'SPELLSHROUD');
        $source=AddField($seat,'KFk5PMnRLT',Owner:$seat,Controller:$seat);
        autoCheck($target->Damage===0,'Charred Reminder chooses before resolving');
        autoCheck(HasActiveMemory($source),'Charred Reminder has active memory');
        autoCheck(GetLiveEffectStackEntries()[0]->TriggerType==='ENTER','Targeted entry remains an Enter trigger');
        autoAnswer($seat,'MZCHOOSE',$shroud?'myField-0':$target->GetMzID());
        autoCheck($target->Damage===intval(!$shroud),'Charred Reminder is a Spell source and respects Spellshroud');
    }
    spellSetup($seat);$target=GetPlayerChampion(3-$seat);AddTurnEffect($target->GetMzID(),'OMNISHROUD');
    $source=AddField($seat,'KFk5PMnRLT',Owner:$seat,Controller:$seat);
    $next=(new DecisionQueueController())->NextDecision($seat);
    autoCheck(!str_contains($next->Param,'theirField-0'),'Omnishroud excluded from entry declaration');
    autoAnswer($seat,'MZCHOOSE','myField-0');autoCheck(GetPlayerChampion($seat)->Damage===1,'Own champion can be chosen');
    spellSetup($seat);$source=autoField($seat,'KFk5PMnRLT');$target=GetPlayerChampion(3-$seat);
    $event=AddEffectStack(CardID:$source->CardID,Controller:$seat,TriggerType:'ENTER',TriggerSourceUniqueID:$source->UniqueID,Counters:['activationTargets'=>json_encode(['champion'=>[GATargetIdentity($target->GetMzID())]]),'cblDeclared'=>1]);
    AddTurnEffect($target->GetMzID(),'OMNISHROUD');ResolveTopOfEffectStack();autoCheck($target->Damage===0,'New Omnishroud invalidates declared entry target');
    spellSetup($seat);$source=autoField($seat,'KFk5PMnRLT');$target=GetPlayerChampion(3-$seat);
    AddEffectStack(CardID:$source->CardID,Controller:$seat,TriggerType:'ENTER',TriggerSourceUniqueID:$source->UniqueID,Counters:['activationTargets'=>json_encode(['champion'=>[GATargetIdentity($target->GetMzID())]]),'cblDeclared'=>1]);
    $source->Remove();ResolveTopOfEffectStack();autoCheck($target->Damage===1,'Entry damage resolves after source leaves');
    spellSetup($seat);$target=autoField(3-$seat,'KFk5PMnRLT');$own=autoField($seat,'KFk5PMnRLT');
    autoCheck(in_array($target->GetMzID(),GACBLLiberoTargets($seat),true),'Libero permits opponent basic cheap phantasia');
    autoCheck(!in_array($own->GetMzID(),GACBLLiberoTargets($seat),true),'Libero excludes own phantasia');
    $libero=AddField($seat,'cQZBgtxkmm',Owner:$seat,Controller:$seat);
    autoAnswer($seat,'MZMAYCHOOSE',$target->GetMzID());autoCheck($target->removed,'Libero destroys declared phantasia');
    spellSetup($seat);$target=autoField(3-$seat,'KFk5PMnRLT');ApplyPersistentOverride($target->GetMzID(),['element'=>'ARCANE']);
    autoCheck(!in_array($target->GetMzID(),GACBLLiberoTargets($seat),true),'Libero excludes effective advanced element');
    spellSetup($seat);$target=autoField(3-$seat,'KFk5PMnRLT');$libero=AddField($seat,'cQZBgtxkmm',Owner:$seat,Controller:$seat);
    autoAnswer($seat,'MZMAYCHOOSE','-');autoCheck(!$target->removed,'Libero permits no target');
    DecisionQueueController::StoreVariable('dtrEventUID',strval($libero->UniqueID));
    $GLOBALS['grantedAbilityAbilities']['cQZBgtxkmm:0']($seat);
    (new DecisionQueueController())->ExecuteStaticMethods($seat,'-');
    autoAnswer($seat,'YESNO','YES');autoAnswer($seat,'MZMAYCHOOSE',$target->GetMzID());
    autoCheck($libero->Status===1 && $target->removed,'Libero retriggers entry with fresh declaration after rest');
}
echo 'CBL targeted entries: '.($checks-$entryBefore)." additional checks passed.\n";
