<?php
require __DIR__.'/test-ga-cbl-food.php';
$finalCostBefore=$checks;
foreach([1,2] as $seat) {
    spellSetup($seat);$champ=GetPlayerChampion($seat);$champ->Status=1;
    spellDeclare('ally',[]);spellCast($seat,'kjwP9zezbf');
    OnDealDamage(3-$seat,'PMJo2iOXhe',$champ->GetMzID(),1);
    autoCheck($champ->Damage===0,'Evacuation prevents first damage');
    OnDealDamage(3-$seat,'PMJo2iOXhe',$champ->GetMzID(),3);
    autoCheck($champ->Damage===2,'Evacuation budget consumed across events');
    spellSetup($seat);$ally=autoField($seat,'BoQUtdry1C');$ally->Owner=3-$seat;
    spellDeclare('ally',[$ally->GetMzID()]);spellCast($seat,'kjwP9zezbf');
    autoCheck(in_array('BoQUtdry1C',utilityIDs(GetMemory(3-$seat)),true),'Evacuation returns stolen ally to owner memory');
    autoCheck(!in_array('PREVENT_ALL_2',GetPlayerChampion($seat)->TurnEffects,true),'Awake champion receives no prevention');
    spellSetup($seat);$dominion=autoField($seat,'Rmu53G8qja');
    $enemy=GetPlayerChampion(3-$seat);OnDealDamage($seat,'PMJo2iOXhe',$enemy->GetMzID(),4);(new DecisionQueueController())->ExecuteStaticMethods($seat,"-");
    autoCheck($enemy->Damage===0,'Dominion protects opponent objects');
    autoCheck(PendingEmpowerAmount($seat)===4,'Dominion empowers for actual prevented damage');
    autoCheck(GACBLPreventDamage(3-$seat,'PMJo2iOXhe',$dominion,1)===1,'Dominion does not protect itself');
    AddTurnEffect($dominion->GetMzID(),'NO_ABILITIES');OnDealDamage($seat,'PMJo2iOXhe',$enemy->GetMzID(),2);
    autoCheck($enemy->Damage===2,'Suppressed Dominion does not prevent');
    spellSetup($seat);$source=autoField($seat,'NUd86JMfmx');
    for($i=0;$i<8;++$i)AddDeck(3-$seat,'ddv1au7t9m');$before=autoLive(GetDeck(3-$seat));$refs=GACBLPurgingLook($seat,3-$seat);
    autoCheck(count($refs)===4,'Purging normally looks at four');
    $chosen=GetZoneObject($refs[0])->CardID;GACBLPurgingFinish($seat,3-$seat,$source->UniqueID,$refs[0],$refs);
    autoCheck(autoLive(GetDeck(3-$seat))===$before-1 && autoLive(GetZone("myTempZone"))===0,'Purging returns unchosen cards and clears private zone');
    autoCheck(in_array($chosen,utilityIDs(GetBanish(3-$seat)),true),'Purging banishes to opponent zone');
    $subject=AddHand(3-$seat,$chosen);
    autoCheck(EvaluateReserveCostModifier('NUd86JMfmx',3-$seat,$subject,0,$source)===6,'Purging taxes opponent matching names');
    autoCheck(EvaluateReserveCostModifier('NUd86JMfmx',$seat,$subject,0,$source)===0,'Purging does not tax controller');
}
echo 'CBL final costs: '.($checks-$finalCostBefore)." additional checks passed.\n";
