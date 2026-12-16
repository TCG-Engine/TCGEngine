<?php
require __DIR__.'/test-ga-cbl-name-counter.php';
$combatExtraBefore=$checks;
foreach([1,2] as $seat) {
    foreach([0,1,2,3] as $count) {
        spellSetup($seat,3,'WARRIOR');$champ=GetPlayerChampion($seat);$champ->Status=1;
        for($i=0;$i<3;++$i)AddGraveyard($seat,'h48CEGOqKY');
        DecisionQueueController::StoreVariable('HitCombatAttackerUniqueID',strval($champ->UniqueID));
        $GLOBALS['onHitAbilities']['18Xj52f2Ur:0']($seat);
        $selection=$count===0?'-':implode('&',array_map(fn($i)=>'myGraveyard-'.$i,range(0,$count-1)));
        autoAnswer($seat,'MZMULTICHOOSE',$selection);
        autoCheck(autoLive(GetBanish($seat))===$count,'Leviathan banishes chosen floating memories');
        autoCheck($champ->Status===($count>=1?2:1),'Leviathan first threshold wakes attacker');
        autoCheck(autoLive(GetHand($seat))===($count>=2?2:0),'Leviathan second threshold draws two');
        autoCheck(in_array('DTR_NEXT_ATTACK_POWER_6',$champ->TurnEffects,true)===($count===3),'Leviathan third threshold buffs next attack');
    }
    spellSetup($seat);$attacker=autoField($seat,'JHBnC6PVkC');$ally=autoField(3-$seat,'BoQUtdry1C');
    $base=CardPower($attacker->CardID);StoreCombatAttackerState($attacker->GetMzID(),$seat);StoreCombatTargetState($ally->GetMzID(),$seat);
    autoCheck(ObjectCurrentPower($attacker)===$base+2,'Executioner power increases against ally');
    StoreCombatTargetState(FindChampionMZ(3-$seat),$seat);autoCheck(ObjectCurrentPower($attacker)===$base,'Executioner no power increase against champion');
    ClearCombatAttackerState();autoCheck(ObjectCurrentPower($attacker)===$base,'Executioner no power increase outside combat');
    $target=GetPlayerChampion(3-$seat);QueueKillTriggeredAbility($seat,'JHBnC6PVkC',$attacker->GetMzID());
    autoCheck($target->Damage===0,'Executioner declares target before kill damage');
    autoAnswer($seat,'MZCHOOSE',$target->GetMzID());autoCheck($target->Damage===2,'Executioner resolves declared champion damage');
    spellSetup($seat);$attacker=autoField($seat,'JHBnC6PVkC');$target=GetPlayerChampion(3-$seat);
    $event=AddEffectStack(CardID:$attacker->CardID,Controller:$seat,TriggerType:'ON_KILL',Counters:['activationTargets'=>json_encode(['champion'=>[GATargetIdentity($target->GetMzID())]]),'cblDeclared'=>1]);
    AddTurnEffect($target->GetMzID(),'OMNISHROUD');ResolveTopOfEffectStack();autoCheck($target->Damage===0,'Executioner rechecks target legality at resolution');
}
echo 'CBL additional combat cards: '.($checks-$combatExtraBefore)." additional checks passed.\n";
