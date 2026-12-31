<?php
require __DIR__.'/test-ga-cbl-endstep.php';
$attackBefore=$checks;
foreach([1,2] as $seat) {
    spellSetup($seat);$ally=autoField($seat,'dmODHttWk6');$enemy=autoField(3-$seat,'dmODHttWk6');$ally->Status=1;
    spellDeclare('ally',[$ally->GetMzID()]);spellCast($seat,'oY7ovRTy3L');
    autoCheck($ally->Status===2,'Showdown wakes the chosen non-Human ally');
    autoCheck(!in_array('theirField-0',GetValidAttackTargets($ally->GetMzID()),true),'Showdown prohibits attacking champions');
    autoCheck(in_array($enemy->GetMzID(),GetValidAttackTargets($ally->GetMzID()),true),'Showdown still permits attacking allies');
    AddTurnEffect($ally->GetMzID(),'NO_ABILITIES');autoCheck(!in_array('theirField-0',GetValidAttackTargets($ally->GetMzID()),true),'Suppression does not remove Showdown attack restriction');
    ExpireEffects();autoCheck(in_array('theirField-0',GetValidAttackTargets($ally->GetMzID()),true),'Showdown restriction expires at end of turn');
    foreach([false,true] as $bonus) foreach([false,true] as $imbued) {
        spellSetup($seat,3,$bonus?CardClasses('ZL2XMQDUER'):'NONE');$attacker=GetPlayerChampion($seat);
        $intent=AddIntent($seat,'ZL2XMQDUER');if($imbued)$intent->TurnEffects[]='IMBUED';
        StoreCombatAttackerState($attacker->GetMzID(),$seat);StoreCombatTargetState(FindChampionMZ(3-$seat),$seat);
        OnAttackTrigger($seat,$attacker->GetMzID());
        autoCheck(autoLive(GetMemory($seat))===intval($bonus&&$imbued),'Windswept needs class bonus and the attack card imbued');
        $options=GetCardImbueOptions($seat,'ZL2XMQDUER');autoCheck(count($options)===1 && $options[0]['threshold']===2,'Windswept has registered Imbue two');
    }
}
foreach([1,2] as $seat) foreach([1,2] as $windCards) {
    spellSetup($seat,3,CardClasses('ZL2XMQDUER'));GetPlayerChampion($seat)->Subcards=['pNiyaGlIe7'];
    AddHand($seat,'ZL2XMQDUER');AddHand($seat,'pNiyaGlIe7');AddHand($seat,$windCards===2?'pNiyaGlIe7':'ddv1au7t9m');
    ActivateCard($seat,'myHand-0',false);autoAnswer($seat,'YESNO','YES');
    for($i=0;$i<2;++$i)autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
    autoCheck(in_array('IMBUED',GetIntent($seat)[0]->TurnEffects,true)===($windCards===2),'Live activation requires two revealed wind cards');
    autoAnswer($seat,'MZCHOOSE','theirField-0');autoCheck(autoLive(GetMemory($seat))===2+intval($windCards===2),'Live Windswept attack draws only when imbued');
}
echo 'CBL attack support: '.($checks-$attackBefore)." additional checks passed.\n";
