<?php
require __DIR__.'/test-ga-cbl-sojourn.php';
$delayedBefore=$checks;
foreach([1,2] as $seat) {
    foreach([0,1,2,3,5] as $remaining) {
        spellSetup($seat);$champ=GetPlayerChampion($seat);spellCast($seat,'NDdFzKqwsu');
        autoCheck(GetCounterCount($champ,'preparation')===3,'Cinders adds three preparation');
        $champ->Counters['preparation']=$remaining;
        GACBLDelayedEnd(3-$seat);
        autoCheck($champ->Damage===2*min(3,$remaining),'Cinders damages per counter actually removed');
        autoCheck(GetCounterCount($champ,'preparation')===max(0,$remaining-3),'Cinders removes at most three');
        GACBLDelayedEnd($seat);autoCheck($champ->Damage===2*min(3,$remaining),'Cinders fires only once');
    }
    spellSetup($seat);AddHand($seat,'NDdFzKqwsu');AddMemory($seat,'NDdFzKqwsu');AddMemory($seat,'k7Lc23hZnf');
    spellCast($seat,'FQmLqW4YpY');
    autoAnswer($seat,'MZMULTICHOOSE','myHand-0&myMemory-0');
    autoCheck(autoLive(GetHand($seat))===1 && autoLive(GetMemory($seat))===2,'Stoke replaces hand and memory cards in their respective zones');
    autoCheck(autoLive(GetGraveyard($seat))===2,'Stoke discarded selected fire cards');
    AddGraveyard($seat,'k7Lc23hZnf');GACBLDelayedEnd(3-$seat);
    autoCheck(autoLive(GetGraveyard($seat))===3,'Stoke waits for own next end');
    GACBLDelayedEnd($seat);autoCheck(autoLive(GetGraveyard($seat))===1 && autoLive(GetBanish($seat))===2,'Stoke banishes only fire graveyard cards');
    spellSetup($seat);$warden=autoField($seat,'OT7Dx6Kp4i');$deck=&GetDeck($seat);$deck=[];AddDeck($seat,'ddv1au7t9m');AddDeck($seat,'Q0WjUaH9Gs');
    GACBLSongwardenLevel($seat);autoCheck(autoLive(GetHand($seat))===1,'Songwarden scavenges Harmony');
    AddDeck($seat,'Q0WjUaH9Gs');GACBLSongwardenLevel($seat);autoCheck(autoLive(GetHand($seat))===1,'Songwarden triggers only once');
    spellSetup($seat);$warden=autoField($seat,'OT7Dx6Kp4i');AddTurnEffect($warden->GetMzID(),'NO_ABILITIES');GACBLSongwardenLevel($seat);
    autoCheck(empty($warden->Counters['cblSongwardenUsed']),'Suppressed Songwarden does not consume once-only trigger');
    spellSetup($seat);$champ=GetPlayerChampion($seat);$base=ObjectCurrentLevel($champ);$rising=AddHand($seat,'hxC2vIcCKL');
    autoCheck(CanActivateCard($seat,$rising->GetMzID(),false),'Rising permits first action');
    SetMacroTurnIndex(json_encode(['CardActivated'=>[$seat=>['k7Lc23hZnf'=>1]]]));
    autoCheck(!CanActivateCard($seat,$rising->GetMzID(),false),'Rising refuses prior action');
    spellCast($seat,'hxC2vIcCKL');autoCheck(ObjectCurrentLevel($champ)===$base+4,'Rising grants four actual levels');
    $action=AddHand($seat,'k7Lc23hZnf');autoCheck(ActivationBlockedBeforeAnnounce($seat,$action,true,true,false),'Rising blocks later actions even when free');
    ExpireEffects();autoCheck(ObjectCurrentLevel($champ)===$base && !GACBLActionLocked($seat),'Rising level and restriction expire');
    spellSetup($seat);$target=GetPlayerChampion(3-$seat);$source=autoField($seat,'cIhIF2aalL');
    DecisionQueueController::StoreVariable('HitCombatTargetUniqueID',strval($target->UniqueID));
    $GLOBALS['onHitAbilities']['cIhIF2aalL:0']($seat);
    AddTurnEffect($target->GetMzID(),'PREVENT_ALL_20');DealDamage($seat,'Q0WjUaH9Gs',$target->GetMzID(),3);
    autoCheck($target->Damage===3,'Synthwright makes Harmony damage unpreventable');
    DealDamage($seat,'k7Lc23hZnf',$target->GetMzID(),3);autoCheck($target->Damage===3,'Synthwright leaves nonmusic prevention intact');
    ExpireEffects();autoCheck(!GACBLMusicUnpreventable($seat,'Q0WjUaH9Gs'),'Synthwright expires at end of turn');
    foreach([false,true] as $bonus) foreach([false,true] as $multiple) {
        spellSetup($seat,3,$bonus?'WARRIOR':'NONE');$champ=GetPlayerChampion($seat);
        $attack=AddIntent($seat,'2TtCtQcDKX');StoreCombatAttackerState($champ->GetMzID(),$seat);
        StoreCombatTargetState(FindChampionMZ(3-$seat),$seat);
        if($multiple)DecisionQueueController::StoreVariable('CombatMultistrikeUIDs','1,2');
        autoCheck(GetAttackMultistrike($champ->GetMzID(),$seat)===2,'Multistroke has multistrike two');
        autoCheck(ObjectCurrentPower($attack)===CardPower($attack->CardID)+($bonus&&!$multiple?3:0),'Multistroke bonus requires one target and class bonus');
    }
    foreach([false,true] as $leave) {
        spellSetup($seat,3,'RANGER');$gun=AddMemory($seat,'sCTRBfADXs');
        autoCheck(in_array('myMemory-0',GACBLDeadeyeChoices($seat),true),'Deadeye accepts VelTech gun in memory');
        $deadeye=AddField($seat,'xk080tvmyU',Owner:$seat,Controller:$seat);
        autoAnswer($seat,'MZMAYCHOOSE','myMemory-0');
        $live=array_values(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID==='sCTRBfADXs'));
        autoCheck(count($live)===1,'Deadeye puts gun into play');$item=$live[0];
        if($leave) {$item->Remove();$replacement=autoField($seat,'sCTRBfADXs');}
        GACBLDelayedEnd(3-$seat);autoCheck($leave||!$item->removed,'Deadeye waits for own end');
        GACBLDelayedEnd($seat);
        autoCheck($leave?!$replacement->removed:$item->removed,'Deadeye returns only original field identity');
    }
    spellSetup($seat);$token=autoField($seat,'3DCP7WmBpx');autoCheck(HasElysianAura($token) && HasStealth($token),'Test Subject has Elysian Aura and stealth');
    AddTurnEffect($token->GetMzID(),'NO_ABILITIES');autoCheck(!HasElysianAura($token) && !HasStealth($token),'Test Subject keywords suppress');
}
echo 'CBL delayed and turn effects: '.($checks-$delayedBefore)." additional checks passed.\n";
