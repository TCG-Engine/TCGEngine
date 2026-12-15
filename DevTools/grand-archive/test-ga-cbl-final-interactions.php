<?php
require __DIR__.'/test-ga-cbl-payment-mechanics.php';
$interactionsBefore=$checks;
foreach([1,2] as $seat) {
    foreach([0,3] as $resources) foreach([false,true] as $pay) {
        spellSetup($seat);GetPlayerChampion($seat)->CardID='x9sSpjpP3G';$sword=autoField($seat,'b0qlk9j6le');
        $enemy=autoField(3-$seat,'BoQUtdry1C');
        $spell=AddEffectStack(CardID:'PMJo2iOXhe',Controller:3-$seat,Counters:['activationTargets'=>json_encode(['unit'=>[GATargetIdentity(FindChampionMZ($seat))]])]);
        $ref='EffectStack-'.$spell->mzIndex;
        autoCheck(in_array($ref,GACBLClashTargets($seat),true),'Clash accepts Spell targeting controlled unit');
        $spell->Counters['activationTargets']=json_encode(['unit'=>[GATargetIdentity($enemy->GetMzID())]]);
        autoCheck(empty(GACBLClashTargets($seat)),'Clash excludes Spell targeting opposing unit');
        $spell->Counters['activationTargets']=json_encode(['unit'=>[GATargetIdentity(FindChampionMZ($seat))]]);
        $swordIdentity=GATargetIdentity($sword->GetMzID());$swordIdentity['isTarget']=false;
        DecisionQueueController::StoreVariable('activationTargets',json_encode(['spell'=>[GATargetIdentity($ref)],'sword'=>[$swordIdentity]]));
        for($i=0;$i<$resources;++$i)AddHand(3-$seat,'ddv1au7t9m');
        DecisionQueueController::StoreVariable('ResolvingEffectStack','YES');
        $GLOBALS['declaredCardResolutionAbilities']['LbJw8635LV:0']($seat);
        if($resources>=3) {
            autoAnswer(3-$seat,'MZMODAL',$pay?'0':'1');
            if($pay)autoAnswer(3-$seat,'MZMULTICHOOSE','myHand-0&myHand-1&myHand-2');
        }
        autoCheck(GetCounterCount($sword,'buff')===($resources>=3&&$pay?0:3),'Clash buffs Sword only on successful negation');
        autoCheck(autoLive(GetMemory(3-$seat))===($resources>=3&&$pay?3:0),'Clash charges defending controller exactly three');
    }
    spellSetup($seat);GetPlayerChampion($seat)->CardID='x9sSpjpP3G';$sword=autoField($seat,'b0qlk9j6le');AddTurnEffect($sword->GetMzID(),'OMNISHROUD');
    $spell=AddEffectStack(CardID:'PMJo2iOXhe',Controller:3-$seat,Counters:['activationTargets'=>json_encode(['unit'=>[GATargetIdentity(FindChampionMZ($seat))]])]);
    $id=GATargetIdentity('EffectStack-'.$spell->mzIndex);AddHand($seat,'LbJw8635LV');AddHand($seat,'ddv1au7t9m');
    ActivateCard($seat,'myHand-0',false);autoAnswer($seat,'MZCHOOSE',$sword->GetMzID());autoAnswer($seat,'MZCHOOSE',GATargetReference($id));
    autoCheck($sword->Status===1,'Clash pays Sword rest before responses despite omnishroud');autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
    autoCheck(autoLive(GetMemory($seat))===1 && GetCounterCount($sword,'buff')===3,'Clash live activation pays reserve and resolves');
    foreach([false,true] as $rest) {
        spellSetup($seat,3,'WARRIOR');GetPlayerChampion($seat)->Subcards=['pNiyaGlIe7'];AddHand($seat,'kjwP9zezbf');
        if(!$rest){AddHand($seat,'ddv1au7t9m');AddHand($seat,'ddv1au7t9m');}
        ActivateCard($seat,'myHand-0',false);autoAnswer($seat,'MZMODAL',$rest?'0':'1');
        if(!$rest)for($i=0;$i<2;++$i)autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
        autoCheck(GetPlayerChampion($seat)->Status===($rest?1:2),'Evacuation offers optional champion rest');
        autoCheck(autoLive(GetMemory($seat))===($rest?0:2),'Evacuation rest pays two reserve');
    }
    spellSetup($seat);$lucan=autoField($seat,'y1LIFjBPc3');$champ=GetPlayerChampion($seat);$champ->CardID='x9sSpjpP3G';AddCounters($seat,$champ->GetMzID(),'static',2);
    AddHand($seat,'blqryebvwj');autoCheck(!ActivationAffordabilityRefused($seat,GetHand($seat)[0],false),'Lucan affordability accepts no other hand cards');
    ActivateCard($seat,'myHand-0',false);
    for($i=0;$i<2;++$i){autoAnswer($seat,'MZMODAL','0');autoAnswer($seat,'MZCHOOSE',$champ->GetMzID());}
    autoCheck(GetCounterCount($champ,'static')===0 && autoLive(GetMemory($seat))===0,'Live arcane activation pays with static counters');
    autoCheck(DecisionQueueController::GetVariable('cblArcaneReserveCard')===null,'Lucan context cannot subsidize later unrelated costs');
    spellSetup($seat);$history=['CardActivated'=>[$seat=>['NUd86JMfmx'=>2,'t91W06HOqY'=>1,'ddv1au7t9m'=>5]]];SetMacroGameIndex(json_encode($history));
    AddGlobalEffects($seat,'AENEAN_PROGRESSION_RESOLVED');
    foreach(['NUd86JMfmx','t91W06HOqY'] as $id) {
        $subject=AddHand($seat,$id);
        autoCheck(ApplyGeneratedReserveLikeCostModifiers($seat,$subject,0,'activate')===6,'Progression counts both cards once from persistent resolutions');
    }
    ExpireEffects();autoCheck(GACBLProgressionCost($seat,'NUd86JMfmx')===6,'Progression survives turn expiration');
    autoCheck(GACBLProgressionCost(3-$seat,'NUd86JMfmx')===0,'Progression is controller-specific');
    spellSetup($seat);autoField($seat,'3DCP7WmBpx');$purging=autoField($seat,'NUd86JMfmx');
    for($i=0;$i<7;++$i)AddDeck(3-$seat,'ddv1au7t9m');$refs=GACBLPurgingLook($seat,3-$seat);
    autoCheck(count($refs)===7,'Elysian permits looking at the entire opponent deck');
    GACBLPurgingFinish($seat,3-$seat,$purging->UniqueID,$refs[0],$refs);
    spellSetup($seat);$dominion=autoField($seat,'Rmu53G8qja');GADTRQueueEvent($dominion,'BeginRecollection');
    autoCheck(FindFieldMzByUniqueID($dominion->UniqueID)==='','Dominion sacrifices at own recollection trigger');
    spellSetup($seat);autoField($seat,'Rmu53G8qja');$champ=GetPlayerChampion($seat);DealUnpreventableDamage(3-$seat,'PMJo2iOXhe',$champ->GetMzID(),2);
    autoCheck($champ->Damage===2 && PendingEmpowerAmount($seat)===0,'Dominion cannot prevent unpreventable damage or empower from it');
}
echo 'CBL final interactions: '.($checks-$interactionsBefore)." additional checks passed.\n";
