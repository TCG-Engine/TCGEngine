<?php
require __DIR__.'/test-ga-cbl-targeted-items.php';
$markedBefore=$checks;
foreach([1,2] as $seat) {
    foreach([false,true] as $bonus) {
        spellSetup($seat,3,$bonus?'RANGER':'NONE');$target=autoField(3-$seat,'3DCP7WmBpx');
        $lapith=AddField($seat,'1IYQ1QA1yB',Owner:$seat,Controller:$seat);
        if($bonus)autoAnswer($seat,'MZCHOOSE',$target->GetMzID());
        autoCheck(!empty($target->Counters['dtrMarked'])===$bonus,'Lapith marks only with class bonus');
        autoCheck(HasStealth($target)===!$bonus,'Lapith removes marked unit stealth');
        AddTurnEffect($target->GetMzID(),'STEALTH');autoCheck(HasStealth($target)===!$bonus,'Lapith prevents gaining stealth');
        DoAllyDestroyed(3-$seat,$target->GetMzID());
        autoCheck(autoLive(GetMemory($seat))===intval($bonus),'Lapith grants off-turn death memory draw to turn player');
    }
    spellSetup($seat,3,'RANGER');$lapith=autoField($seat,'1IYQ1QA1yB');$target=autoField($seat,'3DCP7WmBpx');GADTRMark($target->GetMzID());
    DoAllyDestroyed($seat,$target->GetMzID());autoCheck(autoLive(GetMemory($seat))===0,'Lapith no death draw on own turn');
    spellSetup($seat,3,'RANGER');$lapith=autoField($seat,'1IYQ1QA1yB');$target=autoField(3-$seat,'3DCP7WmBpx');GADTRMark($target->GetMzID());
    AddTurnEffect($lapith->GetMzID(),'NO_ABILITIES');autoCheck(HasStealth($target),'Suppressing Lapith restores stealth');
    foreach([false,true] as $enemyDamage) {
        spellSetup($seat,3,'RANGER');$target=GetPlayerChampion(3-$seat);$beneficiary=$enemyDamage?3-$seat:$seat;
        $champ=GetPlayerChampion($beneficiary);$champ->Damage=10;
        if($enemyDamage)for($i=0;$i<10;++$i)AddDeck($beneficiary,'ddv1au7t9m');
        $mark=AddField($seat,'VYoRPY5LMm',Owner:$seat,Controller:$seat);autoAnswer($seat,'MZCHOOSE',$target->GetMzID());
        $attacker=autoField($beneficiary,'BoQUtdry1C');$damageBefore=$champ->Damage;
        DealDamage($beneficiary,$attacker->GetMzID(),$target->GetMzID(),1);
        autoAnswer($beneficiary,'MZREARRANGE','Top=ddv1au7t9m,ddv1au7t9m;Bottom=');
        autoCheck($champ->Damage===$damageBefore+intval($enemyDamage)-2,'Mole rewards damage source controller');
        DealDamage($beneficiary,$attacker->GetMzID(),$target->GetMzID(),1);
        autoCheck(empty(GetDecisionQueue($beneficiary)),'Mole same source triggers only once each turn');
        $other=autoField($beneficiary,'BoQUtdry1C');DealDamage($beneficiary,$other->GetMzID(),$target->GetMzID(),1);
        autoAnswer($beneficiary,'MZREARRANGE','Top=ddv1au7t9m,ddv1au7t9m;Bottom=');
        autoCheck(empty(GetDecisionQueue($beneficiary)),'Mole different source triggers independently');
        GADTRBeginTurn(3-$seat);$third=autoField($beneficiary,'BoQUtdry1C');DealDamage($beneficiary,$third->GetMzID(),$target->GetMzID(),1);
        autoCheck(empty(GetDecisionQueue($beneficiary)),'Mole stops after mark expires');
    }
}
echo 'CBL marked-unit support: '.($checks-$markedBefore)." additional checks passed.\n";
