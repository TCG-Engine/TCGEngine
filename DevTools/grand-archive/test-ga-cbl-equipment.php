<?php
require __DIR__.'/test-ga-cbl-entry.php';
$equipmentBefore=$checks;
foreach([1,2] as $seat) {
    foreach([false,true] as $bonus) foreach([6,7] as $influence) {
        spellSetup($seat,3,$bonus?'WARRIOR':'NONE');
        for($i=0;$i<$influence;++$i)AddHand($seat,'ddv1au7t9m');
        $obj=AddField($seat,'4dxbX5o6Cq',Owner:$seat,Controller:$seat);
        autoCheck(GetCounterCount($obj,'static')===2,'Necklace enters with two static counters regardless of bonus');
        autoCheck(autoLive(GetHand($seat))===$influence+intval($bonus&&$influence<=6),'Necklace draws only at qualifying influence and class bonus');
        autoClear();QueueEnterTriggeredAbility($seat,$obj->GetMzID());
        autoCheck(GetCounterCount($obj,'static')===2,'Retriggering enter does not replenish Necklace counters');
    }
    spellSetup($seat);$host=autoField($seat,'BoQUtdry1C');$base=GetRangedValue($host);
    $pistol=AddField($seat,'sCTRBfADXs',Owner:$seat,Controller:$seat);autoCheck(autoLive(GetMemory($seat))===1,'Pistol draws into memory on entry');
    CreateAllyLink($seat,$pistol->GetMzID(),$host->GetMzID());autoCheck(GetRangedValue($host)===$base+1,'Pistol grants linked ranged');
    $second=autoLink($seat,'sCTRBfADXs',$host);autoCheck(GetRangedValue($host)===$base+2,'Pistol ranged stacks');
    AddTurnEffect($pistol->GetMzID(),'NO_ABILITIES');autoCheck(GetRangedValue($host)===$base+1,'Suppressed Pistol stops granting ranged');
    $second->Remove();autoCheck(GetRangedValue($host)===$base,'Departed Pistol stops granting ranged');
    foreach([false,true] as $bonus) foreach([14,15,16] as $damage) {
        spellSetup($seat,3,$bonus?CardClasses('3xJ0Nfvr5s'):'NONE');GetPlayerChampion($seat)->Damage=$damage;
        $deck=&GetDeck($seat);$deck=[];AddDeck($seat,'ddv1au7t9m');AddDeck($seat,'xrlWgZbwos');
        $obj=AddField($seat,'3xJ0Nfvr5s',Owner:$seat,Controller:$seat);
        autoCheck(HasElysianAura($obj),'Pericardium has Elysian Aura');
        autoCheck(autoLive(GetHand($seat))===intval($bonus&&$damage===14),'Pericardium scavenges only at 14 or less');
        autoCheck(GetPlayerChampion($seat)->Damage===$damage-($bonus&&$damage>=16?7:0),'Pericardium recovers only at 16 or more');
        autoCheck(PendingEmpowerAmount($seat)===($bonus&&$damage===15?7:0),'Pericardium empowers only at exactly 15');
        $card=AddHand($seat,'xrlWgZbwos');
        $effects=array_values(array_filter(GetGlobalEffects($seat),fn($o)=>!$o->removed && $o->CardID==='3xJ0Nfvr5s'));
        autoCheck(count($effects)===intval($bonus&&$damage===15),'Pericardium creates discount only at 15');
        if($effects) {
            $effect=clone $effects[0];$effect->_sourceZone='GlobalEffects';$effect->Controller=$seat;
            autoCheck(EvaluateReserveCostModifier('3xJ0Nfvr5s',$seat,$card,8,$effect)===-2,'Pericardium discounts Aenean Spell');
            autoCheck(EvaluateReserveCostModifier('3xJ0Nfvr5s',$seat,AddHand($seat,'PMJo2iOXhe'),8,$effect)===0,'Pericardium does not discount other Spells');
        }
        AddTurnEffect($obj->GetMzID(),'NO_ABILITIES');autoCheck(!HasElysianAura($obj),'Pericardium Aura can be suppressed');
    }
}
echo 'CBL equipment and Pericardium: '.($checks-$equipmentBefore)." additional checks passed.\n";
