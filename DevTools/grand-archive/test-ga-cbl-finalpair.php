<?php
require __DIR__.'/test-ga-cbl-performers.php';
$pairBefore=$checks;
function pairLiveHand(){return array_values(array_filter(ZoneSearch('myHand'),fn($ref)=>!GetZoneObject($ref)->removed));}
foreach([1,2] as $seat) {
    foreach([false,true] as $enabled) foreach([false,true] as $ignore) {
        if(!$enabled && !$ignore)continue;
        spellSetup($seat);GetPlayerChampion($seat)->CardID='LMyKyVC2O9';GetPlayerChampion($seat)->Subcards=$enabled?['tDyrK0RjKr']:[];
        $source=AddHand($seat,'0ifIOJTTQE');for($i=0;$i<4;++$i)AddHand($seat,'ddv1au7t9m');
        autoCheck(CanPlayerUseCardElement($seat,$source->CardID,false,false,true),'Premonition may bypass Arcane requirement');
        autoCheck(CalculateActivationReserveCost($seat,$source,true)===($enabled?2:4),'Premonition previews cheapest legal cost');
        autoCheck(ActionMap('myHand-0')==='PLAY','Premonition starts real activation');
        if($enabled)autoAnswer($seat,'MZMODAL',$ignore?'1':'0');
        $cost=$ignore?4:2;
        for($i=0;$i<$cost;++$i)autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
        autoCheck(autoLive(GetMemory($seat))===$cost+1,'Premonition pays chosen cost and draws into memory');
        autoCheck(utilityIDs(GetBanish($seat))===['0ifIOJTTQE'],'Premonition banishes its resolving copy');
        autoCheck(autoLive(GetHand($seat))===4-$cost,'Premonition reserves exactly chosen cost');
    }
    foreach([false,true] as $bonus) foreach([false,true] as $blockedDraw) {
        spellSetup($seat,3,$bonus?'WARRIOR':'NONE');for($i=0;$i<3;++$i)AddDeck(3-$seat,'ddv1au7t9m');
        $attacker=autoField($seat,'zFsRldAPsO');$defender=GetPlayerChampion(3-$seat);$base=GetTotalAttackPower($attacker,$seat);
        if($blockedDraw)AddGlobalEffects(3-$seat,'ri955ygd5v_NO_DRAW');
        StoreCombatAttackerState($attacker->GetMzID(),$seat);StoreCombatTargetState($defender->GetMzID(),$seat);
        OnAttackTrigger($seat,$attacker->GetMzID());
        autoCheck(autoLive(GetMemory(3-$seat))===intval($bonus&&!$blockedDraw),'Ravager draws for defender controller only with class bonus');
        autoCheck(GetTotalAttackPower($attacker,$seat)===$base+($bonus&&!$blockedDraw?3:0),'Ravager bonus requires actual draw');
        ClearCombatAttackerState();autoCheck(GetTotalAttackPower($attacker,$seat)===$base,'Ravager bonus lasts only that attack');
    }
    spellSetup($seat);$target=GetPlayerChampion($seat);AddTurnEffect($target->GetMzID(),'CBL_DISTANT_PREVENT_4');$source=AddHand(3-$seat,'PMJo2iOXhe');
    OnDealDamage(3-$seat,$source->GetMzID(),$target->GetMzID(),2);autoCheck($target->Damage===2,'Deflect tolerates non-field damage sources without treating them as distant');
    spellSetup($seat);GetPlayerChampion($seat)->Subcards=['tDyrK0RjKr'];
    AddGraveyard($seat,'6xrqJvMjHX');AddGraveyard($seat,'6xrqJvMjHX');for($i=0;$i<6;++$i)AddHand($seat,'ddv1au7t9m');
    autoCheck(ActionMap('myGraveyard-0')==='PLAY','Nostalgia can actually Ephemerate');
    for($i=0;$i<6;++$i)autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
    autoCheck(autoLive(GetBanish($seat))===1 && in_array('6xrqJvMjHX',utilityIDs(GetDeck($seat)),true),'Ephemerated Nostalgia banishes itself and recycles older copy');
    spellSetup($seat);autoField($seat,'9w0ejcyuvu');AddSong($seat,'REWb9iR49h',FaceUp:1);AddHand($seat,'hfIIFxwfct');
    DecisionQueueController::StoreVariable('peerDepthsIgnoreElement','YES');ActivateCard($seat,'myHand-0',true);
    autoAnswer($seat,'MZMULTICHOOSE',implode('&',pairLiveHand()));
    autoCheck(autoLive(GetHand($seat))===0,'Ballad actual activation discards its drawn card');
}
echo 'CBL final pair and activation edges: '.($checks-$pairBefore)." additional checks passed.\n";
