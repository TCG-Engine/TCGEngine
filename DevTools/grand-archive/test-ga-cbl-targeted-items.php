<?php
require __DIR__.'/test-ga-cbl-phase.php';
$targetedBefore=$checks;
foreach([1,2] as $seat) {
    spellSetup($seat);$source=autoField($seat,'bF6ZlKj0Hn');$source->Status=1;$target=GetPlayerChampion($seat);
    ActivateAbility($seat,$source->GetMzID(),0);autoCheck(!$source->removed,'Stratus waits for target before paying cost');
    autoAnswer($seat,'MZCHOOSE',$target->GetMzID());
    autoCheck(in_array('bF6ZlKj0Hn',utilityIDs(GetBanish($seat)),true),'Stratus banishes as cost without resting');
    foreach([3,3,1,0] as $amount)DealDamage(3-$seat,'k7Lc23hZnf',$target->GetMzID(),$amount);
    autoCheck($target->Damage===4,'Stratus prevents one from every damage instance');
    AddTurnEffect($target->GetMzID(),'CBL_STRATUS');DealDamage(3-$seat,'k7Lc23hZnf',$target->GetMzID(),3);
    autoCheck($target->Damage===5,'Two Stratus effects prevent two per instance');
    DealUnpreventableDamage(3-$seat,'k7Lc23hZnf',$target->GetMzID(),3);autoCheck($target->Damage===8,'Stratus respects unpreventable damage');
    ExpireEffects();DealDamage(3-$seat,'k7Lc23hZnf',$target->GetMzID(),3);autoCheck($target->Damage===11,'Stratus expires');
    spellSetup($seat);$source=autoField($seat,'qCz3qp0VOw');$target=autoField(3-$seat,'3DCP7WmBpx');
    ActivateAbility($seat,$source->GetMzID(),0);autoAnswer($seat,'MZCHOOSE',$target->GetMzID());
    autoCheck($source->Status===1 && !HasStealth($target),'FilmTech rests and removes stealth');
    AddTurnEffect($target->GetMzID(),'STEALTH');autoCheck(!HasStealth($target),'FilmTech stops gaining stealth');
    autoCheck(!CanActivateAbility($seat,$source->GetMzID(),0),'Rested FilmTech cannot use rest ability');
    for($i=0;$i<3;++$i)AddHand($seat,'ddv1au7t9m');
    ActivateAbility($seat,$source->GetMzID(),1);for($i=0;$i<3;++$i)autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
    autoCheck(in_array('qCz3qp0VOw',utilityIDs(GetGraveyard($seat)),true) && autoLive(GetMemory($seat))===4,'FilmTech second ability sacrifices and pays three to draw memory');
    ExpireEffects(false);autoCheck(HasStealth($target),'FilmTech stealth restriction expires');
    foreach([0,4] as $resources) foreach([false,true] as $pay) {
        spellSetup($seat);DecisionQueueController::StoreVariable('ResolvingEffectStack','YES');
        AddDeck(3-$seat,'ddv1au7t9m');$source=AddField(3-$seat,'sCTRBfADXs',Owner:3-$seat,Controller:3-$seat);$event=GetLiveEffectStackEntries()[0];
        $ref='EffectStack-'.$event->mzIndex;autoCheck(in_array($ref,GACBLNonChampionEnterTargets(),true),'Stifle accepts nonchampion Enter');
        for($i=0;$i<$resources;++$i)AddHand(3-$seat,'ddv1au7t9m');
        $grave=autoLive(GetGraveyard(3-$seat));spellDeclare('trigger',[$ref]);
        $GLOBALS['declaredCardResolutionAbilities']['WRxi4EPXkd:0']($seat);
        if($resources>=4) {
            autoAnswer(3-$seat,'YESNO',$pay?'YES':'NO');
            if($pay)autoAnswer(3-$seat,'MZMULTICHOOSE','myHand-0&myHand-1&myHand-2&myHand-3');
        }
        autoCheck(!$source->removed,'Stifle leaves source permanent in play');
        autoCheck(autoLive(GetGraveyard(3-$seat))===$grave,'Negating trigger creates no duplicate source card');
        autoCheck(autoLive(GetMemory(3-$seat))===($resources>=4 && $pay?5:0),'Stifle permits Enter resolution only after four reserve paid');
    }
    spellSetup($seat);$champ=GetPlayerChampion(3-$seat);$event=AddEffectStack(CardID:$champ->CardID,Controller:3-$seat,TriggerType:'ENTER',TriggerSourceUniqueID:$champ->UniqueID);
    autoCheck(empty(GACBLNonChampionEnterTargets()),'Stifle excludes champion Enter');
}
echo 'CBL targeted items and Stifle: '.($checks-$targetedBefore)." additional checks passed.\n";
