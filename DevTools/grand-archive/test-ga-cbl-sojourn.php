<?php
require __DIR__.'/test-ga-cbl-charon.php';
$sojournBefore=$checks;
foreach([1,2] as $seat) {
    foreach([false,true] as $elysian) foreach([false,true] as $own) foreach(['k7Lc23hZnf','ddv1au7t9m'] as $card) {
        spellSetup($seat);$source=autoField($seat,'eCDeb9da5k');
        if($elysian)autoField($seat,'3DCP7WmBpx');
        autoCheck(HasOmnishroud($source),'Sojourn has printed omnishroud');
        DispatchMacroListeners('CardActivationDeclared',$own?$seat:3-$seat,['cardID'=>$card,'type'=>'ACTION','element'=>'WATER','targets'=>'{}'],['Field','GlobalEffects']);
        autoCheck(GetCounterCount($source,'training')===intval($elysian&&$own&&$card==='k7Lc23hZnf'),'Sojourn checks own Aenean Spell and Elysian condition');
    }
    foreach([false,true] as $dante) foreach([2,3,4] as $training) foreach([1,2] as $reserve) {
        spellSetup($seat);$champ=GetPlayerChampion($seat);$champ->Damage=10;if($dante)$champ->CardID='4FtNBFaOJp';
        $source=autoField($seat,'eCDeb9da5k');$source->Counters['training']=$training;$source->Status=1;
        for($i=0;$i<$reserve;++$i)AddHand($seat,'ddv1au7t9m');
        $legal=$dante&&$training>=3&&$reserve>=2;
        autoCheck(CanActivateAbility($seat,$source->GetMzID(),0)===$legal,'Sojourn requires Dante, three counters and two reserve');
        if(!$legal)continue;
        ActivateAbility($seat,$source->GetMzID(),0);
        autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
        autoCheck(in_array('eCDeb9da5k',utilityIDs(GetGraveyard($seat)),true),'Sojourn sacrifices as cost');
        autoCheck(PendingEmpowerAmount($seat)===6 && $champ->Damage===4,'Sojourn empowers six and recovers six');
        autoCheck(autoLive(GetMemory($seat))===2,'Sojourn pays exact reserve cost');
    }
    spellSetup($seat);$source=autoField($seat,'eCDeb9da5k');autoField($seat,'3DCP7WmBpx');AddTurnEffect($source->GetMzID(),'NO_ABILITIES');
    DispatchMacroListeners('CardActivationDeclared',$seat,['cardID'=>'k7Lc23hZnf','type'=>'ACTION','element'=>'WATER','targets'=>'{}'],['Field','GlobalEffects']);
    autoCheck(GetCounterCount($source,'training')===0,'Suppressed Sojourn does not gain training');
}
echo 'CBL Blighthearted Sojourn: '.($checks-$sojournBefore)." additional checks passed.\n";
