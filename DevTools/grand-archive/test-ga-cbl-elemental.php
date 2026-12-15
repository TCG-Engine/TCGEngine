<?php
require __DIR__.'/test-ga-cbl-equipment.php';
$elementalBefore=$checks;
foreach([1,2] as $seat) {
    foreach([0,1,2] as $protectors) foreach([1,2,5,6] as $damage) {
        spellSetup($seat);$champ=GetPlayerChampion($seat);
        for($i=0;$i<$protectors;++$i)autoField($seat,'sggls5ETpl');
        OnDealDamage(3-$seat,'PMJo2iOXhe',$champ->GetMzID(),$damage);
        autoCheck($champ->Damage===intdiv($damage,2**$protectors),'Bianca halves Spell damage rounding prevention up');
    }
    spellSetup($seat);$bianca=autoField($seat,'sggls5ETpl');$hp=$bianca->Damage;
    OnDealDamage(3-$seat,'PMJo2iOXhe',$bianca->GetMzID(),1);autoCheck($bianca->Damage===$hp+1,'Bianca does not protect itself');
    $champ=GetPlayerChampion($seat);OnDealDamage(3-$seat,'BoQUtdry1C',$champ->GetMzID(),3);autoCheck($champ->Damage===3,'Bianca does not halve non-Spell damage');
    DealUnpreventableDamage(3-$seat,'PMJo2iOXhe',$champ->GetMzID(),3);autoCheck($champ->Damage===6,'Unpreventable bypasses Bianca');
    AddTurnEffect($bianca->GetMzID(),'NO_ABILITIES');OnDealDamage(3-$seat,'PMJo2iOXhe',$champ->GetMzID(),3);autoCheck($champ->Damage===9,'Suppressed Bianca does not prevent');
    foreach([0,3,4,7,8,15] as $damage) {
        spellSetup($seat);GetPlayerChampion($seat)->Damage=$damage;$card=AddHand($seat,'xKLIYc08Ba');
        autoCheck(EvaluateReserveCostModifier($card->CardID,$seat,$card,20,null)===-intdiv($damage,4),'Exia cost uses complete groups of four damage');
    }
    spellSetup($seat);$champ=GetPlayerChampion($seat);$exia=autoField($seat,'xKLIYc08Ba');$base=ObjectCurrentPower($exia);
    AddTurnEffect($champ->GetMzID(),'PREVENT_ALL_2');OnDealDamage(3-$seat,'PMJo2iOXhe',$champ->GetMzID(),5);
    autoCheck(ObjectCurrentPower($exia)===$base+3,'Exia uses post-prevention damage');
    DealUnpreventableDamage(3-$seat,'PMJo2iOXhe',$champ->GetMzID(),2);autoCheck(ObjectCurrentPower($exia)===$base+5,'Exia accumulates unpreventable damage');
    OnDealDamage($seat,'PMJo2iOXhe',FindChampionMZ(3-$seat),2);autoCheck(ObjectCurrentPower($exia)===$base+5,'Exia ignores opposing champion damage');
    ExpireEffects();autoCheck(ObjectCurrentPower($exia)===$base,'Exia bonus expires at end of turn');
    AddTurnEffect($exia->GetMzID(),'NO_ABILITIES');OnDealDamage(3-$seat,'PMJo2iOXhe',$champ->GetMzID(),1);autoCheck(ObjectCurrentPower($exia)===$base,'Suppressed Exia does not trigger');
    spellSetup($seat);$target=GetPlayerChampion(3-$seat);autoField(3-$seat,'sggls5ETpl');
    AddField($seat,'xKLIYc08Ba',Owner:$seat,Controller:$seat);
    autoAnswer($seat,'MZCHOOSE',$target->GetMzID());autoCheck($target->Damage===2,'Exia entry is treated as a Spell by Bianca');
    spellSetup($seat);$target=GetPlayerChampion(3-$seat);AddTurnEffect($target->GetMzID(),'SPELLSHROUD');
    AddField($seat,'xKLIYc08Ba',Owner:$seat,Controller:$seat);
    $next=(new DecisionQueueController())->NextDecision($seat);autoCheck(!str_contains($next->Param,'theirField-0'),'Exia entry excludes Spellshroud');
    autoAnswer($seat,'MZCHOOSE','myField-0');autoCheck(GetPlayerChampion($seat)->Damage===4,'Exia may target own champion');
    spellSetup($seat);$source=autoField($seat,'xKLIYc08Ba');$target=GetPlayerChampion(3-$seat);
    AddEffectStack(CardID:$source->CardID,Controller:$seat,TriggerType:'ENTER',TriggerSourceUniqueID:$source->UniqueID,Counters:['activationTargets'=>json_encode(['unit'=>[GATargetIdentity($target->GetMzID())]]),'cblDeclared'=>1,'enterSourceUniqueID'=>strval($source->UniqueID)]);
    AddTurnEffect($target->GetMzID(),'SPELLSHROUD');ResolveTopOfEffectStack();autoCheck($target->Damage===0,'Spellshroud gained in response invalidates Exia target');
}
echo 'CBL Exia and Bianca: '.($checks-$elementalBefore)." additional checks passed.\n";
