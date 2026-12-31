<?php
require __DIR__.'/test-ga-cbl-final-costs.php';
$paymentsBefore=$checks;
foreach([1,2] as $seat) {
    spellSetup($seat);$relic=autoField($seat,'4uXTAYUlqI');$other=autoField(3-$seat,'4uXTAYUlqI');$film=autoField($seat,'qCz3qp0VOw');$divine=autoField($seat,'S84TY03uxj');ApplyPersistentOverride($film->GetMzID(),['type'=>'REGALIA,ITEM']);
    autoCheck(GACBLRelicTax($film)===6,'Cocytean taxes stack from both sides');
    autoCheck(GACBLRelicTax($divine)===0,'Divine Relic is exempt');
    autoCheck(GACBLRelicTax($relic)===3,'Other Cocytean Relic is not mistakenly divine');
    autoCheck(!CanActivateAbility($seat,$film->GetMzID(),0),'Tax blocks otherwise free activation');
    AddTurnEffect($other->GetMzID(),'NO_ABILITIES');
    for($i=0;$i<3;++$i)AddHand($seat,'ddv1au7t9m');
    autoCheck(CanActivateAbility($seat,$film->GetMzID(),0),'Three cards pay one Cocytean tax');
    ActivateAbility($seat,$film->GetMzID(),0);autoAnswer($seat,'MZCHOOSE',FindChampionMZ($seat));
    for($i=0;$i<3;++$i)autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
    autoCheck(autoLive(GetMemory($seat))===3 && $film->Status===1,'Tax is paid on custom declared ability path');
    autoCheck(!CanActivateAbility($seat,$film->GetMzID(),1),'Tax combines with printed three reserve cost');
    for($i=0;$i<5;++$i)AddHand($seat,'ddv1au7t9m');
    autoCheck(!CanActivateAbility($seat,$film->GetMzID(),1),'Five cannot cover base three plus tax three');AddHand($seat,'ddv1au7t9m');
    autoCheck(CanActivateAbility($seat,$film->GetMzID(),1),'Six covers both costs');
    spellSetup($seat);$relic=autoField($seat,'4uXTAYUlqI');ActivateAbility($seat,$relic->GetMzID(),0);
    autoCheck(in_array('4uXTAYUlqI',utilityIDs(GetBanish($seat)),true),'Cocytean destroys itself with rest cost');
    spellSetup($seat);$lucan=autoField($seat,'y1LIFjBPc3');$champ=GetPlayerChampion($seat);AddCounters($seat,$champ->GetMzID(),'static',3);
    $arcane=AddHand($seat,'tyj2s3572j');$normal=AddHand($seat,'ddv1au7t9m');
    autoCheck(GACBLLucanCount($seat,$arcane)===3,'Lucan counts every static counter');
    autoCheck(GACBLLucanCount($seat,$normal)===0 && GACBLLucanCount($seat)===0,'Lucan does not leak to other payments');
    DecisionQueueController::StoreVariable('cblArcaneReserveCard','tyj2s3572j');
    for($i=0;$i<3;++$i) {
        $customDQHandlers['ReserveCard']($seat,[],'-');(new DecisionQueueController())->ExecuteStaticMethods($seat,'-');
        autoAnswer($seat,'MZMODAL','0');autoAnswer($seat,'MZCHOOSE',$champ->GetMzID());
    }
    autoCheck(GetCounterCount($champ,'static')===0 && autoLive(GetMemory($seat))===0,'Lucan reuses object for three counter payments without resting');
    $customDQHandlers['EffectStackOpportunity']($seat,[],'-');
    autoCheck(DecisionQueueController::GetVariable('cblArcaneReserveCard')===null,'Payment context ends before responses');
    spellSetup($seat,3,'WARRIOR');$arcane=autoField($seat,'blqryebvwj');$otherLucan=autoField(3-$seat,'y1LIFjBPc3');
    $lucan=AddField($seat,'y1LIFjBPc3',Owner:$seat,Controller:$seat);
    autoCheck(GetCounterCount($arcane,'static')===1 && GetCounterCount($lucan,'static')===0 && GetCounterCount($otherLucan,'static')===0,'Lucan Enter adds counters only to other controlled arcane objects');
    spellSetup($seat);$champ=GetPlayerChampion($seat);$champ->CardID='pNiyaGlIe7';$champ->Counters=[];$champ->Status=1;$champ->TurnEffects=[];
    AddMaterial($seat,'DpHDGaX2Pn');AddMemory($seat,'ddv1au7t9m');autoField($seat,'9WQZUGyMDr');
    autoCheck(empty(GACBLCondenseChoices($seat)),'Condense cannot use ordinary or active memory');
    AddGraveyard($seat,'aIbBhTilEN');autoCheck(GACBLCondenseChoices($seat)===['myMaterial-0'],'Condense allows legal champion with floating memory');
    spellCast($seat,'K0zdiIzQ4L');autoAnswer($seat,'MZCHOOSE','myMaterial-0');autoAnswer($seat,'MZMULTICHOOSE','myGraveyard-0');
    autoCheck(GetPlayerChampion($seat)->CardID==='DpHDGaX2Pn' && autoLive(GetMemory($seat))===1,'Condense materializes and preserves ordinary memory');
    autoCheck(in_array('aIbBhTilEN',utilityIDs(GetBanish($seat)),true),'Condense banishes floating payment');
    autoCheck(GlobalEffectCount($seat,'CBL_CONDENSE_WAKE')===1,'Condense arms next level-up after its materialization');
    GACBLCondenseLevel($seat);(new DecisionQueueController())->ExecuteStaticMethods($seat,'-');
    autoCheck(GetPlayerChampion($seat)->Status===2 && GlobalEffectCount($seat,'CBL_CONDENSE_WAKE')===0,'Next level-up wakes champion and consumes delay');
    spellSetup($seat);$wayfinder=autoField($seat,'gzJ0m8vc3v');$trial=autoField($seat,'jmaPje9XgG');AddHand($seat,'jmaPje9XgG');
    ActivateAbility($seat,$wayfinder->GetMzID(),0);autoAnswer($seat,'MZCHOOSE','myHand-0');autoAnswer($seat,'MZCHOOSE',$trial->GetMzID());
    autoCheck($wayfinder->Status===1 && GetCounterCount($trial,'training')===1 && autoLive(GetHand($seat))===1,'Wayfinder rests discards trains and draws');
    spellSetup($seat);$mat=AddMaterial($seat,'gzJ0m8vc3v');for($i=0;$i<3;++$i)AddHand($seat,'ddv1au7t9m');
    autoCheck(!GACBLTrialMaterialPermission($seat,$mat),'Wayfinder requires Trial in play');autoField($seat,'jmaPje9XgG');
    autoCheck(GACBLTrialMaterialPermission($seat,$mat),'Wayfinder material permission checks Trial and payment');
    GACBLActivateTrialMaterial($seat,'myMaterial-0');for($i=0;$i<3;++$i)autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
    autoCheck(count(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID==='gzJ0m8vc3v'))===1 && autoLive(GetMemory($seat))===3,'Wayfinder activates from material after paying three');
}
echo 'CBL payment mechanics: '.($checks-$paymentsBefore)." additional checks passed.\n";
